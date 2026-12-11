<section class="admin-shell">
  <aside class="admin-nav">
    <h2>مدیریت مجیدی‌اسکول</h2>
    <a href="<?= e(url('/admin')) ?>">داشبورد</a>
    <a href="<?= e(url('/admin/products')) ?>">محصولات</a>
    <a href="<?= e(url('/admin/media')) ?>">رسانه‌ها</a>
    <a href="<?= e(url('/admin/games')) ?>" aria-current="page">تمرین‌ها و بازی‌ها</a>
    <a href="<?= e(url('/admin/orders')) ?>">سفارش‌ها</a>
    <a href="<?= e(url('/admin/posts')) ?>">مقالات</a>
    <a href="<?= e(url('/admin/users')) ?>">کاربران</a>
    <a href="<?= e(url('/admin/support')) ?>">پشتیبانی</a>
    <a href="<?= e(url('/admin/audit')) ?>">رخدادها</a>
    <a href="<?= e(url('/admin/mail')) ?>">ایمیل و بازیابی</a>
    <a href="<?= e(url('/admin/settings')) ?>">تنظیمات</a>
    <a href="<?= e(url('/dashboard')) ?>">بازگشت به حساب</a>
  </aside>
  <div class="admin-main">
    <?php if ($section === 'games'): ?>
      <div class="toolbar">
        <div><span class="admin-kicker">بانک تمرینات</span><h1>تمرین‌ها و بازی‌ها</h1></div>
        <a class="button button-dark" href="<?= e(url('/admin/games/edit')) ?>">تمرین جدید</a>
      </div>
      <form class="admin-list-search" method="get" action="<?= e(url('/admin/games')) ?>">
        <label>جست‌وجوی تمرین<input type="search" name="q" value="<?= e($query ?? '') ?>" placeholder="عنوان، طراح، پایه یا درس"></label>
        <button class="button button-outline" type="submit">جست‌وجو</button>
        <?php if (!empty($query)): ?><a class="text-link" href="<?= e(url('/admin/games')) ?>">پاک‌کردن</a><?php endif; ?>
      </form>
      <div class="table-wrap"><table>
        <thead><tr><th>تصویر</th><th>عنوان</th><th>طراح</th><th>پایه / درس</th><th>دسترسی</th><th>بازدید</th><th>نسخه</th><th>وضعیت</th><th>عملیات</th></tr></thead>
        <tbody><?php foreach ($games as $item): ?><tr>
          <td><?php if(!empty($item['cover_path'])): ?><img class="admin-game-thumb" src="<?= e(url('/uploads/'.ltrim((string)$item['cover_path'],'/'))) ?>" alt=""><?php else: ?><span class="admin-game-thumb placeholder" aria-hidden="true">بازی</span><?php endif; ?></td><td><?= e($item['title']) ?></td><td><?= e($item['designer_name'] ?: 'حسن مجیدی') ?></td>
          <td><?= e(($item['grade'] ?: '—') . ' / ' . ($item['subject'] ?: '—')) ?></td><td><?= e($item['access_type']) ?></td>
          <td><?= fa_num((int) ($item['view_count'] ?? 0)) ?></td><td><?= $item['version_number'] ? 'نسخه ' . fa_num($item['version_number']) : 'قدیمی' ?></td><td><?= e($item['status']) ?></td>
          <td><div class="admin-row-actions"><a href="<?= e(url('/admin/games/edit?id=' . $item['id'])) ?>">ویرایش</a><?php if (($item['status'] ?? '') === 'published'): ?><a href="<?= e(url('/games/' . $item['slug'])) ?>" target="_blank" rel="noopener">مشاهده</a><button class="link-button" type="button" data-copy-value="<?= e(url('/games/' . $item['slug'])) ?>">کپی لینک</button><form class="inline-form" method="post" action="<?= e(url('/admin/games/deactivate')) ?>" onsubmit="return confirm('این تمرین از سایت عمومی خارج شود؟ فایل‌ها و نسخه‌ها حفظ می‌شوند.')"><?= csrf_field() ?><input type="hidden" name="game_id" value="<?= (int) $item['id'] ?>"><button class="link-button danger-link" type="submit">غیرفعال‌سازی</button></form><?php endif; ?></div></td>
        </tr><?php endforeach; ?><?php if (!$games): ?><tr><td colspan="9">تمرینی با این عبارت پیدا نشد.</td></tr><?php endif; ?></tbody>
      </table></div>
    <?php else: ?>
      <div class="toolbar">
        <div><span class="admin-kicker">فایل ← مشخصات ← پیش‌نمایش ← انتشار</span><h1><?= $game ? 'ویرایش تمرین' : 'تمرین جدید' ?></h1></div>
        <a class="button button-outline" href="<?= e(url('/admin/games')) ?>">بازگشت</a>
      </div>
      <form class="form-grid wide product-admin-form" method="post" enctype="multipart/form-data" action="<?= e(url('/admin/games/save')) ?>">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) ($game['id'] ?? 0) ?>">
        <label>عنوان تمرین<input name="title" value="<?= e($game['title'] ?? '') ?>" required></label>
        <label>نامک<input name="slug" value="<?= e($game['slug'] ?? '') ?>"></label>
        <label>نام طراح<input name="designer_name" value="<?= e($game['designer_name'] ?? 'حسن مجیدی') ?>" required></label>
        <label>پایه<input name="grade" value="<?= e($game['grade'] ?? '') ?>"></label>
        <label>درس<input name="subject" value="<?= e($game['subject'] ?? '') ?>"></label>
        <label>موضوع<input name="topic" value="<?= e($game['topic'] ?? '') ?>"></label>
        <label>نوع فعالیت<select name="activity_type"><option value="interactive_exercise">تمرین تعاملی</option><option value="educational_game" <?= ($game['activity_type'] ?? '') === 'educational_game' ? 'selected' : '' ?>>بازی آموزشی</option><option value="quiz" <?= ($game['activity_type'] ?? '') === 'quiz' ? 'selected' : '' ?>>آزمون</option><option value="worksheet" <?= ($game['activity_type'] ?? '') === 'worksheet' ? 'selected' : '' ?>>کاربرگ</option></select></label>
        <label>نوع دسترسی<select name="access_type"><option value="free">رایگان</option><option value="authenticated" <?= ($game['access_type'] ?? '') === 'authenticated' ? 'selected' : '' ?>>فقط کاربران واردشده</option><option value="paid" <?= ($game['access_type'] ?? '') === 'paid' ? 'selected' : '' ?>>پولی</option></select><small>نسخه‌های ویژه با مجوز امضاشده و کوتاه‌عمر اجرا می‌شوند.</small></label>
        <label>محصول متصل<select name="product_id"><option value="">بدون محصول</option><?php foreach ($products as $productItem): ?><option value="<?= (int) $productItem['id'] ?>" <?= (int) ($game['product_id'] ?? 0) === (int) $productItem['id'] ? 'selected' : '' ?>><?= e($productItem['name']) ?></option><?php endforeach; ?></select><small>برای دسترسی پولی الزامی است.</small></label>
        <label>وضعیت<select name="status"><option value="draft">پیش‌نویس</option><option value="published" <?= ($game['status'] ?? '') === 'published' ? 'selected' : '' ?>>انتشار امن</option></select></label>
        <label class="full-span">توضیح کوتاه<textarea name="description"><?= e($game['description'] ?? '') ?></textarea></label>
        <label class="full-span">توضیحات کامل<textarea name="full_description" rows="8"><?= e($game['full_description'] ?? '') ?></textarea></label>
        <label class="full-span file-drop">تصویر کاور<input type="file" name="cover" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"><small>JPG، PNG یا WebP تا ۵ مگابایت؛ در کارت کتابخانه نمایش داده می‌شود.</small></label>
        <label class="full-span file-drop">فایل HTML یا بسته ZIP<input type="file" name="package" accept=".html,.htm,.zip" <?= $game ? '' : 'required' ?>><small>حداکثر ۲۵ مگابایت؛ فایل‌های اجرایی و مسیرهای ناامن خودکار رد می‌شوند.</small></label>
        <label class="full-span">فایل شروع در ZIP (اختیاری)<input name="entry_file" placeholder="مثلاً index.html یا game/start.html"><small>فقط وقتی بسته چند فایل HTML دارد لازم است.</small></label>
        <button class="button button-dark" type="submit">ذخیره و پردازش</button>
      </form>
      <?php if ($versions): ?><h2>تاریخچه نسخه‌ها</h2><p class="admin-help">بازگردانی فقط برای نسخه‌ای فعال است که قبلاً با موفقیت منتشر شده و فایل آن هنوز در دامنه امن بازی‌ها موجود است.</p><div class="table-wrap"><table><thead><tr><th>نسخه</th><th>فایل</th><th>تعداد فایل</th><th>وضعیت</th><th>تاریخ</th><th>عملیات</th></tr></thead><tbody><?php foreach ($versions as $version): ?><tr><td><?= fa_num($version['version_number']) ?><?= (int)($game['current_version_id'] ?? 0)===(int)$version['id'] ? ' (فعال)' : '' ?></td><td><?= e($version['original_name']) ?></td><td><?= fa_num($version['file_count']) ?></td><td><?= e($version['processing_status']) ?></td><td><?= e($version['created_at']) ?></td><td><a href="<?= e(url('/admin/games/preview/' . $version['id'])) ?>" target="_blank" rel="noopener">پیش‌نمایش</a><?php if (($version['processing_status'] ?? '')==='published' && (int)($game['current_version_id'] ?? 0)!==(int)$version['id']): ?><form class="inline-form" method="post" action="<?= e(url('/admin/games/rollback')) ?>" onsubmit="return confirm('نسخه فعال این تمرین با نسخه انتخاب‌شده جایگزین شود؟')"><?= csrf_field() ?><input type="hidden" name="game_id" value="<?= (int)$game['id'] ?>"><input type="hidden" name="version_id" value="<?= (int)$version['id'] ?>"><button class="link-button" type="submit">بازگردانی</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    <?php endif; ?>
  </div>
</section>
