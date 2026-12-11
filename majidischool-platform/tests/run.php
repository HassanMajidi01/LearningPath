<?php
declare(strict_types=1);

$testDb = dirname(__DIR__) . '/storage/test-' . getmypid() . '.sqlite';
putenv('DB_DRIVER=sqlite');
putenv('DB_DATABASE=' . $testDb);
putenv('APP_KEY=base64:' . base64_encode(str_repeat('t', 32)));
putenv('APP_DEBUG=false');

require dirname(__DIR__) . '/app/bootstrap.php';

use Majidi\Core\Database;
use Majidi\Core\Security;
use Majidi\Domain\Cart;
use Majidi\Domain\Content;
use Majidi\Domain\Orders;

$passes = 0;
$failures = 0;

function check(bool $condition, string $label): void
{
    global $passes, $failures;
    if ($condition) {
        $passes++;
        echo "PASS {$label}\n";
    } else {
        $failures++;
        echo "FAIL {$label}\n";
    }
}

$schema = file_get_contents(dirname(__DIR__) . '/database/migrations/001_initial.sqlite.sql');
Database::pdo()->exec((string) $schema);
Database::pdo()->exec('ALTER TABLE orders ADD COLUMN cart_hash TEXT');
$now = now();
Database::execute('INSERT INTO users (name,email,password_hash,role,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?)', ['User One','user@example.test',password_hash('StrongPass123!', PASSWORD_DEFAULT),'customer','active',$now,$now]);
$userId = (int) Database::pdo()->lastInsertId();
Database::execute('INSERT INTO users (name,email,password_hash,role,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?)', ['User Two','two@example.test',password_hash('StrongPass123!', PASSWORD_DEFAULT),'customer','active',$now,$now]);
$otherUserId = (int) Database::pdo()->lastInsertId();
Database::execute('INSERT INTO product_categories (name,slug,status) VALUES (?,?,?)', ['Tests','tests','active']);
$categoryId = (int) Database::pdo()->lastInsertId();
Database::execute('INSERT INTO products (category_id,name,slug,short_description,product_type,price_rial,status,published_at,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)', [$categoryId,'Test PDF','test-pdf','Secure download','download',300000,'published',$now,$now,$now]);
$productId = (int) Database::pdo()->lastInsertId();
Database::execute('INSERT INTO product_files (product_id,label,private_path,mime_type,file_size,created_at) VALUES (?,?,?,?,?,?)', [$productId,'test.pdf','test.pdf','application/pdf',10,$now]);

$clean = Security::cleanHtml('<p onclick="bad()">ok</p><script>alert(1)</script><a href="javascript:bad()">x</a>');
check(!str_contains($clean, '<script') && !str_contains($clean, 'onclick') && !str_contains(mb_strtolower($clean), 'javascript:'), 'HTML sanitizer removes executable content');

$_SESSION['cart'] = [];
$cart = new Cart();
$cart->add($productId);
$details = $cart->details();
check($details['total'] === 300000 && count($details['items']) === 1, 'cart total is calculated from server product price');

Database::execute('INSERT INTO coupons (code,type,value,min_order_rial,max_uses,used_count,status,created_at) VALUES (?,?,?,?,?,?,?,?)', ['TEST10','percent',10,0,10,0,'active',$now]);
$cart->applyCoupon('test10');
$discounted = $cart->details();
check($discounted['discount'] === 30000 && $discounted['total'] === 270000, 'coupon validation and integer rial discount');

$orders = new Orders();
$first = $orders->create($userId, $discounted);
$second = $orders->create($userId, $discounted);
check((int) $first['id'] === (int) $second['id'], 'duplicate checkout returns the same recent pending order');
check(count(Database::all('SELECT id FROM order_items WHERE order_id = ?', [(int) $first['id']])) === 1, 'order snapshots one item');

Database::execute("INSERT INTO entitlements (user_id,product_id,order_id,starts_at,status,created_at) VALUES (?,?,?,?,?,?)", [$userId,$productId,(int)$first['id'],$now,'active',$now]);
$entitlementId = (int) Database::pdo()->lastInsertId();
$token = $orders->issueDownloadToken($entitlementId, $userId);
check(strlen($token) > 30 && Database::fetch('SELECT id FROM download_tokens WHERE token_hash = ?', [Security::hashToken($token)]) !== null, 'short-lived download token is stored hashed');
$blocked = false;
try { $orders->issueDownloadToken($entitlementId, $otherUserId); } catch (Throwable) { $blocked = true; }
check($blocked, 'IDOR protection rejects another user entitlement');

$toc = (new Content())->toc('<h2>بخش اول</h2><p>متن</p><h3>جزئیات</h3>');
check(count($toc['items']) === 2 && str_contains($toc['html'], 'id="'), 'article table of contents is generated');

$duplicateBlocked = false;
Database::execute('INSERT INTO payments (order_id,provider,idempotency_key,amount_rial,currency,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)', [(int)$first['id'],'bale','same-key',270000,'IRR','pending',$now,$now]);
try { Database::execute('INSERT INTO payments (order_id,provider,idempotency_key,amount_rial,currency,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)', [(int)$first['id'],'bale','same-key',270000,'IRR','pending',$now,$now]); } catch (Throwable) { $duplicateBlocked = true; }
check($duplicateBlocked, 'payment idempotency key is unique');

echo "\n{$passes} passed, {$failures} failed\n";
@unlink($testDb);
exit($failures === 0 ? 0 : 1);

