# معماری MajidiSchool

## تصمیم فناوری

هاست PHP 8.5، MySQL، SSL و Cron را پشتیبانی می‌کند. معماری نهایی یک برنامه ماژولار PHP/PDO با رندر سمت سرور و بدون وابستگی اجرایی خارجی است. این انتخاب برای cPanel مشترک کم‌ریسک، سریع و قابل استقرار است و دامنه‌های اصلی را جدا نگه می‌دارد.

## ماژول‌ها

- `Core`: پیکربندی، پایگاه داده، Router، View، Session، CSRF و RBAC
- `Domain/Catalog`: محصولات و دسته‌ها
- `Domain/Cart`: سبد Session و تخفیف با محاسبه سمت سرور
- `Domain/Orders`: سفارش، Entitlement و دانلود کوتاه‌عمر
- `Domain/Content`: بلاگ و فهرست مطالب خودکار
- `Domain/Payments`: Payment Adapter و BaleGateway
- `Http`: Controllerهای وب، پنل و Webhook

## مرز امنیتی فایل‌ها

فایل‌های فروشی در `storage/private/products` هستند و URL عمومی ندارند. دانلود فقط بعد از بررسی Session، مالکیت Entitlement، انقضا و سقف استفاده از توکن انجام می‌شود.

