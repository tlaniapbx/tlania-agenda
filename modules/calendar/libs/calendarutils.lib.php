<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-16, last modification 2026-11-21.
 *
 * SPDX-FileCopyrightText: Copyright (c) 2006 Palosanto Solutions S. A.
 * SPDX-FileCopyrightText: The Initial Developer of the Original Code is PaloSanto Solutions
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-only
 */
/* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  Codificación: UTF-8
  +----------------------------------------------------------------------+
  | Issabel version 4.0.0-7                                               |
  | http://www.issabel.org                                               |
  +----------------------------------------------------------------------+
  | Copyright (c) 2006 Palosanto Solutions S. A.                         |
  +----------------------------------------------------------------------+
  | The contents of this file are subject to the General Public License  |
  | (GPL) Version 2 (the "License"); you may not use this file except in |
  | compliance with the License. You may obtain a copy of the License at |
  | http://www.opensource.org/licenses/gpl-license.php                   |
  |                                                                      |
  | Software distributed under the License is distributed on an "AS IS"  |
  | basis, WITHOUT WARRANTY OF ANY KIND, either express or implied. See  |
  | the License for the specific language governing rights and           |
  | limitations under the License.                                       |
  +----------------------------------------------------------------------+
  | The Initial Developer of the Original Code is PaloSanto Solutions    |
  +----------------------------------------------------------------------+
*/

require_once dirname(__FILE__, 3).'/address_book/libs/agendaSecurity.lib.php';

/*
 * Llamada de prueba que lee $tts a la extensión interna $call_to. Devuelve NULL
 * si tiene éxito o un mensaje de error. $pDBAsterisk (paloDB sobre la base de datos
 * asterisk) se usa para rechazar todo lo que no sea una extensión de la tabla devices.
 */
/**
 * Datos de la aplicación para la vista previa de TTS. Asterisk separa los
 * argumentos de la aplicación (y las cabeceras Variable de AMI) por comas, por lo que el texto pierde sus
 * separadores de argumentos; picotts lo recibe entre comillas.
 */
defined('CALENDAR_FLITE') || define('CALENDAR_FLITE', '/usr/bin/flite');
defined('CALENDAR_TTS_AGI') || define('CALENDAR_TTS_AGI', '/var/lib/asterisk/agi-bin/tlania-tts.agi');
defined('CALENDAR_PICOTTS_AGI') || define('CALENDAR_PICOTTS_AGI', '/var/lib/asterisk/agi-bin/picotts.agi');
defined('CALENDAR_PICO2WAVE') || define('CALENDAR_PICO2WAVE', '/usr/bin/pico2wave');
/* Piper es el motor de voz de la distribución (paquetes tlania-piper y tlania-piper-voices-es-mx, los
 * mismos que usa el módulo ttsprompts de tlaniaPBX); sox convierte su audio al formato de Asterisk. */
defined('CALENDAR_PIPER') || define('CALENDAR_PIPER', '/usr/lib/tlania-piper/bin/piper');
defined('CALENDAR_PIPER_VOICES') || define('CALENDAR_PIPER_VOICES', '/usr/share/tlania/piper-voices');
defined('CALENDAR_SOX') || define('CALENDAR_SOX', '/usr/bin/sox');
defined('CALENDAR_TTS_SOUNDS') || define('CALENDAR_TTS_SOUNDS', '/var/lib/asterisk/sounds/tlania-calendar');
/* Tiempo máximo, en segundos, para generar un audio (Piper y sox juntos) dentro de una petición web */
defined('CALENDAR_TTS_TIMEOUT') || define('CALENDAR_TTS_TIMEOUT', 30);
/* Antigüedad, en segundos, a partir de la cual se borra el audio de una llamada de prueba */
defined('CALENDAR_TTS_PREVIEW_TTL') || define('CALENDAR_TTS_PREVIEW_TTL', 600);

/* Motor de texto a voz para las llamadas de la agenda: Piper cuando él, una voz y sox están instalados;
 * si no, picotts.agi cuando él y pico2wave están instalados; si no, flite mediante tlania-tts.agi
 * (festival no se incluye en EL10); si no, Festival cuando $festival lo permite.
 * Con $piper = FALSE se omite Piper (respaldo cuando Piper falló al generar el audio).
 * Devuelve 'PIPER', 'AGI', 'FLITE', 'Festival' o NULL. */
function calendarTtsEngine($festival = TRUE, $piper = TRUE)
{
    if ($piper && is_executable(CALENDAR_PIPER) && is_executable(CALENDAR_SOX) && !is_null(calendarPiperVoice())) return 'PIPER';
    // picotts.agi se incluye con el módulo announcement de tlaniaPBX; sin el
    // motor pico2wave (no empaquetado para EL10) termina en silencio
    if (file_exists(CALENDAR_PICOTTS_AGI) && is_executable(CALENDAR_PICO2WAVE)) return 'AGI';
    if (is_executable(CALENDAR_FLITE) && file_exists(CALENDAR_TTS_AGI)) return 'FLITE';
    return $festival ? 'Festival' : NULL;
}

/* TRUE cuando hay un motor de texto a voz para la llamada de recordatorio: Piper, picotts, flite con
 * tlania-tts.agi o el servicio festival activo. */
function calendarTtsAvailable()
{
    return !is_null(calendarTtsEngine(FALSE)) || isFestivalActive();
}

/* Voz de Piper para el idioma de la interfaz: la primera (en orden alfabético) de CALENDAR_PIPER_VOICES
 * cuyo nombre empieza por el idioma (es_…); si no hay, la primera. Cada voz es <voz>.onnx con su
 * <voz>.onnx.json. Devuelve la ruta del .onnx o NULL. */
function calendarPiperVoice()
{
    $models = glob(CALENDAR_PIPER_VOICES.'/*.onnx');
    if (!is_array($models)) return NULL;
    $voices = array();
    foreach ($models as $model) {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.\-]*\.onnx$/D', basename($model)) && is_file($model.'.json'))
            $voices[] = $model;
    }
    if (count($voices) == 0) return NULL;
    sort($voices);
    $lang = function_exists('get_language') ? (string)get_language() : '';
    foreach ($voices as $model) {
        if ($lang !== '' && strpos(basename($model), $lang.'_') === 0) return $model;
    }
    return $voices[0];
}

/* Ejecuta $cmd (arreglo, sin shell) con $stdin como entrada hasta el instante $deadline (microtime).
 * Devuelve array('ok', 'exit', 'timeout', 'stderr'): 'stderr' es su primera línea; al agotarse el
 * tiempo el proceso se mata. */
function calendarRunCommand(array $cmd, $stdin, $deadline)
{
    $res = array('ok' => FALSE, 'exit' => -1, 'timeout' => FALSE, 'stderr' => '');
    $err = tmpfile();
    $pipes = NULL;
    $proc = @proc_open($cmd, array(0 => array('pipe', 'r'), 1 => array('file', '/dev/null', 'w'),
        2 => ($err === FALSE ? array('file', '/dev/null', 'w') : $err)), $pipes);
    if (!is_resource($proc)) return $res;
    fwrite($pipes[0], $stdin);
    fclose($pipes[0]);
    while (($st = proc_get_status($proc)) && $st['running']) {
        if (microtime(TRUE) > $deadline) {
            proc_terminate($proc, 9);
            $res['timeout'] = TRUE;
            break;
        }
        usleep(50000);
    }
    proc_close($proc);
    if (!$res['timeout']) {
        $res['exit'] = $st['exitcode'];
        $res['ok'] = ($st['exitcode'] === 0);
    }
    if ($err !== FALSE) {
        rewind($err);
        $line = fgets($err, 512);
        fclose($err);
        $res['stderr'] = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string)$line));
    }
    return $res;
}

/* Registra en el registro de PHP el fallo de una orden de voz: código de salida, si se agotó el
 * tiempo y la primera línea de stderr. Nunca incluye el texto del recordatorio. */
function calendarLogTtsFailure($program, array $res)
{
    error_log(sprintf('calendar: %s failed (exit %d, timeout %s): %s', $program, $res['exit'],
        $res['timeout'] ? 'yes' : 'no', ($res['stderr'] === '') ? '-' : $res['stderr']));
}

/* Nombre (sin extensión) del audio de Piper de $tts con la voz actual: depende de la voz y del texto.
 * $prefix es 'reminder' (recordatorios) o 'preview' (llamada de prueba). NULL sin voz. */
function calendarPiperSound($tts, $prefix = 'reminder')
{
    $voice = calendarPiperVoice();
    if (is_null($voice)) return NULL;
    return CALENDAR_TTS_SOUNDS.'/'.$prefix.'-'.substr(hash('sha256', basename($voice)."\n".$tts), 0, 16);
}

/* Genera con Piper el audio del texto $tts y lo deja en CALENDAR_TTS_SOUNDS como WAV de 8 kHz, mono y
 * 16 bits (formato que Asterisk reproduce); si ya existe, lo reutiliza. Los temporales son únicos por
 * proceso y el archivo final aparece con un renombrado atómico, así que dos guardados simultáneos del
 * mismo texto no se pisan. Devuelve la ruta sin extensión, para Playback, o NULL. */
function calendarPiperPrompt($tts, $prefix = 'reminder')
{
    $voice = calendarPiperVoice();
    $sound = calendarPiperSound($tts, $prefix);
    if (is_null($sound)) return NULL;
    clearstatcache(TRUE, "$sound.wav");
    if (is_file("$sound.wav") && filesize("$sound.wav") > 0) return $sound;
    if (!is_dir(CALENDAR_TTS_SOUNDS) && !@mkdir(CALENDAR_TTS_SOUNDS, 0775) && !is_dir(CALENDAR_TTS_SOUNDS)) return NULL;

    // Piper escribe el WAV a la frecuencia de la voz; sox lo convierte a 8 kHz; un solo plazo para ambos
    $unique = "$sound.".bin2hex(random_bytes(6));
    $raw = "$unique.piper.wav";
    $tmp = "$unique.tmp.wav";
    $deadline = microtime(TRUE) + CALENDAR_TTS_TIMEOUT;
    $ok = FALSE;
    $res = calendarRunCommand(array(CALENDAR_PIPER, '-m', $voice, '-f', $raw), $tts."\n", $deadline);
    if (!$res['ok'] || !is_file($raw) || filesize($raw) <= 0) {
        calendarLogTtsFailure('piper', $res);
    } else {
        $res = calendarRunCommand(array(CALENDAR_SOX, '-q', $raw, '-r', '8000', '-c', '1', '-b', '16', $tmp), '', $deadline);
        if (!$res['ok'] || !is_file($tmp) || filesize($tmp) <= 0)
            calendarLogTtsFailure('sox', $res);
        else
            $ok = rename($tmp, "$sound.wav");
    }
    @unlink($raw);
    @unlink($tmp);
    return $ok ? $sound : NULL;
}

/* Candado (flock) de la carpeta de audios: lo toman el borrado de audios sin uso y la comprobación
 * posterior al guardado, para que un borrado no se lleve el audio de un evento que se está guardando. */
function calendarTtsLock()
{
    if (!is_dir(CALENDAR_TTS_SOUNDS)) return NULL;
    $h = @fopen(CALENDAR_TTS_SOUNDS.'/.lock', 'c');
    if ($h === FALSE) return NULL;
    flock($h, LOCK_EX);
    return $h;
}

function calendarTtsUnlock($h)
{
    if (is_null($h)) return;
    flock($h, LOCK_UN);
    fclose($h);
}

/* Borra los audios de llamadas de prueba con más de CALENDAR_TTS_PREVIEW_TTL segundos. */
function calendarPurgePreviewSounds()
{
    $files = glob(CALENDAR_TTS_SOUNDS.'/preview-*.wav');
    if (!is_array($files)) return;
    foreach ($files as $f) {
        if (@filemtime($f) < time() - CALENDAR_TTS_PREVIEW_TTL) @unlink($f);
    }
}

/* Texto de recordatorio sin comillas, barras invertidas, controles ni separadores de argumentos de
 * Asterisk (comas, pipes) y con los espacios reducidos. */
function calendarTtsText($tts)
{
    return trim(preg_replace('/[\s\x00-\x1F\x7F"\\\\,|]+/', ' ', (string)$tts));
}

function calendarTtsAppData($app, $tts, $lang = '')
{
    $tts = calendarTtsText($tts);
    if ($app == 'AGI') return "picotts.agi,\"$tts\",".$lang;
    // tlania-tts.agi (módulo tts de tlaniaPBX) genera y reproduce el audio;
    // su 3er argumento es el comando del motor en base64
    if ($app == 'FLITE') return "tlania-tts.agi,\"$tts\",flite,".base64_encode(CALENDAR_FLITE).',';
    return $tts;
}

function previewTTS($call_to, $tts, $pDBAsterisk)
{
    // Número a llamar sólo puede ser una extensión interna
    if (!is_string($call_to) || !preg_match('/^\d+$/D', $call_to))
        return _tr('Invalid extension to call for reminder');
    if (!agendaIsInternalExtension($pDBAsterisk, $call_to))
        return _tr('Reminders can only call internal extensions');

    // Texto a generar no debe contener saltos de línea ni controles
    $tts = is_string($tts) ? $tts : '';
    if (preg_match('/[\x00-\x1F\x7F]/', $tts))
        return _tr('Reminder text may not have newlines');
    $tts = trim(str_replace(array('"', '\\'), ' ', $tts));
    if ($tts === '') return _tr('error_recording');

    // Motor de texto a voz: el mismo orden que calendarTtsEngine(); Piper genera el audio
    // y la llamada lo reproduce con Playback
    // El audio de prueba es temporal: se borra pasado CALENDAR_TTS_PREVIEW_TTL. Si Piper falla se
    // usa otro motor disponible
    $engine = calendarTtsEngine(FALSE);
    $piperFailed = FALSE;
    if ($engine === 'PIPER') {
        calendarPurgePreviewSounds();
        $app = 'Playback';
        $data = calendarPiperPrompt(calendarTtsText($tts), 'preview');
        if (is_null($data)) {
            $piperFailed = TRUE;
            $engine = calendarTtsEngine(FALSE, FALSE);
        }
    }
    if ($engine === 'PIPER') {
        // audio de Piper ya generado
    } elseif ($engine === 'AGI') {
        $app = 'AGI';
        $data = calendarTtsAppData('AGI', $tts, calendarPicoLanguage());
    } elseif ($engine === 'FLITE') {
        $app = 'AGI';
        $data = calendarTtsAppData('FLITE', $tts);
    } elseif (isFestivalActive()) {
        $app = 'Festival';
        $data = calendarTtsAppData('Festival', $tts);
    } elseif ($piperFailed) {
        return _tr('Could not generate the reminder audio with the Piper voice engine');
    } else {
        return _tr('Text to speech is not available (install the Piper voice engine)');
    }

    $astman = agendaAmiConnect();
    if (is_null($astman))
        return _tr('Error when connecting to Asterisk Manager');

    // Claves registradas por FreePBX
    $cidname = $astman->database_get('AMPUSER', $call_to.'/cidname');
    $dial = $astman->database_get('DEVICE', $call_to.'/dial');
    if (!agendaValidDevice($dial)) {
        $astman->disconnect();
        return _tr('Invalid extension to call for reminder');
    }

    $r = $astman->send_request('Originate', array(
        'Channel'       =>  $dial,
        'Application'   =>  $app,
        'Data'          =>  $data,
        'CallerID'      =>  agendaAmiText($cidname)." <$call_to>",
        'Async'         =>  'true',
    ));
    $astman->disconnect();
    if (!is_array($r) || !isset($r['Response']) || strcasecmp($r['Response'], 'Success') != 0)
        return _tr("The call couldn't be realized");
    return NULL;
}

/* idioma de picotts para el idioma de la GUI */
function calendarPicoLanguage()
{
    $picolang = array('en' => 'en-EN', 'es' => 'es-ES', 'fr' => 'fr-FR', 'it' => 'it-IT', 'de' => 'de-DE');
    $lang = get_language();
    return isset($picolang[$lang]) ? $picolang[$lang] : 'en-EN';
}

function searchCalendarContacts($search, $tlaniauser)
{
    global $arrConf;
    $response = array();

    // Obtener ID de ACL del usuario, dado el nombre de usuario
    // paloACL recibe su DB por referencia: pasar una variable (aviso de PHP 8)
    $pDBACL = new paloDB($arrConf['tlania_dsn']['acl']);
    $pACL = new paloACL($pDBACL);
    $id_user = $pACL->getIdUser($tlaniauser);

    // Buscar coincidencias de la búsqueda
    $pDBAddress = new paloDB($arrConf['dsn_conn_database3']);
    $sql = <<<SQL_BUSCAR
SELECT name, last_name, email, id
FROM contact
WHERE (iduser = ? OR status = 'isPublic')
    AND email <> ''
    AND (name LIKE ? OR last_name LIKE ? OR email LIKE ?)
ORDER BY last_name, name, email, id
SQL_BUSCAR;
    $recordset = $pDBAddress->fetchTable($sql, TRUE,
        array($id_user, "%$search%", "%$search%", "%$search%"));
    if (!is_array($recordset)) $recordset = array();
    foreach ($recordset as $tupla) {
        $response[] = array(
            'label' =>  trim($tupla['name']).
                        ((trim($tupla['last_name']) == '')
                            ? '' 
                            : ' '.' '.trim($tupla['last_name'])).
                        ' <'.$tupla['email'].'>',
            'value' =>  $tupla['id'],
        );
    }

    return $response;
}

/* TRUE cuando el servidor festival (festival.service de tlania-pbx) está en ejecución. */
function isFestivalActive()
{
    $pipes = NULL;
    $proc = @proc_open(array('/usr/bin/systemctl', 'is-active', '--quiet', 'festival.service'),
        array(0 => array('file', '/dev/null', 'r'), 1 => array('file', '/dev/null', 'w'),
              2 => array('file', '/dev/null', 'w')), $pipes);
    if (!is_resource($proc)) return FALSE;
    return (proc_close($proc) == 0);
}
?>