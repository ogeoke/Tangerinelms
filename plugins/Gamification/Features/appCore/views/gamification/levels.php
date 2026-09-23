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
            <tr data-gmf-level-row data-gmf-level-config="<?= gmf_e(json_encode(['id' => $level['id'], 'number' => $level['number'], 'name' => $level['name'], 'min_xp' => $level['min_xp'], 'icon' => $level['icon'], 'description' => $level['description'], 'active' => $level['active']])) ?>">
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

<?php
// One modal for Create and Edit: gamification-admin.js (initLevelForm)
// fills it from the defaults or the row's data-gmf-level-config before it
// opens. The icon field is the shared picker field (gmf_icon_field()).
gmf_modal_open('gmf-modal-level', 'Level', 'Create or edit a level in the learner progression ladder.');
$lastLevel = end($levels);
?>
<form class="gmf-level-form" data-gmf-level-form novalidate
      data-levels="<?= gmf_e(json_encode(array_map(static fn($l) => ['id' => $l['id'], 'number' => $l['number'], 'min_xp' => $l['min_xp']], $levels))) ?>"
      data-defaults="<?= gmf_e(json_encode(['id' => null, 'number' => $lastLevel ? $lastLevel['number'] + 1 : 1, 'name' => '', 'min_xp' => null, 'icon' => 'star', 'description' => '', 'active' => true])) ?>">
    <div class="gmf-field-row">
        <div class="gmf-field">
            <label for="gmf-level-number">Level number <span class="gmf-required" aria-hidden="true">*</span></label>
            <input type="number" id="gmf-level-number" name="number" min="1" step="1" inputmode="numeric" aria-required="true" aria-describedby="gmf-level-number-error" data-gmf-autofocus>
            <p class="gmf-field-error" id="gmf-level-number-error" hidden></p>
        </div>
        <div class="gmf-field">
            <label for="gmf-level-name">Level name <span class="gmf-required" aria-hidden="true">*</span></label>
            <input type="text" id="gmf-level-name" name="name" maxlength="100" placeholder="e.g. Champion" aria-required="true" aria-describedby="gmf-level-name-error">
            <p class="gmf-field-error" id="gmf-level-name-error" hidden></p>
        </div>
    </div>
    <div class="gmf-field">
        <label for="gmf-level-min-xp">Minimum XP <span class="gmf-required" aria-hidden="true">*</span></label>
        <div class="gmf-input-group">
            <input type="number" id="gmf-level-min-xp" name="min_xp" min="0" step="1" inputmode="numeric" aria-required="true" aria-describedby="gmf-level-min-xp-help gmf-level-min-xp-error">
            <span class="gmf-input-group__suffix">XP</span>
        </div>
        <small id="gmf-level-min-xp-help">Learners will reach this level when they have at least this amount of XP.</small>
        <p class="gmf-field-error" id="gmf-level-min-xp-error" hidden></p>
    </div>
    <?php gmf_icon_field('gmf-level-icon', 'icon', 'star', [
        'label' => 'Icon',
        'required' => true,
        'help' => 'Select a Lucide icon to represent this level. This will be shown on learner profiles, leaderboards and achievement displays.',
        'subtitle' => 'Select a Lucide icon to represent this level.',
    ]); ?>
    <div class="gmf-field">
        <label for="gmf-level-description">Description</label>
        <textarea id="gmf-level-description" name="description" rows="3" maxlength="<?= (int)$levelDescriptionMax ?>" aria-describedby="gmf-level-description-help gmf-level-description-count gmf-level-description-error"></textarea>
        <div class="gmf-field-meta">
            <small id="gmf-level-description-help">A short description to motivate and recognize learners.</small>
            <small class="gmf-char-count" id="gmf-level-description-count" data-gmf-char-count>0/<?= (int)$levelDescriptionMax ?></small>
        </div>
        <p class="gmf-field-error" id="gmf-level-description-error" hidden></p>
    </div>
    <div class="gmf-toggle-row gmf-level-form__active">
        <div><strong id="gmf-level-active-label">Active</strong><span>Learners can reach this level</span></div>
        <label class="gmf-switch"><input type="checkbox" name="active" aria-labelledby="gmf-level-active-label" checked><span class="gmf-switch__track"></span></label>
    </div>
</form>
<?php gmf_modal_close('<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button><button type="button" class="gmf-btn" data-gmf-level-save>Save Level</button>'); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
