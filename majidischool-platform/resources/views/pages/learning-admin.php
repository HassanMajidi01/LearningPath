<section class="section"><div class="shell">
    <a href="<?= e(url('/admin')) ?>">بازگشت به مدیریت</a>
    <h1>گزارش پیشرفت یادگیری</h1>
    <?php $filter = $report['filters']; ?>
    <form class="form-grid" method="get">
        <label>شناسهٔ کاربر <input name="user" type="number" min="1" value="<?= e($filter['user'] ?? '') ?>"></label>
        <label>مجموعه
            <select name="collection">
                <option value="">همه</option>
                <?php foreach (['bank-tamrin-hamkaran' => 'بانک تمرینات طراحان', 'tamrin-farsi-aval' => 'فارسی اول', 'uploaded' => 'مجموعه‌های بارگذاری‌شده'] as $key => $label): ?>
                <option value="<?= e($key) ?>" <?= ($filter['collection'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>بازی <select name="game"><option value="">همه</option>
            <?php foreach ($games as $game): ?><option value="<?= (int) $game['id'] ?>" <?= (int) ($filter['game'] ?? 0) === (int) $game['id'] ? 'selected' : '' ?>><?= e($game['title']) ?></option><?php endforeach; ?>
        </select></label>
        <label>تمرین <select name="exercise"><option value="">همه</option>
            <?php foreach ($games as $game): ?>
                <?php if (!\Majidi\Domain\Games\LearningCatalog::collection($game) && empty($game['learning_exercises'])) continue; ?>
                <optgroup label="<?= e($game['title']) ?>">
                <?php foreach (\Majidi\Domain\Games\LearningCatalog::exercises($game) as $key => $exercise): ?>
                    <option value="<?= e($key) ?>" <?= ($filter['exercise'] ?? '') === $key ? 'selected' : '' ?>><?= e($exercise['title']) ?></option>
                <?php endforeach; ?>
                </optgroup>
            <?php endforeach; ?>
        </select></label>
        <label>از تاریخ <input name="from" type="date" value="<?= e($filter['from'] ?? '') ?>"></label>
        <label>تا تاریخ <input name="to" type="date" value="<?= e($filter['to'] ?? '') ?>"></label>
        <button class="button button-dark">نمایش گزارش</button>
    </form>
    <?php require __DIR__ . '/partials/learning-report.php'; ?>
</div></section>
