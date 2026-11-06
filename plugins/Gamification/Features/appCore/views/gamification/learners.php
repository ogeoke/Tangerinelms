<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
$gmfPoints = \Plugin\Gamification\Services\TerminologyService::current()->xpPlural();

$gmfStats = $learnerSummary;
$gmfStatsLabel = 'Learner summary';
include __DIR__ . '/partials/_stat-cards.php';

// Directory (left) and the selected learner's profile (right), M8a. The
// directory is the tenant's real learners (LearnerDirectoryService):
// search, the level filter and pages run in the database and travel in the
// URL (GET q, level, page). The profile is the selected learner's persisted
// data (data-profile); selecting another learner fetches its profile
// (initLearnersAdmin, GET op=profile). The adjustment dialog's six
// operations are real since M8b: POST to this page (manage permission +
// CSRF), answered with the stored result and the refreshed profile.
$rows = $directory['rows'];
$dq = $directory['query'];
$pageUrl = static function (array $change) use ($dq): string {
    $q = array_merge(['q' => $dq['q'], 'level' => $dq['level'], 'page' => $dq['page'], 'id' => 0], $change);
    $q = array_filter($q, static fn($v, $k) => !($k === 'q' && $v === '') && !(in_array($k, ['level', 'id'], true) && (int)$v === 0) && !($k === 'page' && (int)$v === 1), ARRAY_FILTER_USE_BOTH);
    return gmf_query_url('adm/gamification/learners', $q);
};
$selectedId = $profile['id'] ?? 0;
?>
<?php if ($learnerNotFound): ?>
    <?php gmf_callout('warning', 'Learner not found', 'That learner is not part of this organisation, or no longer exists.'); ?>
<?php endif; ?>
<div class="gmf-learners-admin">
    <section class="gmf-card gmf-learner-directory" aria-labelledby="gmf-learners-title">
        <div class="gmf-card__header">
            <div>
                <h3 id="gmf-learners-title">Learners</h3>
                <p>Select a learner to view their profile, progress and transactions.</p>
            </div>
        </div>
        <form class="gmf-learner-directory__filters" method="get" action="index.php" role="search" data-gmf-learners-filters>
            <input type="hidden" name="r" value="adm/gamification/learners">
            <label class="gmf-search-field">
                <i data-lucide="search" aria-hidden="true"></i>
                <input type="search" id="gmf-learners-search" name="q" value="<?= gmf_e($dq['q']) ?>" placeholder="Search learners&hellip;" aria-label="Search learners" autocomplete="off" maxlength="100">
            </label>
            <select id="gmf-learners-level" name="level" class="gmf-manage-card__filter" aria-label="Filter by level">
                <option value="">All levels</option>
                <?php foreach ($levels as $level): ?><option value="<?= (int)$level['id'] ?>"<?= $level['id'] === $dq['level'] ? ' selected' : '' ?>>Level <?= (int)$level['level_number'] ?> &mdash; <?= gmf_e($level['name']) ?></option><?php endforeach; ?>
            </select>
            <button type="submit" class="gmf-sr-only">Search</button>
        </form>
        <div class="gmf-table-wrap" data-gmf-learners-wrap<?= $rows ? '' : ' hidden' ?>>
            <table class="gmf-table gmf-learners-table" data-gmf-learners-table>
                <thead>
                <tr><th scope="col">Learner</th><th scope="col">Level</th><th scope="col"><?= gmf_e($gmfPoints) ?></th><?php if ($showStreaks): ?><th scope="col">Streak</th><?php endif; ?><th scope="col">Last active</th><th scope="col" class="gmf-table__actions-col"><span class="gmf-sr-only">Action</span></th></tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $row): $isSelected = $row['id'] === $selectedId; ?>
                    <tr data-gmf-learner-row="<?= (int)$row['id'] ?>"<?= $isSelected ? ' class="is-selected" aria-current="true"' : '' ?>>
                        <td data-label="Learner">
                            <span class="gmf-learner-cell">
                                <span class="gmf-avatar" aria-hidden="true"><?= gmf_e($row['initials']) ?></span>
                                <span class="gmf-cell-stack"><strong><?= gmf_e($row['name']) ?></strong><span><?= gmf_e($row['status']) ?></span></span>
                            </span>
                        </td>
                        <td data-label="Level" class="gmf-muted-ink"><?= $row['level_summary'] ? 'Lvl ' . (int)$row['level_summary']['number'] : '&mdash;' ?></td>
                        <td data-label="<?= gmf_e($gmfPoints) ?>" class="gmf-muted-ink gmf-learners-table__nowrap"><?= gmf_e($row['xp_label']) ?></td>
                        <?php if ($showStreaks): $st = $row['streak']; ?>
                            <td data-label="Streak" class="gmf-muted-ink gmf-learners-table__nowrap">
                                <?php if ($st === null || !$st['tracked']): ?>
                                    <span class="gmf-cell-stack"><span>No streak yet</span></span>
                                <?php else: ?>
                                    <span class="gmf-cell-stack"><strong><?= (int)$st['current'] ?> <?= $st['current'] === 1 ? 'day' : 'days' ?><?php if ($st['at_risk']): ?> <span class="gmf-chip gmf-learners-risk">At risk</span><?php endif; ?></strong><span>Longest <?= (int)$st['longest'] ?> &middot; Last <?= gmf_e($st['last_day_label']) ?></span></span>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                        <td data-label="Last active" class="gmf-muted-ink gmf-learners-table__nowrap"><?= gmf_e($row['last_active']) ?></td>
                        <td data-label="Action" class="gmf-table__actions-col"><a class="gmf-btn gmf-btn--ghost gmf-btn--sm" href="<?= gmf_e($pageUrl(['id' => $row['id']])) ?>" data-gmf-learner-view="<?= (int)$row['id'] ?>" aria-label="View <?= gmf_e($row['name']) ?>">View</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (!$rows): ?>
            <div data-gmf-learners-empty>
                <?php if ($dq['q'] !== '' || $dq['level']): ?>
                    <?php gmf_empty_state('user-search', 'No learners found', 'Try a different name or level.'); ?>
                <?php else: ?>
                    <?php gmf_empty_state('users', 'No learners yet', 'Learners of this organisation appear here.'); ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <div class="gmf-table-footer">
            <span class="gmf-table-footer__count" data-gmf-learners-count aria-live="polite"><?= $directory['total'] ? 'Showing ' . number_format($directory['from']) . '&ndash;' . number_format($directory['to']) . ' of ' . number_format($directory['total']) . ($directory['total'] === 1 ? ' learner' : ' learners') : 'Showing 0 of 0 learners' ?></span>
            <?php if ($directory['pages'] > 1):
                [$page, $pages] = [$directory['page'], $directory['pages']];
                $window = array_unique(array_filter([1, $page - 1, $page, $page + 1, $pages], static fn($p) => $p >= 1 && $p <= $pages));
                sort($window); ?>
                <nav class="gmf-pagination gmf-pagination--compact" aria-label="Learners pagination" data-gmf-learners-pager>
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

    <?php if ($profile): ?>
    <section class="gmf-card gmf-learner-profile" data-gmf-learner-profile aria-labelledby="gmf-lp-name"
             data-profile="<?= gmf_e(json_encode($profile)) ?>" data-profile-endpoint="index.php?r=adm/gamification/learners&amp;op=profile"
             data-gmf-catalog-endpoint="index.php?r=adm/gamification/learners" data-gmf-csrf="<?= gmf_e($csrfToken) ?>">
        <header class="gmf-learner-profile__head">
            <span class="gmf-avatar gmf-avatar--lg" data-lp="initials" aria-hidden="true"></span>
            <div class="gmf-learner-profile__who">
                <h3 id="gmf-lp-name" data-lp="name"></h3>
                <p><a data-lp="email" href="#"></a></p>
            </div>
            <span class="gmf-chip gmf-chip--dot gmf-chip--status-active" data-lp="status"></span>
        </header>

        <?php $lpTabs = ['overview' => 'Overview', 'badges' => 'Badges', 'achievements' => 'Achievements', 'challenges' => 'Challenges', 'quizzes' => 'Quizzes', 'activity' => 'Activity / Transactions']; ?>
        <div class="gmf-learner-tabs" role="tablist" aria-label="Learner profile sections">
            <?php foreach ($lpTabs as $key => $label): ?>
                <button type="button" role="tab" id="gmf-lp-tab-<?= $key ?>" aria-controls="gmf-lp-panel-<?= $key ?>" aria-selected="<?= $key === 'overview' ? 'true' : 'false' ?>" tabindex="<?= $key === 'overview' ? '0' : '-1' ?>" data-gmf-lp-tab="<?= $key ?>"<?= $key === 'overview' ? ' class="is-active"' : '' ?>><?= gmf_e($label) ?></button>
            <?php endforeach; ?>
        </div>

        <div class="gmf-learner-profile__panels">
            <div role="tabpanel" id="gmf-lp-panel-overview" aria-labelledby="gmf-lp-tab-overview" data-gmf-lp-panel="overview">
                <div class="gmf-lp-stats">
                    <div class="gmf-lp-stat">
                        <span class="gmf-lp-stat__icon gmf-pastel-blue" aria-hidden="true"><i data-lucide="star"></i></span>
                        <div><strong data-lp="level-title"></strong><span data-lp="level-name"></span></div>
                        <div class="gmf-lp-stat__foot">
                            <span class="gmf-poll-bars__track"><span class="gmf-poll-bars__fill" data-lp-bar="level-mini"></span></span>
                            <small data-lp="level-xp"></small>
                        </div>
                    </div>
                    <?php if ($showStreaks): ?>
                    <div class="gmf-lp-stat">
                        <span class="gmf-lp-stat__icon gmf-pastel-orange" aria-hidden="true"><i data-lucide="flame"></i></span>
                        <div><strong data-lp="streak">&mdash;</strong><span>Current streak</span><small data-lp="longest"></small></div>
                    </div>
                    <?php endif; ?>
                    <div class="gmf-lp-stat">
                        <span class="gmf-lp-stat__icon gmf-pastel-green" aria-hidden="true"><i data-lucide="chart-no-axes-column-increasing"></i></span>
                        <div><strong data-lp="badges-earned"></strong><span>Badges earned</span><small data-lp="badges-progress"></small></div>
                    </div>
                    <div class="gmf-lp-stat">
                        <span class="gmf-lp-stat__icon gmf-pastel-purple" aria-hidden="true"><i data-lucide="trophy"></i></span>
                        <div><strong data-lp="achievements-earned"></strong><span>Achievements</span><small data-lp="achievements-progress"></small></div>
                    </div>
                </div>

                <div class="gmf-lp-section">
                    <div class="gmf-lp-section__head"><h4>Level progress</h4><span data-lp="level-xp-long"></span></div>
                    <span class="gmf-poll-bars__track gmf-lp-level-bar"><span class="gmf-poll-bars__fill" data-lp-bar="level"></span></span>
                    <div class="gmf-lp-section__foot"><span data-lp="level-label"></span><span data-lp="level-next"></span></div>
                </div>

                <div class="gmf-lp-section">
                    <div class="gmf-lp-section__head"><h4>Badges</h4><button type="button" class="gmf-lp-link" data-gmf-lp-goto="badges" data-lp="badges-link"></button></div>
                    <ul class="gmf-lp-badges" data-lp-list="badges"></ul>
                </div>

                <div class="gmf-lp-section">
                    <div class="gmf-lp-section__head"><h4>Achievement Progress</h4><button type="button" class="gmf-lp-link" data-gmf-lp-goto="achievements" data-lp="achievements-link"></button></div>
                    <ul class="gmf-lp-progress" data-lp-list="achievements-short"></ul>
                </div>

                <div class="gmf-lp-section">
                    <div class="gmf-lp-section__head"><h4>Recent <?= gmf_e($gmfPoints) ?> Transactions</h4><button type="button" class="gmf-lp-link" data-gmf-lp-goto="activity">View all</button></div>
                    <div class="gmf-table-wrap">
                        <table class="gmf-table gmf-lp-table">
                            <thead><tr><th scope="col">Reward</th><th scope="col">Source</th><th scope="col">Date</th></tr></thead>
                            <tbody data-lp-list="transactions-short"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div role="tabpanel" id="gmf-lp-panel-badges" aria-labelledby="gmf-lp-tab-badges" data-gmf-lp-panel="badges" hidden>
                <p class="gmf-lp-panel-intro" data-lp="badges-summary"></p>
                <ul class="gmf-lp-badges" data-lp-list="badges"></ul>
            </div>
            <div role="tabpanel" id="gmf-lp-panel-achievements" aria-labelledby="gmf-lp-tab-achievements" data-gmf-lp-panel="achievements" hidden>
                <p class="gmf-lp-panel-intro" data-lp="achievements-summary"></p>
                <ul class="gmf-lp-progress" data-lp-list="achievements"></ul>
            </div>
            <div role="tabpanel" id="gmf-lp-panel-challenges" aria-labelledby="gmf-lp-tab-challenges" data-gmf-lp-panel="challenges" hidden>
                <div class="gmf-table-wrap" data-lp-has="challenges">
                    <table class="gmf-table gmf-lp-table">
                        <thead><tr><th scope="col">Challenge</th><th scope="col">Progress</th><th scope="col">Status</th><th scope="col">Date</th></tr></thead>
                        <tbody data-lp-list="challenges"></tbody>
                    </table>
                </div>
                <div data-lp-none="challenges"><?php gmf_empty_state('flag', 'No challenge history yet', 'Challenges this learner joins appear here.'); ?></div>
            </div>
            <div role="tabpanel" id="gmf-lp-panel-quizzes" aria-labelledby="gmf-lp-tab-quizzes" data-gmf-lp-panel="quizzes" hidden>
                <div class="gmf-table-wrap" data-lp-has="quizzes">
                    <table class="gmf-table gmf-lp-table">
                        <thead><tr><th scope="col">Quiz</th><th scope="col">Attempts</th><th scope="col">Best score</th><th scope="col">Status</th><th scope="col">Last attempt</th></tr></thead>
                        <tbody data-lp-list="quizzes"></tbody>
                    </table>
                </div>
                <div data-lp-none="quizzes"><?php gmf_empty_state('list-checks', 'No quiz attempts yet', 'Gamification quizzes this learner completes appear here.'); ?></div>
            </div>
            <div role="tabpanel" id="gmf-lp-panel-activity" aria-labelledby="gmf-lp-tab-activity" data-gmf-lp-panel="activity" hidden>
                <p class="gmf-lp-panel-intro" data-lp="transactions-summary"></p>
                <div class="gmf-table-wrap">
                    <table class="gmf-table gmf-lp-table">
                        <thead><tr><th scope="col">Reward</th><th scope="col">Source</th><th scope="col">Date</th></tr></thead>
                        <tbody data-lp-list="transactions"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="gmf-lp-actions" role="group" aria-label="Manual adjustments">
            <button type="button" class="gmf-btn gmf-btn--sm" data-gmf-lp-action="award_xp"><i data-lucide="plus" aria-hidden="true"></i> Award <?= gmf_e($gmfPoints) ?></button>
            <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm" data-gmf-lp-action="deduct_xp"><i data-lucide="circle-minus" aria-hidden="true"></i> Deduct <?= gmf_e($gmfPoints) ?></button>
            <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm" data-gmf-lp-action="award_badge"><i data-lucide="award" aria-hidden="true"></i> Award Badge</button>
            <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm" data-gmf-lp-action="revoke_badge"><i data-lucide="ban" aria-hidden="true"></i> Revoke Badge</button>
            <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm" data-gmf-lp-action="award_achievement"><i data-lucide="trophy" aria-hidden="true"></i> Award Achievement</button>
            <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm" data-gmf-lp-action="revoke_achievement"><i data-lucide="circle-x" aria-hidden="true"></i> Revoke Achievement</button>
        </div>
    </section>
    <?php endif; ?>
</div>

<?php
// One manual-adjustment dialog for all six actions (initLearnersAdmin sets
// the title, field and confirm button). Static: the backdrop and Escape
// don't close it; removals show a warning and a red confirm button.
gmf_modal_open('gmf-modal-learner-adjust', 'Award ' . $gmfPoints, 'A reason is required for every manual adjustment.', '', 'gmf-modal--learner-adjust', ['static' => true]);
?>
<form class="gmf-learner-adjust" data-gmf-learner-adjust novalidate
      data-badges="<?= gmf_e(json_encode($badgeOptions)) ?>"
      data-achievements="<?= gmf_e(json_encode($achievementOptions)) ?>">
    <div data-gmf-adjust-warning hidden>
        <?php gmf_callout('warning', 'This removes something from the learner', 'Check the learner and the reason before confirming.'); ?>
    </div>
    <div class="gmf-field" data-gmf-adjust-amount>
        <label for="gmf-adjust-amount">Amount (<?= gmf_e($gmfPoints) ?>) <span class="gmf-required" aria-hidden="true">*</span></label>
        <input type="number" id="gmf-adjust-amount" name="amount" min="1" step="10" inputmode="numeric" aria-describedby="gmf-adjust-amount-error">
        <p class="gmf-field-error" id="gmf-adjust-amount-error" hidden></p>
    </div>
    <div class="gmf-field" data-gmf-adjust-target>
        <label for="gmf-adjust-target" data-gmf-adjust-target-label>Badge</label>
        <select id="gmf-adjust-target" name="target" aria-describedby="gmf-adjust-target-error"></select>
        <p class="gmf-field-error" id="gmf-adjust-target-error" hidden></p>
    </div>
    <div class="gmf-field">
        <label for="gmf-adjust-reason">Reason <span class="gmf-required" aria-hidden="true">*</span></label>
        <textarea id="gmf-adjust-reason" name="reason" rows="3" maxlength="500" placeholder="Explain why this adjustment is being made" aria-describedby="gmf-adjust-reason-error"></textarea>
        <p class="gmf-field-error" id="gmf-adjust-reason-error" hidden></p>
    </div>
</form>
<?php gmf_modal_close(
    '<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button>'
    . '<button type="button" class="gmf-btn" data-gmf-adjust-confirm>Confirm</button>'
); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
