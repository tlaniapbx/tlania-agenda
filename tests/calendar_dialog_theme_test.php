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
 * A-09 (recorrido de alpha.6): el diálogo «Nuevo Evento» del calendario usaba colores y controles fuera del
 * tema: botones celestes en las fechas y en el selector de color, «Guardar» y «Cancelar» blancos con texto
 * celeste (blancos sobre negro en tlania3), el selector «Recordar» nativo y el contador «140» suelto.
 * jQuery UI coloca el diálogo fuera de .neo-module-content, donde el tema no estiliza los controles; el
 * módulo marca el diálogo con una clase propia y le aplica los tokens del tema (--tl-*), que cambian solos
 * entre el modo claro y el oscuro.
 *
 * Uso: php tests/calendar_dialog_theme_test.php   (AGENDA_REPO=<copia> para probar otro árbol)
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

$js  = file_get_contents("$repo/modules/calendar/themes/default/js/javascript.js");
$css = file_get_contents("$repo/modules/calendar/themes/default/css/styles.css");
$tpl = file_get_contents("$repo/modules/calendar/themes/default/calendar_event_dialog.tpl");

/* reglas del CSS del módulo: selector => declaraciones (sin comentarios) */
function css_rules($css) {
    $css = preg_replace('#/\*.*?\*/#s', '', $css);
    preg_match_all('/([^{}]+)\{([^}]*)\}/', $css, $m, PREG_SET_ORDER);
    $rules = array();
    foreach ($m as $r) {
        foreach (explode(',', $r[1]) as $sel) {
            $sel = trim(preg_replace('/\s+/', ' ', $sel));
            $rules[$sel] = (isset($rules[$sel]) ? $rules[$sel] : '').$r[2];
        }
    }
    return $rules;
}
function rule_has($rules, $sel, $re) {
    return isset($rules[$sel]) && preg_match($re, $rules[$sel]) === 1;
}
$rules = css_rules($css);

check(preg_match('/\$\(\'#calendar_eventdialog\'\)\.dialog\(\{\s*autoOpen: false,[^}]*classes: \{\s*\'ui-dialog\': \'calendar-event-dialog\'/s', $js) === 1,
    'el diálogo de eventos lleva la clase calendar-event-dialog');
check(preg_match_all("/text: arrLang_main\['LBL_SAVE'\],\s*'class': 'calendar-dialog-save'/", $js) === 2,
    '«Guardar» se marca como acción principal en el diálogo nuevo y en el de edición');

$primary = '/background(-color)?:\s*var\(--tl-primary\b[^;]*!important/';
check(rule_has($rules, '.calendar-event-dialog .datepicker-button', $primary),
    'los botones de fecha y del selector de color usan el verde del tema (--tl-primary)');
check(rule_has($rules, '.calendar-event-dialog .ui-dialog-buttonpane button.calendar-dialog-save', $primary),
    '«Guardar» es verde (--tl-primary)');
check(rule_has($rules, '.calendar-event-dialog .ui-dialog-buttonpane button', '/background(-color)?:\s*var\(--tl-surface\b[^;]*!important/')
    && rule_has($rules, '.calendar-event-dialog .ui-dialog-buttonpane button', '/[^-]color:\s*var\(--tl-text\b[^;]*!important/'),
    '«Cancelar» usa la superficie y el texto del tema, también en el modo oscuro');
check(rule_has($rules, '.calendar-event-dialog select', '/border:[^;]*var\(--tl-outline\b/')
    && rule_has($rules, '.calendar-event-dialog select', '/appearance:\s*none/'),
    'el selector «Recordar» toma el aspecto de los selectores del tema');
check(strpos($css, '#57c8f1') === false, 'el CSS del módulo no usa el celeste anterior');

check(preg_match('#\{\$tts\.INPUT\}\s*<span class="counter">140</span>#', $tpl) === 1,
    'el contador «140» va junto al campo de texto a voz');
check(rule_has($rules, '.calendar-event-dialog .counter', '/color:\s*var\(--tl-text-muted\b/'),
    'el contador usa el texto atenuado del tema');
check(rule_has($rules, '.calendar-event-dialog .counter.countExceeded', '/color:\s*var\(--tl-danger\b/'),
    'el contador sigue marcándose en rojo cuando se excede el límite (la regla del tema no lo tapa)');

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
