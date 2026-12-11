<?php
$faqItems = json_decode((string) ($product['faq_json'] ?? '[]'), true) ?: [];
$faqText = implode("\n", array_map(
    static fn(array $item): string => trim((string) ($item['question'] ?? '')) . ' | ' . trim((string) ($item['answer'] ?? '')),
    array_filter($faqItems, 'is_array')
));
?>
<div class="toolbar">
  <div><span class="admin-kicker">فروشگاه</span><h1><?= $product ? 'ویرایش محصول' : 'محصول جدید' ?></h1></div>
  <a class="button button-outline" href="<?= e(url('/admin/products')) ?>">بازگشت به محصولات</a>
</div>
<form class="form-grid wide product-admin-form" method="post" enctype="multipart/form-data" action="<?= e(url('/admin/products/save')) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int) ($product['id'] ?? 0) ?>">
  <fieldset class="product-form-group">
    <legend>اطلاعات اصلی</legend>
    <label>نام محصول<input name="name" maxlength="220" value="<?= e($product['name'] ?? '') ?>" required></label>
    <label>نامک<input name="slug" maxlength="191" dir="ltr" value="<?= e($product['slug'] ?? '') ?>"></label>
    <label>دسته<select name="category_id"><option value="">بدون دسته</option><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>" <?= (int) ($product['category_id'] ?? 0) === (int) $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option><?php endforeach; ?></select></label>
    <label>نوع<select name="product_type"><?php foreach (['download'=>'دانلودی','game'=>'بازی','course'=>'دوره'] as $value=>$label): ?><option value="<?= e($value) ?>" <?= ($product['product_type'] ?? 'download') === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
    <label>پایه<input name="grade" maxlength="80" value="<?= e($product['grade'] ?? '') ?>"></label>
    <label>درس<input name="subject" maxlength="100" value="<?= e($product['subject'] ?? '') ?>"></label>
    <label class="full-span">نام طراح یا طراحان<input name="designer_names" maxlength="255" value="<?= e($product['designer_names'] ?? '') ?>" placeholder="مثلاً محمد فلاح و محمد حسن مجیدی"><small>نام‌ها در کارت محصول و صفحه جزئیات نمایش داده می‌شوند.</small></label>
    <label class="full-span">توضیح کوتاه<textarea name="short_description" maxlength="2000" rows="4"><?= e($product['short_description'] ?? '') ?></textarea></label>
    <label class="full-span">توضیحات کامل (HTML امن)<textarea name="description_html" rows="12"><?= e($product['description_html'] ?? '') ?></textarea></label>
    <label class="full-span">اهداف آموزشی<textarea name="educational_goals" rows="5" placeholder="هر هدف را در یک خط بنویسید."><?= e($product['educational_goals'] ?? '') ?></textarea></label>
  </fieldset>

  <fieldset class="product-form-group">
    <legend>مشخصات و نمایش</legend>
    <label>مخاطب<input name="audience" maxlength="255" value="<?= e($product['audience'] ?? '') ?>" placeholder="مثلاً معلمان ابتدایی"></label>
    <label>فرمت فایل<input name="file_format" maxlength="80" value="<?= e($product['file_format'] ?? '') ?>" placeholder="PDF، ZIP یا ویدئو"></label>
    <label>تعداد صفحه<input type="number" min="0" max="100000" name="page_count" value="<?= (int) ($product['page_count'] ?? 0) ?: '' ?>"></label>
    <label>لینک پیش‌نمایش<input type="url" name="preview_url" maxlength="500" dir="ltr" value="<?= e($product['preview_url'] ?? '') ?>" placeholder="https://..."></label>
    <label class="full-span media-picker-field">انتخاب جلد از کتابخانه رسانه<select name="cover_media_id"><option value="">حفظ جلد فعلی</option><?php foreach ($media as $item): ?><option value="<?= (int) $item['id'] ?>" <?= ($product['cover_path'] ?? '') === $item['path'] ? 'selected' : '' ?>><?= e($item['original_name']) ?> — <?= e($item['alt_text'] ?: 'بدون متن جایگزین') ?></option><?php endforeach; ?></select><small>یکی از تصاویر بارگذاری‌شده را انتخاب کنید؛ یا در فیلد بعدی تصویر تازه‌ای بفرستید.</small></label>
    <label class="full-span file-drop">بارگذاری جلد تازه<input type="file" name="cover" accept="image/jpeg,image/png,image/webp"><small>JPG، PNG یا WebP تا ۵ مگابایت. تصویر تازه بر انتخاب کتابخانه اولویت دارد.</small></label>
    <?php if (!empty($product['cover_path'])): ?><div class="current-product-cover"><img src="<?= e(url('/uploads/' . ltrim((string) $product['cover_path'], '/'))) ?>" alt="جلد فعلی"><span>جلد فعلی</span></div><?php endif; ?>
    <label class="full-span">پرسش‌های متداول<textarea name="faq_text" rows="7" placeholder="آیا فایل قابل چاپ است؟ | بله، فایل با کیفیت چاپ ارائه می‌شود."><?= e($faqText) ?></textarea><small>هر سؤال و پاسخ را در یک خط و با نویسه | از هم جدا کنید؛ حداکثر ۲۰ مورد.</small></label>
  </fieldset>

  <fieldset class="product-form-group">
    <legend>قیمت، انتشار و سئو</legend>
    <label>قیمت فروش (تومان)<input type="number" min="0" name="price_toman" value="<?= (int) (($product['price_rial'] ?? 0) / 10) ?>"><small>مبلغی که خریدار پرداخت می‌کند.</small></label>
    <label>قیمت اصلی پیش از تخفیف (تومان)<input type="number" min="0" name="compare_price_toman" value="<?= (int) (($product['compare_price_rial'] ?? 0) / 10) ?>"><small>اگر از قیمت فروش بیشتر باشد، تخفیف نمایش داده می‌شود.</small></label>
    <label>وضعیت<select name="status"><option value="draft" <?= ($product['status'] ?? 'draft') === 'draft' ? 'selected' : '' ?>>پیش‌نویس</option><option value="published" <?= ($product['status'] ?? '') === 'published' ? 'selected' : '' ?>>منتشرشده</option></select></label>
    <label>عنوان سئو<input name="seo_title" maxlength="255" value="<?= e($product['seo_title'] ?? '') ?>"></label>
    <label class="full-span">توضیح سئو<textarea name="seo_description" maxlength="500" rows="3"><?= e($product['seo_description'] ?? '') ?></textarea></label>
    <label class="full-span ai-storage-choice"><input type="checkbox" name="ai_use_allowed" value="1" <?= !empty($product['ai_use_allowed']) ? 'checked' : '' ?>><span><b>اجازه استفاده در دستیار هوشمند</b><small>فقط خریدار دارای دسترسی فعال می‌تواند این محصول را بدون بارگذاری دوباره به دفترچه شخصی خود اضافه کند.</small></span></label>
    <label class="full-span file-drop">فایل خصوصی PDF یا ZIP<input type="file" name="file" accept=".pdf,.zip"><small>در صورت انتخاب فایل جدید، نسخه تازه برای خریداران در دسترس قرار می‌گیرد.</small></label>
  </fieldset>
  <button class="button button-dark product-save-button" type="submit">ذخیره محصول</button>
</form>

<?php if ($product): ?>
<section class="product-file-history">
  <div class="section-heading compact"><span class="admin-kicker">تحویل امن</span><h2>تاریخچه فایل‌های محصول</h2><p>نسخه فعال برای همه خریداران دارای دسترسی دانلود می‌شود. نسخه‌های قبلی حذف نمی‌شوند.</p></div>
  <div class="table-wrap"><table><thead><tr><th>فایل</th><th>نوع</th><th>حجم</th><th>تاریخ</th><th>وضعیت</th><th></th></tr></thead><tbody>
  <?php foreach ($productFiles as $file): ?><tr><td><?= e($file['label']) ?></td><td dir="ltr"><?= e($file['mime_type']) ?></td><td><?= fa_num(number_format(((int) $file['file_size']) / 1048576, 2)) ?> MB</td><td><?= e($file['created_at']) ?></td><td><?= (int) $file['sort_order'] === 0 ? '<span class="status-chip status-closed">فعال</span>' : 'نسخه پیشین' ?></td><td><?php if ((int) $file['sort_order'] !== 0): ?><form method="post" action="<?= e(url('/admin/products/file/activate')) ?>"><?= csrf_field() ?><input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>"><input type="hidden" name="file_id" value="<?= (int) $file['id'] ?>"><button class="button button-outline" type="submit">فعال‌کردن این نسخه</button></form><?php endif; ?></td></tr><?php endforeach; ?>
  <?php if (!$productFiles): ?><tr><td colspan="6">هنوز فایلی برای این محصول بارگذاری نشده است.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<?php endif; ?>
