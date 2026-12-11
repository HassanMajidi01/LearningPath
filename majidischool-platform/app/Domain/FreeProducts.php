<?php
declare(strict_types=1);

namespace Majidi\Domain;

use Majidi\Core\Database;
use PDO;
use RuntimeException;

final class FreeProducts
{
    public function hasAccess(int $userId, int $productId): bool
    {
        if ($userId < 1 || $productId < 1) {
            return false;
        }
        return Database::fetch(
            "SELECT id FROM entitlements WHERE user_id=? AND product_id=? AND status='active' AND (expires_at IS NULL OR expires_at>?) LIMIT 1",
            [$userId, $productId, now()]
        ) !== null;
    }

    /** @return array{id:int,created:bool} */
    public function claim(int $userId, int $productId): array
    {
        if ($userId < 1 || $productId < 1) {
            throw new RuntimeException('محصول رایگان معتبر نیست.');
        }

        return Database::transaction(function (PDO $pdo) use ($userId, $productId): array {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $productStatement = $pdo->prepare("SELECT id,price_rial,status FROM products WHERE id=?{$lock}");
            $productStatement->execute([$productId]);
            $product = $productStatement->fetch();
            if (!$product || ($product['status'] ?? '') !== 'published') {
                throw new RuntimeException('این محصول برای دریافت رایگان در دسترس نیست.');
            }
            if ((int) ($product['price_rial'] ?? -1) !== 0) {
                throw new RuntimeException('این محصول رایگان نیست و باید از مسیر خرید دریافت شود.');
            }

            $fileStatement = $pdo->prepare('SELECT id FROM product_files WHERE product_id=? AND sort_order=0 ORDER BY id DESC LIMIT 1');
            $fileStatement->execute([$productId]);
            if (!$fileStatement->fetch()) {
                throw new RuntimeException('فایل این محصول هنوز آماده دریافت نیست.');
            }

            $accessStatement = $pdo->prepare("SELECT id FROM entitlements WHERE user_id=? AND product_id=? AND status='active' AND (expires_at IS NULL OR expires_at>?) ORDER BY id DESC LIMIT 1");
            $accessStatement->execute([$userId, $productId, now()]);
            $existing = $accessStatement->fetch();
            if ($existing) {
                return ['id' => (int) $existing['id'], 'created' => false];
            }

            $timestamp = now();
            $insert = $pdo->prepare("INSERT INTO entitlements (user_id,product_id,order_id,starts_at,expires_at,status,created_at) VALUES (?,?,NULL,?,NULL,'active',?)");
            $insert->execute([$userId, $productId, $timestamp, $timestamp]);
            return ['id' => (int) $pdo->lastInsertId(), 'created' => true];
        });
    }
}
