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

/* Motor de texto a voz para las llamadas de la agenda: picotts.agi cuando él y pico2wave están instalados; si no,
 * flite mediante tlania-tts.agi (festival no se incluye en EL10); si no,
 * Festival cuando $festival lo permite. Devuelve 'AGI', 'FLITE', 'Festival' o NULL. */
function calendarTtsEngine($festival = TRUE)
{
    // picotts.agi se incluye con el módulo announcement de tlaniaPBX; sin el
    // motor pico2wave (no empaquetado para EL10) termina en silencio
    if (file_exists(CALENDAR_PICOTTS_AGI) && is_executable(CALENDAR_PICO2WAVE)) return 'AGI';
    if (is_executable(CALENDAR_FLITE) && file_exists(CALENDAR_TTS_AGI)) return 'FLITE';
    return $festival ? 'Festival' : NULL;
}

/* TRUE cuando hay un motor de texto a voz para la llamada de recordatorio: picotts, flite con
 * tlania-tts.agi o el servicio festival activo. */
function calendarTtsAvailable()
{
    return !is_null(calendarTtsEngine(FALSE)) || isFestivalActive();
}

function calendarTtsAppData($app, $tts, $lang = '')
{
    $tts = trim(preg_replace('/\s+/', ' ', str_replace(array(',', '|', '"', '\\'), ' ', (string)$tts)));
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

    // Motor de texto a voz: picotts.agi cuando está instalado; si no, flite mediante
    // tlania-tts.agi (festival no se incluye en EL10); si no, festival
    $engine = calendarTtsEngine(FALSE);
    if ($engine === 'AGI') {
        $app = 'AGI';
        $data = calendarTtsAppData('AGI', $tts, calendarPicoLanguage());
    } elseif ($engine === 'FLITE') {
        $app = 'AGI';
        $data = calendarTtsAppData('FLITE', $tts);
    } elseif (isFestivalActive()) {
        $app = 'Festival';
        $data = calendarTtsAppData('Festival', $tts);
    } else {
        return _tr('Text to speech is not available (install picotts, flite or festival)');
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