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
/* Base de datos de prueba: la extensión 101 está en devices. */
class FakeDB {
    var $errMsg = '';
    var $lastId = 7;
    function genQuery($sql, $params = array()) { return TRUE; }
    function getLastInsertId() { return $this->lastId++; }
    function fetchTable($sql, $assoc = FALSE, $params = array()) { return array(); }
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

/* piper de prueba: guarda sus argumentos y el texto recibido por stdin, y escribe un WAV en -f */
$piperOk = "#!/bin/sh\necho \"\$@\" > $scratch/log/piper.args\ncat > $scratch/log/piper.stdin\n".
    "while [ \$# -gt 0 ]; do [ \"\$1\" = -f ] && out=\$2; shift; done\nprintf 'RIFF-piper' > \"\$out\"\n";
file_put_contents("$scratch/bin/piper", $piperOk);
chmod("$scratch/bin/piper", 0755);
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
/* motores que la beta.1 no trae: picotts, flite con tlania-tts.agi; festival no está activo */
define('CALENDAR_FLITE', "$scratch/bin/flite");
define('CALENDAR_TTS_AGI', "$scratch/bin/tlania-tts.agi");
define('CALENDAR_PICOTTS_AGI', "$scratch/bin/picotts.agi");
define('CALENDAR_PICO2WAVE', "$scratch/bin/pico2wave");
define('AGENDA_AGI_MANAGER', "$scratch/bin/no-phpagi-asmanager.php");

require_once "$repo/modules/calendar/libs/paloSantoCalendar.class.php";

$cal = new paloSantoCalendar(new FakeDB(), 5, "$scratch/tpl", "$scratch/spool/outgoing");
$devices = new FakeDB();
$cal->reminderValidator = function ($n) use ($devices) { return agendaIsInternalExtension($devices, $n); };

/* Crea y guarda un evento dentro de dos horas con recordatorio a la 101. Devuelve el texto de su
 * archivo de llamada, o el mensaje de la excepción con el prefijo «EXCEPTION: ». */
function save_reminder_event($cal, $text)
{
    $start = time() + 7200;
    try {
        $ev = $cal->nuevoEvento();
        $ev->title = 'RA-evento';
        $ev->timestamp_start = $start;
        $ev->timestamp_end = $start + 3600;
        $ev->asignarRecordatorio('101', $text, 10);
        $ev->guardarEvento();
    } catch (Exception $e) {
        return 'EXCEPTION: '.$e->getMessage();
    }
    $files = glob(dirname(CALENDAR_TTS_SOUNDS).'/spool/outgoing/event_*.call');
    $c = '';
    foreach ($files as $f) { $c = file_get_contents($f); unlink($f); }
    return $c;
}

// AG-1: con Piper y sus voces instalados, el recordatorio se programa con la voz de Piper
check(function_exists('calendarTtsEngine') && calendarTtsEngine(FALSE) === 'PIPER',
    'AG-1: Piper with its voices is the text to speech engine');
$c = save_reminder_event($cal, 'Junta de "equipo", a las diez');
check(strpos($c, 'EXCEPTION') !== 0 && strpos($c, "Channel: Local/101@from-internal\n") === 0,
    'AG-1: the event with a call reminder is saved and its call file is scheduled', $c);
check(preg_match('#\nApplication: Playback\nData: '.preg_quote(CALENDAR_TTS_SOUNDS, '#').'/(reminder-[0-9a-f]{16})\n#', $c, $m) === 1,
    'AG-1: the call file plays the generated audio with Playback', $c);
$sound = isset($m[1]) ? CALENDAR_TTS_SOUNDS.'/'.$m[1] : '';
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
$left = array_diff((array)glob(CALENDAR_TTS_SOUNDS.'/*'), array("$sound.wav"));
check(count($left) == 0, 'AG-1: no temporary audio file is left behind', implode(', ', $left));

// AG-1: la llamada de prueba (bocina) reproduce el mismo audio
$GLOBALS['ami_actions'] = array();
$msg = previewTTS('101', 'Junta de "equipo", a las diez', $devices);
$a = isset($GLOBALS['ami_actions'][0]) ? $GLOBALS['ami_actions'][0] : array('', array());
check(is_null($msg) && $a[0] === 'Originate' && $a[1]['Application'] === 'Playback' && $a[1]['Data'] === $sound,
    'AG-1: the test call plays the same Piper audio', var_export(array($msg, $a), TRUE));

// AG-1: si Piper falla, el evento no queda con una llamada muda
file_put_contents("$scratch/bin/piper", "#!/bin/sh\ncat > /dev/null\nexit 1\n");
$c = save_reminder_event($cal, 'Otro texto');
check(strpos($c, 'EXCEPTION: ') === 0, 'AG-1: a Piper failure is reported instead of scheduling a silent call', $c);
check(count((array)glob("$scratch/spool/outgoing/*")) == 0 && count((array)glob(CALENDAR_TTS_SOUNDS.'/*')) == 1,
    'AG-1: a Piper failure leaves no call file and no partial audio');
file_put_contents("$scratch/bin/piper", $piperOk);

// AG-1: sin ningún motor, el mensaje no pide picotts, flite ni festival
unlink("$scratch/bin/piper");
check(calendarTtsEngine(FALSE) === NULL, 'without Piper and the old engines there is no text to speech engine');
$c = save_reminder_event($cal, 'Sin motor');
check(strpos($c, 'EXCEPTION: ') === 0 && stripos($c, 'picotts') === FALSE && stripos($c, 'flite') === FALSE
    && stripos($c, 'festival') === FALSE && strpos($c, 'Piper') !== FALSE,
    'AG-1: the "not available" message names Piper, not packages the distribution no longer ships', $c);

// Comportamiento previo: sin Piper, flite con tlania-tts.agi sigue funcionando como antes
file_put_contents("$scratch/bin/flite", "#!/bin/sh\nexit 0\n"); chmod("$scratch/bin/flite", 0755);
file_put_contents("$scratch/bin/tlania-tts.agi", '');
$c = save_reminder_event($cal, 'Hola');
check(calendarTtsEngine(FALSE) === 'FLITE'
    && strpos($c, "Application: AGI\nData: tlania-tts.agi,\"Hola\",flite,".base64_encode(CALENDAR_FLITE).",\n") !== FALSE,
    'without Piper, flite through tlania-tts.agi is still used', $c);

exit($fails ? 1 : 0);
