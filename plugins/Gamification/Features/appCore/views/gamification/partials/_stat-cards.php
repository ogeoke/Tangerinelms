<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
/**
 * Shared statistics row (four summary cards) for Gamification admin pages
 * (Badges, Achievements, ...). Built on the Overview .gmf-kpi-card with the
 * --summary modifier, so every page's stats look identical.
 *
 * Set before including:
 *   $gmfStats      list of ['value', 'label', 'context', 'icon', 'tone', 'value_first']
 *                  (`tone` = a .gmf-pastel-* colour; value_first=false puts
 *                  the label above the value, e.g. "Level progression / +18%")
 *   $gmfStatsLabel accessible name for the row, e.g. 'Level summary'
 */
?>
<section class="gmf-kpi-grid gmf-stat-cards" aria-label="<?= gmf_e($gmfStatsLabel ?? 'Summary') ?>">
    <?php foreach ($gmfStats as $metric): ?>
        <div class="gmf-kpi-card gmf-kpi-card--summary h-p100">
            <span class="gmf-kpi-card__icon gmf-pastel-<?= gmf_e($metric['tone']) ?>"><i data-lucide="<?= gmf_e($metric['icon']) ?>" aria-hidden="true"></i></span>
            <div class="gmf-kpi-card__body">
                <?php if ($metric['value_first']): ?>
                    <div class="gmf-kpi-card__value"><?= gmf_e($metric['value']) ?></div>
                    <div class="gmf-kpi-card__label"><?= gmf_e($metric['label']) ?></div>
                <?php else: ?>
                    <div class="gmf-kpi-card__label"><?= gmf_e($metric['label']) ?></div>
                    <div class="gmf-kpi-card__value"><?= gmf_e($metric['value']) ?></div>
                <?php endif; ?>
                <div class="gmf-kpi-card__context"><?= gmf_e($metric['context']) ?></div>
            </div>
        </div>
    <?php endforeach; ?>
</section>
