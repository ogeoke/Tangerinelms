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
// data-gmf-quiz JSON from GamificationMockData::quizCatalog(); the quiz
// modal below is initQuizBuilder.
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

<?php
// Create / Edit / Duplicate Quiz: one static modal (backdrop and Escape
// don't close it; X / Cancel ask before discarding changes) with the
// structured question builder on the left and a live learner preview on
// the right (initQuizBuilder in gamification-admin.js). Save shows the demo
// toast - nothing is persisted, and quizzes stay separate from the LMS
// Test/Assessment module.
gmf_modal_open('gmf-modal-quiz', 'Create Quiz', 'Create an engagement-focused quiz with instant feedback and rewards.', 'xl', 'gmf-modal--quiz-builder', ['static' => true]);
?>
<form class="gmf-qb" data-gmf-quiz-form novalidate data-min-questions="2" data-max-questions="10" data-min-options="2" data-max-options="4">
    <div class="gmf-qb__main">
        <div class="gmf-field">
            <label for="gmf-quiz-title">Title <span class="gmf-required" aria-hidden="true">*</span></label>
            <input type="text" id="gmf-quiz-title" name="title" maxlength="255" placeholder="e.g. Product Essentials Sprint" aria-required="true" aria-describedby="gmf-quiz-title-help gmf-quiz-title-count gmf-quiz-title-error" data-gmf-autofocus>
            <p class="gmf-field-error" id="gmf-quiz-title-error" hidden></p>
            <div class="gmf-field-meta">
                <small id="gmf-quiz-title-help">Keep it clear and engaging so learners know what the quiz is about.</small>
                <small class="gmf-char-count" id="gmf-quiz-title-count" data-gmf-qb-count="title">0 / 255</small>
            </div>
        </div>
        <div class="gmf-field">
            <label for="gmf-quiz-description">Description</label>
            <textarea id="gmf-quiz-description" name="description" rows="3" maxlength="500" placeholder="e.g. Five quick questions on our core product areas." aria-describedby="gmf-quiz-description-help gmf-quiz-description-count"></textarea>
            <div class="gmf-field-meta">
                <small id="gmf-quiz-description-help">Add a short description to set expectations (optional).</small>
                <small class="gmf-char-count" id="gmf-quiz-description-count" data-gmf-qb-count="description">0 / 500</small>
            </div>
        </div>

        <div class="gmf-field gmf-qb__questions" role="group" aria-labelledby="gmf-quiz-questions-label" aria-describedby="gmf-quiz-questions-help gmf-quiz-questions-error">
            <span class="gmf-field-label" id="gmf-quiz-questions-label">Questions <span class="gmf-required" aria-hidden="true">*</span></span>
            <small id="gmf-quiz-questions-help">Create each question separately. Each question can have 2&ndash;4 options with one correct answer.</small>
            <div class="gmf-qb-questions" data-gmf-qb-questions role="list"></div>
            <p class="gmf-field-error" id="gmf-quiz-questions-error" hidden></p>
            <div class="gmf-qb__questions-foot">
                <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm" data-gmf-qb-add-question><i data-lucide="plus" aria-hidden="true"></i> Add question</button>
                <small data-gmf-qb-question-count aria-live="polite"></small>
            </div>
        </div>
        <?php gmf_callout('info', 'Question tips', [
            'Use 2–10 clear and focused questions.',
            'Each question must have 2–4 options.',
            'Mark one correct answer per question.',
            'Questions are for this admin preview only — learners do not answer them here.',
        ]); ?>

        <div class="gmf-qb__settings">
            <div class="gmf-field">
                <label for="gmf-quiz-pass">Pass score (%) <span class="gmf-required" aria-hidden="true">*</span></label>
                <input type="number" id="gmf-quiz-pass" name="pass_score" min="1" max="100" step="1" inputmode="numeric" aria-required="true" aria-describedby="gmf-quiz-pass-help gmf-quiz-pass-error">
                <small id="gmf-quiz-pass-help">Percentage required to pass.</small>
                <p class="gmf-field-error" id="gmf-quiz-pass-error" hidden></p>
            </div>
            <div class="gmf-field">
                <label for="gmf-quiz-attempts">Attempts allowed <span class="gmf-required" aria-hidden="true">*</span></label>
                <input type="number" id="gmf-quiz-attempts" name="attempts_allowed" min="1" step="1" inputmode="numeric" aria-required="true" aria-describedby="gmf-quiz-attempts-help gmf-quiz-attempts-error">
                <small id="gmf-quiz-attempts-help">How many attempts learners can make.</small>
                <p class="gmf-field-error" id="gmf-quiz-attempts-error" hidden></p>
            </div>
            <div class="gmf-field">
                <label for="gmf-quiz-time">Time limit <span class="gmf-required" aria-hidden="true">*</span></label>
                <div class="gmf-qb__time">
                    <input type="number" id="gmf-quiz-time" name="time_limit" min="1" max="180" step="1" inputmode="numeric" aria-describedby="gmf-quiz-time-help gmf-quiz-time-error">
                    <select name="time_unit" aria-label="Time limit unit">
                        <option value="min">min</option>
                        <option value="unlimited">Unlimited</option>
                    </select>
                </div>
                <small id="gmf-quiz-time-help">Time to complete the quiz.</small>
                <p class="gmf-field-error" id="gmf-quiz-time-error" hidden></p>
            </div>
            <div class="gmf-field">
                <label for="gmf-quiz-xp"><?= gmf_e(\Plugin\Gamification\Services\TerminologyService::current()->xpPlural()) ?> reward <span class="gmf-required" aria-hidden="true">*</span></label>
                <input type="number" id="gmf-quiz-xp" name="xp_reward" min="0" step="10" inputmode="numeric" aria-required="true" aria-describedby="gmf-quiz-xp-help gmf-quiz-xp-error">
                <small id="gmf-quiz-xp-help">Points awarded for completion.</small>
                <p class="gmf-field-error" id="gmf-quiz-xp-error" hidden></p>
            </div>
            <div class="gmf-field">
                <label for="gmf-quiz-perfect">Perfect-score bonus <span class="gmf-required" aria-hidden="true">*</span></label>
                <input type="number" id="gmf-quiz-perfect" name="perfect_bonus" min="0" step="10" inputmode="numeric" aria-required="true" aria-describedby="gmf-quiz-perfect-help gmf-quiz-perfect-error">
                <small id="gmf-quiz-perfect-help">Additional points for a 100% score.</small>
                <p class="gmf-field-error" id="gmf-quiz-perfect-error" hidden></p>
            </div>
        </div>

        <div class="gmf-qb__dates">
            <div class="gmf-field">
                <label for="gmf-quiz-start">Start date <span class="gmf-required" aria-hidden="true">*</span></label>
                <input type="date" id="gmf-quiz-start" name="start_date" aria-required="true" aria-describedby="gmf-quiz-start-help gmf-quiz-start-error">
                <small id="gmf-quiz-start-help">When the quiz becomes active.</small>
                <p class="gmf-field-error" id="gmf-quiz-start-error" hidden></p>
            </div>
            <div class="gmf-field">
                <label for="gmf-quiz-end">End date <span class="gmf-required" aria-hidden="true">*</span></label>
                <input type="date" id="gmf-quiz-end" name="end_date" aria-required="true" aria-describedby="gmf-quiz-end-help gmf-quiz-end-error">
                <small id="gmf-quiz-end-help">When the quiz will close.</small>
                <p class="gmf-field-error" id="gmf-quiz-end-error" hidden></p>
            </div>
            <div class="gmf-field">
                <label for="gmf-quiz-badge">Badge / achievement reward (optional)</label>
                <select id="gmf-quiz-badge" name="badge" aria-describedby="gmf-quiz-badge-help"><option value="">None</option><option>First Steps</option><option>Quiz Champion</option></select>
                <small id="gmf-quiz-badge-help">Award a badge when completed (optional).</small>
            </div>
        </div>

        <div class="gmf-toggle-row gmf-qb__leaderboard"><div><strong id="gmf-quiz-leaderboard-label">Include in leaderboard</strong><span id="gmf-quiz-leaderboard-help">Best score contributes to overall standing.</span></div><label class="gmf-switch"><input type="checkbox" name="leaderboard" aria-labelledby="gmf-quiz-leaderboard-label" aria-describedby="gmf-quiz-leaderboard-help"><span class="gmf-switch__track"></span></label></div>
    </div>

    <aside class="gmf-cb-preview gmf-qb__preview" aria-labelledby="gmf-quiz-preview-title">
        <div class="gmf-cb-preview__head gmf-qb-preview__head">
            <span class="gmf-cb-preview__eye" aria-hidden="true"><i data-lucide="eye"></i></span>
            <div><h5 id="gmf-quiz-preview-title">Quiz Preview</h5><p>This is how the quiz will appear to learners.</p></div>
            <div class="gmf-qb-preview__views" role="group" aria-label="Preview mode">
                <button type="button" class="is-active" data-gmf-qb-view="question" aria-pressed="true">Question view</button>
                <button type="button" data-gmf-qb-view="summary" aria-pressed="false">Summary view</button>
            </div>
        </div>
        <div class="gmf-cb-card gmf-qb-preview" aria-live="polite">
            <div data-gmf-qb-preview-question>
                <div class="gmf-qb-preview__progress-label" data-gmf-qb-p="progress-label"></div>
                <div class="gmf-qb-preview__progress">
                    <span class="gmf-poll-bars__track"><span class="gmf-poll-bars__fill" data-gmf-qb-p="progress-bar"></span></span>
                    <span data-gmf-qb-p="progress-pct"></span>
                </div>
                <div class="gmf-qb-preview__prompt">
                    <span class="gmf-qb-preview__icon gmf-pastel-violet" aria-hidden="true"><i data-lucide="notebook-text"></i></span>
                    <div><strong data-gmf-qb-p="prompt"></strong><span>Select the best answer.</span></div>
                </div>
                <ul class="gmf-qb-preview__answers" data-gmf-qb-p="answers"></ul>
            </div>
            <div data-gmf-qb-preview-summary hidden>
                <span class="gmf-qb-preview__icon gmf-qb-preview__icon--lg gmf-pastel-violet" aria-hidden="true"><i data-lucide="notebook-text"></i></span>
                <strong class="gmf-qb-summary__title" data-gmf-qb-p="title"></strong>
                <p class="gmf-qb-summary__description" data-gmf-qb-p="description"></p>
                <ul class="gmf-qb-summary__facts">
                    <li><i data-lucide="list-checks" aria-hidden="true"></i> <span data-gmf-qb-p="question-count"></span></li>
                    <li><i data-lucide="clock" aria-hidden="true"></i> <span data-gmf-qb-p="time"></span></li>
                    <li><i data-lucide="target" aria-hidden="true"></i> <span data-gmf-qb-p="pass-long"></span></li>
                    <li><i data-lucide="rotate-ccw" aria-hidden="true"></i> <span data-gmf-qb-p="attempts"></span></li>
                    <li data-gmf-qb-p-badge><i data-lucide="award" aria-hidden="true"></i> <span data-gmf-qb-p="badge"></span></li>
                </ul>
            </div>
            <div class="gmf-qb-preview__meta">
                <span class="gmf-qb-preview__reward"><span class="gmf-qb-preview__trophy" aria-hidden="true"><i data-lucide="trophy"></i></span><span><strong data-gmf-qb-p="xp"></strong><em data-gmf-qb-p="perfect"></em></span></span>
                <span data-gmf-qb-meta-time><i data-lucide="clock" aria-hidden="true"></i> <span data-gmf-qb-p="time"></span></span>
                <span data-gmf-qb-meta-pass><i data-lucide="target" aria-hidden="true"></i> <span data-gmf-qb-p="pass"></span></span>
            </div>
        </div>
    </aside>
</form>
<?php gmf_modal_close(
    '<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button>'
    . '<button type="button" class="gmf-btn" data-gmf-quiz-save>Save Quiz</button>'
); ?>

<?php // Discard confirmation for the quiz builder (X / Cancel with unsaved changes). ?>
<?php gmf_modal_open('gmf-modal-quiz-discard', 'Discard quiz?', '', '', 'gmf-modal--confirm'); ?>
<p class="gmf-confirm__text">You have unsaved changes in this quiz. If you leave now, your changes will be lost.</p>
<?php gmf_modal_close(
    '<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal data-gmf-autofocus>Keep Editing</button>'
    . '<button type="button" class="gmf-btn gmf-btn--danger" data-gmf-qb-discard>Discard Changes</button>'
); ?>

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
