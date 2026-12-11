<?php if (($slug ?? '') === 'purchase-guide'): ?>
<section class="page-hero compact purchase-guide-hero"><div class="shell"><span class="eyebrow">خرید فایل‌های آموزشی</span><h1><?= e($title) ?></h1><p>از انتخاب محصول تا فعال‌شدن دانلود، همه‌چیز در حساب کاربری شما قابل پیگیری است.</p></div></section>
<section class="section purchase-guide">
  <div class="shell reading-wide">
    <ol class="purchase-steps" aria-label="مراحل خرید">
      <li><span>۱</span><div><h2>ورود یا ساخت حساب</h2><p>با نام و نام خانوادگی، ایمیل و شماره تلفن وارد شوید. چون همهٔ محصولات دیجیتال‌اند، آدرس و کد پستی لازم نیست.</p></div></li>
      <li><span>۲</span><div><h2>انتخاب محصول</h2><p>در فروشگاه، توضیحات و فایل محصول را بررسی کنید؛ سپس آن را به سبد خرید اضافه کرده و وارد مرحلهٔ تسویه‌حساب شوید.</p></div></li>
      <li><span>۳</span><div><h2>انتخاب روش پرداخت</h2><p>یکی از روش‌های فعال را انتخاب کنید. جزئیات و وضعیت سفارش در حساب کاربری شما نمایش داده می‌شود.</p></div></li>
      <li><span>۴</span><div><h2>دریافت فایل</h2><p>پس از تأیید پرداخت، محصول در بخش «محصولات من» فعال می‌شود و می‌توانید فایل را با حساب خود دانلود کنید.</p></div></li>
    </ol>
    <div class="payment-guide-grid">
      <article><span class="payment-guide-status ready">فعال</span><h2>پرداخت با بله‌پی</h2><p>ابتدا حساب بله را از بخش «اطلاعات حساب» متصل کنید. پس از پرداخت موفق و تأیید بله‌پی، دسترسی دانلود به‌صورت خودکار فعال می‌شود.</p><a class="text-link" href="<?= e(url('/dashboard/profile')) ?>">اتصال حساب بله</a></article>
      <article><span class="payment-guide-status manual">تأیید دستی</span><h2>پرداخت کارت‌به‌کارت</h2><p>مبلغ را به شماره کارت نمایش‌داده‌شده واریز کنید و تصویر رسید را همراه شماره سفارش در بله یا تلگرام بفرستید. پس از بررسی مدیر، دانلود فعال می‌شود.</p><a class="text-link" href="<?= e(url('/dashboard/orders')) ?>">مشاهده سفارش‌ها</a></article>
      <article class="is-upcoming"><span class="payment-guide-status upcoming">به‌زودی</span><h2>خرید اعتباری دیجی‌پی</h2><p>این روش پس از تأیید پذیرندگی و اتصال فنی فروشگاه فعال خواهد شد. تا آن زمان در صفحهٔ پرداخت قابل انتخاب نیست.</p></article>
    </div>
    <aside class="purchase-help"><div><b>در خرید یا دانلود به کمک نیاز دارید؟</b><p>شماره سفارش و ایمیل حساب خود را آماده کنید و از راه‌های ارتباطی سایت پیام بدهید.</p></div><a class="button button-dark" href="<?= e(url('/contact')) ?>">ارتباط با پشتیبانی</a></aside>
  </div>
</section>
<?php else: ?>
<section class="page-hero compact"><div class="shell"><h1><?= e($title) ?></h1></div></section><section class="section"><div class="shell reading prose"><p><?= e($body) ?></p></div></section>
<?php endif; ?>

