<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
?>
<div class="gmf-page__actions" style="justify-content:flex-end;display:flex;margin-bottom:14px;">
    <button type="button" class="gmf-btn" data-gmf-open-modal="gmf-modal-rule"><i data-lucide="plus" aria-hidden="true"></i> Create Rule</button>
</div>
<div class="gmf-filters">
    <input type="search" placeholder="Search rules&hellip;" aria-label="Search rules">
    <select aria-label="Filter by status"><option>All statuses</option><option>Active</option><option>Disabled</option></select>
</div>
<?php if ($rules): ?>
<div class="gmf-table-wrap">
    <table class="gmf-table">
        <thead><tr><th>Rule</th><th>Trigger</th><th>Reward</th><th>Frequency</th><th>Times Triggered</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rules as $rule): ?>
            <tr>
                <td data-label="Rule"><strong><?= gmf_e($rule['name']) ?></strong><br><span class="gmf-muted" style="font-size:12px;">IF <?= gmf_e($rule['conditions_summary']) ?></span></td>
                <td data-label="Trigger"><span class="gmf-chip">WHEN <?= gmf_e($rule['trigger']) ?></span></td>
                <td data-label="Reward"><?= gmf_e($rule['reward_summary']) ?></td>
                <td data-label="Frequency"><?= gmf_e($rule['frequency']) ?></td>
                <td data-label="Times Triggered"><?= number_format($rule['times_triggered']) ?></td>
                <td data-label="Status"><span class="gmf-chip <?= gmf_status_class($rule['status']) ?>"><?= gmf_e($rule['status']) ?></span></td>
                <td data-label="" class="gmf-table__actions">
                    <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-open-modal="gmf-modal-rule">Edit</button>
                    <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm"><?= $rule['status'] === 'Active' ? 'Disable' : 'Enable' ?></button>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
    <?php gmf_empty_state('workflow', 'No rules yet', 'Create your first rule to start awarding XP and badges automatically.', '<button type="button" class="gmf-btn" data-gmf-open-modal="gmf-modal-rule">Create Rule</button>'); ?>
<?php endif; ?>

<?php
gmf_modal_open('gmf-modal-rule', 'Rule Builder', 'Non-developer friendly WHEN / IF / THEN reward rule. This preview does not save to the database.', 'lg');
$badgeNames = array_column($badges, 'name');
?>
<div class="gmf-field"><label for="gmf-rule-name">Rule name</label><input type="text" id="gmf-rule-name" value="New reward rule"></div>
<div class="gmf-rule-builder" data-gmf-rule-builder data-fields='<?= gmf_e(json_encode($fields)) ?>' data-operators='<?= gmf_e(json_encode($operators)) ?>' data-badges='<?= gmf_e(json_encode($badgeNames)) ?>'>
    <div class="gmf-rule-row">
        <span class="gmf-rule-row__label">WHEN</span>
        <select data-gmf-rule-event>
            <?php foreach ($events as $event): ?><option><?= gmf_e($event) ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="gmf-rule-row" style="align-items:flex-start;">
        <span class="gmf-rule-row__label">IF</span>
        <div style="flex:1;min-width:220px;">
            <div data-gmf-rule-conditions></div>
            <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm" data-gmf-add-condition><i data-lucide="plus" aria-hidden="true"></i> Add Condition</button>
        </div>
    </div>
    <div class="gmf-rule-row" style="align-items:flex-start;">
        <span class="gmf-rule-row__label">THEN</span>
        <div style="flex:1;min-width:220px;">
            <div data-gmf-rule-rewards></div>
            <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm" data-gmf-add-reward><i data-lucide="plus" aria-hidden="true"></i> Add Reward</button>
        </div>
    </div>
    <div class="gmf-rule-summary" data-gmf-rule-summary></div>
</div>
<div class="gmf-field-row" style="margin-top:14px;">
    <div class="gmf-field"><label>Frequency</label><select><option>Once</option><option>Once per course</option><option selected>Once per day</option><option>Once per achievement</option><option>Repeatable</option></select></div>
    <div class="gmf-field"><label>Max per learner</label><input type="number" min="0" placeholder="Unlimited"></div>
    <div class="gmf-field"><label>Cooldown (hours)</label><input type="number" min="0" placeholder="0"></div>
</div>
<?php gmf_modal_close('<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button><button type="button" class="gmf-btn" data-gmf-rule-save>Save Rule</button>'); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
