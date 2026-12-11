<?php
$inline = $inline ?? false;
$path = $imagePath ?? '';
$alt = $imageAlt ?? '';
?>
<fieldset class="full-span" data-media-picker <?= $inline ? 'data-inline-media' : '' ?>>
    <legend><?= $inline ? 'درج تصویر در متن' : 'تصویر شاخص' ?></legend>
    <label>جست‌وجوی تصویر <input type="search" data-media-query maxlength="255"></label>
    <button type="button" class="button button-outline" data-media-search="<?= e(url('/admin/media/search')) ?>">جست‌وجو در کتابخانه</button>
    <label>انتخاب از کتابخانه
        <select data-media-selection <?= $inline ? '' : 'name="image_media_id"' ?>>
            <option value=""><?= $inline ? 'انتخاب تصویر' : 'حفظ تصویر فعلی' ?></option>
            <?php foreach ($media as $item): ?>
                <option value="<?= (int) $item['id'] ?>" data-src="<?= e(url('/uploads/' . $item['path'])) ?>" data-alt="<?= e($item['alt_text']) ?>" <?= !$inline && $path === $item['path'] ? 'selected' : '' ?>><?= e($item['original_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>بارگذاری تصویر <input type="file" data-media-file <?= $inline ? '' : 'name="image_upload"' ?> accept="image/jpeg,image/png,image/webp"></label>
    <label>متن جایگزین <input data-media-alt <?= $inline ? '' : 'name="image_alt"' ?> maxlength="500" value="<?= e($alt) ?>"></label>
    <img data-media-preview <?= $path ? 'src="' . e(url(str_starts_with($path, 'game-files/') ? '/' . $path : '/uploads/' . $path)) . '"' : 'hidden' ?> alt="<?= e($alt) ?>" width="160">
    <p data-media-message role="status"></p>
    <?php if ($inline): ?>
        <button type="button" class="button button-outline" data-insert-media data-upload-url="<?= e(url('/admin/media/upload')) ?>">درج در محل نشانگر</button>
    <?php else: ?>
        <label><input name="image_remove" type="checkbox" value="1" data-media-remove> حذف تصویر شاخص</label>
    <?php endif; ?>
</fieldset>
