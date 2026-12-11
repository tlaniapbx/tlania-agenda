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
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-only
 */
/* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  Codificación: UTF-8
  +----------------------------------------------------------------------+
  | Issabel version 5.0                                                  |
  | http://www.issabel.org                                               |
  +----------------------------------------------------------------------+
  | The contents of this file are subject to the General Public License  |
  | (GPL) Version 2 (the "License"); you may not use this file except in |
  | compliance with the License. You may obtain a copy of the License at |
  | http://www.opensource.org/licenses/gpl-license.php                   |
  +----------------------------------------------------------------------+
*/

/*
 * Funciones auxiliares compartidas por los módulos address_book y calendar (tlania-agenda):
 * token CSRF, validación de cada valor que termina en una acción AMI, la
 * verificación de extensión interna para recordatorios y la codificación de la exportación CSV.
 */

if (!defined('AGENDA_CSRF_KEY')) define('AGENDA_CSRF_KEY', 'agenda_csrf');
if (!defined('AGENDA_AGI_MANAGER')) define('AGENDA_AGI_MANAGER', '/var/lib/asterisk/agi-bin/phpagi-asmanager.php');

/* Token por sesión que toda acción de escritura o de llamada debe devolver. */
function agendaCsrfToken()
{
    if (!isset($_SESSION[AGENDA_CSRF_KEY]) || !is_string($_SESSION[AGENDA_CSRF_KEY])
        || strlen($_SESSION[AGENDA_CSRF_KEY]) < 32) {
        $_SESSION[AGENDA_CSRF_KEY] = bin2hex(random_bytes(32));
    }
    return $_SESSION[AGENDA_CSRF_KEY];
}

function agendaCsrfValid($token)
{
    return is_string($token) && $token !== ''
        && isset($_SESSION[AGENDA_CSRF_KEY]) && is_string($_SESSION[AGENDA_CSRF_KEY])
        && $_SESSION[AGENDA_CSRF_KEY] !== ''
        && hash_equals($_SESSION[AGENDA_CSRF_KEY], $token);
}

/* Token enviado por la petición: campo POST agenda_csrf o cabecera X-CSRF-Token. */
function agendaCsrfFromRequest()
{
    if (isset($_POST[AGENDA_CSRF_KEY]) && is_string($_POST[AGENDA_CSRF_KEY]))
        return $_POST[AGENDA_CSRF_KEY];
    if (isset($_SERVER['HTTP_X_CSRF_TOKEN']) && is_string($_SERVER['HTTP_X_CSRF_TOKEN']))
        return $_SERVER['HTTP_X_CSRF_TOKEN'];
    return NULL;
}

function agendaCsrfRequestValid()
{
    return agendaCsrfValid(agendaCsrfFromRequest());
}

/* Campo oculto del formulario que lleva el token. */
function agendaCsrfInput()
{
    return "<input type='hidden' name='".AGENDA_CSRF_KEY."' value='".
        htmlspecialchars(agendaCsrfToken(), ENT_QUOTES, 'UTF-8')."' />";
}

/*
 * rest.php se autentica con la cookie de sesión de la GUI o con credenciales
 * HTTP Basic. Solo las peticiones autenticadas por sesión (navegador) pueden falsificarse
 * desde otra página, por lo que deben llevar el token; los clientes de API que usan Basic
 * no tienen sesión y no se ven afectados.
 *
 * Un navegador que tiene en caché credenciales Basic las envía en una petición falsificada
 * también, sin ninguna sesión. Esa petición se rechaza cuando el navegador indica que
 * proviene de otro sitio: Sec-Fetch-Site distinto de same-origin/none o, en
 * navegadores sin metadatos fetch, un Origin que no es este host. Los clientes de API
 * (curl, scripts, teléfonos) no envían ninguna de las dos cabeceras y siguen funcionando.
 */
function agendaRestCsrfValid()
{
    if (!isset($_SESSION['tlania_user'])) return agendaRestSameOrigin();
    return agendaCsrfRequestValid();
}

function agendaRestSameOrigin()
{
    if (isset($_SERVER['HTTP_SEC_FETCH_SITE'])) {
        return in_array(strtolower(trim((string)$_SERVER['HTTP_SEC_FETCH_SITE'])),
            array('same-origin', 'none'), TRUE);
    }
    if (!isset($_SERVER['HTTP_ORIGIN'])) return TRUE;
    $origin = parse_url(trim((string)$_SERVER['HTTP_ORIGIN']));
    if (!is_array($origin) || !isset($origin['host'])) return FALSE;    // "null" y datos basura
    $originHost = $origin['host'].(isset($origin['port']) ? ':'.$origin['port'] : '');
    $host = isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : '';
    return $host !== '' && strcasecmp($originHost, $host) == 0;
}

/* Número que se puede marcar: dígitos, * y #, nada más (sin CR/LF). */
function agendaValidDialString($s)
{
    return is_string($s) && preg_match('/^[0-9*#]{1,40}$/D', $s) === 1;
}

/* Cadena de marcación del dispositivo en la tabla devices: TECH/recurso (PJSIP/101). */
function agendaValidDevice($s)
{
    return is_string($s) && preg_match('/^[A-Za-z0-9_]+\/[A-Za-z0-9_.@:+\-]{1,80}$/D', $s) === 1;
}

/* Nombre de canal activo tal como lo informa Asterisk (PJSIP/101-0000002a, Local/x@y-1;2). */
function agendaValidChannelName($s)
{
    return is_string($s) && preg_match('/^[A-Za-z0-9_]+\/[A-Za-z0-9_.@:+;#*\-]{1,160}$/D', $s) === 1;
}

/* Texto utilizable como nombre de CallerID o valor AMI: sin saltos de línea, comillas ni <>. */
function agendaAmiText($s)
{
    return trim(preg_replace('/[\x00-\x1F\x7F"<>\\\\]+/', ' ', (string)$s));
}

/* TRUE cuando $ext es una extensión de la tabla devices (base de datos asterisk). */
function agendaIsInternalExtension($pDB, $ext)
{
    if (!is_string($ext) || preg_match('/^[0-9]{1,20}$/D', $ext) !== 1) return FALSE;
    if (!is_object($pDB)) return FALSE;
    $row = $pDB->getFirstRowQuery('SELECT COUNT(*) AS n FROM devices WHERE id = ?', TRUE, array($ext));
    return is_array($row) && isset($row['n']) && (int)$row['n'] > 0;
}

/* Conexión AMI autenticada al Asterisk local, o NULL. */
function agendaAmiConnect()
{
    if (!class_exists('AGI_AsteriskManager') && is_file(AGENDA_AGI_MANAGER))
        require_once AGENDA_AGI_MANAGER;
    if (!class_exists('AGI_AsteriskManager')) return NULL;
    $astman = new AGI_AsteriskManager();
    if (!$astman->connect('127.0.0.1', 'admin', obtenerClaveAMIAdmin(), 'off')) return NULL;
    return $astman;
}

/* Un campo CSV: entre comillas, comillas duplicadas, fórmulas de hoja de cálculo neutralizadas. */
function agendaCsvField($v)
{
    $v = (string)$v;
    if ($v !== '' && strpos("=+-@\t\r", $v[0]) !== FALSE) $v = "'".$v;
    return '"'.str_replace('"', '""', $v).'"';
}

function agendaCsvLine(array $fields)
{
    return implode(',', array_map('agendaCsvField', $fields))."\r\n";
}

/*
 * Etiquetas de los dos filtros aplicados de la lista de contactos (libreta y selector del
 * calendario): el directorio y el campo se muestran con su texto traducido, no con el valor
 * interno (internal/external, telefono). $comboElements son las opciones del campo ya traducidas.
 */
function agendaFilterLabels($directoryType, $field, $comboElements, $pattern)
{
    $directory = ($directoryType == 'external') ? _tr('External') : _tr('Internal');
    // el campo llega de la petición: si no es una opción conocida se muestra escapado
    $fieldLabel = ($field !== NULL && isset($comboElements[$field]))
        ? $comboElements[$field] : htmlspecialchars((string)$field, ENT_QUOTES, 'UTF-8');
    return array(
        _tr('Filter applied ')._tr('Phone Directory').' = '.$directory,
        _tr('Filter applied ').$fieldLabel.' = '.htmlspecialchars((string)$pattern, ENT_QUOTES, 'UTF-8'),
    );
}
?>
