<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';

// The auditable ledger: one Transactions card (no stat cards) with search,
// status / reward type / tenant / date-range filters, sorting, paging,
// CSV export of the filtered rows and a read-only Inspect dialog - all
// client-side (initTransactionsLedger in gamification-admin.js) over each
// row's data-gmf-transaction JSON from GamificationMockData::transactionLedger().
$statuses = ['Granted', 'Skipped', 'Reversed'];
$rewardTypes = ['XP', 'Badge', 'Achievement'];
$tenants = array_values(array_unique(array_column($transactions, 'tenant')));
$perPage = (int)$transactionsPerPage;
$count = count($transactions);
$rewardIcon = ['Badge' => 'award', 'Achievement' => 'trophy'];
?>
<section class="gmf-card gmf-manage-card gmf-ledger" aria-labelledby="gmf-ledger-title">
    <div class="gmf-card__header gmf-manage-card__header">
        <div>
            <h3 id="gmf-ledger-title">Transactions</h3>
            <p>Track all XP, badge and achievement activity across learners.</p>
        </div>
        <div class="gmf-ledger__actions">
            <button type="button" class="gmf-btn gmf-btn--outline" data-gmf-ledger-export><i data-lucide="download" aria-hidden="true"></i> Export</button>
            <div class="gmf-row-menu-wrap">
                <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--icon" data-gmf-ledger-more aria-haspopup="true" aria-expanded="false" aria-label="More ledger actions"><i data-lucide="ellipsis-vertical" aria-hidden="true"></i></button>
                <ul class="dropdown-menu gmf-row-menu" role="menu" aria-label="More ledger actions">
                    <li role="none"><button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-ledger-menu="reset"><i data-lucide="rotate-ccw" aria-hidden="true"></i> <span>Clear filters</span></button></li>
                    <li role="none"><button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-ledger-menu="refresh"><i data-lucide="refresh-cw" aria-hidden="true"></i> <span>Refresh ledger</span></button></li>
                </ul>
            </div>
        </div>
    </div>

    <div class="gmf-manage-card__tools gmf-list-toolbar gmf-ledger__toolbar">
        <label class="gmf-search-field">
            <i data-lucide="search" aria-hidden="true"></i>
            <input type="search" id="gmf-ledger-search" placeholder="Search by learner, source or rule&hellip;" aria-label="Search by learner, source or rule" autocomplete="off">
        </label>
        <select id="gmf-ledger-status" class="gmf-manage-card__filter" aria-label="Filter by status">
            <option value="">All statuses</option>
            <?php foreach ($statuses as $status): ?><option value="<?= gmf_e($status) ?>"><?= gmf_e($status) ?></option><?php endforeach; ?>
        </select>
        <select id="gmf-ledger-type" class="gmf-manage-card__filter" aria-label="Filter by reward type">
            <option value="">All reward types</option>
            <?php foreach ($rewardTypes as $type): ?><option value="<?= gmf_e($type) ?>"><?= gmf_e($type) ?></option><?php endforeach; ?>
        </select>
        <select id="gmf-ledger-tenant" class="gmf-manage-card__filter" aria-label="Filter by tenant">
            <option value="">All tenants</option>
            <?php foreach ($tenants as $tenant): ?><option value="<?= gmf_e($tenant) ?>"><?= gmf_e($tenant) ?></option><?php endforeach; ?>
        </select>
        <div class="gmf-date-range" role="group" aria-label="Date range">
            <i data-lucide="calendar" aria-hidden="true"></i>
            <input type="date" id="gmf-ledger-from" aria-label="Start date">
            <span aria-hidden="true">&ndash;</span>
            <input type="date" id="gmf-ledger-to" aria-label="End date">
        </div>
        <div class="gmf-list-toolbar__sort">
            <select id="gmf-ledger-sort" class="gmf-manage-card__filter" aria-label="Sort transactions">
                <option value="newest">Sort by: Newest</option>
                <option value="oldest">Sort by: Oldest</option>
                <option value="highest">Sort by: Highest reward</option>
                <option value="lowest">Sort by: Lowest reward</option>
            </select>
        </div>
    </div>

    <div class="gmf-table-wrap" data-gmf-ledger-wrap>
        <table class="gmf-table gmf-ledger-table" data-gmf-ledger-table data-per-page="<?= $perPage ?>">
            <thead>
            <tr>
                <th scope="col">Learner</th><th scope="col">Reward</th><th scope="col">Source</th><th scope="col">Rule</th>
                <th scope="col">Tenant</th><th scope="col">Status</th><th scope="col">Date</th><th scope="col" class="gmf-table__actions-col">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($transactions as $i => $t):
                $negative = $t['amount'] !== null && $t['amount'] < 0;
                $pillTone = $t['reward_type'] === 'XP' ? ($negative ? 'negative' : 'xp') : strtolower($t['reward_type']); ?>
                <tr data-gmf-transaction-row data-gmf-transaction="<?= gmf_e(json_encode($t)) ?>"<?= $i >= $perPage ? ' hidden' : '' ?>>
                    <td data-label="Learner">
                        <span class="gmf-learner-cell">
                            <span class="gmf-avatar" aria-hidden="true"><?= gmf_e($t['initials']) ?></span>
                            <span class="gmf-cell-stack"><strong><?= gmf_e($t['learner']) ?></strong><span><?= gmf_e($t['department']) ?></span></span>
                        </span>
                    </td>
                    <td data-label="Reward"><span class="gmf-reward-pill gmf-reward-pill--<?= $pillTone ?>"><?php if (isset($rewardIcon[$t['reward_type']])): ?><i data-lucide="<?= $rewardIcon[$t['reward_type']] ?>" aria-hidden="true"></i><?php endif; ?><?= gmf_e($t['reward']) ?></span></td>
                    <td data-label="Source"><?= gmf_e($t['source']) ?></td>
                    <td data-label="Rule" class="gmf-ledger-table__rule"><span title="<?= gmf_e($t['rule']) ?>"><?= gmf_e($t['rule']) ?></span></td>
                    <td data-label="Tenant"><?= gmf_e($t['tenant']) ?></td>
                    <td data-label="Status"><span class="gmf-chip gmf-chip--dot <?= gmf_status_class($t['status']) ?>"><?= gmf_e($t['status']) ?></span></td>
                    <td data-label="Date" class="gmf-ledger-table__date"><?= gmf_e($t['at']) ?></td>
                    <td data-label="Actions" class="gmf-table__actions-col">
                        <div class="gmf-table-actions">
                            <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-transaction-inspect aria-label="Inspect transaction <?= (int)$t['id'] ?> for <?= gmf_e($t['learner']) ?>">Inspect</button>
                            <div class="gmf-row-menu-wrap">
                                <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" data-gmf-row-menu-trigger aria-haspopup="true" aria-expanded="false" aria-label="More actions for transaction <?= (int)$t['id'] ?>"><i data-lucide="ellipsis-vertical" aria-hidden="true"></i></button>
                                <ul class="dropdown-menu gmf-row-menu" role="menu" aria-label="More actions">
                                    <?php if ($t['learner_id']): ?><li role="none"><a class="dropdown-item w-p100" role="menuitem" href="index.php?r=adm/gamification/learners&amp;id=<?= (int)$t['learner_id'] ?>"><i data-lucide="user-round" aria-hidden="true"></i> <span>View learner profile</span></a></li><?php endif; ?>
                                    <li role="none"><button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-transaction-copy><i data-lucide="copy" aria-hidden="true"></i> <span>Copy transaction ID</span></button></li>
                                </ul>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div data-gmf-ledger-empty hidden>
        <?php gmf_empty_state('receipt-text', 'No transactions found', 'No activity matches the current search and filters.', '<button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm" data-gmf-ledger-reset>Clear filters</button>'); ?>
    </div>
    <div class="gmf-table-footer">
        <span class="gmf-table-footer__count" data-gmf-ledger-count aria-live="polite">Showing 1&ndash;<?= min($perPage, $count) ?> of <?= number_format($count) ?> transactions</span>
        <nav class="gmf-pagination gmf-pagination--compact" aria-label="Transactions pagination" data-gmf-ledger-pager></nav>
    </div>
</section>

<?php
// Read-only Transaction Details (initTransactionsLedger fills every value
// from the inspected row). Not static: the backdrop, Escape, X and Close
// all close it - there is nothing to lose.
gmf_modal_open('gmf-modal-transaction', 'Transaction Details', ' ', '', 'gmf-modal--transaction');
?>
<div class="gmf-transaction-learner">
    <span class="gmf-avatar gmf-avatar--lg" data-gmf-transaction-initials aria-hidden="true"></span>
    <div><strong data-gmf-transaction-learner></strong><span data-gmf-transaction-department></span></div>
</div>
<dl class="gmf-transaction-facts" data-gmf-transaction-facts></dl>
<div class="gmf-callout gmf-callout--info gmf-transaction-conditions">
    <span class="gmf-callout__icon" aria-hidden="true"><i data-lucide="info"></i></span>
    <div><strong>Conditions evaluated</strong><ul data-gmf-transaction-conditions></ul></div>
</div>
<?php gmf_modal_close('<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Close</button>'); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
