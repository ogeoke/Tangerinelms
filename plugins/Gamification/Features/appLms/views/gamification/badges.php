<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
$gmfTitle = 'Badges'; $gmfSubtitle = 'Your badge collection.';
include __DIR__ . '/partials/_page-open.php';
$tabs = ['all' => 'All', 'earned' => 'Earned', 'recent' => 'Recently Earned', 'locked' => 'Locked'];
?>
<nav class="gmf-subnav" data-gmf-tabs="badge-filter">
    <?php foreach ($tabs as $key => $label): ?><button type="button" class="<?= $key === 'all' ? 'is-active' : '' ?>" data-gmf-tab="<?= gmf_e($key) ?>"><?= gmf_e($label) ?></button><?php endforeach; ?>
</nav>
<?php
$recentCutoff = strtotime('-14 days');
foreach ($tabs as $key => $label):
    switch ($key) {
        case 'earned': $filtered = array_values(array_filter($badges, static fn($b) => $b['earned'])); break;
        case 'recent': $filtered = array_values(array_filter($badges, static fn($b) => $b['earned'] && strtotime($b['earned_at']) >= $recentCutoff)); break;
        case 'locked': $filtered = array_values(array_filter($badges, static fn($b) => !$b['earned'])); break;
        default: $filtered = $badges;
    }
    ?>
    <div data-gmf-tab-panel="badge-filter" data-gmf-panel="<?= gmf_e($key) ?>" class="<?= $key === 'all' ? 'is-active' : '' ?>" <?= $key === 'all' ? '' : 'hidden' ?>>
        <?php if ($filtered): ?>
        <div class="gmf-grid gmf-grid--4">
            <?php foreach ($filtered as $badge): ?>
                <div class="gmf-badge-card <?= $badge['earned'] ? '' : 'is-locked' ?>">
                    <?php if (!$badge['earned']): ?><span class="gmf-badge-card__lock"><i data-lucide="lock" aria-hidden="true" style="width:16px;height:16px;"></i></span><?php endif; ?>
                    <span class="gmf-badge-card__icon"><i data-lucide="<?= gmf_e($badge['icon']) ?>" aria-hidden="true"></i></span>
                    <div class="gmf-badge-card__name"><?= gmf_e($badge['name']) ?></div>
                    <div class="gmf-badge-card__meta"><span class="gmf-chip <?= gmf_rarity_class($badge['rarity']) ?>"><?= gmf_e($badge['rarity']) ?></span></div>
                    <?php if ($badge['earned']): ?>
                        <p class="gmf-muted" style="font-size:11.5px;">Earned <?= gmf_e(date('M j, Y', strtotime($badge['earned_at']))) ?></p>
                    <?php elseif ($badge['progress']): ?>
                        <div class="gmf-progress gmf-progress--sm"><div class="gmf-progress__bar" style="width:<?= round(($badge['progress']['current'] / max(1, $badge['progress']['target'])) * 100) ?>%"></div></div>
                        <p class="gmf-muted" style="font-size:11.5px;margin-top:4px;"><?= (int)$badge['progress']['current'] ?> / <?= (int)$badge['progress']['target'] ?></p>
                    <?php else: ?>
                        <p class="gmf-muted" style="font-size:11.5px;"><?= gmf_e($badge['criteria']) ?></p>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
            <?php gmf_empty_state('medal', 'No badges here', 'Nothing to show in this filter yet.'); ?>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
