<?php
declare(strict_types=1);

namespace Majidi\Domain;

use Majidi\Core\Database;
use PDO;
use RuntimeException;

final class UserAdministration
{
    private const ROLES = ['customer', 'editor', 'admin', 'super_admin'];
    private const STATUSES = ['active', 'inactive'];

    public function updateAccess(int $actorId, int $userId, string $role, string $status): array
    {
        $actor = Database::fetch('SELECT id,role,status FROM users WHERE id=?', [$actorId]);
        if (!$actor || $actor['role'] !== 'super_admin' || $actor['status'] !== 'active') {
            throw new RuntimeException('فقط مدیر ارشد فعال می‌تواند دسترسی کاربران را تغییر دهد.');
        }
        if (!in_array($role, self::ROLES, true) || !in_array($status, self::STATUSES, true)) {
            throw new RuntimeException('نقش یا وضعیت انتخاب‌شده معتبر نیست.');
        }
        $target = Database::fetch('SELECT id,name,email,role,status FROM users WHERE id=?', [$userId]);
        if (!$target) {
            throw new RuntimeException('کاربر موردنظر پیدا نشد.');
        }
        if ($actorId === $userId && ($role !== 'super_admin' || $status !== 'active')) {
            throw new RuntimeException('برای جلوگیری از قفل‌شدن پنل، نمی‌توانید نقش یا وضعیت حساب خودتان را کاهش دهید.');
        }
        $removesActiveSuperAdmin = $target['role'] === 'super_admin'
            && $target['status'] === 'active'
            && ($role !== 'super_admin' || $status !== 'active');
        if ($removesActiveSuperAdmin) {
            $count = (int) (Database::fetch("SELECT COUNT(*) AS total FROM users WHERE role='super_admin' AND status='active'")['total'] ?? 0);
            if ($count <= 1) {
                throw new RuntimeException('آخرین مدیر ارشد فعال را نمی‌توان غیرفعال یا تنزل نقش داد.');
            }
        }

        Database::transaction(function (PDO $pdo) use ($userId, $role, $status): void {
            $pdo->prepare('UPDATE users SET role=?,status=?,updated_at=? WHERE id=?')->execute([$role, $status, now(), $userId]);
            if ($status !== 'active') {
                $pdo->prepare('DELETE FROM remember_tokens WHERE user_id=?')->execute([$userId]);
            }
        });

        return [
            'before' => ['role'=>(string)$target['role'], 'status'=>(string)$target['status']],
            'after' => ['role'=>$role, 'status'=>$status],
            'user' => ['id'=>(int)$target['id'], 'name'=>(string)$target['name'], 'email'=>(string)$target['email']],
        ];
    }
}
