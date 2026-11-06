<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

include __DIR__ . '/partials/_page-open.php';
$gmfPoints = \Plugin\Gamification\Services\TerminologyService::current()->xpPlural();
?>
<?php
$levelCount = count($levels);
?>
<section class="gmf-card gmf-manage-card" aria-labelledby="gmf-level-ladder-title" data-gmf-catalog-endpoint="index.php?r=adm/gamification/levels" data-gmf-csrf="<?= gmf_e($csrfToken) ?>">
    <div class="gmf-card__header gmf-manage-card__header">
        <div>
            <h3 id="gmf-level-ladder-title">Level Ladder</h3>
            <p>Manage the levels that learners progress through as they earn <?= gmf_e($gmfPoints) ?>.</p>
        </div>
        <div class="gmf-manage-card__tools">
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
                <th scope="col">Minimum <?= gmf_e($gmfPoints) ?></th>
                <th scope="col">Description</th>
                <th scope="col">Status</th>
                <th scope="col" class="gmf-table__actions-col">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php include __DIR__ . '/partials/_level-rows.php'; ?>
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
      data-levels="<?= gmf_e(json_encode(array_map(static fn($l) => ['id' => (int)$l['id'], 'number' => (int)$l['level_number'], 'min_xp' => (int)$l['min_xp'], 'name' => $l['name']], $levels))) ?>"
      data-defaults="<?= gmf_e(json_encode(['id' => null, 'number' => $lastLevel ? (int)$lastLevel['level_number'] + 1 : 1, 'name' => '', 'min_xp' => null, 'icon' => 'star', 'description' => '', 'active' => true])) ?>">
    <div class="gmf-field-row">
        <div class="gmf-field">
            <label for="gmf-level-number">Level number</label>
            <input type="number" id="gmf-level-number" name="number" min="1" step="1" inputmode="numeric" readonly aria-describedby="gmf-level-number-help gmf-level-number-error">
            <small id="gmf-level-number-help">Set by the minimum <?= gmf_e($gmfPoints) ?>: levels are numbered in threshold order.</small>
            <p class="gmf-field-error" id="gmf-level-number-error" hidden></p>
        </div>
        <div class="gmf-field">
            <label for="gmf-level-name">Level name <span class="gmf-required" aria-hidden="true">*</span></label>
            <input type="text" id="gmf-level-name" name="name" maxlength="100" placeholder="e.g. Champion" aria-required="true" aria-describedby="gmf-level-name-error" data-gmf-autofocus>
            <p class="gmf-field-error" id="gmf-level-name-error" hidden></p>
        </div>
    </div>
    <div class="gmf-field">
        <label for="gmf-level-min-xp">Minimum <?= gmf_e($gmfPoints) ?> <span class="gmf-required" aria-hidden="true">*</span></label>
        <div class="gmf-input-group">
            <input type="number" id="gmf-level-min-xp" name="min_xp" min="0" step="1" inputmode="numeric" aria-required="true" aria-describedby="gmf-level-min-xp-help gmf-level-min-xp-error">
            <span class="gmf-input-group__suffix"><?= gmf_e($gmfPoints) ?></span>
        </div>
        <small id="gmf-level-min-xp-help">Learners will reach this level when they have at least this amount of <?= gmf_e($gmfPoints) ?>.</small>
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
        <div><strong id="gmf-level-active-label">Active</strong><span>Learners can reach this level</span><p class="gmf-field-error" id="gmf-level-active-error" hidden></p></div>
        <label class="gmf-switch"><input type="checkbox" name="active" aria-labelledby="gmf-level-active-label" checked><span class="gmf-switch__track"></span></label>
    </div>
</form>
<?php gmf_modal_close('<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button><button type="button" class="gmf-btn" data-gmf-level-save>Save Level</button>'); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
