<?php $faq = json_decode((string) ($product['faq_json'] ?? '[]'), true) ?: []; ?>
<section class="section product-section"><div class="shell product-detail">
  <div class="product-gallery">
    <img src="<?= e($product['cover_path'] ? url('/uploads/' . $product['cover_path']) : url('/assets/default-product.png')) ?>" alt="<?= e($product['cover_alt'] ?? $product['name']) ?>" width="760" height="760">
    <?php if (product_has_discount($product)): ?><span class="discount-badge large"><?= fa_num(product_discount_percent($product)) ?>٪ تخفیف</span><?php endif; ?>
  </div>
  <div class="product-summary">
    <span class="pill"><?= e($product['category_name'] ?: $product['product_type']) ?></span>
    <h1><?= e($product['name']) ?></h1>
    <?php if (!empty($product['designer_names'])): ?><p class="product-designers"><span>طراحان محصول</span><strong><?= e($product['designer_names']) ?></strong></p><?php endif; ?>
    <p class="lead"><?= e($product['short_description']) ?></p>
    <dl class="specs"><div><dt>پایه</dt><dd><?= e($product['grade'] ?: 'عمومی') ?></dd></div><div><dt>درس</dt><dd><?= e($product['subject'] ?: 'آموزشی') ?></dd></div><div><dt>فرمت</dt><dd><?= e($product['file_format'] ?: 'دیجیتال') ?></dd></div><div><dt>مخاطب</dt><dd><?= e($product['audience'] ?: 'دانش‌آموزان و معلمان') ?></dd></div></dl>
    <div class="buy-box">
      <div class="price-stack price-stack-large">
        <?php if (product_has_discount($product)): ?><del><?= money_rial((int) $product['compare_price_rial']) ?></del><?php endif; ?>
        <strong><?= (int) $product['price_rial'] === 0 ? 'رایگان' : money_rial((int) $product['price_rial']) ?></strong>
      </div>
      <form method="post" action="<?= e(url('/cart/add')) ?>"><?= csrf_field() ?><input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>"><button class="button button-dark" type="submit">افزودن به سبد خرید</button></form>
    </div>
  </div>
</div></section>
<section class="section soft-band"><div class="shell reading"><h2>درباره این محصول</h2><?= $product['description_html'] ?: '<p>توضیحات تکمیلی این محصول به‌زودی افزوده می‌شود.</p>' ?><?php if ($product['educational_goals']): ?><h2>اهداف آموزشی</h2><p><?= nl2br(e($product['educational_goals'])) ?></p><?php endif; ?></div></section>
<?php if ($related): ?><section class="section"><div class="shell"><div class="section-heading"><h2>محصولات مرتبط</h2></div><div class="product-grid"><?php foreach ($related as $item) { $product=$item; \Majidi\Core\View::partial('pages/partials/product-card', compact('product')); } ?></div></div></section><?php endif; ?>

