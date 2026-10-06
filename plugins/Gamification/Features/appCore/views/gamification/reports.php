<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');

use Plugin\Gamification\Support\GamificationReportExporter;
use Plugin\Gamification\Support\GamificationReports;

// Reports: the Generate Report form (report type, date range and the
// filters that report accepts) and, once generated, the report preview -
// record count, exports, search, sortable columns and paging. Everything
// is a GET request carrying the report parameters (see
// GamificationReports::query), so the preview, every page / sort / search
// and each export (reportexport) run the very same query server side.
// initReports (gamification-admin.js) only shows the filters for the chosen
// report, the custom date inputs, the Learner lookup (names from the server,
// ?op=learners) and the busy states. Links are built with gmf_query_url().
// Reports still showing sample data (until M9B2) carry the "Preview data"
// marker in the form and on their results.
include __DIR__ . '/partials/_page-open.php';

$p = $params;
$def = $definitions[$p['report']];
$reportUrl = static fn(array $change = []): string => gmf_query_url('adm/gamification/reports', GamificationReports::query($p, $change));
$exportUrl = static fn(string $format): string => gmf_query_url('adm/gamification/reportexport', ['format' => $format] + GamificationReports::query($p, ['page' => null, 'generate' => null]));
$reportsFor = [];
foreach ($definitions as $key => $d) {
    foreach ($d['filters'] as $filter) {
        $reportsFor[$filter][] = $key;
    }
}
$rangeLabel = static function (string $preset) use ($today): string {
    if ($preset === 'custom') {
        return 'Custom range';
    }
    [$from, $to] = GamificationReports::presetRange($preset, $today);
    $f = strtotime($from);
    $t = strtotime($to);
    $range = $from === $to ? date('M j, Y', $f) : (date('Y', $f) === date('Y', $t) ? date('M j', $f) : date('M j, Y', $f)) . ' – ' . date('M j, Y', $t);
    return GamificationReports::DATE_PRESETS[$preset] . ' (' . $range . ')';
};
$icon = static fn(string $name): string => '<span class="gmf-report-field__icon" aria-hidden="true"><i data-lucide="' . gmf_e($name) . '"></i></span>';
?>
<section class="gmf-card gmf-report-card" aria-labelledby="gmf-report-form-title">
    <div class="gmf-report-card__head">
        <span class="gmf-report-card__badge" aria-hidden="true"><i data-lucide="file-text"></i></span>
        <div>
            <h2 id="gmf-report-form-title">Generate Report</h2>
            <p>Select a report type and apply filters to generate your report.</p>
        </div>
    </div>

    <form class="gmf-report-form" method="get" action="index.php" data-gmf-report-form data-definitions="<?= gmf_e(json_encode(array_map(static fn($d) => ['help' => $d['help'], 'preview' => !empty($d['preview'])], $definitions))) ?>">
        <input type="hidden" name="r" value="adm/gamification/reports">
        <input type="hidden" name="generate" value="1">
        <div class="gmf-report-form__grid">
            <div class="gmf-field gmf-report-field">
                <label for="gmf-report-type">Report type <span class="gmf-required" aria-hidden="true">*</span></label>
                <div class="gmf-report-field__control">
                    <?= $icon('file-chart-column') ?>
                    <select id="gmf-report-type" name="report" required aria-describedby="gmf-report-type-help" data-gmf-report-type>
                        <?php foreach ($definitions as $key => $d): ?><option value="<?= gmf_e($key) ?>"<?= $key === $p['report'] ? ' selected' : '' ?>><?= gmf_e($d['label']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <small id="gmf-report-type-help"><span data-gmf-report-preview<?= empty($def['preview']) ? ' hidden' : '' ?>><?= gmf_preview_marker() ?> </span><span data-gmf-report-help><?= gmf_e($def['help']) ?></span></small>
            </div>

            <div class="gmf-field gmf-report-field" data-gmf-report-filter="date" data-reports="<?= gmf_e(implode(' ', $reportsFor['date'])) ?>"<?= in_array('date', $def['filters'], true) ? '' : ' hidden' ?>>
                <label for="gmf-report-range">Date range <span class="gmf-required" aria-hidden="true">*</span></label>
                <div class="gmf-report-field__control">
                    <?= $icon('calendar') ?>
                    <select id="gmf-report-range" name="range" aria-describedby="gmf-report-range-help" data-gmf-report-range>
                        <?php foreach (array_keys(GamificationReports::DATE_PRESETS) as $preset): ?><option value="<?= gmf_e($preset) ?>"<?= $preset === $p['range'] ? ' selected' : '' ?>><?= gmf_e($rangeLabel($preset)) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="gmf-report-range" data-gmf-report-custom<?= $p['range'] === 'custom' ? '' : ' hidden' ?>>
                    <label class="gmf-sr-only" for="gmf-report-from">Start date</label>
                    <input type="date" id="gmf-report-from" name="from" value="<?= gmf_e($p['from']) ?>" aria-label="Start date">
                    <span class="gmf-report-range__dash" aria-hidden="true">–</span>
                    <label class="gmf-sr-only" for="gmf-report-to">End date</label>
                    <input type="date" id="gmf-report-to" name="to" value="<?= gmf_e($p['to']) ?>" aria-label="End date">
                </div>
                <small id="gmf-report-range-help">Select the time period for the report. Both dates are included.</small>
            </div>

            <?php foreach ($fields as $key => [$label, $fieldIcon, $help]):
                $applies = in_array($key, $def['filters'], true);
                $value = $p['filters'][$key] ?? (string)array_key_first($options[$key]); ?>
                <div class="gmf-field gmf-report-field" data-gmf-report-filter="<?= gmf_e($key) ?>" data-reports="<?= gmf_e(implode(' ', $reportsFor[$key] ?? [])) ?>"<?= $applies ? '' : ' hidden' ?>>
                    <label for="gmf-report-<?= gmf_e($key) ?>"><?= gmf_e($label) ?></label>
                    <div class="gmf-report-field__control">
                        <?= $icon($fieldIcon) ?>
                        <?php if ($key === 'learner'): /* a lookup, not a list: learners come from the server a few at a time */ ?>
                            <input type="hidden" name="learner" value="<?= gmf_e($value) ?>" data-gmf-learner-value<?= $applies ? '' : ' disabled' ?>>
                            <input type="text" id="gmf-report-learner" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="gmf-report-learner-list"
                                   aria-describedby="gmf-report-learner-help" autocomplete="off" maxlength="100" placeholder="All learners"
                                   value="<?= gmf_e($learnerName) ?>" data-gmf-learner-lookup data-endpoint="<?= gmf_e(gmf_query_url('adm/gamification/reports', ['op' => 'learners'])) ?>"<?= $applies ? '' : ' disabled' ?>>
                            <ul class="gmf-report-lookup" id="gmf-report-learner-list" role="listbox" aria-label="Matching learners" hidden data-gmf-learner-list></ul>
                        <?php else: ?>
                        <select id="gmf-report-<?= gmf_e($key) ?>" name="<?= gmf_e($key) ?>" aria-describedby="gmf-report-<?= gmf_e($key) ?>-help"<?= $applies ? '' : ' disabled' ?>>
                            <?php foreach ($options[$key] as $optValue => $optLabel): ?><option value="<?= gmf_e((string)$optValue) ?>"<?= (string)$optValue === $value ? ' selected' : '' ?>><?= gmf_e($optLabel) ?></option><?php endforeach; ?>
                        </select>
                        <?php endif; ?>
                    </div>
                    <small id="gmf-report-<?= gmf_e($key) ?>-help"><?= gmf_e($help) ?></small>
                </div>
            <?php endforeach; ?>

            <div class="gmf-report-form__actions">
                <a class="gmf-btn gmf-btn--outline" href="index.php?r=adm/gamification/reports">Reset filters</a>
                <button type="submit" class="gmf-btn" data-gmf-report-submit><i data-lucide="play" aria-hidden="true"></i> <span data-gmf-report-submit-label>Generate Report</span></button>
            </div>
        </div>
    </form>
</section>

<?php if ($params['errors'] !== []): ?>
    <?php gmf_callout('warning', 'Check the report settings', implode(' ', $params['errors'])); ?>
<?php elseif ($error): ?>
    <?php gmf_callout('warning', 'Something went wrong', $error); ?>
<?php endif; ?>

<?php if ($result): $r = $result; $columns = $def['columns']; $noun = $def['noun'][$r['total'] === 1 ? 0 : 1]; ?>
    <section class="gmf-card gmf-report-card gmf-report-results" aria-labelledby="gmf-report-title" data-gmf-report-results>
        <div class="gmf-report-results__head">
            <div class="gmf-report-card__head">
                <span class="gmf-report-card__badge" aria-hidden="true"><i data-lucide="<?= gmf_e($def['icon']) ?>"></i></span>
                <div>
                    <h2 id="gmf-report-title"><?= gmf_e($def['label']) ?><?php if (!empty($r['preview'])): ?> <?= gmf_preview_marker() ?><?php endif; ?></h2>
                    <p><?= gmf_e($def['description']) ?><?php if (!empty($r['preview'])): ?> Sample data until this report is connected to real records.<?php endif; ?></p>
                </div>
            </div>
            <div class="gmf-report-results__tools">
                <span class="gmf-report-count"><?= number_format($r['total']) ?> <?= $r['total'] === 1 ? 'record' : 'records' ?></span>
                <?php foreach (['csv' => ['file-text', 'Export CSV'], 'xlsx' => ['file-spreadsheet', 'Export Excel'], 'pdf' => ['file-text', 'Export PDF']] as $format => [$fIcon, $fLabel]): ?>
                    <a class="gmf-btn gmf-btn--outline gmf-report-export<?= $r['total'] ? '' : ' is-disabled' ?>" href="<?= gmf_e($exportUrl($format)) ?>" data-gmf-report-export="<?= gmf_e($format) ?>"<?= $r['total'] ? '' : ' aria-disabled="true" tabindex="-1"' ?>>
                        <i data-lucide="<?= gmf_e($fIcon) ?>" aria-hidden="true"></i> <span><?= gmf_e($fLabel) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        <p class="gmf-report-results__filters">
            <?php foreach ($r['filters_applied'] as $label => $value): ?><span><strong><?= gmf_e($label) ?>:</strong> <?= gmf_e($value) ?></span><?php endforeach; ?>
            <?php if ($r['total'] > GamificationReports::PDF_ROW_LIMIT): ?><span class="gmf-report-results__limit">PDF export shows the first <?= number_format(GamificationReports::PDF_ROW_LIMIT) ?> records.</span><?php endif; ?>
        </p>

        <form class="gmf-report-search" method="get" action="index.php" role="search">
            <?php foreach (['r' => 'adm/gamification/reports'] + GamificationReports::query($p, ['q' => null, 'page' => null]) as $name => $value): ?>
                <input type="hidden" name="<?= gmf_e($name) ?>" value="<?= gmf_e((string)$value) ?>">
            <?php endforeach; ?>
            <label class="gmf-search-field gmf-report-search__field">
                <i data-lucide="search" aria-hidden="true"></i>
                <input type="search" name="q" value="<?= gmf_e($p['q']) ?>" placeholder="<?= gmf_e($def['search']) ?>" aria-label="<?= gmf_e(rtrim($def['search'], '…')) ?>" maxlength="100">
            </label>
            <button type="submit" class="gmf-sr-only">Search</button>
        </form>

        <?php if ($r['rows']): ?>
            <div class="gmf-report-table-wrap" tabindex="0" role="region" aria-label="Report results">
                <table class="gmf-report-table">
                    <thead>
                    <tr>
                        <?php foreach ($columns as [$key, $label, $type, $sortable]):
                            $active = $p['sort'] === $key;
                            $next = $active && $p['dir'] === 'asc' ? 'desc' : 'asc'; ?>
                            <th scope="col" class="gmf-report-table__<?= gmf_e($type) ?>"<?= $active ? ' aria-sort="' . ($p['dir'] === 'asc' ? 'ascending' : 'descending') . '"' : '' ?>>
                                <?php if ($sortable): ?>
                                    <a href="<?= gmf_e($reportUrl(['sort' => $key, 'dir' => $next, 'page' => null])) ?>" class="gmf-report-sort<?= $active ? ' is-active' : '' ?>"><?= gmf_e($label) ?><i data-lucide="<?= $active ? ($p['dir'] === 'asc' ? 'arrow-up' : 'arrow-down') : 'arrow-up-down' ?>" aria-hidden="true"></i></a>
                                <?php else: ?>
                                    <?= gmf_e($label) ?>
                                <?php endif; ?>
                            </th>
                        <?php endforeach; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($r['rows'] as $row): ?>
                        <tr<?= !empty($row['_aggregate']) && $row['learner_id'] === null && $p['report'] === 'poll_participation' ? ' class="is-aggregate"' : '' ?>>
                            <?php foreach ($columns as $column):
                                [$key, $label, $type] = $column;
                                $text = GamificationReports::cellText($column, $row); ?>
                                <td data-label="<?= gmf_e($label) ?>" class="gmf-report-table__<?= gmf_e($type) ?>">
                                    <?php if ($type === 'learner'): ?>
                                        <span class="gmf-report-learner">
                                            <?php if (($row['initials'] ?? '') !== ''): ?><span class="gmf-avatar" aria-hidden="true"><?= gmf_e($row['initials']) ?></span><?php else: ?><span class="gmf-avatar gmf-avatar--muted" aria-hidden="true"><i data-lucide="eye-off"></i></span><?php endif; ?>
                                            <strong><?= gmf_e($text) ?></strong>
                                        </span>
                                    <?php elseif ($type === 'rank' && ($row[$key] ?? null) !== null): ?>
                                        <span class="gmf-rank gmf-rank--<?= (int)$row[$key] <= 3 ? (int)$row[$key] : 'plain' ?>"><?= (int)$row[$key] ?></span>
                                    <?php elseif ($type === 'untracked'): ?>
                                        <span class="gmf-report-untracked">— Not tracked yet</span>
                                    <?php elseif ($type === 'xp' && isset($row[$key])): ?>
                                        <span class="gmf-report-xp<?= $row[$key] < 0 ? ' is-negative' : '' ?>"><?= gmf_e(($row[$key] < 0 ? '−' : '') . number_format(abs((int)$row[$key]))) ?></span>
                                    <?php elseif ($type === 'status'): ?>
                                        <span class="gmf-chip gmf-report-status gmf-report-status--<?= gmf_e(strtolower(str_replace(' ', '-', $text))) ?>"><?= gmf_e($text) ?></span>
                                    <?php else: ?>
                                        <?= gmf_e($text) ?>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="gmf-table-footer gmf-report-footer">
                <span class="gmf-table-footer__count">Showing <?= number_format($r['from']) ?>&ndash;<?= number_format($r['to']) ?> of <?= number_format($r['total']) ?> <?= gmf_e($noun) ?></span>
                <?php if ($r['pages'] > 1):
                    $window = array_unique(array_filter([1, 2, 3, $r['page'] - 1, $r['page'], $r['page'] + 1, $r['pages']], static fn($n) => $n >= 1 && $n <= $r['pages']));
                    if ($r['page'] <= 3) {
                        $window = array_unique(array_merge($window, array_filter([4, 5], static fn($n) => $n <= $r['pages'])));
                    }
                    sort($window); ?>
                    <nav class="gmf-pagination gmf-pagination--compact" aria-label="Report pages">
                        <?php if ($r['page'] > 1): ?><a href="<?= gmf_e($reportUrl(['page' => $r['page'] - 1])) ?>" aria-label="Previous page"><i data-lucide="chevron-left" aria-hidden="true"></i></a><?php else: ?><span class="is-disabled" aria-hidden="true"><i data-lucide="chevron-left"></i></span><?php endif; ?>
                        <?php $prev = 0; foreach ($window as $n): ?>
                            <?php if ($n - $prev > 1): ?><span class="gmf-pagination__gap" aria-hidden="true">&hellip;</span><?php endif; ?>
                            <a href="<?= gmf_e($reportUrl(['page' => $n])) ?>" class="<?= $n === $r['page'] ? 'is-active' : '' ?>"<?= $n === $r['page'] ? ' aria-current="page"' : '' ?> aria-label="Page <?= $n ?>"><?= $n ?></a>
                        <?php $prev = $n; endforeach; ?>
                        <?php if ($r['page'] < $r['pages']): ?><a href="<?= gmf_e($reportUrl(['page' => $r['page'] + 1])) ?>" aria-label="Next page"><i data-lucide="chevron-right" aria-hidden="true"></i></a><?php else: ?><span class="is-disabled" aria-hidden="true"><i data-lucide="chevron-right"></i></span><?php endif; ?>
                    </nav>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <?php gmf_empty_state('search-x', 'No records found', 'No gamification records match the selected report filters.', '<a class="gmf-btn gmf-btn--outline gmf-btn--sm gmf-report-reset" href="' . gmf_e(gmf_query_url('adm/gamification/reports', ['report' => $p['report'], 'generate' => 1])) . '">Reset filters</a>'); ?>
        <?php endif; ?>

        <details class="gmf-report-notes">
            <summary><i data-lucide="info" aria-hidden="true"></i> How these figures are calculated</summary>
            <dl>
                <?php foreach ($def['notes'] as $term => $text): ?><div><dt><?= gmf_e($term) ?></dt><dd><?= gmf_e($text) ?></dd></div><?php endforeach; ?>
            </dl>
        </details>
    </section>
<?php elseif (!$error && $params['errors'] === []): ?>
    <section class="gmf-card gmf-report-card gmf-report-placeholder">
        <span class="gmf-report-placeholder__icon" aria-hidden="true"><i data-lucide="file-chart-column"></i></span>
        <p>Select your report type and filters, then generate a report.</p>
    </section>
<?php endif; ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
