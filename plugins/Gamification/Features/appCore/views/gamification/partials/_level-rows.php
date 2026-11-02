<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
// Level Ladder rows, from LevelCatalogService::ladder() (ordered by
// threshold; level_number is the position). Rendered with the page and
// again for the JSON answer of every Levels write, so the table always
// shows what the server stored. Needs $levels.
$gmfTerms = \Plugin\Gamification\Services\TerminologyService::current();
$levelCount = count($levels);
foreach ($levels as $index => $level):
    $isFirst = $index === 0;
    $isLast = $index === $levelCount - 1;
    $isBase = (int)$level['min_xp'] === 0;
    $status = $level['active'] ? 'Active' : 'Disabled';
    $xpLabel = $gmfTerms->formatXp((int)$level['min_xp']);
    ?>
    <tr data-gmf-level-row
        data-gmf-level-status="<?= $level['active'] ? 'active' : 'disabled' ?>"
        data-gmf-level-xp-label="<?= gmf_e($xpLabel) ?>"
        data-gmf-level-config="<?= gmf_e(json_encode(['id' => (int)$level['id'], 'number' => (int)$level['level_number'], 'name' => $level['name'], 'min_xp' => (int)$level['min_xp'], 'icon' => $level['icon'], 'description' => $level['description'], 'active' => (bool)$level['active'], 'base' => $isBase])) ?>">
        <td data-label="#" data-gmf-level-number><?= (int)$level['level_number'] ?></td>
        <td data-label="Level">
            <div class="gmf-level-cell">
                <span class="gmf-level-cell__icon gmf-pastel-<?= gmf_e($level['tone']) ?>"><i data-lucide="<?= gmf_e($level['icon']) ?>" aria-hidden="true"></i></span>
                <strong data-gmf-level-name><?= gmf_e($level['name']) ?></strong>
            </div>
        </td>
        <td data-label="Minimum <?= gmf_e($gmfTerms->xpPlural()) ?>" data-gmf-level-xp><?= gmf_e($xpLabel) ?></td>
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
                            <button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-level-action="toggle-status"<?= $isBase ? ' disabled title="The starting level can\'t be disabled — every learner starts here."' : '' ?>><i data-lucide="<?= $level['active'] ? 'pause' : 'play' ?>" aria-hidden="true"></i> <span><?= $level['active'] ? 'Disable' : 'Enable' ?></span></button>
                        </li>
                        <li role="none">
                            <button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-level-action="delete"<?= $isBase ? ' disabled title="The starting level can\'t be deleted — every learner starts here."' : '' ?>><i data-lucide="trash-2" aria-hidden="true"></i> <span>Delete</span></button>
                        </li>
                    </ul>
                </div>
            </div>
        </td>
    </tr>
<?php endforeach; ?>
