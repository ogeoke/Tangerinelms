<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');

use Plugin\Gamification\Support\GamificationMockData;

// "New Rule" is a real getContentHeader() header action (see
// partials/_page-open.php / overview.php for why $actions - not page body
// markup - is the right place for it), wired to the existing Rule Builder
// modal via the same [data-gmf-open-modal] attribute the "Edit" row action
// already uses; both are handled by the global modal delegation in
// gamification-core.js, so no extra JS is needed here.
$gmfActions = [
    [
        'label' => 'New Rule',
        'type' => 'button',
        'class' => 'forma-button',
        'icon' => '<i data-lucide="plus" aria-hidden="true"></i>',
        'attributes' => [
            'type' => 'button',
            'data-gmf-open-modal' => 'gmf-modal-rule',
        ],
    ],
];
// The nav tab stays "Rules", but the page title is "Reward rules" (see
// GamificationAdmController::rules()) - so the breadcrumb is set explicitly
// here rather than falling back to _page-open.php's default (which derives
// the trailing crumb from $gmfTitle).
$gmfBreadcrumbs = [
    ['label' => 'LMS Gamification', 'url' => 'index.php?r=adm/gamification/overview'],
    ['label' => 'Rules', 'url' => '#'],
];

include __DIR__ . '/partials/_page-open.php';
?>
<div class="gmf-filters gmf-filters--rules">
    <div class="gmf-filters__group">
        <label class="gmf-search-field">
            <i data-lucide="search" aria-hidden="true"></i>
            <input type="search" id="gmf-rules-search" placeholder="Search rules&hellip;" aria-label="Search rules">
        </label>
        <select id="gmf-rules-status" aria-label="Filter by status">
            <option value="all">All statuses</option>
            <option value="active">Active</option>
            <option value="disabled">Disabled</option>
        </select>
    </div>
    <span class="gmf-filters__count" data-gmf-rules-count><?= count($rules) ?> rule<?= count($rules) === 1 ? '' : 's' ?></span>
</div>

<section class="gmf-card gmf-rules-card">
    <div class="gmf-table-wrap" data-gmf-rules-wrap>
        <table class="gmf-table gmf-rules-table" data-gmf-rules-table>
            <colgroup>
                <col class="gmf-rules-col--rule">
                <col class="gmf-rules-col--trigger">
                <col class="gmf-rules-col--conditions">
                <col class="gmf-rules-col--reward">
                <col class="gmf-rules-col--frequency">
                <col class="gmf-rules-col--count">
                <col class="gmf-rules-col--status">
                <col class="gmf-rules-col--last">
                <col class="gmf-table__actions-col">
            </colgroup>
            <thead>
            <tr>
                <th>Rule</th>
                <th>Trigger</th>
                <th>Conditions</th>
                <th>Reward</th>
                <th>Frequency</th>
                <th>Times Triggered</th>
                <th>Status</th>
                <th>Last Triggered</th>
                <th class="gmf-table__actions-col">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rules as $rule): ?>
                <?php
                $statusKey = strtolower($rule['status']);
                $searchText = strtolower(implode(' ', array_filter([
                    $rule['name'], $rule['description'], $rule['trigger'], $rule['conditions'], $rule['reward_badge'],
                ])));
                $lastTriggered = new DateTime($rule['last_triggered']);
                ?>
                <tr data-gmf-rule-row data-gmf-rule-status="<?= gmf_e($statusKey) ?>" data-gmf-rule-search="<?= gmf_e($searchText) ?>">
                    <td data-label="Rule">
                        <div class="gmf-rule-cell">
                            <strong data-gmf-rule-name><?= gmf_e($rule['name']) ?></strong>
                            <span class="gmf-muted"><?= gmf_e($rule['description']) ?></span>
                        </div>
                    </td>
                    <td data-label="Trigger"><span class="gmf-event-chip gmf-event-chip--neutral"><?= gmf_e($rule['trigger']) ?></span></td>
                    <td data-label="Conditions"><?= $rule['conditions'] ? gmf_e($rule['conditions']) : '<span class="gmf-muted">&mdash;</span>' ?></td>
                    <td data-label="Reward">
                        <div class="gmf-reward-cell">
                            <strong>+<?= gmf_e(GamificationMockData::formatXp($rule['xp'])) ?></strong>
                            <?php if ($rule['reward_badge']): ?>
                                <span class="gmf-reward-chip gmf-pastel-<?= gmf_e($rule['reward_badge_color']) ?>"><?= gmf_e($rule['reward_badge']) ?></span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td data-label="Frequency"><?= gmf_e($rule['frequency']) ?></td>
                    <td data-label="Times Triggered"><?= number_format($rule['times_triggered']) ?></td>
                    <td data-label="Status">
                        <span class="gmf-chip gmf-chip--dot <?= gmf_status_class($rule['status']) ?>" data-gmf-rule-status-pill><?= gmf_e($rule['status']) ?></span>
                    </td>
                    <td data-label="Last Triggered"><?= gmf_e($lastTriggered->format('d M Y')) ?>,<br><?= gmf_e($lastTriggered->format('H:i')) ?></td>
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
                                        <button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-rule-action="duplicate"><i data-lucide="copy" aria-hidden="true"></i> <span>Duplicate</span></button>
                                    </li>
                                    <li role="none"><hr class="dropdown-divider"></li>
                                    <li role="none">
                                        <button type="button" class="dropdown-item w-p100 text-danger" role="menuitem" data-gmf-rule-action="delete"><i data-lucide="trash-2" aria-hidden="true"></i> <span>Delete</span></button>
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
    <div data-gmf-rules-empty hidden>
        <?php gmf_empty_state('search-x', 'No reward rules found', 'Try changing your search or status filter.', '<button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm" data-gmf-rules-reset>Reset filters</button>'); ?>
    </div>
</section>

<section class="gmf-card gmf-abuse-card">
    <div class="gmf-card__header"><div><h3>Abuse protection</h3><p>Every rule carries a frequency policy, so a repeated event never grants a repeated reward.</p></div></div>
    <div class="gmf-grid gmf-grid--3 gmf-abuse-grid">
        <?php foreach ($frequencyPolicies as $policy): ?>
            <div class="gmf-abuse-item">
                <span class="gmf-abuse-item__icon gmf-pastel-<?= gmf_e($policy['color']) ?>"><i data-lucide="<?= gmf_e($policy['icon']) ?>" aria-hidden="true"></i></span>
                <div>
                    <div class="gmf-abuse-item__code"><?= gmf_e($policy['code']) ?></div>
                    <div class="gmf-abuse-item__desc"><?= gmf_e($policy['description']) ?></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<?php
gmf_modal_open('gmf-modal-rule', 'Rule Builder', 'Non-developer friendly WHEN / IF / THEN reward rule. This preview does not save to the database.', 'lg');
$badgeNames = array_column($badges, 'name');
?>
<div class="gmf-field"><label for="gmf-rule-name">Rule name</label><input type="text" id="gmf-rule-name" value="New reward rule"></div>
<div class="gmf-rule-builder" data-gmf-rule-builder data-fields='<?= gmf_e(json_encode($fields)) ?>' data-operators='<?= gmf_e(json_encode($operators)) ?>' data-badges='<?= gmf_e(json_encode($badgeNames)) ?>'>
    <div class="gmf-rule-row">
        <span class="gmf-rule-row__label">WHEN</span>
        <select data-gmf-rule-event>
            <?php foreach ($events as $event): ?><option><?= gmf_e($event) ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="gmf-rule-row" style="align-items:flex-start;">
        <span class="gmf-rule-row__label">IF</span>
        <div style="flex:1;min-width:220px;">
            <div data-gmf-rule-conditions></div>
            <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm" data-gmf-add-condition><i data-lucide="plus" aria-hidden="true"></i> Add Condition</button>
        </div>
    </div>
    <div class="gmf-rule-row" style="align-items:flex-start;">
        <span class="gmf-rule-row__label">THEN</span>
        <div style="flex:1;min-width:220px;">
            <div data-gmf-rule-rewards></div>
            <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm" data-gmf-add-reward><i data-lucide="plus" aria-hidden="true"></i> Add Reward</button>
        </div>
    </div>
    <div class="gmf-rule-summary" data-gmf-rule-summary></div>
</div>
<div class="gmf-field-row" style="margin-top:14px;">
    <div class="gmf-field"><label>Frequency</label><select><option>Once</option><option>Once per course</option><option selected>Once per day</option><option>Once per achievement</option><option>Repeatable</option></select></div>
    <div class="gmf-field"><label>Max per learner</label><input type="number" min="0" placeholder="Unlimited"></div>
    <div class="gmf-field"><label>Cooldown (hours)</label><input type="number" min="0" placeholder="0"></div>
</div>
<?php gmf_modal_close('<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button><button type="button" class="gmf-btn" data-gmf-rule-save>Save Rule</button>'); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
