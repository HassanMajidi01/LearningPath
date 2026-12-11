<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use Majidi\Core\Database;
use Majidi\Core\Security;

$options = getopt('', ['posts::', 'pages::', 'products::', 'author-email::', 'dry-run']);
$dryRun = array_key_exists('dry-run', $options);
$authorEmail = (string) ($options['author-email'] ?? '');
if (!filter_var($authorEmail, FILTER_VALIDATE_EMAIL)) {
    throw new RuntimeException('Supply a valid --author-email.');
}
$author = Database::fetch('SELECT id FROM users WHERE email = ?', [$authorEmail]);
if (!$author) {
    throw new RuntimeException('Migration author account not found: ' . $authorEmail);
}

$report = ['posts' => 0, 'products' => 0, 'redirects' => 0, 'skipped' => 0];

function readJsonOption(array $options, string $key): array
{
    if (empty($options[$key])) return [];
    $raw = file_get_contents((string) $options[$key]);
    $data = json_decode((string) $raw, true);
    if (!is_array($data)) throw new RuntimeException("Invalid JSON: {$key}");
    return $data;
}

function addRedirect(string $source, string $target, bool $dryRun, array &$report): void
{
    if (Database::fetch('SELECT id FROM redirects WHERE source_path = ?', [$source])) return;
    if (!$dryRun) Database::execute('INSERT INTO redirects (source_path,target_path,status_code,created_at) VALUES (?,?,301,?)', [$source,$target,now()]);
    $report['redirects']++;
}

foreach (readJsonOption($options, 'posts') as $wp) {
    $wpId = (int) ($wp['id'] ?? 0);
    if ($wpId <= 0 || Database::fetch('SELECT id FROM posts WHERE wp_post_id = ?', [$wpId])) { $report['skipped']++; continue; }
    $title = html_entity_decode(strip_tags((string) ($wp['title']['rendered'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $slug = urldecode((string) ($wp['slug'] ?? slugify($title)));
    $excerpt = trim(strip_tags((string) ($wp['excerpt']['rendered'] ?? '')));
    $content = Security::cleanHtml((string) ($wp['content']['rendered'] ?? ''));
    if (!$dryRun) Database::execute('INSERT INTO posts (wp_post_id,author_id,title,slug,excerpt,content_html,status,published_at,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)', [$wpId,(int)$author['id'],$title,$slug,$excerpt,$content,($wp['status']??'')==='publish'?'published':'draft',str_replace('T',' ',(string)($wp['date']??now())),now(),str_replace('T',' ',(string)($wp['modified']??now()))]);
    addRedirect('/blog/?p=' . $wpId, '/blog/' . $slug, $dryRun, $report);
    addRedirect('/blog/' . $slug . '/', '/blog/' . $slug, $dryRun, $report);
    $report['posts']++;
}

foreach (readJsonOption($options, 'products') as $wp) {
    $wpId = (int) ($wp['id'] ?? 0);
    if ($wpId <= 0) { $report['skipped']++; continue; }
    $name = html_entity_decode(strip_tags((string) ($wp['name'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $existing = Database::fetch('SELECT * FROM products WHERE wp_product_id = ? OR name = ? LIMIT 1', [$wpId,$name]);
    $slug = urldecode((string) ($wp['slug'] ?? slugify($name)));
    $currency = (string) ($wp['prices']['currency_code'] ?? 'IRT');
    $rawPrice = (int) ($wp['prices']['price'] ?? 0);
    $priceRial = $currency === 'IRT' ? $rawPrice * 10 : $rawPrice;
    $short = trim(strip_tags((string) ($wp['short_description'] ?? '')));
    $description = Security::cleanHtml((string) ($wp['description'] ?? ''));
    $targetSlug = $existing ? (string) $existing['slug'] : $slug;
    if (!$dryRun) {
        if ($existing) {
            Database::execute('UPDATE products SET wp_product_id=?,short_description=?,description_html=?,price_rial=?,status=?,updated_at=? WHERE id=?', [$wpId,$short,$description,$priceRial,'published',now(),(int)$existing['id']]);
        } else {
            Database::execute('INSERT INTO products (wp_product_id,name,slug,short_description,description_html,product_type,price_rial,status,published_at,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [$wpId,$name,$slug,$short,$description,'download',$priceRial,'published',now(),now(),now()]);
        }
    }
    addRedirect('/blog/product/' . rawurlencode($slug) . '/', '/shop/' . $targetSlug, $dryRun, $report);
    $report['products']++;
}

$pageRedirects = ['shop'=>'/shop','cart'=>'/cart','checkout'=>'/checkout','my-account'=>'/dashboard'];
foreach (readJsonOption($options, 'pages') as $page) {
    $slug = (string) ($page['slug'] ?? '');
    if (isset($pageRedirects[$slug])) addRedirect('/blog/' . $slug . '/', $pageRedirects[$slug], $dryRun, $report);
    else $report['skipped']++;
}

echo json_encode($report + ['dry_run' => $dryRun], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
