<section class="section">
    <div class="shell">
        <a href="<?= e(url('/admin')) ?>">بازگشت به مدیریت</a>
        <h1>مدیریت بازی‌ها</h1>
        <?php if (isset($error)): ?><p role="alert"><?= e($error) ?></p><?php endif; ?>
        <form method="post" action="<?= e(url('/admin/games')) ?>">
            <?= csrf_field() ?>
            <p>بازی را ابتدا در پوشهٔ game-files هاست بارگذاری کنید. ثبت فرم، بازی را به صورت رایگان منتشر می‌کند.</p>
            <p><label>عنوان <input name="title" required maxlength="255"></label></p>
            <p><label>نامک <input name="slug" dir="ltr" required maxlength="100" pattern="[a-z0-9]+(-[a-z0-9]+)*"></label></p>
            <p><label>نام طراح <input name="designer_name" maxlength="190"></label></p>
            <p><label>دسته‌بندی <input name="subject" maxlength="100"></label></p>
            <p><label>نوع بازی <input name="topic" maxlength="120"></label></p>
            <p><label>معرفی <textarea name="description" required maxlength="2000"></textarea></label></p>
            <p><label>مسیر فایل اجرایی <input name="entry_path" dir="ltr" required placeholder="/game-files/example/index.html"></label></p>
            <p><label>مسیر تصویر کارت <input name="cover_path" dir="ltr" placeholder="/game-files/example/cover.png"></label></p>
            <button class="button button-dark">ثبت و انتشار بازی</button>
        </form>
        <h2>بازی‌های ثبت‌شده</h2>
        <ul>
            <?php foreach ($games as $record): ?>
                <li>
                    <?php if ($record['status'] === 'published'): ?>
                        <a href="<?= e(url('/games/' . $record['slug'])) ?>"><?= e($record['title']) ?></a>
                    <?php else: ?>
                        <?= e($record['title']) ?> (پیش‌نویس)
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>
