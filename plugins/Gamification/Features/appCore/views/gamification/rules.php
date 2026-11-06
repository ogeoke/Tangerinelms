<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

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
<section class="gmf-card gmf-manage-card gmf-rules-card" aria-labelledby="gmf-rules-title" data-gmf-rules-card data-gmf-size="lg" data-gmf-catalog-endpoint="index.php?r=adm/gamification/rules" data-gmf-csrf="<?= gmf_e($csrfToken) ?>">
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
        <select id="gmf-rules-status" class="gmf-manage-card__filter gmf-rules-filters__status" aria-label="Filter by status">
            <option value="all">All statuses</option>
            <option value="active">Active</option>
            <option value="disabled">Disabled</option>
        </select>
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
            <?php include __DIR__ . '/partials/_rule-rows.php'; ?>
            </tbody>
        </table>
    </div>
    <div data-gmf-rules-empty hidden>
        <?php gmf_empty_state('search-x', 'No reward rules found', $ruleCount ? 'Try changing your search or status filter.' : 'Create a rule with "New Rule" to start rewarding learners.', $ruleCount ? '<button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm" data-gmf-rules-reset>Reset filters</button>' : ''); ?>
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
                <p class="gmf-rb-help" data-gmf-rb-no-fields hidden>This event has no fields to test: the rule applies to every occurrence.</p>
                <p class="gmf-rb-error" id="gmf-rb-conditions-error" data-gmf-rb-conditions-error hidden></p>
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
