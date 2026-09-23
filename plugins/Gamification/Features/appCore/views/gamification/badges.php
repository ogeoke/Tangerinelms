<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
?>
<?php
$gmfStats = $badgeSummary;
$gmfStatsLabel = 'Badge summary';
include __DIR__ . '/partials/_stat-cards.php';

$badgeCategories = array_values(array_unique(array_column($badges, 'category')));
sort($badgeCategories);
$badgeRarities = ['Common', 'Uncommon', 'Rare', 'Epic', 'Legendary'];
$badgeCount = count($badges);
?>
<section class="gmf-card gmf-manage-card" aria-labelledby="gmf-badge-catalog-title">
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
            <button type="button" class="gmf-btn" data-gmf-open-modal="gmf-modal-badge"><i data-lucide="plus" aria-hidden="true"></i> Create Badge</button>
        </div>
    </div>

    <div class="gmf-grid gmf-grid--4 gmf-badge-grid" data-gmf-badges-grid data-per-page="<?= (int)$badgesPerPage ?>">
        <?php foreach ($badges as $badge): ?>
            <?php $active = $badge['status'] === 'Active'; ?>
            <article class="gmf-badge-tile" aria-labelledby="gmf-badge-<?= (int)$badge['id'] ?>-name" data-gmf-badge-item
                data-category="<?= gmf_e($badge['category']) ?>"
                data-rarity="<?= gmf_e($badge['rarity']) ?>"
                data-search="<?= gmf_e(strtolower(implode(' ', [$badge['name'], $badge['description'], $badge['category'], $badge['criteria'], $badge['rarity']]))) ?>"
                data-gmf-badge-config="<?= gmf_e(json_encode(['id' => $badge['id'], 'name' => $badge['name'], 'icon' => $badge['icon'], 'description' => $badge['description'], 'category' => $badge['category'], 'rarity' => $badge['rarity'], 'criteria' => $badge['criteria'], 'xp_reward' => $badge['xp_reward'], 'active' => $active])) ?>">
                <div class="gmf-badge-tile__top">
                    <span class="gmf-badge-tile__icon gmf-pastel-<?= gmf_e($badge['tone']) ?>"><i data-lucide="<?= gmf_e($badge['icon']) ?>" aria-hidden="true"></i></span>
                    <span class="gmf-chip <?= gmf_rarity_class($badge['rarity']) ?>"><?= gmf_e($badge['rarity']) ?></span>
                </div>
                <h4 class="gmf-badge-tile__name" id="gmf-badge-<?= (int)$badge['id'] ?>-name"><?= gmf_e($badge['name']) ?></h4>
                <p class="gmf-badge-tile__desc"><?= gmf_e($badge['description']) ?></p>
                <p class="gmf-badge-tile__criteria"><strong>Criteria:</strong> <?= gmf_e($badge['criteria']) ?></p>
                <div class="gmf-badge-tile__meta">
                    <span class="gmf-xp-pill gmf-xp-pill--neutral">+<?= gmf_e(\Plugin\Gamification\Support\GamificationMockData::formatXp((int)$badge['xp_reward'])) ?></span>
                    <span class="gmf-chip <?= gmf_status_class($badge['status']) ?>" data-gmf-badge-status-pill><?= gmf_e($badge['status']) ?></span>
                </div>
                <p class="gmf-badge-tile__earned"><?= number_format($badge['earned_count']) ?> learner<?= $badge['earned_count'] === 1 ? '' : 's' ?> earned this</p>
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

<?php gmf_modal_open('gmf-modal-badge', 'Badge', 'Create or edit a badge in the catalog.'); ?>
<form data-gmf-demo-form="Badge saved" data-gmf-badge-form data-next-id="<?= $badgeCount + 1 ?>">
    <div class="gmf-field">
        <label for="gmf-badge-name">Name</label>
        <input type="text" id="gmf-badge-name" name="name" placeholder="e.g. Mentor of the Month" data-gmf-autofocus>
    </div>
    <?php gmf_icon_field('gmf-badge-icon', 'icon', 'award', [
        'label' => 'Icon',
        'help' => 'Shown on the badge in learner profiles, leaderboards and the badge gallery.',
        'subtitle' => 'Select a Lucide icon to represent this badge.',
    ]); ?>
    <div class="gmf-field"><label for="gmf-badge-description">Description</label><textarea id="gmf-badge-description" name="description" rows="2"></textarea></div>
    <div class="gmf-field-row">
        <div class="gmf-field"><label for="gmf-badge-category">Category</label>
            <select id="gmf-badge-category" name="category">
                <?php foreach ($badgeCategories as $category): ?><option><?= gmf_e($category) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="gmf-field"><label for="gmf-badge-rarity">Rarity</label>
            <select id="gmf-badge-rarity" name="rarity"><?php foreach ($badgeRarities as $rarity): ?><option><?= gmf_e($rarity) ?></option><?php endforeach; ?></select>
        </div>
    </div>
    <div class="gmf-field"><label for="gmf-badge-criteria">Criteria</label><input type="text" id="gmf-badge-criteria" name="criteria" placeholder="e.g. Complete 1 course"><small>Describes how the badge is earned. In a later phase this links to a reward rule.</small></div>
    <div class="gmf-field-row">
        <div class="gmf-field"><label for="gmf-badge-xp">XP reward</label><input type="number" id="gmf-badge-xp" name="xp_reward" min="0" step="10" value="100"></div>
        <div class="gmf-field"><label for="gmf-badge-max">Maximum times obtainable</label><input type="number" id="gmf-badge-max" min="1" value="1"></div>
    </div>
    <div class="gmf-field"><label for="gmf-badge-artwork">Badge artwork</label><input type="file" id="gmf-badge-artwork" accept="image/*"><small>Optional image shown instead of the icon.</small></div>
    <div class="gmf-toggle-row"><div><strong id="gmf-badge-active-label">Active</strong><span>Badge can be awarded</span></div><label class="gmf-switch"><input type="checkbox" name="active" aria-labelledby="gmf-badge-active-label" checked><span class="gmf-switch__track"></span></label></div>
    <div class="gmf-modal__foot" style="padding:16px 0 0;border-top:none;">
        <button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button>
        <button class="gmf-btn" type="submit">Save Badge</button>
    </div>
</form>
<?php gmf_modal_close(); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
