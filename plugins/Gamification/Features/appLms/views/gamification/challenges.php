<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
// Learner Challenges: Active, Upcoming and Completed sections on one page,
// each a card grid (3 / 2 / 1 per row by the page's width - see
// .gmf-challenges). Every value comes from the view models of
// ChallengeLearnerService::board() (Phase 5A, persisted data), including
// each card's action (Join Challenge / View Progress / View Details).
// initChallenges (gamification-learner.js) sorts the active cards, expands
// "View All", joins through the server (POST op=join) and fills the details
// dialog. Cards keep the gmf-challenge-<id> anchor the Hub links to.
$gmfTitle = 'Challenges';
$gmfSubtitle = 'Individual challenges you can join, track and complete.';
include __DIR__ . '/partials/_page-open.php';

$heads = [
    'active' => ['Active Challenges', 'Challenges you have joined and are currently working on.', ['flag', "You don't have any active challenges.", 'Join an upcoming challenge to get started.']],
    'upcoming' => ['Upcoming Challenges', 'Challenges you can join soon. Get ready!', ['calendar-clock', 'No upcoming challenges are available right now.', 'New challenges will appear here when they are scheduled.']],
    'completed' => ['Completed Challenges', 'Challenges you have successfully completed.', ['trophy', "You haven't completed any challenges yet.", 'Challenges you complete will be listed here.']],
];
$sorts = ['end' => 'End Date', 'newest' => 'Newest', 'progress' => 'Progress', 'reward' => 'Reward'];

$card = static function (array $c, bool $hidden): void {
    $s = $c['section'];
    $data = array_intersect_key($c, array_flip(['id', 'title', 'description', 'type', 'icon', 'tone', 'section', 'status_label', 'joined', 'percent', 'progress_label', 'goal_label', 'reward_label', 'reward_badge', 'window_label', 'completed_label', 'participants', 'participants_label', 'eligibility', 'winner']));
    ?>
    <li class="gmf-chl-card gmf-chl-card--<?= gmf_e($s) ?>" id="gmf-challenge-<?= (int)$c['id'] ?>" data-gmf-challenge-item
        data-end="<?= gmf_e($c['end_date']) ?>" data-start="<?= gmf_e($c['start_date']) ?>" data-percent="<?= (int)$c['percent'] ?>" data-reward="<?= (int)$c['reward_xp'] ?>"
        data-gmf-challenge="<?= gmf_e(json_encode($data)) ?>"<?= $hidden ? ' hidden' : '' ?>>
        <div class="gmf-chl-card__top">
            <span class="gmf-chl-card__icon gmf-pastel-<?= gmf_e($c['tone']) ?>" aria-hidden="true"><i data-lucide="<?= gmf_e($c['icon']) ?>"></i></span>
            <div class="gmf-chl-card__pills">
                <span class="gmf-chl-pill gmf-chl-pill--<?= gmf_e($s) ?>"><?= gmf_e($c['status_label']) ?></span>
                <?php if ($s === 'active'): ?><span class="gmf-chl-pill gmf-pastel-<?= gmf_e($c['tone']) ?>"><?= gmf_e($c['type']) ?></span><?php endif; ?>
                <span class="gmf-chl-pill gmf-chl-pill--joined" data-gmf-challenge-joined<?= $c['joined'] && $s === 'upcoming' ? '' : ' hidden' ?>><i data-lucide="check" aria-hidden="true"></i> Joined</span>
            </div>
            <div class="gmf-chl-reward">
                <i data-lucide="trophy" aria-hidden="true"></i>
                <span class="gmf-chl-reward__text">
                    <span class="gmf-chl-reward__xp"><?= gmf_e($c['reward_label']) ?></span>
                    <?php if ($c['reward_badge']): ?><span class="gmf-chl-reward__badge" title="<?= gmf_e($c['reward_badge']) ?> badge"><?= gmf_e($c['reward_badge']) ?></span><?php endif; ?>
                </span>
            </div>
        </div>
        <h3 class="gmf-chl-card__title"><?= gmf_e($c['title']) ?></h3>
        <p class="gmf-chl-card__desc"><?= gmf_e($c['description']) ?></p>
        <?php if (!empty($c['reward_gift'])): $g = $c['reward_gift']; ?>
            <div class="gmf-chl-gift" style="display:flex;gap:12px;align-items:flex-start;margin:8px 0;padding:10px;border:1px solid var(--gmf-border,#d8dee4);border-radius:10px">
                <?php if ($g['image']): ?><img src="<?= gmf_e($g['image']) ?>" alt="<?= gmf_e($g['name']) ?>" width="72" height="72" style="object-fit:cover;border-radius:8px" loading="lazy"><?php else: ?><i data-lucide="gift" aria-hidden="true"></i><?php endif; ?>
                <div>
                    <strong><i data-lucide="gift" aria-hidden="true"></i> Gift: <?= gmf_e($g['name']) ?></strong>
                    <?php if ($g['description']): ?><p><?= gmf_e($g['description']) ?></p><?php endif; ?>
                    <p><?= gmf_e($g['qualify']) ?> <?= gmf_e($g['rule']) ?></p>
                    <?php if ($g['instructions']): ?><p><small>Collection / delivery: <?= gmf_e($g['instructions']) ?></small></p><?php endif; ?>
                    <?php if ($g['status']): ?><p><span class="gmf-chip gmf-chip--dot"><?= gmf_e($g['status']) ?></span></p><?php endif; ?>
                    <p><small>Earned in a challenge &mdash; it doesn't cost any points.</small></p>
                </div>
            </div>
        <?php endif; ?>
        <?php if ($s === 'active'): ?>
            <div class="gmf-chl-card__progress">
                <div class="gmf-chl-card__progress-row"><span><?= gmf_e($c['progress_label']) ?></span><strong><?= (int)$c['percent'] ?>%</strong></div>
                <div class="gmf-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int)$c['percent'] ?>" aria-label="<?= gmf_e($c['title']) ?> progress"><span style="width:<?= (int)$c['percent'] ?>%"></span></div>
            </div>
        <?php endif; ?>
        <?php if ($c['eligibility']): ?>
            <p class="gmf-chl-card__eligibility"><i data-lucide="users" aria-hidden="true"></i> Open to <?= gmf_e($c['eligibility']) ?></p>
        <?php endif; ?>
        <div class="gmf-chl-card__footer">
            <p class="gmf-chl-card__meta">
                <i data-lucide="calendar" aria-hidden="true"></i>
                <span><?= gmf_e($c['date_label']) ?></span><span class="gmf-chl-card__dot" aria-hidden="true">&bull;</span><span data-gmf-challenge-participants><?= gmf_e($c['participants_label']) ?></span>
            </p>
            <button type="button" class="gmf-btn gmf-btn--sm gmf-btn--outline gmf-chl-card__action" data-gmf-challenge-action="<?= gmf_e($c['action']) ?>" aria-label="<?= gmf_e($c['action_label'] . ': ' . $c['title']) ?>">
                <?= gmf_e($c['action_label']) ?><?php if ($c['action'] === 'progress'): ?> <i data-lucide="arrow-right" aria-hidden="true"></i><?php endif; ?>
            </button>
        </div>
    </li>
    <?php
};
?>
<div class="gmf-challenges" data-gmf-challenges data-gmf-endpoint="index.php?r=lms/gamification/challenges" data-gmf-csrf="<?= gmf_e($csrfToken) ?>">
    <?php foreach ($heads as $key => [$title, $subtitle, $empty]):
        $items = $sections[$key];
        $limit = $key === 'active' ? PHP_INT_MAX : $previewLimit;
        $more = count($items) > $limit; ?>
        <section class="gmf-chl-section" aria-labelledby="gmf-chl-<?= gmf_e($key) ?>-title" data-gmf-challenge-section="<?= gmf_e($key) ?>">
            <div class="gmf-chl-section__head">
                <div class="gmf-section-head">
                    <h2 id="gmf-chl-<?= gmf_e($key) ?>-title"><?= gmf_e($title) ?></h2>
                    <p><?= gmf_e($subtitle) ?></p>
                </div>
                <?php if ($key === 'active' && count($items) > 1): ?>
                    <div class="gmf-chl-section__tools">
                        <label class="gmf-sr-only" for="gmf-challenge-sort">Sort active challenges</label>
                        <select id="gmf-challenge-sort" class="gmf-manage-card__filter gmf-gallery-sort" data-gmf-challenge-sort>
                            <?php foreach ($sorts as $value => $label): ?><option value="<?= gmf_e($value) ?>">Sort by: <?= gmf_e($label) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                <?php elseif ($more): ?>
                    <button type="button" class="gmf-hub-link gmf-chl-section__more" data-gmf-challenge-more aria-expanded="false" aria-controls="gmf-chl-<?= gmf_e($key) ?>-grid">
                        <span data-gmf-more-label>View All (<?= count($items) ?>)</span> <i data-lucide="arrow-right" aria-hidden="true"></i>
                    </button>
                <?php endif; ?>
            </div>
            <?php if ($items): ?>
                <ul class="gmf-chl-grid" id="gmf-chl-<?= gmf_e($key) ?>-grid" data-gmf-challenge-grid>
                    <?php foreach ($items as $i => $c) {
                        $card($c, $i >= $limit);
                    } ?>
                </ul>
            <?php else: ?>
                <div class="gmf-card"><?php gmf_empty_state($empty[0], $empty[1], $empty[2]); ?></div>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
</div>

<?php gmf_modal_open('gmf-modal-challenge-details', 'Challenge details'); ?>
<div class="gmf-badge-detail gmf-chl-detail" data-gmf-challenge-detail></div>
<?php gmf_modal_close('<button type="button" class="gmf-btn gmf-btn--outline" data-gmf-close-modal>Close</button>'); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
