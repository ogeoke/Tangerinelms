<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
// Badge Catalog tiles, from BadgePresenter::tiles(). Rendered with the page
// and again for the JSON answer of every Badges write. Needs $badges.
$gmfTerms = \Plugin\Gamification\Services\TerminologyService::current();
foreach ($badges as $badge):
    $active = $badge['status'] === 'Active';
    ?>
    <article class="gmf-badge-tile" aria-labelledby="gmf-badge-<?= (int)$badge['id'] ?>-name" data-gmf-badge-item
        data-category="<?= gmf_e($badge['category']) ?>"
        data-rarity="<?= gmf_e($badge['rarity']) ?>"
        data-search="<?= gmf_e(mb_strtolower(implode(' ', [$badge['name'], $badge['description'], $badge['category'], $badge['criteria'], $badge['rarity']]))) ?>"
        data-gmf-badge-config="<?= gmf_e(json_encode($badge['config'])) ?>">
        <div class="gmf-badge-tile__top">
            <?php if ($badge['artwork_url']): ?>
                <span class="gmf-badge-tile__icon gmf-has-artwork" data-gmf-badge-icon><img src="<?= gmf_e($badge['artwork_url']) ?>" alt=""></span>
            <?php else: ?>
                <span class="gmf-badge-tile__icon gmf-pastel-<?= gmf_e($badge['tone']) ?>" data-gmf-badge-icon><i data-lucide="<?= gmf_e($badge['icon']) ?>" aria-hidden="true"></i></span>
            <?php endif; ?>
            <span class="gmf-chip <?= gmf_rarity_class($badge['rarity']) ?>" data-gmf-badge-rarity><?= gmf_e($badge['rarity']) ?></span>
        </div>
        <h4 class="gmf-badge-tile__name" id="gmf-badge-<?= (int)$badge['id'] ?>-name" data-gmf-badge-name><?= gmf_e($badge['name']) ?></h4>
        <p class="gmf-badge-tile__desc" data-gmf-badge-description><?= gmf_e($badge['description']) ?></p>
        <p class="gmf-badge-tile__criteria"><strong>Criteria:</strong> <span data-gmf-badge-criteria><?= gmf_e($badge['criteria']) ?></span></p>
        <div class="gmf-badge-tile__meta">
            <span class="gmf-xp-pill gmf-xp-pill--neutral" data-gmf-badge-xp>+<?= gmf_e($gmfTerms->formatXp((int)$badge['xp_reward'])) ?></span>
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
                    <li role="none">
                        <button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-badge-action="delete"<?= $badge['earned_count'] > 0 ? ' disabled title="Learners have earned this badge, so it can\'t be deleted. Disable it instead."' : '' ?>><i data-lucide="trash-2" aria-hidden="true"></i> <span>Delete</span></button>
                    </li>
                </ul>
            </div>
        </div>
    </article>
<?php endforeach; ?>
