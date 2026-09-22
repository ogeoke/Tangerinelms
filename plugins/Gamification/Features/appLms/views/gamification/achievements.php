<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
$gmfTitle = 'Achievements'; $gmfSubtitle = 'Track your progress toward long-term goals.';
include __DIR__ . '/partials/_page-open.php';
$inProgress = array_values(array_filter($achievements, static fn($a) => $a['current'] < $a['target']));
$unlocked = array_values(array_filter($achievements, static fn($a) => $a['current'] >= $a['target']));
?>
<h3 style="margin:0 0 10px;">In Progress</h3>
<?php if ($inProgress): ?>
<div class="gmf-grid gmf-grid--2">
    <?php foreach ($inProgress as $a): $pct = min(100, round(($a['current'] / $a['target']) * 100)); ?>
        <div class="gmf-ach-card">
            <span class="gmf-ach-card__icon"><i data-lucide="<?= gmf_e($a['icon']) ?>" aria-hidden="true"></i></span>
            <div class="gmf-ach-card__body">
                <div class="gmf-ach-card__title"><?= gmf_e($a['name']) ?></div>
                <p class="gmf-ach-card__desc"><?= gmf_e($a['description']) ?></p>
                <div class="gmf-progress gmf-progress--sm"><div class="gmf-progress__bar" style="width:<?= $pct ?>%"></div></div>
                <div class="gmf-ach-card__progress-label"><span><?= (int)$a['current'] ?> / <?= (int)$a['target'] ?></span><span class="gmf-xp-pill">+<?= (int)$a['xp_reward'] ?> XP</span></div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php else: ?>
    <?php gmf_empty_state('flag', 'Nothing in progress', 'Keep learning to make progress toward an achievement.'); ?>
<?php endif; ?>

<h3 style="margin:24px 0 10px;">Unlocked</h3>
<?php if ($unlocked): ?>
<div class="gmf-grid gmf-grid--2">
    <?php foreach ($unlocked as $a): ?>
        <div class="gmf-ach-card" style="background:var(--gmf-success-soft);border-color:transparent;">
            <span class="gmf-ach-card__icon" style="background:#fff;"><i data-lucide="<?= gmf_e($a['icon']) ?>" aria-hidden="true"></i></span>
            <div class="gmf-ach-card__body">
                <div class="gmf-ach-card__title"><?= gmf_e($a['name']) ?> <i data-lucide="check-circle-2" aria-hidden="true" style="width:14px;height:14px;color:var(--gmf-success);"></i></div>
                <p class="gmf-ach-card__desc"><?= gmf_e($a['description']) ?></p>
                <span class="gmf-xp-pill">+<?= (int)$a['xp_reward'] ?> XP earned</span>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php else: ?>
    <?php gmf_empty_state('trophy', 'No achievements unlocked yet', "Here's how to start: complete a course or pass an assessment."); ?>
<?php endif; ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
