<?php
declare(strict_types=1);

namespace Majidi\Domain;

use Majidi\Core\Database;
use RuntimeException;

final class MediaLibrary
{
    private const MAX_BYTES = 5 * 1024 * 1024;
    private const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /** @var callable(string,string):bool */
    private $moveUpload;

    public function __construct(?string $publicRoot = null, ?callable $moveUpload = null)
    {
        $this->publicRoot = rtrim($publicRoot ?? dirname(__DIR__, 3) . '/public_html', '/\\');
        $this->moveUpload = $moveUpload ?? static fn (string $source, string $destination): bool => move_uploaded_file($source, $destination);
    }

    private string $publicRoot;

    public function all(string $query = '', int $limit = 200): array
    {
        $query = trim($query);
        $limit = max(1, min(500, $limit));
        if ($query === '') {
            return Database::all("SELECT m.*,u.name AS owner_name FROM media m LEFT JOIN users u ON u.id=m.owner_id ORDER BY m.id DESC LIMIT {$limit}");
        }
        $like = '%' . $query . '%';
        return Database::all("SELECT m.*,u.name AS owner_name FROM media m LEFT JOIN users u ON u.id=m.owner_id WHERE m.original_name LIKE ? OR COALESCE(m.alt_text,'') LIKE ? ORDER BY m.id DESC LIMIT {$limit}", [$like, $like]);
    }

    public function upload(int $ownerId, array $upload, string $altText = ''): array
    {
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('یک تصویر معتبر برای بارگذاری انتخاب کنید.');
        }
        $source = (string) ($upload['tmp_name'] ?? '');
        $size = (int) ($upload['size'] ?? 0);
        if ($source === '' || !is_file($source) || $size < 1 || $size > self::MAX_BYTES) {
            throw new RuntimeException('حجم تصویر باید بیشتر از صفر و حداکثر ۵ مگابایت باشد.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($source) ?: '';
        if (!isset(self::MIME_EXTENSIONS[$mime]) || @getimagesize($source) === false) {
            throw new RuntimeException('فقط تصویر واقعی JPG، PNG یا WebP پذیرفته می‌شود.');
        }
        $originalName = trim((string) ($upload['name'] ?? 'image'));
        if ($originalName === '') {
            $originalName = 'image.' . self::MIME_EXTENSIONS[$mime];
        }
        $originalName = mb_substr(basename(str_replace('\\', '/', $originalName)), 0, 255);
        $altText = $this->normalizeAlt($altText);
        $relativeDirectory = 'media/' . date('Y/m');
        $directory = $this->publicRoot . '/uploads/' . $relativeDirectory;
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('پوشه رسانه قابل ساخت نیست.');
        }
        $fileName = bin2hex(random_bytes(16)) . '.' . self::MIME_EXTENSIONS[$mime];
        $relativePath = $relativeDirectory . '/' . $fileName;
        $destination = $directory . '/' . $fileName;
        if (!(($this->moveUpload)($source, $destination))) {
            throw new RuntimeException('ذخیره تصویر روی سرور انجام نشد.');
        }
        @chmod($destination, 0644);
        try {
            Database::execute(
                "INSERT INTO media (owner_id,disk,path,original_name,mime_type,size,alt_text,created_at) VALUES (?,'public',?,?,?,?,?,?)",
                [$ownerId, $relativePath, $originalName, $mime, $size, $altText !== '' ? $altText : null, now()]
            );
        } catch (\Throwable $error) {
            @unlink($destination);
            throw $error;
        }
        return Database::fetch('SELECT * FROM media WHERE id=?', [(int) Database::pdo()->lastInsertId()])
            ?? throw new RuntimeException('ثبت رسانه انجام نشد.');
    }

    public function updateAlt(int $id, string $altText): array
    {
        $media = Database::fetch('SELECT * FROM media WHERE id=?', [$id]);
        if (!$media) {
            throw new RuntimeException('رسانه پیدا نشد.');
        }
        $normalized = $this->normalizeAlt($altText);
        Database::execute('UPDATE media SET alt_text=? WHERE id=?', [$normalized !== '' ? $normalized : null, $id]);
        return [
            'media' => Database::fetch('SELECT * FROM media WHERE id=?', [$id]),
            'before' => ['alt_text' => $media['alt_text']],
            'after' => ['alt_text' => $normalized !== '' ? $normalized : null],
        ];
    }

    public function publicImagePath(int $id): ?string
    {
        if ($id < 1) {
            return null;
        }
        $media = Database::fetch('SELECT disk,path,mime_type FROM media WHERE id=?', [$id]);
        if (!$media || ($media['disk'] ?? '') !== 'public' || !isset(self::MIME_EXTENSIONS[(string) ($media['mime_type'] ?? '')])) {
            throw new RuntimeException('تصویر انتخاب‌شده در کتابخانه رسانه معتبر نیست.');
        }
        $path = str_replace('\\', '/', trim((string) ($media['path'] ?? ''), '/'));
        if ($path === '' || str_contains($path, '..') || !preg_match('#^media/[A-Za-z0-9._/-]+$#', $path)) {
            throw new RuntimeException('مسیر تصویر انتخاب‌شده معتبر نیست.');
        }
        return $path;
    }

    public function formImage(int $ownerId, ?string $previousPath, ?string $previousAlt): array
    {
        if (($_POST['image_remove'] ?? '') === '1') {
            return [null, null];
        }
        $alt = isset($_POST['image_alt']) ? $this->normalizeAlt((string) $_POST['image_alt']) : $previousAlt;
        $upload = $_FILES['image_upload'] ?? [];
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $image = $this->upload($ownerId, $upload, $alt ?? '');
            return [$image['path'], $alt];
        }
        $id = (int) ($_POST['image_media_id'] ?? 0);
        $path = $id ? $this->publicImagePath($id) : $previousPath;
        return [$path, $path !== null ? $alt : null];
    }

    private function normalizeAlt(string $altText): string
    {
        $altText = trim(preg_replace('/\s+/u', ' ', $altText) ?? '');
        if (mb_strlen($altText) > 500) {
            throw new RuntimeException('متن جایگزین تصویر حداکثر ۵۰۰ نویسه است.');
        }
        return $altText;
    }
}
