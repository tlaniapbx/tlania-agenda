<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-or-later
 */
/*
 * AG-1 (validación de la beta.1): un evento con llamada de recordatorio no se podía guardar
 * («La conversión de texto a voz no está disponible (instale picotts, flite o festival)»). La
 * distribución ya no trae picotts, festival ni tlania-tts.agi; su motor de voz es Piper
 * (tlania-piper y tlania-piper-voices-es-mx). El recordatorio debe generar el audio con Piper al
 * guardar (convertido con sox a WAV de 8 kHz, mono, 16 bits, que Asterisk reproduce) y el archivo
 * de llamada debe reproducirlo con Playback. Sin ningún motor, el mensaje no pide paquetes que la
 * distribución ya no ofrece.
 *
 * Se ejecuta el código real de modules/calendar/libs con sustitutos de piper y sox (guiones de
 * shell) y un AMI de prueba; no necesita el framework ni pdo_sqlite.
 * Uso: php tests/calendar_piper_reminder_test.php   (AGENDA_REPO=<copia> para probar otro árbol)
 * Termina con 1 cuando alguna verificación falla. Los archivos temporales van a un directorio
 * temporal que se elimina al salir.
 */
error_reporting(E_ALL);
$repo = getenv('AGENDA_REPO') ? getenv('AGENDA_REPO') : dirname(__DIR__);
$fails = 0;
function check($cond, $msg, $detail = '') {
    global $fails;
    echo ($cond ? 'PASS' : 'FAIL').": $msg".((!$cond && $detail !== '') ? " -- $detail" : '')."\n";
    if (!$cond) $fails++;
}
function _tr($s) { return $s; }
function get_language() { return 'es'; }
function obtenerClaveAMIAdmin() { return 'x'; }

/* AMI de prueba: registra las acciones enviadas. */
class AGI_AsteriskManager {
    function connect($server = NULL, $username = NULL, $secret = NULL, $events = 'on') { return TRUE; }
    function disconnect() {}
    function database_get($family, $key) {
        return ($family == 'DEVICE') ? 'PJSIP/101' : 'Ext 101';
    }
    function send_request($action, $parameters = array()) {
        $GLOBALS['ami_actions'][] = array($action, $parameters);
        return array('Response' => 'Success');
    }
}
/* Base de datos de prueba: la extensión 101 está en devices; la tabla events se guarda en memoria
 * (id => asterisk_call, recording) y se registran las escrituras. */
class FakeDB {
    var $errMsg = '';
    var $lastId = 7;
    var $events = array();
    var $writes = array();
    var $failWrites = FALSE;    // TRUE: INSERT y UPDATE de events fallan, como con la base bloqueada
    function genQuery($sql, $params = array()) {
        if ($this->failWrites && preg_match('/^\s*(INSERT INTO|UPDATE) events/i', $sql)) {
            $this->errMsg = 'database is locked';
            return FALSE;
        }
        if (stripos($sql, 'INSERT INTO events') !== FALSE) {
            $this->writes[] = 'INSERT';
            $this->events[$this->lastId] = array('asterisk_call' => $params[7], 'recording' => $params[8]);
        } elseif (stripos($sql, 'UPDATE events') !== FALSE) {
            $this->writes[] = 'UPDATE';
            $this->events[end($params)] = array('asterisk_call' => $params[7], 'recording' => $params[8]);
        } elseif (stripos($sql, 'DELETE FROM events') !== FALSE) {
            $this->writes[] = 'DELETE';
            unset($this->events[$params[0]]);
        }
        return TRUE;
    }
    function getLastInsertId() { return $this->lastId++; }
    function fetchTable($sql, $assoc = FALSE, $params = array()) {
        $rows = array();
        if (stripos($sql, 'SELECT recording FROM events') !== FALSE) {
            foreach ($this->events as $e) if ($e['asterisk_call'] == 'on') $rows[] = array('recording' => $e['recording']);
        }
        return $rows;
    }
    function getFirstRowQuery($sql, $assoc = FALSE, $params = array()) {
        return array('n' => (isset($params[0]) && $params[0] === '101') ? 1 : 0);
    }
}

$scratch = sys_get_temp_dir().'/agenda-piper-'.bin2hex(random_bytes(6));
mkdir($scratch, 0700);
register_shutdown_function(function () use ($scratch) {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($scratch, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        ($f->isDir() && !$f->isLink()) ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($scratch);
});
foreach (array('bin', 'voices', 'tpl', 'spool', 'spool/outgoing', 'log') as $d) mkdir("$scratch/$d");
ini_set('error_log', "$scratch/log/php-error.log");

/* piper de prueba: guarda sus argumentos y el texto recibido por stdin, y escribe un WAV en -f */
$piperOk = "#!/bin/sh\necho \"\$@\" > $scratch/log/piper.args\ncat > $scratch/log/piper.stdin\n".
    "while [ \$# -gt 0 ]; do [ \"\$1\" = -f ] && out=\$2; shift; done\nprintf 'RIFF-piper' > \"\$out\"\n";
/* piper que falla con un mensaje en stderr */
$piperFails = "#!/bin/sh\ncat > /dev/null\necho 'model load error: bad onnx' >&2\necho 'second line' >&2\nexit 3\n";
/* piper que no termina: guarda su pid y espera (exec: el pid es el del proceso que se mata) */
$piperHangs = "#!/bin/sh\necho \$\$ > $scratch/log/piper.pid\nexec sleep 30\n";
function set_piper($script) {
    file_put_contents(CALENDAR_PIPER, $script);
    chmod(CALENDAR_PIPER, 0755);
}
/* sox de prueba: guarda sus argumentos y copia la entrada (el primer .wav) en la salida (el último) */
file_put_contents("$scratch/bin/sox", "#!/bin/sh\necho \"\$@\" > $scratch/log/sox.args\n".
    "for a in \"\$@\"; do case \$a in *.wav) [ -z \"\$in\" ] && in=\$a;; esac; last=\$a; done\ncp \"\$in\" \"\$last\"\n");
chmod("$scratch/bin/sox", 0755);
foreach (array('es_MX-ald-medium', 'es_MX-claude-high', 'en_US-lessac-medium') as $v) {
    file_put_contents("$scratch/voices/$v.onnx", 'model');
    file_put_contents("$scratch/voices/$v.onnx.json", '{}');
}

define('CALENDAR_PIPER', "$scratch/bin/piper");
define('CALENDAR_PIPER_VOICES', "$scratch/voices");
define('CALENDAR_SOX', "$scratch/bin/sox");
define('CALENDAR_TTS_SOUNDS', "$scratch/sounds");
define('CALENDAR_TTS_TIMEOUT', 2);
/* motores que la beta.1 no trae: picotts, flite con tlania-tts.agi; festival no está activo */
define('CALENDAR_FLITE', "$scratch/bin/flite");
define('CALENDAR_TTS_AGI', "$scratch/bin/tlania-tts.agi");
define('CALENDAR_PICOTTS_AGI', "$scratch/bin/picotts.agi");
define('CALENDAR_PICO2WAVE', "$scratch/bin/pico2wave");
define('AGENDA_AGI_MANAGER', "$scratch/bin/no-phpagi-asmanager.php");
set_piper($piperOk);

require_once "$repo/modules/calendar/libs/paloSantoCalendar.class.php";

$db = new FakeDB();
$cal = new paloSantoCalendar($db, 5, "$scratch/tpl", "$scratch/spool/outgoing");
$devices = new FakeDB();
$cal->reminderValidator = function ($n) use ($devices) { return agendaIsInternalExtension($devices, $n); };

/* Guarda $ev (o un evento nuevo dentro de dos horas) con recordatorio a la 101 y texto $text.
 * Devuelve array(texto del archivo de llamada o «EXCEPTION: <mensaje>», evento). */
function save_reminder_event($cal, $text, $ev = NULL)
{
    $start = time() + 7200;
    try {
        if (is_null($ev)) {
            $ev = $cal->nuevoEvento();
            $ev->title = 'RA-evento';
            $ev->timestamp_start = $start;
            $ev->timestamp_end = $start + 3600;
        }
        $ev->asignarRecordatorio('101', $text, 10);
        $ev->guardarEvento();
    } catch (Exception $e) {
        return array('EXCEPTION: '.$e->getMessage(), $ev);
    }
    $c = '';
    if (!is_null($ev->id)) {
        $f = dirname(CALENDAR_TTS_SOUNDS).'/spool/outgoing/event_'.$ev->id.'_0.call';
        if (is_file($f)) $c = file_get_contents($f);
    }
    return array($c, $ev);
}
function sound_of($c) {
    return preg_match('#\nData: ('.preg_quote(CALENDAR_TTS_SOUNDS, '#').'/reminder-[0-9a-f]{16})\n#', $c, $m) ? $m[1] : '';
}
function wavs($pattern = '*') { return (array)glob(CALENDAR_TTS_SOUNDS."/$pattern.wav"); }
function error_log_text() { return (string)@file_get_contents(dirname(CALENDAR_PIPER, 2).'/log/php-error.log'); }
function clear_outgoing() { foreach ((array)glob(dirname(CALENDAR_TTS_SOUNDS).'/spool/outgoing/*') as $f) unlink($f); }

// AG-1: con Piper y sus voces instalados, el recordatorio se programa con la voz de Piper
check(function_exists('calendarTtsEngine') && calendarTtsEngine() === 'PIPER',
    'AG-1: Piper with its voices is the text to speech engine');
list($c, $evA) = save_reminder_event($cal, 'Junta de "equipo", a las diez');
check(strpos($c, 'EXCEPTION') !== 0 && strpos($c, "Channel: Local/101@from-internal\n") === 0,
    'AG-1: the event with a call reminder is saved and its call file is scheduled', $c);
check(preg_match('#\nApplication: Playback\nData: '.preg_quote(CALENDAR_TTS_SOUNDS, '#').'/(reminder-[0-9a-f]{16})\n#', $c) === 1,
    'AG-1: the call file plays the generated audio with Playback', $c);
$sound = sound_of($c);
check($sound !== '' && is_file("$sound.wav") && file_get_contents("$sound.wav") === 'RIFF-piper',
    'AG-1: the reminder audio is a WAV file next to the sound name');
$args = @file_get_contents("$scratch/log/piper.args");
check($args !== FALSE && strpos($args, '-m '.CALENDAR_PIPER_VOICES.'/es_MX-') === 0 && strpos($args, '.onnx -f ') !== FALSE,
    'AG-1: piper runs with a Mexican Spanish voice for the Spanish interface', (string)$args);
check(trim((string)@file_get_contents("$scratch/log/piper.stdin")) === 'Junta de equipo a las diez',
    'AG-1: piper reads the reminder text from stdin, without quotes or commas');
$args = (string)@file_get_contents("$scratch/log/sox.args");
check(strpos($args, ' -r 8000 -c 1 -b 16 ') !== FALSE && preg_match('#\.wav$#', trim($args)) === 1,
    'AG-1: sox converts the audio to 8 kHz mono 16-bit WAV, which Asterisk plays', $args);
check(wavs() == array("$sound.wav") && count((array)glob(CALENDAR_TTS_SOUNDS.'/*.piper.wav')) == 0,
    'AG-1: no temporary audio file is left behind', implode(', ', wavs()));

// 1. Temporales únicos por proceso: dos generaciones del mismo texto no comparten temporales
$outs = array();
foreach (array(1, 2) as $n) {
    @unlink("$sound.wav");
    calendarPiperPrompt('Junta de equipo a las diez');
    $a = explode(' ', trim((string)@file_get_contents("$scratch/log/piper.args")));
    $outs[] = end($a);
}
check(preg_match('#^'.preg_quote($sound, '#').'\.[0-9a-f]{12}\.piper\.wav$#', $outs[0]) === 1 && $outs[0] !== $outs[1]
    && is_file("$sound.wav"),
    'temporary audio names are unique per run and the final WAV appears by rename', implode(' | ', $outs));

// 6. La llamada de prueba usa un audio temporal (preview-…), no el del recordatorio, y los viejos se borran
$GLOBALS['ami_actions'] = array();
$old = CALENDAR_TTS_SOUNDS.'/preview-0000000000000000.wav';
file_put_contents($old, 'old'); touch($old, time() - CALENDAR_TTS_PREVIEW_TTL - 60);
$msg = previewTTS('101', 'Prueba de bocina', $devices);
$a = isset($GLOBALS['ami_actions'][0]) ? $GLOBALS['ami_actions'][0] : array('', array());
check(is_null($msg) && $a[0] === 'Originate' && $a[1]['Application'] === 'Playback'
    && preg_match('#/preview-[0-9a-f]{16}$#', $a[1]['Data']) === 1 && is_file($a[1]['Data'].'.wav'),
    'AG-1: the test call plays a temporary Piper audio', var_export(array($msg, $a), TRUE));
check(!is_file($old) && count(wavs('reminder-*')) == 1, 'test call audios older than the limit are deleted');

// 6. Audios huérfanos: el audio se borra cuando ya ningún evento lo usa
clear_outgoing();
list($c, $evB) = save_reminder_event($cal, 'Junta de "equipo", a las diez');
check(sound_of($c) === $sound, 'two events with the same text share one audio');
$evA->borrarEvento();
check(is_file("$sound.wav"), 'deleting an event keeps an audio another event still uses');
list($c, $evB) = save_reminder_event($cal, 'Texto cambiado', $evB);
$sound2 = sound_of($c);
check($sound2 !== '' && $sound2 !== $sound && is_file("$sound2.wav") && !is_file("$sound.wav"),
    'changing the reminder text deletes the old audio that no event uses', $c);
$evB->borrarEvento();
check(!is_file("$sound2.wav") && count((array)glob("$scratch/spool/outgoing/*")) == 0,
    'deleting the event removes its call file and its audio');

// Si la base de datos falla al guardar, el audio recién generado no queda huérfano en disco
clear_outgoing();
$db->failWrites = TRUE;
list($c, $ev) = save_reminder_event($cal, 'RP-base caida');
$db->failWrites = FALSE;
check(strpos($c, 'EXCEPTION: database is locked') === 0, 'a database failure while saving is reported', $c);
check(count(wavs('reminder-*')) == 0 && count((array)glob(CALENDAR_TTS_SOUNDS.'/*.piper.wav')) == 0
    && count((array)glob("$scratch/spool/outgoing/*")) == 0,
    'a database failure while saving leaves no orphan reminder audio and no call file', implode(', ', wavs()));
// … pero conserva el audio que otro evento guardado ya usa con el mismo texto
list($c, $evD) = save_reminder_event($cal, 'RP-compartido');
$soundD = sound_of($c);
$db->failWrites = TRUE;
list($c2, $ev) = save_reminder_event($cal, 'RP-compartido');
$db->failWrites = FALSE;
check(strpos($c2, 'EXCEPTION: ') === 0 && $soundD !== '' && is_file("$soundD.wav"),
    'a database failure keeps an audio another saved event still uses', $c2);
// … y una actualización fallida conserva el audio del texto ya guardado
$db->failWrites = TRUE;
list($c2, $evD) = save_reminder_event($cal, 'RP-compartido', $evD);
$db->failWrites = FALSE;
check(strpos($c2, 'EXCEPTION: ') === 0 && is_file("$soundD.wav"), 'a failed update keeps the audio of its stored text', $c2);
$evD->borrarEvento();
check(!is_file("$soundD.wav"), 'deleting the last event that uses an audio still removes it');

// 3 y 4. Si Piper falla y no hay otro motor: error, nada guardado, registro sin el texto
clear_outgoing();
set_piper($piperFails);
$db->writes = array();
list($c, $ev) = save_reminder_event($cal, 'Texto secreto del recordatorio');
check(strpos($c, 'EXCEPTION: ') === 0 && strpos($c, 'Piper') !== FALSE,
    'AG-1: a Piper failure without another engine is reported instead of scheduling a silent call', $c);
// 2. El audio se genera antes de escribir: no queda un evento guardado sin su recordatorio
check($db->writes === array() && count((array)glob("$scratch/spool/outgoing/*")) == 0 && count(wavs('reminder-*')) == 0,
    'a Piper failure writes no event, no call file and no partial audio', implode(',', $db->writes));
$log = error_log_text();
check(strpos($log, 'calendar: piper failed (exit 3, timeout no): model load error: bad onnx') !== FALSE
    && strpos($log, 'second line') === FALSE && strpos($log, 'secreto') === FALSE,
    'a Piper failure is logged with its exit code and first stderr line, without the reminder text', $log);

// 2. Al cambiar el texto de un evento guardado, un fallo no toca lo guardado
set_piper($piperOk);
list($c, $evC) = save_reminder_event($cal, 'Texto original');
$soundC = sound_of($c);
set_piper($piperFails);
$db->writes = array();
list($c2, $evC) = save_reminder_event($cal, 'Texto nuevo', $evC);
check(strpos($c2, 'EXCEPTION: ') === 0 && $db->writes === array() && $c !== ''
    && file_get_contents("$scratch/spool/outgoing/event_".$evC->id.'_0.call') === $c && is_file("$soundC.wav"),
    'a failed update keeps the stored event, its call file and its audio');

// 3. Si Piper falla pero flite con tlania-tts.agi está disponible, se usa flite
file_put_contents("$scratch/bin/flite", "#!/bin/sh\nexit 0\n"); chmod("$scratch/bin/flite", 0755);
file_put_contents("$scratch/bin/tlania-tts.agi", '');
list($c, $ev) = save_reminder_event($cal, 'Respaldo');
check(strpos($c, "Application: AGI\nData: tlania-tts.agi,\"Respaldo\",flite,".base64_encode(CALENDAR_FLITE).",\n") !== FALSE,
    'when Piper fails another available engine (flite) is used', $c);
$GLOBALS['ami_actions'] = array();
$msg = previewTTS('101', 'Respaldo', $devices);
$a = isset($GLOBALS['ami_actions'][0]) ? $GLOBALS['ami_actions'][0] : array('', array());
check(is_null($msg) && $a[1]['Application'] === 'AGI' && strpos($a[1]['Data'], 'tlania-tts.agi,') === 0,
    'when Piper fails the test call also falls back to flite', var_export(array($msg, $a), TRUE));
unlink("$scratch/bin/flite"); unlink("$scratch/bin/tlania-tts.agi");

// 5. Tope de tiempo: Piper que no termina se mata al agotarse CALENDAR_TTS_TIMEOUT
set_piper($piperHangs);
$t0 = microtime(TRUE);
$r = calendarPiperPrompt('Texto colgado');
$elapsed = microtime(TRUE) - $t0;
$pid = (int)@file_get_contents("$scratch/log/piper.pid");
check(is_null($r) && $elapsed >= CALENDAR_TTS_TIMEOUT && $elapsed < CALENDAR_TTS_TIMEOUT + 2,
    'a hung Piper is stopped at the total time limit', sprintf('%.1f s', $elapsed));
check($pid > 0 && !file_exists("/proc/$pid"), 'the hung Piper process is killed', "pid $pid");
check(strpos(error_log_text(), 'calendar: piper failed (exit -1, timeout yes)') !== FALSE,
    'the time out is logged', error_log_text());

// AG-1: sin ningún motor, el mensaje no pide picotts, flite ni festival
unlink("$scratch/bin/piper");
check(calendarTtsEngine() === NULL, 'without Piper and the old engines there is no text to speech engine');
list($c, $ev) = save_reminder_event($cal, 'Sin motor');
check(strpos($c, 'EXCEPTION: ') === 0 && stripos($c, 'picotts') === FALSE && stripos($c, 'flite') === FALSE
    && stripos($c, 'festival') === FALSE && strpos($c, 'Piper') !== FALSE,
    'AG-1: the "not available" message names Piper, not packages the distribution no longer ships', $c);

// Comportamiento previo: sin Piper, flite con tlania-tts.agi sigue funcionando como antes
file_put_contents("$scratch/bin/flite", "#!/bin/sh\nexit 0\n"); chmod("$scratch/bin/flite", 0755);
file_put_contents("$scratch/bin/tlania-tts.agi", '');
list($c, $ev) = save_reminder_event($cal, 'Hola');
check(calendarTtsEngine() === 'FLITE'
    && strpos($c, "Application: AGI\nData: tlania-tts.agi,\"Hola\",flite,".base64_encode(CALENDAR_FLITE).",\n") !== FALSE,
    'without Piper, flite through tlania-tts.agi is still used', $c);

/* S8 (beta.2): Piper es el motor de texto a voz de la Agenda en lugar de Festival, que la distribución
 * no instala. Ya no se detecta festival.service ni se escribe «Application: Festival»; picotts y flite
 * quedan solo como respaldo cuando Piper falta o falla. */
unlink("$scratch/bin/flite"); unlink("$scratch/bin/tlania-tts.agi");
check(!function_exists('isFestivalActive'), 'S8: the Festival service is no longer probed');
check(calendarTtsEngine() === NULL, 'S8: without Piper or a fallback engine there is no engine (never Festival)',
    var_export(calendarTtsEngine(), TRUE));
check(strpos((string)file_get_contents("$repo/modules/calendar/libs/paloSantoCalendar.class.php"), 'Application: Festival') === FALSE
    && preg_match("/festival\\.service|'Festival'/i", (string)file_get_contents("$repo/modules/calendar/libs/calendarutils.lib.php")) === 0,
    'S8: no call file or test call is built for Festival');
// Piper va primero aunque haya motores de respaldo instalados
foreach (array('flite', 'pico2wave') as $b) { file_put_contents("$scratch/bin/$b", "#!/bin/sh\nexit 0\n"); chmod("$scratch/bin/$b", 0755); }
file_put_contents("$scratch/bin/tlania-tts.agi", '');
file_put_contents("$scratch/bin/picotts.agi", '');
set_piper($piperOk);
clear_outgoing();
list($c, $ev) = save_reminder_event($cal, 'RP-piper primero');
check(calendarTtsEngine() === 'PIPER' && strpos($c, "\nApplication: Playback\nData: ".CALENDAR_TTS_SOUNDS.'/reminder-') !== FALSE,
    'S8: Piper is used first even when picotts and flite are installed', $c);
$ev->borrarEvento();
// Comportamiento previo: si Piper falla, el respaldo picotts sigue funcionando
set_piper($piperFails);
list($c, $ev) = save_reminder_event($cal, 'RP-respaldo');
check(strpos($c, "Application: AGI\nData: picotts.agi,\"RP-respaldo\",es-ES\n") !== FALSE,
    'S8: when Piper fails the picotts fallback is still used', $c);
foreach (array('flite', 'pico2wave', 'tlania-tts.agi', 'picotts.agi') as $b) unlink("$scratch/bin/$b");

exit($fails ? 1 : 0);
