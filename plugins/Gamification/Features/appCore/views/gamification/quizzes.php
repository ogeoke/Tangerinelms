<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');

// "Create Quiz" is a real getContentHeader() header action (same pattern
// as Rules / Polls), wired to the quiz modal via [data-gmf-open-modal].
$gmfActions = [
    [
        'label' => 'Create Quiz',
        'type' => 'button',
        'class' => 'forma-button',
        'icon' => '<i data-lucide="plus" aria-hidden="true"></i>',
        'attributes' => [
            'type' => 'button',
            'data-gmf-open-modal' => 'gmf-modal-quiz',
        ],
    ],
];
// The page title is "Gamification Quizzes" but the trailing crumb stays
// "Quizzes" (the nav tab name), so the breadcrumb is set explicitly.
$gmfBreadcrumbs = [
    ['label' => 'LMS Gamification', 'url' => 'index.php?r=adm/gamification/overview'],
    ['label' => 'Quizzes', 'url' => '#'],
];
include __DIR__ . '/partials/_page-open.php';

$gmfStats = $quizSummary;
$gmfStatsLabel = 'Quiz summary';
include __DIR__ . '/partials/_stat-cards.php';

// Search, filters, sort, paging and row menus are client-side
// (initQuizzesTable in gamification-admin.js) over each row's
// data-gmf-quiz JSON from GamificationMockData::quizCatalog().
$quizCount = count($quizzes);
$perPage = (int)$quizzesPerPage;
?>
<section class="gmf-card gmf-manage-card gmf-quizzes-card" aria-labelledby="gmf-quizzes-title">
    <div class="gmf-card__header gmf-manage-card__header">
        <div>
            <h3 id="gmf-quizzes-title">Quizzes</h3>
            <p>Engagement-focused quizzes with instant feedback and rewards.</p>
        </div>
    </div>
    <div class="gmf-manage-card__tools gmf-list-toolbar">
        <label class="gmf-search-field">
            <i data-lucide="search" aria-hidden="true"></i>
            <input type="search" id="gmf-quizzes-search" placeholder="Search quizzes&hellip;" aria-label="Search quizzes" autocomplete="off">
        </label>
        <select id="gmf-quizzes-status" class="gmf-manage-card__filter" aria-label="Filter by status">
            <option value="">All statuses</option>
            <?php foreach ($quizStatuses as $status): ?><option value="<?= gmf_e($status) ?>"><?= gmf_e($status) ?></option><?php endforeach; ?>
        </select>
        <select id="gmf-quizzes-period" class="gmf-manage-card__filter" aria-label="Filter by period">
            <?php foreach ($quizFilters['periods'] as $value => $label): ?><option value="<?= gmf_e($value) ?>"><?= gmf_e($label) ?></option><?php endforeach; ?>
        </select>
        <div class="gmf-list-toolbar__sort">
            <select id="gmf-quizzes-sort" class="gmf-manage-card__filter" aria-label="Sort quizzes">
                <?php foreach ($quizFilters['sorts'] as $value => $label): ?><option value="<?= gmf_e($value) ?>">Sort by: <?= gmf_e($label) ?></option><?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="gmf-table-wrap" data-gmf-quizzes-wrap>
        <table class="gmf-table gmf-quizzes-table" data-gmf-quizzes-table data-per-page="<?= $perPage ?>" data-today="<?= gmf_e($today) ?>">
            <thead>
            <tr>
                <th scope="col" class="gmf-quizzes-table__quiz">Quiz</th>
                <th scope="col">Questions</th>
                <th scope="col">Pass score</th>
                <th scope="col">Attempts</th>
                <th scope="col">Time</th>
                <th scope="col">Reward</th>
                <th scope="col">Participants</th>
                <th scope="col">Avg. score</th>
                <th scope="col">Status</th>
                <th scope="col" class="gmf-table__actions-col">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($quizzes as $i => $quiz): ?>
                <tr data-gmf-quiz-row data-gmf-quiz="<?= gmf_e(json_encode($quiz)) ?>"<?= $i >= $perPage ? ' hidden' : '' ?>>
                    <td data-label="Quiz" class="gmf-quizzes-table__quiz">
                        <div class="gmf-cell-stack">
                            <strong><?= gmf_e($quiz['title']) ?></strong>
                            <span><?= gmf_e($quiz['description']) ?></span>
                        </div>
                    </td>
                    <td data-label="Questions"><?= (int)$quiz['question_count'] ?></td>
                    <td data-label="Pass score"><?= (int)$quiz['pass_score'] ?>%</td>
                    <td data-label="Attempts"><?= (int)$quiz['attempts_allowed'] ?></td>
                    <td data-label="Time" class="gmf-quizzes-table__nowrap"><?= $quiz['time_limit'] === null ? 'Unlimited' : (int)$quiz['time_limit'] . ' min' ?></td>
                    <td data-label="Reward" class="gmf-quizzes-table__reward">
                        <div>
                            <strong>+<?= number_format($quiz['xp_reward']) ?> XP</strong>
                            <?php if ($quiz['perfect_bonus']): ?><span>+<?= number_format($quiz['perfect_bonus']) ?> perfect</span><?php endif; ?>
                        </div>
                    </td>
                    <td data-label="Participants"><?= number_format($quiz['participants']) ?></td>
                    <td data-label="Avg. score"><?= (int)$quiz['average_score'] ?>%</td>
                    <td data-label="Status" data-gmf-quiz-status><span class="gmf-chip gmf-chip--dot <?= gmf_status_class($quiz['status']) ?>"><?= gmf_e($quiz['status']) ?></span></td>
                    <td data-label="Actions" class="gmf-table__actions-col">
                        <div class="gmf-table-actions">
                            <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-open-modal="gmf-modal-quiz" aria-label="Edit <?= gmf_e($quiz['title']) ?>">Edit</button>
                            <div class="gmf-row-menu-wrap">
                                <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" data-gmf-row-menu-trigger aria-haspopup="true" aria-expanded="false" aria-label="More actions for <?= gmf_e($quiz['title']) ?>"><i data-lucide="ellipsis-vertical" aria-hidden="true"></i></button>
                                <ul class="dropdown-menu gmf-row-menu" role="menu" aria-label="More actions" data-gmf-quiz-menu></ul>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div data-gmf-quizzes-empty hidden>
        <?php gmf_empty_state('search-x', 'No quizzes found', 'Try a different search, status or period.'); ?>
    </div>
    <div class="gmf-table-footer">
        <span class="gmf-table-footer__count" data-gmf-quizzes-count aria-live="polite">Showing <?= min($perPage, $quizCount) ?> of <?= $quizCount ?> quizzes</span>
        <nav class="gmf-pagination gmf-pagination--compact" aria-label="Quizzes pagination" data-gmf-quizzes-pager></nav>
    </div>
</section>

<?php // Create / Edit / Duplicate (initQuizzesTable fills it; Save shows the demo toast). ?>
<?php gmf_modal_open('gmf-modal-quiz', 'Create Quiz', 'Build a short engagement quiz with instant feedback.', 'lg'); ?>
<form data-gmf-demo-form="Quiz saved" data-gmf-quiz-form>
    <div class="gmf-field"><label for="gmf-quiz-title">Title</label><input type="text" id="gmf-quiz-title" name="title" placeholder="e.g. Product Essentials Sprint" data-gmf-autofocus></div>
    <div class="gmf-field"><label for="gmf-quiz-description">Description</label><textarea id="gmf-quiz-description" name="description" rows="2"></textarea></div>
    <div class="gmf-field"><label for="gmf-quiz-questions">Questions</label>
        <textarea id="gmf-quiz-questions" name="questions" rows="5" placeholder="Question | Option A | Option B | Option C* | Option D&#10;(mark the correct option with an asterisk)" aria-describedby="gmf-quiz-questions-help"></textarea>
        <small id="gmf-quiz-questions-help">One question per line, pipe-delimited, correct option marked with *. Parsed client-side only for this preview.</small>
    </div>
    <div class="gmf-field-row">
        <div class="gmf-field"><label for="gmf-quiz-pass">Pass score (%)</label><input type="number" id="gmf-quiz-pass" name="pass_score" min="0" max="100"></div>
        <div class="gmf-field"><label for="gmf-quiz-attempts">Attempts allowed</label><input type="number" id="gmf-quiz-attempts" name="attempts_allowed" min="1"></div>
        <div class="gmf-field"><label for="gmf-quiz-xp">XP reward</label><input type="number" id="gmf-quiz-xp" name="xp_reward" min="0" step="10"></div>
        <div class="gmf-field"><label for="gmf-quiz-perfect">Perfect-score bonus</label><input type="number" id="gmf-quiz-perfect" name="perfect_bonus" min="0" step="10"></div>
    </div>
    <div class="gmf-field-row">
        <div class="gmf-field"><label for="gmf-quiz-time">Time limit (minutes)</label><input type="number" id="gmf-quiz-time" name="time_limit" min="1" placeholder="Unlimited"></div>
        <div class="gmf-field"><label for="gmf-quiz-start">Start date</label><input type="date" id="gmf-quiz-start" name="start_date"></div>
        <div class="gmf-field"><label for="gmf-quiz-end">End date</label><input type="date" id="gmf-quiz-end" name="end_date"></div>
        <div class="gmf-field"><label for="gmf-quiz-badge">Badge / achievement reward (optional)</label><select id="gmf-quiz-badge" name="badge"><option value="">None</option><option>First Steps</option><option>Quiz Champion</option></select></div>
    </div>
    <div class="gmf-toggle-row"><div><strong id="gmf-quiz-leaderboard-label">Include in leaderboard</strong><span>Best score contributes to overall standing</span></div><label class="gmf-switch"><input type="checkbox" name="leaderboard" aria-labelledby="gmf-quiz-leaderboard-label"><span class="gmf-switch__track"></span></label></div>
    <div class="gmf-modal__foot" style="padding:16px 0 0;border-top:none;">
        <button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button>
        <button class="gmf-btn" type="submit" data-gmf-quiz-save>Save Quiz</button>
    </div>
</form>
<?php gmf_modal_close(); ?>

<?php // View (read-only summary). ?>
<?php gmf_modal_open('gmf-modal-quiz-view', 'Quiz details', ''); ?>
<div data-gmf-quiz-view>
    <p class="gmf-quiz-view__description" data-gmf-quiz-view-description></p>
    <dl class="gmf-quiz-view__facts" data-gmf-quiz-view-facts></dl>
</div>
<?php gmf_modal_close('<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Close</button>'); ?>

<?php // Delete confirmation (same small dialog as Polls). ?>
<?php gmf_modal_open('gmf-modal-quiz-delete', 'Delete quiz?', '', '', 'gmf-modal--confirm'); ?>
<p class="gmf-confirm__text" data-gmf-quiz-delete-text></p>
<?php gmf_modal_close(
    '<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal data-gmf-autofocus>Cancel</button>'
    . '<button type="button" class="gmf-btn gmf-btn--danger" data-gmf-quiz-delete-confirm>Delete Quiz</button>'
); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
