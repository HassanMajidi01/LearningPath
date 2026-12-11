<?php
declare(strict_types=1);

namespace Majidi\Domain\Games;

use Majidi\Core\Config;
use RuntimeException;

final class GameAccessToken
{
    public function issue(int $gameId, int $versionId, int $userId = 0, int $lifetime = 1200): string
    {
        if ($gameId < 1 || $versionId < 1) {
            throw new RuntimeException('شناسه بازی یا نسخه معتبر نیست.');
        }
        $payload = json_encode([
            'v' => 1,
            'g' => $gameId,
            'r' => $versionId,
            'u' => max(0, $userId),
            'exp' => time() + max(60, min(3600, $lifetime)),
        ], JSON_UNESCAPED_SLASHES);
        if ($payload === false) {
            throw new RuntimeException('ساخت مجوز اجرای بازی ناموفق بود.');
        }
        $encoded = self::encode($payload);
        return $encoded . '.' . self::encode(hash_hmac('sha256', $encoded, $this->key(), true));
    }

    public function verify(string $token): array
    {
        $parts = explode('.', $token, 2);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            throw new RuntimeException('مجوز اجرای بازی معتبر نیست.');
        }
        $expected = self::encode(hash_hmac('sha256', $parts[0], $this->key(), true));
        if (!hash_equals($expected, $parts[1])) {
            throw new RuntimeException('امضای مجوز اجرای بازی معتبر نیست.');
        }
        $decoded = self::decode($parts[0]);
        $payload = json_decode($decoded, true);
        if (!is_array($payload)
            || (int) ($payload['v'] ?? 0) !== 1
            || (int) ($payload['g'] ?? 0) < 1
            || (int) ($payload['r'] ?? 0) < 1
            || (int) ($payload['exp'] ?? 0) < time()) {
            throw new RuntimeException('مجوز اجرای بازی منقضی یا نامعتبر است.');
        }
        return $payload;
    }

    private function key(): string
    {
        $key = Config::key();
        if (strlen($key) < 16) {
            throw new RuntimeException('APP_KEY برای صدور مجوز بازی تنظیم نشده است.');
        }
        return $key;
    }

    private static function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function decode(string $value): string
    {
        $padding = strlen($value) % 4;
        if ($padding !== 0) {
            $value .= str_repeat('=', 4 - $padding);
        }
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        if ($decoded === false) {
            throw new RuntimeException('ساختار مجوز اجرای بازی معتبر نیست.');
        }
        return $decoded;
    }
}
