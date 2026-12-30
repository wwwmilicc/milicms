<?php
// E-mail through an SMTP server (扩展 › 邮件通知): one plain-text message in UTF-8, sent with PHP's own sockets.
// SSL/TLS is encrypted from the start (usually port 465); STARTTLS switches to encryption after the greeting (usually
// 587). The server's certificate is always checked; a server that cannot be checked is refused.
declare(strict_types=1);

/**
 * Sends $body to the addresses $to through the server in $cfg (host, port, secure, user, password, from; see
 * CONFIG_DEFAULTS['mail']). Throws RuntimeException saying what went wrong, in the server's words where it answered.
 */
function smtp_send(array $cfg, array $to, string $subject, string $body, int $timeout = 8): void
{
    $host = $cfg['host'];
    $context = stream_context_create(['ssl' => ['peer_name' => $host, 'verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
    $s = @stream_socket_client(($cfg['secure'] === 'ssl' ? 'ssl://' : 'tcp://') . "$host:{$cfg['port']}", $errno, $error, $timeout, STREAM_CLIENT_CONNECT, $context);
    if (!$s) throw new RuntimeException("连不上邮件服务器 $host:{$cfg['port']}（" . (trim((string) $error) ?: (error_get_last()['message'] ?? '')) . '）');
    stream_set_timeout($s, $timeout);
    // A command (null: none, the greeting) and its reply, whose code must be one of $ok. A reply of several lines
    // has "-" after the code on all but the last.
    $say = function (?string $line, int ...$ok) use ($s): string {
        if ($line !== null) fwrite($s, "$line\r\n");
        $reply = '';
        while (($l = fgets($s, 2048)) !== false) {
            $reply .= $l;
            if (strlen($l) < 4 || $l[3] !== '-') break;
        }
        if (!in_array((int) substr($reply, 0, 3), $ok, true)) {
            throw new RuntimeException('邮件服务器拒绝了：' . (trim($reply) ?: '没有回应'));
        }
        return $reply;
    };
    try {
        $say(null, 220);
        $me = str_contains((string) gethostname(), '.') ? (string) gethostname() : 'localhost';
        $say("EHLO $me", 250);
        if ($cfg['secure'] === 'starttls') {
            $say('STARTTLS', 220);
            if (!@stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new RuntimeException('和邮件服务器建立加密连接失败：' . (error_get_last()['message'] ?? ''));
            }
            $say("EHLO $me", 250);
        }
        if ($cfg['user'] !== '') {
            $say('AUTH LOGIN', 334);
            $say(base64_encode($cfg['user']), 334);
            $say(base64_encode($cfg['password']), 235);
        }
        $from = $cfg['from'] ?: $cfg['user'];
        $say("MAIL FROM:<$from>", 250);
        foreach ($to as $address) $say("RCPT TO:<$address>", 250, 251);
        $say('DATA', 354);
        $say(mail_message($from, $to, $subject, $body) . "\r\n.", 250);
        fwrite($s, "QUIT\r\n");
    } finally {
        fclose($s);
    }
}

/**
 * The message as sent after DATA: the headers, then the text in base64, so no line is too long or starts with a dot.
 * The addresses were checked with FILTER_VALIDATE_EMAIL, so they hold no line break.
 */
function mail_message(string $from, array $to, string $subject, string $body): string
{
    $domain = substr(strrchr($from, '@') ?: '@localhost', 1);
    $headers = [
        'Date: ' . date(DATE_RFC2822),
        "From: $from",
        'To: ' . implode(', ', $to),
        'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n", 9),
        'Message-ID: <' . bin2hex(random_bytes(12)) . "@$domain>",
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ];
    $text = str_replace(["\r\n", "\r", "\n"], "\r\n", $body);
    return implode("\r\n", $headers) . "\r\n\r\n" . rtrim(chunk_split(base64_encode($text), 76, "\r\n"));
}
