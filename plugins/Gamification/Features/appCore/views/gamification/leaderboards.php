<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';

// Configuration (left) and the standings (right), M7. The configuration is
// the tenant's real leaderboard settings (the same as Settings ->
// Leaderboard); the switches preview their effect on the table client-side
// and Save stores them (initLeaderboardAdmin, POST op=config). The
// standings are the real board for the default period (LeaderboardService),
// searched and paged in the database: search and pages are GET links.
$standings = $board['standings'];
$pointLabel = \Plugin\Gamification\Support\GamificationMockData::terminology()['plural'];
$pageUrl = static fn(array $change): string => gmf_query_url('adm/gamification/leaderboards', array_filter(array_merge(['q' => $board['search'], 'page' => $board['page']], $change), static fn($v, $k) => !($k === 'q' && $v === '') && !($k === 'page' && (int)$v === 1), ARRAY_FILTER_USE_BOTH));
?>
<div class="gmf-leaderboard-admin">
    <section class="gmf-card gmf-lb-config" aria-labelledby="gmf-lb-config-title" data-gmf-catalog-endpoint="index.php?r=adm/gamification/leaderboards" data-gmf-csrf="<?= gmf_e($csrfToken) ?>">
        <div class="gmf-card__header"><div><h3 id="gmf-lb-config-title">Configuration</h3></div></div>
        <form data-gmf-lb-config novalidate>
            <div class="gmf-toggle-row">
                <div><strong id="gmf-lb-enabled-label">Leaderboards enabled</strong><span id="gmf-lb-enabled-help">Show leaderboards to learners</span></div>
                <label class="gmf-switch"><input type="checkbox" name="enabled" data-gmf-lb="enabled" aria-labelledby="gmf-lb-enabled-label" aria-describedby="gmf-lb-enabled-help"<?= $config['enabled'] ? ' checked' : '' ?>><span class="gmf-switch__track"></span></label>
            </div>
            <div class="gmf-toggle-row">
                <div><strong id="gmf-lb-department-label">Show department column</strong><span id="gmf-lb-department-help">Display department in the leaderboard table</span></div>
                <label class="gmf-switch"><input type="checkbox" name="show_department" data-gmf-lb="show_department" aria-labelledby="gmf-lb-department-label" aria-describedby="gmf-lb-department-help"<?= $config['show_department'] ? ' checked' : '' ?>><span class="gmf-switch__track"></span></label>
            </div>
            <div class="gmf-toggle-row">
                <div><strong id="gmf-lb-anonymize-label">Anonymize learner names</strong><span id="gmf-lb-anonymize-help">Show initials only</span></div>
                <label class="gmf-switch"><input type="checkbox" name="anonymize" data-gmf-lb="anonymize" aria-labelledby="gmf-lb-anonymize-label" aria-describedby="gmf-lb-anonymize-help"<?= $config['anonymize'] ? ' checked' : '' ?>><span class="gmf-switch__track"></span></label>
            </div>
            <div class="gmf-field">
                <label for="gmf-lb-period">Default period</label>
                <div class="gmf-select-icon">
                    <span class="gmf-select-icon__icon" aria-hidden="true"><i data-lucide="calendar-days"></i></span>
                    <select id="gmf-lb-period" name="period">
                        <?php foreach ($config['periods'] as $value => $label): ?><option value="<?= gmf_e($value) ?>"<?= $value === $config['period'] ? ' selected' : '' ?>><?= gmf_e($label) ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="gmf-field">
                <label for="gmf-lb-scope">Default scope</label>
                <div class="gmf-select-icon">
                    <span class="gmf-select-icon__icon" aria-hidden="true"><i data-lucide="globe"></i></span>
                    <select id="gmf-lb-scope" name="scope">
                        <?php foreach ($config['scopes'] as $value => $label): ?><option value="<?= gmf_e($value) ?>"<?= $value === $config['scope'] ? ' selected' : '' ?>><?= gmf_e($label) ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>
            <button type="button" class="gmf-btn gmf-btn--block" data-gmf-lb-save>Save Configuration</button>
        </form>
    </section>

    <section class="gmf-card gmf-manage-card gmf-lb-standings" aria-labelledby="gmf-lb-standings-title">
        <div class="gmf-card__header gmf-manage-card__header">
            <div>
                <h3 id="gmf-lb-standings-title">Leaderboard Standings</h3>
                <p>View and manage learner rankings based on the selected configuration (<?= gmf_e($periodLabel) ?>).</p>
            </div>
            <div class="gmf-manage-card__tools">
                <form method="get" action="index.php" role="search" data-gmf-lb-search-form>
                    <input type="hidden" name="r" value="adm/gamification/leaderboards">
                    <label class="gmf-search-field">
                        <i data-lucide="search" aria-hidden="true"></i>
                        <input type="search" id="gmf-lb-search" name="q" value="<?= gmf_e($board['search']) ?>" placeholder="Search learners&hellip;" aria-label="Search learners" autocomplete="off" maxlength="100">
                    </label>
                </form>
                <div class="gmf-row-menu-wrap">
                    <button type="button" class="gmf-btn gmf-btn--outline" data-gmf-lb-export data-gmf-lb-export-url="<?= gmf_e($exportUrl) ?>" aria-haspopup="true" aria-expanded="false"><i data-lucide="download" aria-hidden="true"></i> Export <i data-lucide="chevron-down" class="gmf-lb-export__caret" aria-hidden="true"></i></button>
                    <ul class="dropdown-menu gmf-row-menu" role="menu" aria-label="Export standings">
                        <li role="none"><button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-lb-export-format="CSV"><i data-lucide="file-text" aria-hidden="true"></i> <span>Export as CSV</span></button></li>
                        <li role="none"><button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-lb-export-format="Excel"><i data-lucide="file-spreadsheet" aria-hidden="true"></i> <span>Export as Excel</span></button></li>
                        <li role="none"><button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-lb-export-format="PDF"><i data-lucide="file-down" aria-hidden="true"></i> <span>Export as PDF</span></button></li>
                    </ul>
                </div>
            </div>
        </div>

        <div data-gmf-lb-disabled-note<?= $config['enabled'] ? ' hidden' : '' ?>>
            <?php gmf_callout('warning', 'Leaderboards are hidden from learners', 'You can still preview the standings here. Turn on "Leaderboards enabled" and save to show them to learners.'); ?>
        </div>

        <div class="gmf-table-wrap" data-gmf-lb-wrap<?= $standings ? '' : ' hidden' ?>>
            <table class="gmf-table gmf-lb-table<?= $config['show_department'] ? '' : ' is-hide-department' ?><?= $config['anonymize'] ? ' is-anonymized' : '' ?>" data-gmf-lb-table>
                <thead>
                <tr>
                    <th scope="col" class="gmf-lb-table__rank">Rank</th>
                    <th scope="col">Learner</th>
                    <th scope="col" class="gmf-lb-col-department">Department</th>
                    <th scope="col">Level</th>
                    <th scope="col"><?= gmf_e($pointLabel) ?></th>
                    <th scope="col">Badges</th>
                    <?php if ($showStreaks): ?><th scope="col">Streak</th><?php endif; ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($standings as $row): ?>
                    <tr data-gmf-lb-row>
                        <td data-label="Rank" class="gmf-lb-table__rank"><span class="gmf-rank<?= $row['rank'] <= 3 ? ' gmf-rank--' . (int)$row['rank'] : ' gmf-rank--plain' ?>"><?= (int)$row['rank'] ?></span></td>
                        <td data-label="Learner">
                            <span class="gmf-lb-learner">
                                <span class="gmf-avatar" aria-hidden="true"><?= gmf_e($row['initials']) ?></span>
                                <span class="gmf-lb-learner__name"><?= gmf_e($row['name']) ?></span>
                                <span class="gmf-lb-learner__anon"><?= gmf_e($row['anonymous']) ?></span>
                            </span>
                        </td>
                        <td data-label="Department" class="gmf-lb-col-department gmf-muted-ink"><?= gmf_e($row['department']) ?></td>
                        <td data-label="Level" class="gmf-muted-ink"><?= (int)$row['level'] ?></td>
                        <td data-label="<?= gmf_e($pointLabel) ?>" class="gmf-lb-table__xp"><?= number_format($row['xp']) ?></td>
                        <td data-label="Badges" class="gmf-muted-ink"><?= (int)$row['badges'] ?></td>
                        <?php if ($showStreaks): ?><td data-label="Streak" class="gmf-muted-ink"><?= (int)$row['streak'] ?> <?= $row['streak'] === 1 ? 'day' : 'days' ?><span class="gmf-sr-only"> current streak</span></td><?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (!$standings): ?>
            <div data-gmf-lb-empty>
                <?php if ($board['search'] !== ''): ?>
                    <?php gmf_empty_state('search-x', 'No learners found', 'Try a different name.'); ?>
                <?php else: ?>
                    <?php gmf_empty_state('trophy', 'No rankings yet', 'Standings appear here once learners start earning ' . $pointLabel . '.'); ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <div class="gmf-table-footer">
            <span class="gmf-table-footer__count" data-gmf-lb-count aria-live="polite"><?= $board['total'] ? 'Showing ' . number_format($board['from']) . '&ndash;' . number_format($board['to']) . ' of ' . number_format($board['total']) . ($board['total'] === 1 ? ' learner' : ' learners') : 'Showing 0 of 0 learners' ?></span>
            <?php if ($board['pages'] > 1):
                [$page, $pages] = [$board['page'], $board['pages']];
                $window = array_unique(array_filter([1, $page - 1, $page, $page + 1, $pages], static fn($p) => $p >= 1 && $p <= $pages));
                sort($window); ?>
                <nav class="gmf-pagination gmf-pagination--compact" aria-label="Standings pagination" data-gmf-lb-pager>
                    <?php if ($page > 1): ?><a href="<?= gmf_e($pageUrl(['page' => $page - 1])) ?>" aria-label="Previous page"><i data-lucide="chevron-left" aria-hidden="true"></i></a><?php else: ?><span class="is-disabled" aria-hidden="true"><i data-lucide="chevron-left"></i></span><?php endif; ?>
                    <?php $prev = 0; foreach ($window as $p): ?>
                        <?php if ($p - $prev > 1): ?><span class="gmf-pagination__gap" aria-hidden="true">&hellip;</span><?php endif; ?>
                        <a href="<?= gmf_e($pageUrl(['page' => $p])) ?>" class="<?= $p === $page ? 'is-active' : '' ?>"<?= $p === $page ? ' aria-current="page"' : '' ?> aria-label="Page <?= $p ?>"><?= $p ?></a>
                    <?php $prev = $p; endforeach; ?>
                    <?php if ($page < $pages): ?><a href="<?= gmf_e($pageUrl(['page' => $page + 1])) ?>" aria-label="Next page"><i data-lucide="chevron-right" aria-hidden="true"></i></a><?php else: ?><span class="is-disabled" aria-hidden="true"><i data-lucide="chevron-right"></i></span><?php endif; ?>
                </nav>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
