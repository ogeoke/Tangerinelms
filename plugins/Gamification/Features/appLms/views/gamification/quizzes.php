<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
// Learner Quizzes: Active / Completed / All filter, an optional category
// filter (only when quizzes carry a category), a sort and a search, then a
// two-column grid of quiz cards (one column on a narrow page - see
// .gmf-quizzes). Each card's state, figures and action come from
// QuizAttemptService::board() (Phase 5C, server-side): Start Quiz / Retry
// Quiz launch the existing Quiz Runner, which asks the server for the
// questions (never the answer key) and submits the chosen options for
// server-side scoring; View Results opens the learner's attempts.
// Card chrome reuses the Polls / Challenges pieces (.gmf-poll-card,
// .gmf-chl-pill, .gmf-chl-reward); initQuizzes (gamification-learner.js)
// filters, sorts and searches.
$gmfTitle = 'Quizzes';
$gmfSubtitle = 'Quick, lightweight quizzes for bonus ' . \Plugin\Gamification\Services\TerminologyService::current()->xpPlural() . '.';
include __DIR__ . '/partials/_page-open.php';

$filters = ['active' => 'Active', 'completed' => 'Completed', 'all' => 'All'];
$sorts = ['closing' => 'Closing Soon', 'newest' => 'Newest', 'xp' => 'Highest ' . \Plugin\Gamification\Services\TerminologyService::current()->xpPlural()];
$emptyStates = [
    'active' => ['circle-help', 'No active quizzes', "There aren't any quizzes available right now. Check back later for new opportunities to earn " . \Plugin\Gamification\Services\TerminologyService::current()->xpPlural() . "."],
    'completed' => ['circle-check', 'No completed quizzes yet', 'Quizzes you finish will appear here with your results.'],
    'all' => ['circle-help', 'No quizzes yet', 'Quizzes will appear here once they are published.'],
    'search' => ['search-x', 'No quizzes found', 'Try changing your search or filters.'],
];
require_once __DIR__ . '/partials/_quiz-card.php';
?>
<div class="gmf-quizzes gmf-polls" data-gmf-quizzes data-gmf-endpoint="index.php?r=lms/gamification/quizzes" data-gmf-csrf="<?= gmf_e($csrfToken) ?>" data-empty="<?= gmf_e(json_encode($emptyStates)) ?>">
    <div class="gmf-quizzes__toolbar">
        <div class="gmf-filter-pills" role="group" aria-label="Filter quizzes">
            <?php foreach ($filters as $key => $label): ?>
                <button type="button" class="gmf-filter-pill<?= $key === 'active' ? ' is-active' : '' ?>" aria-pressed="<?= $key === 'active' ? 'true' : 'false' ?>" data-gmf-quiz-filter="<?= gmf_e($key) ?>"><?= gmf_e($label) ?></button>
            <?php endforeach; ?>
        </div>
        <?php if ($categories): ?>
            <label class="gmf-sr-only" for="gmf-quiz-category">Filter by category</label>
            <select id="gmf-quiz-category" class="gmf-manage-card__filter gmf-gallery-sort" data-gmf-quiz-category>
                <option value="">All Categories</option>
                <?php foreach ($categories as $category): ?><option value="<?= gmf_e($category) ?>"><?= gmf_e($category) ?></option><?php endforeach; ?>
            </select>
        <?php endif; ?>
        <label class="gmf-sr-only" for="gmf-quiz-sort">Sort quizzes</label>
        <select id="gmf-quiz-sort" class="gmf-manage-card__filter gmf-gallery-sort" data-gmf-quiz-sort>
            <?php foreach ($sorts as $key => $label): ?><option value="<?= gmf_e($key) ?>">Sort by: <?= gmf_e($label) ?></option><?php endforeach; ?>
        </select>
        <label class="gmf-search-field gmf-quizzes__search">
            <i data-lucide="search" aria-hidden="true"></i>
            <input type="search" placeholder="Search quizzes&hellip;" aria-label="Search quizzes" autocomplete="off" data-gmf-quiz-search>
        </label>
    </div>

    <ul class="gmf-polls__grid" data-gmf-quiz-grid aria-label="Quizzes">
        <?php foreach ($quizzes as $q) {
            gmf_quiz_card($q);
        } ?>
    </ul>
    <div class="gmf-card gmf-gallery-empty" data-gmf-quiz-empty hidden>
        <span class="gmf-gallery-empty__icon" aria-hidden="true"><i data-lucide="circle-help"></i></span>
        <strong data-gmf-empty-title></strong>
        <p data-gmf-empty-text></p>
    </div>
    <p class="gmf-sr-only" aria-live="polite" data-gmf-quiz-status></p>
</div>

<?php gmf_modal_open('gmf-modal-quiz-results', 'Quiz results'); ?>
<div class="gmf-quiz-results" data-gmf-quiz-results-body></div>
<?php gmf_modal_close('<button type="button" class="gmf-btn gmf-btn--outline" data-gmf-close-modal>Close</button>'); ?>

<div class="gmf-modal-overlay" id="gmf-quiz-runner-overlay" hidden>
    <div class="gmf-modal gmf-modal--lg" role="dialog" aria-modal="true" aria-labelledby="gmf-quiz-runner-title">
        <div class="gmf-modal__head"><div><h3 id="gmf-quiz-runner-title">Gamification Quiz</h3></div><button type="button" class="gmf-modal__close" data-gmf-close-modal aria-label="Close"><i data-lucide="x" aria-hidden="true"></i></button></div>
        <div class="gmf-modal__body" data-gmf-quiz-body></div>
    </div>
</div>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
