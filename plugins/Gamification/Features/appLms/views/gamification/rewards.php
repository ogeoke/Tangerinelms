<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
// Learner Rewards marketplace: the points summary, the reward cards (search + type filter), the learner's own requests
// and the gifts earned in challenges. Every figure and every "can I redeem this" answer comes from the backend
// (RedemptionService / LearnerRewardsService); this page only presents them. Redeeming and cancelling are normal form
// posts (CSRF-checked, own learner only) and the server re-validates everything.
$gmfTitle = 'Rewards';
$gmfSubtitle = 'Redeem your points for rewards, and see the gifts you earned in challenges.';
include __DIR__ . '/partials/_page-open.php';
$points = \Plugin\Gamification\Services\TerminologyService::current()->xpPlural();
$types = \Plugin\Gamification\Services\RewardCatalogService::TYPES;
$json = static fn(array $a): string => gmf_e(json_encode($a, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG));
?>
<div class="gmf-rwl" data-gmf-rwl data-csrf="<?= gmf_e($csrfToken) ?>" data-action="index.php?r=lms/gamification/rewards" data-points="<?= gmf_e($points) ?>" data-available="<?= (int)$summary['available'] ?>">
<?php if (!empty($flash)): ?>
    <div class="gmf-notice gmf-notice--<?= $flash['type'] === 'error' ? 'error' : 'success' ?>" role="status"><?= gmf_e($flash['message']) ?></div>
<?php endif; ?>

<section class="gmf-rwl-summary" aria-labelledby="gmf-rwl-points">
    <div class="gmf-rwl-summary__main">
        <span class="gmf-rwl-summary__icon" aria-hidden="true"><i data-lucide="star"></i></span>
        <div><h2 id="gmf-rwl-points">Your points</h2><strong class="gmf-rwl-summary__value" data-gmf-rwl-available><?= gmf_e($summary['available_label']) ?></strong>
            <span class="gmf-rwl-summary__label">available to spend</span></div>
    </div>
    <dl class="gmf-rwl-summary__stats">
        <div><dt><i data-lucide="hourglass" aria-hidden="true"></i> Reserved on rewards</dt><dd><?= number_format($summary['reserved']) ?> <?= gmf_e($points) ?></dd></div>
        <div><dt><i data-lucide="award" aria-hidden="true"></i> Total earned</dt><dd><?= number_format($summary['earned']) ?> <?= gmf_e($points) ?></dd></div>
    </dl>
    <p class="gmf-rwl-summary__note">Spending points on rewards never lowers your level or leaderboard rank.<?= $summary['spent'] > 0 ? ' ' . number_format($summary['spent']) . ' ' . gmf_e($points) . ' already spent on fulfilled rewards.' : '' ?></p>
</section>

<?php
// Rewards, My requests and Gifts from challenges as tabs (initTabs, gamification-core.js); the controller reopens the
// page on My requests after a request was sent or cancelled
$tabs = ['catalogue' => ['Rewards', count($rewards)], 'requests' => ['My requests', count($history)], 'gifts' => ['Gifts from challenges', count($gifts)]];
$panel = static fn(string $key): string => 'role="tabpanel" id="gmf-rwl-panel-' . $key . '" aria-labelledby="gmf-rwl-tab-' . $key . '" data-gmf-tab-panel="rewards" data-gmf-panel="' . $key . '"' . ($key === $tab ? '' : ' hidden');
?>
<div class="gmf-filter-pills" role="tablist" aria-label="Rewards" data-gmf-tabs="rewards">
    <?php foreach ($tabs as $key => [$label, $count]): $on = $key === $tab; ?>
        <button type="button" role="tab" id="gmf-rwl-tab-<?= $key ?>" class="gmf-filter-pill<?= $on ? ' is-active' : '' ?>" aria-selected="<?= $on ? 'true' : 'false' ?>" aria-controls="gmf-rwl-panel-<?= $key ?>" tabindex="<?= $on ? '0' : '-1' ?>" data-gmf-tab="<?= $key ?>">
            <?= gmf_e($label) ?> <span class="gmf-filter-pill__count"><?= (int)$count ?></span>
        </button>
    <?php endforeach; ?>
</div>

<section class="gmf-rwl-card" <?= $panel('catalogue') ?>>
    <div class="gmf-rwl-head">
        <div><p>Use your points to get physical gifts, courses or other rewards.</p></div>
        <div class="gmf-rwl-tools">
            <label class="gmf-search-field"><i data-lucide="search" aria-hidden="true"></i><input type="search" placeholder="Search rewards..." aria-label="Search rewards" autocomplete="off" data-gmf-rwl-search></label>
            <select aria-label="Filter by reward type" data-gmf-rwl-type><option value="">All types</option><?php foreach ($types as $k => $l): ?><option value="<?= gmf_e($k) ?>"><?= gmf_e($l) ?></option><?php endforeach; ?></select>
        </div>
    </div>
    <?php if (!$rewards): ?>
        <div class="gmf-rwl-empty"><i data-lucide="gift" aria-hidden="true"></i><div><strong>No rewards yet</strong><span>Rewards you can redeem with points will appear here.</span></div></div>
    <?php else: ?>
    <div class="gmf-rwl-grid" data-gmf-rwl-grid>
        <?php foreach ($rewards as $r): ?>
            <article class="gmf-rwl-reward<?= $r['can_redeem'] ? '' : ' is-locked' ?>" data-type="<?= gmf_e($r['type']) ?>" data-search="<?= gmf_e(mb_strtolower($r['name'] . ' ' . $r['description'])) ?>" data-gmf-rwl-item="<?= $json($r) ?>">
                <button type="button" class="gmf-rwl-reward__media" data-gmf-rwl-details aria-label="View details of <?= gmf_e($r['name']) ?>">
                    <?php if ($r['image']): ?><img src="<?= gmf_e($r['image']) ?>" alt="" loading="lazy"><?php else: ?><span class="gmf-rwl-reward__noimg"><i data-lucide="gift" aria-hidden="true"></i></span><?php endif; ?>
                    <span class="gmf-rwl-type"><?= gmf_e($r['type_label']) ?></span>
                </button>
                <div class="gmf-rwl-reward__body">
                    <h3><?= gmf_e($r['name']) ?></h3>
                    <?php if ($r['description']): ?><p class="gmf-rwl-reward__desc"><?= gmf_e($r['description']) ?></p><?php endif; ?>
                    <div class="gmf-rwl-meta"><span><i data-lucide="coins" aria-hidden="true"></i> <strong><?= gmf_e($r['points_short']) ?></strong></span><span class="<?= $r['stock_left'] === 0 ? 'is-warn' : '' ?>"><i data-lucide="<?= $r['stock_left'] === null ? 'infinity' : 'package' ?>" aria-hidden="true"></i> <?= gmf_e($r['stock_label']) ?></span></div>
                    <?php if ($r['criteria']): ?><ul class="gmf-rwl-criteria"><?php foreach (array_slice($r['criteria'], 0, 2) as $line): ?><li><?= gmf_e($line) ?></li><?php endforeach; ?></ul><?php endif; ?>
                    <?php if ($r['instructions']): ?><p class="gmf-rwl-howto"><strong>How you get it:</strong> <?= gmf_e($r['instructions']) ?></p><?php endif; ?>
                    <?php if (!$r['can_redeem']): ?><p class="gmf-rwl-reason" role="status"><i data-lucide="info" aria-hidden="true"></i> <?= gmf_e($r['reason']) ?></p><?php endif; ?>
                    <div class="gmf-rwl-reward__actions">
                        <button type="button" class="gmf-btn gmf-btn--block" data-gmf-rwl-redeem<?= $r['can_redeem'] ? '' : ' disabled aria-disabled="true"' ?>><?= $r['can_redeem'] ? 'Redeem reward' : 'Not available' ?></button>
                        <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--block" data-gmf-rwl-details>View details</button>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <div class="gmf-rwl-empty" data-gmf-rwl-none hidden><i data-lucide="search-x" aria-hidden="true"></i><div><strong>No rewards match your search</strong><span>Try a different word or reward type.</span></div></div>
    <?php endif; ?>
</section>

<section class="gmf-rwl-card" <?= $panel('requests') ?> data-gmf-rwl-table="requests">
    <div class="gmf-rwl-head">
        <div><p>Rewards you have redeemed with points.</p></div>
        <div class="gmf-rwl-tools"><select aria-label="Filter requests by status" data-gmf-rwl-status><option value="">All statuses</option><?php foreach (['pending', 'approved', 'ready_for_collection', 'fulfilled', 'rejected', 'cancelled'] as $s): ?><option value="<?= $s ?>"><?= gmf_e(\Plugin\Gamification\Services\RewardStatus::label($s)) ?></option><?php endforeach; ?></select></div>
    </div>
    <?php if (!$history): ?>
        <div class="gmf-rwl-empty"><i data-lucide="package" aria-hidden="true"></i><div><strong>No requests yet</strong><span>When you redeem a reward it will be listed here with its status.</span></div></div>
    <?php else: ?>
    <div class="gmf-rwl-tablewrap"><table class="gmf-rwl-table">
        <thead><tr><th scope="col">Reward</th><th scope="col">Type</th><th scope="col">Points</th><th scope="col">Requested</th><th scope="col">Status</th><th scope="col"><span class="gmf-sr-only">Actions</span></th></tr></thead>
        <tbody>
        <?php foreach ($history as $h): ?>
            <tr data-status="<?= gmf_e($h['status']) ?>" data-gmf-rwl-row data-gmf-rwl-request="<?= $json($h) ?>">
                <td data-label="Reward"><div class="gmf-rwl-cell"><?php if ($h['image']): ?><img class="gmf-rwl-thumb" src="<?= gmf_e($h['image']) ?>" alt="" width="40" height="40" loading="lazy"><?php else: ?><span class="gmf-rwl-thumb gmf-rwl-thumb--empty"><i data-lucide="gift" aria-hidden="true"></i></span><?php endif; ?><div><strong><?= gmf_e($h['name']) ?></strong><span class="gmf-rwl-sub"><?= gmf_e($h['description']) ?></span></div></div></td>
                <td data-label="Type"><?= gmf_e($h['type_label']) ?></td>
                <td data-label="Points"><?= number_format($h['points']) ?><?= $h['released'] ? '<span class="gmf-rwl-sub">returned</span>' : '' ?></td>
                <td data-label="Requested"><?= gmf_e($h['requested']) ?><span class="gmf-rwl-sub"><?= gmf_e($h['requested_time']) ?></span></td>
                <td data-label="Status"><span class="gmf-rwl-badge gmf-rwl-badge--<?= gmf_e($h['status']) ?>"><?= gmf_e($h['status_label']) ?></span></td>
                <td data-label="Actions" class="gmf-rwl-actions"><button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-rwl-view-request>View</button></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <div class="gmf-rwl-empty" data-gmf-rwl-none hidden><i data-lucide="search-x" aria-hidden="true"></i><div><strong>No requests with this status</strong></div></div>
    <div class="gmf-rwl-footer"><span data-gmf-rwl-count></span><label>Rows per page <select data-gmf-rwl-per aria-label="Rows per page"><option>5</option><option selected>10</option><option>25</option></select></label><nav class="gmf-pagination gmf-pagination--compact" aria-label="Requests pagination" data-gmf-rwl-pager></nav></div>
    <?php endif; ?>
</section>

<section class="gmf-rwl-card" <?= $panel('gifts') ?> data-gmf-rwl-table="gifts">
    <div class="gmf-rwl-head">
        <div><p>Rewards you earned by completing challenges. These gifts didn't cost any points.</p></div>
        <div class="gmf-rwl-tools"><select aria-label="Filter gifts by status" data-gmf-rwl-status><option value="">All statuses</option><?php foreach (['qualified', 'awaiting_stock', 'ready_for_collection', 'fulfilled', 'cancelled'] as $s): ?><option value="<?= $s ?>"><?= gmf_e(\Plugin\Gamification\Services\RewardStatus::label($s)) ?></option><?php endforeach; ?></select></div>
    </div>
    <?php if (!$gifts): ?>
        <div class="gmf-rwl-empty"><i data-lucide="trophy" aria-hidden="true"></i><div><strong>No challenge gifts yet</strong><span>Complete a challenge that offers a gift and it will appear here.</span></div></div>
    <?php else: ?>
    <div class="gmf-rwl-tablewrap"><table class="gmf-rwl-table">
        <thead><tr><th scope="col">Challenge</th><th scope="col">Reward</th><th scope="col">Type</th><th scope="col">Awarded</th><th scope="col">Status</th><th scope="col"><span class="gmf-sr-only">Actions</span></th></tr></thead>
        <tbody>
        <?php foreach ($gifts as $g): ?>
            <tr data-status="<?= gmf_e($g['status']) ?>" data-gmf-rwl-row data-gmf-rwl-gift="<?= $json($g) ?>">
                <td data-label="Challenge"><div class="gmf-rwl-cell"><span class="gmf-rwl-thumb gmf-rwl-thumb--trophy"><i data-lucide="trophy" aria-hidden="true"></i></span><strong><?= gmf_e($g['challenge']) ?></strong></div></td>
                <td data-label="Reward"><div class="gmf-rwl-cell"><?php if ($g['image']): ?><img class="gmf-rwl-thumb" src="<?= gmf_e($g['image']) ?>" alt="" width="40" height="40" loading="lazy"><?php else: ?><span class="gmf-rwl-thumb gmf-rwl-thumb--empty"><i data-lucide="gift" aria-hidden="true"></i></span><?php endif; ?><div><strong><?= gmf_e($g['name']) ?></strong><span class="gmf-rwl-sub"><?= gmf_e($g['description']) ?></span></div></div></td>
                <td data-label="Type"><?= gmf_e($g['type_label']) ?></td>
                <td data-label="Awarded"><?= gmf_e($g['awarded']) ?><span class="gmf-rwl-sub"><?= gmf_e($g['awarded_time']) ?></span></td>
                <td data-label="Status"><span class="gmf-rwl-badge gmf-rwl-badge--<?= gmf_e($g['status']) ?>"><?= gmf_e($g['status_label']) ?></span><?php if ($g['status'] === 'awaiting_stock'): ?><span class="gmf-rwl-sub">Waiting for stock</span><?php endif; ?></td>
                <td data-label="Actions" class="gmf-rwl-actions"><button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-rwl-view-gift>View</button></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <div class="gmf-rwl-empty" data-gmf-rwl-none hidden><i data-lucide="search-x" aria-hidden="true"></i><div><strong>No gifts with this status</strong></div></div>
    <div class="gmf-rwl-footer"><span data-gmf-rwl-count></span><label>Rows per page <select data-gmf-rwl-per aria-label="Rows per page"><option>5</option><option selected>10</option><option>25</option></select></label><nav class="gmf-pagination gmf-pagination--compact" aria-label="Gifts pagination" data-gmf-rwl-pager></nav></div>
    <?php endif; ?>
</section>

<dialog class="gmf-rwl-dialog" data-gmf-rwl-dialog aria-labelledby="gmf-rwl-dialog-title">
    <div class="gmf-rwl-dialog__box">
        <header><h2 id="gmf-rwl-dialog-title" data-gmf-rwl-dialog-title></h2><button type="button" class="gmf-rwl-dialog__close" data-gmf-rwl-close aria-label="Close"><i data-lucide="x" aria-hidden="true"></i></button></header>
        <div class="gmf-rwl-dialog__body" data-gmf-rwl-dialog-body></div>
        <footer data-gmf-rwl-dialog-foot></footer>
    </div>
</dialog>
</div>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
