<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
$gmfTitle = 'Overview';
$gmfSubtitle = 'Gamification health and engagement overview';

// The period control is a real getContentHeader() header action (a button),
// not page-owned content below the header - that helper only renders
// <a>/<button> actions (see _page-open.php), so it's a first-class action
// here, positioned in the header's own action area. Its dropdown menu (the
// <ul id="gmf-period-menu"> below) is plugin-owned markup that
// gamification-charts.js anchors to this button - see the CSS comment
// above ".gmf-period-menu" in gamification.css for why.
$gmfPeriodSelected = '30d';
$gmfActions = [
    [
        'label' => $periods[$gmfPeriodSelected]['label'],
        'url' => '#',
        'type' => 'button',
        'class' => 'forma-button forma-button-v1 dropdown-toggle gmf-period-trigger',
        'icon' => '<i data-lucide="calendar" aria-hidden="true" class="gmf-period-trigger__icon"></i>',
        'attributes' => [
            'type' => 'button',
            'id' => 'gmf-period-trigger',
            'aria-haspopup' => 'true',
            'aria-expanded' => 'false',
            'aria-controls' => 'gmf-period-menu',
        ],
    ],
];

include __DIR__ . '/partials/_page-open.php';

$avatarColors = ['purple', 'blue', 'green', 'amber', 'pink', 'cyan', 'violet'];
$defaultPeriod = $xpChartData['week'];
?>
<ul class="dropdown-menu gmf-period-menu" id="gmf-period-menu" role="menu" aria-label="Select period">
    <?php foreach ($periods as $key => $period): ?>
        <li role="none">
            <button type="button" class="dropdown-item gmf-period-menu__item w-p100 <?= $key === $gmfPeriodSelected ? ' is-selected' : '' ?>" role="menuitemradio" aria-checked="<?= $key === $gmfPeriodSelected ? 'true' : 'false' ?>" data-gmf-period-option="<?= gmf_e($key) ?>">
                <i data-lucide="check" aria-hidden="true" class="gmf-period-menu__check"></i>
                <span><?= gmf_e($period['label']) ?></span>
            </button>
        </li>
    <?php endforeach; ?>
</ul>
<section class="gmf-kpi-grid" aria-label="Gamification summary">
    <?php foreach ($kpis as $kpi): ?>
        <div class="gmf-kpi-card">
            <span class="gmf-kpi-card__icon gmf-pastel-<?= gmf_e($kpi['color']) ?>"><i data-lucide="<?= gmf_e($kpi['icon']) ?>" aria-hidden="true"></i></span>
            <div class="gmf-kpi-card__body">
                <div class="gmf-kpi-card__label"><?= gmf_e($kpi['label']) ?></div>
                <?php if (isset($kpi['values'])): // real per-period data (M5), never scaled ?>
                    <?php $trend = $kpi['trend']; ?>
                    <div class="gmf-kpi-card__value" data-gmf-kpi-real="<?= gmf_e(json_encode(['values' => $kpi['values'], 'trends' => $kpi['trends'], 'note' => $kpi['note'] ?? null])) ?>"><?= number_format($kpi['value']) ?></div>
                    <div class="gmf-kpi-card__trend">
                        <strong data-gmf-kpi-real-trend class="<?= $trend !== null && $trend < 0 ? 'is-down' : '' ?>"<?= $trend === null ? ' hidden' : '' ?>><i data-lucide="<?= $trend !== null && $trend < 0 ? 'arrow-down' : 'arrow-up' ?>" aria-hidden="true"></i><span><?= $trend === null ? '' : abs($trend) ?></span>%</strong>
                        <span data-gmf-context><?= gmf_e($trend === null ? ($kpi['note'] ?? 'No earlier activity to compare') : $kpi['context']) ?></span>
                    </div>
                <?php elseif (!empty($kpi['untracked'])): // no agreed definition yet: never a fabricated number ?>
                    <div class="gmf-kpi-card__value">&mdash;</div>
                    <div class="gmf-kpi-card__trend"><span><?= gmf_e($kpi['untracked']) ?></span></div>
                <?php else: ?>
                <div class="gmf-kpi-card__value" data-gmf-kpi-value="<?= gmf_e((string)$kpi['value']) ?>" data-gmf-kpi-type="<?= gmf_e($kpi['value_type']) ?>"><?= $kpi['value_type'] === 'percent' ? (int)$kpi['value'] . '%' : number_format($kpi['value']) ?></div>
                <div class="gmf-kpi-card__trend">
                    <strong><i data-lucide="arrow-up" aria-hidden="true"></i><span data-gmf-kpi-trend="<?= (int)$kpi['trend'] ?>"><?= (int)$kpi['trend'] ?></span>%</strong>
                    <span data-gmf-context><?= gmf_e($kpi['context']) ?></span>
                </div>
                <?php endif; ?>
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
            <?php if ($analytics['most_triggered_rules']): ?>
            <div>
                <?php foreach ($analytics['most_triggered_rules'] as $rule): ?>
                    <div class="gmf-rule-list-row"><span><?= gmf_e($rule['name']) ?></span><strong><?= number_format($rule['count']) ?></strong></div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
                <p class="gmf-muted">No rule has been triggered yet.</p>
            <?php endif; ?>
            <hr class="gmf-panel-divider">
            <div class="gmf-card__header" style="margin-bottom:12px;"><div><h3>Most earned badges</h3></div><a class="gmf-card__link" href="index.php?r=adm/gamification/badges">View all &rarr;</a></div>
            <?php if ($mostEarnedBadges): ?>
                <div class="gmf-chip-row">
                    <?php foreach ($mostEarnedBadges as $badge): ?>
                        <span class="gmf-badge-chip gmf-pastel-<?= gmf_e($badge['color']) ?>"><span class="gmf-badge-chip__icon"><i data-lucide="<?= gmf_e($badge['icon']) ?>" aria-hidden="true"></i></span><?= gmf_e($badge['name']) ?></span>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="gmf-muted">No badges have been awarded yet.</p>
            <?php endif; ?>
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
                    <?php if (!$recentActivity): ?>
                        <tr><td colspan="5" class="gmf-muted-ink">No gamification activity yet.</td></tr>
                    <?php endif; ?>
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
                    <thead><tr><th>#</th><th>Learner</th><th>Level</th><th><?= gmf_e(\Plugin\Gamification\Services\TerminologyService::current()->xpPlural()) ?></th></tr></thead>
                    <tbody>
                    <?php if (!$leaderboard): ?>
                        <tr><td colspan="4" class="gmf-muted-ink">No rankings yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($leaderboard as $i => $row): ?>
                        <tr>
                            <td data-label="#"><span class="gmf-rank gmf-rank--<?= (int)$row['rank'] ?>"><?= (int)$row['rank'] ?></span></td>
                            <td data-label="Learner"><span class="gmf-avatar gmf-pastel-<?= gmf_e($avatarColors[$i % count($avatarColors)]) ?>"><?= gmf_e($row['initials']) ?></span> <?= gmf_e($row['name']) ?></td>
                            <td data-label="Level"><?php if ($row['level']['number']): ?>Lvl <?= (int)$row['level']['number'] ?> &mdash; <?= gmf_e($row['level']['name']) ?><?php else: ?>&mdash;<?php endif; ?></td>
                            <td data-label="<?= gmf_e(\Plugin\Gamification\Services\TerminologyService::current()->xpPlural()) ?>"><span class="gmf-xp-pill"><?= gmf_e(\Plugin\Gamification\Services\TerminologyService::current()->formatXp((int)$row['xp'])) ?></span></td>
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
