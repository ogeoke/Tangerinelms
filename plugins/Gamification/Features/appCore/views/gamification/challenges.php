<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';

$gmfStats = $challengeSummary;
$gmfStatsLabel = 'Challenge summary';
include __DIR__ . '/partials/_stat-cards.php';

$challengeCount = count($challenges);
$formatDate = static fn(string $date): string => date('d M Y', strtotime($date));
$pointLabel = \Plugin\Gamification\Support\GamificationMockData::terminology()['plural'];
?>
<section class="gmf-card gmf-manage-card gmf-manage-card--wide-tools" aria-labelledby="gmf-challenges-title">
    <div class="gmf-card__header gmf-manage-card__header">
        <div>
            <h3 id="gmf-challenges-title">Challenges</h3>
            <p>Time-limited challenges that encourage learner engagement through friendly competition.</p>
        </div>
        <div class="gmf-manage-card__tools">
            <label class="gmf-search-field">
                <i data-lucide="search" aria-hidden="true"></i>
                <input type="search" id="gmf-challenges-search" placeholder="Search challenges&hellip;" aria-label="Search challenges" autocomplete="off">
            </label>
            <select id="gmf-challenges-status" class="gmf-manage-card__filter" aria-label="Filter by status">
                <option value="">All statuses</option>
                <?php foreach ($challengeStatuses as $status): ?><option value="<?= gmf_e(strtolower($status)) ?>"><?= gmf_e($status) ?></option><?php endforeach; ?>
            </select>
            <select id="gmf-challenges-type" class="gmf-manage-card__filter" aria-label="Filter by type">
                <option value="">All types</option>
                <?php foreach ($challengeTypes as $type): ?><option value="<?= gmf_e($type) ?>"><?= gmf_e($type) ?></option><?php endforeach; ?>
            </select>
            <button type="button" class="gmf-btn gmf-manage-card__create" data-gmf-open-modal="gmf-modal-challenge"><i data-lucide="plus" aria-hidden="true"></i> Create Challenge</button>
        </div>
    </div>

    <div class="gmf-table-wrap" data-gmf-challenges-wrap>
        <table class="gmf-table gmf-challenges-table" data-gmf-challenges-table data-per-page="<?= (int)$challengesPerPage ?>">
            <colgroup>
                <col class="gmf-challenges-col--name">
                <col class="gmf-challenges-col--type">
                <col class="gmf-challenges-col--requirement">
                <col class="gmf-challenges-col--reward">
                <col class="gmf-challenges-col--winners">
                <col class="gmf-challenges-col--window">
                <col class="gmf-challenges-col--participants">
                <col class="gmf-challenges-col--status">
                <col class="gmf-table__actions-col">
            </colgroup>
            <thead>
            <tr>
                <th scope="col">Challenge</th>
                <th scope="col">Type</th>
                <th scope="col">Requirement</th>
                <th scope="col">Reward</th>
                <th scope="col">Winners</th>
                <th scope="col">Window</th>
                <th scope="col">Participants</th>
                <th scope="col">Status</th>
                <th scope="col" class="gmf-table__actions-col">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($challenges as $c): ?>
                <?php $statusKey = strtolower($c['status']); ?>
                <tr data-gmf-challenge-row
                    data-status="<?= gmf_e($statusKey) ?>"
                    data-type="<?= gmf_e($c['type']) ?>"
                    data-search="<?= gmf_e(strtolower(implode(' ', [$c['title'], $c['description'], $c['requirement'], $c['type']]))) ?>"
                    data-gmf-challenge='<?= gmf_e(json_encode(['id' => $c['id'], 'title' => $c['title'], 'type' => $c['type'], 'participants' => $c['participants'], 'max_winners' => $c['max_winners'], 'status' => $c['status']])) ?>'
                    data-gmf-challenge-config="<?= gmf_e(json_encode(\Plugin\Gamification\Support\GamificationMockData::challengeBuilderConfig($c))) ?>">
                    <td data-label="Challenge">
                        <div class="gmf-icon-cell">
                            <span class="gmf-icon-cell__icon gmf-pastel-<?= gmf_e($c['tone']) ?>"><i data-lucide="<?= gmf_e($c['icon']) ?>" aria-hidden="true"></i></span>
                            <div class="gmf-cell-stack">
                                <strong><?= gmf_e($c['title']) ?></strong>
                                <span><?= gmf_e($c['description']) ?></span>
                            </div>
                        </div>
                    </td>
                    <td data-label="Type"><?= gmf_e($c['type']) ?></td>
                    <td data-label="Requirement" class="gmf-muted-ink"><?= gmf_e($c['requirement']) ?></td>
                    <td data-label="Reward" class="gmf-cell-figure"<?= $c['reward_badge'] ? ' title="Also awards the ' . gmf_e($c['reward_badge']) . ' badge"' : '' ?>>+<?= gmf_e(\Plugin\Gamification\Support\GamificationMockData::formatXp($c['reward_xp'])) ?></td>
                    <td data-label="Winners" class="gmf-muted-ink"><?= gmf_e($c['winners_label']) ?></td>
                    <td data-label="Window" class="gmf-muted-ink gmf-challenges-table__window"><?= gmf_e($formatDate($c['start_date'])) ?> &ndash;<br><?= gmf_e($formatDate($c['end_date'])) ?></td>
                    <td data-label="Participants" class="gmf-cell-figure"><?= number_format($c['participants']) ?></td>
                    <td data-label="Status"><span class="gmf-chip gmf-chip--dot <?= gmf_status_class($c['status']) ?>" data-gmf-challenge-status-pill><?= gmf_e($c['status']) ?></span></td>
                    <td data-label="Actions" class="gmf-table__actions-col">
                        <div class="gmf-table-actions">
                            <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-open-modal="gmf-modal-challenge" aria-label="Edit <?= gmf_e($c['title']) ?>">Edit</button>
                            <div class="gmf-row-menu-wrap">
                                <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" data-gmf-row-menu-trigger aria-haspopup="true" aria-expanded="false" aria-label="More actions for <?= gmf_e($c['title']) ?>"><i data-lucide="ellipsis-vertical" aria-hidden="true"></i></button>
                                <ul class="dropdown-menu gmf-row-menu" role="menu" aria-label="More actions for <?= gmf_e($c['title']) ?>" data-gmf-challenge-menu></ul>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div data-gmf-challenges-empty hidden>
        <?php gmf_empty_state('search-x', 'No challenges found', 'Try a different search, status or type.'); ?>
    </div>
    <div class="gmf-table-footer">
        <span class="gmf-table-footer__count" data-gmf-challenges-count aria-live="polite">Showing <?= min($challengeCount, (int)$challengesPerPage) ?> of <?= $challengeCount ?> challenges</span>
        <nav class="gmf-pagination gmf-pagination--compact" aria-label="Challenges pagination" data-gmf-challenges-pager></nav>
    </div>
</section>

<?php
// Read-only participant list (Phase 2 mock: a sample of the mock learners).
gmf_modal_open('gmf-modal-challenge-participants', 'Participants', 'Learners taking part in this challenge.');
?>
<div class="gmf-participants" data-gmf-participants data-pool="<?= gmf_e(json_encode(array_map(static fn($l) => ['name' => $l['name'], 'initials' => $l['initials'], 'department' => $l['department']], $participantPool))) ?>">
    <p class="gmf-participants__summary" data-gmf-participants-summary></p>
    <div class="gmf-table-wrap" data-gmf-participants-wrap>
        <table class="gmf-table gmf-participants__table">
            <thead><tr><th scope="col">Learner</th><th scope="col">Department</th><th scope="col">Result</th></tr></thead>
            <tbody data-gmf-participants-rows></tbody>
        </table>
    </div>
    <div data-gmf-participants-empty hidden>
        <?php gmf_empty_state('users', 'No participants yet', 'Learners appear here once the challenge opens and they start taking part.'); ?>
    </div>
</div>
<?php gmf_modal_close('<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Close</button>'); ?>

<?php
// Challenge Builder: one modal and one form for Create, Edit and Duplicate.
// The seven steps are panels of the same wizard shell; a single JS state
// object (initChallengeBuilder in gamification-admin.js) drives the
// stepper, every live preview and the Review summary. Types, triggers,
// condition fields, option sources, badges and eligibility options all come
// from GamificationMockData::challengeBuilderDefinition().
// Static: the backdrop and Escape never close it; X / Cancel ask before
// discarding unsaved changes (gmf-modal-challenge-discard below).
gmf_modal_open('gmf-modal-challenge', 'Challenge Builder', 'Individual challenges only — no team challenges.', 'xl', 'gmf-modal--challenge-builder', ['static' => true]);
$cb = $challengeBuilder;
$cbDefaults = $cb['defaults'];
$cbSteps = [
    ['key' => 'details', 'label' => 'Details'],
    ['key' => 'trigger', 'label' => 'Trigger'],
    ['key' => 'conditions', 'label' => 'Conditions'],
    ['key' => 'rewards', 'label' => 'Rewards'],
    ['key' => 'eligibility', 'label' => 'Eligibility'],
    ['key' => 'schedule', 'label' => 'Schedule'],
    ['key' => 'review', 'label' => 'Review'],
];
$cbPreviewHead = static function (string $id, string $title, string $text): void {
    echo '<div class="gmf-cb-preview__head"><span class="gmf-cb-preview__eye" aria-hidden="true"><i data-lucide="eye"></i></span>'
        . '<div><h5 id="' . gmf_e($id) . '">' . gmf_e($title) . '</h5><p>' . gmf_e($text) . '</p></div></div>';
};
$cbPoints = $cb['point_label'];
?>
<form class="gmf-cb" id="gmf-challenge-builder" data-gmf-challenge-builder novalidate data-definition="<?= gmf_e(json_encode($cb)) ?>">
    <nav class="gmf-cb-steps" aria-label="Challenge Builder steps">
        <ol>
            <?php foreach ($cbSteps as $i => $step): ?>
                <li><button type="button" class="gmf-cb-step" data-gmf-cb-goto="<?= $i ?>" aria-controls="gmf-cb-panel-<?= gmf_e($step['key']) ?>">
                    <span class="gmf-cb-step__num" data-gmf-cb-step-num aria-hidden="true"><?= $i + 1 ?></span>
                    <span class="gmf-cb-step__label"><?= gmf_e($step['label']) ?></span>
                    <span class="gmf-sr-only" data-gmf-cb-step-state></span>
                </button></li>
            <?php endforeach; ?>
        </ol>
    </nav>

    <?php // ------------------------------------------------ 1. Details ?>
    <section class="gmf-cb-panel" id="gmf-cb-panel-details" data-gmf-cb-panel aria-labelledby="gmf-cb-h-details" tabindex="-1">
        <h4 class="gmf-sr-only" id="gmf-cb-h-details">Details</h4>
        <div class="gmf-cb-layout">
            <div class="gmf-cb-main">
                <div class="gmf-field">
                    <label for="gmf-cb-type">Challenge type <span class="gmf-required" aria-hidden="true">*</span></label>
                    <div class="gmf-select-icon">
                        <span class="gmf-select-icon__icon gmf-pastel-blue" data-gmf-cb-icon="type" aria-hidden="true"></span>
                        <select id="gmf-cb-type" data-gmf-cb="type" data-gmf-autofocus aria-required="true" aria-describedby="gmf-cb-type-help gmf-cb-type-error">
                            <?php foreach ($cb['types'] as $type): ?><option value="<?= gmf_e($type['value']) ?>"><?= gmf_e($type['label']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <small id="gmf-cb-type-help" data-gmf-cb-p="type-help"></small>
                    <p class="gmf-field-error" id="gmf-cb-type-error" hidden></p>
                </div>
                <div class="gmf-cb-pair">
                    <div class="gmf-field">
                        <label for="gmf-cb-title">Challenge title <span class="gmf-required" aria-hidden="true">*</span></label>
                        <input type="text" id="gmf-cb-title" data-gmf-cb="title" maxlength="100" placeholder="e.g. First Course Finisher" aria-required="true" aria-describedby="gmf-cb-title-help gmf-cb-title-error">
                        <small id="gmf-cb-title-help">Give your challenge a clear and motivating name.</small>
                        <p class="gmf-field-error" id="gmf-cb-title-error" hidden></p>
                    </div>
                    <?php gmf_icon_field('gmf-cb-icon', 'icon', $cbDefaults['icon'], [
                        'label' => 'Challenge icon',
                        'required' => true,
                        'help' => 'Choose an icon from the Lucide library.',
                        'subtitle' => 'Select a Lucide icon to represent this challenge.',
                        'clearable' => true,
                        'choose_button' => false,
                        'friendly_name' => true,
                    ]); ?>
                </div>
                <div class="gmf-field">
                    <label for="gmf-cb-description">Description <span class="gmf-required" aria-hidden="true">*</span></label>
                    <textarea id="gmf-cb-description" data-gmf-cb="description" rows="3" maxlength="<?= (int)$cb['description_max'] ?>" placeholder="e.g. Be the first to complete Cybersecurity Essentials." aria-required="true" aria-describedby="gmf-cb-description-help gmf-cb-description-count gmf-cb-description-error"></textarea>
                    <p class="gmf-field-error" id="gmf-cb-description-error" hidden></p>
                    <div class="gmf-field-meta">
                        <small id="gmf-cb-description-help">Describe the purpose of this challenge and what learners need to do.</small>
                        <small class="gmf-char-count" id="gmf-cb-description-count" data-gmf-cb-p="description-count">0 / <?= (int)$cb['description_max'] ?></small>
                    </div>
                </div>
                <?php gmf_callout('info', 'Tip', 'Keep the title and description clear and engaging. This will be visible to learners on the challenge page.'); ?>
            </div>
            <aside class="gmf-cb-preview" aria-labelledby="gmf-cb-ph-details">
                <?php $cbPreviewHead('gmf-cb-ph-details', 'Challenge Preview', 'This is how the challenge will appear to learners.'); ?>
                <div class="gmf-cb-card gmf-cb-card--center" aria-live="polite">
                    <span class="gmf-cb-hero-icon gmf-pastel-blue" data-gmf-cb-icon="challenge" aria-hidden="true"></span>
                    <span class="gmf-cb-type-chip"><span data-gmf-cb-icon="type" aria-hidden="true"></span><span data-gmf-cb-p="type"></span></span>
                    <strong class="gmf-cb-card__title" data-gmf-cb-p="title"></strong>
                    <p class="gmf-cb-card__desc" data-gmf-cb-p="description"></p>
                    <span class="gmf-xp-pill gmf-entity-preview__xp gmf-cb-xp-pill"><i data-lucide="trophy" aria-hidden="true"></i> <span data-gmf-cb-p="xp-plus"></span></span>
                    <div class="gmf-cb-card__meta">
                        <span><i data-lucide="user-round" aria-hidden="true"></i> Individual challenge</span>
                        <span><i data-lucide="calendar-days" aria-hidden="true"></i> <span data-gmf-cb-p="starts"></span></span>
                    </div>
                </div>
            </aside>
        </div>
    </section>

    <?php // ------------------------------------------------ 2. Trigger (no trigger scope: Conditions refine it) ?>
    <section class="gmf-cb-panel" id="gmf-cb-panel-trigger" data-gmf-cb-panel aria-labelledby="gmf-cb-h-trigger" tabindex="-1" hidden>
        <h4 class="gmf-sr-only" id="gmf-cb-h-trigger">Trigger</h4>
        <div class="gmf-cb-layout">
            <div class="gmf-cb-main">
                <div class="gmf-field">
                    <label for="gmf-cb-trigger">Trigger event <span class="gmf-required" aria-hidden="true">*</span></label>
                    <div class="gmf-select-icon">
                        <span class="gmf-select-icon__icon gmf-pastel-blue" data-gmf-cb-icon="trigger" aria-hidden="true"></span>
                        <select id="gmf-cb-trigger" data-gmf-cb="trigger" aria-required="true" aria-describedby="gmf-cb-trigger-help gmf-cb-trigger-error">
                            <option value="">Select a trigger event&hellip;</option>
                            <?php foreach ($cb['events'] as $event): ?><option value="<?= gmf_e($event['code']) ?>"><?= gmf_e($event['label']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <small id="gmf-cb-trigger-help">This determines which LMS event moves a learner&rsquo;s progress forward.</small>
                    <p class="gmf-field-error" id="gmf-cb-trigger-error" hidden></p>
                </div>
                <p class="gmf-cb-notice" data-gmf-cb-trigger-notice role="status" hidden></p>
                <div class="gmf-cb-explain" data-gmf-cb-trigger-explain>
                    <div class="gmf-cb-explain__head">
                        <span class="gmf-cb-explain__icon" data-gmf-cb-icon="trigger" aria-hidden="true"></span>
                        <div><strong data-gmf-cb-p="trigger-label"></strong><p data-gmf-cb-p="trigger-summary"></p></div>
                    </div>
                    <h5>How it works</h5>
                    <ol class="gmf-cb-howto">
                        <li><span class="gmf-cb-howto__num" aria-hidden="true">1</span><span data-gmf-cb-p="trigger-step"></span></li>
                        <li><span class="gmf-cb-howto__num" aria-hidden="true">2</span><span>The system records the event and updates the learner&rsquo;s progress for this challenge.</span></li>
                        <li><span class="gmf-cb-howto__num" aria-hidden="true">3</span><span>If the challenge conditions are met, the learner will become eligible for the reward.</span></li>
                    </ol>
                </div>
            </div>
            <aside class="gmf-cb-preview" aria-labelledby="gmf-cb-ph-trigger">
                <?php $cbPreviewHead('gmf-cb-ph-trigger', 'Trigger Preview', 'This is the event that will be monitored for this challenge.'); ?>
                <ol class="gmf-cb-flow">
                    <li class="gmf-cb-flow__item">
                        <span class="gmf-cb-flow__icon" data-gmf-cb-icon="trigger" aria-hidden="true"></span>
                        <div><strong data-gmf-cb-p="trigger-label"></strong><span data-gmf-cb-p="trigger-action"></span></div>
                    </li>
                    <li class="gmf-cb-flow__item">
                        <span class="gmf-cb-flow__icon" aria-hidden="true"><i data-lucide="user-round"></i></span>
                        <div><strong>Progress Updated</strong><span>Challenge progress is increased</span></div>
                    </li>
                    <li class="gmf-cb-flow__item">
                        <span class="gmf-cb-flow__icon" aria-hidden="true"><i data-lucide="trophy"></i></span>
                        <div><strong>Check Conditions</strong><span>If conditions are met, learner becomes eligible for the reward</span></div>
                    </li>
                </ol>
                <?php gmf_callout('success', 'Good to know', 'You will define specific courses, categories or other criteria in the next step (Conditions).'); ?>
            </aside>
        </div>
    </section>

    <?php // ------------------------------------------------ 3. Conditions ?>
    <section class="gmf-cb-panel" id="gmf-cb-panel-conditions" data-gmf-cb-panel aria-labelledby="gmf-cb-h-conditions" tabindex="-1" hidden>
        <div class="gmf-cb-layout">
            <div class="gmf-cb-main">
                <div class="gmf-cb-intro">
                    <h4 id="gmf-cb-h-conditions">Conditions <span>(optional)</span></h4>
                    <p id="gmf-cb-conditions-intro">Define specific criteria that must be met for a learner&rsquo;s progress to count towards this challenge. Leave empty to qualify on the trigger alone.</p>
                </div>
                <div class="gmf-cb-conditions" data-gmf-cb-conditions role="list" aria-describedby="gmf-cb-conditions-intro"></div>
                <p class="gmf-cb-empty" data-gmf-cb-conditions-empty>No conditions added &mdash; every <strong data-gmf-cb-p="trigger-label"></strong> event counts towards this challenge.</p>
                <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm gmf-cb-add" data-gmf-cb-add-condition><i data-lucide="plus" aria-hidden="true"></i> Add Condition</button>
                <?php gmf_callout('info', 'Condition logic', [
                    'All conditions must be met for a learner&rsquo;s progress to count towards this challenge (AND logic).',
                    'For example, the course must be Cybersecurity Essentials and its completion status must be Completed.',
                ], ['list' => false, 'html' => true]); ?>
            </div>
            <aside class="gmf-cb-preview" aria-labelledby="gmf-cb-ph-conditions">
                <?php $cbPreviewHead('gmf-cb-ph-conditions', 'Condition Preview', 'This is how the conditions will be applied.'); ?>
                <div class="gmf-cb-cond-preview" data-gmf-cb-cond-preview aria-live="polite"></div>
                <?php gmf_callout('success', 'Good to know', [
                    'You can add multiple conditions to refine who qualifies for the reward.',
                    'Leave empty to qualify on the trigger event alone.',
                    'Use the next step (Rewards) to define what learners receive when the conditions are met.',
                ]); ?>
            </aside>
        </div>
    </section>

    <?php // ------------------------------------------------ 4. Rewards ?>
    <section class="gmf-cb-panel" id="gmf-cb-panel-rewards" data-gmf-cb-panel aria-labelledby="gmf-cb-h-rewards" tabindex="-1" hidden>
        <div class="gmf-cb-layout">
            <div class="gmf-cb-main">
                <div class="gmf-cb-intro">
                    <h4 id="gmf-cb-h-rewards">Configure rewards</h4>
                    <p>Set what learners will receive when they successfully complete this challenge.</p>
                </div>
                <div class="gmf-cb-setting">
                    <span class="gmf-cb-setting__icon gmf-pastel-yellow" aria-hidden="true"><i data-lucide="trophy"></i></span>
                    <div class="gmf-cb-setting__text">
                        <label for="gmf-cb-xp"><?= gmf_e($cbPoints) ?> reward <span class="gmf-required" aria-hidden="true">*</span></label>
                        <p>Points awarded to winning learners.</p>
                    </div>
                    <div class="gmf-field gmf-cb-setting__control">
                        <div class="gmf-input-group">
                            <input type="number" id="gmf-cb-xp" data-gmf-cb="xp" min="0" step="1" inputmode="numeric" aria-required="true" aria-describedby="gmf-cb-xp-help gmf-cb-xp-error">
                            <span class="gmf-input-group__suffix"><?= gmf_e($cbPoints) ?></span>
                        </div>
                        <small id="gmf-cb-xp-help">Enter the amount of <?= gmf_e($cbPoints) ?> to award.</small>
                        <p class="gmf-field-error" id="gmf-cb-xp-error" hidden></p>
                    </div>
                </div>
                <div class="gmf-cb-setting">
                    <span class="gmf-cb-setting__icon gmf-pastel-purple" aria-hidden="true"><i data-lucide="award"></i></span>
                    <div class="gmf-cb-setting__text">
                        <label for="gmf-cb-badge">Badge reward (optional)</label>
                        <p>Select a badge to award to winning learners.</p>
                    </div>
                    <div class="gmf-field gmf-cb-setting__control">
                        <div class="gmf-select-icon">
                            <span class="gmf-select-icon__icon" data-gmf-cb-icon="badge-select" aria-hidden="true"></span>
                            <select id="gmf-cb-badge" data-gmf-cb="badge">
                                <option value="">No badge</option>
                                <?php foreach ($cb['badges'] as $badge): ?><option value="<?= gmf_e($badge['name']) ?>"><?= gmf_e($badge['name']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <button type="button" class="gmf-cb-link" data-gmf-cb-badge-toggle aria-expanded="false" aria-controls="gmf-cb-badge-details" hidden><i data-lucide="external-link" aria-hidden="true"></i> <span>View badge details</span></button>
                        <div class="gmf-cb-badge-details" id="gmf-cb-badge-details" data-gmf-cb-badge-details hidden>
                            <span class="gmf-cb-badge-details__icon" data-gmf-cb-icon="badge" aria-hidden="true"></span>
                            <div>
                                <strong data-gmf-cb-p="badge"></strong>
                                <p data-gmf-cb-p="badge-description"></p>
                                <small data-gmf-cb-p="badge-meta"></small>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="gmf-cb-setting">
                    <span class="gmf-cb-setting__icon gmf-pastel-blue" aria-hidden="true"><i data-lucide="users"></i></span>
                    <div class="gmf-cb-setting__text">
                        <label for="gmf-cb-winners">Maximum winners <span class="gmf-required" aria-hidden="true">*</span></label>
                        <p>Set how many learners can win this challenge.</p>
                    </div>
                    <div class="gmf-field gmf-cb-setting__control">
                        <input type="number" id="gmf-cb-winners" data-gmf-cb="max_winners" min="0" step="1" inputmode="numeric" aria-required="true" aria-describedby="gmf-cb-winners-help gmf-cb-winners-error">
                        <small id="gmf-cb-winners-help">Set to 1 for a single winner or 0 for unlimited winners.</small>
                        <p class="gmf-field-error" id="gmf-cb-winners-error" hidden></p>
                    </div>
                </div>
                <?php gmf_callout('info', 'Reward information', [
                    'Learners who meet all the challenge conditions within the challenge period will receive the configured rewards.',
                    'For “First to Complete” challenges, consider limiting the number of winners.',
                    'Badges are optional and can be managed in the Badges section.',
                ]); ?>
            </div>
            <aside class="gmf-cb-preview" aria-labelledby="gmf-cb-ph-rewards">
                <?php $cbPreviewHead('gmf-cb-ph-rewards', 'Reward Preview', 'This is how the reward will appear to learners.'); ?>
                <div class="gmf-cb-card" aria-live="polite">
                    <div class="gmf-cb-card__hero">
                        <span class="gmf-cb-hero-icon gmf-pastel-blue" aria-hidden="true"><i data-lucide="trophy"></i></span>
                        <strong class="gmf-cb-card__amount" data-gmf-cb-p="xp-plus"></strong>
                    </div>
                    <ul class="gmf-cb-rows">
                        <li data-gmf-cb-badge-row>
                            <span class="gmf-cb-rows__icon" data-gmf-cb-icon="badge" aria-hidden="true"></span>
                            <div><small>Badge</small><strong data-gmf-cb-p="badge-or-none"></strong></div>
                        </li>
                        <li>
                            <span class="gmf-cb-rows__icon gmf-pastel-blue" aria-hidden="true"><i data-lucide="users"></i></span>
                            <div><small>Winners</small><strong data-gmf-cb-p="winners"></strong></div>
                        </li>
                    </ul>
                </div>
                <?php gmf_callout('success', 'Tip', 'Combine ' . $cbPoints . ' with a badge to make the challenge more engaging and rewarding for learners.'); ?>
            </aside>
        </div>
    </section>

    <?php // ------------------------------------------------ 5. Eligibility ?>
    <section class="gmf-cb-panel" id="gmf-cb-panel-eligibility" data-gmf-cb-panel aria-labelledby="gmf-cb-h-eligibility" tabindex="-1" hidden>
        <div class="gmf-cb-layout">
            <div class="gmf-cb-main">
                <div class="gmf-cb-intro">
                    <h4 id="gmf-cb-h-eligibility">Who can participate?</h4>
                    <p>Define which learners can join this challenge.</p>
                </div>
                <div class="gmf-field">
                    <label for="gmf-cb-eligibility">Eligibility <span class="gmf-required" aria-hidden="true">*</span></label>
                    <div class="gmf-select-icon">
                        <span class="gmf-select-icon__icon gmf-pastel-blue" data-gmf-cb-icon="eligibility" aria-hidden="true"></span>
                        <select id="gmf-cb-eligibility" data-gmf-cb="eligibility" aria-required="true" aria-describedby="gmf-cb-eligibility-help gmf-cb-eligibility-error">
                            <?php foreach ($cb['eligibility'] as $option): ?><option value="<?= gmf_e($option['value']) ?>"><?= gmf_e($option['label']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <small id="gmf-cb-eligibility-help" data-gmf-cb-p="eligibility-help"></small>
                    <p class="gmf-field-error" id="gmf-cb-eligibility-error" hidden></p>
                </div>
                <?php gmf_callout('info', '', 'Specific learner, group or organizational unit options will be available in a future update.'); ?>
                <div class="gmf-cb-toggle">
                    <div>
                        <label for="gmf-cb-optin">Require learners to join</label>
                        <p id="gmf-cb-optin-help">If enabled, learners must opt in to participate. Otherwise, everyone participates automatically.</p>
                    </div>
                    <label class="gmf-switch"><input type="checkbox" id="gmf-cb-optin" data-gmf-cb="opt_in" aria-describedby="gmf-cb-optin-help"><span class="gmf-switch__track"></span></label>
                </div>
            </div>
            <aside class="gmf-cb-preview" aria-labelledby="gmf-cb-ph-eligibility">
                <?php $cbPreviewHead('gmf-cb-ph-eligibility', 'Eligibility Preview', 'This shows who will be eligible for this challenge.'); ?>
                <div class="gmf-cb-card" aria-live="polite">
                    <div class="gmf-cb-card__hero">
                        <span class="gmf-cb-hero-icon gmf-pastel-blue" data-gmf-cb-icon="eligibility" aria-hidden="true"></span>
                        <strong class="gmf-cb-card__title" data-gmf-cb-p="eligibility"></strong>
                        <p class="gmf-cb-card__desc" data-gmf-cb-p="eligibility-help"></p>
                    </div>
                    <ul class="gmf-cb-rows">
                        <li>
                            <span class="gmf-cb-rows__icon gmf-pastel-blue" aria-hidden="true"><i data-lucide="user-plus"></i></span>
                            <div><strong>Learners must join</strong><small data-gmf-cb-p="opt-in-long"></small></div>
                        </li>
                    </ul>
                </div>
                <?php gmf_callout('success', 'Good to know', [
                    'Eligibility defines who can take part in the challenge.',
                    'Combine it with Conditions to further refine who qualifies.',
                    'Leaving the challenge open to all learners is a good way to increase participation.',
                ]); ?>
            </aside>
        </div>
    </section>

    <?php // ------------------------------------------------ 6. Schedule ?>
    <section class="gmf-cb-panel" id="gmf-cb-panel-schedule" data-gmf-cb-panel aria-labelledby="gmf-cb-h-schedule" tabindex="-1" hidden>
        <div class="gmf-cb-layout">
            <div class="gmf-cb-main">
                <div class="gmf-cb-intro">
                    <h4 id="gmf-cb-h-schedule">Challenge period</h4>
                    <p>Set the start and end dates for this challenge. Learner progress will only be tracked during this period.</p>
                </div>
                <div class="gmf-cb-pair">
                    <div class="gmf-field">
                        <label for="gmf-cb-start">Start date <span class="gmf-required" aria-hidden="true">*</span></label>
                        <input type="date" id="gmf-cb-start" data-gmf-cb="start_date" aria-required="true" aria-describedby="gmf-cb-start-error">
                        <p class="gmf-field-error" id="gmf-cb-start-error" hidden></p>
                    </div>
                    <div class="gmf-field">
                        <label for="gmf-cb-end">End date <span class="gmf-required" aria-hidden="true">*</span></label>
                        <input type="date" id="gmf-cb-end" data-gmf-cb="end_date" aria-required="true" aria-describedby="gmf-cb-end-error">
                        <p class="gmf-field-error" id="gmf-cb-end-error" hidden></p>
                    </div>
                </div>
                <div class="gmf-cb-duration" data-gmf-cb-duration aria-live="polite">
                    <span class="gmf-cb-duration__icon" aria-hidden="true"><i data-lucide="clock"></i></span>
                    <div><strong data-gmf-cb-p="duration-title"></strong><p data-gmf-cb-p="duration-range"></p></div>
                </div>
                <?php gmf_callout('info', 'Schedule information', [
                    'Learner progress is only counted within the selected date range.',
                    'The challenge will automatically start and end on the specified dates.',
                ]); ?>
            </div>
            <aside class="gmf-cb-preview" aria-labelledby="gmf-cb-ph-schedule">
                <?php $cbPreviewHead('gmf-cb-ph-schedule', 'Schedule Preview', 'This shows when the challenge will be active.'); ?>
                <ol class="gmf-cb-card gmf-cb-timeline">
                    <li>
                        <span class="gmf-cb-timeline__dot gmf-cb-timeline__dot--start" aria-hidden="true"><i data-lucide="play"></i></span>
                        <div><small>Start date</small><strong data-gmf-cb-p="start-long"></strong><span>12:00 AM (server time)</span></div>
                    </li>
                    <li>
                        <span class="gmf-cb-timeline__dot gmf-cb-timeline__dot--end" aria-hidden="true"><i data-lucide="square"></i></span>
                        <div><small>End date</small><strong data-gmf-cb-p="end-long"></strong><span>11:59 PM (server time)</span></div>
                    </li>
                    <li>
                        <span class="gmf-cb-timeline__dot gmf-cb-timeline__dot--duration" aria-hidden="true"><i data-lucide="calendar-days"></i></span>
                        <div><small>Duration</small><strong data-gmf-cb-p="duration"></strong></div>
                    </li>
                </ol>
                <?php gmf_callout('success', 'Good to know', 'Learner progress will be tracked automatically during this period based on the selected trigger and conditions.'); ?>
            </aside>
        </div>
    </section>

    <?php // ------------------------------------------------ 7. Review ?>
    <section class="gmf-cb-panel" id="gmf-cb-panel-review" data-gmf-cb-panel aria-labelledby="gmf-cb-h-review" tabindex="-1" hidden>
        <div class="gmf-cb-layout">
            <div class="gmf-cb-main">
                <div class="gmf-cb-intro">
                    <h4 id="gmf-cb-h-review">Review and create</h4>
                    <p data-gmf-cb-p="review-intro">Review your challenge configuration before creating it. You can go back to any step to make changes.</p>
                </div>
                <?php
                $cbSummaries = [
                    ['details', 'Details', 'file-text', 'blue', 0],
                    ['trigger', 'Trigger', 'zap', 'green', 1],
                    ['conditions', 'Conditions', 'sliders-horizontal', 'purple', 2],
                    ['rewards', 'Rewards', 'trophy', 'yellow', 3],
                    ['eligibility', 'Eligibility', 'users', 'blue', 4],
                    ['schedule', 'Schedule', 'calendar-days', 'red', 5],
                ];
                ?>
                <div class="gmf-cb-summaries">
                    <?php foreach ($cbSummaries as [$key, $label, $icon, $tone, $step]): ?>
                        <article class="gmf-cb-summary" aria-labelledby="gmf-cb-sum-<?= gmf_e($key) ?>">
                            <span class="gmf-cb-summary__icon gmf-pastel-<?= gmf_e($tone) ?>" aria-hidden="true"><i data-lucide="<?= gmf_e($icon) ?>"></i></span>
                            <h5 id="gmf-cb-sum-<?= gmf_e($key) ?>"><?= gmf_e($label) ?></h5>
                            <dl data-gmf-cb-summary="<?= gmf_e($key) ?>"></dl>
                            <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-cb-summary__edit" data-gmf-cb-goto="<?= (int)$step ?>" aria-label="Edit <?= gmf_e(strtolower($label)) ?>"><i data-lucide="pencil" aria-hidden="true"></i> Edit</button>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
            <aside class="gmf-cb-preview" aria-labelledby="gmf-cb-ph-review">
                <?php $cbPreviewHead('gmf-cb-ph-review', 'Challenge Preview', 'This is how the challenge will appear to learners.'); ?>
                <div class="gmf-cb-card gmf-cb-learner-card">
                    <div class="gmf-cb-learner-card__top">
                        <span class="gmf-cb-hero-icon gmf-cb-hero-icon--sm gmf-pastel-blue" data-gmf-cb-icon="challenge" aria-hidden="true"></span>
                        <span class="gmf-chip gmf-chip--dot" data-gmf-cb-status-chip></span>
                    </div>
                    <strong class="gmf-cb-card__title" data-gmf-cb-p="title"></strong>
                    <p class="gmf-cb-card__desc" data-gmf-cb-p="description"></p>
                    <ul class="gmf-cb-facts">
                        <li><span class="gmf-cb-facts__icon gmf-cb-facts__icon--xp" aria-hidden="true"><i data-lucide="trophy"></i></span><span data-gmf-cb-p="xp"></span></li>
                        <li data-gmf-cb-badge-fact><span class="gmf-cb-facts__icon" data-gmf-cb-icon="badge" aria-hidden="true"></span><span data-gmf-cb-p="badge"></span></li>
                        <li><span class="gmf-cb-facts__icon gmf-cb-facts__icon--date" aria-hidden="true"><i data-lucide="calendar-days"></i></span><span><span data-gmf-cb-p="date-range"></span><small data-gmf-cb-p="duration"></small></span></li>
                        <li><span class="gmf-cb-facts__icon gmf-cb-facts__icon--people" aria-hidden="true"><i data-lucide="user-plus"></i></span><span><span data-gmf-cb-p="eligibility-open"></span><small data-gmf-cb-p="opt-in-short"></small></span></li>
                    </ul>
                    <span class="gmf-btn gmf-cb-join" data-gmf-cb-join aria-hidden="true">Join Challenge</span>
                    <p class="gmf-cb-auto" data-gmf-cb-auto><i data-lucide="circle-check" aria-hidden="true"></i> Learners take part automatically</p>
                </div>
                <div class="gmf-callout gmf-callout--success" data-gmf-cb-ready>
                    <span class="gmf-callout__icon" aria-hidden="true"><i data-lucide="circle-check"></i></span>
                    <div><strong>Ready to create</strong><p>All required information has been configured.<br><span data-gmf-cb-p="ready-action"></span></p></div>
                </div>
                <div class="gmf-callout gmf-callout--warning" data-gmf-cb-not-ready role="alert" hidden>
                    <span class="gmf-callout__icon" aria-hidden="true"><i data-lucide="triangle-alert"></i></span>
                    <div><strong>Some information is missing</strong><p>Complete these steps before creating the challenge:</p><ul data-gmf-cb-missing></ul></div>
                </div>
            </aside>
        </div>
    </section>
</form>
<?php gmf_modal_close(
    '<button type="button" class="gmf-btn gmf-btn--ghost gmf-cb-back" data-gmf-cb-back hidden><i data-lucide="arrow-left" aria-hidden="true"></i> Back</button>'
    . '<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button>'
    . '<button type="button" class="gmf-btn" data-gmf-cb-next>Next <i data-lucide="arrow-right" aria-hidden="true"></i></button>'
    . '<button type="button" class="gmf-btn" data-gmf-cb-save hidden>Create Challenge</button>'
); ?>

<?php // Discard confirmation, stacked above the builder (X / Cancel with unsaved changes). ?>
<?php gmf_modal_open('gmf-modal-challenge-discard', 'Discard challenge?', '', '', 'gmf-modal--confirm'); ?>
<p class="gmf-confirm__text">You have unsaved changes in this challenge. If you leave now, your changes will be lost.</p>
<?php gmf_modal_close(
    '<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal data-gmf-autofocus>Keep Editing</button>'
    . '<button type="button" class="gmf-btn gmf-btn--danger" data-gmf-cb-discard>Discard Changes</button>'
); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
