<?php
declare(strict_types=1);

namespace Majidi\Domain;

use DOMDocument;
use DOMXPath;
use Majidi\Core\Database;

final class Content
{
    public function posts(int $page = 1, int $perPage = 10): array
    {
        $offset = max(0, ($page - 1) * $perPage);
        return Database::all("SELECT p.*, u.name AS author_name, c.name AS category_name FROM posts p JOIN users u ON u.id = p.author_id LEFT JOIN content_categories c ON c.id = p.category_id WHERE p.status = 'published' AND p.published_at <= ? ORDER BY p.published_at DESC LIMIT {$perPage} OFFSET {$offset}", [now()]);
    }

    public function post(string $slug): ?array
    {
        return Database::fetch("SELECT p.*, u.name AS author_name, c.name AS category_name FROM posts p JOIN users u ON u.id = p.author_id LEFT JOIN content_categories c ON c.id = p.category_id WHERE p.slug = ? AND p.status = 'published' AND p.published_at <= ? LIMIT 1", [$slug, now()]);
    }

    public function toc(string $html): array
    {
        if (trim($html) === '') {
            return ['html' => '', 'items' => []];
        }
        $document = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8" ?><div id="article-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        $xpath = new DOMXPath($document);
        $items = [];
        $used = [];
        foreach ($xpath->query('//h2|//h3') ?: [] as $heading) {
            $text = trim($heading->textContent);
            if ($text === '') {
                continue;
            }
            $base = slugify($text);
            $id = $base;
            $index = 2;
            while (isset($used[$id])) {
                $id = $base . '-' . $index++;
            }
            $used[$id] = true;
            $heading->setAttribute('id', $id);
            $items[] = ['id' => $id, 'title' => $text, 'level' => strtolower($heading->nodeName)];
        }
        $root = $document->getElementById('article-root');
        $rendered = '';
        if ($root) {
            foreach ($root->childNodes as $node) {
                $rendered .= $document->saveHTML($node);
            }
        }
        return ['html' => $rendered, 'items' => $items];
    }
}

