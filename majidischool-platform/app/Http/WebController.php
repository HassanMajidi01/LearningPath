<?php
declare(strict_types=1);

namespace Majidi\Http;

use Majidi\Core\Auth;
use Majidi\Core\Config;
use Majidi\Core\Database;
use Majidi\Core\Mailer;
use Majidi\Core\Security;
use Majidi\Core\View;
use Majidi\Domain\Cart;
use Majidi\Domain\Catalog;
use Majidi\Domain\Content;
use Majidi\Domain\Orders;
use Majidi\Domain\Payments\BaleGateway;
use PDO;
use RuntimeException;

final class WebController
{
    public function home(): void
    {
        $products = (new Catalog())->products([], 1, 4);
        $posts = (new Content())->posts(1, 3);
        $privateClass = $this->privateClassSettings();
        View::render('pages/home', compact('products', 'posts', 'privateClass') + ['title' => 'مدرسه مجازی مجیدی']);
    }

    public function shop(): void
    {
        $catalog = new Catalog();
        $filters = [
            'q' => trim((string) ($_GET['q'] ?? '')),
            'category' => trim((string) ($_GET['category'] ?? '')),
            'type' => trim((string) ($_GET['type'] ?? '')),
            'sort' => trim((string) ($_GET['sort'] ?? '')),
        ];
        $products = $catalog->products($filters, max(1, (int) ($_GET['page'] ?? 1)));
        $categories = $catalog->categories();
        View::render('pages/shop', compact('products', 'categories', 'filters') + ['title' => 'فروشگاه آموزشی']);
    }

    public function product(string $slug): void
    {
        $catalog = new Catalog();
        $product = $catalog->productBySlug(urldecode($slug));
        if (!$product) {
            View::render('pages/404', ['title' => 'محصول پیدا نشد'], 404);
            return;
        }
        $related = $catalog->related($product);
        $jsonLd = [
            ['@context'=>'https://schema.org','@type'=>'Product','name'=>$product['name'],'description'=>$product['short_description'],'image'=>$product['cover_path'] ? Auth::url('/uploads/'.$product['cover_path']) : Auth::url('/assets/default-product.png'),'brand'=>['@type'=>'Brand','name'=>'مدرسه مجازی مجیدی'],'offers'=>['@type'=>'Offer','priceCurrency'=>'IRR','price'=>(int)$product['price_rial'],'availability'=>'https://schema.org/InStock','url'=>Auth::url('/shop/'.$product['slug'])]],
            ['@context'=>'https://schema.org','@type'=>'BreadcrumbList','itemListElement'=>[['@type'=>'ListItem','position'=>1,'name'=>'خانه','item'=>Auth::url('/')],['@type'=>'ListItem','position'=>2,'name'=>'فروشگاه','item'=>Auth::url('/shop')],['@type'=>'ListItem','position'=>3,'name'=>$product['name'],'item'=>Auth::url('/shop/'.$product['slug'])]]],
        ];
        View::render('pages/product', compact('product', 'related', 'jsonLd') + ['title' => $product['seo_title'] ?: $product['name'], 'description' => $product['seo_description'] ?: $product['short_description']]);
    }

    public function cart(): void
    {
        $cart = (new Cart())->details();
        View::render('pages/cart', compact('cart') + ['title' => 'سبد خرید']);
    }

    public function cartAdd(): void
    {
        try {
            (new Cart())->add((int) ($_POST['product_id'] ?? 0));
            flash('محصول به سبد خرید اضافه شد.');
        } catch (\Throwable $error) {
            flash($error->getMessage(), 'error');
        }
        Auth::redirect('/cart');
    }

    public function cartRemove(): void
    {
        (new Cart())->remove((int) ($_POST['product_id'] ?? 0));
        flash('محصول از سبد خرید حذف شد.');
        Auth::redirect('/cart');
    }

    public function cartCoupon(): void
    {
        try {
            (new Cart())->applyCoupon((string) ($_POST['code'] ?? ''));
            flash('کد تخفیف اعمال شد.');
        } catch (\Throwable $error) {
            flash($error->getMessage(), 'error');
        }
        Auth::redirect('/cart');
    }

    public function checkout(): void
    {
        $user = Auth::requireUser();
        $cart = (new Cart())->details();
        if (!$cart['items']) {
            Auth::redirect('/cart');
        }
        $paymentSettings = $this->paymentSettings();
        View::render('pages/checkout', compact('cart', 'user', 'paymentSettings') + ['title' => 'تکمیل خرید']);
    }

    public function placeOrder(): void
    {
        $user = Auth::requireUser();
        $cartService = new Cart();
        $cart = $cartService->details();
        try {
            $order = (new Orders())->create((int) $user['id'], $cart);
            if ((int) $order['total_rial'] === 0) {
                $this->completeFreeOrder($order);
                $cartService->clear();
                flash('محصول رایگان به حساب شما افزوده شد.');
                Auth::redirect('/dashboard/downloads');
            }
            $method = (string) ($_POST['payment_method'] ?? '');
            $settings = $this->paymentSettings();
            if ($method === 'bale') {
                if (empty($user['bale_chat_id'])) {
                    throw new RuntimeException('برای پرداخت با بله‌پی، ابتدا حساب بله را از بخش اطلاعات حساب متصل کنید.');
                }
                $items = Database::all('SELECT * FROM order_items WHERE order_id = ?', [(int) $order['id']]);
                $payment = Database::fetch('SELECT * FROM payments WHERE order_id = ? AND provider = ? ORDER BY id DESC LIMIT 1', [(int) $order['id'], 'bale']);
                if (!$payment) {
                    $now = now();
                    Database::execute('INSERT INTO payments (order_id, provider, idempotency_key, amount_rial, currency, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [(int) $order['id'], 'bale', 'bale-order-' . $order['id'], (int) $order['total_rial'], 'IRR', 'pending', $now, $now]);
                    $payment = Database::fetch('SELECT * FROM payments WHERE order_id = ? AND provider = ?', [(int) $order['id'], 'bale']);
                }
                if (empty($payment['response_json'])) {
                    $response = (new BaleGateway())->create($order, $user, $items);
                    Database::execute('UPDATE payments SET request_json = ?, response_json = ?, updated_at = ? WHERE id = ?', [json_encode(['order' => $order['order_number'], 'amount_rial' => (int) $order['total_rial']], JSON_UNESCAPED_UNICODE), json_encode($response, JSON_UNESCAPED_UNICODE), now(), (int) $payment['id']]);
                }
                $message = 'درخواست پرداخت به گفت‌وگوی شما با بازوی بله ارسال شد. پس از پرداخت، دسترسی خودکار فعال می‌شود.';
            } elseif ($method === 'card_transfer') {
                if ($settings['card_transfer_enabled'] !== '1' || $settings['card_number'] === '' || $settings['card_holder'] === '') {
                    throw new RuntimeException('پرداخت کارت‌به‌کارت هنوز توسط مدیر فروشگاه تکمیل نشده است.');
                }
                $payment = Database::fetch('SELECT * FROM payments WHERE order_id = ? AND provider = ? ORDER BY id DESC LIMIT 1', [(int) $order['id'], 'card_transfer']);
                if (!$payment) {
                    $now = now();
                    $request = ['order' => $order['order_number'], 'amount_rial' => (int) $order['total_rial'], 'method' => 'card_transfer'];
                    Database::execute('INSERT INTO payments (order_id, provider, idempotency_key, amount_rial, currency, status, request_json, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [(int) $order['id'], 'card_transfer', 'card-transfer-order-' . $order['id'], (int) $order['total_rial'], 'IRR', 'pending', json_encode($request, JSON_UNESCAPED_UNICODE), $now, $now]);
                }
                $message = 'سفارش ثبت شد. مبلغ را کارت‌به‌کارت کنید و تصویر رسید را همراه شماره سفارش برای مدیر بفرستید.';
            } else {
                throw new RuntimeException('روش پرداخت انتخاب‌شده هنوز برای فروشگاه فعال نیست.');
            }
            $cartService->clear();
            flash($message);
            Auth::redirect('/dashboard/orders');
        } catch (\Throwable $error) {
            flash($error->getMessage(), 'error');
            Auth::redirect('/checkout');
        }
    }

    private function completeFreeOrder(array $order): void
    {
        Database::transaction(function (PDO $pdo) use ($order): void {
            $now = now();
            $pdo->prepare("UPDATE orders SET status = 'completed', payment_status = 'paid', paid_at = ?, updated_at = ? WHERE id = ?")->execute([$now, $now, (int) $order['id']]);
            $items = Database::all('SELECT product_id FROM order_items WHERE order_id = ?', [(int) $order['id']]);
            foreach ($items as $item) {
                $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                    ? "INSERT IGNORE INTO entitlements (user_id, product_id, order_id, starts_at, status, created_at) VALUES (?, ?, ?, ?, 'active', ?)"
                    : "INSERT OR IGNORE INTO entitlements (user_id, product_id, order_id, starts_at, status, created_at) VALUES (?, ?, ?, ?, 'active', ?)";
                $pdo->prepare($sql)->execute([(int) $order['user_id'], (int) $item['product_id'], (int) $order['id'], $now, $now]);
            }
        });
    }

    public function loginForm(): void
    {
        View::render('pages/auth', ['mode' => 'login', 'title' => 'ورود']);
    }

    public function login(): void
    {
        try {
            $remember = (string) ($_POST['remember'] ?? '') === '1';
            if (!Auth::attempt((string) ($_POST['email'] ?? ''), (string) ($_POST['password'] ?? ''), $remember)) {
                throw new RuntimeException('ایمیل یا رمز عبور درست نیست.');
            }
            flash('خوش آمدید.');
            $destination = (string) ($_SESSION['_intended'] ?? '/dashboard');
            unset($_SESSION['_intended']);
            Auth::redirect($destination);
        } catch (\Throwable $error) {
            flash($error->getMessage(), 'error');
            Auth::redirect('/login');
        }
    }

    public function registerForm(): void
    {
        View::render('pages/auth', ['mode' => 'register', 'title' => 'ساخت حساب']);
    }

    public function register(): void
    {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        try {
            if (mb_strlen($name) < 3 || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($password) < 8) {
                throw new RuntimeException('نام، ایمیل و رمز عبور حداقل ۸ نویسه‌ای را درست وارد کنید.');
            }
            if (Database::fetch('SELECT id FROM users WHERE email = ? LIMIT 1', [$email])) {
                flash('این ایمیل از قبل حساب فعال دارد. وارد حساب شوید یا در صورت فراموشی رمز، از بازیابی رمز عبور استفاده کنید.', 'error');
                Auth::redirect('/login');
            }
            $now = now();
            Database::execute('INSERT INTO users (name, email, phone, password_hash, role, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$name, $email, $phone ?: null, password_hash($password, PASSWORD_DEFAULT), 'customer', 'active', $now, $now]);
            $id = (int) Database::pdo()->lastInsertId();
            $this->sendVerification($id, $email);
            Auth::loginById($id, true);
            flash('حساب شما ساخته شد. لینک تأیید ایمیل نیز ارسال شد.');
            Auth::redirect('/dashboard');
        } catch (\Throwable $error) {
            $isDuplicate = $error instanceof \PDOException
                && ($error->getCode() === '23000' || str_contains($error->getMessage(), 'Duplicate entry'));
            $message = $isDuplicate
                ? 'این ایمیل از قبل حساب فعال دارد. وارد حساب شوید یا رمز عبور را بازیابی کنید.'
                : ($error instanceof \PDOException ? 'ثبت‌نام انجام نشد. لطفاً دوباره تلاش کنید.' : $error->getMessage());
            flash($message, 'error');
            Auth::redirect('/register');
        }
    }

    public function logout(): void
    {
        Auth::logout();
        flash('از حساب خارج شدید.');
        Auth::redirect('/');
    }

    public function forgotForm(): void
    {
        View::render('pages/auth', ['mode' => 'forgot', 'title' => 'بازیابی رمز عبور']);
    }

    public function forgot(): void
    {
        $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
        $user = Database::fetch('SELECT id, email FROM users WHERE email = ?', [$email]);
        if ($user) {
            $token = Security::randomToken();
            Database::execute('INSERT INTO password_resets (user_id, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?)', [(int) $user['id'], Security::hashToken($token), date('Y-m-d H:i:s', time() + 3600), now()]);
            $link = Auth::url('/reset-password?token=' . rawurlencode($token));
            $this->sendMail($email, 'بازیابی رمز عبور مدرسه مجازی مجیدی', '<p dir="rtl">برای انتخاب رمز عبور جدید روی این پیوند بزنید:</p><p><a href="' . e($link) . '">' . e($link) . '</a></p>');
        }
        flash('اگر این ایمیل در سامانه ثبت شده باشد، لینک بازیابی برای آن ارسال می‌شود.');
        Auth::redirect('/login');
    }

    public function resetForm(): void
    {
        View::render('pages/auth', ['mode' => 'reset', 'token' => (string) ($_GET['token'] ?? ''), 'title' => 'رمز عبور جدید']);
    }

    public function reset(): void
    {
        $token = (string) ($_POST['token'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $row = Database::fetch('SELECT * FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?', [Security::hashToken($token), now()]);
        if (!$row || mb_strlen($password) < 8) {
            flash('لینک معتبر نیست یا رمز عبور کوتاه است.', 'error');
            Auth::redirect('/forgot-password');
        }
        Database::transaction(function (PDO $pdo) use ($row, $password): void {
            $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), now(), (int) $row['user_id']]);
            $pdo->prepare('UPDATE password_resets SET used_at = ? WHERE id = ?')->execute([now(), (int) $row['id']]);
            $pdo->prepare('DELETE FROM remember_tokens WHERE user_id = ?')->execute([(int) $row['user_id']]);
        });
        flash('رمز عبور تغییر کرد.');
        Auth::redirect('/login');
    }

    public function verifyEmail(): void
    {
        $row = Database::fetch('SELECT * FROM email_verifications WHERE token_hash = ? AND expires_at > ?', [Security::hashToken((string) ($_GET['token'] ?? '')), now()]);
        if ($row) {
            Database::transaction(function (PDO $pdo) use ($row): void {
                $pdo->prepare('UPDATE users SET email_verified_at = ?, updated_at = ? WHERE id = ?')->execute([now(), now(), (int) $row['user_id']]);
                $pdo->prepare('DELETE FROM email_verifications WHERE user_id = ?')->execute([(int) $row['user_id']]);
            });
            flash('ایمیل شما تأیید شد.');
        } else {
            flash('لینک تأیید معتبر نیست یا منقضی شده است.', 'error');
        }
        Auth::redirect('/dashboard');
    }

    private function sendVerification(int $userId, string $email): void
    {
        $token = Security::randomToken();
        Database::execute('INSERT INTO email_verifications (user_id, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?)', [$userId, Security::hashToken($token), date('Y-m-d H:i:s', time() + 86400), now()]);
        $link = Auth::url('/verify-email?token=' . rawurlencode($token));
        $this->sendMail($email, 'تأیید ایمیل مدرسه مجازی مجیدی', '<p dir="rtl">برای تأیید ایمیل روی این پیوند بزنید:</p><p><a href="' . e($link) . '">' . e($link) . '</a></p>');
    }

    private function sendMail(string $to, string $subject, string $html): void
    {
        try {
            Mailer::send($to, $subject, $html);
        } catch (\Throwable $error) {
            error_log('Mail delivery failed for ' . $to . ': ' . $error->getMessage() . "\n", 3, BASE_PATH . '/storage/logs/mail.log');
        }
    }

    public function dashboard(): void
    {
        $user = Auth::requireUser();
        $this->reconcilePendingPayments((int) $user['id']);
        $orders = (new Orders())->userOrders((int) $user['id']);
        $entitlements = (new Orders())->entitlements((int) $user['id']);
        View::render('pages/dashboard', compact('user', 'orders', 'entitlements') + ['section' => 'overview', 'title' => 'حساب کاربری']);
    }

    public function orders(): void
    {
        $user = Auth::requireUser();
        $this->reconcilePendingPayments((int) $user['id']);
        $orders = (new Orders())->userOrders((int) $user['id']);
        $paymentSettings = $this->paymentSettings();
        View::render('pages/dashboard', compact('user', 'orders', 'paymentSettings') + ['entitlements' => [], 'section' => 'orders', 'title' => 'سفارش‌های من']);
    }

    public function downloads(): void
    {
        $user = Auth::requireUser();
        $this->reconcilePendingPayments((int) $user['id']);
        if (!empty($_GET['issue'])) {
            try {
                $token = (new Orders())->issueDownloadToken((int) $_GET['issue'], (int) $user['id']);
                Auth::redirect('/download/' . rawurlencode($token));
            } catch (\Throwable $error) {
                flash($error->getMessage(), 'error');
                Auth::redirect('/dashboard/downloads');
            }
        }
        $entitlements = (new Orders())->entitlements((int) $user['id']);
        View::render('pages/dashboard', compact('user', 'entitlements') + ['orders' => [], 'section' => 'downloads', 'title' => 'محصولات من']);
    }

    public function profile(): void
    {
        $user = Auth::requireUser();
        View::render('pages/dashboard', compact('user') + ['orders' => [], 'entitlements' => [], 'section' => 'profile', 'title' => 'اطلاعات حساب']);
    }

    public function saveProfile(): void
    {
        $user = Auth::requireUser();
        $name = trim((string) ($_POST['name'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        if (mb_strlen($name) < 3) {
            flash('نام معتبر وارد کنید.', 'error');
        } else {
            Database::execute('UPDATE users SET name = ?, phone = ?, updated_at = ? WHERE id = ?', [$name, $phone ?: null, now(), (int) $user['id']]);
            flash('اطلاعات حساب ذخیره شد.');
        }
        Auth::redirect('/dashboard/profile');
    }

    public function support(): void
    {
        $user = Auth::requireUser();
        $tickets = Database::all('SELECT * FROM support_tickets WHERE user_id = ? ORDER BY id DESC', [(int) $user['id']]);
        View::render('pages/dashboard', compact('user', 'tickets') + ['orders'=>[], 'entitlements'=>[], 'section'=>'support', 'title'=>'پشتیبانی']);
    }

    public function supportCreate(): void
    {
        $user = Auth::requireUser();
        $subject = trim((string) ($_POST['subject'] ?? ''));
        $body = trim((string) ($_POST['body'] ?? ''));
        if (mb_strlen($subject) < 4 || mb_strlen($body) < 10) {
            flash('موضوع و متن درخواست را کامل‌تر بنویسید.', 'error');
            Auth::redirect('/dashboard/support');
        }
        Database::transaction(function (PDO $pdo) use ($user, $subject, $body): void {
            $now = now();
            $pdo->prepare('INSERT INTO support_tickets (user_id,subject,status,priority,created_at,updated_at) VALUES (?,?,?,?,?,?)')->execute([(int)$user['id'],$subject,'open','normal',$now,$now]);
            $ticketId = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO support_messages (ticket_id,user_id,body,created_at) VALUES (?,?,?,?)')->execute([$ticketId,(int)$user['id'],$body,$now]);
        });
        flash('درخواست پشتیبانی ثبت شد.');
        Auth::redirect('/dashboard/support');
    }

    public function baleConnect(): void
    {
        $user = Auth::requireUser();
        $username = trim((string) Config::get('BALE_BOT_USERNAME', ''), '@');
        if ($username === '') {
            flash('نام کاربری بازوی بله هنوز تنظیم نشده است.', 'error');
            Auth::redirect('/dashboard/profile');
        }
        $token = Security::randomToken(24);
        Database::execute('INSERT INTO bale_links (user_id, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?)', [(int) $user['id'], Security::hashToken($token), date('Y-m-d H:i:s', time() + 600), now()]);
        header('Location: https://ble.ir/' . rawurlencode($username) . '?start=' . rawurlencode($token));
        exit;
    }

    public function baleDisconnect(): void
    {
        $user = Auth::requireUser();
        Database::execute('UPDATE users SET bale_user_id = NULL, bale_chat_id = NULL, updated_at = ? WHERE id = ?', [now(), (int) $user['id']]);
        flash('اتصال حساب بله قطع شد.');
        Auth::redirect('/dashboard/profile');
    }

    public function download(string $token): void
    {
        $user = Auth::requireUser();
        $row = Database::fetch("SELECT dt.*, e.user_id, e.id AS entitlement_id, pf.id AS file_id, pf.private_path, pf.mime_type, pf.label FROM download_tokens dt JOIN entitlements e ON e.id = dt.entitlement_id JOIN product_files pf ON pf.product_id = e.product_id WHERE dt.token_hash = ? AND dt.expires_at > ? AND dt.used_count < dt.max_uses AND e.user_id = ? AND e.status = 'active' ORDER BY pf.sort_order ASC, pf.id DESC LIMIT 1", [Security::hashToken(urldecode($token)), now(), (int) $user['id']]);
        if (!$row) {
            http_response_code(403);
            View::render('pages/403', ['title' => 'لینک دانلود معتبر نیست'], 403);
            return;
        }
        $path = BASE_PATH . '/storage/private/products/' . ltrim((string) $row['private_path'], '/');
        if (!is_file($path)) {
            throw new RuntimeException('فایل محصول روی سرور پیدا نشد.');
        }
        Database::transaction(function (PDO $pdo) use ($row, $user): void {
            $pdo->prepare('UPDATE download_tokens SET used_count = used_count + 1 WHERE id = ?')->execute([(int) $row['id']]);
            $pdo->prepare('INSERT INTO download_logs (entitlement_id, user_id, product_file_id, ip_address, user_agent, created_at) VALUES (?, ?, ?, ?, ?, ?)')->execute([(int) $row['entitlement_id'], (int) $user['id'], (int) $row['file_id'], Security::clientIp(), substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500), now()]);
        });
        header('Content-Type: ' . ($row['mime_type'] ?: 'application/octet-stream'));
        header('Content-Disposition: attachment; filename="' . rawurlencode((string) $row['label']) . '"');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }

    public function blog(): void
    {
        $posts = (new Content())->posts(max(1, (int) ($_GET['page'] ?? 1)));
        View::render('pages/blog', compact('posts') + ['title' => 'مقالات آموزشی']);
    }

    public function article(string $slug): void
    {
        $content = new Content();
        $post = $content->post(urldecode($slug));
        if (!$post) {
            View::render('pages/404', ['title' => 'مقاله پیدا نشد'], 404);
            return;
        }
        $article = $content->toc((string) $post['content_html']);
        $related = array_values(array_filter($content->posts(1, 4), static fn (array $item): bool => (int) $item['id'] !== (int) $post['id']));
        $jsonLd = [
            ['@context'=>'https://schema.org','@type'=>'Article','headline'=>$post['title'],'description'=>$post['excerpt'],'datePublished'=>$post['published_at'],'dateModified'=>$post['updated_at'],'author'=>['@type'=>'Person','name'=>$post['author_name']],'publisher'=>['@type'=>'Organization','name'=>'مدرسه مجازی مجیدی','logo'=>['@type'=>'ImageObject','url'=>Auth::url('/assets/majidischool-mark.svg')]],'mainEntityOfPage'=>Auth::url('/blog/'.$post['slug'])],
            ['@context'=>'https://schema.org','@type'=>'BreadcrumbList','itemListElement'=>[['@type'=>'ListItem','position'=>1,'name'=>'خانه','item'=>Auth::url('/')],['@type'=>'ListItem','position'=>2,'name'=>'مقالات','item'=>Auth::url('/blog')],['@type'=>'ListItem','position'=>3,'name'=>$post['title'],'item'=>Auth::url('/blog/'.$post['slug'])]]],
        ];
        View::render('pages/article', compact('post', 'article', 'related', 'jsonLd') + ['title' => $post['seo_title'] ?: $post['title'], 'description' => $post['seo_description'] ?: $post['excerpt'], 'canonical' => $post['canonical_url'] ?: Auth::url('/blog/' . $post['slug'])]);
    }

    public function games(): void
    {
        $games = Database::all("SELECT * FROM games WHERE status = 'published' ORDER BY id DESC");
        View::render('pages/games', compact('games') + ['title' => 'بازی‌های آموزشی']);
    }

    public function game(string $slug): void
    {
        $game = Database::fetch("SELECT * FROM games WHERE slug = ? AND status = 'published'", [urldecode($slug)]);
        if (!$game) {
            View::render('pages/404', ['title' => 'بازی پیدا نشد'], 404);
            return;
        }
        $user = $game['access_type'] === 'free' ? Auth::user() : Auth::requireUser();
        if (!\Majidi\Domain\Games\GameRuntime::allowed($game, $user)) {
            View::render('pages/403', ['title' => 'این بازی نیاز به خرید دارد'], 403);
            return;
        }
        View::render('pages/game', compact('game') + ['title' => $game['title'], 'hideFooter' => true]);
    }

    public function admin(): void
    {
        Auth::requireRole(['super_admin', 'admin']);
        $stats = [
            'users' => Database::fetch('SELECT COUNT(*) AS total FROM users')['total'] ?? 0,
            'orders' => Database::fetch('SELECT COUNT(*) AS total FROM orders')['total'] ?? 0,
            'paid' => Database::fetch("SELECT COUNT(*) AS total FROM orders WHERE payment_status = 'paid'")['total'] ?? 0,
            'revenue' => Database::fetch("SELECT COALESCE(SUM(total_rial), 0) AS total FROM orders WHERE payment_status = 'paid'")['total'] ?? 0,
            'posts' => Database::fetch("SELECT COUNT(*) AS total FROM posts WHERE status = 'published'")['total'] ?? 0,
        ];
        $orders = Database::all('SELECT o.*, u.name AS customer FROM orders o JOIN users u ON u.id = o.user_id ORDER BY o.id DESC LIMIT 10');
        View::render('pages/admin', compact('stats', 'orders') + ['section' => 'overview', 'title' => 'مدیریت سایت']);
    }

    public function adminProducts(): void
    {
        Auth::requireRole(['super_admin', 'admin', 'editor']);
        $products = Database::all('SELECT p.*, c.name AS category_name FROM products p LEFT JOIN product_categories c ON c.id = p.category_id ORDER BY p.id DESC');
        View::render('pages/admin', compact('products') + ['section' => 'products', 'title' => 'مدیریت محصولات']);
    }

    public function adminProductForm(): void
    {
        Auth::requireRole(['super_admin', 'admin', 'editor']);
        $product = !empty($_GET['id']) ? Database::fetch('SELECT * FROM products WHERE id = ?', [(int) $_GET['id']]) : null;
        $categories = (new Catalog())->categories();
        $media = (new \Majidi\Domain\MediaLibrary())->all();
        View::render('pages/admin', compact('product', 'categories', 'media') + ['section' => 'product-form', 'title' => $product ? 'ویرایش محصول' : 'محصول جدید']);
    }

    public function adminProductSave(): void
    {
        $actor = Auth::requireRole(['super_admin', 'admin', 'editor']);
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '') {
            flash('نام محصول الزامی است.', 'error');
            Auth::redirect('/admin/products/edit' . ($id ? '?id=' . $id : ''));
        }
        $existing = $id ? Database::fetch('SELECT cover_path, cover_alt FROM products WHERE id = ?', [$id]) : null;
        try {
            [$imagePath, $imageAlt] = (new \Majidi\Domain\MediaLibrary())->formImage(
                (int) $actor['id'], $existing['cover_path'] ?? null, $existing['cover_alt'] ?? null
            );
        } catch (RuntimeException $error) {
            flash($error->getMessage(), 'error');
            Auth::redirect('/admin/products/edit' . ($id ? '?id=' . $id : ''));
        }
        $values = [
            'category_id' => (int) ($_POST['category_id'] ?? 0) ?: null,
            'name' => $name,
            'slug' => slugify((string) ($_POST['slug'] ?: $name)),
            'short_description' => trim((string) ($_POST['short_description'] ?? '')),
            'description_html' => Security::cleanHtml((string) ($_POST['description_html'] ?? '')),
            'product_type' => (string) ($_POST['product_type'] ?? 'download'),
            'grade' => trim((string) ($_POST['grade'] ?? '')) ?: null,
            'subject' => trim((string) ($_POST['subject'] ?? '')) ?: null,
            'designer_names' => trim((string) ($_POST['designer_names'] ?? '')) ?: null,
            'price_rial' => max(0, (int) ($_POST['price_toman'] ?? 0) * 10),
            'compare_price_rial' => max(0, (int) ($_POST['compare_price_toman'] ?? 0) * 10) ?: null,
            'status' => in_array($_POST['status'] ?? '', ['draft', 'published'], true) ? $_POST['status'] : 'draft',
            'updated_at' => now(),
        ];
        if ($values['compare_price_rial'] !== null && $values['compare_price_rial'] <= $values['price_rial']) {
            $values['compare_price_rial'] = null;
        }
        $filePath = null;
        try {
            Database::transaction(function () use (&$id, &$filePath, $values, $imagePath, $imageAlt, $actor): void {
                if ($id) {
                    Database::execute('UPDATE products SET category_id=?, name=?, slug=?, short_description=?, description_html=?, product_type=?, grade=?, subject=?, designer_names=?, price_rial=?, compare_price_rial=?, status=?, updated_at=?, cover_path=?, cover_alt=? WHERE id=?', [...array_values($values), $imagePath, $imageAlt, $id]);
                } else {
                    Database::execute('INSERT INTO products (category_id,name,slug,short_description,description_html,product_type,grade,subject,designer_names,price_rial,compare_price_rial,status,updated_at,published_at,created_at,cover_path,cover_alt) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [...array_values($values), $values['status'] === 'published' ? now() : null, now(), $imagePath, $imageAlt]);
                    $id = (int) Database::pdo()->lastInsertId();
                }
                $filePath = $this->saveProductUpload($id, 'file');
                $this->audit((int) $actor['id'], 'product.saved', 'product', (string) $id, $values);
            });
        } catch (RuntimeException $error) {
            if ($filePath !== null) {
                unlink($filePath);
            }
            flash($error instanceof \PDOException ? 'ثبت محصول انجام نشد. نامک را بررسی کنید.' : $error->getMessage(), 'error');
            Auth::redirect('/admin/products/edit' . ($existing ? '?id=' . $id : ''));
        }
        flash('محصول ذخیره شد.');
        Auth::redirect('/admin/products');
    }

    private function saveProductUpload(int $productId, string $field): ?string
    {
        if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($_FILES[$field]['error'] !== UPLOAD_ERR_OK || (int) $_FILES[$field]['size'] > 50 * 1024 * 1024) {
            throw new RuntimeException('فایل محصول معتبر نیست یا بیش از ۵۰ مگابایت است.');
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($_FILES[$field]['tmp_name']) ?: 'application/octet-stream';
        $allowed = ['application/pdf', 'application/zip', 'application/x-zip-compressed'];
        if (!in_array($mime, $allowed, true)) {
            throw new RuntimeException('فقط فایل PDF یا ZIP قابل بارگذاری است.');
        }
        $extension = $mime === 'application/pdf' ? 'pdf' : 'zip';
        $stored = $productId . '-' . Security::randomToken(8) . '.' . $extension;
        $directory = BASE_PATH . '/storage/private/products';
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('پوشه فایل محصول قابل ساخت نیست.');
        }
        $destination = $directory . '/' . $stored;
        if (!move_uploaded_file($_FILES[$field]['tmp_name'], $destination)) {
            throw new RuntimeException('ذخیره فایل انجام نشد.');
        }
        try {
            // A new download becomes active. Earlier versions remain available to administrators.
            Database::execute('UPDATE product_files SET sort_order = sort_order + 1 WHERE product_id = ?', [$productId]);
            Database::execute('INSERT INTO product_files (product_id, label, private_path, mime_type, file_size, sort_order, created_at) VALUES (?, ?, ?, ?, ?, 0, ?)', [$productId, basename((string) $_FILES[$field]['name']), $stored, $mime, (int) $_FILES[$field]['size'], now()]);
        } catch (\Throwable $error) {
            unlink($destination);
            throw $error;
        }
        return $destination;
    }

    public function adminPosts(): void
    {
        Auth::requireRole(['super_admin', 'admin', 'editor']);
        $posts = Database::all('SELECT p.*, u.name AS author_name FROM posts p JOIN users u ON u.id=p.author_id ORDER BY p.id DESC');
        View::render('pages/admin', compact('posts') + ['section' => 'posts', 'title' => 'مدیریت مقالات']);
    }

    public function adminPostForm(): void
    {
        Auth::requireRole(['super_admin', 'admin', 'editor']);
        $post = !empty($_GET['id']) ? Database::fetch('SELECT * FROM posts WHERE id = ?', [(int) $_GET['id']]) : null;
        $categories = Database::all("SELECT * FROM content_categories WHERE status = 'active' ORDER BY name");
        $media = (new \Majidi\Domain\MediaLibrary())->all();
        View::render('pages/admin', compact('post', 'categories', 'media') + ['section' => 'post-form', 'title' => $post ? 'ویرایش مقاله' : 'مقاله جدید']);
    }

    public function adminPostSave(): void
    {
        $actor = Auth::requireRole(['super_admin', 'admin', 'editor']);
        $id = (int) ($_POST['id'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $status = in_array($_POST['status'] ?? '', ['draft', 'published', 'scheduled'], true) ? $_POST['status'] : 'draft';
        $existing = $id ? Database::fetch('SELECT featured_image_path, featured_image_alt FROM posts WHERE id = ?', [$id]) : null;
        try {
            [$imagePath, $imageAlt] = (new \Majidi\Domain\MediaLibrary())->formImage(
                (int) $actor['id'], $existing['featured_image_path'] ?? null, $existing['featured_image_alt'] ?? null
            );
        } catch (RuntimeException $error) {
            flash($error->getMessage(), 'error');
            Auth::redirect('/admin/posts/edit' . ($id ? '?id=' . $id : ''));
        }
        $values = [(int) $actor['id'], (int) ($_POST['category_id'] ?? 0) ?: null, $title, slugify((string) ($_POST['slug'] ?: $title)), trim((string) ($_POST['excerpt'] ?? '')), Security::cleanHtml((string) ($_POST['content_html'] ?? '')), $status, $status === 'published' ? ((string) ($_POST['published_at'] ?? '') ?: now()) : null, $status === 'scheduled' ? (string) ($_POST['scheduled_at'] ?? '') : null, trim((string) ($_POST['seo_title'] ?? '')), trim((string) ($_POST['seo_description'] ?? '')), now()];
        if ($id) {
            Database::execute('UPDATE posts SET author_id=?,category_id=?,title=?,slug=?,excerpt=?,content_html=?,status=?,published_at=?,scheduled_at=?,seo_title=?,seo_description=?,updated_at=?,featured_image_path=?,featured_image_alt=? WHERE id=?', [...$values, $imagePath, $imageAlt, $id]);
        } else {
            Database::execute('INSERT INTO posts (author_id,category_id,title,slug,excerpt,content_html,status,published_at,scheduled_at,seo_title,seo_description,updated_at,created_at,featured_image_path,featured_image_alt) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [...$values, now(), $imagePath, $imageAlt]);
            $id = (int) Database::pdo()->lastInsertId();
        }
        $this->audit((int) $actor['id'], 'post.saved', 'post', (string) $id, ['title' => $title, 'status' => $status]);
        flash('مقاله ذخیره شد.');
        Auth::redirect('/admin/posts');
    }

    public function adminOrders(): void
    {
        Auth::requireRole(['super_admin', 'admin']);
        $orders = Database::all('SELECT o.*, u.name AS customer, u.email, (SELECT p.provider FROM payments p WHERE p.order_id=o.id ORDER BY p.id DESC LIMIT 1) AS payment_provider FROM orders o JOIN users u ON u.id=o.user_id ORDER BY o.id DESC');
        View::render('pages/admin', compact('orders') + ['section' => 'orders', 'title' => 'سفارش‌ها']);
    }

    public function adminApproveCardTransfer(): void
    {
        $actor = Auth::requireRole(['super_admin', 'admin']);
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $payment = Database::fetch("SELECT * FROM payments WHERE order_id = ? AND provider = 'card_transfer' ORDER BY id DESC LIMIT 1", [$orderId]);
        if (!$payment) {
            flash('پرداخت کارت‌به‌کارت برای این سفارش پیدا نشد.', 'error');
            Auth::redirect('/admin/orders');
        }
        $trackingId = trim((string) ($_POST['tracking_id'] ?? ''));
        if ($trackingId === '') {
            $trackingId = 'MANUAL-' . $orderId . '-' . date('YmdHis');
        }
        $changed = (new Orders())->markPaid($orderId, (int) $payment['id'], 'manual-' . bin2hex(random_bytes(8)), $trackingId, [
            'approved_by' => (int) $actor['id'],
            'approved_at' => now(),
            'method' => 'card_transfer',
        ]);
        $this->audit((int) $actor['id'], 'order.card_transfer_approved', 'order', (string) $orderId, ['tracking_id' => $trackingId]);
        flash($changed ? 'پرداخت تأیید و دسترسی دانلود مشتری فعال شد.' : 'این سفارش قبلاً پرداخت‌شده است.');
        Auth::redirect('/admin/orders');
    }

    public function adminUsers(): void
    {
        Auth::requireRole(['super_admin', 'admin']);
        $users = Database::all('SELECT id,name,email,phone,role,status,email_verified_at,created_at FROM users ORDER BY id DESC');
        View::render('pages/admin', compact('users') + ['section' => 'users', 'title' => 'کاربران']);
    }

    public function adminSettings(): void
    {
        Auth::requireRole(['super_admin']);
        $settings = array_column(Database::all('SELECT setting_key, setting_value FROM settings WHERE is_secret = 0'), 'setting_value', 'setting_key');
        View::render('pages/admin', compact('settings') + ['section' => 'settings', 'title' => 'تنظیمات']);
    }

    public function adminSettingsSave(): void
    {
        $actor = Auth::requireRole(['super_admin']);
        $keys = ['brand_name','phone','telegram','bale','instagram','private_class_phone','private_class_telegram','private_class_bale','refund_policy','card_transfer_enabled','card_number','card_holder','receipt_bale_username','receipt_telegram_username'];
        foreach (['private_class_telegram', 'private_class_bale'] as $urlKey) {
            $value = trim((string) ($_POST[$urlKey] ?? ''));
            if ($value !== '' && !$this->isSafeExternalUrl($value)) {
                flash('لینک‌های ارتباطی کلاس خصوصی باید با http:// یا https:// شروع شوند.', 'error');
                Auth::redirect('/admin/settings');
            }
        }
        foreach ($keys as $key) {
            $value = trim((string) ($_POST[$key] ?? ''));
            $sql = Database::pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                ? 'INSERT INTO settings (setting_key,setting_value,is_secret,updated_at) VALUES (?,?,0,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)'
                : 'INSERT INTO settings (setting_key,setting_value,is_secret,updated_at) VALUES (?,?,0,?) ON CONFLICT(setting_key) DO UPDATE SET setting_value=excluded.setting_value,updated_at=excluded.updated_at';
            Database::execute($sql, [$key, $value, now()]);
        }
        $this->audit((int) $actor['id'], 'settings.updated', 'settings', null, ['keys' => $keys]);
        flash('تنظیمات ذخیره شد.');
        Auth::redirect('/admin/settings');
    }

    private function privateClassSettings(): array
    {
        $defaults = [
            'phone' => '0903 365 2764',
            'phone_href' => '+989033652764',
            'telegram' => 'https://t.me/majidischool',
            'bale' => 'https://ble.ir/majidischool',
        ];
        $keys = ['private_class_phone', 'private_class_telegram', 'private_class_bale'];
        $placeholders = implode(',', array_fill(0, count($keys), '?'));
        $settings = array_column(
            Database::all("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ($placeholders)", $keys),
            'setting_value',
            'setting_key'
        );

        $phone = trim((string) ($settings['private_class_phone'] ?? $defaults['phone']));
        $asciiPhone = strtr($phone, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']);
        $digits = preg_replace('/\D+/', '', $asciiPhone) ?? '';
        $phoneHref = $digits;
        if (str_starts_with($digits, '0')) {
            $phoneHref = '+98' . substr($digits, 1);
        } elseif ($digits !== '') {
            $phoneHref = '+' . $digits;
        }

        $telegram = trim((string) ($settings['private_class_telegram'] ?? $defaults['telegram']));
        $bale = trim((string) ($settings['private_class_bale'] ?? $defaults['bale']));

        return [
            'phone' => $phone,
            'phone_href' => $phoneHref,
            'telegram' => $this->isSafeExternalUrl($telegram) ? $telegram : '',
            'bale' => $this->isSafeExternalUrl($bale) ? $bale : '',
        ];
    }

    private function isSafeExternalUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    private function paymentSettings(): array
    {
        $keys = ['card_transfer_enabled','card_number','card_holder','receipt_bale_username','receipt_telegram_username'];
        $placeholders = implode(',', array_fill(0, count($keys), '?'));
        $rows = Database::all("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ($placeholders)", $keys);
        return array_merge([
            'card_transfer_enabled' => '0',
            'card_number' => '',
            'card_holder' => '',
            'receipt_bale_username' => 'Hassanmajidi99',
            'receipt_telegram_username' => 'Hassanmajidi99',
        ], array_column($rows, 'setting_value', 'setting_key'));
    }

    private function audit(int $actorId, string $action, ?string $type, ?string $id, array $new): void
    {
        Database::execute('INSERT INTO audit_logs (actor_id,action,entity_type,entity_id,new_values_json,ip_address,created_at) VALUES (?,?,?,?,?,?,?)', [$actorId, $action, $type, $id, json_encode($new, JSON_UNESCAPED_UNICODE), Security::clientIp(), now()]);
    }

    public function baleWebhook(string $secret): void
    {
        header('Content-Type: application/json; charset=utf-8');
        if (!hash_equals((string) Config::get('BALE_WEBHOOK_SECRET', ''), urldecode($secret))) {
            http_response_code(404);
            echo '{"ok":false}';
            return;
        }
        $raw = file_get_contents('php://input') ?: '';
        $update = json_decode($raw, true);
        if (!is_array($update)) {
            http_response_code(400);
            echo '{"ok":false}';
            return;
        }
        $eventId = 'bale:' . (string) ($update['update_id'] ?? hash('sha256', $raw));
        try {
            Database::execute('INSERT INTO payment_events (provider, external_event_id, event_type, payload_json, created_at) VALUES (?, ?, ?, ?, ?)', ['bale', $eventId, $this->baleEventType($update), $raw, now()]);
        } catch (\Throwable) {
            $existing = Database::fetch('SELECT processed_at FROM payment_events WHERE external_event_id = ?', [$eventId]);
            if (!$existing || !empty($existing['processed_at'])) {
                echo '{"ok":true,"duplicate":true}';
                return;
            }
        }
        try {
            if (isset($update['message']['text']) && preg_match('/^\/start\s+([A-Za-z0-9_-]+)$/', (string) $update['message']['text'], $match)) {
                $this->processBaleLink($match[1], $update['message']);
            } elseif (isset($update['pre_checkout_query'])) {
                $this->processPreCheckout($update['pre_checkout_query']);
            } elseif (isset($update['message']['successful_payment'])) {
                $this->processSuccessfulPayment($update['message']['successful_payment']);
            }
            Database::execute('UPDATE payment_events SET processed_at = ? WHERE external_event_id = ?', [now(), $eventId]);
            echo '{"ok":true}';
        } catch (\Throwable $error) {
            error_log('[bale] ' . $error->getMessage() . "\n", 3, BASE_PATH . '/storage/logs/payment.log');
            http_response_code(500);
            echo '{"ok":false}';
        }
    }

    private function baleEventType(array $update): string
    {
        return isset($update['pre_checkout_query']) ? 'pre_checkout_query' : (isset($update['message']['successful_payment']) ? 'successful_payment' : 'message');
    }

    private function processBaleLink(string $token, array $message): void
    {
        $link = Database::fetch('SELECT * FROM bale_links WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?', [Security::hashToken($token), now()]);
        if (!$link) {
            return;
        }
        $chatId = (string) ($message['chat']['id'] ?? '');
        $userId = (string) ($message['from']['id'] ?? '');
        if ($chatId === '' || $userId === '') {
            return;
        }
        Database::transaction(function (PDO $pdo) use ($link, $chatId, $userId): void {
            $pdo->prepare('UPDATE users SET bale_user_id = ?, bale_chat_id = ?, updated_at = ? WHERE id = ?')->execute([$userId, $chatId, now(), (int) $link['user_id']]);
            $pdo->prepare('UPDATE bale_links SET used_at = ? WHERE id = ?')->execute([now(), (int) $link['id']]);
        });
        (new BaleGateway())->sendMessage($chatId, 'حساب بله شما با موفقیت به حساب مدرسه مجازی مجیدی متصل شد.');
    }

    private function processPreCheckout(array $query): void
    {
        $gateway = new BaleGateway();
        $orderId = $this->orderIdFromPayload((string) ($query['invoice_payload'] ?? ''));
        $order = $orderId ? Database::fetch('SELECT * FROM orders WHERE id = ?', [$orderId]) : null;
        $valid = $order && $order['payment_status'] !== 'paid' && $order['status'] === 'pending' && ($query['currency'] ?? '') === 'IRR' && (int) ($query['total_amount'] ?? -1) === (int) $order['total_rial'];
        $gateway->answerPreCheckout((string) ($query['id'] ?? ''), (bool) $valid, $valid ? null : 'اطلاعات سفارش یا مبلغ معتبر نیست.');
        if ($valid) {
            Database::execute('UPDATE payments SET provider_transaction_id = ?, updated_at = ? WHERE order_id = ? AND provider = ? AND status = ?', [(string) $query['id'], now(), $orderId, 'bale', 'pending']);
        }
    }

    private function processSuccessfulPayment(array $payment): void
    {
        $orderId = $this->orderIdFromPayload((string) ($payment['invoice_payload'] ?? ''));
        $order = $orderId ? Database::fetch('SELECT * FROM orders WHERE id = ?', [$orderId]) : null;
        if (!$order || ($payment['currency'] ?? '') !== 'IRR' || (int) ($payment['total_amount'] ?? -1) !== (int) $order['total_rial']) {
            throw new RuntimeException('Successful payment does not match an active order.');
        }
        if ($order['payment_status'] === 'paid') {
            return;
        }
        $paymentRow = Database::fetch('SELECT * FROM payments WHERE order_id = ? AND provider = ? ORDER BY id DESC LIMIT 1', [$orderId, 'bale']);
        if (!$paymentRow) {
            throw new RuntimeException('Payment record not found.');
        }
        $verified = $this->verifyBalePayment($order, $paymentRow, $payment);
        $this->finalizePaidOrder($order, $paymentRow, $verified['transaction_id'], (string) ($payment['provider_payment_charge_id'] ?? ''), $payment + ['inquiry' => $verified['inquiry']]);
    }

    /** @return array{transaction_id:string,inquiry:array} */
    private function verifyBalePayment(array $order, array $paymentRow, array $successfulPayment = []): array
    {
        $candidates = array_values(array_unique(array_filter([
            (string) ($paymentRow['provider_transaction_id'] ?? ''),
            (string) ($successfulPayment['provider_payment_charge_id'] ?? ''),
            (string) ($successfulPayment['telegram_payment_charge_id'] ?? ''),
        ])));
        if (!$candidates) {
            throw new RuntimeException('No Bale transaction identifier is available for inquiry.');
        }
        $gateway = new BaleGateway();
        $terminalStatus = null;
        foreach ($candidates as $transactionId) {
            try {
                $inquiry = $gateway->inquire($transactionId);
                $transaction = $inquiry['result'] ?? [];
                if (($transaction['status'] ?? '') === 'paid' && (int) ($transaction['amount'] ?? -1) === (int) $order['total_rial']) {
                    return ['transaction_id' => $transactionId, 'inquiry' => $inquiry];
                }
                if (in_array((string) ($transaction['status'] ?? ''), ['failed', 'rejected'], true)) {
                    $terminalStatus = (string) $transaction['status'];
                }
            } catch (\Throwable $error) {
                error_log('[bale-inquiry] ' . $error->getMessage() . "\n", 3, BASE_PATH . '/storage/logs/payment.log');
            }
        }
        if ($terminalStatus !== null) {
            throw new RuntimeException('BALE_TERMINAL:' . $terminalStatus);
        }
        throw new RuntimeException('Payment inquiry did not confirm the transaction.');
    }

    private function finalizePaidOrder(array $order, array $paymentRow, string $transactionId, string $trackingId, array $response): void
    {
        $activated = (new Orders())->markPaid((int) $order['id'], (int) $paymentRow['id'], $transactionId, $trackingId, $response);
        if (!$activated) {
            return;
        }
        try {
            $this->sendPaidOrderEmail((int) $order['id'], (int) $order['user_id']);
        } catch (\Throwable $error) {
            error_log('[paid-order-email] order ' . $order['id'] . ': ' . $error->getMessage() . "\n", 3, BASE_PATH . '/storage/logs/mail.log');
        }
    }

    private function sendPaidOrderEmail(int $orderId, int $userId): void
    {
        $user = Database::fetch('SELECT email, name FROM users WHERE id = ?', [$userId]);
        if (!$user) {
            return;
        }
        $items = Database::all("SELECT e.id AS entitlement_id, p.name FROM entitlements e JOIN products p ON p.id = e.product_id WHERE e.order_id = ? AND e.user_id = ? AND e.status = 'active'", [$orderId, $userId]);
        $links = '';
        foreach ($items as $item) {
            $token = (new Orders())->issueDownloadToken((int) $item['entitlement_id'], $userId);
            $url = Auth::url('/download/' . rawurlencode($token));
            $links .= '<li><strong>' . e((string) $item['name']) . '</strong>: <a href="' . e($url) . '">دانلود امن فایل</a></li>';
        }
        $profileUrl = Auth::url('/dashboard/downloads');
        $html = '<div dir="rtl"><p>' . e((string) $user['name']) . ' عزیز، پرداخت شما با موفقیت تأیید شد.</p>'
            . '<p>لینک‌های مستقیم زیر ۱۵ دقیقه اعتبار دارند:</p><ul>' . $links . '</ul>'
            . '<p>دسترسی دائمی محصولات خریداری‌شده همیشه در <a href="' . e($profileUrl) . '">پروفایل شما</a> قرار دارد.</p></div>';
        $this->sendMail((string) $user['email'], 'پرداخت موفق و لینک دانلود محصولات', $html);
    }

    private function reconcilePendingPayments(int $userId): void
    {
        $pending = Database::all("SELECT o.*, p.id AS payment_id, p.provider_transaction_id FROM orders o JOIN payments p ON p.order_id = o.id AND p.provider = 'bale' WHERE o.user_id = ? AND o.payment_status <> 'paid' AND o.status = 'pending' AND p.status = 'pending' AND p.provider_transaction_id IS NOT NULL AND p.provider_transaction_id <> '' AND o.created_at > ? ORDER BY o.id DESC LIMIT 5", [$userId, date('Y-m-d H:i:s', time() - 604800)]);
        foreach ($pending as $order) {
            try {
                $verified = $this->verifyBalePayment($order, $order);
                $this->finalizePaidOrder($order, ['id' => (int) $order['payment_id']], $verified['transaction_id'], '', ['reconciled' => true, 'inquiry' => $verified['inquiry']]);
                flash('پرداخت سفارش ' . $order['order_number'] . ' تأیید شد و لینک دانلود فعال شد.');
            } catch (\Throwable $error) {
                if (str_starts_with($error->getMessage(), 'BALE_TERMINAL:')) {
                    $status = substr($error->getMessage(), strlen('BALE_TERMINAL:'));
                    Database::transaction(function (PDO $pdo) use ($order, $status): void {
                        $now = now();
                        $pdo->prepare("UPDATE payments SET status = 'failed', response_json = ?, verified_at = ?, updated_at = ? WHERE id = ? AND status = 'pending'")->execute([json_encode(['inquiry_status' => $status], JSON_UNESCAPED_UNICODE), $now, $now, (int) $order['payment_id']]);
                        $pdo->prepare("UPDATE orders SET status = 'payment_failed', payment_status = 'failed', updated_at = ? WHERE id = ? AND payment_status <> 'paid'")->execute([$now, (int) $order['id']]);
                    });
                    flash('پرداخت سفارش ' . $order['order_number'] . ' ناموفق بوده و می‌توانید دوباره خرید را انجام دهید.', 'error');
                    continue;
                }
                error_log('[bale-reconcile] order ' . $order['id'] . ': ' . $error->getMessage() . "\n", 3, BASE_PATH . '/storage/logs/payment.log');
            }
        }
    }

    private function orderIdFromPayload(string $payload): int
    {
        return preg_match('/^order:(\d+):MJ-/', $payload, $match) ? (int) $match[1] : 0;
    }

    public function sitemap(): void
    {
        header('Content-Type: application/xml; charset=utf-8');
        $urls = [Auth::url('/'), Auth::url('/shop'), Auth::url('/blog'), Auth::url('/games')];
        foreach (Database::all("SELECT slug FROM products WHERE status='published'") as $item) $urls[] = Auth::url('/shop/' . $item['slug']);
        foreach (Database::all("SELECT slug FROM posts WHERE status='published'") as $item) $urls[] = Auth::url('/blog/' . $item['slug']);
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
        foreach ($urls as $url) echo '<url><loc>' . e($url) . "</loc></url>\n";
        echo '</urlset>';
    }

    public function rss(): void
    {
        header('Content-Type: application/rss+xml; charset=utf-8');
        $posts = (new Content())->posts(1, 20);
        echo '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>مدرسه مجازی مجیدی</title><link>' . e(Auth::url('/blog')) . '</link><description>مقالات آموزشی</description>';
        foreach ($posts as $post) echo '<item><title>' . e($post['title']) . '</title><link>' . e(Auth::url('/blog/' . $post['slug'])) . '</link><description>' . e($post['excerpt']) . '</description><pubDate>' . date(DATE_RSS, strtotime((string) $post['published_at'])) . '</pubDate></item>';
        echo '</channel></rss>';
    }

    public function robots(): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        if (Config::get('APP_ENV') === 'staging') {
            echo "User-agent: *\nDisallow: /\n";
            return;
        }
        echo "User-agent: *\nDisallow: /admin\nDisallow: /dashboard\nSitemap: " . Auth::url('/sitemap.xml') . "\n";
    }

    public function staticPage(): void
    {
        $slug = trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
        $map = [
            'about' => ['درباره من', 'مجیدی‌اسکول با هدف آموزش ساده، تصویری و قدم‌به‌قدم برای کودکان دبستانی و پشتیبانی از خانواده‌ها و معلمان ساخته شده است.'],
            'contact' => ['تماس با من', 'برای ارتباط با مدرسه مجازی مجیدی با شماره ۰۹۰۳۳۶۵۲۷۶۴ تماس بگیرید یا از شبکه‌های اجتماعی رسمی استفاده کنید.'],
            'faq' => ['سوالات متداول', 'پاسخ پرسش‌های مربوط به خرید، دریافت فایل و دسترسی به بازی‌های آموزشی در این صفحه قرار می‌گیرد.'],
            'terms' => ['قوانین و شرایط خرید', 'محصولات این فروشگاه دیجیتال هستند. لطفاً پیش از خرید توضیحات محصول و شرایط استفاده را مطالعه کنید. متن نهایی حقوقی پیش از انتشار باید توسط مالک تأیید شود.'],
            'privacy' => ['سیاست حریم خصوصی', 'فقط اطلاعات ضروری برای ساخت حساب، تحویل محصول و پشتیبانی نگهداری می‌شود. اطلاعات کودکان بدون ضرورت جمع‌آوری نمی‌شود. متن نهایی حقوقی پیش از انتشار باید توسط مالک تأیید شود.'],
            'purchase-guide' => ['راهنمای خرید', 'راهنمای مرحله‌به‌مرحله خرید محصولات دیجیتال، انتخاب روش پرداخت و دریافت فایل در مدرسه مجازی مجیدی.'],
            'download-guide' => ['راهنمای دانلود محصول', 'پس از تأیید پرداخت، فایل از بخش «محصولات من» در حساب کاربری قابل دریافت است. لینک دانلود کوتاه‌عمر و مخصوص همان حساب است.'],
            'refund-policy' => ['شرایط بازپرداخت', 'شرایط بازپرداخت محصولات دیجیتال باید پیش از انتشار نهایی توسط مالک کسب‌وکار تعیین و تأیید شود.'],
            'order-tracking' => ['پیگیری سفارش', 'وارد حساب خود شوید و وضعیت سفارش را در بخش «سفارش‌های من» ببینید.'],
        ];
        [$title, $body] = $map[$slug] ?? ['صفحه', 'محتوا در حال آماده‌سازی است.'];
        View::render('pages/static', compact('title', 'body', 'slug'));
    }
}

