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
 * Regresiones encontradas por la ejecución funcional de la GUI de la libreta de direcciones en
 * EL10 / PHP 8.5: al borrar un contacto se avisaba "Trying to access array offset on
 * true", y una imagen menor que la miniatura de 48x48 no dejaba miniatura
 * (el rename posterior al INSERT avisaba y la lista no mostraba foto).
 *
 * Uso: php tests/gui_fixes_test.php   (AGENDA_REPO=<copia> para probar otro árbol)
 * Termina con 1 cuando alguna verificación falla. Los archivos temporales van a un directorio temporal que se elimina al salir.
 */
error_reporting(E_ALL);
$msgs = array();
set_error_handler(function ($no, $str, $file, $line) {
    $GLOBALS['msgs'][] = "$str at ".basename($file).":$line";
    return TRUE;
});
$repo = getenv('AGENDA_REPO') ? getenv('AGENDA_REPO') : dirname(__DIR__);
$fails = 0;
function check($cond, $msg) {
    global $fails;
    echo ($cond ? 'PASS' : 'FAIL').": $msg\n";
    if (!$cond) $fails++;
}
function _tr($s) { return $s; }

/* Código fuente de una función de nivel superior de $file (mismo enfoque que agenda_test.php). */
function extract_function($file, $name)
{
    $tokens = token_get_all(file_get_contents($file));
    $n = count($tokens);
    for ($i = 0; $i < $n; $i++) {
        if (!is_array($tokens[$i]) || $tokens[$i][0] != T_FUNCTION) continue;
        $j = $i + 1;
        while ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] == T_WHITESPACE) $j++;
        if (!is_array($tokens[$j]) || $tokens[$j][1] !== $name) continue;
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

class GuiFakeDB {
    var $errMsg = '';
    function genQuery($q, $p = NULL) { return TRUE; }
}

// deleteContact(): sin advertencia, TRUE si tiene éxito
require_once "$repo/modules/address_book/libs/paloSantoAdressBook.class.php";
$ab = new paloAdressBook(new GuiFakeDB());
$msgs = array();
$r = $ab->deleteContact(5, 1);
check($r === TRUE && count($msgs) == 0, 'deleteContact returns TRUE without PHP warnings'.(count($msgs) ? ': '.implode('; ', $msgs) : ''));

// redimensionarImagen(): una imagen pequeña igualmente obtiene su archivo de miniatura
if (!function_exists('imagecreatetruecolor')) {
    echo "SKIP: php-gd not available\n";
} else {
    eval(extract_function("$repo/modules/address_book/index.php", 'redimensionarImagen'));
    $tmp = sys_get_temp_dir().'/agenda-gui-'.getmypid();
    @mkdir($tmp, 0700);
    register_shutdown_function(function () use ($tmp) { array_map('unlink', glob("$tmp/*")); @rmdir($tmp); });
    $img = imagecreatetruecolor(10, 10);
    imagepng($img, "$tmp/small.png");
    $img = imagecreatetruecolor(300, 150);
    imagepng($img, "$tmp/big.png");
    $msgs = array();
    check(redimensionarImagen("$tmp/small.png", "$tmp/small_Thumbnail.png", 48, 48) && is_file("$tmp/small_Thumbnail.png"),
        'small picture: thumbnail file is created');
    $s = getimagesize("$tmp/small_Thumbnail.png");
    check(is_array($s) && $s[0] == 10 && $s[1] == 10, 'small picture: thumbnail is not enlarged');
    check(redimensionarImagen("$tmp/small.png", "$tmp/small.png", 280, 200) && is_file("$tmp/small.png"),
        'small picture resized in place stays as is');
    check(redimensionarImagen("$tmp/big.png", "$tmp/big_Thumbnail.png", 48, 48), 'large picture: thumbnail created');
    $s = getimagesize("$tmp/big_Thumbnail.png");
    check(is_array($s) && $s[0] == 48 && $s[1] == 24, 'large picture: thumbnail scaled to 48 wide');
    check(count($msgs) == 0, 'no PHP warnings while resizing'.(count($msgs) ? ': '.implode('; ', $msgs) : ''));
}

// searchCalendarContacts(): paloACL recibe su DB por referencia; pasar
// "new paloDB()" directamente generaba "Only variables should be passed by reference"
class paloDB { var $errMsg = ''; function __construct($dsn) {} function fetchTable($q, $a = FALSE, $p = array()) { return array(); } }
class paloACL { function __construct(&$pDB) {} function getIdUser($u) { return 1; } }
$arrConf = array('tlania_dsn' => array('acl' => 'sqlite3:////x/acl.db'), 'dsn_conn_database3' => 'sqlite3:////x/ab.db');
eval(extract_function("$repo/modules/calendar/libs/calendarutils.lib.php", 'searchCalendarContacts'));
$msgs = array();
$r = searchCalendarContacts('gui', 'admin');
check($r === array() && count($msgs) == 0, 'searchCalendarContacts raises no PHP notice'.(count($msgs) ? ': '.implode('; ', $msgs) : ''));

// AGE-002: la confirmación de borrado es una pregunta con «¿?» y trato de usted
$arrLangModule = array();
include "$repo/modules/address_book/lang/es.lang";
check(isset($arrLangModule['Are you sure you wish to delete the contact.'])
    && $arrLangModule['Are you sure you wish to delete the contact.'] === '¿Está seguro de eliminar el contacto?',
    'AGE-002: delete confirmation is a question with opening and closing marks');

// AGE-003: al cambiar el directorio, el formulario se envía a una dirección con el
// select_directory_type elegido (antes conservaba el valor anterior en la barra)
$tpl = file_get_contents("$repo/modules/address_book/themes/default/filter_adress_book.tpl");
check(preg_match('/<select name="select_directory_type"[^>]*onchange="[^"]*this\.form\.action[^"]*select_directory_type=[^"]*this\.value[^"]*this\.form\.submit\(\)/', $tpl) === 1,
    'AGE-003: directory select rewrites select_directory_type in the form action before submitting');
// Comportamiento previo: el grid sigue construyendo su URL con el directorio mostrado
$idx = file_get_contents("$repo/modules/address_book/index.php");
check(strpos($idx, "'select_directory_type' => \$directory_type),") !== FALSE,
    'grid URL still carries the displayed directory type');

exit($fails > 0 ? 1 : 0);
