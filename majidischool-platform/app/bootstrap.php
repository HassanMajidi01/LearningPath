<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/Core/helpers.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'Majidi\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $path = BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($path)) {
        require $path;
    }
});

use Majidi\Core\Config;
use Majidi\Core\Database;
use Majidi\Core\Security;

Config::load(BASE_PATH . '/.env');
date_default_timezone_set(Config::get('APP_TIMEZONE', 'Asia/Tehran'));

if (Config::get('APP_ENV') === 'staging' && Config::get('STAGING_PASSWORD', '') !== '') {
    $authorization = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    $username = (string) ($_SERVER['PHP_AUTH_USER'] ?? '');
    $password = (string) ($_SERVER['PHP_AUTH_PW'] ?? '');
    if ($username === '' && str_starts_with($authorization, 'Basic ')) {
        $decoded = base64_decode(substr($authorization, 6), true);
        if ($decoded !== false && str_contains($decoded, ':')) {
            [$username, $password] = explode(':', $decoded, 2);
        }
    }
    $expectedUser = (string) Config::get('STAGING_USER', 'majidi');
    $expectedPassword = (string) Config::get('STAGING_PASSWORD');
    if (!hash_equals($expectedUser, $username) || !hash_equals($expectedPassword, $password)) {
        header('WWW-Authenticate: Basic realm="MajidiSchool Staging", charset="UTF-8"');
        http_response_code(401);
        exit('Staging access requires authentication.');
    }
}

$debug = Config::bool('APP_DEBUG', false);
ini_set('display_errors', $debug ? '1' : '0');
error_reporting(E_ALL);

set_exception_handler(static function (Throwable $error) use ($debug): void {
    http_response_code(500);
    $line = '[' . date('c') . '] ' . $error::class . ': ' . $error->getMessage() . "\n" . $error->getTraceAsString() . "\n\n";
    error_log($line, 3, BASE_PATH . '/storage/logs/app.log');
    if ($debug) {
        echo '<pre dir="ltr">' . htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</pre>';
        return;
    }
    echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><title>خطای موقت</title><body style="font-family:sans-serif;padding:3rem"><h1>مشکلی پیش آمد</h1><p>لطفاً چند دقیقه دیگر دوباره تلاش کنید.</p></body></html>';
});

$secure = Config::bool('SESSION_SECURE', !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name(Config::get('SESSION_NAME', 'majidischool_session'));
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $secure,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

Security::sendHeaders();
Database::connect();

