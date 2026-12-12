# نمایش موقت ظاهر سایت در Vercel

درخواست نهایی کاربر: روی `https://learning-path-alpha.vercel.app/` فقط ظاهر سایت نمایش داده شود؛ کد نسخهٔ کامل در مخزن محفوظ بماند. این درخواست جای تلاش برای انتقال به Lovable یا اجرای کامل backend روی Vercel را گرفته است.

## معماری این استقرار

نسخهٔ کامل Django در مسیرهای `learning/`، `roshna/`، `templates/` و `static/` باقی است و همان دستورات محلی README را دارد. `scripts/export_preview.py` با دیتابیس موقت جدید، سه محتوای تألیفی نمونه و همان قالب‌ها، صفحه‌های عمومی را در `preview/` رندر می‌کند. دیتابیس شخصی و uploads محلی هرگز خوانده نمی‌شوند. خروجی، فایل‌های HTML، CSS، JavaScript، فونت و تصاویر نمونه است؛ کد Python یا دیتابیس منتشر نمی‌شود.

در Vercel، `scripts/build-preview.cjs` با Node و بدون وابستگی، خروجی ثبت‌شده در Git را به `dist/` منتقل و پیوندها و نبود اطلاعات خصوصی را بررسی می‌کند. Python، PostgreSQL، متغیر محیطی و سرویس پولی برای این نمایش لازم نیست.

صفحات ورود، ثبت‌نام و پنل، محدودیت نسخهٔ نمایشی را توضیح می‌دهند و رمز دریافت نمی‌کنند. iframe بازی و لینک localhost صادر نمی‌شود. جست‌وجو و فیلتر روی محتوای نمونه در مرورگر کار می‌کند. حالت تاریک، RTL، فونت محلی و نسخه موبایل حفظ‌اند. دامنهٔ موقت با noindex و robots منع ایندکس مشخص می‌شود.

## تنظیم پروژهٔ موجود Vercel

همان پروژه و اتصال مخزن `HassanMajidi01/LearningPath` را نگه دارید؛ پروژه یا دامنهٔ جدید لازم نیست.

در Settings → Build and Deployment:

| گزینه | مقدار |
|---|---|
| Root Directory | ریشهٔ مخزن، بدون زیرپوشه |
| Framework Preset | Other |
| Build Command | `node scripts/build-preview.cjs` |
| Output Directory | `dist` |
| Install Command | خالی / بدون نصب |

تنظیمات در `vercel.json` نیز ثبت شده‌اند. Overrideهای قدیمی مربوط به Django/Next/Vite یا مسیر زیرپوشه را اگر در داشبورد باقی مانده‌اند با این مقادیر هماهنگ کنید. Production Branch باید همان `main` و دامنهٔ موجود به همین پروژه متصل باشد. پس از push، استقرار خودکار شروع می‌شود؛ در صورت نیاز از Deployments → Redeploy آخرین commit استفاده کنید.

## بازتولید خروجی پس از تغییر طراحی

```powershell
.\.venv\Scripts\python.exe scripts\export_preview.py
node scripts\build-preview.cjs
```

پوشهٔ `preview/` باید همراه تغییرات قالب‌ها در Git ثبت شود؛ `dist/` تولیدی و در gitignore است. Vercel به محیط Python محلی وابسته نیست. صادرکننده فقط پوشه‌ای با نشان `.generated-preview` را جایگزین می‌کند.

آزمون محلی با همان headerها:

```powershell
.\.venv\Scripts\python.exe scripts\serve_preview.py
```

سپس `http://127.0.0.1:8010` را باز کنید. `scripts/preview-smoke.cjs` آزمون Chrome برای این خروجی است؛ گزارش و تصاویر در `test-results/preview/` ذخیره می‌شوند.

## مراجع

- https://vercel.com/docs/project-configuration/vercel-json
- https://vercel.com/docs/project-configuration/project-settings

نمایش ظاهر به معنی آماده‌بودن backend برای استفادهٔ عمومی نیست. برای فعال‌سازی آنلاین حساب‌ها و آپلودها، همان الزامات docs/DEPLOYMENT.md برقرارند.
