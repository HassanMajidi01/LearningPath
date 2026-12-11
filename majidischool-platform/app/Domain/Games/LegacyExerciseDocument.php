<?php
declare(strict_types=1);

namespace Majidi\Domain\Games;

final class LegacyExerciseDocument
{
    private const COLLECTIONS = ['bank-tamrin-hamkaran', 'tamrin-farsi-aval'];

    public static function supports(string $collection, string $mime): bool
    {
        return $mime === 'text/html' && in_array($collection, self::COLLECTIONS, true);
    }

    public static function render(string $file, string $path, string $collection): string
    {
        $html = (string) file_get_contents($file);
        // These two repository-owned collections use classic scripts and local styles.
        // Inline them because an opaque child frame can be denied network access to loopback.
        $html = preg_replace_callback(
            '~<script\s+src=(["\'])([^"\']+)\1\s*>\s*</script>~i',
            static function (array $match) use ($path, $collection): string {
                $resolved = self::resolve($match[2], $path, $collection, 'js');
                if (!$resolved) {
                    return $match[0];
                }
                $script = (string) file_get_contents($resolved[1]);
                return '<script>' . str_ireplace('</script', '<\\/script', $script) . '</script>';
            },
            $html
        ) ?? $html;
        $html = preg_replace_callback(
            '~<link\s+rel=["\']stylesheet["\']\s+href=(["\'])([^"\']+)\1\s*/?>~i',
            static function (array $match) use ($path, $collection): string {
                $resolved = self::resolve($match[2], $path, $collection, 'css');
                return $resolved
                    ? '<style data-exercise-style="' . e(basename($resolved[0])) . '">' . self::stylesheet($resolved[0], $resolved[1], $collection) . '</style>'
                    : $match[0];
            },
            $html
        ) ?? $html;

        $logo = dirname(BASE_PATH) . '/public_html/assets/majidischool-mark.svg';
        return self::inlineFonts(str_replace('/assets/majidischool-mark.svg?v=2', self::dataUrl($logo, 'image/svg+xml'), $html));
    }

    private static function stylesheet(string $path, string $file, string $collection, int $depth = 0): string
    {
        $css = (string) file_get_contents($file);
        if ($depth >= 4) {
            return $css;
        }
        $css = preg_replace_callback(
            '~@import\s+url\((["\'])([^"\']+)\1\)\s*;~i',
            static function (array $match) use ($path, $collection, $depth): string {
                if ($match[2] === '/assets/fonts/vazirmatn.css') {
                    $fontCss = dirname(BASE_PATH) . '/public_html/assets/fonts/vazirmatn.css';
                    return self::stylesheet($match[2], $fontCss, $collection, $depth + 1);
                }
                $resolved = self::resolve($match[2], $path, $collection, 'css');
                return $resolved ? self::stylesheet($resolved[0], $resolved[1], $collection, $depth + 1) : $match[0];
            },
            $css
        ) ?? $css;
        return self::inlineFonts($css);
    }

    private static function inlineFonts(string $text): string
    {
        return preg_replace_callback(
            '~url\((["\']?)/game-fonts/(Estedad-VF\.woff2|vazirmatn-(?:arabic|latin-ext|latin)-wght-normal\.woff2)\1\)~',
            static fn (array $match): string => 'url("' . self::dataUrl(
                dirname(BASE_PATH) . '/public_html/assets/fonts/' . $match[2], 'font/woff2'
            ) . '")',
            $text
        ) ?? $text;
    }

    private static function dataUrl(string $file, string $mime): string
    {
        return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($file));
    }

    private static function resolve(string $reference, string $document, string $collection, string $type): ?array
    {
        if (str_starts_with($reference, '/') || !preg_match('~^[a-zA-Z0-9_.?/=+-]+$~D', $reference)) {
            return null;
        }
        $path = explode('?', $reference, 2)[0];
        if (pathinfo($path, PATHINFO_EXTENSION) !== $type) {
            return null;
        }
        $root = realpath(GameRuntime::legacyRoot() . '/' . $collection);
        $file = realpath(GameRuntime::legacyRoot() . '/' . dirname($document) . '/' . $path);
        if (!$root || !$file || !str_starts_with($file, $root . '/') || !is_file($file)) {
            return null;
        }
        return [$collection . substr($file, strlen($root)), $file];
    }
}
