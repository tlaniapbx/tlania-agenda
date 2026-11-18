<?php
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
 * Helpers shared by the address_book and calendar modules (issabel-agenda):
 * CSRF token, validation of every value that ends up in an AMI action, the
 * internal extension check for reminders and the CSV export encoding.
 */

if (!defined('AGENDA_CSRF_KEY')) define('AGENDA_CSRF_KEY', 'agenda_csrf');
if (!defined('AGENDA_AGI_MANAGER')) define('AGENDA_AGI_MANAGER', '/var/lib/asterisk/agi-bin/phpagi-asmanager.php');

/* Per-session token that every write or call action must send back. */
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

/* Token sent by the request: POST field agenda_csrf or header X-CSRF-Token. */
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

/* Hidden form field carrying the token. */
function agendaCsrfInput()
{
    return "<input type='hidden' name='".AGENDA_CSRF_KEY."' value='".
        htmlspecialchars(agendaCsrfToken(), ENT_QUOTES, 'UTF-8')."' />";
}

/*
 * rest.php authenticates either with the GUI session cookie or with HTTP Basic
 * credentials. Only the session-authenticated (browser) requests can be forged
 * from another page, so those must carry the token; API clients using Basic
 * authentication have no session and are not affected.
 *
 * A browser that has cached Basic credentials sends them on a forged request
 * too, without any session. Such a request is refused when the browser says it
 * comes from another site: Sec-Fetch-Site other than same-origin/none, or,
 * from browsers without fetch metadata, an Origin that is not this host. API
 * clients (curl, scripts, phones) send neither header and keep working.
 */
function agendaRestCsrfValid()
{
    if (!isset($_SESSION['issabel_user'])) return agendaRestSameOrigin();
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
    if (!is_array($origin) || !isset($origin['host'])) return FALSE;    // "null" and garbage
    $originHost = $origin['host'].(isset($origin['port']) ? ':'.$origin['port'] : '');
    $host = isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : '';
    return $host !== '' && strcasecmp($originHost, $host) == 0;
}

/* Number that may be dialed: digits, * and #, nothing else (no CR/LF). */
function agendaValidDialString($s)
{
    return is_string($s) && preg_match('/^[0-9*#]{1,40}$/D', $s) === 1;
}

/* Device dial string from the devices table: TECH/resource (PJSIP/101). */
function agendaValidDevice($s)
{
    return is_string($s) && preg_match('/^[A-Za-z0-9_]+\/[A-Za-z0-9_.@:+\-]{1,80}$/D', $s) === 1;
}

/* Live channel name as reported by Asterisk (PJSIP/101-0000002a, Local/x@y-1;2). */
function agendaValidChannelName($s)
{
    return is_string($s) && preg_match('/^[A-Za-z0-9_]+\/[A-Za-z0-9_.@:+;#*\-]{1,160}$/D', $s) === 1;
}

/* Text usable as a CallerID name or AMI value: no line breaks, quotes or <>. */
function agendaAmiText($s)
{
    return trim(preg_replace('/[\x00-\x1F\x7F"<>\\\\]+/', ' ', (string)$s));
}

/* TRUE when $ext is an extension of the devices table (asterisk database). */
function agendaIsInternalExtension($pDB, $ext)
{
    if (!is_string($ext) || preg_match('/^[0-9]{1,20}$/D', $ext) !== 1) return FALSE;
    if (!is_object($pDB)) return FALSE;
    $row = $pDB->getFirstRowQuery('SELECT COUNT(*) AS n FROM devices WHERE id = ?', TRUE, array($ext));
    return is_array($row) && isset($row['n']) && (int)$row['n'] > 0;
}

/* Logged-in AMI connection to the local Asterisk, or NULL. */
function agendaAmiConnect()
{
    if (!class_exists('AGI_AsteriskManager') && is_file(AGENDA_AGI_MANAGER))
        require_once AGENDA_AGI_MANAGER;
    if (!class_exists('AGI_AsteriskManager')) return NULL;
    $astman = new AGI_AsteriskManager();
    if (!$astman->connect('127.0.0.1', 'admin', obtenerClaveAMIAdmin(), 'off')) return NULL;
    return $astman;
}

/* One CSV field: quoted, quotes doubled, spreadsheet formulas neutralized. */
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
?>
