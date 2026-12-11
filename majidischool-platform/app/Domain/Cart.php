<?php
declare(strict_types=1);

namespace Majidi\Domain;

use Majidi\Core\Database;
use RuntimeException;

final class Cart
{
    public function add(int $productId): void
    {
        $product = (new Catalog())->productById($productId);
        if (!$product) {
            throw new RuntimeException('محصول پیدا نشد یا در دسترس نیست.');
        }
        $_SESSION['cart'] ??= [];
        $_SESSION['cart'][(string) $productId] = 1;
    }

    public function remove(int $productId): void
    {
        unset($_SESSION['cart'][(string) $productId]);
    }

    public function applyCoupon(string $code): void
    {
        $coupon = Database::fetch("SELECT * FROM coupons WHERE UPPER(code) = UPPER(?) AND status = 'active'", [trim($code)]);
        if (!$coupon || ($coupon['starts_at'] && strtotime((string) $coupon['starts_at']) > time()) || ($coupon['expires_at'] && strtotime((string) $coupon['expires_at']) < time()) || ($coupon['max_uses'] !== null && (int) $coupon['used_count'] >= (int) $coupon['max_uses'])) {
            throw new RuntimeException('کد تخفیف معتبر نیست یا منقضی شده است.');
        }
        $_SESSION['coupon_id'] = (int) $coupon['id'];
    }

    public function details(): array
    {
        $ids = array_values(array_filter(array_map('intval', array_keys($_SESSION['cart'] ?? []))));
        if (!$ids) {
            return ['items' => [], 'subtotal' => 0, 'discount' => 0, 'total' => 0, 'coupon' => null];
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $items = Database::all("SELECT * FROM products WHERE id IN ({$marks}) AND status = 'published'", $ids);
        $subtotal = array_sum(array_map(static fn (array $item): int => (int) $item['price_rial'], $items));
        $coupon = !empty($_SESSION['coupon_id']) ? Database::fetch("SELECT * FROM coupons WHERE id = ? AND status = 'active'", [(int) $_SESSION['coupon_id']]) : null;
        $discount = 0;
        if ($coupon && $subtotal >= (int) $coupon['min_order_rial']) {
            $discount = $coupon['type'] === 'percent'
                ? min($subtotal, (int) round($subtotal * ((int) $coupon['value'] / 100)))
                : min($subtotal, (int) $coupon['value']);
        }
        return ['items' => $items, 'subtotal' => $subtotal, 'discount' => $discount, 'total' => max(0, $subtotal - $discount), 'coupon' => $coupon];
    }

    public function clear(): void
    {
        unset($_SESSION['cart'], $_SESSION['coupon_id']);
    }
}

