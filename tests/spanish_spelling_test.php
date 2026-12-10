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
 * Ortografía de los catálogos en español de la Agenda.
 * A-15 (recorrido de alpha.6): la Libreta de Direcciones decía «Contacto en la compañia» (sin acento) en
 * Nuevo Contacto y en la vista de un contacto.
 *
 * Uso: php tests/spanish_spelling_test.php   (AGENDA_REPO=<copia> para probar otro árbol)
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
function catalog($file) {
    $arrLangModule = array();
    include $file;
    return $arrLangModule;
}

$es = catalog("$repo/modules/address_book/lang/es.lang");
check(($es['Contact person in your Company'] ?? '') === 'Contacto en la compañía',
    'la etiqueta dice «Contacto en la compañía»');

// ninguna traducción en español de la Agenda escribe «compañia» sin acento
foreach (glob("$repo/modules/*/lang/es.lang") as $file) {
    $bad = array_filter(catalog($file), function ($v) { return is_string($v) && preg_match('/compa[ñn]ia/iu', $v); });
    check(count($bad) === 0, basename(dirname(dirname($file))).': sin «compañia» sin acento'
        .(count($bad) ? ' ('.implode(', ', array_keys($bad)).')' : ''));
}

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
