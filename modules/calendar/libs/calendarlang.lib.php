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
 * Textos de FullCalendar (meses, días y botones) en el idioma de la interfaz.
 * FullCalendar 1.6 trae los nombres fijos en inglés; index.php le pasa estos.
 */

function calendar_fullcalendar_lang()
{
    $months = array('January', 'February', 'March', 'April', 'May', 'June', 'July',
        'August', 'September', 'October', 'November', 'December');
    // FullCalendar cuenta la semana desde el domingo (índice 0), aunque se muestre desde el lunes
    $days = array('Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday');
    $long = function ($s) { return _tr($s); };
    // la abreviatura son las tres primeras letras del nombre traducido (Ene, Mié, Sáb)
    $short = function ($s) { return mb_substr($s, 0, 3, 'UTF-8'); };
    $monthNames = array_map($long, $months);
    $dayNames = array_map($long, $days);
    return array(
        'monthNames'      => $monthNames,
        'monthNamesShort' => array_map($short, $monthNames),
        'dayNames'        => $dayNames,
        'dayNamesShort'   => array_map($short, $dayNames),
        // el calendario pequeño (jQuery UI) usa dos letras: Lu, Ma, Mi
        'dayNamesMin'     => array_map(function ($s) { return mb_substr($s, 0, 2, 'UTF-8'); }, $dayNames),
        'buttonText'      => array(
            'today' => _tr('Today'),
            'month' => _tr('Month'),
            'week'  => _tr('Week'),
            'day'   => _tr('Day'),
        ),
        // textos de jQuery UI: flechas del calendario pequeño y botón de cerrar del diálogo de eventos
        'prevText'        => _tr('Prev'),
        'nextText'        => _tr('Next'),
        'closeText'       => _tr('Close'),
        // fila de eventos de todo el día de las vistas Semana y Día (A-08)
        'allDayText'      => _tr('all-day'),
    );
}
