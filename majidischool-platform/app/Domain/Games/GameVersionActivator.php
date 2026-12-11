<?php
declare(strict_types=1);

namespace Majidi\Domain\Games;

use Majidi\Core\Database;
use RuntimeException;

final class GameVersionActivator
{
    public function __construct(private readonly string $storageRoot)
    {
    }

    public function activate(int $gameId, int $versionId): array
    {
        $row = Database::fetch(
            'SELECT g.id AS game_id,g.slug,g.current_version_id,gv.id AS version_id,gv.version_number,gv.storage_path,gv.entry_file,gv.processing_status '
            . 'FROM games g JOIN game_versions gv ON gv.game_id=g.id WHERE g.id=? AND gv.id=? LIMIT 1',
            [$gameId, $versionId]
        );
        if (!$row) {
            throw new RuntimeException('نسخه انتخاب‌شده متعلق به این تمرین نیست.');
        }
        if ((string) $row['processing_status'] !== 'published') {
            throw new RuntimeException('فقط نسخه‌ای که قبلاً با موفقیت منتشر شده قابل بازگردانی است.');
        }
        if (!preg_match('/^[a-z0-9][a-z0-9-]*$/', (string) $row['slug'])) {
            throw new RuntimeException('نامک تمرین برای بازگردانی امن معتبر نیست.');
        }

        $root = realpath(rtrim($this->storageRoot, '/\\'));
        if ($root === false || !is_dir($root)) {
            throw new RuntimeException('فضای خصوصی نسخه‌های بازی در دسترس نیست.');
        }
        $relativeDirectory = str_replace('\\', '/', trim((string) $row['storage_path'], '/\\'));
        $versionDirectory = realpath($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeDirectory));
        if ($versionDirectory === false || !str_starts_with($versionDirectory, $root . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('فایل خصوصی نسخه انتخاب‌شده پیدا نشد.');
        }
        $entry = str_replace('\\', '/', ltrim((string) $row['entry_file'], '/\\'));
        $entryPath = realpath($versionDirectory . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $entry));
        if ($entryPath === false || !is_file($entryPath) || !str_starts_with($entryPath, $versionDirectory . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('فایل شروع نسخه انتخاب‌شده معتبر یا در دسترس نیست.');
        }
        $previousVersionId = (int) ($row['current_version_id'] ?? 0);
        Database::transaction(function () use ($gameId, $versionId, $relativeDirectory, $entry): void {
            Database::execute(
                "UPDATE games SET current_version_id=?,entry_path=?,status='published',published_at=?,updated_at=? WHERE id=?",
                [$versionId, $relativeDirectory . '/' . $entry, now(), now(), $gameId]
            );
            Database::execute(
                "UPDATE game_versions SET processing_status='published',published_at=COALESCE(published_at,?) WHERE id=?",
                [now(), $versionId]
            );
        });

        return [
            'game_id' => $gameId,
            'previous_version_id' => $previousVersionId,
            'version_id' => $versionId,
            'version_number' => (int) $row['version_number'],
            'entry_path' => $relativeDirectory . '/' . $entry,
        ];
    }
}
