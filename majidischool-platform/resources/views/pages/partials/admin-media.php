<div class="toolbar media-toolbar"><div><span class="admin-kicker">محتوای تصویری</span><h1>کتابخانه رسانه</h1><p>تصاویر امن سایت را یک‌جا بارگذاری کنید و متن جایگزین مناسب سئو و دسترس‌پذیری بنویسید.</p></div></div>
<div class="media-admin-layout">
  <form class="media-upload-form" method="post" enctype="multipart/form-data" action="<?= e(url('/admin/media/upload')) ?>">
    <?= csrf_field() ?>
    <h2>افزودن تصویر</h2>
    <label class="file-drop">فایل تصویر<input type="file" name="image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required><small>JPG، PNG یا WebP واقعی؛ حداکثر ۵ مگابایت</small></label>
    <label>متن جایگزین<input name="alt_text" maxlength="500" placeholder="شرح کوتاه و دقیق محتوای تصویر"><small>برای تصویر تزئینی می‌توانید خالی بگذارید.</small></label>
    <button class="button button-dark" type="submit">بارگذاری تصویر</button>
  </form>
  <section class="media-library-panel">
    <form class="admin-filter media-filter" method="get" action="<?= e(url('/admin/media')) ?>">
      <label>جست‌وجوی نام یا متن جایگزین<input name="q" value="<?= e($query) ?>" placeholder="مثلاً کاربرگ فارسی"></label>
      <button class="button button-outline" type="submit">جست‌وجو</button>
      <?php if ($query !== ''): ?><a class="button button-outline" href="<?= e(url('/admin/media')) ?>">پاک‌کردن فیلتر</a><?php endif; ?>
    </form>
    <div class="media-grid">
      <?php foreach ($media as $item): $mediaUrl = url('/uploads/' . ltrim((string) $item['path'], '/')); ?>
      <article class="media-card">
        <div class="media-preview"><img src="<?= e($mediaUrl) ?>" alt="<?= e((string) ($item['alt_text'] ?? '')) ?>" loading="lazy"></div>
        <div class="media-card-body">
          <strong><?= e($item['original_name']) ?></strong>
          <small><?= e($item['mime_type']) ?> · <?= fa_num(number_format(((int) $item['size']) / 1024, 1)) ?> KB</small>
          <label>نشانی عمومی<input readonly dir="ltr" value="<?= e($mediaUrl) ?>" aria-label="نشانی عمومی <?= e($item['original_name']) ?>"></label>
          <form method="post" action="<?= e(url('/admin/media/alt')) ?>">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
            <label>متن جایگزین<input name="alt_text" maxlength="500" value="<?= e((string) ($item['alt_text'] ?? '')) ?>"></label>
            <button class="button button-outline" type="submit">ذخیره متن جایگزین</button>
          </form>
          <small>بارگذاری توسط <?= e($item['owner_name'] ?: 'مدیر') ?> · <?= e($item['created_at']) ?></small>
        </div>
      </article>
      <?php endforeach; ?>
      <?php if (!$media): ?><div class="empty-state"><h2>تصویری پیدا نشد</h2><p>اولین تصویر را از فرم روبه‌رو بارگذاری کنید.</p></div><?php endif; ?>
    </div>
  </section>
</div>
