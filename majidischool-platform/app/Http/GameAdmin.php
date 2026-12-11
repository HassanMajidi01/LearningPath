<?php
declare(strict_types=1);

namespace Majidi\Http;

use Majidi\Core\Auth;
use Majidi\Core\Database;
use Majidi\Core\Security;
use Majidi\Core\View;
use Majidi\Domain\Games\GameRuntime;
use Majidi\Domain\Games\GameUpload;
use Majidi\Domain\MediaLibrary;
use RuntimeException;

final class GameAdmin
{
    public function form(): void
    {
        Auth::requireRole(['super_admin', 'admin']);
        $id = (int) ($_GET['id'] ?? 0);
        $game = $id ? Database::fetch('SELECT * FROM games WHERE id=?', [$id]) : null;
        if ($id && !$game) {
            View::render('pages/404', ['title' => 'بازی پیدا نشد'], 404);
            return;
        }
        $this->render($game ? GameRuntime::workingCopy($game) : []);
    }

    private function render(array $game, ?string $error = null, int $status = 200): void
    {
        $games = Database::all('SELECT id, title, slug, status FROM games ORDER BY id DESC');
        $media = (new MediaLibrary())->all();
        View::render('pages/hosted-games', compact('game', 'games', 'media', 'error') + ['title' => 'مدیریت بازی‌ها'], $status);
    }

    public function save(): void
    {
        $actor = Auth::requireRole(['super_admin', 'admin']);
        $postLimit = ini_parse_quantity((string) ini_get('post_max_size'));
        if ($postLimit > 0 && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $postLimit) {
            $this->render([], 'حجم درخواست بیش از سقف سرور است. فایل بازی می‌تواند حداکثر ۲۰ مگابایت باشد.', 413);
            return;
        }
        try {
            Security::verifyCsrf();
        } catch (RuntimeException $error) {
            $this->render([], $error->getMessage(), 403);
            return;
        }
        $id = (int) ($_POST['id'] ?? 0);
        $old = $id ? Database::fetch('SELECT * FROM games WHERE id=?', [$id]) : null;
        if ($id && !$old) {
            View::render('pages/404', ['title' => 'بازی پیدا نشد'], 404);
            return;
        }
        $input = static fn(string $key): string => trim(is_string($_POST[$key] ?? null) ? $_POST[$key] : '');
        $original = $old;
        $old = $old ? GameRuntime::workingCopy($old) : null;
        $game = $old ?? [];
        foreach (['title', 'slug', 'description', 'designer_name', 'subject', 'topic'] as $field) {
            $game[$field] = $input($field);
        }
        $newPackage = null;
        try {
            $limits = ['title' => 255, 'description' => 2000, 'designer_name' => 190, 'subject' => 100, 'topic' => 120];
            foreach ($limits as $field => $limit) {
                if (mb_strlen($game[$field]) > $limit) {
                    throw new RuntimeException('طول یکی از فیلدهای بازی بیش از حد مجاز است.');
                }
            }
            if ($game['title'] === '' || $game['description'] === '' || strlen($game['slug']) > 100
                || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $game['slug'])) {
                throw new RuntimeException('عنوان، نامک انگلیسی و معرفی معتبر وارد کنید.');
            }
            if (Database::fetch('SELECT id FROM games WHERE slug=? AND id<>?', [$game['slug'], $id])) {
                throw new RuntimeException('این نامک قبلاً ثبت شده است.');
            }
            $upload = $_FILES['game_package'] ?? [];
            $key = $old['package_key'] ?? null;
            $entry = $old['entry_path'] ?? '';
            $reportsResults = (int) ($old['reports_results'] ?? 0);
            $exerciseManifest = $old['learning_exercises'] ?? null;
            if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                [$newPackage, $entry, $reportsResults, $exerciseManifest] = (new GameUpload())->save($upload);
                $key = $newPackage;
            } elseif (!$key || $input('entry_path') !== '') {
                $entry = GameRuntime::legacyPath($input('entry_path') ?: $entry);
                if (!preg_match('~^(?:[\p{L}\p{M}\p{N}_ -]+/)+index\.html?$~uD', $entry)
                    || !GameRuntime::file(GameRuntime::legacyRoot(), $entry)) {
                    throw new RuntimeException('یک فایل بازی بارگذاری کنید یا مسیر index.html داخل game-files را بررسی کنید.');
                }
                $key = null;
                $reportsResults = 0;
                $exerciseManifest = null;
            }

            $hostedCover = GameRuntime::legacyPath($input('cover_path'));
            if ($hostedCover !== '' && (!preg_match('/\.(?:png|webp|jpe?g)$/iD', $hostedCover)
                || !GameRuntime::file(GameRuntime::legacyRoot(), $hostedCover))) {
                throw new RuntimeException('تصویر کارت در مسیر مشخص‌شده پیدا نشد.');
            }
            [$cover, $alt] = (new MediaLibrary())->formImage(
                (int) $actor['id'], $hostedCover !== '' ? 'game-files/' . $hostedCover : ($old['cover_path'] ?? null),
                $old['cover_alt'] ?? null
            );
            $action = $input('action');
            $status = $action === 'publish' ? 'published' : 'draft';
            $values = [
                $game['title'], $game['slug'], $game['description'], $game['designer_name'], $game['subject'], $game['topic'],
                $cover, $alt, $entry, $key, $reportsResults, $exerciseManifest, $status,
                $status === 'published' ? ($old['published_at'] ?? now()) : ($old['published_at'] ?? null), now(),
            ];
            if ($id && $original['status'] === 'published' && $status === 'draft') {
                $draft = array_replace($game, [
                    'entry_path' => $entry, 'package_key' => $key, 'reports_results' => $reportsResults,
                    'cover_path' => $cover, 'cover_alt' => $alt, 'learning_exercises' => $exerciseManifest, 'status' => 'draft',
                ]);
                $json = json_encode($draft, JSON_THROW_ON_ERROR);
                $sql = 'INSERT INTO game_working_copies (game_id,draft_json) VALUES (?,?)';
                $sql .= Database::pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite'
                    ? ' ON CONFLICT (game_id) DO UPDATE SET draft_json=excluded.draft_json'
                    : ' ON DUPLICATE KEY UPDATE draft_json=VALUES(draft_json)';
                Database::execute($sql, [$id, $json]);
            } elseif ($id) {
                Database::transaction(static function () use ($values, $id): void {
                    Database::execute(
                        'UPDATE games SET title=?, slug=?, description=?, designer_name=?, subject=?, topic=?, cover_path=?, cover_alt=?, entry_path=?, package_key=?, reports_results=?, learning_exercises=?, status=?, published_at=?, updated_at=? WHERE id=?',
                        [...$values, $id]
                    );
                    Database::execute('DELETE FROM game_working_copies WHERE game_id=?', [$id]);
                });
            } else {
                Database::execute(
                    "INSERT INTO games (title,slug,description,designer_name,subject,topic,cover_path,cover_alt,entry_path,package_key,reports_results,learning_exercises,status,published_at,updated_at,created_at,grade,activity_type,access_type)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'عمومی','educational_game','free')",
                    [...$values, now()]
                );
                $id = (int) Database::pdo()->lastInsertId();
            }
        } catch (\Throwable $error) {
            if ($newPackage !== null) {
                GameUpload::discard($newPackage);
            }
            $this->render($game, $error instanceof RuntimeException && !($error instanceof \PDOException)
                ? $error->getMessage() : 'ذخیرهٔ بازی انجام نشد. نامک و تنظیمات ذخیره‌سازی را بررسی کنید.', 422);
            return;
        }
        flash($status === 'published' ? 'بازی منتشر شد.' : 'پیش‌نویس بازی ذخیره شد.');
        Auth::redirect('/admin/games?id=' . $id . ($action === 'preview' ? '&preview=1' : ''));
    }
}
