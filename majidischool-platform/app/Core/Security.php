<?php
declare(strict_types=1);

namespace Majidi\Core;

use RuntimeException;

final class Security
{
    private static ?string $cspNonce = null;

    public static function sendHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header("Permissions-Policy: camera=(), microphone=(), geolocation=()");
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; script-src 'self' 'nonce-" . self::cspNonce() . "'; frame-src 'self' https://www.aparat.com https://ble.ir; connect-src 'self'");
        if (Config::get('APP_ENV') === 'staging') {
            header('X-Robots-Tag: noindex, nofollow, noarchive');
        }
    }

    public static function cspNonce(): string
    {
        if (self::$cspNonce === null) {
            self::$cspNonce = base64_encode(random_bytes(18));
        }
        return self::$cspNonce;
    }

    public static function csrfToken(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['_csrf'];
    }

    public static function verifyCsrf(): void
    {
        $token = (string) ($_POST['_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
        if ($token === '' || !hash_equals((string) ($_SESSION['_csrf'] ?? ''), $token)) {
            throw new RuntimeException('نشست شما منقضی شده است. صفحه را تازه‌سازی و دوباره تلاش کنید.');
        }
    }

    public static function randomToken(int $bytes = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    public static function hashToken(string $token): string
    {
        return hash_hmac('sha256', $token, Config::key());
    }

    public static function cleanHtml(string $html): string
    {
        $allowed = '<p><br><h2><h3><h4><h5><h6><ul><ol><li><strong><em><blockquote><code><pre><a><img><table><thead><tbody><tr><th><td><figure><figcaption>';
        $clean = strip_tags($html, $allowed);
        $clean = preg_replace('/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/iu', '', $clean) ?? '';
        $clean = preg_replace('/(?:javascript|data)\s*:/iu', '', $clean) ?? '';
        return $clean;
    }

    public static function clientIp(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
    }
}

