# استقرار

برای درخواست فعلیِ نمایش صرفاً ظاهر سایت روی دامنهٔ موقت Vercel، [VERCEL_PREVIEW.md](VERCEL_PREVIEW.md) را دنبال کنید. آن استقرار، خروجی ایستای جداگانه است و بخش‌های بعدی این سند مربوط به backend کامل‌اند.

این نسخه برای توسعه محلی آماده می‌شود؛ انتشار عمومی انجام نشده است. README دستورات کامل اجرای محلی را دارد. متغیرهای `.env.example` نمونه‌اند و خودکار بارگیری نمی‌شوند؛ باید در محیط فرایند تنظیم شوند.

## قبل از تولید

1. تأیید کاربر برای نام/دامنه و هر هزینه؛ بررسی حقوقی و حریم خصوصی کودکان.
2. PostgreSQL، backup رمزگذاری‌شده و آزمون restore، storage با quota و cleanup، محدودیت upload reverse proxy و timeout پردازش.
3. دامنه مستقل برای UGC بدون cookie مشترک با برنامه، سرویس sandbox hardened و TLS. run_sandbox عمداً در DEBUG=False اجرا نمی‌شود.
4. DJANGO_DEBUG=0، secret خصوصی، hostهای دقیق، SITE_ORIGIN و SANDBOX_ORIGIN صحیح؛ production تنظیمات DB و deployment جدا لازم دارد.
5. WSGI/ASGI server مناسب به جای runserver، collectstatic و سرو مستقیم static و raster تصاویر. هرگز storage/packages را از origin برنامه اصلی expose نکنید.
6. rate limit مشترک بین workerها و قفل DB در PostgreSQL، پایش خطا بدون داده حساس، ایمیل واقعی برای بازیابی امن و دسترسی admin با MFA.
7. `manage.py check --deploy`، test suite، آزمون isolation مرورگر، restore، تست فشار، accessibility و بررسی taxonomy.

کد فعلی تنظیم production کاملی ارائه نمی‌کند؛ پیش از تکمیل این موارد نباید روی هاست عمومی در دسترس کودک قرار بگیرد. هیچ سرویس پولی، دامنه، درگاه یا انتقال داده به محصول قبلی فعال نشده است.
