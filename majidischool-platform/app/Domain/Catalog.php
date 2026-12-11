<?php
declare(strict_types=1);

namespace Majidi\Domain;

use Majidi\Core\Database;

final class Catalog
{
    public function categories(): array
    {
        return Database::all("SELECT * FROM product_categories WHERE status = 'active' ORDER BY sort_order, name");
    }

    public function products(array $filters = [], int $page = 1, int $perPage = 12): array
    {
        $where = ["p.status = 'published'", '(p.published_at IS NULL OR p.published_at <= ?)'];
        $params = [now()];
        if (!empty($filters['q'])) {
            $where[] = '(p.name LIKE ? OR p.short_description LIKE ?)';
            $term = '%' . trim((string) $filters['q']) . '%';
            $params[] = $term;
            $params[] = $term;
        }
        if (!empty($filters['category'])) {
            $where[] = 'c.slug = ?';
            $params[] = $filters['category'];
        }
        if (!empty($filters['type'])) {
            $where[] = 'p.product_type = ?';
            $params[] = $filters['type'];
        }
        $order = match ($filters['sort'] ?? '') {
            'price-asc' => 'p.price_rial ASC',
            'price-desc' => 'p.price_rial DESC',
            'oldest' => 'p.published_at ASC',
            default => 'p.published_at DESC, p.id DESC',
        };
        $offset = max(0, ($page - 1) * $perPage);
        $sql = 'SELECT p.*, c.name AS category_name, c.slug AS category_slug FROM products p LEFT JOIN product_categories c ON c.id = p.category_id WHERE ' . implode(' AND ', $where) . " ORDER BY {$order} LIMIT {$perPage} OFFSET {$offset}";
        return Database::all($sql, $params);
    }

    public function productBySlug(string $slug): ?array
    {
        return Database::fetch("SELECT p.*, c.name AS category_name FROM products p LEFT JOIN product_categories c ON c.id = p.category_id WHERE p.slug = ? AND p.status = 'published' LIMIT 1", [$slug]);
    }

    public function productById(int $id): ?array
    {
        return Database::fetch("SELECT * FROM products WHERE id = ? AND status = 'published'", [$id]);
    }

    public function related(array $product, int $limit = 4): array
    {
        return Database::all("SELECT * FROM products WHERE status = 'published' AND id <> ? AND (category_id = ? OR subject = ?) ORDER BY published_at DESC LIMIT {$limit}", [(int) $product['id'], $product['category_id'], $product['subject']]);
    }
}

