<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
// Learner Badges: the badge gallery in two presentations of the same data -
// a card grid and a table - both rendered here from the one view model per
// badge in LearnerCatalogService::badgeGallery() (the learner's real grants;
// a badge not awarded yet is shown locked, with no invented progress). initBadgeGallery
// (gamification-learner.js) only filters (All / Earned / Recently earned /
// Locked), sorts and switches view, applying the same order and visibility
// to both, and fills the View Details dialog from the badge's data.
// Badge sharing (when the tenant allows it, $shareEnabled): earned badges get a Share button that opens the share
// dialog; $shares holds the learner's live links (public address + each network's share address) by badge id.
// Open Badges 3.0 ($openBadgesEnabled): the same dialog offers the badge as a signed credential to download.
$gmfTitle = 'Badges';
$gmfSubtitle = 'Explore and track your badge collection.';
include __DIR__ . '/partials/_page-open.php';

$filters = ['all' => 'All', 'earned' => 'Earned', 'recent' => 'Recently earned', 'locked' => 'Locked'];
$emptyStates = [
    'all' => ['medal', 'No badges yet', 'Badges you can earn will appear here.'],
    'earned' => ['medal', "You haven't earned any badges yet.", 'Complete courses, quizzes and challenges to start your collection.'],
    'recent' => ['clock', 'No recently earned badges.', 'Badges you earn in the last ' . $recentDays . ' days appear here.'],
    'locked' => ['party-popper', "You've unlocked every available badge.", 'Great work - check back when new badges are added.'],
];
$sorts = ['newest' => 'Newest', 'oldest' => 'Oldest', 'name-asc' => 'Name A–Z', 'name-desc' => 'Name Z–A', 'rarity' => 'Rarity'];
$statusLabel = static fn(array $b): string => $b['earned'] ? ($b['times'] > 1 ? 'Earned ×' . $b['times'] : 'Earned') : ($b['progress'] && $b['progress']['current'] > 0 ? 'In progress' : 'Locked');
// Earned badges show their artwork when they have one; locked ones the muted icon.
$badgeIcon = static function (array $b, string $extra = ''): string {
    if ($b['earned'] && !empty($b['artwork_url'])) {
        return '<span class="gmf-gallery-icon' . $extra . ' gmf-has-artwork" aria-hidden="true"><img src="' . gmf_e($b['artwork_url']) . '" alt=""></span>';
    }
    return '<span class="gmf-gallery-icon' . $extra . ' gmf-pastel-' . gmf_e($b['earned'] ? $b['tone'] : 'slate') . '" aria-hidden="true"><i data-lucide="' . gmf_e($b['icon']) . '"></i>'
        . ($b['earned'] || $extra !== '' ? '' : '<span class="gmf-gallery-icon__lock"><i data-lucide="lock"></i></span>') . '</span>';
};
?>
<?php
$shareEnabled = !empty($shareEnabled);
$openBadgesEnabled = !empty($openBadgesEnabled);
$shares = $shares ?? [];
// the Share button of an earned badge ("Shared" while its link is live)
// (with only Open Badges on, "Download")
$shareButton = static function (array $b, string $extra = '') use ($shareEnabled, $openBadgesEnabled, $shares): string {
    if (!($shareEnabled || $openBadgesEnabled) || !$b['earned']) {
        return '';
    }
    $live = isset($shares[$b['id']]);
    [$icon, $label] = !$shareEnabled ? ['download', 'Download'] : ($live ? ['check', 'Shared'] : ['share-2', 'Share']);
    return '<button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm gmf-badge-share-btn' . $extra . '" data-gmf-badge-share aria-label="' . gmf_e($label . ': ' . $b['name']) . '">'
        . '<i data-lucide="' . $icon . '" aria-hidden="true"></i> <span data-gmf-share-label>' . $label . '</span></button>';
};
?>
<div class="gmf-badge-gallery" data-gmf-badge-gallery data-empty="<?= gmf_e(json_encode($emptyStates)) ?>"<?php if ($shareEnabled): ?> data-gmf-share-endpoint="index.php?r=lms/gamification/badgeshare" data-gmf-csrf="<?= gmf_e($csrfToken ?? '') ?>"<?php endif; ?><?php if ($openBadgesEnabled): ?> data-gmf-ob-endpoint="index.php?r=lms/gamification/openbadge"<?php endif; ?>>
    <div class="gmf-gallery-head">
        <div class="gmf-section-head">
            <h2>Badge gallery</h2>
            <p><?= (int)$counts['earned'] ?> of <?= (int)$counts['all'] ?> badges collected</p>
        </div>
        <div class="gmf-gallery-head__tools">
            <label class="gmf-sr-only" for="gmf-badge-sort">Sort badges</label>
            <select id="gmf-badge-sort" class="gmf-manage-card__filter gmf-gallery-sort" data-gmf-badge-sort>
                <?php foreach ($sorts as $key => $label): ?><option value="<?= gmf_e($key) ?>">Sort by: <?= gmf_e($label) ?></option><?php endforeach; ?>
            </select>
            <div class="gmf-view-toggle" role="group" aria-label="Badge view">
                <button type="button" class="is-active" aria-pressed="true" data-gmf-badge-view="grid" aria-label="Grid view" title="Grid view"><i data-lucide="layout-grid" aria-hidden="true"></i></button>
                <button type="button" aria-pressed="false" data-gmf-badge-view="list" aria-label="List view" title="List view"><i data-lucide="list" aria-hidden="true"></i></button>
            </div>
        </div>
    </div>

    <div class="gmf-filter-pills" role="group" aria-label="Filter badges">
        <?php foreach ($filters as $key => $label): ?>
            <button type="button" class="gmf-filter-pill<?= $key === 'all' ? ' is-active' : '' ?>" aria-pressed="<?= $key === 'all' ? 'true' : 'false' ?>" data-gmf-badge-filter="<?= gmf_e($key) ?>">
                <?= gmf_e($label) ?> <span class="gmf-filter-pill__count"><?= (int)$counts[$key] ?></span>
            </button>
        <?php endforeach; ?>
    </div>

    <ul class="gmf-gallery-grid" data-gmf-badge-grid aria-label="Badges">
        <?php foreach ($badges as $b): ?>
            <li class="gmf-gallery-card<?= $b['earned'] ? '' : ' is-locked' ?>" data-gmf-badge-item data-id="<?= (int)$b['id'] ?>" data-gmf-badge="<?= gmf_e(json_encode($b + ['status' => $statusLabel($b), 'share' => $shares[$b['id']] ?? null])) ?>">
                <div class="gmf-gallery-card__top">
                    <?= $badgeIcon($b) ?>
                    <span class="gmf-chip gmf-rarity-pill <?= gmf_rarity_class($b['rarity']) ?>"><?= gmf_e($b['rarity']) ?></span>
                </div>
                <h3 class="gmf-gallery-card__name"><?= gmf_e($b['name']) ?></h3>
                <p class="gmf-gallery-card__desc"><?= gmf_e($b['description']) ?></p>
                <p class="gmf-gallery-card__req"><i data-lucide="list-checks" aria-hidden="true"></i><span><?= gmf_e($b['requirement']) ?></span></p>
                <div class="gmf-gallery-card__status">
                    <?php if ($b['earned']): ?>
                        <p class="gmf-gallery-earned"><i data-lucide="check" aria-hidden="true"></i> Earned<?= $b['times'] > 1 ? ' ×' . (int)$b['times'] . ', last' : '' ?> <time datetime="<?= gmf_e($b['earned_at']) ?>"><?= gmf_e($b['earned_long']) ?></time></p>
                    <?php elseif ($b['progress']): ?>
                        <p class="gmf-gallery-progress"><?= (int)$b['progress']['current'] ?> / <?= (int)$b['progress']['target'] ?> completed</p>
                        <div class="gmf-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int)$b['progress']['percent'] ?>" aria-label="<?= gmf_e($b['name']) ?> progress"><span style="width:<?= (int)$b['progress']['percent'] ?>%"></span></div>
                    <?php else: ?>
                        <p class="gmf-gallery-progress"><i data-lucide="lock" aria-hidden="true"></i> Locked</p>
                    <?php endif; ?>
                </div>
                <p class="gmf-gallery-card__xp"><?= gmf_e($b['xp_label']) ?></p>
                <?= $shareButton($b, ' gmf-gallery-card__share') ?>
            </li>
        <?php endforeach; ?>
    </ul>

    <div class="gmf-gallery-list" data-gmf-badge-list hidden>
        <table class="gmf-table gmf-gallery-table">
            <thead>
            <tr>
                <th scope="col">Badge</th>
                <th scope="col" class="gmf-gallery-table__rarity">Rarity</th>
                <th scope="col">Status / Progress</th>
                <th scope="col" class="gmf-gallery-table__date">Earned Date</th>
                <th scope="col"><?= gmf_e(\Plugin\Gamification\Services\TerminologyService::current()->xpPlural()) ?> Reward</th>
                <th scope="col" class="gmf-gallery-table__actions"><span class="gmf-sr-only">Actions</span></th>
            </tr>
            </thead>
            <tbody data-gmf-badge-rows>
            <?php foreach ($badges as $b): ?>
                <tr class="<?= $b['earned'] ? '' : 'is-locked' ?>" data-gmf-badge-item data-id="<?= (int)$b['id'] ?>">
                    <td>
                        <div class="gmf-gallery-table__badge">
                            <?= $badgeIcon($b, ' gmf-gallery-icon--sm') ?>
                            <div>
                                <strong><?= gmf_e($b['name']) ?></strong>
                                <span><?= gmf_e($b['description']) ?></span>
                                <span class="gmf-chip gmf-rarity-pill gmf-gallery-table__inline-rarity <?= gmf_rarity_class($b['rarity']) ?>"><?= gmf_e($b['rarity']) ?></span>
                            </div>
                        </div>
                    </td>
                    <td class="gmf-gallery-table__rarity"><span class="gmf-chip gmf-rarity-pill <?= gmf_rarity_class($b['rarity']) ?>"><?= gmf_e($b['rarity']) ?></span></td>
                    <td>
                        <?php if ($b['earned']): ?>
                            <span class="gmf-gallery-earned"><i data-lucide="circle-check" aria-hidden="true"></i> Earned<span class="gmf-gallery-table__inline-date"> &middot; <?= gmf_e($b['earned_short']) ?></span></span>
                        <?php elseif ($b['progress']): ?>
                            <div class="gmf-gallery-table__progress">
                                <span><?= (int)$b['progress']['current'] ?> / <?= (int)$b['progress']['target'] ?> completed</span>
                                <div class="gmf-gallery-table__meter"><div class="gmf-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int)$b['progress']['percent'] ?>" aria-label="<?= gmf_e($b['name']) ?> progress"><span style="width:<?= (int)$b['progress']['percent'] ?>%"></span></div><span><?= (int)$b['progress']['percent'] ?>%</span></div>
                            </div>
                        <?php else: ?>
                            <span class="gmf-gallery-progress"><i data-lucide="lock" aria-hidden="true"></i> Locked</span>
                        <?php endif; ?>
                    </td>
                    <td class="gmf-gallery-table__date"><?= $b['earned'] ? '<time datetime="' . gmf_e($b['earned_at']) . '">' . gmf_e($b['earned_short']) . '</time>' : '<span aria-label="Not earned">&mdash;</span>' ?></td>
                    <td class="gmf-gallery-table__xp"><?= gmf_e($b['xp_label']) ?></td>
                    <td class="gmf-gallery-table__actions"><div class="gmf-gallery-table__buttons"><?= $shareButton($b) ?><button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm" data-gmf-badge-details aria-label="View details: <?= gmf_e($b['name']) ?>">View Details</button></div></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="gmf-card gmf-gallery-empty" data-gmf-badge-empty hidden>
        <span class="gmf-gallery-empty__icon" aria-hidden="true"><i data-lucide="medal" data-gmf-empty-icon></i></span>
        <strong data-gmf-empty-title></strong>
        <p data-gmf-empty-text></p>
    </div>
    <p class="gmf-sr-only" aria-live="polite" data-gmf-badge-status></p>
</div>

<?php gmf_modal_open('gmf-modal-badge-details', 'Badge details'); ?>
<div class="gmf-badge-detail" data-gmf-badge-detail></div>
<?php gmf_modal_close('<button type="button" class="gmf-btn gmf-btn--outline" data-gmf-close-modal>Close</button>'); ?>
<?php if ($shareEnabled || $openBadgesEnabled): ?>
<?php gmf_modal_open('gmf-modal-badge-share', $shareEnabled ? 'Share badge' : 'Download badge'); ?>
<div class="gmf-badge-share" data-gmf-share-body></div>
<?php gmf_modal_close('<button type="button" class="gmf-btn gmf-btn--outline" data-gmf-close-modal>Close</button>'); ?>
<?php endif; ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
