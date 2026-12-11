<?php
declare(strict_types=1);

namespace Majidi\Core;

final class Router
{
    private array $routes = [];

    public function get(string $path, callable $handler): void
    {
        $this->routes[] = ['GET', $path, $handler, false];
    }

    public function post(string $path, callable $handler, bool $csrf = true): void
    {
        $this->routes[] = ['POST', $path, $handler, $csrf];
    }

    public function dispatch(string $method, string $uri): void
    {
        $path = '/' . trim((string) parse_url($uri, PHP_URL_PATH), '/');
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        $query = (string) parse_url($uri, PHP_URL_QUERY);
        if ($query !== '') {
            $queryRedirect = Database::fetch('SELECT * FROM redirects WHERE source_path = ? LIMIT 1', [$path . '/?' . $query])
                ?? Database::fetch('SELECT * FROM redirects WHERE source_path = ? LIMIT 1', [$path . '?' . $query]);
            if ($queryRedirect) {
                Database::execute('UPDATE redirects SET hits = hits + 1 WHERE id = ?', [(int) $queryRedirect['id']]);
                $target = (string) $queryRedirect['target_path'];
                header('Location: ' . (str_starts_with($target, 'http') ? $target : Auth::url($target)), true, (int) $queryRedirect['status_code']);
                return;
            }
        }

        foreach ($this->routes as [$routeMethod, $routePath, $handler, $csrf]) {
            if ($routeMethod !== strtoupper($method)) {
                continue;
            }
            $routePath = preg_replace('#\{([A-Za-z_][A-Za-z0-9_]*)\.\.\.\}$#', '(?P<$1>.+)', $routePath);
            $pattern = preg_replace('#\{([A-Za-z_][A-Za-z0-9_]*)\}#', '(?P<$1>[^/]+)', $routePath);
            if (!preg_match('#^' . $pattern . '$#u', $path, $matches)) {
                continue;
            }
            if ($csrf) {
                Security::verifyCsrf();
            }
            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            $handler(...array_values($params));
            return;
        }

        $source = $path . ($query !== '' ? '?' . $query : '');
        $redirect = Database::fetch('SELECT * FROM redirects WHERE source_path = ? OR source_path = ? OR source_path = ? LIMIT 1', [$source, $path, rtrim($path, '/') . '/']);
        if ($redirect && !str_starts_with((string) $redirect['target_path'], '//')) {
            Database::execute('UPDATE redirects SET hits = hits + 1 WHERE id = ?', [(int) $redirect['id']]);
            $target = (string) $redirect['target_path'];
            header('Location: ' . (str_starts_with($target, 'http') ? $target : Auth::url($target)), true, (int) $redirect['status_code']);
            return;
        }
        http_response_code(404);
        View::render('pages/404', ['title' => 'صفحه پیدا نشد']);
    }
}

