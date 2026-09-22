<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
?>
<div class="gmf-page__actions" style="justify-content:flex-end;display:flex;margin-bottom:14px;">
    <button type="button" class="gmf-btn" data-gmf-open-modal="gmf-modal-level"><i data-lucide="plus" aria-hidden="true"></i> Create Level</button>
</div>
<div class="gmf-table-wrap">
    <table class="gmf-table">
        <thead><tr><th>#</th><th>Level</th><th>Minimum XP</th><th>Description</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($levels as $level): ?>
            <tr>
                <td data-label="#"><?= (int)$level['number'] ?></td>
                <td data-label="Level"><span class="gmf-avatar"><i data-lucide="<?= gmf_e($level['icon']) ?>" aria-hidden="true" style="width:16px;height:16px;"></i></span> <strong><?= gmf_e($level['name']) ?></strong></td>
                <td data-label="Minimum XP"><?= number_format($level['min_xp']) ?> XP</td>
                <td data-label="Description"><?= gmf_e($level['description']) ?></td>
                <td data-label="Status"><span class="gmf-chip gmf-chip--status-active">Active</span></td>
                <td data-label="" class="gmf-table__actions">
                    <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" title="Move up"><i data-lucide="arrow-up" aria-hidden="true"></i></button>
                    <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" title="Move down"><i data-lucide="arrow-down" aria-hidden="true"></i></button>
                    <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-open-modal="gmf-modal-level">Edit</button>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php gmf_modal_open('gmf-modal-level', 'Level'); ?>
<form data-gmf-demo-form="Level saved">
    <div class="gmf-field-row">
        <div class="gmf-field"><label>Level number</label><input type="number" min="1" value="<?= count($levels) + 1 ?>"></div>
        <div class="gmf-field"><label>Name</label><input type="text" placeholder="e.g. Champion"></div>
    </div>
    <div class="gmf-field"><label>Minimum XP</label><input type="number" min="0" step="50" value="0"></div>
    <div class="gmf-field"><label>Icon (Lucide name)</label><input type="text" value="star"></div>
    <div class="gmf-field"><label>Description</label><textarea rows="2"></textarea></div>
    <div class="gmf-toggle-row"><div><strong>Active</strong><span>Learners can reach this level</span></div><label class="gmf-switch"><input type="checkbox" checked><span class="gmf-switch__track"></span></label></div>
    <div class="gmf-modal__foot" style="padding:16px 0 0;border-top:none;">
        <button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button>
        <button class="gmf-btn" type="submit">Save Level</button>
    </div>
</form>
<?php gmf_modal_close(); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
