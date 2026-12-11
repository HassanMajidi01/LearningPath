<?php
$publishedAt = !empty($post['published_at']) ? str_replace(' ', 'T', substr((string) $post['published_at'], 0, 16)) : '';
$scheduledAt = !empty($post['scheduled_at']) ? str_replace(' ', 'T', substr((string) $post['scheduled_at'], 0, 16)) : '';
?>
<div class="toolbar">
  <div><span class="admin-kicker">مجله آموزشی</span><h1><?= $post ? 'ویرایش مقاله' : 'مقاله جدید' ?></h1></div>
  <a class="button button-outline" href="<?= e(url('/admin/posts')) ?>">بازگشت به مقالات</a>
</div>
<form class="form-grid wide post-admin-form" method="post" action="<?= e(url('/admin/posts/save')) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int) ($post['id'] ?? 0) ?>">
  <label>عنوان<input name="title" maxlength="255" value="<?= e($post['title'] ?? '') ?>" required></label>
  <label>نامک<input name="slug" maxlength="191" dir="ltr" value="<?= e($post['slug'] ?? '') ?>"></label>
  <label>دسته<select name="category_id"><option value="">بدون دسته</option><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>" <?= (int) ($post['category_id'] ?? 0) === (int) $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option><?php endforeach; ?></select></label>
  <label>وضعیت<select name="status"><option value="draft" <?= ($post['status'] ?? 'draft') === 'draft' ? 'selected' : '' ?>>پیش‌نویس</option><option value="published" <?= ($post['status'] ?? '') === 'published' ? 'selected' : '' ?>>انتشار</option><option value="scheduled" <?= ($post['status'] ?? '') === 'scheduled' ? 'selected' : '' ?>>زمان‌بندی</option></select></label>
  <label>تاریخ انتشار<input type="datetime-local" name="published_at" value="<?= e($publishedAt) ?>"></label>
  <label>زمان‌بندی انتشار<input type="datetime-local" name="scheduled_at" value="<?= e($scheduledAt) ?>"></label>
  <label class="full-span media-picker-field">تصویر شاخص از کتابخانه رسانه
    <select name="featured_media_id"><option value="">حفظ تصویر فعلی / بدون تصویر</option><?php foreach ($media as $item): ?><option value="<?= (int) $item['id'] ?>" <?= ($post['featured_image_path'] ?? '') === $item['path'] ? 'selected' : '' ?>><?= e($item['original_name']) ?> — <?= e($item['alt_text'] ?: 'بدون متن جایگزین') ?></option><?php endforeach; ?></select>
    <small>برای بارگذاری تصویر تازه، ابتدا به بخش «رسانه‌ها» بروید.</small>
    <?php if (!empty($post['featured_image_path'])): ?><img class="media-picker-preview" src="<?= e(url('/uploads/' . ltrim((string) $post['featured_image_path'], '/'))) ?>" alt="تصویر شاخص فعلی"><?php endif; ?>
  </label>
  <label class="full-span">خلاصه<textarea name="excerpt" rows="4"><?= e($post['excerpt'] ?? '') ?></textarea></label>
  <label class="full-span">متن مقاله (HTML امن)<textarea name="content_html" rows="20"><?= e($post['content_html'] ?? '') ?></textarea></label>
  <label>عنوان سئو<input name="seo_title" maxlength="255" value="<?= e($post['seo_title'] ?? '') ?>"></label>
  <label>توضیح سئو<textarea name="seo_description" maxlength="500" rows="3"><?= e($post['seo_description'] ?? '') ?></textarea></label>
  <button class="button button-dark" type="submit">ذخیره مقاله</button>
</form>
