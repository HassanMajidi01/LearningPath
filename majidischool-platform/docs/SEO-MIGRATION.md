# گزارش مهاجرت سئو

## موجودی فعلی WordPress

- نوشته‌ها: ۱ مورد (`Hello world!`)
- صفحات: ۵ مورد؛ چهار صفحه سیستمی WooCommerce و یک Sample Page
- محصولات: ۱ محصول (`جزوه کاربردی هوش مصنوعی برای معلمان`)
- رسانه‌های شناخته‌شده: جلد محصول و فایل‌های مربوط به WordPress

## راهبرد URL

- `/blog/shop/` → `/shop`
- `/blog/cart/` → `/cart`
- `/blog/checkout/` → `/checkout`
- `/blog/my-account/` → `/dashboard`
- URL محصول WooCommerce → `/shop/{slug}`
- URL نوشته‌ها در صورت امکان با همان Slug زیر `/blog/{slug}` حفظ می‌شود.
- Redirectها رکورد مستقل دارند و هیچ Redirect عمومی به صفحه اصلی ساخته نمی‌شود.

## نتیجه Import روی staging

- یک نوشته WordPress با Slug قبلی منتقل شد.
- محصول موجود به فروشگاه اختصاصی منتقل شد.
- هفت Redirect مستقل برای مسیرهای قدیمی ثبت شد.
- `sitemap.xml`، `rss.xml` و `robots.txt` روی staging پاسخ موفق دادند.
- staging با `noindex, nofollow, noarchive` از ایندکس شدن محافظت می‌شود.

اجرای Redirectها روی دامنه اصلی پس از تأیید Cutover و سپس با آزمون تک‌به‌تک مسیرهای قدیمی انجام می‌شود.

