<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
?>
<div class="gmf-page__actions" style="justify-content:flex-end;display:flex;margin-bottom:14px;">
    <button type="button" class="gmf-btn" data-gmf-open-modal="gmf-modal-achievement"><i data-lucide="plus" aria-hidden="true"></i> Create Achievement</button>
</div>
<div class="gmf-filters">
    <input type="search" placeholder="Search achievements&hellip;" aria-label="Search achievements">
    <select aria-label="Filter by status"><option>All statuses</option><option>Active</option><option>Disabled</option></select>
</div>
<div class="gmf-grid gmf-grid--2">
    <?php foreach ($achievements as $a): $pct = $a['target'] ? min(100, round(($a['current'] / $a['target']) * 100)) : 0; ?>
        <div class="gmf-ach-card">
            <span class="gmf-ach-card__icon"><i data-lucide="<?= gmf_e($a['icon']) ?>" aria-hidden="true"></i></span>
            <div class="gmf-ach-card__body">
                <div style="display:flex;justify-content:space-between;gap:8px;">
                    <div class="gmf-ach-card__title"><?= gmf_e($a['name']) ?></div>
                    <span class="gmf-chip <?= gmf_status_class($a['status']) ?>"><?= gmf_e($a['status']) ?></span>
                </div>
                <p class="gmf-ach-card__desc"><?= gmf_e($a['description']) ?></p>
                <div class="gmf-progress gmf-progress--sm"><div class="gmf-progress__bar" style="width:<?= $pct ?>%"></div></div>
                <div class="gmf-ach-card__progress-label"><span>Example progress: <?= (int)$a['current'] ?> / <?= (int)$a['target'] ?></span><span class="gmf-xp-pill">+<?= (int)$a['xp_reward'] ?> XP</span></div>
                <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" style="margin-top:10px;" data-gmf-open-modal="gmf-modal-achievement">Edit</button>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php gmf_modal_open('gmf-modal-achievement', 'Achievement'); ?>
<form data-gmf-demo-form="Achievement saved">
    <div class="gmf-field"><label>Name</label><input type="text" placeholder="e.g. Complete 10 Courses"></div>
    <div class="gmf-field"><label>Description</label><textarea rows="2"></textarea></div>
    <div class="gmf-field-row">
        <div class="gmf-field"><label>Target (progress goal)</label><input type="number" min="1" value="10"></div>
        <div class="gmf-field"><label>XP reward</label><input type="number" min="0" step="10" value="500"></div>
    </div>
    <div class="gmf-field"><label>Linked badge (optional)</label>
        <select><option value="">No linked badge</option><?php foreach ($badges as $b): ?><option><?= gmf_e($b['name']) ?></option><?php endforeach; ?></select>
    </div>
    <div class="gmf-toggle-row"><div><strong>Active</strong><span>Achievement is tracked for learners</span></div><label class="gmf-switch"><input type="checkbox" checked><span class="gmf-switch__track"></span></label></div>
    <div class="gmf-modal__foot" style="padding:16px 0 0;border-top:none;">
        <button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button>
        <button class="gmf-btn" type="submit">Save Achievement</button>
    </div>
</form>
<?php gmf_modal_close(); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
