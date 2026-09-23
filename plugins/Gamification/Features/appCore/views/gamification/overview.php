<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
$gmfTitle = 'Overview';
$gmfSubtitle = 'Gamification health and engagement overview';

// The period select is page-owned content, not a getContentHeader() action
// (that helper only renders <a>/<button> actions — see _page-open.php) so
// it's built here and rendered just below the native header.
$gmfPeriodOptions = array_combine(array_keys($periods), array_column($periods, 'label'));
$gmfPeriodSelected = '30d';
$gmfFilterHtml = '<label class="gmf-date-filter" for="gmf-page-period">'
    . '<i data-lucide="calendar" aria-hidden="true"></i>'
    . '<select id="gmf-page-period">';
foreach ($gmfPeriodOptions as $key => $label) {
    $gmfFilterHtml .= '<option value="' . gmf_e($key) . '"' . ($key === $gmfPeriodSelected ? ' selected' : '') . '>' . gmf_e($label) . '</option>';
}
$gmfFilterHtml .= '</select></label>';

include __DIR__ . '/partials/_page-open.php';

$avatarColors = ['purple', 'blue', 'green', 'amber', 'pink', 'cyan', 'violet'];
$defaultPeriod = $xpChartData['week'];
?>
<section class="gmf-kpi-grid" aria-label="Gamification summary">
    <?php foreach ($kpis as $kpi): ?>
        <div class="gmf-kpi-card">
            <span class="gmf-kpi-card__icon gmf-pastel-<?= gmf_e($kpi['color']) ?>"><i data-lucide="<?= gmf_e($kpi['icon']) ?>" aria-hidden="true"></i></span>
            <div class="gmf-kpi-card__body">
                <div class="gmf-kpi-card__label"><?= gmf_e($kpi['label']) ?></div>
                <div class="gmf-kpi-card__value" data-gmf-kpi-value="<?= gmf_e((string)$kpi['value']) ?>" data-gmf-kpi-type="<?= gmf_e($kpi['value_type']) ?>"><?= $kpi['value_type'] === 'percent' ? (int)$kpi['value'] . '%' : number_format($kpi['value']) ?></div>
                <div class="gmf-kpi-card__trend">
                    <strong><i data-lucide="arrow-up" aria-hidden="true"></i><span data-gmf-kpi-trend="<?= (int)$kpi['trend'] ?>"><?= (int)$kpi['trend'] ?></span>%</strong>
                    <span data-gmf-context><?= gmf_e($kpi['context']) ?></span>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</section>

<div class="row">
    <div class="col-lg-8 mb-4 d-flex flex-column">
        <section class="gmf-card h-p100">
            <div class="gmf-chart-card__head">
                <div><h3 data-gmf-chart-title><?= gmf_e($defaultPeriod['title']) ?></h3><p data-gmf-chart-subtitle><?= gmf_e($defaultPeriod['unit_label']) ?></p></div>
                <label class="gmf-select-wrap">
                    <span class="gmf-sr-only">Chart period</span>
                    <i data-lucide="calendar" aria-hidden="true" class="gmf-select-wrap__icon"></i>
                    <select id="gmf-chart-period" class="gmf-pill-select">
                        <?php foreach ($xpChartData as $key => $period): ?>
                            <option value="<?= gmf_e($key) ?>" <?= $key === 'week' ? 'selected' : '' ?>><?= gmf_e($period['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <div class="gmf-chart-container">
                <canvas id="gmf-xp-chart-canvas" role="img" aria-label="<?= gmf_e($defaultPeriod['title']) ?>: bar chart, <?= gmf_e(strtolower($defaultPeriod['unit_label'])) ?>"></canvas>
            </div>
            <p class="gmf-sr-only" data-gmf-chart-summary aria-live="polite"></p>
            <script type="application/json" id="gmf-xp-chart-data"><?= json_encode($xpChartData) ?></script>
        </section>
    </div>

    <div class="col-lg-4 mb-4 d-flex flex-column">
        <section class="gmf-card h-p100">
            <div class="gmf-card__header"><div><h3>Most triggered rules</h3></div><a class="gmf-card__link" href="index.php?r=adm/gamification/rules">View all &rarr;</a></div>
            <div>
                <?php foreach ($analytics['most_triggered_rules'] as $rule): ?>
                    <div class="gmf-rule-list-row"><span><?= gmf_e($rule['name']) ?></span><strong data-gmf-rule-count="<?= (int)$rule['count'] ?>"><?= number_format($rule['count']) ?></strong></div>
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
</div>

<div class="row">
    <div class="col-lg-8 mb-4 d-flex flex-column">
        <section class="gmf-card h-p100">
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
    </div>

    <div class="col-lg-4 mb-4 d-flex flex-column">
        <section class="gmf-card h-p100">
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
                            <td data-label="XP"><span class="gmf-xp-pill" data-gmf-learner-xp="<?= (int)$row['xp'] ?>"><?= number_format($row['xp']) ?> XP</span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
<script type="application/json" id="gmf-page-period-data"><?= json_encode($periods) ?></script>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
