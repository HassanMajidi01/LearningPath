<?php
$metric = static fn ($value): string => $value === null ? 'ثبت نشده' : e(is_int($value) || ctype_digit((string) $value) ? fa_num((string) $value) : $value);
$state = static fn (array $attempt): string => $attempt['completed_at'] ? 'تکمیل‌شده'
    : (!$attempt['active_slot'] || time() - strtotime($attempt['last_activity_at']) > 90 ? 'ناتمام' : 'در جریان');
$resultLabel = ['passed' => 'موفق', 'failed' => 'ناموفق', 'finished' => 'پایان‌یافته'];
$activity = static function (array $row): string {
    $exercise = \Majidi\Domain\Games\LearningCatalog::exercises($row)[$row['exercise_key']]['title']
        ?? \Majidi\Domain\Games\LearningCatalog::existingExercise($row['exercise_key'])['title'] ?? $row['exercise_key'];
    return $row['exercise_key'] === 'game' ? $row['title'] : $row['title'] . ' / ' . $exercise;
};
?>
<?php if (!$report['summaries'] && !$report['details']): ?><p>هنوز تلاشی در این گزارش ثبت نشده است.</p><?php endif; ?>
<?php foreach (['summaries' => 'خلاصه به تفکیک فعالیت', 'details' => 'جزئیات تلاش‌ها'] as $key => $heading): ?>
    <?php if (!$report[$key]): continue; endif; ?>
    <h2><?= e($heading) ?></h2>
    <div class="table-wrap"><table>
        <thead><tr><?php if ($report['admin']): ?><th>کاربر</th><?php endif; ?>
            <th>فعالیت</th><?php if ($key === 'summaries'): ?><th>تلاش‌ها</th><th>تکمیل‌شده</th><th>ناتمام</th><?php else: ?><th>شروع</th><?php endif; ?>
            <th>آخرین فعالیت</th><th>وضعیت<?= $key === 'summaries' ? ' آخرین تلاش' : '' ?></th><th>زمان تقریبی</th>
            <th>امتیاز</th><th>درست</th><th>اشتباه</th><th>پیشرفت</th><th>نتیجه</th><th>مرحله یا مأموریت</th>
        </tr></thead>
        <tbody>
        <?php foreach (array_slice($report[$key], 0, 50) as $item): ?>
            <?php $row = $key === 'summaries' ? ($report['latest'][$item['latest_id']] ?? null) : $item;
            if (!$row) continue; ?>
            <tr>
                <?php if ($report['admin']): ?><td><?= e($row['user_name']) ?> (<?= fa_num((int) $row['user_id']) ?>)</td><?php endif; ?>
                <td><?= e($activity($row)) ?></td>
                <?php if ($key === 'summaries'): ?><td><?= fa_num((int) $item['attempts']) ?></td><td><?= fa_num((int) $item['completed']) ?></td><td><?= fa_num((int) $item['incomplete']) ?></td>
                <?php else: ?><td><?= e($row['started_at']) ?></td><?php endif; ?>
                <td><?= e($key === 'summaries' ? $item['latest'] : $row['last_activity_at']) ?></td>
                <td><?= e($state($row)) ?></td><td><?= fa_num((int) $row['activity_seconds']) ?> ثانیه</td>
                <td><?= $metric($row['score']) ?></td><td><?= $metric($row['correct_count']) ?></td><td><?= $metric($row['incorrect_count']) ?></td>
                <td><?= $metric($row['progress']) ?><?= $row['progress'] === null ? '' : '٪' ?></td>
                <td><?= $metric($resultLabel[$row['result_code']] ?? null) ?></td><td><?= $metric($row['milestone']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
<?php endforeach; ?>
<nav aria-label="صفحه‌بندی گزارش">
<?php if ($report['page'] > 1): ?><a href="?<?= e(http_build_query(array_merge($report['filters'], ['page' => $report['page'] - 1]))) ?>">صفحهٔ قبل</a><?php endif; ?>
<?php if (count($report['summaries']) > 50 || count($report['details']) > 50): ?><a href="?<?= e(http_build_query(array_merge($report['filters'], ['page' => $report['page'] + 1]))) ?>">صفحهٔ بعد</a><?php endif; ?>
</nav>
