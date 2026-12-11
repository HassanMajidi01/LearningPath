<section class="section">
    <div class="shell">
        <a href="<?= e(url('/admin')) ?>">بازگشت به مدیریت</a>
        <h1><?= empty($game['id']) ? 'بازی جدید' : 'ویرایش بازی' ?></h1>
        <?php if ($error): ?><p role="alert"><?= e($error) ?></p><?php endif; ?>
        <form method="post" enctype="multipart/form-data" action="<?= e(url('/admin/games')) ?>" class="form-grid wide">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) ($game['id'] ?? 0) ?>">
            <label>عنوان <input name="title" required maxlength="255" value="<?= e($game['title'] ?? '') ?>"></label>
            <label>نامک <input name="slug" dir="ltr" required maxlength="100" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="<?= e($game['slug'] ?? '') ?>"></label>
            <label>نام طراح <input name="designer_name" maxlength="190" value="<?= e($game['designer_name'] ?? '') ?>"></label>
            <label>دسته‌بندی <input name="subject" maxlength="100" value="<?= e($game['subject'] ?? '') ?>"></label>
            <label>موضوع <input name="topic" maxlength="120" value="<?= e($game['topic'] ?? '') ?>"></label>
            <label class="full-span">معرفی <textarea name="description" required maxlength="2000"><?= e($game['description'] ?? '') ?></textarea></label>
            <label>فایل بازی (HTML یا ZIP، حداکثر ۲۰ مگابایت) <input type="file" name="game_package" accept=".html,.htm,.zip"></label>
            <label>مسیر بازی موجود روی هاست <input name="entry_path" dir="ltr" placeholder="/game-files/example/index.html" value="<?= e(empty($game['package_key']) ? ($game['entry_path'] ?? '') : '') ?>"></label>
            <label>مسیر تصویر موجود روی هاست <input name="cover_path" dir="ltr" placeholder="/game-files/example/cover.png"></label>
            <?php $imagePath = $game['cover_path'] ?? null; $imageAlt = $game['cover_alt'] ?? null; require __DIR__ . '/partials/media-field.php'; ?>
            <div class="full-span">
                <button class="button button-outline" name="action" value="draft">ذخیرهٔ پیش‌نویس</button>
                <button class="button button-outline" name="action" value="preview">ذخیرهٔ پیش‌نویس و پیش‌نمایش</button>
                <button class="button button-dark" name="action" value="publish">انتشار</button>
            </div>
        </form>
        <?php if (!empty($game['id'])): ?>
            <a href="<?= e(url('/admin/games?id=' . $game['id'] . '&preview=1')) ?>">پیش‌نمایش نسخهٔ ذخیره‌شده</a>
            <?php if (isset($_GET['preview'])): ?>
                <section class="game-shell">
                    <h2>پیش‌نمایش</h2>
                    <?php
                    $activities = \Majidi\Domain\Games\LearningCatalog::exercises($game);
                    $connected = count(array_filter($activities, static fn (array $activity): bool => $activity['results']));
                    ?>
                    <p data-learning-capability><?php
                        if (\Majidi\Domain\Games\LearningCatalog::collection($game) || !empty($game['learning_exercises'])) {
                            echo fa_num($connected) . ' تمرین از ' . fa_num(count($activities)) . ' تمرین ثبت نتیجه دارند.';
                        } else {
                            echo $connected ? 'ثبت نتیجه برای این بازی تعریف شده است.' : 'فقط شروع قابل ثبت است.';
                        }
                    ?></p>
                    <iframe src="<?= e(\Majidi\Domain\Games\GameRuntime::url($game, true)) ?>" data-learning-preview data-collection="<?= e(\Majidi\Domain\Games\LearningCatalog::collection($game)) ?>" sandbox="allow-scripts<?= empty($game['package_key']) ? ' allow-popups allow-popups-to-escape-sandbox allow-modals' : '' ?>" referrerpolicy="no-referrer" title="<?= e($game['title']) ?>"></iframe>
                </section>
            <?php endif; ?>
        <?php endif; ?>
        <h2>بازی‌های ثبت‌شده</h2>
        <a href="<?= e(url('/admin/games')) ?>">بازی جدید</a>
        <ul>
            <?php foreach ($games as $record): ?>
                <li><a href="<?= e(url('/admin/games?id=' . $record['id'])) ?>"><?= e($record['title']) ?></a>
                    <?= $record['status'] === 'published' ? 'منتشرشده' : 'پیش‌نویس' ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>
<script src="<?= e(url('/assets/admin-media.js')) ?>" defer></script>
<script src="<?= e(url('/assets/learning-player.js?v=2')) ?>" defer></script>
