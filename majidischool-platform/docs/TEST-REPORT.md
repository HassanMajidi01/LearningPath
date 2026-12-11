# گزارش آزمون

این فایل با هر اجرای کامل staging به‌روزرسانی می‌شود.

| سناریو | وضعیت فعلی | توضیح |
|---|---|---|
| Migration روی SQLite | Passed | ساخت تمام جداول و قیود |
| محاسبه مبلغ سبد در سرور | Passed | مبلغ از رکورد محصول خوانده می‌شود |
| کد تخفیف | Passed | درصد و مبلغ ریالی صحیح |
| جلوگیری از سفارش تکراری | Passed | Cart Hash و پنجره ۱۰ دقیقه‌ای |
| جلوگیری از IDOR دانلود | Passed | مالکیت Entitlement بررسی می‌شود |
| توکن دانلود کوتاه‌عمر | Passed | ذخیره Hash، انقضا و سقف استفاده |
| پاک‌سازی HTML مقاله | Passed | حذف Script، Event Handler و URL خطرناک |
| Idempotency پرداخت | Passed | کلید پرداخت و Update بله یکتا |
| فهرست مطالب مقاله | Passed | تولید از H2/H3 |
| Smoke مسیرهای عمومی | Passed | صفحه اصلی، فروشگاه، بلاگ، بازی، Auth، RSS و Sitemap |
| ورود مدیر و RBAC | Passed | بررسی دستی در مرورگر محلی |
| اجرای بازی‌های موجود | Passed | هر دو مجموعه از پوشه‌های فعلی بارگذاری شدند |
| نام‌های فارسی بانک تمرینات روی staging | Passed | هر ۲۶ فایل دارای نام غیرلاتین با پاسخ HTTP 200 بررسی شدند |
| Migration و Seed روی MySQL staging | Passed | ۶۸ Query روی دیتابیس مستقل staging اجرا شد |
| ورود مدیر در staging | Passed | ورود واقعی با Session و CSRF روی هاست بررسی شد |
| محافظت staging | Passed | Basic Auth، noindex، CSP، HTTPS و کوکی امن فعال است |
| فایل خصوصی محصول | Passed | دسترسی مستقیم عمومی به فایل PDF با پاسخ 403 مسدود شد |
| بازیابی بکاپ | Passed | آرشیو کامل استخراج و فایل‌های سایت، wp-config و دو SQL بررسی شدند |
| پرداخت آزمایشی بله | Blocked | نیازمند Bot Token و تنظیم Webhook در staging |
| ایمیل Production | Blocked | نیازمند تنظیم و تست تحویل SMTP/هاست |
| Migration محتوای WordPress | Passed | یک نوشته، یک محصول و هفت Redirect در دیتابیس staging منتقل شدند |
| Cutover دامنه اصلی | Blocked | نیازمند تأیید صریح مالک پیش از جایگزینی سایت اصلی |
| حذف WordPress و دیتابیس قدیمی | Blocked | نیازمند تأیید مستقل پس از Cutover و دوره اطمینان |

