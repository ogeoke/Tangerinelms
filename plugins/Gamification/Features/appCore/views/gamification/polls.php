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
    <div class="gmf-manage-card__tools gmf-polls-toolbar">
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
        <div class="gmf-select-icon gmf-polls-sort">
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

<?php // Create / Edit (initPollsTable fills it; Save shows the demo toast). ?>
<?php gmf_modal_open('gmf-modal-poll', 'Create Poll', 'Ask learners a quick question and reward them for answering.'); ?>
<form data-gmf-demo-form="Poll saved" data-gmf-poll-form>
    <div class="gmf-field"><label for="gmf-poll-question">Question</label><input type="text" id="gmf-poll-question" name="question" placeholder="e.g. Which learning format do you enjoy most?" data-gmf-autofocus></div>
    <div class="gmf-field"><label for="gmf-poll-description">Description (optional)</label><textarea id="gmf-poll-description" name="description" rows="2"></textarea></div>
    <div class="gmf-field"><label for="gmf-poll-options">Options (one per line)</label><textarea id="gmf-poll-options" name="options" rows="4" placeholder="Short video lessons&#10;Interactive scenarios&#10;Live classroom sessions"></textarea></div>
    <div class="gmf-field-row">
        <div class="gmf-field"><label for="gmf-poll-start">Start date</label><input type="date" id="gmf-poll-start" name="start_date"></div>
        <div class="gmf-field"><label for="gmf-poll-end">End date</label><input type="date" id="gmf-poll-end" name="end_date"></div>
        <div class="gmf-field"><label for="gmf-poll-xp">XP reward</label><input type="number" id="gmf-poll-xp" name="xp_reward" min="0" step="5"></div>
    </div>
    <div class="gmf-toggle-row"><div><strong>Anonymous</strong><span>Hide learner identity in results</span></div><label class="gmf-switch"><input type="checkbox" name="anonymous" aria-label="Anonymous"><span class="gmf-switch__track"></span></label></div>
    <div class="gmf-toggle-row"><div><strong>Allow multiple selections</strong><span>Learners can pick more than one option</span></div><label class="gmf-switch"><input type="checkbox" name="multiple" aria-label="Allow multiple selections"><span class="gmf-switch__track"></span></label></div>
    <div class="gmf-toggle-row"><div><strong>Show results to learners</strong><span>After they respond</span></div><label class="gmf-switch"><input type="checkbox" name="show_results" aria-label="Show results to learners"><span class="gmf-switch__track"></span></label></div>
    <div class="gmf-modal__foot" style="padding:16px 0 0;border-top:none;">
        <button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button>
        <button class="gmf-btn" type="submit" data-gmf-poll-save>Create Poll</button>
    </div>
</form>
<?php gmf_modal_close(); ?>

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
