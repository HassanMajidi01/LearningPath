<article class="product-card">
  <a class="product-cover" href="<?= e(url('/shop/' . $product['slug'])) ?>">
    <img src="<?= e($product['cover_path'] ? url('/uploads/' . $product['cover_path']) : url('/assets/default-product.png')) ?>" alt="<?= e($product['cover_alt'] ?? $product['name']) ?>" width="640" height="480" loading="lazy">
    <?php if (product_has_discount($product)): ?><span class="discount-badge"><?= fa_num(product_discount_percent($product)) ?>٪ تخفیف</span><?php endif; ?>
  </a>
  <div class="product-body">
    <span class="pill"><?= e($product['category_name'] ?? $product['product_type']) ?></span>
    <h3><a href="<?= e(url('/shop/' . $product['slug'])) ?>"><?= e($product['name']) ?></a></h3>
    <?php if (!empty($product['designer_names'])): ?><p class="designer-line">طراحی: <?= e($product['designer_names']) ?></p><?php endif; ?>
    <p><?= e($product['short_description']) ?></p>
    <div class="product-meta">
      <div class="price-stack">
        <?php if (product_has_discount($product)): ?><del><?= money_rial((int) $product['compare_price_rial']) ?></del><?php endif; ?>
        <b><?= (int) $product['price_rial'] === 0 ? 'رایگان' : money_rial((int) $product['price_rial']) ?></b>
      </div>
      <a href="<?= e(url('/shop/' . $product['slug'])) ?>">مشاهده محصول</a>
    </div>
  </div>
</article>

