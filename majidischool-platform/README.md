# MajidiSchool Platform

پلتفرم اختصاصی فروش محتوای آموزشی، بلاگ، حساب کاربری و بازی‌های تعاملی مدرسه مجازی مجیدی. این پروژه در زمان اجرا هیچ وابستگی به WordPress یا WooCommerce ندارد.

## معماری

- PHP 8.2+ (هدف استقرار: PHP 8.5)
- MySQL/MariaDB در Production و SQLite برای تست محلی
- رندر سمت سرور، CSS و JavaScript سبک
- Session امن، CSRF، Prepared Statements و RBAC
- فایل‌های محصول خارج از مسیر عمومی
- Payment Adapter مستقل با پیاده‌سازی رسمی Bale Wallet Bot API

## اجرای محلی

1. `.env.example` را به `.env` کپی و یک `APP_KEY` تصادفی تنظیم کنید.
2. `php bin/migrate.php`
3. متغیرهای `SEED_ADMIN_EMAIL` و `SEED_ADMIN_PASSWORD` را تنظیم و `php bin/seed.php` را اجرا کنید.
4. `php -S 127.0.0.1:8787 -t public public/index.php`

## استقرار

برای استقرار cPanel، ریشه وب باید به پوشه `public` اشاره کند. پوشه‌های `app`, `config`, `database`, `resources`, `storage`, `bin` و فایل `.env` بیرون از `public_html` نگهداری می‌شوند. جزئیات در `docs/DEPLOYMENT.md` است.

پرداخت واقعی با `BALE_ENABLED=false` غیرفعال است. فعال‌سازی فقط بعد از تست staging و تأیید صریح مالک انجام می‌شود.

