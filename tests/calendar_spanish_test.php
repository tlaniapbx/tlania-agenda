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
 * El calendario de la Agenda mostraba en inglés los meses («December 2026»), los días de las
 * columnas («MON»), los botones («today», «month», «week», «day») y el aviso al borrar un evento
 * («Are you sure this event should be removed?») aunque el resto de la página estuviera en
 * español (falla AGE-001 de la guía de capacitación).
 *
 * Uso: php tests/calendar_spanish_test.php   (AGENDA_REPO=<copia> para probar otro árbol)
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

// _tr() con el catálogo de la Agenda, como lo resuelve la interfaz con el idioma español
$arrLangModule = array();
include "$repo/modules/calendar/lang/es.lang";
$GLOBALS['ES'] = $arrLangModule;
function _tr($s) { return isset($GLOBALS['ES'][$s]) ? $GLOBALS['ES'][$s] : $s; }

$lib = "$repo/modules/calendar/libs/calendarlang.lib.php";
check(is_file($lib), 'existe libs/calendarlang.lib.php');
if (is_file($lib)) {
    require_once $lib;
    $l = calendar_fullcalendar_lang();
    check(isset($l['monthNames'][11]) && $l['monthNames'][11] === 'Diciembre', 'el mes 12 se llama «Diciembre»');
    check(count($l['monthNames']) === 12 && count($l['monthNamesShort']) === 12, 'doce meses, largos y cortos');
    check(isset($l['monthNamesShort'][0]) && $l['monthNamesShort'][0] === 'Ene', 'enero abreviado es «Ene»');
    check(isset($l['dayNames'][0]) && $l['dayNames'][0] === 'Domingo', 'la semana empieza en domingo («Domingo»), como espera FullCalendar');
    check(isset($l['dayNamesShort'][1]) && $l['dayNamesShort'][1] === 'Lun', 'lunes abreviado es «Lun»');
    check(isset($l['dayNamesShort'][3]) && $l['dayNamesShort'][3] === 'Mié', 'miércoles abreviado conserva el acento («Mié»)');
    check(isset($l['dayNamesMin'][6]) && $l['dayNamesMin'][6] === 'Sá', 'el calendario pequeño abrevia sábado como «Sá»');
    $b = isset($l['buttonText']) ? $l['buttonText'] : array();
    check(($b['today'] ?? '') === 'Hoy' && ($b['month'] ?? '') === 'Mes' && ($b['week'] ?? '') === 'Semana' && ($b['day'] ?? '') === 'Día',
        'botones Hoy, Mes, Semana y Día');
    // solo los textos que se ven, no las claves de las opciones de FullCalendar
    $all = '';
    array_walk_recursive($l, function ($v) use (&$all) { $all .= ' '.$v; });
    check(!preg_match('/\b(January|December|Sunday|Mon|today|month|week)\b/', $all), 'nada en inglés en los textos del calendario');
}

$index = file_get_contents("$repo/modules/calendar/index.php");
check(strpos($index, "'FULLCALENDAR'") !== false && strpos($index, 'calendar_fullcalendar_lang()') !== false,
    'index.php pasa los textos del calendario al navegador');
check(strpos($index, "'MSG_CONFIRM_DELETE_EVENT'") !== false, 'index.php pasa el aviso de borrar un evento');
$es = $GLOBALS['ES'];
check(isset($es['confirm_delete_event']) && strpos($es['confirm_delete_event'], '¿') === 0, 'el aviso de borrar está en español');

$js = file_get_contents("$repo/modules/calendar/themes/default/js/javascript.js");
check(strpos($js, 'Are you sure this event should be removed') === false, 'el aviso de borrar ya no está fijo en inglés');
check(preg_match('/fullCalendar\(\$\.extend\(\{/', $js) && strpos($js, "typeof arrLang_main != 'undefined' && arrLang_main['FULLCALENDAR']") !== false,
    'el calendario recibe los textos traducidos');

check(strpos($js, "monthNamesShort: fc.monthNamesShort") !== false && strpos($js, 'dayNamesMin: fc.dayNamesMin') !== false,
    'el calendario pequeño de la izquierda también recibe meses y días traducidos');

// QA-023: el diálogo «Crear Nuevo Evento» y el calendario pequeño dejaban textos de jQuery UI en inglés
// (botón de cerrar «Close», flechas «Prev»/«Next»)
if (is_file($lib)) {
    $l = calendar_fullcalendar_lang();
    check(($l['closeText'] ?? '') === 'Cerrar', 'el botón de cerrar del diálogo dice «Cerrar»');
    check(($l['prevText'] ?? '') === 'Anterior' && ($l['nextText'] ?? '') === 'Siguiente',
        'las flechas del calendario pequeño dicen «Anterior» y «Siguiente»');
}
check(strpos($js, 'prevText: fc.prevText') !== false && strpos($js, 'nextText: fc.nextText') !== false,
    'el calendario pequeño recibe las flechas traducidas');
check(preg_match('/\$\(\'#calendar_eventdialog\'\)\.dialog\(\{\s*autoOpen: false,[^}]*closeText: fc\.closeText/s', $js) === 1,
    'el diálogo de eventos recibe el texto de cerrar traducido');
// A-08 (recorrido de alpha.6): la fila de eventos de todo el día de las vistas Semana y Día decía «all-day»
if (is_file($lib)) {
    $l = calendar_fullcalendar_lang();
    check(($l['allDayText'] ?? '') === 'todo el día', 'la fila de todo el día dice «todo el día» en español');
}
$en = array();
$arrLangModule = array();
include "$repo/modules/calendar/lang/en.lang";
$en = $arrLangModule;
check(($en['all-day'] ?? '') === 'all-day', 'en inglés la fila de todo el día sigue diciendo «all-day»');

// en inglés los textos siguen siendo los de jQuery UI
$GLOBALS['ES'] = array();
if (is_file($lib)) {
    $l = calendar_fullcalendar_lang();
    check(($l['closeText'] ?? '') === 'Close' && ($l['prevText'] ?? '') === 'Prev' && ($l['nextText'] ?? '') === 'Next',
        'sin traducción quedan «Close», «Prev» y «Next», como antes');
    check(($l['allDayText'] ?? '') === 'all-day', 'sin traducción la fila de todo el día dice «all-day», como antes');
}

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
