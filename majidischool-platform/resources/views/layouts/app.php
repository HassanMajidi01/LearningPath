<?php
use Majidi\Core\Auth;
use Majidi\Core\Config;
use Majidi\Core\Security;
$viewer = Auth::user();
$pageTitle = ($title ?? 'مدرسه مجازی مجیدی') . (($title ?? '') === 'مدرسه مجازی مجیدی' ? '' : ' | مدرسه مجازی مجیدی');
$pageDescription = $description ?? 'محتوای آموزشی، تمرین تعاملی و محصولات دیجیتال برای دبستان در مدرسه مجازی مجیدی.';
$pageCanonical = $canonical ?? Auth::url((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
$canManage = $viewer && in_array((string) $viewer['role'], ['super_admin', 'admin', 'editor'], true);
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <meta name="description" content="<?= e($pageDescription) ?>">
  <link rel="canonical" href="<?= e($pageCanonical) ?>">
  <meta property="og:locale" content="fa_IR">
  <meta property="og:title" content="<?= e($pageTitle) ?>">
  <meta property="og:description" content="<?= e($pageDescription) ?>">
  <meta property="og:url" content="<?= e($pageCanonical) ?>">
  <meta property="og:image" content="<?= e(Auth::url('/assets/majidischool-mark.svg?v=2')) ?>">
  <meta name="twitter:card" content="summary_large_image">
  <?php if (Config::get('APP_ENV') === 'staging' || !empty($noindex)): ?><meta name="robots" content="noindex,nofollow"><?php endif; ?>
  <link rel="icon" href="<?= e(Auth::url('/assets/majidischool-mark.svg?v=2')) ?>" type="image/svg+xml">
  <link rel="preload" href="<?= e(Auth::url('/assets/fonts/Estedad-VF.woff2')) ?>" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="<?= e(Auth::url('/assets/app.css?v=8')) ?>">
  <link rel="stylesheet" href="<?= e(Auth::url('/assets/ui-refresh.css?v=7')) ?>">
  <link rel="stylesheet" href="<?= e(Auth::url('/assets/liquid-glass.css?v=1')) ?>">
  <?php if (!empty($jsonLd)): ?><script nonce="<?= e(Security::cspNonce()) ?>" type="application/ld+json"><?= json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script><?php endif; ?>
</head>
<body>
<a class="skip-link" href="#content">رفتن به محتوای اصلی</a>
<?php if (empty($hideHeader)): ?>
<header class="site-header">
  <div class="shell nav-wrap">
    <a class="brand" href="<?= e(Auth::url('/')) ?>"><img src="<?= e(Auth::url('/assets/majidischool-mark.svg?v=2')) ?>" alt="" width="58" height="58"><span><b>MajidiSchool</b><small>مدرسه مجازی مجیدی</small></span></a>
    <nav class="desktop-nav" aria-label="منوی اصلی">
      <a href="<?= e(Auth::url('/shop')) ?>">فروشگاه</a>
      <a href="<?= e(Auth::url('/games')) ?>">بازی‌های آموزشی</a>
      <a href="<?= e(Auth::url('/blog')) ?>">مقالات آموزشی</a>
      <a href="<?= e(Auth::url('/#courses')) ?>">دوره‌های آموزشی</a>
      <a href="<?= e(Auth::url('/about')) ?>">درباره من</a>
      <a href="<?= e(Auth::url('/contact')) ?>">تماس با من</a>
    </nav>
    <div class="nav-actions">
      <a class="icon-link" href="<?= e(Auth::url('/cart')) ?>" aria-label="سبد خرید" title="سبد خرید">سبد خرید <span class="count"><?= fa_num(count($_SESSION['cart'] ?? [])) ?></span></a>
      <a class="button button-dark" href="<?= e(Auth::url($canManage ? '/admin' : ($viewer ? '/dashboard' : '/login'))) ?>"><?= $canManage ? 'مدیریت سایت' : ($viewer ? 'حساب کاربری' : 'ورود / ثبت‌نام') ?></a>
      <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="mobile-navigation" aria-label="باز کردن منو"><span class="menu-icon" aria-hidden="true"><i></i><i></i><i></i></span></button>
    </div>
  </div>
  <nav class="mobile-nav" id="mobile-navigation" aria-label="منوی موبایل">
    <a href="<?= e(Auth::url('/shop')) ?>">فروشگاه</a><a href="<?= e(Auth::url('/games')) ?>">بازی‌ها</a><a href="<?= e(Auth::url('/blog')) ?>">مقالات</a><a href="<?= e(Auth::url('/#courses')) ?>">دوره‌های آموزشی</a><a href="<?= e(Auth::url('/#private-class')) ?>">کلاس خصوصی</a><a href="<?= e(Auth::url('/about')) ?>">درباره من</a><a href="<?= e(Auth::url('/contact')) ?>">تماس</a><a href="<?= e(Auth::url($canManage ? '/admin' : ($viewer ? '/dashboard' : '/login'))) ?>"><?= $canManage ? 'مدیریت سایت' : ($viewer ? 'حساب کاربری' : 'ورود / ثبت‌نام') ?></a>
  </nav>
</header>
<?php endif; ?>
<?php foreach (take_flashes() as $notice): ?><div class="flash <?= e($notice['type']) ?>" role="status"><?= e($notice['message']) ?></div><?php endforeach; ?>
<main id="content"><?= $content ?></main>
<?php if (empty($hideFooter)): ?><footer class="site-footer">
  <div class="shell footer-grid">
    <div><a class="brand footer-brand" href="<?= e(Auth::url('/')) ?>"><img src="<?= e(Auth::url('/assets/majidischool-mark.svg?v=2')) ?>" alt="" width="64" height="64"><span><b>MajidiSchool</b><small>یادگیری ساده، عمیق و شیرین</small></span></a><p>آموزش دبستان، تمرین تعاملی و محتوای کاربردی برای خانواده‌ها و معلمان.</p></div>
    <div><h2>دسترسی سریع</h2><a href="<?= e(Auth::url('/shop')) ?>">فروشگاه</a><a href="<?= e(Auth::url('/blog')) ?>">مقالات</a><a href="<?= e(Auth::url('/games')) ?>">بازی‌های آموزشی</a><a href="<?= e(Auth::url('/#courses')) ?>">دوره‌های آموزشی</a><a href="<?= e(Auth::url('/#private-class')) ?>">درخواست کلاس خصوصی</a><a href="<?= e(Auth::url('/faq')) ?>">پرسش‌های متداول</a></div>
    <div><h2>راهنما و قوانین</h2><a href="<?= e(Auth::url('/purchase-guide')) ?>">راهنمای خرید</a><a href="<?= e(Auth::url('/download-guide')) ?>">راهنمای دانلود</a><a href="<?= e(Auth::url('/terms')) ?>">شرایط خرید</a><a href="<?= e(Auth::url('/privacy')) ?>">حریم خصوصی</a></div>
    <div><h2>ارتباط</h2><a href="tel:+989033652764" dir="ltr">0903 365 2764</a><a href="https://t.me/majidischool" rel="noopener">تلگرام</a><a href="https://ble.ir/majidischool" rel="noopener">بله</a><a href="https://www.instagram.com/hassanmajidi05/" rel="noopener">اینستاگرام</a><a href="https://www.linkedin.com/in/hassan-majidi-45b186195/" rel="noopener">لینکدین</a></div>
  </div>
  <div class="shell footer-bottom"><span>© <?= fa_num(date('Y')) ?> مدرسه مجازی مجیدی</span><span>محتوای آموزشی برای دبستان</span></div>
</footer><?php endif; ?>
<script src="<?= e(Auth::url('/assets/app.js?v=3')) ?>" defer></script>
</body>
</html>

