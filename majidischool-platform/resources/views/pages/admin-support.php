<?php
$statusLabels = ['open'=>'باز', 'in_progress'=>'در حال پیگیری', 'closed'=>'بسته'];
?>
<section class="admin-shell">
  <aside class="admin-nav">
    <h2>مدیریت مجیدی‌اسکول</h2>
    <a href="<?= e(url('/admin')) ?>">داشبورد</a>
    <a href="<?= e(url('/admin/products')) ?>">محصولات</a>
    <a href="<?= e(url('/admin/media')) ?>">رسانه‌ها</a>
    <a href="<?= e(url('/admin/games')) ?>">تمرین‌ها و بازی‌ها</a>
    <a href="<?= e(url('/admin/orders')) ?>">سفارش‌ها</a>
    <a href="<?= e(url('/admin/posts')) ?>">مقالات</a>
    <a href="<?= e(url('/admin/users')) ?>">کاربران</a>
    <a href="<?= e(url('/admin/support')) ?>" aria-current="page">پشتیبانی</a>
    <a href="<?= e(url('/admin/audit')) ?>">رخدادها</a>
    <a href="<?= e(url('/admin/mail')) ?>">ایمیل و بازیابی</a>
    <a href="<?= e(url('/admin/settings')) ?>">تنظیمات</a>
    <a href="<?= e(url('/dashboard')) ?>">بازگشت به حساب</a>
  </aside>
  <main class="admin-main">
    <?php if ($section === 'support'): ?>
      <div class="toolbar"><div><span class="admin-kicker">ارتباط با کاربران</span><h1>تیکت‌های پشتیبانی</h1></div></div>
      <form class="admin-filter" method="get" action="<?= e(url('/admin/support')) ?>">
        <label>وضعیت
          <select name="status">
            <option value="">همه</option>
            <?php foreach ($statusLabels as $value => $label): ?><option value="<?= e($value) ?>" <?= ($status ?? '') === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
          </select>
        </label>
        <button class="button button-outline" type="submit">اعمال فیلتر</button>
      </form>
      <div class="table-wrap"><table><thead><tr><th>شماره</th><th>کاربر</th><th>موضوع</th><th>پیام</th><th>وضعیت</th><th>آخرین تغییر</th><th></th></tr></thead><tbody>
      <?php foreach ($tickets as $item): ?><tr>
        <td><?= fa_num($item['id']) ?></td>
        <td><b><?= e($item['customer_name']) ?></b><small class="cell-sub" dir="ltr"><?= e($item['customer_email']) ?></small></td>
        <td><?= e($item['subject']) ?></td>
        <td><?= fa_num($item['message_count']) ?></td>
        <td><span class="status-chip status-<?= e($item['status']) ?>"><?= e($statusLabels[$item['status']] ?? $item['status']) ?></span></td>
        <td><?= e($item['updated_at']) ?></td>
        <td><a href="<?= e(url('/admin/support/ticket?id=' . $item['id'])) ?>">مشاهده و پاسخ</a></td>
      </tr><?php endforeach; ?>
      <?php if (!$tickets): ?><tr><td colspan="7">تیکتی با این فیلتر پیدا نشد.</td></tr><?php endif; ?>
      </tbody></table></div>
    <?php else: ?>
      <div class="toolbar"><div><span class="admin-kicker">تیکت شماره <?= fa_num($ticket['id']) ?></span><h1><?= e($ticket['subject']) ?></h1></div><a class="button button-outline" href="<?= e(url('/admin/support')) ?>">بازگشت</a></div>
      <div class="ticket-meta"><span><?= e($ticket['customer_name']) ?></span><span dir="ltr"><?= e($ticket['customer_email']) ?></span><span class="status-chip status-<?= e($ticket['status']) ?>"><?= e($statusLabels[$ticket['status']] ?? $ticket['status']) ?></span></div>
      <div class="message-thread">
        <?php foreach ($messages as $message): ?><article class="<?= in_array($message['role'], ['super_admin','admin'], true) ? 'from-admin' : 'from-customer' ?>"><header><b><?= e($message['name']) ?></b><time><?= e($message['created_at']) ?></time></header><p><?= nl2br(e($message['body'])) ?></p></article><?php endforeach; ?>
      </div>
      <?php if ($ticket['status'] !== 'closed'): ?><form class="form-grid ticket-reply" method="post" action="<?= e(url('/admin/support/reply')) ?>"><?= csrf_field() ?><input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>"><label class="full-span">پاسخ مدیر<textarea name="body" rows="6" maxlength="5000" required></textarea></label><button class="button button-dark" type="submit">ثبت پاسخ</button></form><?php endif; ?>
      <form class="ticket-status-form" method="post" action="<?= e(url('/admin/support/status')) ?>"><?= csrf_field() ?><input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>"><label>تغییر وضعیت<select name="status"><?php foreach ($statusLabels as $value => $label): ?><option value="<?= e($value) ?>" <?= $ticket['status'] === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label><button class="button button-outline" type="submit">به‌روزرسانی</button></form>
    <?php endif; ?>
  </main>
</section>
