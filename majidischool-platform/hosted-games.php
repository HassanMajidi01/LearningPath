<?php
declare(strict_types=1);

use Majidi\Core\Auth;
use Majidi\Core\Database;
use Majidi\Core\View;

$router->get('/admin/games', static function (): void {
    Auth::requireRole(['super_admin', 'admin']);
    $games = Database::all('SELECT title, slug, status FROM games ORDER BY id DESC');
    View::render('pages/hosted-games', ['title' => 'مدیریت بازی‌ها', 'games' => $games]);
});

$router->post('/admin/games', static function (): void {
    Auth::requireRole(['super_admin', 'admin']);
    $input = static fn(string $key): string => trim(is_string($_POST[$key] ?? null) ? $_POST[$key] : '');
    $title = $input('title');
    $slug = $input('slug');
    $description = $input('description');
    $designer = $input('designer_name');
    $subject = $input('subject');
    $topic = $input('topic');
    $entry = preg_replace('~^/?game-files/~', '', $input('entry_path'));
    $cover = preg_replace('~^/?game-files/~', '', $input('cover_path'));
    $root = realpath(dirname(__DIR__) . '/public_html/game-files');
    $exists = static function (string $path, string $pattern) use ($root): bool {
        if ($root === false || strlen($path) > 480 || !preg_match($pattern, $path)) {
            return false;
        }
        $file = realpath($root . '/' . $path);
        return $file !== false && str_starts_with($file, $root . DIRECTORY_SEPARATOR)
            && is_file($file) && is_readable($file);
    };

    $error = null;
    if ($title === '' || mb_strlen($title) > 255 || mb_strlen($designer) > 190
        || mb_strlen($subject) > 100 || mb_strlen($topic) > 120
        || $description === '' || mb_strlen($description) > 2000
        || !preg_match('~^[a-z0-9]+(?:-[a-z0-9]+)*$~D', $slug) || strlen($slug) > 100) {
        $error = 'عنوان، نامک انگلیسی و معرفی معتبر وارد کنید.';
    } elseif (!$exists($entry, '~^(?:[a-zA-Z0-9_-]+/)+index\.html?$~D')) {
        $error = 'فایل index.html باید در یک پوشه زیر game-files وجود داشته باشد.';
    } elseif ($cover !== '' && !$exists($cover, '~^(?:[a-zA-Z0-9_-]+/)+[a-zA-Z0-9_-]+\.(?:png|webp|jpe?g)$~iD')) {
        $error = 'تصویر کارت در مسیر مشخص‌شده پیدا نشد.';
    } elseif (Database::fetch('SELECT id FROM games WHERE slug = ?', [$slug])) {
        $error = 'این نامک قبلاً ثبت شده است.';
    }

    if ($error !== null) {
        $games = Database::all('SELECT title, slug, status FROM games ORDER BY id DESC');
        View::render('pages/hosted-games', ['title' => 'مدیریت بازی‌ها', 'games' => $games, 'error' => $error], 422);
        return;
    }

    $date = now();
    Database::execute(
        "INSERT INTO games (title, slug, description, designer_name, grade, subject, topic, activity_type, cover_path, entry_path, access_type, status, published_at, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, 'educational_game', ?, ?, 'free', 'published', ?, ?, ?)",
        [$title, $slug, $description, $designer, 'عمومی', $subject, $topic, $cover !== '' ? 'game-files/' . $cover : null, $entry, $date, $date, $date]
    );
    Auth::redirect('/admin/games');
});
