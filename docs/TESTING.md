# آزمون و شواهد

دستور اصلی: `.venv/Scripts/python.exe manage.py test --verbosity 1`.

آزمون‌های `learning/tests.py` از DB آزمایشی جدا و storage موقت استفاده می‌کنند. مسیرهای عمومی، مجوزها، انتشار HTML تا تأیید، محرمانگی draft، مالکیت، sanitized lesson، nested ZIP، traversal و symlink، duplicate، bomb، تصویر واقعی/حجم، allowlist ویدیو، نرمال‌سازی فارسی، استریک/وقفه/مرز شب ایران، چند نشست، تب نامرئی، عدم استریک ویدیو، مطالعه کوتاه، واکنش یکتا، تصحیح آزمون در سرور، تساوی لیگ و opt-out، CSRF/throttle و حذف حساب را پوشش می‌دهند.

اجرای نخست ۲۴ تست داشت؛ خطای alias آماری در صفحه محتوا و بررسی نام خام ZIP روی Windows پیدا و اصلاح شدند. اجرای نهایی با سه تست تکمیلی برای درخت دارای رشته، نشست نامعتبر و انتشار ZIP: **۲۷ تست، همگی پاس، ۲۵٫۲ ثانیه**. `manage.py check` بدون خطا و `makemigrations --check --dry-run` بدون تغییر معوق بود.

## آزمون مرورگر — ۱۳ دسامبر ۲۰۲۶

`scripts/browser-smoke.cjs` با Playwright موجود در runtime و Chrome نصب‌شده اجرا شد. نمایش ۱۴۴۰×۱۱۰۰ و ۳۹۰×۸۴۴، نبود عرض افقی اضافی، فونت محلی فارسی، دوازده پایه، تغییر dark mode، اجرای واقعی بازی و بازخورد آن، مسدودبودن دسترسی frame به parent DOM و cookie، ثبت‌نام دانش‌آموز، تقویم ۳۵ روزه، شروع فعالیت و حذف حساب و سوابق آزمایشی پاس شدند. خطای JavaScript در مرورگر ثبت نشد. مشکلات overflow هاله/مدار تزئینی در این آزمون پیدا و اصلاح شدند.

شواهد محلی (در Git نیستند): `test-results/browser-result.json` و تصاویر home-desktop، home-mobile، home-dark، library-mobile، game-mobile و dashboard-desktop. این اسکریپت به ماژول Playwright و Chrome نیاز دارد؛ مسیر ماژول می‌تواند آرگومان فرمان و CHROME_PATH مسیر مرورگر باشد. هیچ اطلاعات حساب آزمون نگهداری نمی‌شود.

بررسی‌های `manage.py check`، `makemigrations --check --dry-run`، `pip check` و `node --check static/app.js` پاس شدند. `check --deploy` در تنظیمات توسعه پنج هشدار مورد انتظار برای DEBUG، HSTS، SSL redirect و secure cookieهای session/CSRF داد. این اجرا تأیید استقرار تولید نیست.

تست خودکار جای ممیزی امنیت، load، تست مرورگر چنددستگاهی یا سنجش WCAG را نمی‌گیرد. ویدیوهای خارجی و درگاه پرداخت live آزموده نشده‌اند. فرایند انتشار عمومی هنوز مجاز/انجام نشده است.
