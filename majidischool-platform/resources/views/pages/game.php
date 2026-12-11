<?php
$gameLink = url('/game-files/' . ltrim($game['entry_path'], '/'));
?>
<?php if (($game['activity_type'] ?? '') === 'educational_game'): ?>
    <section class="page-hero"><div class="shell">
        <a href="<?= e(url('/games')) ?>">بازگشت به بازی‌های آموزشی</a>
        <span class="eyebrow"><?= e($game['subject'] ?? 'بازی آموزشی') ?></span>
        <h1><?= e($game['title']) ?></h1>
        <p><?= e($game['description']) ?></p>
        <?php if (!empty($game['designer_name'])): ?><p>طراح: <?= e($game['designer_name']) ?></p><?php endif; ?>
        <?php if (!empty($game['topic'])): ?><p><?= e($game['topic']) ?></p><?php endif; ?>
        <a class="button button-dark" href="<?= e($gameLink) ?>">شروع بازی</a>
        <?php if ($game['slug'] === 'age-of-persia'): ?><p>در گوشی، برای شروع دستگاه را افقی کنید. دکمهٔ تمام‌صفحه در نوار بالای بازی قرار دارد.</p><?php endif; ?>
    </div></section>
<?php else: ?>
    <section class="game-shell"><div class="game-toolbar">
        <a href="<?= e(url('/games')) ?>">بازگشت به بانک تمرینات</a>
        <strong><?= e($game['title']) ?></strong>
    </div><iframe src="<?= e($gameLink) ?>" title="<?= e($game['title']) ?>" loading="eager"></iframe></section>
<?php endif; ?>
