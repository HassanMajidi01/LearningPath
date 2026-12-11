# اتصال پرداخت بله

- فقط API رسمی `https://tapi.bale.ai` استفاده می‌شود.
- مبلغ‌ها در پایگاه داده و API به صورت Integer ریال هستند.
- `BALE_BOT_TOKEN`, `BALE_PROVIDER_TOKEN` و `BALE_WEBHOOK_SECRET` فقط در `.env` نگهداری می‌شوند.
- کاربر با Deep Link یک‌بارمصرف حساب بله را به حساب سایت وصل می‌کند.
- `pre_checkout_query` ظرف کمتر از ۱۰ ثانیه از نظر سفارش، مبلغ و واحد پول بررسی می‌شود.
- تنها دریافت `SuccessfulPayment` همراه با استعلام `inquireTransaction` و وضعیت `paid` باعث تکمیل سفارش می‌شود.
- `update_id` بله در `payment_events` یکتا است تا Webhook تکراری دوباره پردازش نشود.
- توکن آزمایشی رسمی بله: `WALLET-TEST-1111111111111111`؛ فعال‌سازی توکن واقعی نیازمند تأیید مالک است.

