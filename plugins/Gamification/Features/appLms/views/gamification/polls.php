<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
// Learner Polls: Active / Closed / All filter, a sort and a two-column grid
// of poll cards (one column on a narrow page - see .gmf-polls). Every value
// comes from PollResponseService::board() (Phase 5B): the server decides the
// state, the learner's own vote and whether results may be seen (only when
// the poll shows them, after voting or once closed). The vote control
// follows the poll type (radios, checkboxes or a 1-5 rating). initPolls
// (gamification-learner.js) filters and sorts, enables Submit Vote once the
// selection is valid and posts the vote; the server answers with the card
// re-rendered (partials/_poll-card.php). Card chrome reuses the Challenges
// card pieces (pastel icon, .gmf-chl-pill, .gmf-chl-reward).
$gmfTitle = 'Polls';
$gmfSubtitle = 'Share your opinion and earn ' . \Plugin\Gamification\Services\TerminologyService::current()->xpPlural() . '.';
include __DIR__ . '/partials/_page-open.php';

$filters = ['active' => 'Active', 'closed' => 'Closed', 'all' => 'All'];
$sorts = ['closing' => 'Closing Soon', 'newest' => 'Newest', 'xp' => 'Highest ' . \Plugin\Gamification\Services\TerminologyService::current()->xpPlural()];
$emptyStates = [
    'active' => ['vote', 'No active polls right now.', 'New polls will appear here when they open.'],
    'closed' => ['archive', 'No closed polls yet.', 'Polls you can no longer vote in are listed here.'],
    'all' => ['vote', 'No polls yet.', 'Polls will appear here once they are published.'],
];

require_once __DIR__ . '/partials/_poll-card.php';
?>
<div class="gmf-polls" data-gmf-polls data-gmf-endpoint="index.php?r=lms/gamification/polls" data-gmf-csrf="<?= gmf_e($csrfToken) ?>" data-empty="<?= gmf_e(json_encode($emptyStates)) ?>">
    <div class="gmf-polls__toolbar">
        <div class="gmf-filter-pills" role="group" aria-label="Filter polls">
            <?php foreach ($filters as $key => $label): ?>
                <button type="button" class="gmf-filter-pill<?= $key === 'active' ? ' is-active' : '' ?>" aria-pressed="<?= $key === 'active' ? 'true' : 'false' ?>" data-gmf-poll-filter="<?= gmf_e($key) ?>"><?= gmf_e($label) ?></button>
            <?php endforeach; ?>
        </div>
        <label class="gmf-sr-only" for="gmf-poll-sort">Sort polls</label>
        <select id="gmf-poll-sort" class="gmf-manage-card__filter gmf-gallery-sort" data-gmf-poll-sort>
            <?php foreach ($sorts as $key => $label): ?><option value="<?= gmf_e($key) ?>">Sort by: <?= gmf_e($label) ?></option><?php endforeach; ?>
        </select>
    </div>

    <ul class="gmf-polls__grid" data-gmf-poll-grid aria-label="Polls">
        <?php foreach ($polls as $p) {
            gmf_poll_card($p);
        } ?>
    </ul>
    <div class="gmf-card gmf-gallery-empty" data-gmf-poll-empty hidden>
        <span class="gmf-gallery-empty__icon" aria-hidden="true"><i data-lucide="vote"></i></span>
        <strong data-gmf-empty-title></strong>
        <p data-gmf-empty-text></p>
    </div>
    <p class="gmf-sr-only" aria-live="polite" data-gmf-poll-status></p>
</div>

<?php gmf_modal_open('gmf-modal-poll-results', 'Poll results'); ?>
<div class="gmf-poll-modal" data-gmf-poll-modal></div>
<?php gmf_modal_close('<button type="button" class="gmf-btn gmf-btn--outline" data-gmf-close-modal>Close</button>'); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
