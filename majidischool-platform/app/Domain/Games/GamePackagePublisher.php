<?php
declare(strict_types=1);

namespace Majidi\Domain\Games;

use RuntimeException;

final class GamePackagePublisher
{
    public function publish(string $sourceDirectory, string $runtimeRoot, string $slug, int $version): string
    {
        $runtimeRoot = rtrim($runtimeRoot, '/\\');
        if ($runtimeRoot === '') {
            throw new RuntimeException('دامنه و مسیر جداگانه اجرای بازی‌ها هنوز تنظیم نشده است.');
        }
        if (!is_dir($sourceDirectory) || !is_readable($sourceDirectory)) {
            throw new RuntimeException('بسته پردازش‌شده بازی پیدا نشد.');
        }
        if (!is_dir($runtimeRoot) && !mkdir($runtimeRoot, 0755, true) && !is_dir($runtimeRoot)) {
            throw new RuntimeException('مسیر انتشار امن بازی‌ها ساخته نشد.');
        }
        @chmod($runtimeRoot, 0755);

        $relativeDirectory = trim($slug, '/') . '/v' . $version;
        $destination = $runtimeRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeDirectory);
        $gameDirectory = dirname($destination);
        if (!is_dir($gameDirectory) && !mkdir($gameDirectory, 0755, true) && !is_dir($gameDirectory)) {
            throw new RuntimeException('پوشه اجرای بازی ساخته نشد.');
        }
        @chmod($gameDirectory, 0755);
        $staging = $destination . '.staging-' . bin2hex(random_bytes(5));
        if (is_dir($destination)) {
            throw new RuntimeException('این نسخه قبلاً منتشر شده است. برای انتشار دوباره نسخه تازه بارگذاری کنید.');
        }

        try {
            $this->copyDirectory($sourceDirectory, $staging);
            if (!@rename($staging, $destination)) {
                throw new RuntimeException('انتقال نهایی بسته بازی به دامنه اجرا انجام نشد.');
            }
        } catch (\Throwable $error) {
            $this->removeDirectory($staging);
            throw $error;
        }
        return $relativeDirectory;
    }

    private function copyDirectory(string $source, string $destination): void
    {
        if (!is_dir($destination) && !mkdir($destination, 0755, true) && !is_dir($destination)) {
            throw new RuntimeException('پوشه موقت انتشار بازی ساخته نشد.');
        }
        @chmod($destination, 0755);
        foreach (scandir($source) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $from = $source . DIRECTORY_SEPARATOR . $item;
            $to = $destination . DIRECTORY_SEPARATOR . $item;
            if (is_link($from)) {
                throw new RuntimeException('پیوند نمادین در بسته قابل انتشار نیست.');
            }
            if (is_dir($from)) {
                $this->copyDirectory($from, $to);
            } elseif (!copy($from, $to)) {
                throw new RuntimeException('کپی یکی از منابع بازی انجام نشد.');
            }
        }
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        foreach (scandir($directory) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $directory . DIRECTORY_SEPARATOR . $item;
            is_dir($path) && !is_link($path) ? $this->removeDirectory($path) : @unlink($path);
        }
        @rmdir($directory);
    }
}
