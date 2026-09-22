<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
$gmfTitle = 'Activity'; $gmfSubtitle = 'Your full XP and reward history.';
include __DIR__ . '/partials/_page-open.php';
$kinds = ['all' => 'All', 'xp' => 'XP', 'badge' => 'Badges', 'achievement' => 'Achievements', 'level' => 'Levels', 'challenge' => 'Challenges'];
$icon = static fn($kind) => ['xp' => 'zap', 'badge' => 'medal', 'level' => 'crown', 'achievement' => 'trophy', 'challenge' => 'flag'][$kind] ?? 'circle';
?>
<nav class="gmf-subnav" data-gmf-tabs="activity-filter">
    <?php foreach ($kinds as $key => $label): ?><button type="button" class="<?= $key === 'all' ? 'is-active' : '' ?>" data-gmf-tab="<?= gmf_e($key) ?>"><?= gmf_e($label) ?></button><?php endforeach; ?>
</nav>
<?php foreach ($kinds as $key => $label):
    $filtered = $key === 'all' ? $activity : array_values(array_filter($activity, static fn($a) => $a['kind'] === $key)); ?>
    <div data-gmf-tab-panel="activity-filter" data-gmf-panel="<?= gmf_e($key) ?>" class="<?= $key === 'all' ? 'is-active' : '' ?>" <?= $key === 'all' ? '' : 'hidden' ?>>
        <?php if ($filtered): ?>
        <section class="gmf-card">
            <div class="gmf-timeline">
                <?php foreach ($filtered as $item): ?>
                    <div class="gmf-timeline__item">
                        <span class="gmf-timeline__icon"><i data-lucide="<?= gmf_e($icon($item['kind'])) ?>" aria-hidden="true"></i></span>
                        <span class="gmf-timeline__body"><span class="gmf-timeline__title"><?= gmf_e($item['title']) ?></span><span class="gmf-timeline__desc"><?= gmf_e($item['detail']) ?></span></span>
                        <?php if ($item['xp']): ?><span class="gmf-xp-pill">+<?= (int)$item['xp'] ?> XP</span><?php endif; ?>
                        <span class="gmf-timeline__time"><?= gmf_e(date('M j, g:i A', strtotime($item['at']))) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php else: ?>
            <?php gmf_empty_state('list', 'No activity yet', 'Nothing to show for this filter yet.'); ?>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
