<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
?>
<?php
$gmfStats = $badgeSummary;
$gmfStatsLabel = 'Badge summary';
include __DIR__ . '/partials/_stat-cards.php';

$badgeCount = count($badges);
?>
<section class="gmf-card gmf-manage-card gmf-manage-card--wide-tools gmf-badges-card" aria-labelledby="gmf-badge-catalog-title">
    <div class="gmf-card__header gmf-manage-card__header">
        <div>
            <h3 id="gmf-badge-catalog-title">Badge Catalog</h3>
            <p>Create, edit and organize badges to recognize learner achievements.</p>
        </div>
        <div class="gmf-manage-card__tools">
            <label class="gmf-search-field">
                <i data-lucide="search" aria-hidden="true"></i>
                <input type="search" id="gmf-badges-search" placeholder="Search badges&hellip;" aria-label="Search badges" autocomplete="off">
            </label>
            <select id="gmf-badges-category" class="gmf-manage-card__filter" aria-label="Filter by category">
                <option value="">All categories</option>
                <?php foreach ($badgeCategories as $category): ?>
                    <option value="<?= gmf_e($category) ?>"><?= gmf_e($category) ?></option>
                <?php endforeach; ?>
            </select>
            <select id="gmf-badges-rarity" class="gmf-manage-card__filter" aria-label="Filter by rarity">
                <option value="">All rarities</option>
                <?php foreach ($badgeRarities as $rarity): ?>
                    <option value="<?= gmf_e($rarity) ?>"><?= gmf_e($rarity) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="button" class="gmf-btn gmf-manage-card__create" data-gmf-open-modal="gmf-modal-badge"><i data-lucide="plus" aria-hidden="true"></i> Create Badge</button>
        </div>
    </div>

    <div class="gmf-grid gmf-grid--4 gmf-badge-grid" data-gmf-badges-grid data-per-page="<?= (int)$badgesPerPage ?>" data-point-label="<?= gmf_e($pointLabel) ?>">
        <?php foreach ($badges as $badge): ?>
            <?php $active = $badge['status'] === 'Active'; ?>
            <article class="gmf-badge-tile" aria-labelledby="gmf-badge-<?= (int)$badge['id'] ?>-name" data-gmf-badge-item
                data-category="<?= gmf_e($badge['category']) ?>"
                data-rarity="<?= gmf_e($badge['rarity']) ?>"
                data-search="<?= gmf_e(strtolower(implode(' ', [$badge['name'], $badge['description'], $badge['category'], $badge['criteria'], $badge['rarity']]))) ?>"
                data-gmf-badge-config="<?= gmf_e(json_encode(\Plugin\Gamification\Support\GamificationMockData::badgeEditorConfig($badge))) ?>">
                <div class="gmf-badge-tile__top">
                    <span class="gmf-badge-tile__icon gmf-pastel-<?= gmf_e($badge['tone']) ?>" data-gmf-badge-icon><i data-lucide="<?= gmf_e($badge['icon']) ?>" aria-hidden="true"></i></span>
                    <span class="gmf-chip <?= gmf_rarity_class($badge['rarity']) ?>" data-gmf-badge-rarity><?= gmf_e($badge['rarity']) ?></span>
                </div>
                <h4 class="gmf-badge-tile__name" id="gmf-badge-<?= (int)$badge['id'] ?>-name" data-gmf-badge-name><?= gmf_e($badge['name']) ?></h4>
                <p class="gmf-badge-tile__desc" data-gmf-badge-description><?= gmf_e($badge['description']) ?></p>
                <p class="gmf-badge-tile__criteria"><strong>Criteria:</strong> <span data-gmf-badge-criteria><?= gmf_e($badge['criteria']) ?></span></p>
                <div class="gmf-badge-tile__meta">
                    <span class="gmf-xp-pill gmf-xp-pill--neutral" data-gmf-badge-xp>+<?= gmf_e(\Plugin\Gamification\Support\GamificationMockData::formatXp((int)$badge['xp_reward'])) ?></span>
                    <span class="gmf-chip <?= gmf_status_class($badge['status']) ?>" data-gmf-badge-status-pill><?= gmf_e($badge['status']) ?></span>
                </div>
                <p class="gmf-badge-tile__earned" data-gmf-badge-earned><?= number_format($badge['earned_count']) ?> learner<?= $badge['earned_count'] === 1 ? '' : 's' ?> earned this</p>
                <div class="gmf-badge-tile__actions">
                    <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm gmf-badge-tile__edit" data-gmf-open-modal="gmf-modal-badge" aria-label="Edit <?= gmf_e($badge['name']) ?>">Edit</button>
                    <div class="gmf-row-menu-wrap">
                        <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" data-gmf-row-menu-trigger aria-haspopup="true" aria-expanded="false" aria-label="More actions for <?= gmf_e($badge['name']) ?>"><i data-lucide="ellipsis-vertical" aria-hidden="true"></i></button>
                        <ul class="dropdown-menu gmf-row-menu" role="menu" aria-label="More actions for <?= gmf_e($badge['name']) ?>">
                            <li role="none">
                                <button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-open-modal="gmf-modal-badge" data-gmf-badge-duplicate><i data-lucide="copy" aria-hidden="true"></i> <span>Duplicate</span></button>
                            </li>
                            <li role="none">
                                <button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-badge-action="toggle-status"><i data-lucide="<?= $active ? 'pause' : 'play' ?>" aria-hidden="true"></i> <span><?= $active ? 'Disable' : 'Enable' ?></span></button>
                            </li>
                        </ul>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <div data-gmf-badges-empty hidden>
        <?php gmf_empty_state('search-x', 'No badges found', 'Try a different search or filter.'); ?>
    </div>
    <div class="gmf-table-footer">
        <span class="gmf-table-footer__count" data-gmf-badges-count aria-live="polite">Showing <?= min($badgeCount, (int)$badgesPerPage) ?> of <?= $badgeCount ?> badges</span>
        <nav class="gmf-pagination gmf-pagination--compact" aria-label="Badges pagination" data-gmf-badges-pager></nav>
    </div>
</section>

<?php
// One editor for Create, Edit and Duplicate: gamification-admin.js
// (initBadgeForm) switches the title, subtitle and primary button and fills
// the form (and the live preview) before the modal opens.
gmf_modal_open('gmf-modal-badge', 'Create Badge', 'Set up a new badge to recognize learner achievements.', 'xl', 'gmf-modal--badge-editor');
?>
<form class="gmf-badge-editor" id="gmf-badge-form" data-gmf-badge-form novalidate
      data-next-id="<?= $badgeCount + 1 ?>"
      data-rarities="<?= gmf_e(json_encode($badgeRarities)) ?>"
      data-criteria-options="<?= gmf_e(json_encode($badgeCriteriaOptions)) ?>">
    <section class="gmf-form-section gmf-badge-editor__basic" aria-labelledby="gmf-badge-sec-basic">
        <div class="gmf-form-section__head">
            <span class="gmf-form-section__num" aria-hidden="true">1</span>
            <div><h4 id="gmf-badge-sec-basic">Basic Information</h4><p>Define the name and purpose of the badge.</p></div>
        </div>
        <div class="gmf-field">
            <label for="gmf-badge-name">Name <span class="gmf-required" aria-hidden="true">*</span></label>
            <input type="text" id="gmf-badge-name" name="name" maxlength="100" placeholder="e.g. Mentor of the Month" aria-required="true" aria-describedby="gmf-badge-name-error" data-gmf-autofocus>
            <p class="gmf-field-error" id="gmf-badge-name-error" hidden></p>
        </div>
        <div class="gmf-field">
            <label for="gmf-badge-description">Description <span class="gmf-required" aria-hidden="true">*</span></label>
            <textarea id="gmf-badge-description" name="description" rows="3" maxlength="<?= (int)$badgeDescriptionMax ?>" placeholder="Describe what learners need to do to earn this badge&hellip;" aria-required="true" aria-describedby="gmf-badge-description-count gmf-badge-description-error"></textarea>
            <div class="gmf-field-meta">
                <p class="gmf-field-error" id="gmf-badge-description-error" hidden></p>
                <small class="gmf-char-count" id="gmf-badge-description-count" data-gmf-char-count>0/<?= (int)$badgeDescriptionMax ?></small>
            </div>
        </div>
    </section>

    <section class="gmf-form-section gmf-badge-editor__preview" aria-labelledby="gmf-badge-sec-preview">
        <div class="gmf-form-section__head">
            <span class="gmf-form-section__icon gmf-pastel-blue" aria-hidden="true"><i data-lucide="award"></i></span>
            <div><h4 id="gmf-badge-sec-preview">Badge Preview</h4><p>This is how the badge will appear to learners.</p></div>
        </div>
        <div class="gmf-badge-preview" data-gmf-badge-preview aria-live="polite">
            <span class="gmf-badge-preview__icon gmf-pastel-blue" data-gmf-badge-preview-icon aria-hidden="true"></span>
            <strong class="gmf-badge-preview__name" data-gmf-badge-preview-name>Badge Name</strong>
            <p class="gmf-badge-preview__desc" data-gmf-badge-preview-desc>Badge description will appear here for learners.</p>
            <span class="gmf-chip gmf-rarity--common" data-gmf-badge-preview-rarity>Common</span>
        </div>
    </section>

    <section class="gmf-form-section gmf-badge-editor__appearance" aria-labelledby="gmf-badge-sec-appearance">
        <div class="gmf-form-section__head">
            <span class="gmf-form-section__num" aria-hidden="true">2</span>
            <div><h4 id="gmf-badge-sec-appearance">Appearance</h4><p>Choose an icon and optional artwork.</p></div>
        </div>
        <?php gmf_icon_field('gmf-badge-icon', 'icon', 'award', [
            'label' => 'Icon',
            'required' => true,
            'help' => 'Choose a Lucide icon to represent this badge.',
            'subtitle' => 'Select a Lucide icon to represent this badge.',
            'clearable' => true,
            'choose_button' => false,
            'friendly_name' => true,
        ]); ?>
        <div class="gmf-field">
            <label for="gmf-badge-artwork">Badge artwork (optional)</label>
            <div class="gmf-file-field">
                <span class="gmf-file-field__icon" aria-hidden="true"><i data-lucide="image"></i></span>
                <input type="file" id="gmf-badge-artwork" name="artwork" accept="image/*" aria-describedby="gmf-badge-artwork-help">
                <button type="button" class="gmf-file-field__remove" data-gmf-badge-artwork-remove aria-label="Remove artwork" hidden><i data-lucide="x" aria-hidden="true"></i></button>
            </div>
            <small id="gmf-badge-artwork-help">Upload a custom image for this badge. This will be shown in the UI preview only &mdash; nothing is stored in Phase 2.</small>
        </div>
    </section>

    <section class="gmf-form-section gmf-badge-editor__classification" aria-labelledby="gmf-badge-sec-class">
        <div class="gmf-form-section__head">
            <span class="gmf-form-section__num" aria-hidden="true">3</span>
            <div><h4 id="gmf-badge-sec-class">Classification</h4><p>Organize and categorize the badge.</p></div>
        </div>
        <div class="gmf-field">
            <label for="gmf-badge-category">Category <span class="gmf-required" aria-hidden="true">*</span></label>
            <select id="gmf-badge-category" name="category" aria-required="true" aria-describedby="gmf-badge-category-error">
                <option value="">Select a category&hellip;</option>
                <?php foreach ($badgeCategories as $category): ?><option value="<?= gmf_e($category) ?>"><?= gmf_e($category) ?></option><?php endforeach; ?>
            </select>
            <p class="gmf-field-error" id="gmf-badge-category-error" hidden></p>
        </div>
        <div class="gmf-field">
            <label for="gmf-badge-rarity">Rarity <span class="gmf-required" aria-hidden="true">*</span></label>
            <select id="gmf-badge-rarity" name="rarity" aria-required="true" aria-describedby="gmf-badge-rarity-error">
                <?php foreach ($badgeRarities as $rarity): ?><option value="<?= gmf_e($rarity) ?>"><?= gmf_e($rarity) ?></option><?php endforeach; ?>
            </select>
            <p class="gmf-field-error" id="gmf-badge-rarity-error" hidden></p>
        </div>
    </section>

    <section class="gmf-form-section gmf-badge-editor__rules" aria-labelledby="gmf-badge-sec-rules">
        <div class="gmf-form-section__head">
            <span class="gmf-form-section__num" aria-hidden="true">4</span>
            <div><h4 id="gmf-badge-sec-rules">Rules &amp; Rewards</h4><p>Configure how the badge is earned and its rewards.</p></div>
        </div>
        <div class="gmf-badge-editor__row">
            <div class="gmf-field">
                <label for="gmf-badge-criteria">Criteria (linked rule) <span class="gmf-required" aria-hidden="true">*</span></label>
                <select id="gmf-badge-criteria" name="criteria" aria-required="true" aria-describedby="gmf-badge-criteria-help gmf-badge-criteria-error">
                    <?php foreach ($badgeCriteriaOptions as $option): ?><option value="<?= gmf_e($option['value']) ?>"><?= gmf_e($option['label']) ?></option><?php endforeach; ?>
                </select>
                <small id="gmf-badge-criteria-help">Select the rule or criteria learners must complete to earn this badge.</small>
                <p class="gmf-field-error" id="gmf-badge-criteria-error" hidden></p>
            </div>
            <div class="gmf-field">
                <label for="gmf-badge-xp"><?= gmf_e($pointLabel) ?> reward <span class="gmf-required" aria-hidden="true">*</span></label>
                <input type="number" id="gmf-badge-xp" name="xp_reward" min="0" step="1" inputmode="numeric" aria-required="true" aria-describedby="gmf-badge-xp-help gmf-badge-xp-error">
                <small id="gmf-badge-xp-help">Points awarded when earned.</small>
                <p class="gmf-field-error" id="gmf-badge-xp-error" hidden></p>
            </div>
            <div class="gmf-field">
                <label for="gmf-badge-max">Maximum times obtainable <span class="gmf-required" aria-hidden="true">*</span></label>
                <input type="number" id="gmf-badge-max" name="max_obtainable" min="1" step="1" inputmode="numeric" aria-required="true" aria-describedby="gmf-badge-max-help gmf-badge-max-error">
                <small id="gmf-badge-max-help">How many times a learner can earn this badge.</small>
                <p class="gmf-field-error" id="gmf-badge-max-error" hidden></p>
            </div>
        </div>
    </section>

    <section class="gmf-form-section gmf-badge-editor__status" aria-labelledby="gmf-badge-sec-status">
        <div class="gmf-form-section__head">
            <span class="gmf-form-section__num" aria-hidden="true">5</span>
            <div><h4 id="gmf-badge-sec-status">Status</h4><p>Control whether this badge is active and can be awarded.</p></div>
        </div>
        <div class="gmf-badge-editor__toggle">
            <label class="gmf-switch"><input type="checkbox" name="active" aria-labelledby="gmf-badge-active-label" aria-describedby="gmf-badge-active-help" checked><span class="gmf-switch__track"></span></label>
            <strong id="gmf-badge-active-label">Active</strong>
            <span id="gmf-badge-active-help">This badge can be awarded to learners.</span>
        </div>
    </section>
</form>
<?php gmf_modal_close('<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button><button type="button" class="gmf-btn" data-gmf-badge-save>Create Badge</button>'); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
