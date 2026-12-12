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
 * Prueba de regresión del port de la agenda (address_book + calendar) a PHP 8.5,
 * Asterisk 24 y EL10.
 *
 * Cubre:
 *  - AMI: formas de Originate (click-to-call) y Redirect (transferencia) (par puenteado
 *    encontrado con CoreShowChannels), Exten/Channel/CallerID hostiles rechazados,
 *    cidname DBPut sin saltos de línea, conexión mediante 127.0.0.1/admin.
 *  - CSRF: verificaciones del token de sesión para las acciones de la libreta de direcciones, la llamada
 *    de prueba de TTS (solo POST) y las peticiones REST autenticadas por sesión.
 *  - Política de destino de recordatorios: solo extensiones de la tabla devices, para
 *    recordatorios nuevos, almacenados y la llamada de prueba de TTS.
 *  - Archivos de llamada: escritos junto al spool, mtime conservado, renombrados a
 *    outgoing, sin comillas ni saltos de línea del texto TTS.
 *  - Mailer: inyección de cabeceras rechazada, adjunto MIME, argv de sendmail.
 *  - Comillado de la exportación CSV y protección de fórmulas; alcance del directorio MicroSIP;
 *    límites del análisis de voicemail.conf; escape de SUMMARY en iCal.
 *  - PHP 8: las clases core_* y SOAP_* se cargan y sus constructores se ejecutan.
 *
 * AGI_AsteriskManager y paloDB se reemplazan por simulaciones, las funciones de index.php
 * se extraen con token_get_all(), y las bibliotecas del framework provienen de
 * la copia del framework junto a este repositorio: no se necesita instalación de Tlania, Asterisk ni
 * de base de datos.
 *
 * Uso: php tests/agenda_test.php
 *        AGENDA_REPO=<otra copia> php tests/agenda_test.php   (probar otro árbol)
 *        AGENDA_FRAMEWORK=<directorio html del framework> php tests/agenda_test.php
 * Imprime una línea PASS/FAIL por aserción; termina con 1 cuando alguna aserción falla.
 * Los archivos temporales viven en un directorio nuevo bajo el directorio temporal del sistema y se
 * eliminan al salir.
 */

error_reporting(E_ALL);
$php_messages = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) return true;
    $GLOBALS['php_messages'][] = "$errstr at ".basename($errfile).":$errline";
    return true;
});

$repo = getenv('AGENDA_REPO') ? rtrim(getenv('AGENDA_REPO'), '/') : dirname(__DIR__);
$framework = getenv('AGENDA_FRAMEWORK')
    ? rtrim(getenv('AGENDA_FRAMEWORK'), '/')
    : dirname(dirname(__DIR__)).'/tlania-framework/framework/html';
$modules = "$repo/modules";

$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
    if (!$ok) $failures++;
}

/* Ejecuta un grupo de verificaciones; un error no capturado hace fallar el grupo, no la ejecución. */
function section($name, callable $fn)
{
    $GLOBALS['php_messages'] = array();
    try {
        $fn();
    } catch (Throwable $e) {
        check("$name: checks ran without errors", FALSE,
            get_class($e).': '.$e->getMessage().' at '.basename($e->getFile()).':'.$e->getLine());
    }
    check("$name: no PHP warnings, notices or deprecations", count($GLOBALS['php_messages']) == 0,
        implode("\n  ", $GLOBALS['php_messages']));
}

/* Código fuente de una función de nivel superior de $file (de la palabra clave a la llave de cierre), o NULL. */
function extract_function($file, $name)
{
    if (!is_file($file)) return NULL;
    $tokens = token_get_all(file_get_contents($file));
    $n = count($tokens);
    for ($i = 0; $i < $n; $i++) {
        if (!is_array($tokens[$i]) || $tokens[$i][0] != T_FUNCTION) continue;
        $j = $i + 1;
        while ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] == T_WHITESPACE) $j++;
        if (!is_array($tokens[$j]) || $tokens[$j][0] != T_STRING || $tokens[$j][1] !== $name) continue;
        $src = ''; $depth = 0; $opened = FALSE;
        for ($k = $i; $k < $n; $k++) {
            $t = $tokens[$k];
            $src .= is_array($t) ? $t[1] : $t;
            if ($t === '{' || (is_array($t) && in_array($t[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES)))) {
                $depth++; $opened = TRUE;
            } elseif ($t === '}') {
                $depth--;
                if ($opened && $depth == 0) return $src;
            }
        }
    }
    return NULL;
}

/* Define las funciones indicadas de $file en este proceso; FALSE cuando falta alguna. */
function load_functions($file, array $names)
{
    $ok = TRUE;
    foreach ($names as $name) {
        if (function_exists($name)) continue;
        $src = extract_function($file, $name);
        if (is_null($src)) {
            check(basename(dirname($file))."/".basename($file)." defines $name()", FALSE);
            $ok = FALSE;
            continue;
        }
        eval($src);
    }
    return $ok;
}

/* Incluye $file cuando existe; en caso contrario, una verificación fallida. */
function require_if($file)
{
    if (!is_file($file)) {
        check("file exists: ".basename($file), FALSE);
        return FALSE;
    }
    require_once $file;
    return TRUE;
}

/* ----------------------------------------------------------------- simulaciones */

$ami_connect_ok = TRUE;
$ami_log = array();       // líneas de conexión
$ami_actions = array();   // array(action, parameters) de cada petición enviada
$ami_channels = array();  // eventos CoreShowChannel a informar
$ami_events = array();    // eventos en cola para wait_response()
$ami_db = array();        // astdb 'FAMILY/key' => valor

// Sustituye a /var/lib/asterisk/agi-bin/phpagi-asmanager.php de tlaniaPBX
class AGI_AsteriskManager
{
    public $socket = NULL;

    function connect($server = NULL, $username = NULL, $secret = NULL, $events = 'on')
    {
        $GLOBALS['ami_log'][] = "connect $server $username events=$events";
        return $GLOBALS['ami_connect_ok'];
    }

    function disconnect() {}

    function send_request($action, $parameters = array(), $retry = TRUE)
    {
        $GLOBALS['ami_actions'][] = array($action, $parameters);
        if (strcasecmp($action, 'CoreShowChannels') == 0) {
            $id = isset($parameters['ActionID']) ? $parameters['ActionID'] : '';
            // primero un evento no relacionado, luego la lista
            $GLOBALS['ami_events'] = array(array('Event' => 'Newchannel', 'Channel' => 'PJSIP/9-1'));
            foreach ($GLOBALS['ami_channels'] as $c)
                $GLOBALS['ami_events'][] = array('Event' => 'CoreShowChannel', 'ActionID' => $id) + $c;
            $GLOBALS['ami_events'][] = array('Event' => 'CoreShowChannelsComplete', 'ActionID' => $id);
            return array('Response' => 'Success', 'EventList' => 'start');
        }
        return array('Response' => 'Success');
    }

    function wait_response($allow_timeout = FALSE, $return_on_event = FALSE)
    {
        $ev = array_shift($GLOBALS['ami_events']);
        return is_null($ev) ? array() : $ev;
    }

    function database_get($family, $key)
    {
        return isset($GLOBALS['ami_db']["$family/$key"]) ? $GLOBALS['ami_db']["$family/$key"] : FALSE;
    }
}

function ami_reset(array $channels = array(), array $db = array())
{
    $GLOBALS['ami_connect_ok'] = TRUE;
    $GLOBALS['ami_log'] = array();
    $GLOBALS['ami_actions'] = array();
    $GLOBALS['ami_channels'] = $channels;
    $GLOBALS['ami_events'] = array();
    $GLOBALS['ami_db'] = $db;
}

function ami_action_names()
{
    return array_map(function ($a) { return $a[0]; }, $GLOBALS['ami_actions']);
}

/* TRUE cuando ningún valor de ninguna petición AMI contiene un salto de línea. */
function ami_values_clean()
{
    foreach ($GLOBALS['ami_actions'] as $a)
        foreach ($a[1] as $k => $v)
            if (strpbrk("$k$v", "\r\n") !== FALSE) return FALSE;
    return TRUE;
}

// Sustituye a paloDB: tabla devices, consultas registradas, filas predefinidas
class FakeDB
{
    public $connStatus = FALSE;
    public $errMsg = '';
    public $devices = array();
    public $rows = array();
    public $queries = array();
    public $lastId = 7;

    function getFirstRowQuery($sql, $assoc = FALSE, $params = array())
    {
        $this->queries[] = array($sql, $params);
        if (stripos($sql, 'FROM devices') !== FALSE)
            return array('n' => in_array($params[0], $this->devices, TRUE) ? 1 : 0);
        return array();
    }

    function fetchTable($sql, $assoc = FALSE, $params = array())
    {
        $this->queries[] = array($sql, $params);
        return $this->rows;
    }

    function genQuery($sql, $params = array())
    {
        $this->queries[] = array($sql, $params);
        return TRUE;
    }

    function getLastInsertId()
    {
        return $this->lastId;
    }
}

/* ------------------------------------------------------------ entorno */

if (!is_dir($framework)) {
    check("framework checkout found at $framework", FALSE, 'set AGENDA_FRAMEWORK');
    exit(1);
}

$scratch = sys_get_temp_dir().'/agenda-test-'.bin2hex(random_bytes(6));
mkdir($scratch, 0700);
/* sustitutos de TTS con flite (calendarutils.lib.php respeta las definiciones previas) */
file_put_contents("$scratch/flite", "#!/bin/sh\nexit 0\n"); chmod("$scratch/flite", 0755);
file_put_contents("$scratch/tlania-tts.agi", "");
define('CALENDAR_FLITE', "$scratch/flite");
define('CALENDAR_TTS_AGI', "$scratch/tlania-tts.agi");
/* picotts.agi se incluye con el módulo announcement de tlaniaPBX; pico2wave no está
 * empaquetado para EL10: el AGI por sí solo no debe seleccionar picotts (llamadas silenciosas) */
file_put_contents("$scratch/picotts.agi", "");
define('CALENDAR_PICOTTS_AGI', "$scratch/picotts.agi");
define('CALENDAR_PICO2WAVE', "$scratch/no-pico2wave");
/* sin Piper: estas pruebas fijan los motores anteriores (Piper en calendar_piper_reminder_test.php) */
define('CALENDAR_PIPER', "$scratch/no-piper");
register_shutdown_function(function () use ($scratch) {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($scratch, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        ($f->isDir() && !$f->isLink()) ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($scratch);
});

// Raíz de documentos: bibliotecas del framework + estos módulos; configuración simulada
$docroot = "$scratch/html";
mkdir($docroot);
symlink("$framework/libs", "$docroot/libs");
mkdir("$docroot/configs");
file_put_contents("$docroot/configs/default.conf.php",
    "<?php\nglobal \$arrConf;\n\$arrConf['tlania_dbdir'] = '$scratch';\n".
    "\$arrConf['tlania_dsn']['acl'] = 'sqlite3:///$scratch/acl.db';\n".
    "\$arrConf['tlania_dsn']['settings'] = 'sqlite3:///$scratch/settings.db';\n\$arrConf['basePath'] = '$docroot';\n");
// GUI language lookup (get_language): settings.db, languages.conf.php, lang/en.lang
$pdo = new PDO("sqlite:$scratch/settings.db");
$pdo->exec("CREATE TABLE settings (key VARCHAR(32), value VARCHAR(32))");
$pdo->exec("INSERT INTO settings (key, value) VALUES ('language', 'en')");
$pdo = NULL;
file_put_contents("$docroot/configs/languages.conf.php", "<?php\n\$languages = array('en' => 'English', 'es' => 'Español');\n");
mkdir("$docroot/lang");
file_put_contents("$docroot/lang/en.lang", "<?php\nglobal \$arrLang;\n\$arrLang = array();\n");
mkdir("$docroot/modules");
symlink("$modules/address_book", "$docroot/modules/address_book");
symlink("$modules/calendar", "$docroot/modules/calendar");
$_SERVER['DOCUMENT_ROOT'] = $docroot;
chdir($docroot);

require_once "$framework/libs/misc.lib.php";
require_once "$framework/libs/paloSantoDB.class.php";
$_SESSION = array();

$libsLoaded = FALSE;
section('load', function () use ($modules, &$libsLoaded) {
    $ok = require_if("$modules/address_book/libs/agendaSecurity.lib.php");
    require_once "$modules/address_book/libs/paloSantoAdressBook.class.php";
    $ok = require_if("$modules/calendar/libs/agendaMailer.class.php") && $ok;
    require_once "$modules/calendar/libs/paloSantoCalendar.class.php";
    require_once "$modules/calendar/libs/calendarutils.lib.php";
    $libsLoaded = $ok && class_exists('paloAdressBook') && class_exists('paloSantoCalendar');
    check('address book and calendar libraries load without the real AGI library', $libsLoaded);
});
if (!$libsLoaded) { echo "$failures FAILED\n"; exit(1); }

$abIndex = "$modules/address_book/index.php";
$calIndex = "$modules/calendar/index.php";

/* ------------------------------------------------------------ click-to-call */

section('click-to-call', function () {
    $ab = new paloAdressBook(new FakeDB());

    ami_reset();
    $ok = $ab->Call2Phone('101', '5551234', 'PJSIP/101', 'Alice');
    check('call: returns true', $ok === TRUE);
    check('call: connects to 127.0.0.1 as admin with events off',
        $GLOBALS['ami_log'] == array('connect 127.0.0.1 admin events=off'), implode(', ', $GLOBALS['ami_log']));
    check('call: sends one Originate', ami_action_names() == array('Originate'), implode(', ', ami_action_names()));
    $p = count($GLOBALS['ami_actions']) ? $GLOBALS['ami_actions'][0][1] : array();
    check('call: Originate rings the own device and dials the number in from-internal',
        isset($p['Channel'], $p['Exten'], $p['Context'], $p['Priority'])
        && $p['Channel'] === 'PJSIP/101' && $p['Exten'] === '5551234'
        && $p['Context'] === 'from-internal' && $p['Priority'] == 1, json_encode($p));
    check('call: Originate is asynchronous with the user callerid',
        isset($p['Async'], $p['CallerID']) && $p['Async'] === 'true' && $p['CallerID'] === 'Alice <101>',
        json_encode($p));

    foreach (array("5551234\r\nAction: Command" => 'CRLF in the number', "5551234\n" => 'trailing newline',
                   '555 1234' => 'space', '' => 'empty number', '+5551234' => 'plus sign') as $bad => $why) {
        ami_reset();
        $ok = $ab->Call2Phone('101', $bad, 'PJSIP/101', 'Alice');
        check("call: $why refused before any AMI request", $ok === FALSE && count($GLOBALS['ami_actions']) == 0);
    }
    ami_reset();
    $ok = $ab->Call2Phone('101', '5551234', "PJSIP/101\r\nAction: Hangup", 'Alice');
    check('call: hostile device refused before any AMI request', $ok === FALSE && count($GLOBALS['ami_actions']) == 0);
    ami_reset();
    $ok = $ab->Call2Phone("101\r\n", '5551234', 'PJSIP/101', 'Alice');
    check('call: hostile origin refused before any AMI request', $ok === FALSE && count($GLOBALS['ami_actions']) == 0);

    ami_reset();
    $ab->Call2Phone('101', '*97', 'PJSIP/101', "Evil\r\nAction: Command <x>");
    check('call: feature codes (*, #) are dialable', ami_action_names() == array('Originate'));
    check('call: callerid name without line breaks or angle brackets', ami_values_clean()
        && strpos($GLOBALS['ami_actions'][0][1]['CallerID'], '<x>') === FALSE,
        json_encode($GLOBALS['ami_actions']));

    ami_reset();
    $GLOBALS['ami_connect_ok'] = FALSE;
    $ok = $ab->Call2Phone('101', '5551234', 'PJSIP/101', 'Alice');
    check('call: AMI connection failure returns false with a message',
        $ok === FALSE && is_string($ab->errMsg) && $ab->errMsg !== '' && count($GLOBALS['ami_actions']) == 0);
});

/* ----------------------------------------------------------------- transferencia */

section('transfer', function () {
    $ab = new paloAdressBook(new FakeDB());
    $channels = array(
        array('Channel' => 'PJSIP/1010-00000005', 'BridgeId' => 'b2'),
        array('Channel' => 'PJSIP/300-00000006', 'BridgeId' => 'b2'),
        array('Channel' => 'PJSIP/101-00000001', 'BridgeId' => 'b1'),
        array('Channel' => 'PJSIP/trunk-00000002', 'BridgeId' => 'b1'),
    );

    ami_reset($channels);
    $ok = $ab->TransferCall('101', '5551234', 'PJSIP/101');
    check('transfer: returns true', $ok === TRUE);
    check('transfer: CoreShowChannels then Redirect', ami_action_names() == array('CoreShowChannels', 'Redirect'),
        implode(', ', ami_action_names()));
    $r = (count($GLOBALS['ami_actions']) == 2) ? $GLOBALS['ami_actions'][1][1] : array();
    check('transfer: the bridged peer (not PJSIP/1010) is redirected to the number in from-internal',
        $r == array('Channel' => 'PJSIP/trunk-00000002', 'Exten' => '5551234',
                    'Context' => 'from-internal', 'Priority' => 1), json_encode($r));
    check('transfer: no shell command, no Command action', !in_array('Command', ami_action_names()));

    ami_reset(array(array('Channel' => 'PJSIP/101-00000001', 'BridgeId' => '')));
    $ok = $ab->TransferCall('101', '5551234', 'PJSIP/101');
    check('transfer: no bridged call → false, nothing redirected',
        $ok === FALSE && !in_array('Redirect', ami_action_names()));

    ami_reset($channels);
    $ok = $ab->TransferCall('101', "5551234\r\nAction: Command", 'PJSIP/101');
    check('transfer: CRLF in the number refused before any AMI request', $ok === FALSE && count($GLOBALS['ami_actions']) == 0);

    ami_reset(array(array('Channel' => 'PJSIP/101-00000001', 'BridgeId' => 'b1'),
                    array('Channel' => "PJSIP/x\r\nAction: Hangup", 'BridgeId' => 'b1')));
    $ok = $ab->TransferCall('101', '5551234', 'PJSIP/101');
    check('transfer: a malformed peer channel name is never sent', $ok === FALSE && ami_values_clean());
});

/* ------------------------------------------------------------------ cidname */

section('cidname', function () {
    ami_reset();
    check('cidname: invalid number → nothing sent', paloAdressBook::setCidName("555\n1", 'Bob') === FALSE
        && count($GLOBALS['ami_actions']) == 0);
    ami_reset();
    paloAdressBook::setCidName('5551234', "Bob \"B\"\r\nAction: Command");
    check('cidname: DBPut cidname/5551234 without line breaks or quotes',
        ami_action_names() == array('DBPut') && ami_values_clean()
        && $GLOBALS['ami_actions'][0][1]['Family'] === 'cidname'
        && $GLOBALS['ami_actions'][0][1]['Key'] === '5551234'
        && strpos($GLOBALS['ami_actions'][0][1]['Val'], '"') === FALSE, json_encode($GLOBALS['ami_actions']));
    ami_reset();
    paloAdressBook::delCidName('5551234');
    check('cidname: DBDel on delete', ami_action_names() == array('DBDel'));
});

/* Un contacto privado es propio de un usuario: no debe establecer (ni borrar) el
 * nombre del llamante entrante que ven todos los usuarios (cidname/<número>, global). */
section('cidname private contacts', function () use ($abIndex) {
    if (!load_functions($abIndex, array('setASTDBcidname', 'delASTDBcidname'))) {
        check('cidname helpers loaded', FALSE); return;
    }
    ami_reset();
    setASTDBcidname(NULL, array('name' => 'Eve', 'last_name' => 'X', 'telefono' => '5551234', 'status' => 'isPrivate'));
    check('private contact: no global caller name set', count($GLOBALS['ami_actions']) == 0, json_encode($GLOBALS['ami_actions']));
    ami_reset();
    delASTDBcidname(NULL, array('telefono' => '5551234', 'status' => 'isPrivate'));
    check('private contact: global caller name not deleted', count($GLOBALS['ami_actions']) == 0);
    ami_reset();
    setASTDBcidname(NULL, array('name' => 'Bob', 'last_name' => 'Y', 'telefono' => '5551234', 'status' => 'isPublic'));
    check('public contact: global caller name set', ami_action_names() == array('DBPut'));
    ami_reset();
    delASTDBcidname(NULL, array('telefono' => '5551234', 'status' => 'isPublic'));
    check('public contact: global caller name deleted', ami_action_names() == array('DBDel'));
    $src = file_get_contents($abIndex);
    check('every setASTDBcidname call passes the contact status',
        preg_match_all('/setASTDBcidname\(\$dsn_agi_manager,\s*array\(/', $src) === preg_match_all("/setASTDBcidname\\(\\\$dsn_agi_manager,\\s*array\\([^)]*'status'\\s*=>/", $src));
});

/* --------------------------------------------------------------------- CSRF */

section('csrf', function () use ($abIndex, $calIndex) {
    $_SESSION = array();
    check('csrf: no token in the session is never valid', agendaCsrfValid('') === FALSE && agendaCsrfValid('x') === FALSE);
    $token = agendaCsrfToken();
    check('csrf: token is 64 hex characters and stable', preg_match('/^[0-9a-f]{64}$/D', $token) === 1
        && agendaCsrfToken() === $token);
    check('csrf: right token valid, wrong or non-string refused', agendaCsrfValid($token)
        && !agendaCsrfValid(strrev($token)) && !agendaCsrfValid(array($token)) && !agendaCsrfValid(NULL));
    check('csrf: hidden input carries the token', strpos(agendaCsrfInput(), "value='$token'") !== FALSE);

    if (!load_functions($abIndex, array('addressBookCsrfGuard'))) return;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    foreach (array('save', 'commit', 'delete', 'call2phone', 'transfer_call') as $action) {
        $_POST = array();
        $no = addressBookCsrfGuard($action);
        $_POST = array('agenda_csrf' => 'forged');
        $bad = addressBookCsrfGuard($action);
        $_POST = array('agenda_csrf' => $token);
        $good = addressBookCsrfGuard($action);
        check("csrf: $action rejected without or with a wrong token, accepted with it",
            is_string($no) && is_string($bad) && is_null($good));
    }
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_POST = array();
    $_GET = array('agenda_csrf' => $token);
    check('csrf: call2phone by GET rejected even with the token', is_string(addressBookCsrfGuard('call2phone')));
    check('csrf: read-only actions need no token', is_null(addressBookCsrfGuard('report'))
        && is_null(addressBookCsrfGuard('show')) && is_null(addressBookCsrfGuard('download_csv')));
    $_GET = array();

    if (!load_functions($calIndex, array('calendarPreviewGuard'))) return;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_POST = array('agenda_csrf' => $token);
    check('csrf: previewtts by GET rejected', is_string(calendarPreviewGuard()));
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = array();
    check('csrf: previewtts POST without token rejected', is_string(calendarPreviewGuard()));
    $_POST = array('agenda_csrf' => $token);
    check('csrf: previewtts POST with token accepted', is_null(calendarPreviewGuard()));

    // REST: la sesión del navegador necesita la cabecera, los clientes de API con Basic no
    $_POST = array();
    $_SESSION = array('agenda_csrf' => $token);
    check('csrf: REST without a GUI session (HTTP Basic) is not affected', agendaRestCsrfValid() === TRUE);
    $_SESSION['tlania_user'] = 'alice';
    check('csrf: REST with a GUI session and no header rejected', agendaRestCsrfValid() === FALSE);
    $_SERVER['HTTP_X_CSRF_TOKEN'] = 'forged';
    check('csrf: REST with a wrong header rejected', agendaRestCsrfValid() === FALSE);
    $_SERVER['HTTP_X_CSRF_TOKEN'] = $token;
    check('csrf: REST with the X-CSRF-Token header accepted', agendaRestCsrfValid() === TRUE);
    unset($_SERVER['HTTP_X_CSRF_TOKEN']);
    $_SESSION = array();
});

/* ------------------------------------------------- destinos de recordatorio */

section('reminder policy', function () use ($scratch) {
    $db = new FakeDB();
    $db->devices = array('101', '102');
    check('policy: an extension of the devices table is internal', agendaIsInternalExtension($db, '102'));
    check('policy: an external number is not', !agendaIsInternalExtension($db, '5551234'));
    check('policy: a trailing newline or non-digits are not', !agendaIsInternalExtension($db, "101\n")
        && !agendaIsInternalExtension($db, '10*') && !agendaIsInternalExtension($db, NULL));

    @mkdir("$scratch/tpl"); @mkdir("$scratch/spool"); @mkdir("$scratch/spool/outgoing");
    $cal = new paloSantoCalendar(new FakeDB(), 5, "$scratch/tpl", "$scratch/spool/outgoing");
    $cal->reminderValidator = function ($n) use ($db) { return agendaIsInternalExtension($db, $n); };
    $ev = $cal->nuevoEvento();
    $thrown = FALSE;
    try { $ev->asignarRecordatorio('5551234', 'hello', 10); }
    catch (InvalidCalendarReminderException $e) { $thrown = TRUE; }
    check('policy: a reminder to an external number is refused', $thrown);
    $thrown = FALSE;
    try { $ev->asignarRecordatorio("101\n", 'hello', 10); }
    catch (InvalidCalendarReminderException $e) { $thrown = TRUE; }
    check('policy: a reminder number with a newline is refused', $thrown);
    $thrown = FALSE;
    try { $ev->asignarRecordatorio('102', "hello\r\nSet: X=1", 10); }
    catch (InvalidCalendarReminderException $e) { $thrown = TRUE; }
    check('policy: reminder text with line breaks is refused', $thrown);
    $ev->asignarRecordatorio('102', 'hello', 10);
    check('policy: a reminder to another internal extension is accepted', $ev->reminder_callnum === '102');

    // llamada de prueba de TTS
    ami_reset(array(), array('DEVICE/101/dial' => 'PJSIP/101', 'AMPUSER/101/cidname' => 'Alice'));
    $msg = previewTTS('5551234', 'hello', $db);
    check('preview: external number refused, no AMI request', is_string($msg) && count($GLOBALS['ami_actions']) == 0);
    $msg = previewTTS("101\r\nAction: Command", 'hello', $db);
    check('preview: hostile number refused, no AMI request', is_string($msg) && count($GLOBALS['ami_actions']) == 0);
    $msg = previewTTS('101', "hi\r\nAction: Command", $db);
    check('preview: text with line breaks refused, no AMI request', is_string($msg) && count($GLOBALS['ami_actions']) == 0);
    // AMI separa las cabeceras Variable y los datos de la aplicación por comas: el texto TTS
    // nunca debe convertirse en variables adicionales ni en escrituras de funciones del dialplan
    check('preview: plain text data has no argument separators',
        function_exists('calendarTtsAppData') && calendarTtsAppData('', 'hi,CALLERID(num)=5551234|x') === 'hi CALLERID(num)=5551234 x');
    check('preview: picotts data keeps the text quoted without commas',
        function_exists('calendarTtsAppData') && calendarTtsAppData('AGI', 'hi,there', 'en-US') === 'picotts.agi,"hi there",en-US');
    check('preview: flite data runs tlania-tts.agi with the flite engine (EL10 has no festival)',
        function_exists('calendarTtsAppData') && calendarTtsAppData('FLITE', 'hi,there"x') === 'tlania-tts.agi,"hi there x",flite,'.base64_encode(CALENDAR_FLITE).',');
    $cu = file_get_contents(dirname(__DIR__).'/modules/calendar/libs/calendarutils.lib.php');
    // AG-1: el mensaje sin motor nombra Piper, el motor de la distribución (calendar_piper_reminder_test.php)
    // S8: Festival ya no se usa; flite es el último respaldo
    check('preview: flite is the last fallback (no Festival) and the error message names Piper',
        strpos($cu, "calendarTtsAppData('FLITE'") !== false
        && strpos($cu, 'isFestivalActive') === false
        && strpos($cu, 'install the Piper voice engine') !== false);
    $src = file_get_contents(dirname(__DIR__).'/modules/calendar/libs/calendarutils.lib.php');
    check('preview: no Variable header built from the TTS text', strpos($src, '"TTS=$tts"') === FALSE);
});

/* --------------------------------------------------------------- archivos de llamada */

section('mail sender', function () {
    check('mail: sender for a single-label hostname is valid',
        function_exists('calendarMailSender') && filter_var(calendarMailSender('tlania'), FILTER_VALIDATE_EMAIL) !== FALSE);
    check('mail: sender for localhost is valid',
        function_exists('calendarMailSender') && filter_var(calendarMailSender('localhost'), FILTER_VALIDATE_EMAIL) !== FALSE);
    check('mail: sender keeps a dotted hostname',
        function_exists('calendarMailSender') && calendarMailSender('pbx.example.com') === 'noreply@pbx.example.com');
    check('mail: hostile hostname replaced',
        function_exists('calendarMailSender') && calendarMailSender("a\r\nBcc: x") === 'noreply@localhost.localdomain');
});

section('call files', function () use ($scratch) {
    $db = new FakeDB();
    $db->devices = array('101');
    $cal = new paloSantoCalendar(new FakeDB(), 5, "$scratch/tpl", "$scratch/spool/outgoing");
    $cal->reminderValidator = function ($n) use ($db) { return agendaIsInternalExtension($db, $n); };

    $start = time() + 7200;
    $ev = $cal->nuevoEvento();
    $ev->title = 'Meeting';
    $ev->timestamp_start = $start;
    $ev->timestamp_end = $start + 3600;
    $ev->asignarRecordatorio('101', 'Hello "boss" \\ bye', 10);
    $ev->guardarEvento();

    $file = "$scratch/spool/outgoing/event_7_0.call";
    check('callfile: created in the outgoing directory as event_<id>_<n>.call', is_file($file));
    $c = is_file($file) ? file_get_contents($file) : '';
    check('callfile: calls the internal extension through from-internal',
        strpos($c, "Channel: Local/101@from-internal\n") === 0, $c);
    check('callfile: mtime is the call time (10 minutes before the event)',
        is_file($file) && filemtime($file) == $start - 600);
    /* Festival no está disponible en la línea AlmaLinux 10: con flite y tlania-tts.agi instalados,
     * el recordatorio los usa (antes escribía Application: Festival, por lo que la llamada de
     * recordatorio de un servidor real no tenía audio), el mismo motor que la vista previa de TTS. */
    check('engine: picotts.agi without pico2wave is not used (flite chosen)', function_exists('calendarTtsEngine') && calendarTtsEngine() === 'FLITE');
    check('callfile: flite through tlania-tts.agi when installed (not Festival)',
        strpos($c, "Application: AGI\nData: tlania-tts.agi,\"Hello boss bye\",flite,".base64_encode(CALENDAR_FLITE).",\n") !== FALSE, $c);
    check('callfile: TTS text without quotes or backslashes', strpos($c, 'boss') !== FALSE
        && strpos($c, '"boss"') === FALSE && strpos($c, '\\') === FALSE, $c);
    $left = glob("$scratch/spool/tmp/*");
    check('callfile: no temporary file left behind', is_array($left) && count($left) == 0, implode(', ', (array)$left));

    // un recordatorio almacenado antes de la política (número externo) no se vuelve a crear
    $old = new paloSantoCalendarEvent(new FakeDB(), 5, "$scratch/tpl", "$scratch/spool/outgoing", array(
        'id' => 8, 'uid' => 5, 'starttime' => date('Y-m-d H:i', $start), 'endtime' => date('Y-m-d H:i', $start + 3600),
        'subject' => 'Old', 'description' => '', 'color' => '#3366CC', 'eventtype' => 1,
        'asterisk_call' => 'on', 'call_to' => '0015551234', 'recording' => 'x', 'reminderTimer' => 10,
        'notification' => 'off', 'emails_notification' => ''));
    $old->reminderValidator = $cal->reminderValidator;
    $old->guardarEvento();
    check('callfile: stored external reminder is not called again', !is_file("$scratch/spool/outgoing/event_8_0.call"));

    $ev->borrarEvento();
    check('callfile: deleting the event removes its call files', !is_file($file));
});

/* ------------------------------------------------------------------- iCal */

section('ical', function () use ($scratch) {
    $cal = new paloSantoCalendar(new FakeDB(), 5, "$scratch/tpl", "$scratch/spool/outgoing");
    $ev = $cal->nuevoEvento();
    $ev->title = "a;b,c\\d\nBEGIN:VEVENT";
    check('ical: SUMMARY text escaped on one line', $ev->ical_title === 'a\\;b\\,c\\\\d\\nBEGIN:VEVENT', $ev->ical_title);
});

/* ------------------------------------------------------------------ correo */

section('mailer', function () use ($scratch) {
    $m = new AgendaMailer();
    $ics = "BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n";
    $att = array(array('name' => 'icalout.ics', 'type' => 'text/calendar', 'content' => $ics));

    check('mailer: CRLF in the recipient refused',
        is_null($m->buildMessage('noreply@pbx.example', 'PBX', "a@example.com\r\nBcc: evil@example.net", '', 's', 'b')));
    check('mailer: CRLF in the sender refused',
        is_null($m->buildMessage("noreply@pbx\nBcc: x@y.z", 'PBX', 'a@example.com', '', 's', 'b')));
    check('mailer: invalid recipient refused', is_null($m->buildMessage('noreply@pbx.example', '', 'not-an-address', '', 's', 'b')));

    $msg = $m->buildMessage('noreply@pbx.example', "Alice\r\nBcc: evil@example.net", 'bob@example.com',
        'Bob', "New event: Hi\r\nBcc: evil@example.net", '<b>x</b>', $att);
    check('mailer: message built', is_string($msg));
    $msg = (string)$msg;
    list($head) = explode("\n\n", $msg, 2);
    check('mailer: no injected header line', !preg_match('/^Bcc:/mi', $head), $head);
    check('mailer: To and From headers', preg_match('/^To: "Bob" <bob@example\.com>$/m', $head) === 1
        && preg_match('/^From: .*<noreply@pbx\.example>$/m', $head) === 1, $head);
    check('mailer: multipart/mixed with the base64 .ics attachment',
        strpos($head, 'Content-Type: multipart/mixed; boundary=') !== FALSE
        && strpos($msg, 'Content-Disposition: attachment; filename="icalout.ics"') !== FALSE
        && strpos($msg, chunk_split(base64_encode($ics), 76, "\n")) !== FALSE);
    $u = $m->buildMessage('noreply@pbx.example', 'José', 'bob@example.com', '', 'Reunión', 'x');
    check('mailer: non-ASCII subject is RFC 2047 encoded', preg_match('/^Subject: =\?UTF-8\?[BQ]\?/mi', (string)$u) === 1);

    $out = "$scratch/sent.eml";
    $m->sendmail = array('/bin/sh', '-c', 'cat > "$0"', $out);
    check('mailer: send pipes the message to the sendmail argv',
        $m->send('noreply@pbx.example', 'PBX', 'bob@example.com', 'Bob', 'S', 'B') === TRUE
        && is_file($out) && strpos(file_get_contents($out), 'To: "Bob" <bob@example.com>') !== FALSE);
    $m->sendmail = array('/bin/sh', '-c', 'cat >/dev/null; exit 75');
    check('mailer: a failing sendmail returns false',
        $m->send('noreply@pbx.example', 'PBX', 'bob@example.com', '', 'S', 'B') === FALSE && is_string($m->errMsg));
    check('mailer: an invalid recipient is never handed to sendmail',
        $m->send('noreply@pbx.example', 'PBX', "x@y.z\nBcc: a@b.c", '', 'S', 'B') === FALSE);
});

/* -------------------------------------------------------------- exportación CSV */

section('csv export', function () use ($abIndex) {
    if (!load_functions($abIndex, array('addressBookCsvHeader', 'addressBookCsv'))) return;
    $csv = addressBookCsv(array(
        array('name' => '=HYPERLINK("http://x")', 'last_name' => 'O"Neil', 'telefono' => '5551234',
              'email' => 'a@b.c', 'notes' => "line1\nline2, more", 'status' => 'isPrivate', 'company' => '@SUM(A1)'),
    ));
    $lines = explode("\r\n", $csv);
    check('csv: header row is the import format', strpos($lines[0], '"Name","Last Name","Work\'s Phone Number"') === 0, $lines[0]);
    $h = fopen('php://memory', 'w+');
    fwrite($h, $csv);
    rewind($h);
    $head = fgetcsv($h, 0, ',', '"', '');
    $row = fgetcsv($h, 0, ',', '"', '');
    fclose($h);
    check('csv: 16 columns', is_array($head) && count($head) == 16 && is_array($row) && count($row) == 16);
    check('csv: formulas neutralized with a leading quote',
        $row[0] === "'=HYPERLINK(\"http://x\")" && $row[11] === "'@SUM(A1)", json_encode($row));
    check('csv: quotes, commas and newlines survive a round trip',
        $row[1] === 'O"Neil' && $row[14] === "line1\nline2, more" && $row[2] === '5551234', json_encode($row));
});

/* ---------------------------------------------------------------- MicroSIP */

section('microsip', function () use ($abIndex) {
    if (!load_functions($abIndex, array('addressBookMicrosip'))) return;
    $db = new FakeDB();
    $db->rows = array(array('firstname' => 'Ann', 'lastname' => 'Lee', 'number' => '5551234',
        'phone' => '', 'mobile' => '', 'email' => 'ann@x.y'));
    $ast = new FakeDB();
    $ast->rows = array(array('name' => 'Alice', 'extension' => '101'));
    $json = addressBookMicrosip($db, $ast, 5);
    $sql = count($db->queries) ? $db->queries[0][0] : '';
    check('microsip: only the user\'s own and public contacts are queried',
        preg_match("/\\(iduser = \\? OR status = 'isPublic'\\)/", $sql) === 1 && $db->queries[0][1] === array(5), $sql);
    $d = json_decode((string)$json, TRUE);
    check('microsip: JSON with contacts and extensions', is_array($d) && count($d['items']) == 2
        && $d['items'][0]['number'] === '5551234' && $d['items'][0]['name'] === 'Ann Lee'
        && $d['items'][1]['number'] === '101' && $d['items'][1]['name'] === 'Alice', (string)$json);
    $db2 = new FakeDB();
    $json = addressBookMicrosip($db2, $ast, FALSE);
    check('microsip: unknown user gets no external contacts', count($db2->queries) == 0);
});

/* -------------------------------------------------------------- buzón de voz */

section('voicemail emails', function () use ($scratch) {
    file_put_contents("$scratch/voicemail.conf",
        "[default]\n100 => 1234,Short\n101 => 1234,Bob,bob@example.com,,attach=yes\n102 => 1234,NoMail,\n; 103 => x\n");
    $ab = new paloAdressBook(new FakeDB());
    $r = $ab->getMailsFromVoicemail("$scratch/voicemail.conf");
    check('voicemail: mailboxes with an email, short lines skipped', $r === array('101' => 'bob@example.com'), json_encode($r));
    check('voicemail: missing file → empty list', $ab->getMailsFromVoicemail("$scratch/none.conf") === array());
});

/* --------------------------------------------------- carga de clases de PHP 8 */

section('constructors', function () use ($docroot, $modules) {
    $cases = array(
        'SOAP_AddressBook' => "$modules/address_book/scenarios/SOAP_AddressBook.class.php",
        'SOAP_Calendar' => "$modules/calendar/scenarios/SOAP_Calendar.class.php",
    );
    foreach ($cases as $class => $file) {
        // una clase que no compila en PHP 8 es un error fatal: proceso propio
        // las advertencias del propio framework (sin /etc/amportal.conf en una
        // máquina de desarrollo) no se cuentan, solo las de este módulo
        $code = 'error_reporting(E_ALL); $w = array(); $fw = realpath($argv[3]);'.
            'set_error_handler(function ($n, $s, $f, $l) use (&$w, $fw) { if (strpos(realpath($f) ?: $f, $fw) === 0) return true;'.
            ' $w[] = "$s at ".basename($f).":$l"; return true; });'.
            '$_SERVER["DOCUMENT_ROOT"] = $argv[1]; chdir($argv[1]); $_SERVER["PHP_AUTH_USER"] = "alice";'.
            'require $argv[2];'.
            '$o = new '.$class.'(NULL);'.
            '$p = new ReflectionProperty($o, "core"); $core = $p->getValue($o);'.
            '$c = new ReflectionProperty($core, "_dbCache");'.
            'echo is_array($c->getValue($core)) ? "CONSTRUCTED" : "NOT CONSTRUCTED", "\n", get_class($core), "\n";'.
            'echo implode("\n", $w);';
        $out = array(); $rc = 0;
        exec(escapeshellarg(PHP_BINARY).' -r '.escapeshellarg($code).' '.escapeshellarg($docroot).' '.
            escapeshellarg($file).' '.escapeshellarg($GLOBALS['framework']).' 2>&1', $out, $rc);
        $core = str_replace('SOAP_', 'core_', $class);
        check("$class: loads on PHP 8 and its core_ constructor runs",
            $rc == 0 && isset($out[0], $out[1]) && $out[0] === 'CONSTRUCTED' && $out[1] === $core,
            implode("\n  ", $out));
        check("$class: no warnings while loading and constructing", $rc == 0 && count($out) == 2, implode("\n  ", $out));
    }
});

echo ($failures == 0) ? "ALL PASS\n" : "$failures FAILED\n";
exit($failures == 0 ? 0 : 1);
