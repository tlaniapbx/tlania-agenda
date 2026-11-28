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
 * Mailer mínimo para las notificaciones del calendario (reemplaza a PHPMailer, que
 * no está empaquetado para EL10). El mensaje se entrega al MTA local mediante
 * "/usr/sbin/sendmail -t -i" iniciado con un vector de argumentos (sin shell).
 * Los valores de las cabeceras nunca contienen CR/LF: se rechazan las direcciones que los tengan, el texto
 * libre se pliega en una sola línea y se codifica según RFC 2047.
 */
/**
 * Dirección del remitente de las notificaciones del calendario. FILTER_VALIDATE_EMAIL (usado
 * por AgendaMailer) rechaza dominios sin punto, por lo que un nombre de host de una sola
 * etiqueta como "tlania" o "localhost" recibe ".localdomain".
 */
function calendarMailSender($sHostname)
{
    if (!is_string($sHostname) || !preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9.-]{0,251}[A-Za-z0-9])?$/D', $sHostname))
        $sHostname = 'localhost';
    if (strpos($sHostname, '.') === FALSE) $sHostname .= '.localdomain';
    return 'noreply@'.strtolower($sHostname);
}

class AgendaMailer
{
    /** Comando iniciado con proc_open(); el mensaje va a su stdin. */
    public $sendmail = array('/usr/sbin/sendmail', '-t', '-i');

    public $errMsg = NULL;

    /* Dirección simple utilizable en una cabecera, o NULL. */
    static function cleanAddress($email)
    {
        if (!is_string($email) || preg_match('/[\x00-\x1F\x7F<>",;\s]/', $email)) return NULL;
        return (filter_var($email, FILTER_VALIDATE_EMAIL) === FALSE) ? NULL : $email;
    }

    /* Texto libre como un fragmento de línea de cabecera codificado según RFC 2047. */
    static function encodeText($text)
    {
        $text = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string)$text));
        if ($text === '' || preg_match('/^[\x20-\x7E]*$/', $text) && strpbrk($text, '=?"\\') === FALSE)
            return $text;
        /* Todo el texto como encoded-words: mb_encode_mimeheader() deja las palabras ASCII
         * simples (comillas incluidas) sin codificar, lo que rompe un nombre visible
         * que formatAddress() luego pone entre comillas. Caracteres completos por palabra, como máximo
         * 45 bytes (60 caracteres base64 + 12 = 72 por línea plegada). */
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === FALSE) $chars = str_split($text);   // no es UTF-8: bytes
        $words = array(); $chunk = '';
        foreach ($chars as $c) {
            if ($chunk !== '' && strlen($chunk) + strlen($c) > 45) {
                $words[] = '=?UTF-8?B?'.base64_encode($chunk).'?=';
                $chunk = '';
            }
            $chunk .= $c;
        }
        if ($chunk !== '') $words[] = '=?UTF-8?B?'.base64_encode($chunk).'?=';
        return implode("\n ", $words);
    }

    static function formatAddress($email, $name = '')
    {
        $name = self::encodeText($name);
        if ($name === '') return "<$email>";
        // un nombre ASCII simple se pone entre comillas; un encoded-word se usa tal cual
        if (strpos($name, '=?') !== 0) $name = '"'.$name.'"';
        return "$name <$email>";
    }

    /**
     * Mensaje completo (cabeceras y cuerpo) con fines de línea LF, o NULL (errMsg
     * establecido) cuando una dirección no es válida. $attachments: lista de
     * array('name' => ..., 'type' => ..., 'content' => ...).
     */
    function buildMessage($from, $fromName, $to, $toName, $subject, $htmlBody, array $attachments = array())
    {
        $from = self::cleanAddress($from);
        $to = self::cleanAddress($to);
        if (is_null($from) || is_null($to)) {
            $this->errMsg = 'Invalid email address';
            return NULL;
        }

        $headers = array(
            'From: '.self::formatAddress($from, $fromName),
            'To: '.self::formatAddress($to, $toName),
            'Subject: '.self::encodeText($subject),
            'Date: '.date('r'),
            'MIME-Version: 1.0',
        );
        $html = "Content-Type: text/html; charset=UTF-8\n".
            "Content-Transfer-Encoding: base64\n\n".
            chunk_split(base64_encode((string)$htmlBody), 76, "\n");

        if (count($attachments) == 0) {
            return implode("\n", $headers)."\n".$html;
        }

        $boundary = '=_agenda_'.bin2hex(random_bytes(12));
        $headers[] = "Content-Type: multipart/mixed; boundary=\"$boundary\"";
        $msg = implode("\n", $headers)."\n\nThis is a MIME message.\n\n--$boundary\n".$html;
        foreach ($attachments as $a) {
            $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', isset($a['name']) ? $a['name'] : 'attachment');
            $type = (isset($a['type']) && preg_match('/^[a-z]+\/[a-z0-9.+-]+$/D', $a['type']))
                ? $a['type'] : 'application/octet-stream';
            $msg .= "\n--$boundary\n".
                "Content-Type: $type; charset=UTF-8; name=\"$name\"\n".
                "Content-Transfer-Encoding: base64\n".
                "Content-Disposition: attachment; filename=\"$name\"\n\n".
                chunk_split(base64_encode((string)$a['content']), 76, "\n");
        }
        return $msg."\n--$boundary--\n";
    }

    /* Construye y entrega el mensaje a sendmail; TRUE cuando termina con 0. */
    function send($from, $fromName, $to, $toName, $subject, $htmlBody, array $attachments = array())
    {
        $msg = $this->buildMessage($from, $fromName, $to, $toName, $subject, $htmlBody, $attachments);
        if (is_null($msg)) return FALSE;

        $pipes = NULL;
        $proc = proc_open($this->sendmail,
            array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
            $pipes);
        if (!is_resource($proc)) {
            $this->errMsg = 'Unable to start sendmail';
            return FALSE;
        }
        fwrite($pipes[0], $msg);
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($proc);
        if ($status != 0) {
            $this->errMsg = "sendmail exited with status $status: ".trim($out);
            return FALSE;
        }
        return TRUE;
    }
}
?>
