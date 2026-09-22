<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
$statusTabs = ['Active', 'Upcoming', 'Completed'];
?>
<div class="gmf-page__actions" style="justify-content:flex-end;display:flex;margin-bottom:14px;">
    <button type="button" class="gmf-btn" data-gmf-open-modal="gmf-modal-challenge"><i data-lucide="plus" aria-hidden="true"></i> Create Challenge</button>
</div>
<nav class="gmf-subnav" data-gmf-tabs="challenge-status">
    <?php foreach ($statusTabs as $i => $tab): ?>
        <button type="button" class="<?= $i === 0 ? 'is-active' : '' ?>" data-gmf-tab="<?= gmf_e(strtolower($tab)) ?>"><?= gmf_e($tab) ?></button>
    <?php endforeach; ?>
</nav>
<?php foreach ($statusTabs as $i => $tab):
    $filtered = array_values(array_filter($challenges, static fn($c) => $c['status'] === $tab)); ?>
    <div data-gmf-tab-panel="challenge-status" data-gmf-panel="<?= gmf_e(strtolower($tab)) ?>" class="<?= $i === 0 ? 'is-active' : '' ?>" <?= $i === 0 ? '' : 'hidden' ?>>
        <?php if ($filtered): ?>
        <div class="gmf-grid gmf-grid--2">
            <?php foreach ($filtered as $c): ?>
                <div class="gmf-challenge-card">
                    <div class="gmf-challenge-card__head">
                        <div><div class="gmf-challenge-card__title"><?= gmf_e($c['title']) ?></div><span class="gmf-chip"><?= gmf_e($c['type']) ?></span></div>
                        <span class="gmf-chip <?= gmf_status_class($c['status']) ?>"><?= gmf_e($c['status']) ?></span>
                    </div>
                    <p class="gmf-challenge-card__desc"><?= gmf_e($c['description']) ?></p>
                    <div class="gmf-progress"><div class="gmf-progress__bar" style="width:<?= $c['target'] ? min(100, round(($c['progress'] / $c['target']) * 100)) : 0 ?>%"></div></div>
                    <div class="gmf-progress__label"><span>Example progress <?= (int)$c['progress'] ?> / <?= (int)$c['target'] ?></span><span><?= number_format($c['participants']) ?> participants</span></div>
                    <?php if ($c['winner']): ?>
                        <div class="gmf-challenge-card__winner"><i data-lucide="crown" aria-hidden="true"></i> Won by <?= gmf_e($c['winner']['name']) ?> on <?= gmf_e(date('M j, Y', strtotime($c['winner']['at']))) ?></div>
                    <?php endif; ?>
                    <div class="gmf-challenge-card__meta">
                        <span><i data-lucide="calendar" aria-hidden="true"></i> <?= gmf_e(date('M j', strtotime($c['start_date']))) ?> &ndash; <?= gmf_e(date('M j, Y', strtotime($c['end_date']))) ?></span>
                        <span><i data-lucide="zap" aria-hidden="true"></i> +<?= (int)$c['reward_xp'] ?> XP<?= $c['reward_badge'] ? ' + ' . gmf_e($c['reward_badge']) : '' ?></span>
                        <span><i data-lucide="users" aria-hidden="true"></i> Max winners: <?= $c['max_winners'] ?: 'Unlimited' ?></span>
                    </div>
                    <div class="gmf-challenge-card__footer">
                        <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-open-modal="gmf-modal-challenge">Edit</button>
                        <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm">View Participants</button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
            <?php gmf_empty_state('flag', 'No ' . strtolower($tab) . ' challenges', 'Launch a challenge to see it appear here.', '<button type="button" class="gmf-btn" data-gmf-open-modal="gmf-modal-challenge">Create Challenge</button>'); ?>
        <?php endif; ?>
    </div>
<?php endforeach; ?>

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
