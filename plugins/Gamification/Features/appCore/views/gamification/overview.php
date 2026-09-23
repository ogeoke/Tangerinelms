<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
$gmfTitle = 'Overview';
$gmfSubtitle = 'Gamification health and engagement overview';
$gmfShowDateFilter = true;
$gmfDateFilterLabel = 'Last 30 days';
include __DIR__ . '/partials/_page-open.php';

$avatarColors = ['purple', 'blue', 'green', 'amber', 'pink', 'cyan', 'violet'];
?>
<section class="gmf-kpi-grid" aria-label="Gamification summary">
    <?php foreach ($kpis as $kpi): ?>
        <div class="gmf-kpi-card">
            <span class="gmf-kpi-card__icon gmf-pastel-<?= gmf_e($kpi['color']) ?>"><i data-lucide="<?= gmf_e($kpi['icon']) ?>" aria-hidden="true"></i></span>
            <div class="gmf-kpi-card__body">
                <div class="gmf-kpi-card__label"><?= gmf_e($kpi['label']) ?></div>
                <div class="gmf-kpi-card__value"><?= gmf_e($kpi['value']) ?></div>
                <div class="gmf-kpi-card__trend">
                    <strong><i data-lucide="arrow-up" aria-hidden="true"></i><?= (int)$kpi['trend'] ?>%</strong>
                    <span><?= gmf_e($kpi['context']) ?></span>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</section>

<div class="gmf-split-row">
    <section class="gmf-card">
        <div class="gmf-chart-card__head">
            <div><h3>XP awarded this week</h3><p><?= gmf_e($xpChart['unit_label']) ?></p></div>
            <span class="gmf-chart-filter"><i data-lucide="calendar" aria-hidden="true"></i>This week<i data-lucide="chevron-down" aria-hidden="true" style="width:12px;height:12px;"></i></span>
        </div>
        <div class="gmf-xp-chart">
            <div class="gmf-xp-chart__axis">
                <?php for ($tick = $xpChart['axis_max']; $tick >= 0; $tick -= $xpChart['axis_step']): ?>
                    <span><?= (int)$tick ?></span>
                <?php endfor; ?>
            </div>
            <div class="gmf-xp-chart__plot">
                <?php foreach ($xpChart['days'] as $day): $h = $xpChart['axis_max'] ? max(2, round(($day['value'] / $xpChart['axis_max']) * 100)) : 0; ?>
                    <div class="gmf-xp-bar<?= !empty($day['highlight']) ? ' is-highlight' : '' ?>" <?= !empty($day['tooltip_title']) ? 'tabindex="0"' : '' ?>>
                        <?php if (!empty($day['tooltip_title'])): ?>
                            <span class="gmf-xp-tooltip"><strong><?= gmf_e($day['tooltip_value']) ?></strong><?= gmf_e($day['tooltip_title']) ?></span>
                        <?php endif; ?>
                        <div class="gmf-xp-bar__col" style="height:<?= (int)$h ?>%"></div>
                        <span class="gmf-xp-bar__label"><?= gmf_e($day['label']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="gmf-card">
        <div class="gmf-card__header"><div><h3>Most triggered rules</h3></div><a class="gmf-card__link" href="index.php?r=adm/gamification/rules">View all &rarr;</a></div>
        <div>
            <?php foreach ($analytics['most_triggered_rules'] as $rule): ?>
                <div class="gmf-rule-list-row"><span><?= gmf_e($rule['name']) ?></span><strong><?= number_format($rule['count']) ?></strong></div>
            <?php endforeach; ?>
        </div>
        <hr class="gmf-panel-divider">
        <div class="gmf-card__header" style="margin-bottom:12px;"><div><h3>Most earned badges</h3></div><a class="gmf-card__link" href="index.php?r=adm/gamification/badges">View all &rarr;</a></div>
        <div class="gmf-chip-row">
            <?php foreach ($mostEarnedBadges as $badge): ?>
                <span class="gmf-badge-chip gmf-pastel-<?= gmf_e($badge['color']) ?>"><span class="gmf-badge-chip__icon"><i data-lucide="<?= gmf_e($badge['icon']) ?>" aria-hidden="true"></i></span><?= gmf_e($badge['name']) ?></span>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<div class="gmf-split-row">
    <section class="gmf-card">
        <div class="gmf-card__header"><div><h3>Recent gamification activity</h3></div><a class="gmf-card__link" href="index.php?r=adm/gamification/eventlog">Event log &rarr;</a></div>
        <div class="gmf-table-wrap">
            <table class="gmf-table">
                <thead><tr><th>Event</th><th>Learner</th><th>Context</th><th>Result</th><th>When</th></tr></thead>
                <tbody>
                <?php foreach ($recentActivity as $row): ?>
                    <tr>
                        <td data-label="Event"><span class="gmf-event-chip gmf-pastel-<?= gmf_e($row['event_color']) ?>"><?= gmf_e($row['event']) ?></span></td>
                        <td data-label="Learner"><span class="gmf-avatar gmf-pastel-<?= gmf_e($row['avatar_color']) ?>"><?= gmf_e($row['initials']) ?></span> <?= gmf_e($row['learner']) ?></td>
                        <td data-label="Context"><?= gmf_e($row['context']) ?></td>
                        <td data-label="Result"><span class="gmf-result--<?= gmf_e($row['result_tone']) ?>"><?= gmf_e($row['result']) ?></span></td>
                        <td data-label="When"><?= gmf_e($row['when']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="gmf-card">
        <div class="gmf-card__header"><div><h3>Top learners</h3></div><a class="gmf-card__link" href="index.php?r=adm/gamification/leaderboards">View leaderboard &rarr;</a></div>
        <div class="gmf-table-wrap">
            <table class="gmf-table">
                <thead><tr><th>#</th><th>Learner</th><th>Level</th><th>XP</th></tr></thead>
                <tbody>
                <?php foreach ($leaderboard as $i => $row): ?>
                    <tr>
                        <td data-label="#"><span class="gmf-rank gmf-rank--<?= (int)$row['rank'] ?>"><?= (int)$row['rank'] ?></span></td>
                        <td data-label="Learner"><span class="gmf-avatar gmf-pastel-<?= gmf_e($avatarColors[$i % count($avatarColors)]) ?>"><?= gmf_e($row['initials']) ?></span> <?= gmf_e($row['name']) ?></td>
                        <td data-label="Level">Lvl <?= (int)$row['level']['number'] ?> &mdash; <?= gmf_e($row['level']['name']) ?></td>
                        <td data-label="XP"><span class="gmf-xp-pill"><?= number_format($row['xp']) ?> XP</span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
