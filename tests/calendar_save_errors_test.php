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
 * T5-07: guardar un evento del calendario nunca falla en silencio.
 *
 * Cubre, por el recurso REST que usa el diálogo (CalendarEvent::HTTP_POST):
 *  - un evento sin recordatorio se guarda igual que antes (misma fila, sin archivo de llamada);
 *  - un evento con recordatorio y motor de texto a voz se guarda y programa la llamada;
 *  - sin motor de texto a voz el evento no se guarda y la respuesta explica por qué, en español;
 *  - un recordatorio a una extensión que no existe devuelve un mensaje completo en español;
 *  - un error interno de PHP devuelve un JSON de error (antes, una respuesta vacía que el
 *    diálogo no podía mostrar).
 * Y, en javascript.js, que el diálogo muestra un mensaje para cualquier respuesta de error
 * (JSON o no) y que una fecha o un color ilegibles no detienen el guardado sin aviso.
 *
 * Uso: php tests/calendar_save_errors_test.php
 *        AGENDA_REPO=<otra copia> php tests/calendar_save_errors_test.php
 *        AGENDA_FRAMEWORK=<directorio html del framework> php tests/calendar_save_errors_test.php
 * Necesita PDO SQLite (AGENDA_TEST_PHP_EXT=<a.so>:<b.so> carga extensiones extra en los procesos hijos). Las verificaciones de JavaScript en ejecución usan node cuando está
 * instalado (si no, se omiten y quedan las del código fuente).
 * Imprime una línea PASS/FAIL por aserción; termina con 1 cuando alguna aserción falla.
 */

error_reporting(E_ALL);

/* Proceso hijo: un POST al recurso de eventos como lo envía el diálogo, en su propio proceso (como
 * en el servidor: load_language() del framework solo funciona una vez por proceso). Imprime el
 * cuerpo de la respuesta en JSON, o la excepción que escapó del recurso. */
if ($argc == 6 && $argv[1] == '--post') {
    list(, , $scratch, $subject, $reminder, $callTo) = $argv;
    $docroot = "$scratch/html";
    define('CALENDAR_FLITE', "$scratch/flite");
    define('CALENDAR_TTS_AGI', "$scratch/tlania-tts.agi");
    define('CALENDAR_PICOTTS_AGI', "$scratch/no-picotts.agi");
    define('CALENDAR_PICO2WAVE', "$scratch/no-pico2wave");
    define('CALENDAR_PIPER', "$scratch/no-piper");
    $GLOBALS['acl_throws'] = ($subject == 'error-interno');
    $_SERVER['DOCUMENT_ROOT'] = $docroot;
    $_SERVER['PHP_AUTH_USER'] = 'qa';
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
    $_SESSION = array();
    chdir($docroot);
    require_once "$docroot/libs/misc.lib.php";
    global $arrConf;
    require "$docroot/configs/default.conf.php";
    require_once "$docroot/modules/calendar/scenarios/rest/CalendarEvent.class.php";
    $arrConf['dir_outgoing'] = "$scratch/spool/outgoing";
    $t = time() + 7200;
    $_POST = array(
        'startdate'      => gmdate('Y-m-d\TH:i:00.000\Z', $t),
        'enddate'        => gmdate('Y-m-d\TH:i:00.000\Z', $t + 3600),
        'subject'        => $subject,
        'description'    => 'prueba',
        'color'          => '#ffffff',
        'asterisk_call'  => $reminder ? 'true' : 'false',
        'recording'      => $reminder ? 'Esto es un recordatorio de prueba' : '',
        'call_to'        => $reminder ? $callTo : '',
        'reminder_timer' => '10',
    );
    ob_start();
    try {
        $body = (new CalendarEvent(array()))->URIObject()->HTTP_POST();
        $r = array('body' => $body);
    } catch (Throwable $e) {
        $r = array('exception' => get_class($e).': '.$e->getMessage());
    }
    $r['output'] = ob_get_clean();
    echo json_encode($r);
    exit(0);
}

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

if (!is_dir($framework)) {
    check("framework checkout found at $framework", FALSE, 'set AGENDA_FRAMEWORK');
    exit(1);
}

$scratch = sys_get_temp_dir().'/agenda-save-errors-'.bin2hex(random_bytes(6));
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

/* ------------------------------------------------------------------- entorno */

// Motor de texto a voz simulado: flite + tlania-tts.agi; sin picotts ni pico2wave
file_put_contents("$scratch/flite", "#!/bin/sh\nexit 0\n"); chmod("$scratch/flite", 0755);
file_put_contents("$scratch/tlania-tts.agi", "");

/* Raíz de documentos: bibliotecas del framework, salvo paloACL (usuario 3 con extensión 7101
 * y acceso al calendario) y paloConfig (la base de la PBX es asterisk.db en SQLite, con la
 * tabla devices). */
$docroot = "$scratch/html";
mkdir($docroot);
mkdir("$docroot/libs");
foreach (scandir("$framework/libs") as $f) {
    if ($f[0] == '.' || $f == 'paloSantoACL.class.php' || $f == 'paloSantoConfig.class.php') continue;
    symlink("$framework/libs/$f", "$docroot/libs/$f");
}
file_put_contents("$docroot/libs/paloSantoACL.class.php", '<?php
class paloACL {
    public $errMsg = "";
    function __construct($pDB) {}
    function getIdUser($user) { return 3; }
    function isUserAuthorizedById($id, $action, $resource) {
        if (!empty($GLOBALS["acl_throws"])) throw new Error("simulated internal failure");
        return TRUE;
    }
    function getUsers($id = NULL) { return array(array(3, "qa", "qa", "7101")); }
}
');
file_put_contents("$docroot/libs/paloSantoConfig.class.php", '<?php
class paloConfig {
    function __construct() {}
    function leer_configuracion($c = TRUE) {
        return array("AMPDBENGINE" => array("valor" => "sqlite3"), "AMPDBUSER" => array("valor" => "u"),
            "AMPDBPASS" => array("valor" => "p"), "AMPDBHOST" => array("valor" => "localhost"));
    }
}
');
mkdir("$docroot/configs");
file_put_contents("$docroot/configs/default.conf.php",
    "<?php\nglobal \$arrConf;\n\$arrConf['tlania_dbdir'] = '$scratch';\n".
    "\$arrConf['tlania_dsn']['acl'] = 'sqlite3:///$scratch/acl.db';\n".
    "\$arrConf['tlania_dsn']['settings'] = 'sqlite3:///$scratch/settings.db';\n\$arrConf['basePath'] = '$docroot';\n");
file_put_contents("$docroot/configs/languages.conf.php", "<?php\n\$languages = array('en' => 'English', 'es' => 'Español');\n");
mkdir("$docroot/lang");
file_put_contents("$docroot/lang/es.lang", "<?php\nglobal \$arrLang;\n\$arrLang = array();\n");
file_put_contents("$docroot/lang/en.lang", "<?php\nglobal \$arrLang;\n\$arrLang = array();\n");
mkdir("$docroot/modules");
symlink("$modules/calendar", "$docroot/modules/calendar");
symlink("$modules/address_book", "$docroot/modules/address_book");

// Interfaz en español; calendar.db con el esquema instalado y sus actualizaciones
$pdo = new PDO("sqlite:$scratch/settings.db");
$pdo->exec("CREATE TABLE settings (key VARCHAR(32), value VARCHAR(32))");
$pdo->exec("INSERT INTO settings (key, value) VALUES ('language', 'es')");
$pdo = new PDO("sqlite:$scratch/calendar.db");
foreach (array('install/calendar/1_schema.sql',
    'update/calendar/version_sql/1_2.0.0-1_2.0.0-22.sql',
    'update/calendar/version_sql/2_2.0.0-22_2.0.0-26.sql') as $f)
    $pdo->exec(file_get_contents("$repo/setup/db/$f"));
$pdo = new PDO("sqlite:$docroot/asterisk");
$pdo->exec("CREATE TABLE devices (id VARCHAR(20))");
$pdo->exec("INSERT INTO devices (id) VALUES ('7101')");
$pdo = NULL;
mkdir("$scratch/spool");
mkdir("$scratch/spool/outgoing");

/* POST al recurso de eventos en un proceso nuevo (mismas opciones -d e ini que esta prueba);
 * devuelve el cuerpo de la respuesta, o una cadena «EXCEPTION ...» si una excepción escapó. */
function post_event($subject, $reminder, $callTo = '7101')
{
    $args = array(PHP_BINARY);
    foreach (array('pdo_sqlite', 'sqlite3', 'mbstring') as $ext) {
        $so = ini_get('extension_dir').'/'.$ext.'.so';
        if (!extension_loaded($ext) && is_file($so)) $args[] = '-d extension='.$so;
    }
    foreach (explode(':', (string)getenv('AGENDA_TEST_PHP_EXT')) as $so) if ($so !== '') $args[] = '-d extension='.$so;
    $args = array_merge($args, array('-d', 'error_reporting=-1', '-d', 'display_errors=1', __FILE__, '--post',
        $GLOBALS['scratch'], $subject, $reminder ? '1' : '0', $callTo));
    $proc = proc_open($args, array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
    $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); proc_close($proc);
    $r = json_decode($out, TRUE);
    if (!is_array($r)) return 'EXCEPTION (no JSON from child) '.$out.$err;
    if (isset($r['exception'])) return 'EXCEPTION '.$r['exception'];
    if ($r['output'] !== '') $GLOBALS['php_messages'][] = 'output before the response: '.$r['output'];
    return $r['body'];
}

function event_row($subject)
{
    $pdo = new PDO('sqlite:'.$GLOBALS['scratch'].'/calendar.db');
    $st = $pdo->prepare('SELECT id, asterisk_call, recording, call_to, reminderTimer, color FROM events WHERE subject = ?');
    $st->execute(array($subject));
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r === FALSE ? NULL : $r;
}

function call_files($id)
{
    return glob($GLOBALS['scratch'].'/spool/outgoing/event_'.(int)$id.'_*.call');
}

function error_detail($body)
{
    if (!is_string($body)) return NULL;
    $j = json_decode($body, TRUE);
    return (is_array($j) && isset($j['error']['fd'])) ? $j['error']['fd'] : NULL;
}

/* ------------------------------------------------------------ sin recordatorio */

$r = post_event('sin-recordatorio', FALSE);
$row = event_row('sin-recordatorio');
check('an event without reminder is still created (201, body null)', $r === 'null', (string)$r);
check('an event without reminder keeps the same row (reminder off, empty fields)',
    $row === array('id' => $row['id'], 'asterisk_call' => 'off', 'recording' => '', 'call_to' => '',
        'reminderTimer' => '', 'color' => '#FFFFFF'), json_encode($row));
check('an event without reminder schedules no call', !is_null($row) && count(call_files($row['id'])) == 0);

/* -------------------------------------------------- recordatorio con motor de voz */

$r = post_event('con-recordatorio', TRUE);
$row = event_row('con-recordatorio');
check('an event with a reminder and a speech engine is created', $r === 'null', (string)$r);
check('the reminder is stored', !is_null($row) && $row['asterisk_call'] == 'on' && $row['call_to'] == '7101'
    && $row['recording'] == 'Esto es un recordatorio de prueba' && $row['reminderTimer'] == '10', json_encode($row));
check('the reminder call is scheduled', !is_null($row) && count(call_files($row['id'])) == 1);

/* ---------------------------------------------- extensión que no existe en la PBX */

$r = post_event('a-externo', TRUE, '5551234');
$fd = error_detail($r);
check('a reminder to a number that is not an extension is refused with a JSON error', !is_null($fd), (string)$r);
check('the refusal is all in Spanish', $fd === 'No se pudo programar el recordatorio - Los recordatorios solo pueden llamar a extensiones internas', (string)$fd);
check('the refused event is not stored', is_null(event_row('a-externo')));

/* --------------------------------------------------------- sin motor de texto a voz */

// alpha.6 no instala tlania-tts.agi (módulo tts retirado) ni pico2wave; festival no está activo;
// sin Piper el aviso nombra el motor de la distribución, no paquetes retirados (AG-1)
unlink("$scratch/tlania-tts.agi");
$r = post_event('sin-motor', TRUE);
$fd = error_detail($r);
check('without a speech engine the reminder is refused with a JSON error', !is_null($fd), (string)$r);
check('the refusal says the speech engine is missing, in Spanish',
    is_string($fd) && strpos($fd, 'La conversión de texto a voz no está disponible (instale el motor de voz Piper)') !== FALSE, (string)$fd);
check('without a speech engine the event is not stored and no call is scheduled',
    is_null(event_row('sin-motor')) && count(glob("$scratch/spool/outgoing/*.call")) == 1);
$r = post_event('sin-motor-sin-recordatorio', FALSE);
check('without a speech engine an event without reminder still saves', $r === 'null' && !is_null(event_row('sin-motor-sin-recordatorio')));
file_put_contents("$scratch/tlania-tts.agi", "");

/* ------------------------------------------------------------------ error interno */

$r = post_event('error-interno', FALSE);
check('an internal PHP error does not escape the REST resource', strpos((string)$r, 'EXCEPTION') !== 0, (string)$r);
$fd = error_detail($r);
check('an internal PHP error answers a JSON error with a Spanish message',
    is_string($fd) && strpos($fd, 'Error interno del servidor al guardar el evento') === 0, (string)$fd);

/* ---------------------------------------------------------------- JavaScript */

$js = (string)file_get_contents("$modules/calendar/themes/default/js/javascript.js");
check('js: no failure handler parses the response without a guard (JSON.parse threw on non-JSON answers)',
    strpos($js, 'JSON.parse(result.responseText)') === FALSE);
check('js: every REST failure handler shows its message through calendarAjaxErrorText()',
    preg_match_all('/alert\(calendarAjaxErrorText\(/', $js) == 6, (string)preg_match_all('/alert\(calendarAjaxErrorText\(/', $js));

$index = (string)file_get_contents("$modules/calendar/index.php");
foreach (array('MSG_SERVER_ERROR', 'MSG_SERVER_UNREACHABLE', 'MSG_ERROR_DATE_FORMAT', 'MSG_UNEXPECTED_ERROR') as $k)
    check("js: message $k is sent to the page", strpos($index, "'$k'") !== FALSE);

/* Código fuente de una función de nivel superior de javascript.js (de la palabra clave a la
 * llave de cierre en la columna 0). */
function js_function($js, $name)
{
    return preg_match('/^function '.preg_quote($name, '/').'\(.*?^\}/ms', $js, $m) ? $m[0] : '';
}

$node = trim((string)shell_exec('command -v node 2>/dev/null'));
if ($node === '') {
    echo "SKIP: node not installed, JavaScript runtime checks skipped\n";
} else {
    $prog = "var arrLang_main = {MSG_SERVER_ERROR: 'El servidor devolvió una respuesta inesperada (HTTP %s)',\n".
        " MSG_SERVER_UNREACHABLE: 'No se pudo contactar al servidor'};\n".
        js_function($js, 'calendarMessage')."\n".js_function($js, 'calendarAjaxErrorText')."\n".
        js_function($js, 'datehhmm')."\n".js_function($js, 'rgb2hex')."\n".
        "function run(f) { try { return f(); } catch (e) { return 'THROWS ' + e.message; } }\n".
        "console.log(JSON.stringify([\n".
        " run(function () { return calendarAjaxErrorText('No se pudo crear el evento', {status: 500, responseText: ''}); }),\n".
        " run(function () { return calendarAjaxErrorText('No se pudo crear el evento', {status: 502, responseText: '<html>Bad Gateway</html>'}); }),\n".
        " run(function () { return calendarAjaxErrorText('No se pudo crear el evento', {status: 0, responseText: undefined}); }),\n".
        " run(function () { return calendarAjaxErrorText('No se pudo crear el evento', {status: 400, responseText: '{\"error\":{\"fc\":\"PARAMERROR\",\"fm\":\"Invalid reminder\",\"fd\":\"Detalle\"}}'}); }),\n".
        " run(function () { return calendarAjaxErrorText('No se pudo obtener el evento', {status: 404, responseText: '{\"error\":\"No event was found\"}'}); }),\n".
        " run(function () { return datehhmm('10/12/2026 00:40'); }),\n".
        " run(function () { return rgb2hex('rgba(0, 0, 0, 0)'); }),\n".
        " run(function () { return rgb2hex('rgb(51, 102, 204)'); })\n".
        "]));\n";
    file_put_contents("$scratch/t.js", $prog);
    $out = json_decode((string)shell_exec(escapeshellarg($node).' '.escapeshellarg("$scratch/t.js").' 2>&1'), TRUE);
    if (!is_array($out)) $out = array_fill(0, 8, NULL);
    check('js: an empty error answer (PHP fatal) still gives a message with the HTTP code',
        $out[0] === 'No se pudo crear el evento: El servidor devolvió una respuesta inesperada (HTTP 500)', (string)$out[0]);
    check('js: an HTML error page gives a message with the HTTP code',
        $out[1] === 'No se pudo crear el evento: El servidor devolvió una respuesta inesperada (HTTP 502)', (string)$out[1]);
    check('js: no answer at all says the server could not be reached',
        $out[2] === 'No se pudo crear el evento: No se pudo contactar al servidor', (string)$out[2]);
    check('js: a JSON error shows the server detail', $out[3] === 'No se pudo crear el evento: Detalle', (string)$out[3]);
    check('js: a plain string error is shown', $out[4] === 'No se pudo obtener el evento: No event was found', (string)$out[4]);
    check('js: an unreadable date gives null instead of throwing', $out[5] === NULL, var_export($out[5], TRUE));
    check('js: a transparent color does not throw (server keeps the default)', $out[6] === '', var_export($out[6], TRUE));
    check('js: an rgb() color is still converted', $out[7] === '#3366cc', var_export($out[7], TRUE));
}

check('no PHP warnings/notices/deprecations', empty($php_messages), implode("\n  ", array_unique($php_messages)));

echo ($failures == 0) ? "ALL PASS\n" : "$failures FAILED\n";
exit($failures == 0 ? 0 : 1);
