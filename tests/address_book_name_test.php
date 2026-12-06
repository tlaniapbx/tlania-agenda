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
 * AGE-009 (registro de fallas de la interfaz, tlania-docs): en la Libreta de direcciones, directorio
 * externo, la columna Nombre mostraba el apellido antes del nombre («del Centro Papelería»). Se toma la
 * expresión que arma $displayName en modules/address_book/index.php y se evalúa con un contacto de prueba:
 *   - directorio externo: nombre, espacio y apellido («Papelería del Centro»);
 *   - directorio interno: la descripción de la extensión, sin cambios.
 *
 * Uso: php tests/address_book_name_test.php   (AGENDA_REPO=<copia> para probar otro árbol)
 * Termina con 1 cuando alguna verificación falla.
 */
error_reporting(E_ALL);
$repo = getenv('AGENDA_REPO') ? getenv('AGENDA_REPO') : dirname(__DIR__);
$fails = 0;
function check($cond, $msg) {
    global $fails;
    echo ($cond ? 'PASS' : 'FAIL').": $msg\n";
    if (!$cond) $fails++;
}

$src = file_get_contents("$repo/modules/address_book/index.php");
$found = preg_match('/\$displayName\s*=\s*(.*?);/s', $src, $m);
check($found === 1, 'modules/address_book/index.php builds $displayName for the Name column');
$expr = $found ? $m[1] : "''";

function display_name($expr, $directory_type, $adress_book) {
    return eval("return $expr;");
}

$contact = array('name' => 'Papelería', 'last_name' => 'del Centro', 'description' => '');
$got = display_name($expr, 'external', $contact);
check($got === 'Papelería del Centro', "external directory shows the first name before the last name (got «{$got}»)");

$extension = array('name' => '', 'last_name' => '', 'description' => 'Recepción');
$got = display_name($expr, 'internal', $extension);
check($got === 'Recepción', "internal directory still shows the extension description (got «{$got}»)");

echo $fails ? "RESULT: $fails failed\n" : "RESULT: all passed\n";
exit($fails ? 1 : 0);
