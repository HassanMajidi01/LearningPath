# معماری

## تصمیم فعلی

یکپارچهٔ ماژولار با Python 3.14 و Django 5.2 LTS. صفحات عمومی در سرور با قالب HTML رندر می‌شوند و JS فقط تعامل، فرم پویا و heartbeat را تکمیل می‌کند. SQLite برای توسعه محلی انتخاب شده؛ SQL پارامتری و Migration توسط ORM انجام می‌شود. انتقال به PostgreSQL پیش از بار هم‌زمان عمومی برنامه‌ریزی شده، هنوز تنظیم production آن وجود ندارد.

انتخاب Django به‌خاطر احراز هویت، CSRF، ORM، قالب‌های escapeشده، پنل مدیریت و مهاجرت داده است. نیاز فعلی به SPA یا میکروسرویس ندارد. هزینهٔ سرویس خارجی و وابستگی به محصولات قبلی ندارد.

```
Browser → Django views → forms / services → ORM → SQLite
        → isolated iframe → local sandbox service → private package storage
```

`models.py`: قرارداد داده. `forms.py`: اعتبارسنجی انتشار. `services.py`: پاک‌سازی، پردازش فایل و فعالیت. `views.py`: مجوز و جریان HTTP. `templates/` و `static/`: سیستم رابط. سرویس package فقط فایل استاتیک می‌خواند؛ کد معلم را اجرا نمی‌کند.

## مراجع بررسی‌شده

- https://www.djangoproject.com/download/ و https://docs.djangoproject.com/en/5.2/faq/install/ برای پشتیبانی و سازگاری Python.
- https://docs.djangoproject.com/en/5.2/topics/security/ و howto/deployment/checklist/ برای کنترل‌های امنیتی.
- https://developer.apple.com/design/human-interface-guidelines/materials.md برای مواد و خوانایی؛ استفاده محدود از glass در کنترل‌ها و سطح خوانای محتوا.
- https://gama.ir/ برای مسیر پایه و کتاب؛ صفحه فیلتر نمونه و chap.sch.ir با ابزار بررسی در دسترس نبودند.
- https://www.duolingo.com/ بررسی شد، محتوای کاربردی صفحه توسط ابزار استخراج نشد؛ قواعد استریک مستقیماً از درخواست کاربر پیاده شدند.

نسخه‌های دقیق نصب‌شده در requirements.txt قفل شده‌اند. نام و دامنه تجاری نیازمند تأیید هستند. هیچ دامنه یا سرویس پولی فعال نشده است.
