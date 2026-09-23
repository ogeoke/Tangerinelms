<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');

use Plugin\Gamification\Support\GamificationMockData;

include __DIR__ . '/partials/_page-open.php';
?>
<?php
$levelCount = count($levels);
?>
<section class="gmf-kpi-grid gmf-level-summary" aria-label="Level summary">
    <?php foreach ($levelSummary as $metric): ?>
        <div class="gmf-kpi-card gmf-kpi-card--summary h-p100">
            <span class="gmf-kpi-card__icon gmf-pastel-<?= gmf_e($metric['tone']) ?>"><i data-lucide="<?= gmf_e($metric['icon']) ?>" aria-hidden="true"></i></span>
            <div class="gmf-kpi-card__body">
                <?php if ($metric['value_first']): ?>
                    <div class="gmf-kpi-card__value"><?= gmf_e($metric['value']) ?></div>
                    <div class="gmf-kpi-card__label"><?= gmf_e($metric['label']) ?></div>
                <?php else: ?>
                    <div class="gmf-kpi-card__label"><?= gmf_e($metric['label']) ?></div>
                    <div class="gmf-kpi-card__value"><?= gmf_e($metric['value']) ?></div>
                <?php endif; ?>
                <div class="gmf-kpi-card__context"><?= gmf_e($metric['context']) ?></div>
            </div>
        </div>
    <?php endforeach; ?>
</section>

<section class="gmf-card gmf-level-ladder" aria-labelledby="gmf-level-ladder-title">
    <div class="gmf-card__header gmf-level-ladder__header">
        <div>
            <h3 id="gmf-level-ladder-title">Level Ladder</h3>
            <p>Manage the levels that learners progress through as they earn XP.</p>
        </div>
        <div class="gmf-level-ladder__tools">
            <label class="gmf-search-field">
                <i data-lucide="search" aria-hidden="true"></i>
                <input type="search" id="gmf-levels-search" placeholder="Search levels&hellip;" aria-label="Search levels" autocomplete="off">
            </label>
            <button type="button" class="gmf-btn" data-gmf-open-modal="gmf-modal-level"><i data-lucide="plus" aria-hidden="true"></i> Create Level</button>
        </div>
    </div>

    <div class="gmf-table-wrap" data-gmf-levels-wrap>
        <table class="gmf-table gmf-levels-table" data-gmf-levels-table data-per-page="<?= (int)$levelsPerPage ?>">
            <colgroup>
                <col class="gmf-levels-col--number">
                <col class="gmf-levels-col--level">
                <col class="gmf-levels-col--xp">
                <col class="gmf-levels-col--description">
                <col class="gmf-levels-col--status">
                <col class="gmf-table__actions-col">
            </colgroup>
            <thead>
            <tr>
                <th scope="col">#</th>
                <th scope="col">Level</th>
                <th scope="col">Minimum XP</th>
                <th scope="col">Description</th>
                <th scope="col">Status</th>
                <th scope="col" class="gmf-table__actions-col">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($levels as $index => $level): ?>
                <?php
                $isFirst = $index === 0;
                $isLast = $index === $levelCount - 1;
                $status = $level['active'] ? 'Active' : 'Disabled';
                ?>
                <tr data-gmf-level-row
                    data-gmf-level-status="<?= $level['active'] ? 'active' : 'disabled' ?>"
                    data-gmf-level-xp-label="<?= gmf_e(GamificationMockData::formatXp($level['min_xp'])) ?>"
                    data-gmf-level-config="<?= gmf_e(json_encode(['id' => $level['id'], 'number' => $level['number'], 'name' => $level['name'], 'min_xp' => $level['min_xp'], 'icon' => $level['icon'], 'description' => $level['description'], 'active' => $level['active']])) ?>">
                    <td data-label="#" data-gmf-level-number><?= (int)$level['number'] ?></td>
                    <td data-label="Level">
                        <div class="gmf-level-cell">
                            <span class="gmf-level-cell__icon gmf-pastel-<?= gmf_e($level['tone']) ?>"><i data-lucide="<?= gmf_e($level['icon']) ?>" aria-hidden="true"></i></span>
                            <strong data-gmf-level-name><?= gmf_e($level['name']) ?></strong>
                        </div>
                    </td>
                    <td data-label="Minimum XP" data-gmf-level-xp><?= gmf_e(GamificationMockData::formatXp($level['min_xp'])) ?></td>
                    <td data-label="Description" class="gmf-muted-ink" data-gmf-level-description><?= gmf_e($level['description']) ?></td>
                    <td data-label="Status"><span class="gmf-chip <?= gmf_status_class($status) ?>" data-gmf-level-status-pill><?= gmf_e($status) ?></span></td>
                    <td data-label="Actions" class="gmf-table__actions-col">
                        <div class="gmf-table-actions">
                            <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" data-gmf-level-move="up" aria-label="Move <?= gmf_e($level['name']) ?> up" <?= $isFirst ? 'disabled' : '' ?>><i data-lucide="arrow-up" aria-hidden="true"></i></button>
                            <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" data-gmf-level-move="down" aria-label="Move <?= gmf_e($level['name']) ?> down" <?= $isLast ? 'disabled' : '' ?>><i data-lucide="arrow-down" aria-hidden="true"></i></button>
                            <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-open-modal="gmf-modal-level" aria-label="Edit <?= gmf_e($level['name']) ?>">Edit</button>
                            <div class="gmf-row-menu-wrap">
                                <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" data-gmf-row-menu-trigger aria-haspopup="true" aria-expanded="false" aria-label="More actions for <?= gmf_e($level['name']) ?>"><i data-lucide="ellipsis-vertical" aria-hidden="true"></i></button>
                                <ul class="dropdown-menu gmf-row-menu" role="menu" aria-label="More actions for <?= gmf_e($level['name']) ?>">
                                    <li role="none">
                                        <button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-open-modal="gmf-modal-level" data-gmf-level-duplicate><i data-lucide="copy" aria-hidden="true"></i> <span>Duplicate</span></button>
                                    </li>
                                    <li role="none">
                                        <button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-level-action="toggle-status"<?= $isFirst ? ' disabled title="The first level can\'t be disabled — every learner starts here."' : '' ?>><i data-lucide="<?= $level['active'] ? 'pause' : 'play' ?>" aria-hidden="true"></i> <span><?= $level['active'] ? 'Disable' : 'Enable' ?></span></button>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div data-gmf-levels-empty hidden>
        <?php gmf_empty_state('search-x', 'No levels found', 'Try a different search.'); ?>
    </div>
    <div class="gmf-table-footer">
        <span class="gmf-table-footer__count" data-gmf-levels-count aria-live="polite">Showing <?= $levelCount ?> of <?= $levelCount ?> level<?= $levelCount === 1 ? '' : 's' ?></span>
        <nav class="gmf-pagination gmf-pagination--compact" aria-label="Levels pagination" data-gmf-levels-pager></nav>
    </div>
    <p class="gmf-sr-only" aria-live="polite" data-gmf-levels-status></p>
</section>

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
