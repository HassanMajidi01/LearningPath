<?php
declare(strict_types=1);

namespace Majidi\Core;

use RuntimeException;

final class Auth
{
    private static ?array $cachedUser = null;
    private static bool $loaded = false;

    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$cachedUser;
        }
        self::$loaded = true;
        $id = (int) ($_SESSION['user_id'] ?? 0);
        if ($id <= 0) {
            $id = self::restoreRememberedUser();
        }
        self::$cachedUser = $id > 0 ? Database::fetch('SELECT * FROM users WHERE id = ? AND status = ?', [$id, 'active']) : null;
        if ($id > 0 && self::$cachedUser === null) {
            unset($_SESSION['user_id']);
            self::forgetRememberToken();
        }
        return self::$cachedUser;
    }

    public static function attempt(string $email, string $password, bool $remember = true): bool
    {
        $email = mb_strtolower(trim($email));
        $key = hash('sha256', Security::clientIp() . '|' . $email);
        $attempt = Database::fetch('SELECT * FROM login_attempts WHERE attempt_key = ?', [$key]);
        if ($attempt && strtotime((string) $attempt['locked_until']) > time()) {
            throw new RuntimeException('تعداد تلاش‌ها زیاد بوده است. کمی بعد دوباره امتحان کنید.');
        }
        $user = Database::fetch('SELECT * FROM users WHERE email = ? LIMIT 1', [$email]);
        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            self::recordFailure($key, $attempt);
            return false;
        }
        Database::execute('DELETE FROM login_attempts WHERE attempt_key = ?', [$key]);
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        if ($remember) {
            self::issueRememberToken((int) $user['id']);
        } else {
            self::forgetRememberToken();
        }
        self::$loaded = false;
        return true;
    }

    private static function recordFailure(string $key, ?array $attempt): void
    {
        $count = (int) ($attempt['attempts'] ?? 0) + 1;
        $locked = $count >= 5 ? date('Y-m-d H:i:s', time() + min(900, 30 * (2 ** min($count - 5, 5)))) : null;
        if ($attempt) {
            Database::execute('UPDATE login_attempts SET attempts = ?, locked_until = ?, updated_at = ? WHERE attempt_key = ?', [$count, $locked, date('Y-m-d H:i:s'), $key]);
        } else {
            Database::execute('INSERT INTO login_attempts (attempt_key, attempts, locked_until, updated_at) VALUES (?, ?, ?, ?)', [$key, $count, $locked, date('Y-m-d H:i:s')]);
        }
    }

    public static function loginById(int $id, bool $remember = false): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $id;
        if ($remember) {
            self::issueRememberToken($id);
        }
        self::$loaded = false;
    }

    public static function logout(): void
    {
        self::forgetRememberToken();
        $_SESSION = [];
        session_regenerate_id(true);
        self::$cachedUser = null;
        self::$loaded = true;
    }

    private static function restoreRememberedUser(): int
    {
        $cookieName = self::rememberCookieName();
        $token = (string) ($_COOKIE[$cookieName] ?? '');
        if (strlen($token) < 40 || strlen($token) > 160) {
            if ($token !== '') {
                self::forgetRememberToken();
            }
            return 0;
        }

        try {
            $row = Database::fetch(
                "SELECT rt.user_id, rt.expires_at FROM remember_tokens rt JOIN users u ON u.id = rt.user_id WHERE rt.token_hash = ? AND rt.expires_at > ? AND u.status = 'active' LIMIT 1",
                [Security::hashToken($token), date('Y-m-d H:i:s')]
            );
            if (!$row) {
                self::forgetRememberToken();
                return 0;
            }

            $userId = (int) $row['user_id'];
            session_regenerate_id(true);
            $_SESSION['user_id'] = $userId;

            // Rotate the long-lived token after every browser-session restore.
            Database::execute('DELETE FROM remember_tokens WHERE token_hash = ?', [Security::hashToken($token)]);
            self::issueRememberToken($userId);
            return $userId;
        } catch (\Throwable $error) {
            error_log('Remember-login restore failed: ' . $error->getMessage());
            return 0;
        }
    }

    private static function issueRememberToken(int $userId): void
    {
        try {
            $current = (string) ($_COOKIE[self::rememberCookieName()] ?? '');
            if ($current !== '') {
                Database::execute('DELETE FROM remember_tokens WHERE token_hash = ?', [Security::hashToken($current)]);
            }
            Database::execute('DELETE FROM remember_tokens WHERE expires_at <= ?', [date('Y-m-d H:i:s')]);

            $token = Security::randomToken(32);
            $expires = time() + (self::rememberDays() * 86400);
            $now = date('Y-m-d H:i:s');
            Database::execute(
                'INSERT INTO remember_tokens (user_id, token_hash, expires_at, created_at, last_used_at) VALUES (?, ?, ?, ?, ?)',
                [$userId, Security::hashToken($token), date('Y-m-d H:i:s', $expires), $now, $now]
            );
            setcookie(self::rememberCookieName(), $token, self::cookieOptions($expires));
            $_COOKIE[self::rememberCookieName()] = $token;
        } catch (\Throwable $error) {
            // A remember-token failure must never prevent a valid password login.
            error_log('Remember-login issue failed: ' . $error->getMessage());
        }
    }

    private static function forgetRememberToken(): void
    {
        $cookieName = self::rememberCookieName();
        $token = (string) ($_COOKIE[$cookieName] ?? '');
        if ($token !== '') {
            try {
                Database::execute('DELETE FROM remember_tokens WHERE token_hash = ?', [Security::hashToken($token)]);
            } catch (\Throwable $error) {
                error_log('Remember-login revoke failed: ' . $error->getMessage());
            }
        }
        setcookie($cookieName, '', self::cookieOptions(time() - 3600));
        unset($_COOKIE[$cookieName]);
    }

    private static function rememberCookieName(): string
    {
        return (string) Config::get('REMEMBER_COOKIE_NAME', 'majidischool_remember');
    }

    private static function rememberDays(): int
    {
        return max(1, min(365, (int) Config::get('REMEMBER_ME_DAYS', '30')));
    }

    private static function cookieOptions(int $expires): array
    {
        $secure = Config::bool('SESSION_SECURE', !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        return [
            'expires' => $expires,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }

    public static function requireUser(): array
    {
        $user = self::user();
        if (!$user) {
            $_SESSION['_intended'] = $_SERVER['REQUEST_URI'] ?? '/dashboard';
            self::redirect('/login');
        }
        return $user;
    }

    public static function requireRole(array $roles): array
    {
        $user = self::requireUser();
        if (!in_array((string) $user['role'], $roles, true)) {
            http_response_code(403);
            View::render('pages/403', ['title' => 'دسترسی غیرمجاز'], 403);
            exit;
        }
        return $user;
    }

    public static function redirect(string $path): never
    {
        header('Location: ' . self::url($path));
        exit;
    }

    public static function url(string $path = ''): string
    {
        $base = rtrim((string) Config::get('APP_URL', ''), '/');
        // Browsers give localhost and 127.0.0.1 different origins, even on the same port.
        // Keep the request origin for those two development aliases only.
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if (Config::get('APP_ENV') === 'local'
            && preg_match('~^http://(?:localhost|127\.0\.0\.1)(:\d+)?$~D', $base, $configured)
            && preg_match('~^(?:localhost|127\.0\.0\.1)(:\d+)?$~Di', $host, $request)
            && ($configured[1] ?? ':80') === ($request[1] ?? ':80')) {
            $base = 'http://' . strtolower($host);
        }
        return $base . '/' . ltrim($path, '/');
    }
}

