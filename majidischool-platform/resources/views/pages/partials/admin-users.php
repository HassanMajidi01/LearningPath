<?php
$roleLabels = ['customer'=>'مشتری', 'editor'=>'ویرایشگر', 'admin'=>'مدیر', 'super_admin'=>'مدیر ارشد'];
$statusLabels = ['active'=>'فعال', 'inactive'=>'غیرفعال'];
?>
<div class="toolbar"><div><span class="admin-kicker">حساب‌ها و دسترسی‌ها</span><h1>کاربران</h1><p>جست‌وجو، مشاهده وضعیت و مدیریت کنترل‌شده نقش‌های سایت</p></div></div>
<form class="admin-filter user-filter" method="get" action="<?= e(url('/admin/users')) ?>">
  <label>نام، ایمیل یا تلفن<input name="q" value="<?= e($filters['q']) ?>" placeholder="جست‌وجوی کاربر"></label>
  <label>نقش<select name="role"><option value="">همه نقش‌ها</option><?php foreach ($roleLabels as $value=>$label): ?><option value="<?= e($value) ?>" <?= $filters['role']===$value?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
  <label>وضعیت<select name="status"><option value="">همه وضعیت‌ها</option><?php foreach ($statusLabels as $value=>$label): ?><option value="<?= e($value) ?>" <?= $filters['status']===$value?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
  <button class="button button-outline" type="submit">اعمال فیلتر</button>
</form>
<?php if (!$canManageUsers): ?><div class="notice">شما دسترسی مشاهده دارید. تغییر نقش یا وضعیت فقط توسط مدیر ارشد انجام می‌شود.</div><?php endif; ?>
<div class="table-wrap user-admin-table"><table><thead><tr><th>کاربر</th><th>تماس</th><th>تأیید ایمیل</th><th>نقش و وضعیت</th><th>عضویت</th></tr></thead><tbody>
<?php foreach ($users as $item): ?>
  <tr>
    <td><strong><?= e($item['name']) ?></strong><small class="cell-sub">شناسه <?= fa_num((int)$item['id']) ?><?= (int)$item['id']===(int)$actor['id']?' — حساب شما':'' ?></small></td>
    <td><span dir="ltr"><?= e($item['email']) ?></span><small class="cell-sub" dir="ltr"><?= e($item['phone'] ?: '—') ?></small></td>
    <td><?= $item['email_verified_at'] ? '<span class="status-chip status-closed">تأییدشده</span>' : '<span class="status-chip status-open">تأییدنشده</span>' ?></td>
    <td>
      <?php if ($canManageUsers && (int)$item['id'] !== (int)$actor['id']): ?>
      <form class="user-access-form" method="post" action="<?= e(url('/admin/users/save')) ?>">
        <?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int)$item['id'] ?>">
        <label><span class="sr-only">نقش <?= e($item['name']) ?></span><select name="role"><?php foreach ($roleLabels as $value=>$label): ?><option value="<?= e($value) ?>" <?= $item['role']===$value?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <label><span class="sr-only">وضعیت <?= e($item['name']) ?></span><select name="status"><?php foreach ($statusLabels as $value=>$label): ?><option value="<?= e($value) ?>" <?= $item['status']===$value?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <button class="button button-outline" type="submit">ذخیره</button>
      </form>
      <?php else: ?><span class="status-chip"><?= e($roleLabels[$item['role']] ?? $item['role']) ?></span> <span class="status-chip <?= $item['status']==='active'?'status-closed':'status-open' ?>"><?= e($statusLabels[$item['status']] ?? $item['status']) ?></span><?php endif; ?>
    </td>
    <td><?= e($item['created_at']) ?></td>
  </tr>
<?php endforeach; ?>
<?php if (!$users): ?><tr><td colspan="5">کاربری مطابق این فیلتر پیدا نشد.</td></tr><?php endif; ?>
</tbody></table></div>
<p class="admin-help">برای جلوگیری از قفل‌شدن مدیریت، نقش و وضعیت حساب خود مدیر ارشد از این صفحه قابل کاهش نیست و آخرین مدیر ارشد فعال نیز محافظت می‌شود.</p>
