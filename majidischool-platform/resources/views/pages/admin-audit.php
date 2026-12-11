<section class="admin-shell">
  <aside class="admin-nav">
    <h2>مدیریت مجیدی‌اسکول</h2>
    <a href="<?= e(url('/admin')) ?>">داشبورد</a><a href="<?= e(url('/admin/products')) ?>">محصولات</a><a href="<?= e(url('/admin/media')) ?>">رسانه‌ها</a><a href="<?= e(url('/admin/games')) ?>">تمرین‌ها و بازی‌ها</a><a href="<?= e(url('/admin/orders')) ?>">سفارش‌ها</a><a href="<?= e(url('/admin/posts')) ?>">مقالات</a><a href="<?= e(url('/admin/users')) ?>">کاربران</a><a href="<?= e(url('/admin/support')) ?>">پشتیبانی</a><a href="<?= e(url('/admin/audit')) ?>" aria-current="page">رخدادها</a><a href="<?= e(url('/admin/mail')) ?>">ایمیل و بازیابی</a><a href="<?= e(url('/admin/settings')) ?>">تنظیمات</a><a href="<?= e(url('/dashboard')) ?>">بازگشت به حساب</a>
  </aside>
  <main class="admin-main">
    <div class="toolbar"><div><span class="admin-kicker">حداکثر ۲۰۰ رخداد اخیر</span><h1>ردپای عملیات مدیریتی</h1></div></div>
    <form class="admin-filter" method="get" action="<?= e(url('/admin/audit')) ?>"><label>جستجو<input name="q" value="<?= e($query) ?>" placeholder="عملیات، نوع رکورد، شناسه یا ایمیل"></label><button class="button button-outline" type="submit">جستجو</button></form>
    <div class="table-wrap"><table><thead><tr><th>زمان</th><th>مدیر</th><th>عملیات</th><th>رکورد</th><th>IP</th><th>جزئیات</th></tr></thead><tbody>
    <?php foreach ($logs as $log): ?><tr><td><?= e($log['created_at']) ?></td><td><?= e($log['actor_name'] ?: 'سیستم') ?><small class="cell-sub" dir="ltr"><?= e($log['actor_email'] ?? '') ?></small></td><td dir="ltr"><?= e($log['action']) ?></td><td><?= e(($log['entity_type'] ?: '—') . ($log['entity_id'] ? ' #' . $log['entity_id'] : '')) ?></td><td dir="ltr"><?= e($log['ip_address'] ?: '—') ?></td><td><?php if (!empty($log['new_values_json'])): ?><details><summary>مشاهده</summary><pre><?= e(json_encode(json_decode($log['new_values_json'], true), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: $log['new_values_json']) ?></pre></details><?php else: ?>—<?php endif; ?></td></tr><?php endforeach; ?>
    <?php if (!$logs): ?><tr><td colspan="6">رخدادی پیدا نشد.</td></tr><?php endif; ?>
    </tbody></table></div>
  </main>
</section>
