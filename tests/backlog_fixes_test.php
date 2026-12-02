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
 * Pruebas de regresión de correcciones puntuales pendientes de la agenda:
 *  - core_AddressBook::updateContact() rechaza la libreta 'internal' (las entradas
 *    vienen de la PBX; la actualización escribía directory='external' sobre el contacto
 *    con el id de la extensión).
 *  - CSRF en REST: una petición sin sesión se rechaza cuando el navegador indica que
 *    es de otro sitio (Sec-Fetch-Site) o, sin esa cabecera, cuando su Origin es
 *    otro host; los clientes de API que no envían ninguna de las dos cabeceras siguen funcionando.
 *  - AgendaMailer: un nombre visible con comillas se codifica según RFC 2047 en lugar de
 *    terminar dentro de un quoted-string roto.
 *  - los ids de imagen de la libreta de direcciones ya no colisionan dentro de un mismo segundo.
 *
 * Uso: php tests/backlog_fixes_test.php
 *        AGENDA_REPO=<otra copia> php tests/backlog_fixes_test.php
 *        AGENDA_FRAMEWORK=<directorio html del framework> php tests/backlog_fixes_test.php
 * Imprime una línea PASS/FAIL por aserción; termina con 1 cuando alguna aserción falla.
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

$scratch = sys_get_temp_dir().'/agenda-backlog-'.bin2hex(random_bytes(6));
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

/* ------------------------------------------------------------------- libreta interna */

// Raíz de documentos: bibliotecas del framework + este módulo; core.class.php se ejecuta en su propio
// proceso (las advertencias del framework sin /etc/amportal.conf no son nuestras)
$docroot = "$scratch/html";
mkdir($docroot);
symlink("$framework/libs", "$docroot/libs");
mkdir("$docroot/configs");
file_put_contents("$docroot/configs/default.conf.php",
    "<?php\nglobal \$arrConf;\n\$arrConf['tlania_dbdir'] = '$scratch';\n".
    "\$arrConf['tlania_dsn']['acl'] = 'sqlite3:///$scratch/acl.db';\n".
    "\$arrConf['tlania_dsn']['settings'] = 'sqlite3:///$scratch/settings.db';\n\$arrConf['basePath'] = '$docroot';\n");
mkdir("$docroot/modules");
symlink("$modules/address_book", "$docroot/modules/address_book");

function update_contact_error($docroot, $type)
{
    $code = 'error_reporting(0); $_SERVER["DOCUMENT_ROOT"] = $argv[1]; chdir($argv[1]);'.
        '$_SERVER["PHP_AUTH_USER"] = "admin";'.
        'require $argv[1]."/modules/address_book/libs/core.class.php";'.
        '$c = new core_AddressBook();'.
        'try { $r = $c->updateContact("5", "1001", "A", "B", NULL, NULL, NULL, NULL, NULL, NULL, NULL,'.
        ' NULL, NULL, NULL, NULL, NULL, NULL, NULL, $argv[2]); } catch (Throwable $e) { $r = "EXC"; }'.
        'echo json_encode(array("r" => $r, "err" => $c->getError()));';
    $out = array(); $rc = 0;
    exec(escapeshellarg(PHP_BINARY).' -r '.escapeshellarg($code).' '.escapeshellarg($docroot).' '.
        escapeshellarg($type).' 2>&1', $out, $rc);
    return json_decode(implode("\n", $out), TRUE);
}

$res = update_contact_error($docroot, 'internal');
check('N1: updateContact on the internal book refused with PARAMERROR',
    is_array($res) && $res['r'] === FALSE && isset($res['err']['fc']) && $res['err']['fc'] === 'PARAMERROR'
    && stripos($res['err']['fd'], 'internal') !== FALSE, var_export($res, TRUE));
$res = update_contact_error($docroot, 'bogus');
check('unknown address book type still refused with PARAMERROR',
    is_array($res) && $res['r'] === FALSE && isset($res['err']['fc']) && $res['err']['fc'] === 'PARAMERROR',
    var_export($res, TRUE));
$res = update_contact_error($docroot, 'external');
check('external updates still go through the authorization check',
    is_array($res) && (!isset($res['err']['fc']) || $res['err']['fc'] !== 'PARAMERROR'), var_export($res, TRUE));

/* ------------------------------------------------------------------- CSRF en REST */

require_once "$modules/address_book/libs/agendaSecurity.lib.php";

function rest_csrf_case(array $server, array $session = array())
{
    foreach (array('HTTP_SEC_FETCH_SITE', 'HTTP_ORIGIN', 'HTTP_HOST', 'HTTP_X_CSRF_TOKEN') as $k) unset($_SERVER[$k]);
    foreach ($server as $k => $v) $_SERVER[$k] = $v;
    $_SESSION = $session;
    $_POST = array();
    return agendaRestCsrfValid();
}

$host = array('HTTP_HOST' => 'pbx.example:8443');
check('N4: API client without browser headers accepted (Basic auth)', rest_csrf_case($host) === TRUE);
check('N4: session-less cross-site browser request refused',
    rest_csrf_case($host + array('HTTP_SEC_FETCH_SITE' => 'cross-site')) === FALSE);
check('N4: session-less same-site (other subdomain) browser request refused',
    rest_csrf_case($host + array('HTTP_SEC_FETCH_SITE' => 'same-site')) === FALSE);
check('N4: session-less same-origin browser request accepted',
    rest_csrf_case($host + array('HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_ORIGIN' => 'https://pbx.example:8443')) === TRUE);
check('N4: user-initiated request (Sec-Fetch-Site none) accepted',
    rest_csrf_case($host + array('HTTP_SEC_FETCH_SITE' => 'none')) === TRUE);
check('N4: foreign Origin without Sec-Fetch-Site refused',
    rest_csrf_case($host + array('HTTP_ORIGIN' => 'https://evil.example')) === FALSE);
check('N4: Origin "null" without Sec-Fetch-Site refused',
    rest_csrf_case($host + array('HTTP_ORIGIN' => 'null')) === FALSE);
check('N4: matching Origin without Sec-Fetch-Site accepted',
    rest_csrf_case($host + array('HTTP_ORIGIN' => 'https://PBX.example:8443')) === TRUE);
// comportamiento existente: una sesión de la GUI aún necesita la cabecera X-CSRF-Token
$tok = str_repeat('a', 64);
check('REST with a GUI session and no header still rejected',
    rest_csrf_case($host + array('HTTP_SEC_FETCH_SITE' => 'same-origin'), array('tlania_user' => 'alice', 'agenda_csrf' => $tok)) === FALSE);
check('REST with a GUI session and the X-CSRF-Token header still accepted',
    rest_csrf_case($host + array('HTTP_X_CSRF_TOKEN' => $tok), array('tlania_user' => 'alice', 'agenda_csrf' => $tok)) === TRUE);
foreach (array('HTTP_SEC_FETCH_SITE', 'HTTP_ORIGIN', 'HTTP_HOST', 'HTTP_X_CSRF_TOKEN') as $k) unset($_SERVER[$k]);
$_SESSION = array();

/* ------------------------------------------------------------------- codificación del nombre visible */

require_once "$modules/calendar/libs/agendaMailer.class.php";

function decode_words($s)
{
    return iconv_mime_decode('X: '.$s, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
}

$a = AgendaMailer::formatAddress('bob@example.com', 'Bob "The Boss" Smith');
check('N3: quoted ASCII display name is an encoded-word, not a broken quoted-string',
    strpos($a, '=?UTF-8?') === 0 && substr_count($a, '"') === 0, $a);
check('N3: encoded display name decodes to the original', decode_words(substr($a, 0, strrpos($a, ' <'))) === 'X: Bob "The Boss" Smith', $a);
$a = AgendaMailer::formatAddress('bob@example.com', 'Ana "A" Muñoz');
check('N3: mixed ASCII/UTF-8 name with quotes fully encoded', strpos($a, '=?UTF-8?') === 0 && strpos($a, '"') === FALSE, $a);
$long = str_repeat('Ñandú "x" ', 12);
$enc = AgendaMailer::encodeText($long);
$ok = TRUE;
foreach (explode("\n", $enc) as $line) if (strlen(ltrim($line)) > 76) $ok = FALSE;
check('N3: long encoded text folded into words of at most 76 chars', $ok && decode_words($enc) === 'X: '.trim($long), $enc);
// comportamiento existente
check('plain ASCII display name still quoted as is', AgendaMailer::formatAddress('bob@example.com', 'Bob') === '"Bob" <bob@example.com>');
check('empty display name still gives a bare address', AgendaMailer::formatAddress('bob@example.com', '') === '<bob@example.com>');
check('non-ASCII subject still RFC 2047 encoded', decode_words(AgendaMailer::encodeText('Reunión')) === 'X: Reunión');

/* ------------------------------------------------------------------- ids de imagen */

$src = (string)@file_get_contents("$modules/address_book/index.php");
check('N5: new picture ids are not just the second-resolution timestamp',
    strpos($src, '$idImg = date("YmdHis");') === FALSE
    && preg_match('/\$idImg = date\("YmdHis"\)\.\'_\'\.bin2hex\(random_bytes\(\d+\)\);/', $src) === 1);

check('no PHP warnings/notices/deprecations', empty($php_messages), implode("\n  ", array_unique($php_messages)));

echo ($failures == 0) ? "ALL PASS\n" : "$failures FAILED\n";
exit($failures == 0 ? 0 : 1);
