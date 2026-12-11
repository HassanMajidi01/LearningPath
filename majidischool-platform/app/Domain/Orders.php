<?php
declare(strict_types=1);

namespace Majidi\Domain;

use Majidi\Core\Database;
use Majidi\Core\Security;
use PDO;
use RuntimeException;

final class Orders
{
    public function create(int $userId, array $cart): array
    {
        if (empty($cart['items'])) {
            throw new RuntimeException('سبد خرید خالی است.');
        }
        $productIds = array_map(static fn (array $item): int => (int) $item['id'], $cart['items']);
        sort($productIds);
        $cartHash = hash('sha256', json_encode([$userId, $productIds, (int) ($cart['coupon']['id'] ?? 0), (int) $cart['total']]));
        $recent = Database::fetch("SELECT * FROM orders WHERE user_id = ? AND cart_hash = ? AND status = 'pending' AND created_at > ? ORDER BY id DESC LIMIT 1", [$userId, $cartHash, date('Y-m-d H:i:s', time() - 600)]);
        if ($recent) {
            return $recent;
        }
        return Database::transaction(function (PDO $pdo) use ($userId, $cart, $cartHash): array {
            $number = 'MJ-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $now = now();
            $statement = $pdo->prepare('INSERT INTO orders (order_number, user_id, cart_hash, coupon_id, subtotal_rial, discount_rial, total_rial, status, payment_status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $statement->execute([$number, $userId, $cartHash, $cart['coupon']['id'] ?? null, $cart['subtotal'], $cart['discount'], $cart['total'], 'pending', 'unpaid', $now, $now]);
            $orderId = (int) $pdo->lastInsertId();
            $itemStatement = $pdo->prepare('INSERT INTO order_items (order_id, product_id, product_name, quantity, unit_price_rial, total_rial, created_at) VALUES (?, ?, ?, 1, ?, ?, ?)');
            foreach ($cart['items'] as $item) {
                $itemStatement->execute([$orderId, (int) $item['id'], $item['name'], (int) $item['price_rial'], (int) $item['price_rial'], $now]);
            }
            if (!empty($cart['coupon']['id'])) {
                $pdo->prepare('UPDATE coupons SET used_count = used_count + 1 WHERE id = ?')->execute([(int) $cart['coupon']['id']]);
            }
            return Database::fetch('SELECT * FROM orders WHERE id = ?', [$orderId]) ?? throw new RuntimeException('ثبت سفارش انجام نشد.');
        });
    }

    public function markPaid(int $orderId, int $paymentId, string $transactionId, string $trackingId, array $response): bool
    {
        return Database::transaction(function (PDO $pdo) use ($orderId, $paymentId, $transactionId, $trackingId, $response): bool {
            $order = Database::fetch('SELECT * FROM orders WHERE id = ?', [$orderId]);
            if (!$order) {
                throw new RuntimeException('سفارش پیدا نشد.');
            }
            if ($order['payment_status'] === 'paid') {
                return false;
            }
            $now = now();
            $pdo->prepare("UPDATE payments SET status = 'paid', provider_transaction_id = ?, provider_tracking_id = ?, response_json = ?, verified_at = ?, updated_at = ? WHERE id = ? AND status <> 'paid'")->execute([$transactionId, $trackingId, json_encode($response, JSON_UNESCAPED_UNICODE), $now, $now, $paymentId]);
            $pdo->prepare("UPDATE orders SET status = 'completed', payment_status = 'paid', paid_at = ?, updated_at = ? WHERE id = ?")->execute([$now, $now, $orderId]);
            $items = Database::all('SELECT product_id FROM order_items WHERE order_id = ?', [$orderId]);
            $insertSql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                ? "INSERT IGNORE INTO entitlements (user_id, product_id, order_id, starts_at, status, created_at) VALUES (?, ?, ?, ?, 'active', ?)"
                : "INSERT OR IGNORE INTO entitlements (user_id, product_id, order_id, starts_at, status, created_at) VALUES (?, ?, ?, ?, 'active', ?)";
            $insert = $pdo->prepare($insertSql);
            foreach ($items as $item) {
                $insert->execute([(int) $order['user_id'], (int) $item['product_id'], $orderId, $now, $now]);
            }
            return true;
        });
    }

    public function userOrders(int $userId): array
    {
        return Database::all('SELECT o.*, (SELECT p.provider FROM payments p WHERE p.order_id=o.id ORDER BY p.id DESC LIMIT 1) AS payment_provider FROM orders o WHERE o.user_id = ? ORDER BY o.id DESC', [$userId]);
    }

    public function entitlements(int $userId): array
    {
        return Database::all("SELECT e.*, p.name, p.slug, p.cover_path, p.product_type FROM entitlements e JOIN products p ON p.id = e.product_id WHERE e.user_id = ? AND e.status = 'active' AND (e.expires_at IS NULL OR e.expires_at > ?) ORDER BY e.id DESC", [$userId, now()]);
    }

    public function issueDownloadToken(int $entitlementId, int $userId): string
    {
        $entitlement = Database::fetch("SELECT e.id FROM entitlements e WHERE e.id = ? AND e.user_id = ? AND e.status = 'active' AND (e.expires_at IS NULL OR e.expires_at > ?)", [$entitlementId, $userId, now()]);
        if (!$entitlement) {
            throw new RuntimeException('مجوز دانلود معتبر نیست.');
        }
        $token = Security::randomToken();
        Database::execute('INSERT INTO download_tokens (entitlement_id, token_hash, expires_at, max_uses, created_at) VALUES (?, ?, ?, 5, ?)', [$entitlementId, Security::hashToken($token), date('Y-m-d H:i:s', time() + 900), now()]);
        return $token;
    }
}

