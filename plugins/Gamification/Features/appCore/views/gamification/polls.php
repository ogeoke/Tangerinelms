<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');

// "Create Poll" is a real getContentHeader() header action (same pattern
// as Rules' "New Rule"), wired to the poll modal via [data-gmf-open-modal].
$gmfActions = [
    [
        'label' => 'Create Poll',
        'type' => 'button',
        'class' => 'forma-button',
        'icon' => '<i data-lucide="plus" aria-hidden="true"></i>',
        'attributes' => [
            'type' => 'button',
            'data-gmf-open-modal' => 'gmf-modal-poll',
        ],
    ],
];
include __DIR__ . '/partials/_page-open.php';

// Search, filters, sort and the row menus are client-side (initPollsTable
// in gamification-admin.js); every row carries its poll as JSON from
// GamificationMockData::pollCatalog(). Phase 2 - nothing is persisted.
$formatDate = static fn(string $date): string => date('d M Y', strtotime($date));
$pollCount = count($polls);
?>
<section class="gmf-card gmf-manage-card gmf-polls-card" aria-label="Polls">
    <div class="gmf-manage-card__tools gmf-list-toolbar">
        <label class="gmf-search-field">
            <i data-lucide="search" aria-hidden="true"></i>
            <input type="search" id="gmf-polls-search" placeholder="Search polls&hellip;" aria-label="Search polls" autocomplete="off">
        </label>
        <select id="gmf-polls-status" class="gmf-manage-card__filter" aria-label="Filter by status">
            <option value="">All statuses</option>
            <?php foreach ($pollStatuses as $status): ?><option value="<?= gmf_e($status) ?>"><?= gmf_e($status) ?></option><?php endforeach; ?>
        </select>
        <select id="gmf-polls-period" class="gmf-manage-card__filter" aria-label="Filter by period">
            <?php foreach ($pollFilters['periods'] as $value => $label): ?><option value="<?= gmf_e($value) ?>"><?= gmf_e($label) ?></option><?php endforeach; ?>
        </select>
        <div class="gmf-select-icon gmf-list-toolbar__sort">
            <span class="gmf-select-icon__icon" aria-hidden="true"><i data-lucide="arrow-down-wide-narrow"></i></span>
            <select id="gmf-polls-sort" class="gmf-manage-card__filter" aria-label="Sort polls">
                <?php foreach ($pollFilters['sorts'] as $value => $label): ?><option value="<?= gmf_e($value) ?>">Sort by: <?= gmf_e($label) ?></option><?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="gmf-table-wrap" data-gmf-polls-wrap>
        <table class="gmf-table gmf-polls-table" data-gmf-polls-table data-today="<?= gmf_e($today) ?>">
            <thead>
            <tr>
                <th scope="col" class="gmf-polls-table__poll">Poll</th>
                <th scope="col" class="gmf-polls-table__options">Options</th>
                <th scope="col">Votes</th>
                <th scope="col">Reward</th>
                <th scope="col">Window</th>
                <th scope="col">Status</th>
                <th scope="col" class="gmf-table__actions-col">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($polls as $poll): ?>
                <tr data-gmf-poll-row data-gmf-poll="<?= gmf_e(json_encode($poll)) ?>">
                    <td data-label="Poll" class="gmf-polls-table__poll">
                        <div class="gmf-cell-stack">
                            <strong><?= gmf_e($poll['question']) ?></strong>
                            <?php if ($poll['description'] !== ''): ?><span><?= gmf_e($poll['description']) ?></span><?php endif; ?>
                        </div>
                        <span class="gmf-chip gmf-polls-table__type"><i data-lucide="<?= gmf_e(['single_choice' => 'circle-dot', 'multiple_choice' => 'list-checks', 'rating_scale' => 'star'][$poll['type']]) ?>" aria-hidden="true"></i> <?= gmf_e($poll['type_label']) ?></span>
                        <?php if ($poll['anonymous']): ?><span class="gmf-chip gmf-polls-table__anon"><i data-lucide="eye-off" aria-hidden="true"></i> Anonymous</span><?php endif; ?>
                    </td>
                    <td data-label="Options" class="gmf-polls-table__options">
                        <ul class="gmf-poll-bars" aria-label="Results">
                            <?php foreach ($poll['results'] as $result): ?>
                                <li>
                                    <span class="gmf-poll-bars__label"><span><?= gmf_e($result['label']) ?></span><span><?= (int)$result['pct'] ?>%</span></span>
                                    <span class="gmf-poll-bars__track" aria-hidden="true"><span class="gmf-poll-bars__fill" style="width:<?= (int)$result['pct'] ?>%"></span></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if ($poll['average'] !== null): ?><p class="gmf-polls-table__avg">Average <?= number_format($poll['average'], 1) ?> / <?= (int)$poll['rating']['max'] ?></p><?php endif; ?>
                    </td>
                    <td data-label="Votes" class="gmf-cell-figure"><?= number_format($poll['votes']) ?></td>
                    <td data-label="Reward" class="gmf-cell-figure">+<?= (int)$poll['xp_reward'] ?> XP</td>
                    <td data-label="Window" class="gmf-muted-ink gmf-polls-table__window"><?= gmf_e($formatDate($poll['start_date'])) ?> &ndash; <?= gmf_e($formatDate($poll['end_date'])) ?></td>
                    <td data-label="Status" data-gmf-poll-status><?= gmf_poll_status_chip($poll['status']) ?></td>
                    <td data-label="Actions" class="gmf-table__actions-col">
                        <div class="gmf-table-actions">
                            <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-open-modal="gmf-modal-poll" aria-label="Edit poll: <?= gmf_e($poll['question']) ?>">Edit</button>
                            <div class="gmf-row-menu-wrap">
                                <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" data-gmf-row-menu-trigger aria-haspopup="true" aria-expanded="false" aria-label="More actions for poll: <?= gmf_e($poll['question']) ?>"><i data-lucide="ellipsis-vertical" aria-hidden="true"></i></button>
                                <ul class="dropdown-menu gmf-row-menu" role="menu" aria-label="More actions" data-gmf-poll-menu></ul>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div data-gmf-polls-empty hidden>
        <?php gmf_empty_state('vote', 'No polls found', 'Try a different search, status or period.'); ?>
    </div>
    <div class="gmf-table-footer">
        <span class="gmf-table-footer__count" data-gmf-polls-count aria-live="polite">Showing <?= $pollCount ?> of <?= $pollCount ?> polls</span>
    </div>
</section>

<?php
// Create / Edit Poll: one static modal (backdrop and Escape don't close it)
// with the form on the left and a live learner preview on the right. The
// poll type (single choice / multiple answers / rating scale - it replaces
// the old "Allow multiple selections" switch), the options list or rating
// labels, validation and the preview live in initPollEditor
// (gamification-admin.js); Save shows the demo toast - nothing is persisted.
gmf_modal_open('gmf-modal-poll', 'Create Poll', 'Create a lightweight question to encourage learner participation.', 'xl', 'gmf-modal--poll-editor', ['static' => true]);
?>
<form class="gmf-poll-editor" data-gmf-poll-form novalidate data-max-options="6" data-option-max="100">
    <div class="gmf-poll-editor__main">
        <div class="gmf-field">
            <label for="gmf-poll-question">Question <span class="gmf-required" aria-hidden="true">*</span></label>
            <input type="text" id="gmf-poll-question" name="question" maxlength="255" placeholder="e.g. Which learning format do you enjoy most?" aria-required="true" aria-describedby="gmf-poll-question-help gmf-poll-question-count gmf-poll-question-error" data-gmf-autofocus>
            <p class="gmf-field-error" id="gmf-poll-question-error" hidden></p>
            <div class="gmf-field-meta">
                <small id="gmf-poll-question-help">Keep it clear and engaging so learners understand what they&rsquo;re voting on.</small>
                <small class="gmf-char-count" id="gmf-poll-question-count" data-gmf-poll-count="question">0 / 255</small>
            </div>
        </div>
        <div class="gmf-field">
            <label for="gmf-poll-description">Description (optional)</label>
            <textarea id="gmf-poll-description" name="description" rows="3" maxlength="500" placeholder="e.g. Help us improve the learning experience." aria-describedby="gmf-poll-description-count"></textarea>
            <div class="gmf-field-meta">
                <small class="gmf-char-count" id="gmf-poll-description-count" data-gmf-poll-count="description">0 / 500</small>
            </div>
        </div>
        <fieldset class="gmf-field gmf-poll-types" aria-describedby="gmf-poll-type-error">
            <legend class="gmf-field-label">Poll type <span class="gmf-required" aria-hidden="true">*</span></legend>
            <div class="gmf-poll-types__grid">
                <?php foreach ([
                    'single_choice' => ['circle-dot', 'Single choice', 'Learners select one answer.'],
                    'multiple_choice' => ['list-checks', 'Multiple answers', 'Learners may select more than one answer.'],
                    'rating_scale' => ['star', 'Rating scale', 'Learners submit a 1–5 rating.'],
                ] as $value => [$icon, $label, $help]): ?>
                    <label class="gmf-poll-type">
                        <input type="radio" name="type" value="<?= gmf_e($value) ?>" aria-describedby="gmf-poll-type-<?= gmf_e($value) ?>-help">
                        <span class="gmf-poll-type__icon" aria-hidden="true"><i data-lucide="<?= gmf_e($icon) ?>"></i></span>
                        <span class="gmf-poll-type__text"><strong><?= gmf_e($label) ?></strong><small id="gmf-poll-type-<?= gmf_e($value) ?>-help"><?= gmf_e($help) ?></small></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <p class="gmf-field-error" id="gmf-poll-type-error" hidden></p>
        </fieldset>
        <div class="gmf-poll-editor__section" data-gmf-poll-section="choice">
        <div class="gmf-field gmf-poll-editor__options" role="group" aria-labelledby="gmf-poll-options-label" aria-describedby="gmf-poll-options-help gmf-poll-options-error">
            <span class="gmf-field-label" id="gmf-poll-options-label">Poll options <span class="gmf-required" aria-hidden="true">*</span></span>
            <small id="gmf-poll-options-help">Enter each option separately. Drag the handle (or press Alt + &uarr;/&darr;) to reorder.</small>
            <div class="gmf-poll-options" data-gmf-poll-options role="list"></div>
            <p class="gmf-field-error" id="gmf-poll-options-error" hidden></p>
            <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm gmf-poll-options__add" data-gmf-poll-add-option><i data-lucide="plus" aria-hidden="true"></i> Add option</button>
        </div>
        <div class="gmf-field gmf-poll-editor__max" data-gmf-poll-section="multiple">
            <label for="gmf-poll-max">Maximum selections</label>
            <select id="gmf-poll-max" name="max_selections" class="gmf-manage-card__filter" aria-describedby="gmf-poll-max-help gmf-poll-max-error"></select>
            <small id="gmf-poll-max-help">How many options a learner may pick in one response.</small>
            <p class="gmf-field-error" id="gmf-poll-max-error" hidden></p>
        </div>
        <?php gmf_callout('info', 'Option tips', ['Use 2–6 clear and distinct options.', 'Keep option text concise (max 100 characters each).']); ?>
        </div>
        <div class="gmf-poll-editor__section gmf-poll-editor__rating" data-gmf-poll-section="rating">
            <div class="gmf-field">
                <span class="gmf-field-label">Rating scale</span>
                <p class="gmf-poll-editor__scale"><span class="gmf-poll-editor__scale-stars" aria-hidden="true"><?= str_repeat('<i data-lucide="star"></i>', 5) ?></span> 1 to 5 stars</p>
            </div>
            <div class="gmf-poll-editor__labels">
                <div class="gmf-field">
                    <label for="gmf-poll-low">Low label (optional)</label>
                    <input type="text" id="gmf-poll-low" name="low_label" maxlength="40" placeholder="e.g. Very poor" aria-describedby="gmf-poll-low-help gmf-poll-low-error">
                    <small id="gmf-poll-low-help">Shown under 1 star.</small>
                    <p class="gmf-field-error" id="gmf-poll-low-error" hidden></p>
                </div>
                <div class="gmf-field">
                    <label for="gmf-poll-high">High label (optional)</label>
                    <input type="text" id="gmf-poll-high" name="high_label" maxlength="40" placeholder="e.g. Excellent" aria-describedby="gmf-poll-high-help gmf-poll-high-error">
                    <small id="gmf-poll-high-help">Shown under 5 stars.</small>
                    <p class="gmf-field-error" id="gmf-poll-high-error" hidden></p>
                </div>
            </div>
        </div>
        <div class="gmf-poll-editor__schedule">
            <div class="gmf-field">
                <label for="gmf-poll-start">Start date <span class="gmf-required" aria-hidden="true">*</span></label>
                <input type="date" id="gmf-poll-start" name="start_date" aria-required="true" aria-describedby="gmf-poll-start-help gmf-poll-start-error">
                <small id="gmf-poll-start-help">When the poll becomes active.</small>
                <p class="gmf-field-error" id="gmf-poll-start-error" hidden></p>
            </div>
            <div class="gmf-field">
                <label for="gmf-poll-end">End date <span class="gmf-required" aria-hidden="true">*</span></label>
                <input type="date" id="gmf-poll-end" name="end_date" aria-required="true" aria-describedby="gmf-poll-end-help gmf-poll-end-error">
                <small id="gmf-poll-end-help">When the poll will close.</small>
                <p class="gmf-field-error" id="gmf-poll-end-error" hidden></p>
            </div>
            <div class="gmf-field">
                <label for="gmf-poll-xp"><?= gmf_e(\Plugin\Gamification\Services\TerminologyService::current()->xpPlural()) ?> reward <span class="gmf-required" aria-hidden="true">*</span></label>
                <input type="number" id="gmf-poll-xp" name="xp_reward" min="0" step="5" inputmode="numeric" aria-required="true" aria-describedby="gmf-poll-xp-help gmf-poll-xp-error">
                <small id="gmf-poll-xp-help">Points awarded for participating.</small>
                <p class="gmf-field-error" id="gmf-poll-xp-error" hidden></p>
            </div>
        </div>
        <div class="gmf-poll-editor__toggles">
            <div class="gmf-toggle-row"><div><strong id="gmf-poll-anon-label">Anonymous</strong><span id="gmf-poll-anon-help">Hide learner identity in results</span></div><label class="gmf-switch"><input type="checkbox" name="anonymous" aria-labelledby="gmf-poll-anon-label" aria-describedby="gmf-poll-anon-help"><span class="gmf-switch__track"></span></label></div>
            <div class="gmf-toggle-row"><div><strong id="gmf-poll-results-label">Show results to learners</strong><span id="gmf-poll-results-help">After they respond</span></div><label class="gmf-switch"><input type="checkbox" name="show_results" aria-labelledby="gmf-poll-results-label" aria-describedby="gmf-poll-results-help"><span class="gmf-switch__track"></span></label></div>
        </div>
    </div>

    <aside class="gmf-cb-preview gmf-poll-editor__preview" aria-labelledby="gmf-poll-preview-title">
        <div class="gmf-cb-preview__head">
            <span class="gmf-cb-preview__eye" aria-hidden="true"><i data-lucide="eye"></i></span>
            <div><h5 id="gmf-poll-preview-title">Poll Preview</h5><p>This is how the poll will appear to learners.</p></div>
        </div>
        <div class="gmf-cb-card gmf-poll-preview" aria-live="polite">
            <div class="gmf-poll-preview__top">
                <span class="gmf-poll-preview__icon gmf-pastel-violet" aria-hidden="true" data-gmf-poll-preview="icon"><i data-lucide="circle-dot"></i></span>
                <span class="gmf-chip gmf-poll-preview__type" data-gmf-poll-preview="type"></span>
            </div>
            <strong class="gmf-poll-preview__question" data-gmf-poll-preview="question"></strong>
            <p class="gmf-poll-preview__description" data-gmf-poll-preview="description"></p>
            <p class="gmf-poll-preview__hint" data-gmf-poll-preview="hint"></p>
            <ul class="gmf-poll-preview__options" data-gmf-poll-preview="options"></ul>
            <div class="gmf-poll-preview__rating" data-gmf-poll-preview="rating" hidden>
                <div class="gmf-poll-preview__stars" aria-hidden="true"><?= str_repeat('<i data-lucide="star"></i>', 5) ?></div>
                <div class="gmf-poll-preview__rating-labels"><span data-gmf-poll-preview="low"></span><span data-gmf-poll-preview="high"></span></div>
            </div>
            <div class="gmf-poll-preview__meta">
                <span class="gmf-poll-preview__xp"><span class="gmf-poll-preview__xp-icon" aria-hidden="true"><i data-lucide="trophy"></i></span> <strong data-gmf-poll-preview="xp"></strong></span>
                <span><i data-lucide="calendar-days" aria-hidden="true"></i> <span data-gmf-poll-preview="dates"></span></span>
            </div>
            <div class="gmf-poll-preview__meta">
                <span><i data-lucide="users" aria-hidden="true"></i> Open to all learners</span>
                <span data-gmf-poll-preview="anonymous" hidden><i data-lucide="eye-off" aria-hidden="true"></i> Anonymous responses</span>
            </div>
        </div>
    </aside>
</form>
<?php gmf_modal_close(
    '<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button>'
    . '<button type="button" class="gmf-btn" data-gmf-poll-save>Save Poll</button>'
); ?>

<?php // View Results (read-only). ?>
<?php gmf_modal_open('gmf-modal-poll-results', 'Poll results', ''); ?>
<div data-gmf-poll-results>
    <p class="gmf-poll-results__meta" data-gmf-poll-results-meta></p>
    <ul class="gmf-poll-bars gmf-poll-bars--large" data-gmf-poll-results-list></ul>
</div>
<?php gmf_modal_close('<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Close</button>'); ?>

<?php // Delete confirmation (same small dialog as the Challenge Builder's discard prompt). ?>
<?php gmf_modal_open('gmf-modal-poll-delete', 'Delete poll?', '', '', 'gmf-modal--confirm'); ?>
<p class="gmf-confirm__text" data-gmf-poll-delete-text></p>
<?php gmf_modal_close(
    '<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal data-gmf-autofocus>Cancel</button>'
    . '<button type="button" class="gmf-btn gmf-btn--danger" data-gmf-poll-delete-confirm>Delete Poll</button>'
); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
