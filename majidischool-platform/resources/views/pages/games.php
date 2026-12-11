<section class="page-hero"><div class="shell">
    <span class="eyebrow">یادگیری با بازی</span>
    <h1>تمرین‌ها و بازی‌های آموزشی</h1>
    <p>تمرین‌های تعاملی برای تثبیت مفاهیم درسی با بازخورد فوری.</p>
</div></section>
<section class="section"><div class="shell game-grid">
    <?php foreach ($games as $game): ?>
        <?php $link = url('/games/' . $game['slug']);
        $cover = (string) ($game['cover_path'] ?? '');
        $isGame = ($game['activity_type'] ?? '') === 'educational_game'; ?>
        <article>
            <span class="pill"><?= $game['access_type'] === 'free' ? 'رایگان' : 'ویژه خریداران' ?></span>
            <?php if ($cover): ?>
                <img src="<?= e(url(str_starts_with($cover, 'game-files/') ? '/' . $cover : '/uploads/' . $cover)) ?>" alt="<?= e($game['cover_alt'] ?? $game['title']) ?>" loading="lazy" width="96" height="96" style="object-fit:contain;display:block;margin-block:12px">
            <?php endif; ?>
            <h2><a href="<?= e($link) ?>"><?= e($game['title']) ?></a></h2>
            <p><?= e($game['description']) ?></p>
            <div><span><?= e($game['grade']) ?></span><span><?= e($game['subject']) ?></span></div>
            <a class="button button-dark" href="<?= e($link) ?>"><?= $isGame ? 'شروع بازی' : 'شروع تمرین' ?></a>
        </article>
    <?php endforeach; ?>
    <?php if (!$games): ?><div class="empty-state"><h2>بازی‌ها در حال انتقال هستند</h2><p>نسخه فعلی تمرین‌ها تا پایان مهاجرت بدون تغییر در سایت اصلی باقی می‌ماند.</p></div><?php endif; ?>
</div></section>
