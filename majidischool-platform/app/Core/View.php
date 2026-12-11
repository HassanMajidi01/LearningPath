<?php
declare(strict_types=1);

namespace Majidi\Core;

use RuntimeException;

final class View
{
    public static function render(string $view, array $data = [], int $status = 200): void
    {
        $path = BASE_PATH . '/resources/views/' . $view . '.php';
        if (!is_file($path)) {
            throw new RuntimeException('View not found: ' . $view);
        }
        http_response_code($status);
        extract($data, EXTR_SKIP);
        ob_start();
        require $path;
        $content = (string) ob_get_clean();
        require BASE_PATH . '/resources/views/layouts/app.php';
    }

    public static function partial(string $view, array $data = []): void
    {
        $path = BASE_PATH . '/resources/views/' . $view . '.php';
        extract($data, EXTR_SKIP);
        require $path;
    }
}

