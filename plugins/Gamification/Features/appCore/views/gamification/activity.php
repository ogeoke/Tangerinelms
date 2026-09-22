<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
?>
<div class="gmf-filters">
    <input type="search" placeholder="Search by learner&hellip;" aria-label="Search transactions">
    <select aria-label="Filter by status"><option>All statuses</option><option>Granted</option><option>Skipped</option><option>Reversed</option></select>
    <select aria-label="Filter by reward type"><option>All reward types</option><option>XP</option><option>Badge</option></select>
</div>
<?php if ($transactions): ?>
<div class="gmf-table-wrap">
    <table class="gmf-table">
        <thead><tr><th>Learner</th><th>Reward</th><th>Source</th><th>Rule</th><th>Tenant</th><th>Status</th><th>Date</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($transactions as $t): ?>
            <tr>
                <td data-label="Learner"><?= gmf_e($t['learner']) ?></td>
                <td data-label="Reward"><span class="gmf-xp-pill<?= str_starts_with($t['reward'], '-') ? ' gmf-xp-pill--negative' : '' ?>"><?= gmf_e($t['reward']) ?></span></td>
                <td data-label="Source"><?= gmf_e($t['source']) ?></td>
                <td data-label="Rule"><?= gmf_e($t['rule']) ?></td>
                <td data-label="Tenant"><?= gmf_e($t['tenant']) ?></td>
                <td data-label="Status"><span class="gmf-chip <?= gmf_status_class($t['status']) ?>"><?= gmf_e($t['status']) ?></span></td>
                <td data-label="Date"><?= gmf_e($t['at']) ?></td>
                <td data-label=""><button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-open-modal="gmf-modal-inspect-<?= (int)$t['id'] ?>">Inspect</button></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<nav class="gmf-pagination" aria-label="Pagination"><span class="is-active">1</span><span>2</span><span>3</span></nav>
<?php foreach ($transactions as $t):
    gmf_modal_open('gmf-modal-inspect-' . (int)$t['id'], 'Transaction Detail', $t['learner'] . ' — ' . $t['reward']); ?>
    <dl class="gmf-wizard__review">
        <dt>Triggering event</dt><dd><?= gmf_e($t['source']) ?></dd>
        <dt>Rule</dt><dd><?= gmf_e($t['rule']) ?></dd>
        <dt>Tenant</dt><dd><?= gmf_e($t['tenant']) ?></dd>
        <dt>Status</dt><dd><span class="gmf-chip <?= gmf_status_class($t['status']) ?>"><?= gmf_e($t['status']) ?></span></dd>
        <dt>Conditions evaluated</dt>
        <dd><ul style="margin:4px 0 0;padding-left:18px;"><?php foreach ($t['evaluated_conditions'] as $c): ?><li><?= gmf_e($c) ?></li><?php endforeach; ?></ul></dd>
    </dl>
    <?php gmf_modal_close($t['status'] !== 'Reversed' ? '<button type="button" class="gmf-btn gmf-btn--danger">Reverse Transaction</button>' : ''); ?>
<?php endforeach; ?>
<?php else: ?>
    <?php gmf_empty_state('list-x', 'No transactions yet', 'Try clearing your filters.'); ?>
<?php endif; ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
