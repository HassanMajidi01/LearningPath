<?php
declare(strict_types=1);

namespace Majidi\Domain\Games;

use Majidi\Core\Auth;
use Majidi\Core\Config;
use Majidi\Core\Database;
use Majidi\Core\Security;

final class GameRuntime
{
    public static function legacyRoot(): string
    {
        return dirname(BASE_PATH) . '/public_html/game-files';
    }

    public static function legacyPath(string $path): string
    {
        return preg_replace('~^/?game-files/~', '', ltrim($path, '/'));
    }

    public static function file(string $root, string $path): ?string
    {
        if (!GameUpload::safePath($path)) {
            return null;
        }
        $root = realpath($root);
        $file = $root ? realpath($root . '/' . $path) : false;
        return $file && str_starts_with($file, $root . '/') && is_file($file) ? $file : null;
    }

    public static function workingCopy(array $game): array
    {
        $draft = Database::fetch('SELECT draft_json FROM game_working_copies WHERE game_id=?', [$game['id']]);
        return $draft ? array_replace($game, json_decode($draft['draft_json'], true, 16, JSON_THROW_ON_ERROR)) : $game;
    }

    private static function sign(int $id, int $expiry, string $mode): string
    {
        return Security::hashToken("game-runtime:$id:$expiry:$mode");
    }

    public static function allowed(array $game, ?array $user): bool
    {
        if ($game['access_type'] === 'free') {
            return true;
        }
        return $user && Database::fetch(
            "SELECT id FROM entitlements WHERE user_id=? AND product_id=? AND status='active' AND (starts_at IS NULL OR starts_at <= ?) AND (expires_at IS NULL OR expires_at > ?)",
            [$user['id'], $game['product_id'], now(), now()]
        ) !== null;
    }

    public static function url(array $game, bool $preview = false, ?string $file = null): string
    {
        $access = 'play';
        if ($preview || $game['access_type'] !== 'free') {
            if (strlen(Config::key()) < 32) {
                throw new \RuntimeException('کلید امن برنامه برای پیش‌نمایش یا بازی خریداری‌شده تنظیم نشده است.');
            }
            $expiry = time() + 1800;
            $mode = $preview ? 'p' : 'a';
            $access = $mode . '-' . $expiry . '-' . self::sign((int) $game['id'], $expiry, $mode);
        }
        $path = $file ?? ($game['package_key'] ? $game['entry_path'] : self::legacyPath($game['entry_path']));
        return Auth::url('/game-runtime/' . $game['id'] . '/' . $access . '/' . implode('/', array_map('rawurlencode', explode('/', $path))));
    }

    public static function serveFont(string $name): void
    {
        $fonts = [
            'Estedad-VF.woff2',
            'vazirmatn-arabic-wght-normal.woff2',
            'vazirmatn-latin-ext-wght-normal.woff2',
            'vazirmatn-latin-wght-normal.woff2',
        ];
        if (!in_array($name, $fonts, true)) {
            http_response_code(404);
            return;
        }
        header_remove('Set-Cookie');
        header('Access-Control-Allow-Origin: *');
        header('Content-Type: font/woff2');
        header('Cache-Control: public, max-age=86400');
        readfile(dirname(BASE_PATH) . '/public_html/assets/fonts/' . $name);
    }

    public static function serve(string $id, string $access, string $encodedPath): void
    {
        $game = ctype_digit($id) ? Database::fetch('SELECT * FROM games WHERE id=?', [(int) $id]) : null;
        $authorized = $game && $access === 'play' && $game['status'] === 'published' && $game['access_type'] === 'free';
        if ($game && !$authorized && strlen(Config::key()) >= 32 && preg_match('/^([pa])-(\d{10})-([a-f0-9]{64})$/D', $access, $matches)) {
            $authorized = (int) $matches[2] >= time()
                && hash_equals(self::sign((int) $id, (int) $matches[2], $matches[1]), $matches[3])
                && ($matches[1] === 'p' || $game['status'] === 'published');
            if ($authorized && $matches[1] === 'p') {
                $game = self::workingCopy($game);
            }
        }
        if (!$authorized) {
            http_response_code(404);
            return;
        }

        $path = rawurldecode($encodedPath);
        $uploaded = preg_match('/^[a-f0-9]{48}$/D', (string) $game['package_key']) === 1;
        $root = $uploaded ? GameUpload::storage() . '/' . $game['package_key'] : self::legacyRoot();
        $prefix = explode('/', self::legacyPath($game['entry_path']), 2)[0];
        $allowedPath = $uploaded || str_starts_with($path, $prefix . '/') || $path === self::legacyPath($game['entry_path']);
        $file = $allowedPath ? self::file($root, $path) : null;
        $mime = GameUpload::TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
        if (!$file || !$mime) {
            http_response_code(404);
            return;
        }

        $base = Auth::url("/game-runtime/$id/$access/");
        $legacyFonts = $uploaded ? '' : ' https://fonts.gstatic.com https://v1.fontapi.ir ' . Auth::url('/game-fonts/');
        $legacyCdn = $uploaded ? '' : ' https://cdn.jsdelivr.net';
        $legacyStyle = $uploaded ? '' : ' https://fonts.googleapis.com https://v1.fontapi.ir ' . Auth::url('/assets/fonts/vazirmatn.css');
        $legacyMedia = $uploaded ? '' : ' https: ' . Auth::url('/assets/');
        $nestedFrame = $uploaded ? "'none'" : 'https://www.aparat.com';
        $sandbox = $uploaded ? 'allow-scripts' : 'allow-scripts allow-popups allow-popups-to-escape-sandbox allow-modals';
        header_remove('X-Frame-Options');
        header_remove('Set-Cookie');
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: private, no-store');
        header('Access-Control-Allow-Origin: *');
        header('Content-Type: ' . $mime . (str_starts_with($mime, 'text/') ? '; charset=UTF-8' : ''));
        header("Content-Security-Policy: sandbox $sandbox; default-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'; script-src $base 'unsafe-inline'$legacyCdn; style-src $base 'unsafe-inline'$legacyStyle; img-src $base data: blob:$legacyMedia; font-src $base data:$legacyFonts; media-src $base data: blob:$legacyMedia; connect-src $base; frame-src $nestedFrame; manifest-src $base");
        if (!$uploaded && LegacyExerciseDocument::supports($prefix, $mime)) {
            echo LegacyExerciseDocument::render($file, $path, $prefix);
            return;
        }
        readfile($file);
    }
}
