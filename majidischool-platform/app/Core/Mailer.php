<?php
declare(strict_types=1);

namespace Majidi\Core;

use RuntimeException;

final class Mailer
{
    public static function send(string $to, string $subject, string $html): void
    {
        $host = trim((string) Config::get('SMTP_HOST', ''));
        if ($host === '') {
            self::sendWithPhpMail($to, $subject, $html);
            return;
        }

        $port = max(1, (int) Config::get('SMTP_PORT', '465'));
        $encryption = strtolower(trim((string) Config::get('SMTP_ENCRYPTION', 'ssl')));
        $username = trim((string) Config::get('SMTP_USERNAME', ''));
        $password = (string) Config::get('SMTP_PASSWORD', '');
        $fromAddress = trim((string) Config::get('MAIL_FROM_ADDRESS', 'no-reply@majidischool.ir'));
        $fromName = trim((string) Config::get('MAIL_FROM_NAME', 'MajidiSchool'));

        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('نشانی ایمیل فرستنده یا گیرنده معتبر نیست.');
        }
        if ($username === '' || $password === '') {
            throw new RuntimeException('نام کاربری یا رمز SMTP تنظیم نشده است.');
        }

        $transport = $encryption === 'ssl' ? 'ssl://' . $host : $host;
        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
                'peer_name' => $host,
            ],
        ]);
        $socket = @stream_socket_client($transport . ':' . $port, $errorNumber, $errorMessage, 12, STREAM_CLIENT_CONNECT, $context);
        if (!is_resource($socket)) {
            throw new RuntimeException('اتصال به سرویس ارسال ایمیل برقرار نشد.');
        }

        try {
            stream_set_timeout($socket, 12);
            self::expect($socket, [220]);
            self::command($socket, 'EHLO majidischool.ir', [250]);

            if ($encryption === 'tls') {
                self::command($socket, 'STARTTLS', [220]);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('رمزگذاری اتصال ایمیل فعال نشد.');
                }
                self::command($socket, 'EHLO majidischool.ir', [250]);
            }

            self::command($socket, 'AUTH LOGIN', [334]);
            self::command($socket, base64_encode($username), [334]);
            self::command($socket, base64_encode($password), [235]);
            self::command($socket, 'MAIL FROM:<' . $fromAddress . '>', [250]);
            self::command($socket, 'RCPT TO:<' . $to . '>', [250, 251]);
            self::command($socket, 'DATA', [354]);

            $encodedSubject = self::encodeHeader($subject);
            $encodedFromName = self::encodeHeader($fromName);
            [$boundary, $body] = self::multipartBody($html);
            $headers = [
                'Date: ' . date(DATE_RFC2822),
                'Message-ID: <' . bin2hex(random_bytes(12)) . '@majidischool.ir>',
                'MIME-Version: 1.0',
                'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
                'From: ' . $encodedFromName . ' <' . $fromAddress . '>',
                'To: <' . $to . '>',
                'Subject: ' . $encodedSubject,
            ];
            $message = str_replace(["\r\n", "\r"], "\n", implode("\r\n", $headers) . "\r\n\r\n" . $body);
            $message = preg_replace('/(?m)^\./', '..', $message) ?? $message;
            fwrite($socket, str_replace("\n", "\r\n", $message) . "\r\n.\r\n");
            self::expect($socket, [250]);
            self::command($socket, 'QUIT', [221]);
        } finally {
            fclose($socket);
        }
    }

    private static function sendWithPhpMail(string $to, string $subject, string $html): void
    {
        $fromAddress = (string) Config::get('MAIL_FROM_ADDRESS', 'no-reply@majidischool.ir');
        $fromName = (string) Config::get('MAIL_FROM_NAME', 'MajidiSchool');
        [$boundary, $body] = self::multipartBody($html);
        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            'From: ' . self::encodeHeader($fromName) . ' <' . $fromAddress . '>',
        ];
        if (!mail($to, self::encodeHeader($subject), $body, implode("\r\n", $headers))) {
            throw new RuntimeException('سرویس ایمیل پیام را نپذیرفت.');
        }
    }

    private static function encodeHeader(string $value): string
    {
        $value = trim((string) preg_replace('/[\r\n]+/', ' ', $value));
        return preg_match('/^[\x20-\x7E]*$/', $value) === 1
            ? $value
            : '=?UTF-8?B?' . base64_encode($value) . '?=';
    }

    /** @return array{0:string,1:string} */
    private static function multipartBody(string $html): array
    {
        $boundary = '=_MajidiSchool_' . bin2hex(random_bytes(12));
        $html = self::normalizeHtml($html);
        $plain = self::plainText($html);
        $body = [
            '--' . $boundary,
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: quoted-printable',
            '',
            quoted_printable_encode($plain),
            '--' . $boundary,
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: quoted-printable',
            '',
            quoted_printable_encode($html),
            '--' . $boundary . '--',
        ];
        return [$boundary, implode("\r\n", $body)];
    }

    private static function normalizeHtml(string $html): string
    {
        if (stripos($html, '<html') !== false) {
            return $html;
        }
        return '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1"></head>'
            . '<body style="font-family:Tahoma,Arial,sans-serif;line-height:1.9;color:#17131d">'
            . $html . '</body></html>';
    }

    private static function plainText(string $html): string
    {
        $text = preg_replace('/<\s*br\s*\/?\s*>/i', "\n", $html) ?? $html;
        $text = preg_replace('/<\/(p|div|h[1-6]|li)>/i', "\n", $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+\n/", "\n", $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
        return trim($text);
    }

    /** @param resource $socket */
    private static function command($socket, string $command, array $expected): void
    {
        fwrite($socket, $command . "\r\n");
        self::expect($socket, $expected);
    }

    /** @param resource $socket */
    private static function expect($socket, array $expected): void
    {
        $response = '';
        while (($line = fgets($socket, 1024)) !== false) {
            $response .= $line;
            if (strlen($line) >= 4 && $line[3] === ' ') {
                break;
            }
        }
        $status = (int) substr($response, 0, 3);
        if (!in_array($status, $expected, true)) {
            throw new RuntimeException('سرویس ایمیل درخواست را نپذیرفت (SMTP ' . $status . ').');
        }
    }
}
