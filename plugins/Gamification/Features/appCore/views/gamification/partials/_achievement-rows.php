<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
// Achievement table rows, from AchievementPresenter::rows(). Rendered with
// the page and again for the JSON answer of every Achievements write.
// Needs $achievements.
$gmfTerms = \Plugin\Gamification\Services\TerminologyService::current();
?>
    <?php foreach ($achievements as $a): ?>
        <?php
        $active = $a['status'] === 'Active';
        $badge = $a['badge'];
        ?>
        <tr data-gmf-achievement-row
            data-status="<?= $active ? 'active' : 'disabled' ?>"
            data-search="<?= gmf_e(mb_strtolower(implode(' ', [$a['name'], $a['description'], $badge['name'] ?? '', $a['target_unit']]))) ?>"
            data-gmf-achievement-config="<?= gmf_e(json_encode($a['config'])) ?>">
            <td data-label="Achievement">
                <div class="gmf-icon-cell">
                    <span class="gmf-icon-cell__icon gmf-pastel-<?= gmf_e($a['tone']) ?>"><i data-lucide="<?= gmf_e($a['icon']) ?>" aria-hidden="true"></i></span>
                    <div class="gmf-cell-stack">
                        <strong><?= gmf_e($a['name']) ?></strong>
                        <span><?= gmf_e($a['description']) ?></span>
                    </div>
                </div>
            </td>
            <td data-label="Target"><div class="gmf-cell-stack gmf-cell-stack--figure"><strong><?= gmf_e($a['target']) ?></strong><span><?= gmf_e($a['target_unit']) ?></span></div></td>
            <td data-label="Reward" class="gmf-cell-figure">+<?= gmf_e($gmfTerms->formatXp((int)$a['xp_reward'])) ?></td>
            <td data-label="Badge">
                <?php if ($badge): ?>
                    <div class="gmf-icon-cell gmf-achievement-badge">
                        <?php if ($badge['artwork_url']): ?>
                            <span class="gmf-achievement-badge__icon gmf-has-artwork"><img src="<?= gmf_e($badge['artwork_url']) ?>" alt=""></span>
                        <?php else: ?>
                            <span class="gmf-achievement-badge__icon gmf-pastel-<?= gmf_e($badge['tone']) ?>"><i data-lucide="<?= gmf_e($badge['icon']) ?>" aria-hidden="true"></i></span>
                        <?php endif; ?>
                        <span><?= gmf_e($badge['name']) ?></span>
                    </div>
                <?php else: ?>
                    <span class="gmf-muted" aria-label="No badge">&mdash;</span>
                <?php endif; ?>
            </td>
            <td data-label="Learners Unlocked"><div class="gmf-cell-stack"><strong><?= number_format($a['unlocked_count']) ?></strong><span>learner<?= $a['unlocked_count'] === 1 ? '' : 's' ?></span></div></td>
            <td data-label="Status"><span class="gmf-chip gmf-chip--dot <?= gmf_status_class($a['status']) ?>" data-gmf-achievement-status-pill><?= gmf_e($a['status']) ?></span></td>
            <td data-label="Actions" class="gmf-table__actions-col">
                <div class="gmf-table-actions">
                    <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-open-modal="gmf-modal-achievement" aria-label="Edit <?= gmf_e($a['name']) ?>">Edit</button>
                    <div class="gmf-row-menu-wrap">
                        <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" data-gmf-row-menu-trigger aria-haspopup="true" aria-expanded="false" aria-label="More actions for <?= gmf_e($a['name']) ?>"><i data-lucide="ellipsis-vertical" aria-hidden="true"></i></button>
                        <ul class="dropdown-menu gmf-row-menu" role="menu" aria-label="More actions for <?= gmf_e($a['name']) ?>">
                            <li role="none">
                                <button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-open-modal="gmf-modal-achievement" data-gmf-achievement-duplicate><i data-lucide="copy" aria-hidden="true"></i> <span>Duplicate</span></button>
                            </li>
                            <li role="none">
                                <button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-achievement-action="toggle-status"><i data-lucide="<?= $active ? 'pause' : 'play' ?>" aria-hidden="true"></i> <span><?= $active ? 'Disable' : 'Enable' ?></span></button>
                            </li>
                            <li role="none">
                                <button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-achievement-action="delete"<?= $a['unlocked_count'] > 0 ? ' disabled title="Learners have unlocked this achievement, so it can\'t be deleted. Disable it instead."' : '' ?>><i data-lucide="trash-2" aria-hidden="true"></i> <span>Delete</span></button>
                            </li>
                        </ul>
                    </div>
                </div>
            </td>
        </tr>
    <?php endforeach; ?>
