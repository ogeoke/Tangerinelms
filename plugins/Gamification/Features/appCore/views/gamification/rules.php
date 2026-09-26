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
<?php
// Rules card: header, in-card Search + Status filters, the table and the
// footer (count + pager). initRulesTable (gamification-admin.js) filters and
// pages the rows and sets data-gmf-size from the card's own width so lower-
// priority columns (data-gmf-col) drop out on narrower cards: all nine on a
// wide card; md hides Times Triggered / Last Triggered; sm also hides
// Trigger / Conditions / Frequency; xs keeps Rule (with its reward beneath),
// Status and Actions. The Rule Builder behind "Edit" still shows every field.
$ruleCount = count($rules);
?>
<section class="gmf-card gmf-manage-card gmf-rules-card" aria-labelledby="gmf-rules-title" data-gmf-rules-card data-gmf-size="lg">
    <div class="gmf-card__header gmf-manage-card__header">
        <div>
            <h3 id="gmf-rules-title">Rules (<span data-gmf-rules-total><?= $ruleCount ?></span>)</h3>
            <p>Manage how learners earn points and badges through automated rules.</p>
        </div>
    </div>

    <div class="gmf-rules-filters" role="search" aria-label="Filter rules">
        <label class="gmf-search-field gmf-rules-filters__search">
            <i data-lucide="search" aria-hidden="true"></i>
            <input type="search" id="gmf-rules-search" placeholder="Search rules..." aria-label="Search rules" autocomplete="off">
        </label>
        <div class="gmf-rules-filters__status">
            <label for="gmf-rules-status">Status</label>
            <select id="gmf-rules-status">
                <option value="all">All statuses</option>
                <option value="active">Active</option>
                <option value="disabled">Disabled</option>
            </select>
        </div>
    </div>

    <div class="gmf-table-wrap" data-gmf-rules-wrap>
        <table class="gmf-table gmf-rules-table" data-gmf-rules-table data-per-page="10">
            <colgroup>
                <col class="gmf-rules-col--rule">
                <col class="gmf-rules-col--trigger" data-gmf-col="trigger">
                <col class="gmf-rules-col--conditions" data-gmf-col="conditions">
                <col class="gmf-rules-col--reward" data-gmf-col="reward">
                <col class="gmf-rules-col--frequency" data-gmf-col="frequency">
                <col class="gmf-rules-col--count" data-gmf-col="count">
                <col class="gmf-rules-col--status">
                <col class="gmf-rules-col--last" data-gmf-col="last">
                <col class="gmf-table__actions-col">
            </colgroup>
            <thead>
            <tr>
                <th>Rule</th>
                <th data-gmf-col="trigger">Trigger</th>
                <th data-gmf-col="conditions">Conditions</th>
                <th data-gmf-col="reward">Reward</th>
                <th data-gmf-col="frequency">Frequency</th>
                <th data-gmf-col="count">Times Triggered</th>
                <th>Status</th>
                <th data-gmf-col="last">Last Triggered</th>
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
                $xpLabel = '+' . GamificationMockData::formatXp($rule['xp']);
                ?>
                <tr data-gmf-rule-row data-gmf-rule-status="<?= gmf_e($statusKey) ?>" data-gmf-rule-search="<?= gmf_e($searchText) ?>" data-gmf-rule-config="<?= gmf_e(json_encode(GamificationMockData::ruleBuilderConfig($rule))) ?>">
                    <td data-label="Rule">
                        <div class="gmf-rule-cell">
                            <strong data-gmf-rule-name><?= gmf_e($rule['name']) ?></strong>
                            <span class="gmf-muted gmf-rule-cell__description"><?= gmf_e($rule['description']) ?></span>
                            <span class="gmf-rule-cell__reward"><?= gmf_e($xpLabel) ?></span>
                        </div>
                    </td>
                    <td data-label="Trigger" data-gmf-col="trigger"><span class="gmf-event-chip gmf-event-chip--neutral"><?= gmf_e($rule['trigger']) ?></span></td>
                    <td data-label="Conditions" data-gmf-col="conditions"><?= $rule['conditions'] ? gmf_e($rule['conditions']) : '<span class="gmf-muted">&mdash;</span>' ?></td>
                    <td data-label="Reward" data-gmf-col="reward">
                        <div class="gmf-reward-cell">
                            <strong><?= gmf_e($xpLabel) ?></strong>
                            <?php if ($rule['reward_badge']): ?>
                                <span class="gmf-reward-chip gmf-pastel-<?= gmf_e($rule['reward_badge_color']) ?>"><?= gmf_e($rule['reward_badge']) ?></span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td data-label="Frequency" data-gmf-col="frequency"><?= gmf_e($rule['frequency']) ?></td>
                    <td data-label="Times Triggered" data-gmf-col="count"><?= number_format($rule['times_triggered']) ?></td>
                    <td data-label="Status">
                        <span class="gmf-chip gmf-chip--dot <?= gmf_status_class($rule['status']) ?>" data-gmf-rule-status-pill><?= gmf_e($rule['status']) ?></span>
                    </td>
                    <td data-label="Last Triggered" data-gmf-col="last"><?= gmf_e($lastTriggered->format('d M Y')) ?>,<br><?= gmf_e($lastTriggered->format('H:i')) ?></td>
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
    <div class="gmf-table-footer">
        <span class="gmf-table-footer__count" data-gmf-rules-count aria-live="polite">Showing <?= $ruleCount ?> of <?= $ruleCount ?> rule<?= $ruleCount === 1 ? '' : 's' ?></span>
        <nav class="gmf-pagination gmf-pagination--compact" aria-label="Rules pagination" data-gmf-rules-pager></nav>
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
// Rule Builder - one single-screen WHEN / IF / THEN form shared by "New
// Rule" and every row's "Edit" (gamification-admin.js loads the defaults
// or that row's data-gmf-rule-config before the modal opens). Condition
// and reward rows are rendered client-side from the definition below.
gmf_modal_open('gmf-modal-rule', 'Rule Builder', 'Create a reward rule using simple WHEN / IF / THEN logic. No code required.', 'xl');
?>
<form class="gmf-rb" data-gmf-rule-builder novalidate data-definition="<?= gmf_e(json_encode($ruleBuilder)) ?>">
    <div class="gmf-field gmf-rb-name">
        <label for="gmf-rule-name">Rule name <span class="gmf-rb-required" aria-hidden="true">*</span></label>
        <input type="text" id="gmf-rule-name" data-gmf-rb-name data-gmf-autofocus maxlength="120" aria-required="true" aria-describedby="gmf-rule-name-error">
        <p class="gmf-rb-error" id="gmf-rule-name-error" data-gmf-rb-error-for="gmf-rule-name" hidden></p>
    </div>

    <div class="gmf-rb-flow" role="group" aria-label="Rule logic">
        <section class="gmf-rb-step gmf-rb-step--when" aria-labelledby="gmf-rb-when-title">
            <div class="gmf-rb-step__intro">
                <span class="gmf-rb-step__num" aria-hidden="true">1</span>
                <div>
                    <h4 class="gmf-rb-step__title" id="gmf-rb-when-title">When</h4>
                    <p class="gmf-rb-step__hint">When this happens</p>
                </div>
            </div>
            <div class="gmf-rb-step__body">
                <label class="gmf-rb-label" for="gmf-rule-event">Event <span class="gmf-rb-required" aria-hidden="true">*</span></label>
                <div class="gmf-rb-control gmf-rb-control--icon">
                    <span class="gmf-rb-control__icon" data-gmf-rb-event-icon aria-hidden="true"></span>
                    <select id="gmf-rule-event" data-gmf-rb-event aria-required="true" aria-describedby="gmf-rule-event-help gmf-rule-event-error">
                        <option value="">Select an event&hellip;</option>
                        <?php foreach ($ruleBuilder['events'] as $event): ?>
                            <option value="<?= gmf_e($event['code']) ?>"><?= gmf_e($event['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <p class="gmf-rb-help" id="gmf-rule-event-help" data-gmf-rb-event-help></p>
                <p class="gmf-rb-error" id="gmf-rule-event-error" data-gmf-rb-error-for="gmf-rule-event" hidden></p>
            </div>
        </section>

        <div class="gmf-rb-connector" aria-hidden="true"><i data-lucide="arrow-down"></i></div>

        <section class="gmf-rb-step gmf-rb-step--if" aria-labelledby="gmf-rb-if-title">
            <div class="gmf-rb-step__intro">
                <span class="gmf-rb-step__num" aria-hidden="true">2</span>
                <div>
                    <h4 class="gmf-rb-step__title" id="gmf-rb-if-title">If</h4>
                    <p class="gmf-rb-step__hint">Conditions <span class="gmf-rb-optional">Optional</span></p>
                </div>
            </div>
            <div class="gmf-rb-step__body">
                <p class="gmf-rb-instruction" id="gmf-rb-if-instruction">Add conditions to target specific scenarios. Leave empty to apply to all events.</p>
                <div class="gmf-rb-rows" data-gmf-rb-conditions role="list" aria-describedby="gmf-rb-if-instruction"></div>
                <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm gmf-rb-add" data-gmf-rb-add-condition><i data-lucide="plus" aria-hidden="true"></i> Add Condition</button>
            </div>
        </section>

        <div class="gmf-rb-connector" aria-hidden="true"><i data-lucide="arrow-down"></i></div>

        <section class="gmf-rb-step gmf-rb-step--then" aria-labelledby="gmf-rb-then-title">
            <div class="gmf-rb-step__intro">
                <span class="gmf-rb-step__num" aria-hidden="true">3</span>
                <div>
                    <h4 class="gmf-rb-step__title" id="gmf-rb-then-title">Then</h4>
                    <p class="gmf-rb-step__hint">Rewards <span class="gmf-rb-step__sub">What to award</span></p>
                </div>
            </div>
            <div class="gmf-rb-step__body">
                <p class="gmf-rb-instruction" id="gmf-rb-then-instruction">Add one or more rewards.</p>
                <div class="gmf-rb-rows" data-gmf-rb-rewards role="list" aria-describedby="gmf-rb-then-instruction"></div>
                <p class="gmf-rb-error" id="gmf-rb-rewards-error" data-gmf-rb-rewards-error hidden></p>
                <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm gmf-rb-add" data-gmf-rb-add-reward><i data-lucide="plus" aria-hidden="true"></i> Add Reward</button>
            </div>
        </section>
    </div>

    <section class="gmf-rb-panel gmf-rb-panel--preview" aria-labelledby="gmf-rb-preview-title">
        <div class="gmf-rb-panel__intro">
            <span class="gmf-rb-panel__icon gmf-pastel-blue" aria-hidden="true"><i data-lucide="eye"></i></span>
            <div>
                <h4 id="gmf-rb-preview-title">Rule preview</h4>
                <p>This is how your rule will work.</p>
            </div>
        </div>
        <p class="gmf-rb-preview" data-gmf-rb-preview aria-live="polite"></p>
    </section>

    <section class="gmf-rb-panel gmf-rb-panel--limits" aria-labelledby="gmf-rb-limits-title">
        <div class="gmf-rb-panel__intro">
            <span class="gmf-rb-panel__icon gmf-pastel-blue" aria-hidden="true"><i data-lucide="shield"></i></span>
            <div>
                <h4 id="gmf-rb-limits-title">Reward limits</h4>
                <p>Help prevent abuse with frequency and limits.</p>
            </div>
        </div>
        <div class="gmf-rb-limits">
            <div class="gmf-field">
                <label for="gmf-rule-frequency">Frequency <span class="gmf-rb-required" aria-hidden="true">*</span></label>
                <select id="gmf-rule-frequency" data-gmf-rb-frequency aria-required="true" aria-describedby="gmf-rule-frequency-help gmf-rule-frequency-error">
                    <?php foreach ($ruleBuilder['frequencies'] as $frequency): ?>
                        <option value="<?= gmf_e($frequency['code']) ?>"><?= gmf_e($frequency['label']) ?></option>
                    <?php endforeach; ?>
                </select>
                <small id="gmf-rule-frequency-help">How often this rule can award rewards.</small>
                <p class="gmf-rb-error" id="gmf-rule-frequency-error" data-gmf-rb-error-for="gmf-rule-frequency" hidden></p>
            </div>
            <div class="gmf-field">
                <label for="gmf-rule-max">Max per learner</label>
                <input type="number" id="gmf-rule-max" data-gmf-rb-max min="1" step="1" inputmode="numeric" placeholder="Unlimited" aria-describedby="gmf-rule-max-help gmf-rule-max-error">
                <small id="gmf-rule-max-help" data-gmf-rb-max-help data-default="Maximum number of times per learner.">Maximum number of times per learner.</small>
                <p class="gmf-rb-error" id="gmf-rule-max-error" data-gmf-rb-error-for="gmf-rule-max" hidden></p>
            </div>
            <div class="gmf-field">
                <label for="gmf-rule-cooldown">Cooldown (hours)</label>
                <input type="number" id="gmf-rule-cooldown" data-gmf-rb-cooldown min="0" step="1" inputmode="numeric" placeholder="0" aria-describedby="gmf-rule-cooldown-help gmf-rule-cooldown-error">
                <small id="gmf-rule-cooldown-help" data-gmf-rb-cooldown-help data-default="Minimum time between rewards.">Minimum time between rewards.</small>
                <p class="gmf-rb-error" id="gmf-rule-cooldown-error" data-gmf-rb-error-for="gmf-rule-cooldown" hidden></p>
            </div>
        </div>
    </section>
</form>
<?php gmf_modal_close('<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button><button type="button" class="gmf-btn" data-gmf-rule-save>Save Rule</button>'); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
