<?php
declare(strict_types=1);

require dirname(__DIR__) . '/majidischool-platform/app/bootstrap.php';

use Majidi\Core\Router;
use Majidi\Http\WebController;

$router = new Router();
$web = new WebController();

$router->get('/', [$web, 'home']);
$router->get('/shop', [$web, 'shop']);
$router->get('/shop/{slug}', [$web, 'product']);
$router->get('/cart', [$web, 'cart']);
$router->post('/cart/add', [$web, 'cartAdd']);
$router->post('/cart/remove', [$web, 'cartRemove']);
$router->post('/cart/coupon', [$web, 'cartCoupon']);
$router->get('/checkout', [$web, 'checkout']);
$router->post('/checkout', [$web, 'placeOrder']);

$router->get('/login', [$web, 'loginForm']);
$router->post('/login', [$web, 'login']);
$router->get('/register', [$web, 'registerForm']);
$router->post('/register', [$web, 'register']);
$router->post('/logout', [$web, 'logout']);
$router->get('/forgot-password', [$web, 'forgotForm']);
$router->post('/forgot-password', [$web, 'forgot']);
$router->get('/reset-password', [$web, 'resetForm']);
$router->post('/reset-password', [$web, 'reset']);
$router->get('/verify-email', [$web, 'verifyEmail']);

$learning = new \Majidi\Http\LearningController();
$router->get('/dashboard/progress', [$learning, 'dashboard']);
$router->get('/admin/progress', [$learning, 'admin']);
$router->post('/games/{id}/learning', [$learning, 'event']);

$router->get('/dashboard', [$web, 'dashboard']);
$router->get('/dashboard/orders', [$web, 'orders']);
$router->get('/dashboard/downloads', [$web, 'downloads']);
$router->get('/dashboard/profile', [$web, 'profile']);
$router->post('/dashboard/profile', [$web, 'saveProfile']);
$router->get('/dashboard/support', [$web, 'support']);
$router->post('/dashboard/support', [$web, 'supportCreate']);
$router->post('/dashboard/bale/connect', [$web, 'baleConnect']);
$router->post('/dashboard/bale/disconnect', [$web, 'baleDisconnect']);
$router->get('/download/{token}', [$web, 'download']);

$router->get('/blog', [$web, 'blog']);
$router->get('/blog/{slug}', [$web, 'article']);
$router->get('/tamrin-farsi-aval', static fn () => \Majidi\Core\Auth::redirect('/games/tamrin-farsi-aval'));
$router->get('/bank-tamrin-hamkaran', static fn () => \Majidi\Core\Auth::redirect('/games/bank-tamrin-hamkaran'));
$router->get('/games', [$web, 'games']);
$router->get('/games/{slug}', [$web, 'game']);

$router->get('/admin', [$web, 'admin']);
$router->get('/admin/products', [$web, 'adminProducts']);
$router->get('/admin/products/edit', [$web, 'adminProductForm']);
$router->post('/admin/products/save', [$web, 'adminProductSave']);
$router->get('/admin/posts', [$web, 'adminPosts']);
$router->get('/admin/posts/edit', [$web, 'adminPostForm']);
$router->post('/admin/posts/save', [$web, 'adminPostSave']);
$router->get('/admin/orders', [$web, 'adminOrders']);
$router->get('/admin/users', [$web, 'adminUsers']);
$router->get('/admin/settings', [$web, 'adminSettings']);
$router->post('/admin/settings', [$web, 'adminSettingsSave']);

$router->post('/webhooks/bale/{secret}', [$web, 'baleWebhook'], false);
$router->get('/sitemap.xml', [$web, 'sitemap']);
$router->get('/rss.xml', [$web, 'rss']);
$router->get('/robots.txt', [$web, 'robots']);
$router->get('/about', [$web, 'staticPage']);
$router->get('/contact', [$web, 'staticPage']);
$router->get('/faq', [$web, 'staticPage']);
$router->get('/terms', [$web, 'staticPage']);
$router->get('/privacy', [$web, 'staticPage']);
$router->get('/purchase-guide', [$web, 'staticPage']);
$router->get('/download-guide', [$web, 'staticPage']);
$router->get('/refund-policy', [$web, 'staticPage']);
$router->get('/order-tracking', [$web, 'staticPage']);

require dirname(__DIR__) . '/majidischool-platform/hosted-games.php';

$router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');

