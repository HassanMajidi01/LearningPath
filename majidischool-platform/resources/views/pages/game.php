<?php
use Majidi\Core\Auth;
use Majidi\Domain\Games\GameRuntime;
use Majidi\Domain\Games\LearningCatalog;

$collection = LearningCatalog::collection($game);
$exercises = LearningCatalog::exercises($game);
$selected = $_GET['exercise'] ?? '';
if (!is_string($selected) || (!isset($exercises[$selected]['path']) && !isset($exercises[$selected]['url']))) {
    $selected = '';
}
$entry = $exercises[$selected]['path'] ?? null;
$external = $exercises[$selected]['url'] ?? null;
$runtime = $external ? null : GameRuntime::url($game, false, $entry);
$auto = $collection !== null;
$source = $auto ? $runtime : null;
$dynamic = !empty($game['learning_exercises']);
$key = $selected ?: ($collection === null && !$dynamic ? 'game' : '');
$cover = (string) ($game['cover_path'] ?? '');
$collectionLanding = $auto && !$selected;
?>
<?php if (!$collectionLanding): ?>
<section class="page-hero"><div class="shell">
    <a href="<?= e(url('/games')) ?>">بازگشت به بازی‌های آموزشی</a>
    <?php if ($selected): ?><a href="<?= e(url('/games/' . $game['slug'])) ?>">بازگشت به مجموعه</a><?php endif; ?>
    <span class="eyebrow"><?= e($game['subject'] ?? 'بازی آموزشی') ?></span>
    <h1><?= e($selected ? $exercises[$selected]['title'] : $game['title']) ?></h1>
    <?php if ($cover): ?><img src="<?= e(url(str_starts_with($cover, 'game-files/') ? '/' . $cover : '/uploads/' . $cover)) ?>" alt="<?= e($game['cover_alt'] ?? $game['title']) ?>" width="192"><?php endif; ?>
    <p><?= e($game['description']) ?></p>
    <?php if (!empty($game['designer_name'])): ?><p>طراح: <?= e($game['designer_name']) ?></p><?php endif; ?>
    <?php if (!empty($game['topic'])): ?><p><?= e($game['topic']) ?></p><?php endif; ?>
    <?php if ($game['slug'] === 'age-of-persia'): ?><p>در گوشی، برای شروع دستگاه را افقی کنید.</p><?php endif; ?>
</div></section>
<?php endif; ?>
<section class="game-shell"
    data-learning-player
    data-collection="<?= e($collection) ?>"
    data-game-url="<?= e(url('/games/' . $game['slug'])) ?>"
    data-exercise="<?= e($key) ?>"
    <?= $dynamic ? 'data-dynamic-exercises' : '' ?>
    data-exercises="<?= e(json_encode(array_keys($exercises), JSON_THROW_ON_ERROR)) ?>"
    <?php if (Auth::user()): ?>data-event-url="<?= e(url('/games/' . $game['id'] . '/learning')) ?>" data-csrf="<?= e(\Majidi\Core\Security::csrfToken()) ?>"<?php endif; ?>>
    <div class="game-toolbar">
        <?php if ($collectionLanding): ?>
            <a href="<?= e(url('/games')) ?>">بازگشت به بانک تمرینات</a>
        <?php endif; ?>
        <?php if ($external): ?><a class="button button-dark" href="<?= e($external) ?>" target="_blank" rel="noopener noreferrer" data-external-exercise>شروع در سایت بازی</a><?php endif; ?>
        <?php if (!$auto): ?><button class="button button-dark" type="button" data-play-game>شروع بازی</button><?php endif; ?>
        <div class="game-learning-tools">
            <button class="button button-outline" type="button" data-restart-game hidden>تلاش تازه</button>
            <span data-learning-status role="status"></span>
        </div>
        <?php if ($collectionLanding): ?><strong><?= e($game['title']) ?></strong><?php endif; ?>
    </div>
    <iframe data-game-frame data-source="<?= e($runtime) ?>" <?= $source ? 'src="' . e($source) . '"' : 'hidden' ?>
        sandbox="allow-scripts<?= empty($game['package_key']) ? ' allow-popups allow-popups-to-escape-sandbox allow-modals' : '' ?>"
        referrerpolicy="no-referrer" allow="fullscreen" allowfullscreen title="<?= e($game['title']) ?>"></iframe>
</section>
<?php if ($collection === 'bank-tamrin-hamkaran' && !$selected): ?>
    <details class="shell" data-bank-links>
        <summary>فهرست لینک‌های تمرین</summary>
        <ul>
            <?php foreach ($exercises as $exerciseKey => $exercise): ?>
                <li><a href="<?= e(url('/games/' . $game['slug'] . '?exercise=' . rawurlencode($exerciseKey))) ?>"><?= e($exercise['title']) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </details>
<?php endif; ?>
<script src="<?= e(url('/assets/learning-player.js?v=2')) ?>" defer></script>
