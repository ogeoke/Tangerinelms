<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';

// Configuration (left) and the standings preview (right). The switches and
// filters only change the preview client-side (initLeaderboardAdmin in
// gamification-admin.js); Save shows the demo toast - Phase 2, nothing is
// persisted. Data: GamificationMockData::leaderboardStandings()/Config().
$learnerCount = count($standings);
$perPage = (int)$standingsPerPage;
$pointLabel = \Plugin\Gamification\Support\GamificationMockData::terminology()['plural'];
?>
<div class="gmf-leaderboard-admin">
    <section class="gmf-card gmf-lb-config" aria-labelledby="gmf-lb-config-title">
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
                <p>View and manage learner rankings based on the selected configuration.</p>
            </div>
            <div class="gmf-manage-card__tools">
                <label class="gmf-search-field">
                    <i data-lucide="search" aria-hidden="true"></i>
                    <input type="search" id="gmf-lb-search" placeholder="Search learners&hellip;" aria-label="Search learners" autocomplete="off">
                </label>
                <select id="gmf-lb-department" class="gmf-manage-card__filter" aria-label="Filter by department">
                    <option value="">All departments</option>
                    <?php foreach ($departments as $department): ?><option value="<?= gmf_e($department) ?>"><?= gmf_e($department) ?></option><?php endforeach; ?>
                </select>
                <div class="gmf-row-menu-wrap">
                    <button type="button" class="gmf-btn gmf-btn--outline" data-gmf-lb-export aria-haspopup="true" aria-expanded="false"><i data-lucide="download" aria-hidden="true"></i> Export <i data-lucide="chevron-down" class="gmf-lb-export__caret" aria-hidden="true"></i></button>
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

        <div class="gmf-table-wrap" data-gmf-lb-wrap>
            <table class="gmf-table gmf-lb-table<?= $config['show_department'] ? '' : ' is-hide-department' ?><?= $config['anonymize'] ? ' is-anonymized' : '' ?>" data-gmf-lb-table data-per-page="<?= $perPage ?>">
                <thead>
                <tr>
                    <th scope="col" class="gmf-lb-table__rank">Rank</th>
                    <th scope="col">Learner</th>
                    <th scope="col" class="gmf-lb-col-department">Department</th>
                    <th scope="col">Level</th>
                    <th scope="col"><?= gmf_e($pointLabel) ?></th>
                    <th scope="col">Badges</th>
                    <th scope="col">Streak</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($standings as $i => $row): ?>
                    <tr data-gmf-lb-row data-name="<?= gmf_e(mb_strtolower($row['name'])) ?>" data-department="<?= gmf_e($row['department']) ?>"<?= $i >= $perPage ? ' hidden' : '' ?>>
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
                        <td data-label="Streak" class="gmf-muted-ink"><?= (int)$row['streak'] ?> <?= $row['streak'] === 1 ? 'day' : 'days' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div data-gmf-lb-empty hidden>
            <?php gmf_empty_state('search-x', 'No learners found', 'Try a different name or department.'); ?>
        </div>
        <div class="gmf-table-footer">
            <span class="gmf-table-footer__count" data-gmf-lb-count aria-live="polite">Showing 1&ndash;<?= min($perPage, $learnerCount) ?> of <?= $learnerCount ?> learners</span>
            <nav class="gmf-pagination gmf-pagination--compact" aria-label="Standings pagination" data-gmf-lb-pager></nav>
        </div>
    </section>
</div>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
