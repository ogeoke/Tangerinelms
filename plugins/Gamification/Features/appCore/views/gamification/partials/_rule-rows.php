<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
// Reward rule rows, from RulePresenter::rows() (real rules of the tenant).
// Rendered with the page and again for the JSON answer of every Rules
// write. Needs $rules.
foreach ($rules as $rule):
    $statusKey = strtolower($rule['status']);
    $searchText = mb_strtolower(implode(' ', array_filter([
        $rule['name'], $rule['description'], $rule['event'], $rule['event_label'], $rule['conditions'], $rule['badge']['name'] ?? null,
    ])));
    $last = $rule['last_triggered'] ? new DateTime($rule['last_triggered']) : null;
    ?>
    <tr data-gmf-rule-row data-gmf-rule-status="<?= gmf_e($statusKey) ?>" data-gmf-rule-search="<?= gmf_e($searchText) ?>" data-gmf-rule-config="<?= gmf_e(json_encode($rule['config'])) ?>">
        <td data-label="Rule">
            <div class="gmf-rule-cell">
                <strong data-gmf-rule-name><?= gmf_e($rule['name']) ?></strong>
                <?php if ($rule['description'] !== ''): ?><span class="gmf-muted gmf-rule-cell__description"><?= gmf_e($rule['description']) ?></span><?php endif; ?>
                <span class="gmf-rule-cell__reward"><?= gmf_e($rule['xp_label'] !== '' ? $rule['xp_label'] : ($rule['badge']['name'] ?? '')) ?></span>
            </div>
        </td>
        <td data-label="Trigger" data-gmf-col="trigger"><span class="gmf-event-chip gmf-event-chip--neutral" title="<?= gmf_e($rule['event_label']) ?>"><?= gmf_e($rule['event']) ?></span></td>
        <td data-label="Conditions" data-gmf-col="conditions"><?= $rule['conditions'] !== '' ? gmf_e($rule['conditions']) : '<span class="gmf-muted">&mdash;</span>' ?></td>
        <td data-label="Reward" data-gmf-col="reward">
            <div class="gmf-reward-cell">
                <?php if ($rule['xp_label'] !== ''): ?><strong><?= gmf_e($rule['xp_label']) ?></strong><?php endif; ?>
                <?php if ($rule['badge']): ?>
                    <span class="gmf-reward-chip gmf-pastel-<?= gmf_e($rule['badge']['tone']) ?>"><?= gmf_e($rule['badge']['name']) ?></span>
                <?php endif; ?>
            </div>
        </td>
        <td data-label="Frequency" data-gmf-col="frequency"><?= gmf_e($rule['frequency']) ?></td>
        <td data-label="Times Triggered" data-gmf-col="count"><?= number_format($rule['times_triggered']) ?></td>
        <td data-label="Status">
            <span class="gmf-chip gmf-chip--dot <?= gmf_status_class($rule['status']) ?>" data-gmf-rule-status-pill><?= gmf_e($rule['status']) ?></span>
        </td>
        <td data-label="Last Triggered" data-gmf-col="last"><?= $last ? gmf_e($last->format('d M Y')) . ',<br>' . gmf_e($last->format('H:i')) : '<span class="gmf-muted">Never</span>' ?></td>
        <td data-label="Actions" class="gmf-table__actions-col">
            <div class="gmf-table-actions">
                <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-open-modal="gmf-modal-rule">Edit</button>
                <div class="gmf-row-menu-wrap">
                    <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" data-gmf-row-menu-trigger aria-haspopup="true" aria-expanded="false" aria-label="More actions for <?= gmf_e($rule['name']) ?>"><i data-lucide="ellipsis" aria-hidden="true"></i></button>
                    <ul class="dropdown-menu gmf-row-menu" role="menu" aria-label="More actions for <?= gmf_e($rule['name']) ?>">
                        <li role="none">
                            <button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-rule-action="toggle-status"><i data-lucide="<?= $rule['status'] === 'Active' ? 'pause' : 'play' ?>" aria-hidden="true"></i> <span><?= $rule['status'] === 'Active' ? 'Disable' : 'Enable' ?></span></button>
                        </li>
                        <li role="none">
                            <button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-open-modal="gmf-modal-rule" data-gmf-rule-duplicate><i data-lucide="copy" aria-hidden="true"></i> <span>Duplicate</span></button>
                        </li>
                        <li role="none"><hr class="dropdown-divider"></li>
                        <li role="none">
                            <button type="button" class="dropdown-item w-p100 text-danger" role="menuitem" data-gmf-rule-action="delete"<?= $rule['deletable'] ? '' : ' disabled title="' . gmf_e($rule['delete_hint']) . '"' ?>><i data-lucide="trash-2" aria-hidden="true"></i> <span>Delete</span></button>
                        </li>
                    </ul>
                </div>
            </div>
        </td>
    </tr>
<?php endforeach; ?>
