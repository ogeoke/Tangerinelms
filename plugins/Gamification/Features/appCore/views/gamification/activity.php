<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';

// The auditable ledger (M8a): one Transactions card (no stat cards). The
// rows are the tenant's persisted reward records - XP ledger entries, badge
// grants and achievement unlocks (TransactionService) - searched, filtered,
// sorted and paged in the database; every control is a GET form or link
// (r=adm/gamification/activity&q=&status=&type=&from=&to=&sort=&page=).
// Export downloads the CSV of the whole filtered set from the server
// (op=export); Inspect loads one transaction's details (op=inspect).
// initTransactionsLedger (gamification-admin.js) only submits the form and
// fills the dialog. Skipped rule outcomes are the Event Log's, not here.
$rows = $ledger['rows'];
$lq = $ledger['query'];
$ledgerUrl = static function (array $change = []) use ($lq): string {
    $q = array_merge(['q' => $lq['q'], 'status' => $lq['status'], 'type' => $lq['type'], 'from' => $lq['from'], 'to' => $lq['to'], 'sort' => $lq['sort'], 'page' => $lq['page']], $change);
    $q = array_filter($q, static fn($v, $k) => $v !== '' && $v !== null && !($k === 'sort' && $v === 'newest') && !($k === 'page' && (int)$v === 1), ARRAY_FILTER_USE_BOTH);
    return gmf_query_url('adm/gamification/activity', $q);
};
$filtered = $lq['q'] !== '' || $lq['status'] !== '' || $lq['type'] !== '' || $lq['from'] !== '' || $lq['to'] !== '';
?>
<section class="gmf-card gmf-manage-card gmf-ledger" aria-labelledby="gmf-ledger-title" data-gmf-ledger data-gmf-inspect-endpoint="index.php?r=adm/gamification/activity&amp;op=inspect">
    <div class="gmf-card__header gmf-manage-card__header">
        <div>
            <h3 id="gmf-ledger-title">Transactions</h3>
            <p>Track all <?= gmf_e(\Plugin\Gamification\Services\TerminologyService::current()->xpPlural()) ?>, badge and achievement activity across learners.</p>
        </div>
        <div class="gmf-ledger__actions">
            <a class="gmf-btn gmf-btn--outline" href="<?= gmf_e($ledgerUrl(['page' => 1, 'op' => 'export'])) ?>" data-gmf-ledger-export download><i data-lucide="download" aria-hidden="true"></i> Export</a>
            <div class="gmf-row-menu-wrap">
                <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--icon" data-gmf-ledger-more aria-haspopup="true" aria-expanded="false" aria-label="More ledger actions"><i data-lucide="ellipsis-vertical" aria-hidden="true"></i></button>
                <ul class="dropdown-menu gmf-row-menu" role="menu" aria-label="More ledger actions">
                    <li role="none"><a class="dropdown-item w-p100" role="menuitem" href="index.php?r=adm/gamification/activity" data-gmf-ledger-menu="reset"><i data-lucide="rotate-ccw" aria-hidden="true"></i> <span>Clear filters</span></a></li>
                    <li role="none"><a class="dropdown-item w-p100" role="menuitem" href="<?= gmf_e($ledgerUrl()) ?>" data-gmf-ledger-menu="refresh"><i data-lucide="refresh-cw" aria-hidden="true"></i> <span>Refresh ledger</span></a></li>
                </ul>
            </div>
        </div>
    </div>

    <form class="gmf-toolbar" method="get" action="index.php" role="search" data-gmf-ledger-filters>
        <input type="hidden" name="r" value="adm/gamification/activity">
        <div class="gmf-toolbar__row">
            <label class="gmf-search-field">
                <i data-lucide="search" aria-hidden="true"></i>
                <input type="search" id="gmf-ledger-search" name="q" value="<?= gmf_e($lq['q']) ?>" placeholder="Search by learner, source or rule&hellip;" aria-label="Search by learner, source or rule" autocomplete="off" maxlength="100">
            </label>
            <select id="gmf-ledger-status" name="status" class="gmf-manage-card__filter" aria-label="Filter by status">
                <option value="">All statuses</option>
                <?php foreach ($ledgerOptions['statuses'] as $value => $label): ?><option value="<?= gmf_e($value) ?>"<?= $value === $lq['status'] ? ' selected' : '' ?>><?= gmf_e($label) ?></option><?php endforeach; ?>
            </select>
            <select id="gmf-ledger-type" name="type" class="gmf-manage-card__filter" aria-label="Filter by reward type">
                <option value="">All reward types</option>
                <?php foreach ($ledgerOptions['types'] as $value => $label): ?><option value="<?= gmf_e($value) ?>"<?= $value === $lq['type'] ? ' selected' : '' ?>><?= gmf_e($label) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="gmf-toolbar__row gmf-toolbar__row--fit">
            <div class="gmf-date-range" role="group" aria-label="Date range">
                <i data-lucide="calendar" aria-hidden="true"></i>
                <input type="date" id="gmf-ledger-from" name="from" value="<?= gmf_e($lq['from']) ?>" aria-label="Start date">
                <span aria-hidden="true">&ndash;</span>
                <input type="date" id="gmf-ledger-to" name="to" value="<?= gmf_e($lq['to']) ?>" aria-label="End date">
            </div>
            <select id="gmf-ledger-sort" name="sort" class="gmf-manage-card__filter gmf-toolbar__sort" aria-label="Sort transactions">
                <?php foreach ($ledgerOptions['sorts'] as $value => $label): ?><option value="<?= gmf_e($value) ?>"<?= $value === $lq['sort'] ? ' selected' : '' ?>><?= gmf_e($label) ?></option><?php endforeach; ?>
            </select>
            <button type="submit" class="gmf-sr-only">Apply filters</button>
        </div>
    </form>

    <div class="gmf-table-wrap" data-gmf-ledger-wrap<?= $rows ? '' : ' hidden' ?>>
        <table class="gmf-table gmf-ledger-table" data-gmf-ledger-table>
            <thead>
            <tr>
                <th scope="col">Learner</th><th scope="col">Reward</th><th scope="col">Source</th><th scope="col">Rule</th>
                <th scope="col">Status</th><th scope="col">Date</th><th scope="col" class="gmf-table__actions-col">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $t): ?>
                <tr data-gmf-transaction-row data-gmf-transaction-key="<?= gmf_e($t['key']) ?>" data-gmf-transaction-id="<?= gmf_e($t['id']) ?>">
                    <td data-label="Learner">
                        <span class="gmf-learner-cell">
                            <span class="gmf-avatar" aria-hidden="true"><?= gmf_e($t['initials']) ?></span>
                            <span class="gmf-cell-stack"><strong><?= gmf_e($t['learner']) ?></strong></span>
                        </span>
                    </td>
                    <td data-label="Reward"><?= gmf_reward_pill($t['reward']) ?></td>
                    <td data-label="Source"><?= gmf_e($t['source']) ?></td>
                    <td data-label="Rule" class="gmf-ledger-table__rule"><span title="<?= gmf_e($t['rule']) ?>"><?= gmf_e($t['rule']) ?></span></td>
                    <td data-label="Status"><span class="gmf-chip gmf-chip--dot <?= gmf_status_class($t['status']) ?>"><?= gmf_e($t['status']) ?></span></td>
                    <td data-label="Date" class="gmf-ledger-table__date"><?= gmf_e($t['at']) ?></td>
                    <td data-label="Actions" class="gmf-table__actions-col">
                        <div class="gmf-table-actions">
                            <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-transaction-inspect aria-label="Inspect transaction <?= gmf_e($t['id']) ?> for <?= gmf_e($t['learner']) ?>">Inspect</button>
                            <div class="gmf-row-menu-wrap">
                                <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" data-gmf-row-menu-trigger aria-haspopup="true" aria-expanded="false" aria-label="More actions for transaction <?= gmf_e($t['id']) ?>"><i data-lucide="ellipsis-vertical" aria-hidden="true"></i></button>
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
    <?php if (!$rows): ?>
        <div data-gmf-ledger-empty>
            <?php if ($filtered): ?>
                <?php gmf_empty_state('receipt-text', 'No transactions found', 'No activity matches the current search and filters.', '<a class="gmf-btn gmf-btn--outline gmf-btn--sm" href="index.php?r=adm/gamification/activity" data-gmf-ledger-reset>Clear filters</a>'); ?>
            <?php else: ?>
                <?php gmf_empty_state('receipt-text', 'No transactions yet', 'Rewards appear here as learners earn them.'); ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <div class="gmf-table-footer">
        <span class="gmf-table-footer__count" data-gmf-ledger-count aria-live="polite"><?= $ledger['total'] ? 'Showing ' . number_format($ledger['from']) . '&ndash;' . number_format($ledger['to']) . ' of ' . number_format($ledger['total']) . ($ledger['total'] === 1 ? ' transaction' : ' transactions') : 'Showing 0 of 0 transactions' ?></span>
        <?php if ($ledger['pages'] > 1):
            [$page, $pages] = [$ledger['page'], $ledger['pages']];
            $window = array_unique(array_filter([1, $page - 1, $page, $page + 1, $pages], static fn($p) => $p >= 1 && $p <= $pages));
            sort($window); ?>
            <nav class="gmf-pagination gmf-pagination--compact" aria-label="Transactions pagination" data-gmf-ledger-pager>
                <?php if ($page > 1): ?><a href="<?= gmf_e($ledgerUrl(['page' => $page - 1])) ?>" aria-label="Previous page"><i data-lucide="chevron-left" aria-hidden="true"></i></a><?php else: ?><span class="is-disabled" aria-hidden="true"><i data-lucide="chevron-left"></i></span><?php endif; ?>
                <?php $prev = 0; foreach ($window as $p): ?>
                    <?php if ($p - $prev > 1): ?><span class="gmf-pagination__gap" aria-hidden="true">&hellip;</span><?php endif; ?>
                    <a href="<?= gmf_e($ledgerUrl(['page' => $p])) ?>" class="<?= $p === $page ? 'is-active' : '' ?>"<?= $p === $page ? ' aria-current="page"' : '' ?> aria-label="Page <?= $p ?>"><?= $p ?></a>
                <?php $prev = $p; endforeach; ?>
                <?php if ($page < $pages): ?><a href="<?= gmf_e($ledgerUrl(['page' => $page + 1])) ?>" aria-label="Next page"><i data-lucide="chevron-right" aria-hidden="true"></i></a><?php else: ?><span class="is-disabled" aria-hidden="true"><i data-lucide="chevron-right"></i></span><?php endif; ?>
            </nav>
        <?php endif; ?>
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
    <div><strong data-gmf-transaction-learner></strong></div>
</div>
<dl class="gmf-transaction-facts" data-gmf-transaction-facts></dl>
<div class="gmf-callout gmf-callout--info gmf-transaction-conditions">
    <span class="gmf-callout__icon" aria-hidden="true"><i data-lucide="info"></i></span>
    <div><strong>Conditions evaluated</strong><ul data-gmf-transaction-conditions></ul></div>
</div>
<?php gmf_modal_close('<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Close</button>'); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
