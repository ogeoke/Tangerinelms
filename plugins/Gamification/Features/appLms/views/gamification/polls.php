<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
// Learner Polls: Active / Closed / All filter, a sort and a two-column grid
// of poll cards (one column on a narrow page - see .gmf-polls). Every value
// comes from GamificationMockData::learnerPolls(). The vote control follows
// the poll type (radios, checkboxes or a 1-5 rating); results are rendered
// only for polls that show them to learners. initPolls
// (gamification-learner.js) filters and sorts, enables Submit Vote once the
// selection is valid, records the vote (Phase 2: in the page only) and
// updates the results. Card chrome reuses the Challenges card pieces
// (pastel icon, .gmf-chl-pill, .gmf-chl-reward).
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

$results = static function (array $p): void {
    $r = $p['results'];
    $mine = (array)($p['my_vote'] ?? []); ?>
    <div class="gmf-poll-results" data-gmf-poll-results<?= $p['my_vote'] === null && $p['state'] !== 'closed' ? ' hidden' : '' ?>>
        <?php if ($r['type'] === 'multiple_choice'): ?><p class="gmf-poll-results__note">Share of participants who chose each option.</p><?php endif; ?>
        <ul class="gmf-poll-results__rows">
            <?php foreach ($r['rows'] as $i => $row):
                $key = $r['type'] === 'rating_scale' ? $row['score'] : $i;
                $isMine = in_array($key, $mine, true) || ($r['type'] === 'rating_scale' && $p['my_vote'] === $key); ?>
                <li class="gmf-poll-results__row<?= $isMine ? ' is-mine' : '' ?>" data-gmf-result="<?= (int)$key ?>">
                    <span class="gmf-poll-results__label">
                        <?php if ($r['type'] === 'rating_scale'): ?>
                            <span class="gmf-poll-stars" aria-hidden="true"><?php for ($s = 1; $s <= $p['rating']['max']; $s++): ?><i data-lucide="star" class="<?= $s <= $row['score'] ? 'is-on' : '' ?>"></i><?php endfor; ?></span>
                            <span class="gmf-sr-only"><?= gmf_e($row['label']) ?></span>
                        <?php else: ?>
                            <?= gmf_e($row['label']) ?>
                        <?php endif; ?>
                        <span class="gmf-poll-results__mine" data-gmf-result-mine<?= $isMine ? '' : ' hidden' ?>><i data-lucide="check" aria-hidden="true"></i> Your vote</span>
                    </span>
                    <span class="gmf-poll-results__track" aria-hidden="true"><span class="gmf-poll-results__fill" data-gmf-result-fill style="width:<?= (int)$row['pct'] ?>%"></span></span>
                    <span class="gmf-poll-results__pct"><span data-gmf-result-pct><?= (int)$row['pct'] ?>%</span> <small class="gmf-poll-results__votes">(<span data-gmf-result-votes><?= number_format($row['votes']) ?></span>)</small></span>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if ($r['type'] === 'rating_scale'): ?>
            <p class="gmf-poll-results__avg" data-gmf-result-average<?= $r['average'] === null ? ' hidden' : '' ?>>Average: <strong data-gmf-result-average-value><?= $r['average'] !== null ? number_format($r['average'], 1) : '' ?></strong> / <?= (int)$p['rating']['max'] ?></p>
        <?php endif; ?>
    </div>
<?php };

$card = static function (array $p) use ($results): void {
    $state = $p['state'];
    $voted = $p['my_vote'] !== null;
    $canVote = $state === 'active' && !$voted;
    $hintId = 'gmf-poll-' . (int)$p['id'] . '-hint';
    $data = ['id' => $p['id'], 'question' => $p['question'], 'type' => $p['type'], 'state' => $state, 'xp_reward' => $p['xp_reward'], 'reward_label' => $p['reward_label'],
        'participants' => $p['participants'], 'show_results' => $p['show_results'], 'max_selections' => $p['max_selections'], 'tally' => $p['tally'], 'rating_max' => $p['rating']['max'] ?? null]; ?>
    <li class="gmf-poll-card gmf-poll-card--<?= gmf_e($state) ?>" id="gmf-poll-<?= (int)$p['id'] ?>" data-gmf-poll-card data-state="<?= gmf_e($state) ?>"
        data-start="<?= gmf_e($p['start_date']) ?>" data-end="<?= gmf_e($p['end_date']) ?>" data-xp="<?= (int)$p['xp_reward'] ?>" data-voted="<?= $voted ? '1' : '0' ?>"
        data-gmf-poll-data="<?= gmf_e(json_encode($data)) ?>">
        <div class="gmf-poll-card__top">
            <span class="gmf-chl-card__icon gmf-pastel-<?= gmf_e($p['tone']) ?>" aria-hidden="true"><i data-lucide="<?= gmf_e($p['icon']) ?>"></i></span>
            <div class="gmf-chl-card__pills">
                <?php if ($state === 'closed'): ?>
                    <span class="gmf-chl-pill gmf-chl-pill--closed"><i data-lucide="check" aria-hidden="true"></i> Closed</span>
                    <?php if ($p['show_results']): ?><span class="gmf-chl-pill gmf-chl-pill--upcoming">Results</span><?php endif; ?>
                <?php else: ?>
                    <span class="gmf-chl-pill gmf-chl-pill--<?= $state === 'active' ? 'active' : 'upcoming' ?>"><?= $state === 'active' ? 'Active' : 'Upcoming' ?></span>
                    <span class="gmf-chl-pill gmf-pastel-<?= gmf_e($p['type'] === 'rating_scale' ? 'amber' : ($p['type'] === 'multiple_choice' ? 'violet' : 'blue')) ?>"><?= gmf_e($p['type_label']) ?></span>
                <?php endif; ?>
                <?php if ($p['anonymous']): ?><span class="gmf-chl-pill gmf-chl-pill--upcoming" title="Your identity is hidden in the results"><i data-lucide="eye-off" aria-hidden="true"></i> Anonymous</span><?php endif; ?>
            </div>
            <div class="gmf-chl-reward"><i data-lucide="trophy" aria-hidden="true"></i><span class="gmf-chl-reward__text"><span class="gmf-chl-reward__xp"><?= gmf_e($p['reward_label']) ?></span></span></div>
        </div>
        <h3 class="gmf-poll-card__question" id="gmf-poll-<?= (int)$p['id'] ?>-q"><?= gmf_e($p['question']) ?></h3>
        <?php if ($p['description'] !== ''): ?><p class="gmf-poll-card__desc"><?= gmf_e($p['description']) ?></p><?php endif; ?>

        <?php if ($canVote): ?>
            <form class="gmf-poll-form" data-gmf-poll-form novalidate>
                <fieldset class="gmf-poll-form__set" aria-describedby="<?= gmf_e($hintId) ?>">
                    <legend class="gmf-sr-only"><?= gmf_e($p['question']) ?></legend>
                    <p class="gmf-poll-form__hint" id="<?= gmf_e($hintId) ?>"><?= gmf_e($p['hint']) ?></p>
                    <?php if ($p['type'] === 'rating_scale'): $r = $p['rating']; ?>
                        <div class="gmf-rating" data-gmf-rating>
                            <?php for ($s = $r['min']; $s <= $r['max']; $s++):
                                $label = $s . ' out of ' . $r['max'] . ($s === $r['min'] && $r['low_label'] !== '' ? ' – ' . $r['low_label'] : '') . ($s === $r['max'] && $r['high_label'] !== '' ? ' – ' . $r['high_label'] : ''); ?>
                                <label class="gmf-rating__star">
                                    <input type="radio" class="gmf-sr-only" name="poll-<?= (int)$p['id'] ?>" value="<?= $s ?>">
                                    <i data-lucide="star" aria-hidden="true"></i>
                                    <span class="gmf-sr-only"><?= gmf_e($label) ?></span>
                                </label>
                            <?php endfor; ?>
                        </div>
                        <?php if ($r['low_label'] !== '' || $r['high_label'] !== ''): ?>
                            <div class="gmf-rating__labels" aria-hidden="true"><span><?= gmf_e($r['low_label']) ?></span><span><?= gmf_e($r['high_label']) ?></span></div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="gmf-poll-choices">
                            <?php foreach ($p['options'] as $i => $label): ?>
                                <label class="gmf-poll-choices__item">
                                    <input type="<?= $p['type'] === 'multiple_choice' ? 'checkbox' : 'radio' ?>" name="poll-<?= (int)$p['id'] ?><?= $p['type'] === 'multiple_choice' ? '[]' : '' ?>" value="<?= (int)$i ?>">
                                    <span><?= gmf_e($label) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </fieldset>
            </form>
        <?php endif; ?>

        <?php if ($p['results'] && $state !== 'upcoming') {
            $results($p);
        } ?>
        <p class="gmf-poll-card__note" data-gmf-poll-private<?= !$p['show_results'] && ($voted || $state === 'closed') ? '' : ' hidden' ?>>
            <i data-lucide="lock" aria-hidden="true"></i> <?= $state === 'closed' ? 'Results are shared with programme owners only.' : 'Thanks for voting. Results are shared with programme owners only.' ?>
        </p>
        <p class="gmf-poll-card__done" data-gmf-poll-done role="status"<?= $voted && $state === 'active' ? '' : ' hidden' ?>>
            <i data-lucide="circle-check" aria-hidden="true"></i> <span data-gmf-poll-done-text>You voted in this poll.</span>
        </p>

        <div class="gmf-poll-card__footer">
            <p class="gmf-poll-card__meta">
                <span><i data-lucide="calendar" aria-hidden="true"></i> <?= gmf_e($p['date_label']) ?></span>
                <?php if ($state !== 'upcoming'): ?>
                    <span class="gmf-chl-card__dot" aria-hidden="true">&bull;</span>
                    <span><i data-lucide="users" aria-hidden="true"></i> <span data-gmf-poll-participants><?= number_format($p['participants']) ?></span> <span data-gmf-poll-participants-word><?= $p['participants'] === 1 ? 'participant' : 'participants' ?></span></span>
                <?php endif; ?>
            </p>
            <?php if ($canVote): ?>
                <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm gmf-poll-card__cta" data-gmf-poll-submit disabled aria-describedby="<?= gmf_e($hintId) ?>">Submit Vote</button>
            <?php elseif ($state === 'closed' && $p['show_results']): ?>
                <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm gmf-poll-card__cta" data-gmf-poll-view-results aria-label="View results: <?= gmf_e($p['question']) ?>">View Results</button>
            <?php endif; ?>
        </div>
    </li>
<?php };
?>
<div class="gmf-polls" data-gmf-polls data-empty="<?= gmf_e(json_encode($emptyStates)) ?>">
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
            $card($p);
        } ?>
    </ul>
    <div class="gmf-gallery-empty" data-gmf-poll-empty hidden>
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
