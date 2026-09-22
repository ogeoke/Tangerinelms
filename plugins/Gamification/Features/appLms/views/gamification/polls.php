<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
$gmfTitle = 'Polls'; $gmfSubtitle = 'Share your opinion and earn XP.';
include __DIR__ . '/partials/_page-open.php';
$active = array_values(array_filter($polls, static fn($p) => $p['status'] === 'Active'));
?>
<?php if ($active): ?>
<div class="gmf-grid gmf-grid--2">
    <?php foreach ($active as $poll): $total = array_sum(array_column($poll['options'], 'votes')); ?>
        <div class="gmf-poll-card" data-gmf-poll data-voted="<?= $poll['voted'] ? '1' : '0' ?>" data-xp-reward="<?= (int)$poll['xp_reward'] ?>">
            <div style="display:flex;justify-content:space-between;gap:8px;">
                <p class="gmf-poll-card__question"><?= gmf_e($poll['question']) ?></p>
                <span class="gmf-xp-pill">+<?= (int)$poll['xp_reward'] ?> XP</span>
            </div>
            <?php if ($poll['description']): ?><p class="gmf-poll-card__desc"><?= gmf_e($poll['description']) ?></p><?php endif; ?>
            <?php if ($poll['anonymous']): ?><span class="gmf-chip" style="margin-bottom:10px;display:inline-block;">Anonymous</span><?php endif; ?>

            <div data-gmf-poll-voting <?= $poll['voted'] ? 'hidden' : '' ?>>
                <?php foreach ($poll['options'] as $opt): ?>
                    <button type="button" class="gmf-poll-option" data-gmf-poll-option data-votes="<?= (int)$opt['votes'] ?>"><?= gmf_e($opt['label']) ?></button>
                <?php endforeach; ?>
            </div>
            <div data-gmf-poll-results <?= $poll['voted'] ? '' : 'hidden' ?>>
                <?php foreach ($poll['options'] as $opt): $pct = $total ? round(($opt['votes'] / $total) * 100) : 0; ?>
                    <div class="gmf-poll-result"><span class="gmf-poll-result__bar" style="width:<?= $pct ?>%"></span><span class="gmf-poll-result__label"><span><?= gmf_e($opt['label']) ?></span><span><?= $pct ?>%</span></span></div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php else: ?>
    <?php gmf_empty_state('vote', 'No active polls', 'Check back soon for a new poll.'); ?>
<?php endif; ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
