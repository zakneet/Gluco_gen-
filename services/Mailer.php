<?php
declare(strict_types=1);

namespace GlucoGen\Services;

/**
 * Minimal SMTP client (AUTH LOGIN, STARTTLS or implicit SSL).
 * Credentials come only from config/local.php or environment variables.
 */
final class Mailer
{
    public static function isConfigured(): bool
    {
        $c = config('smtp');
        return $c['host'] !== '' && $c['from_email'] !== '';
    }

    /** Sends and logs. Returns [bool sent, string status]. */
    public static function send(?int $userId, string $to, string $subject, string $html, string $template): array
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            self::log($userId, $to, $subject, $template, 'echec', 'Adresse invalide');
            return [false, 'echec'];
        }
        if (!self::isConfigured()) {
            self::log($userId, $to, $subject, $template, 'smtp_non_configure', null);
            return [false, 'smtp_non_configure'];
        }
        try {
            self::smtpSend($to, $subject, $html);
            self::log($userId, $to, $subject, $template, 'envoye', null);
            return [true, 'envoye'];
        } catch (\Throwable $e) {
            error_log('[GlucoGen] SMTP: ' . $e->getMessage());
            self::log($userId, $to, $subject, $template, 'echec', mb_substr($e->getMessage(), 0, 450));
            return [false, 'echec'];
        }
    }

    private static function log(?int $userId, string $to, string $subject, string $template, string $status, ?string $err): void
    {
        Database::insert('email_log', [
            'user_id' => $userId, 'to_email' => mb_substr($to, 0, 190), 'subject' => mb_substr($subject, 0, 255),
            'template' => $template, 'status' => $status, 'error_message' => $err,
        ]);
    }

    private static function smtpSend(string $to, string $subject, string $html): void
    {
        $c = config('smtp');
        $remote = ($c['encryption'] === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . $c['port'];
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            throw new \RuntimeException("Connexion SMTP impossible ($errno) $errstr");
        }
        stream_set_timeout($fp, 15);
        $read = function () use ($fp): string {
            $data = '';
            while (($line = fgets($fp, 515)) !== false) {
                $data .= $line;
                if (isset($line[3]) && $line[3] === ' ') break;
            }
            return $data;
        };
        $cmd = function (string $command, array $expect) use ($fp, $read): string {
            if ($command !== '') fwrite($fp, $command . "\r\n");
            $resp = $read();
            $code = (int) substr($resp, 0, 3);
            if (!in_array($code, $expect, true)) {
                throw new \RuntimeException('SMTP réponse inattendue ' . $code);
            }
            return $resp;
        };
        $host = 'glucogen.local';
        $cmd('', [220]);
        $cmd('EHLO ' . $host, [250]);
        if ($c['encryption'] === 'tls') {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new \RuntimeException('Échec STARTTLS');
            }
            $cmd('EHLO ' . $host, [250]);
        }
        if ($c['username'] !== '') {
            $cmd('AUTH LOGIN', [334]);
            $cmd(base64_encode($c['username']), [334]);
            $cmd(base64_encode($c['password']), [235]);
        }
        $cmd('MAIL FROM:<' . $c['from_email'] . '>', [250]);
        $cmd('RCPT TO:<' . $to . '>', [250, 251]);
        $cmd('DATA', [354]);
        $boundary = 'gg' . bin2hex(random_bytes(8));
        $text = trim(html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/h\d|\/tr)>/i', "\n", $html)), ENT_QUOTES, 'UTF-8'));
        $headers = [
            'Date: ' . date('r'),
            'From: =?UTF-8?B?' . base64_encode($c['from_name']) . '?= <' . $c['from_email'] . '>',
            'To: <' . $to . '>',
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'MIME-Version: 1.0',
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $host . '>',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];
        $body = implode("\r\n", $headers) . "\r\n\r\n"
            . "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
            . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html))
            . "--$boundary--";
        fwrite($fp, $body . "\r\n.\r\n");
        $cmd('', [250]);
        $cmd('QUIT', [221]);
        fclose($fp);
    }
}
