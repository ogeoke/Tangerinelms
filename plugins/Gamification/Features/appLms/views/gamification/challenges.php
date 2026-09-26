<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
$gmfTitle = 'Challenges'; $gmfSubtitle = 'Individual challenges you can join and complete.';
include __DIR__ . '/partials/_page-open.php';
$tabs = ['Active', 'Upcoming', 'Completed'];
?>
<nav class="gmf-subnav" data-gmf-tabs="challenge-tab">
    <?php foreach ($tabs as $i => $tab): ?><button type="button" class="<?= $i === 0 ? 'is-active' : '' ?>" data-gmf-tab="<?= gmf_e(strtolower($tab)) ?>"><?= gmf_e($tab) ?></button><?php endforeach; ?>
</nav>
<?php foreach ($tabs as $i => $tab):
    $filtered = array_values(array_filter($challenges, static fn($c) => $c['status'] === $tab)); ?>
    <div data-gmf-tab-panel="challenge-tab" data-gmf-panel="<?= gmf_e(strtolower($tab)) ?>" class="<?= $i === 0 ? 'is-active' : '' ?>" <?= $i === 0 ? '' : 'hidden' ?>>
        <?php if ($filtered): ?>
        <div class="gmf-grid gmf-grid--2">
            <?php foreach ($filtered as $c): ?>
                <div class="gmf-challenge-card" id="gmf-challenge-<?= (int)$c['id'] ?>">
                    <div class="gmf-challenge-card__head">
                        <div><div class="gmf-challenge-card__title"><?= gmf_e($c['title']) ?></div><span class="gmf-chip"><?= gmf_e($c['type']) ?></span></div>
                        <span class="gmf-chip <?= gmf_status_class($c['status']) ?>"><?= gmf_e($c['status']) ?></span>
                    </div>
                    <p class="gmf-challenge-card__desc"><?= gmf_e($c['description']) ?></p>
                    <?php if ($tab === 'Upcoming'): ?>
                        <p class="gmf-muted" style="font-size:12.5px;"><i data-lucide="lock" aria-hidden="true" style="width:13px;height:13px;"></i> Opens <?= gmf_e(date('M j, Y', strtotime($c['start_date']))) ?></p>
                    <?php else: ?>
                        <div class="gmf-progress"><div class="gmf-progress__bar" style="width:<?= $c['target'] ? min(100, round(($c['progress'] / $c['target']) * 100)) : 0 ?>%"></div></div>
                        <div class="gmf-progress__label"><span>Your progress: <?= (int)$c['progress'] ?> / <?= (int)$c['target'] ?></span><span><?= number_format($c['participants']) ?> joined</span></div>
                    <?php endif; ?>
                    <?php if ($c['winner']): ?>
                        <div class="gmf-challenge-card__winner"><i data-lucide="crown" aria-hidden="true"></i> Won by <?= gmf_e($c['winner']['name']) ?></div>
                    <?php endif; ?>
                    <div class="gmf-challenge-card__meta">
                        <span><i data-lucide="calendar" aria-hidden="true"></i> Ends <?= gmf_e(date('M j, Y', strtotime($c['end_date']))) ?></span>
                        <span><i data-lucide="zap" aria-hidden="true"></i> +<?= (int)$c['reward_xp'] ?> XP<?= $c['reward_badge'] ? ' + ' . gmf_e($c['reward_badge']) : '' ?></span>
                    </div>
                    <?php if ($tab === 'Active' && !$c['winner']): ?>
                        <div class="gmf-challenge-card__footer"><button type="button" class="gmf-btn gmf-btn--outline gmf-btn--block" data-gmf-join-challenge="<?= gmf_e($c['title']) ?>">Join Challenge</button></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
            <?php gmf_empty_state('flag', 'No ' . strtolower($tab) . ' challenges', 'Check back soon for new challenges.'); ?>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
