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
<section class="gmf-card gmf-manage-card" aria-labelledby="gmf-challenges-title">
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
            <button type="button" class="gmf-btn" data-gmf-open-modal="gmf-modal-challenge"><i data-lucide="plus" aria-hidden="true"></i> Create Challenge</button>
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
                    data-gmf-challenge='<?= gmf_e(json_encode(['id' => $c['id'], 'title' => $c['title'], 'type' => $c['type'], 'participants' => $c['participants'], 'max_winners' => $c['max_winners'], 'status' => $c['status']])) ?>'>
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

<?php gmf_modal_open('gmf-modal-challenge', 'Challenge Builder', 'Individual challenges only — no team challenges.', 'lg'); ?>
<div data-gmf-wizard>
    <div class="gmf-wizard__steps">
        <?php $wizardSteps = ['Details', 'Trigger', 'Conditions', 'Rewards', 'Eligibility', 'Schedule', 'Review']; ?>
        <?php foreach ($wizardSteps as $i => $label): ?>
            <div class="gmf-wizard__step<?= $i === 0 ? ' is-active' : '' ?>"><b><?= $i + 1 ?></b><?= gmf_e($label) ?></div>
        <?php endforeach; ?>
    </div>

    <div class="gmf-wizard__panel is-active">
        <div class="gmf-field"><label>Challenge type</label>
            <select data-review-label="Challenge type"><option>First to Complete</option><option>Milestone</option><option>Streak</option><option>Score</option></select>
        </div>
        <div class="gmf-field"><label>Title</label><input type="text" value="New Challenge" data-review-label="Title"></div>
        <div class="gmf-field"><label>Description</label><textarea rows="2" data-review-label="Description">Complete the target to earn the reward.</textarea></div>
    </div>

    <div class="gmf-wizard__panel">
        <div class="gmf-field"><label>Trigger event</label>
            <select data-review-label="Trigger">
                <?php foreach ($events as $event): ?><option><?= gmf_e($event) ?></option><?php endforeach; ?>
            </select>
        </div>
        <p class="gmf-muted" style="font-size:12.5px;">This determines which LMS event moves a learner's progress forward.</p>
    </div>

    <div class="gmf-wizard__panel">
        <div class="gmf-field-row">
            <div class="gmf-field"><label>Field</label><select><?php foreach ($fields as $f): ?><option><?= gmf_e($f) ?></option><?php endforeach; ?></select></div>
            <div class="gmf-field"><label>Operator</label><select><?php foreach ($operators as $op): ?><option><?= gmf_e($op) ?></option><?php endforeach; ?></select></div>
            <div class="gmf-field"><label>Value</label><input type="text" placeholder="e.g. Leadership Fundamentals"></div>
        </div>
        <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm"><i data-lucide="plus" aria-hidden="true"></i> Add Condition</button>
        <p class="gmf-muted" style="font-size:12.5px;margin-top:10px;">Optional &mdash; leave empty to qualify on the trigger alone.</p>
    </div>

    <div class="gmf-wizard__panel">
        <div class="gmf-field-row">
            <div class="gmf-field"><label>XP reward</label><input type="number" min="0" step="10" value="500" data-review-label="XP reward"></div>
            <div class="gmf-field"><label>Badge reward (optional)</label>
                <select data-review-label="Badge reward"><option value="">None</option><?php foreach ($badges as $b): ?><option><?= gmf_e($b['name']) ?></option><?php endforeach; ?></select>
            </div>
        </div>
        <div class="gmf-field"><label>Maximum winners</label><input type="number" min="0" value="1" data-review-label="Maximum winners"><small>0 = unlimited (everyone who qualifies wins)</small></div>
    </div>

    <div class="gmf-wizard__panel">
        <div class="gmf-field"><label>Eligibility</label><select data-review-label="Eligibility"><option>All learners</option><option>Specific department</option><option>Specific course cohort</option></select></div>
        <div class="gmf-toggle-row"><div><strong>Require learners to join</strong><span>Otherwise everyone participates automatically</span></div><label class="gmf-switch"><input type="checkbox"><span class="gmf-switch__track"></span></label></div>
    </div>

    <div class="gmf-wizard__panel">
        <div class="gmf-field-row">
            <div class="gmf-field"><label>Start date</label><input type="date" value="<?= date('Y-m-d') ?>" data-review-label="Start date"></div>
            <div class="gmf-field"><label>End date</label><input type="date" value="<?= date('Y-m-d', strtotime('+30 days')) ?>" data-review-label="End date"></div>
        </div>
    </div>

    <div class="gmf-wizard__panel">
        <h4 style="margin:0 0 8px;">Review</h4>
        <p class="gmf-muted" style="font-size:13px;">Confirm the details below, then publish. This preview does not save to the database.</p>
        <dl class="gmf-wizard__review" data-gmf-wizard-review></dl>
    </div>

    <div class="gmf-wizard__nav">
        <button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-wizard-prev>Back</button>
        <span>
            <button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button>
            <button type="button" class="gmf-btn" data-gmf-wizard-next>Next</button>
            <button type="button" class="gmf-btn" data-gmf-wizard-publish style="display:none;">Publish Challenge</button>
        </span>
    </div>
</div>
<?php gmf_modal_close(); ?>
<script>
(function () {
    var wizard = document.querySelector('[data-gmf-wizard]');
    if (!wizard) return;
    var next = wizard.querySelector('[data-gmf-wizard-next]');
    var publish = wizard.querySelector('[data-gmf-wizard-publish]');
    var steps = wizard.querySelectorAll('.gmf-wizard__step');
    wizard.addEventListener('click', function () {
        window.setTimeout(function () {
            var last = wizard.querySelector('.gmf-wizard__step.is-active') === steps[steps.length - 1];
            next.style.display = last ? 'none' : '';
            publish.style.display = last ? '' : 'none';
        }, 0);
    });
}());
</script>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
