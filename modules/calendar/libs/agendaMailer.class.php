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
 * Minimal mailer for the calendar notifications (replaces PHPMailer, which is
 * not packaged for EL10). The message is handed to the local MTA through
 * "/usr/sbin/sendmail -t -i" started with an argument vector (no shell).
 * Header values never contain CR/LF: addresses with them are refused, free
 * text is folded to one line and RFC 2047 encoded.
 */
/**
 * Sender address for calendar notifications. FILTER_VALIDATE_EMAIL (used
 * by AgendaMailer) rejects domains without a dot, so a single-label host
 * name such as "issabel" or "localhost" gets ".localdomain".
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
    /** Command started with proc_open(); the message goes to its stdin. */
    public $sendmail = array('/usr/sbin/sendmail', '-t', '-i');

    public $errMsg = NULL;

    /* Plain address usable in a header, or NULL. */
    static function cleanAddress($email)
    {
        if (!is_string($email) || preg_match('/[\x00-\x1F\x7F<>",;\s]/', $email)) return NULL;
        return (filter_var($email, FILTER_VALIDATE_EMAIL) === FALSE) ? NULL : $email;
    }

    /* Free text as one RFC 2047 encoded header line fragment. */
    static function encodeText($text)
    {
        $text = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string)$text));
        if ($text === '' || preg_match('/^[\x20-\x7E]*$/', $text) && strpbrk($text, '=?"\\') === FALSE)
            return $text;
        /* The whole text as encoded-words: mb_encode_mimeheader() leaves plain
         * ASCII words (quotes included) unencoded, which breaks a display name
         * that formatAddress() then quotes. Whole characters per word, at most
         * 45 bytes (60 base64 chars + 12 = 72 per folded line). */
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === FALSE) $chars = str_split($text);   // not UTF-8: bytes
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
        // a plain-ASCII name is quoted, an encoded-word is used as is
        if (strpos($name, '=?') !== 0) $name = '"'.$name.'"';
        return "$name <$email>";
    }

    /**
     * Full message (headers and body) with LF line endings, or NULL (errMsg
     * set) when an address is invalid. $attachments: list of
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

    /* Build and hand the message to sendmail; TRUE when it exits with 0. */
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
