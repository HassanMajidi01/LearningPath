<?php
declare(strict_types=1);

namespace Majidi\Domain\Games;

use RuntimeException;
use ZipArchive;

final class GameUpload
{
    public const TYPES = [
        'html' => 'text/html', 'htm' => 'text/html', 'js' => 'text/javascript', 'mjs' => 'text/javascript',
        'css' => 'text/css', 'json' => 'application/json', 'webmanifest' => 'application/manifest+json',
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp',
        'gif' => 'image/gif', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon',
        'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf',
        'mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'ogg' => 'audio/ogg',
        'mp4' => 'video/mp4', 'webm' => 'video/webm', 'wasm' => 'application/wasm',
    ];
    private const MAX_UPLOAD = 20 * 1024 * 1024;
    private const MAX_EXPANDED = 64 * 1024 * 1024;

    public static function storage(): string
    {
        return BASE_PATH . '/storage/private/learning-games';
    }

    public static function safePath(string $path): bool
    {
        if (strlen($path) > 480 || !preg_match('~^[\p{L}\p{M}\p{N}_ -][\p{L}\p{M}\p{N}_ .،\x{200C}-]*(?:/[\p{L}\p{M}\p{N}_ -][\p{L}\p{M}\p{N}_ .،\x{200C}-]*)*$~uD', $path)) {
            return false;
        }
        foreach (explode('/', $path) as $segment) {
            if ($segment !== trim($segment) || str_ends_with($segment, '.')) {
                return false;
            }
        }
        return true;
    }

    public function save(array $file): array
    {
        $source = (string) ($file['tmp_name'] ?? '');
        $size = is_uploaded_file($source) ? filesize($source) : false;
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !$size || $size > self::MAX_UPLOAD) {
            throw new RuntimeException('فایل بازی معتبر نیست یا بیش از ۲۰ مگابایت است.');
        }
        $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        $key = bin2hex(random_bytes(24));
        $directory = self::storage() . '/' . $key;
        if (!mkdir($directory, 0750, true)) {
            throw new RuntimeException('فضای ذخیرهٔ بازی در دسترس نیست.');
        }

        try {
            if ($extension === 'zip') {
                $entry = $this->extract($source, $directory);
            } elseif (in_array($extension, ['htm', 'html'], true) && move_uploaded_file($source, $directory . '/index.html')) {
                $entry = 'index.html';
            } else {
                throw new RuntimeException('فقط فایل HTML یا بستهٔ ZIP پذیرفته می‌شود.');
            }
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory));
            foreach ($files as $asset) {
                $extension = strtolower($asset->getExtension());
                if (in_array($extension, ['html', 'htm', 'svg', 'js', 'mjs', 'css'], true)
                    && preg_match('/<\?(?:php\b|=)|<%[@=]?/i', (string) file_get_contents($asset->getPathname()))) {
                    throw new RuntimeException('بسته حاوی کد اجرایی سمت سرور است.');
                }
            }
            $html = file_get_contents($directory . '/' . $entry);
            if ($html === false || !preg_match('/<!doctype\s+html\b|<html\b/i', $html) || !mb_check_encoding($html, 'UTF-8')) {
                throw new RuntimeException('فایل اجرایی باید یک سند کامل HTML با کدگذاری UTF-8 باشد.');
            }
            $reports = (int) (bool) preg_match('~<meta\s+name=["\']majidi-learning["\']\s+content=["\']1["\']\s*/?>~i', $html);
            $exerciseManifest = $this->manifest($directory, $html, (bool) $reports);
            return [$key, $entry, $reports, $exerciseManifest];
        } catch (\Throwable $error) {
            self::discard($key);
            throw $error;
        }
    }

    private function manifest(string $directory, string $html, bool $reports): ?string
    {
        $file = $directory . '/majidi-exercises.json';
        $embedded = preg_match('~<script\s+type=["\']application/json["\']\s+id=["\']majidi-learning-exercises["\']\s*>(.*?)</script>~is', $html, $matches);
        $raw = is_file($file) ? file_get_contents($file, false, null, 0, 24001) : ($embedded ? $matches[1] : null);
        if ($raw === null) {
            return null;
        }
        try {
            if (!$raw || strlen($raw) > 24000) {
                throw new RuntimeException('فهرست تمرین‌ها خالی یا بیش از حد بزرگ است.');
            }
            $items = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
            if (!is_array($items) || !array_is_list($items) || count($items) < 1 || count($items) > 100) {
                throw new RuntimeException('فهرست بازی باید بین ۱ تا ۱۰۰ تمرین داشته باشد.');
            }
            $manifest = [];
            foreach ($items as $item) {
                $id = $item['id'] ?? null;
                $title = $item['title'] ?? null;
                $results = $item['results'] ?? false;
                if (!is_string($id) || !preg_match('/^[a-z][a-z0-9:-]{0,99}$/D', $id) || $id === 'game' || isset($manifest[$id])
                    || !is_string($title) || trim($title) === '' || mb_strlen($title) > 120 || !is_bool($results)) {
                    throw new RuntimeException('شناسه، عنوان یا قابلیت ثبت نتیجه در فهرست تمرین‌ها معتبر نیست.');
                }
                $manifest[$id] = ['title' => trim($title), 'results' => $reports && $results];
            }
            return json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new RuntimeException('فهرست تمرین‌ها باید JSON معتبر باشد.');
        }
    }

    private function extract(string $source, string $directory): string
    {
        $zip = new ZipArchive();
        if ($zip->open($source, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new RuntimeException('بستهٔ ZIP خواندنی نیست.');
        }
        try {
            if ($zip->numFiles > 500) {
                throw new RuntimeException('بسته حداکثر می‌تواند ۵۰۰ ورودی داشته باشد.');
            }
            $entries = [];
            $seen = [];
            $expanded = 0;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                $name = $stat['name'];
                $path = rtrim($name, '/');
                $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                $folder = str_ends_with($name, '/');
                $zip->getExternalAttributesIndex($index, $system, $attributes);
                $type = ($attributes >> 16) & 0170000;
                $normalized = mb_strtolower($path);
                if (!self::safePath($path) || isset($seen[$normalized]) || !in_array($type, [0, 0100000, 0040000], true)
                    || (!$folder && (!isset(self::TYPES[$extension]) || ($stat['encryption_method'] ?? 0) !== 0))) {
                    throw new RuntimeException('بسته دارای مسیر، پیوند یا نوع فایل غیرمجاز است.');
                }
                $seen[$normalized] = true;
                if ($folder) {
                    continue;
                }
                $expanded += $stat['size'];
                if ($expanded > self::MAX_EXPANDED) {
                    throw new RuntimeException('حجم بازشدهٔ بسته بیش از ۶۴ مگابایت است.');
                }
                if (preg_match('~(?:^|/)index\.html?$~D', $path)) {
                    $entries[] = $path;
                }
                $target = $directory . '/' . $path;
                if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0750, true)) {
                    throw new RuntimeException('ساخت پوشهٔ منابع بازی انجام نشد.');
                }
                $stream = $zip->getStreamIndex($index);
                $output = $stream ? @fopen($target, 'xb') : false;
                if (!$output) {
                    if ($stream) {
                        fclose($stream);
                    }
                    throw new RuntimeException('استخراج منابع بازی انجام نشد.');
                }
                $written = stream_copy_to_stream($stream, $output, $stat['size'] + 1);
                fclose($output);
                fclose($stream);
                if ($written !== $stat['size']) {
                    throw new RuntimeException('اندازهٔ یکی از فایل‌های بسته معتبر نیست.');
                }
            }
            if (in_array('index.html', $entries, true)) {
                return 'index.html';
            }
            if (count($entries) !== 1) {
                throw new RuntimeException('بسته باید فایل index.html یا یک فایل شروع یکتا داشته باشد.');
            }
            return $entries[0];
        } finally {
            $zip->close();
        }
    }

    public static function discard(string $key): void
    {
        if (!preg_match('/^[a-f0-9]{48}$/D', $key)) {
            return;
        }
        $directory = self::storage() . '/' . $key;
        if (!is_dir($directory)) {
            return;
        }
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($directory);
    }
}
