<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
?>
<div class="gmf-page__actions" style="justify-content:flex-end;display:flex;margin-bottom:14px;">
    <button type="button" class="gmf-btn" data-gmf-open-modal="gmf-modal-poll"><i data-lucide="plus" aria-hidden="true"></i> Create Poll</button>
</div>
<?php if ($polls): ?>
<div class="gmf-table-wrap">
    <table class="gmf-table">
        <thead><tr><th>Question</th><th>Status</th><th>Responses</th><th>XP Reward</th><th>Results</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($polls as $poll): $total = array_sum(array_column($poll['options'], 'votes')); ?>
            <tr>
                <td data-label="Question"><strong><?= gmf_e($poll['question']) ?></strong><?php if ($poll['anonymous']): ?><br><span class="gmf-chip" style="margin-top:4px;">Anonymous</span><?php endif; ?></td>
                <td data-label="Status"><span class="gmf-chip <?= gmf_status_class($poll['status']) ?>"><?= gmf_e($poll['status']) ?></span></td>
                <td data-label="Responses"><?= number_format($total) ?></td>
                <td data-label="XP Reward">+<?= (int)$poll['xp_reward'] ?> XP</td>
                <td data-label="Results" style="min-width:180px;">
                    <?php foreach ($poll['options'] as $opt): $pct = $total ? round(($opt['votes'] / $total) * 100) : 0; ?>
                        <div class="gmf-poll-result" style="margin-bottom:4px;"><span class="gmf-poll-result__bar" style="width:<?= $pct ?>%"></span><span class="gmf-poll-result__label"><span><?= gmf_e($opt['label']) ?></span><span><?= $pct ?>%</span></span></div>
                    <?php endforeach; ?>
                </td>
                <td data-label="" class="gmf-table__actions"><button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-open-modal="gmf-modal-poll">Edit</button></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
    <?php gmf_empty_state('vote', 'No polls yet', 'Create a poll to hear from your learners.', '<button type="button" class="gmf-btn" data-gmf-open-modal="gmf-modal-poll">Create Poll</button>'); ?>
<?php endif; ?>

<?php gmf_modal_open('gmf-modal-poll', 'Poll'); ?>
<form data-gmf-demo-form="Poll saved">
    <div class="gmf-field"><label>Question</label><input type="text" placeholder="e.g. Which learning format do you enjoy most?"></div>
    <div class="gmf-field"><label>Description (optional)</label><textarea rows="2"></textarea></div>
    <div class="gmf-field"><label>Options (one per line)</label><textarea rows="4" placeholder="Short video lessons&#10;Interactive scenarios&#10;Live classroom sessions"></textarea></div>
    <div class="gmf-field-row">
        <div class="gmf-field"><label>Start date</label><input type="date" value="<?= date('Y-m-d') ?>"></div>
        <div class="gmf-field"><label>End date</label><input type="date" value="<?= date('Y-m-d', strtotime('+14 days')) ?>"></div>
        <div class="gmf-field"><label>XP reward</label><input type="number" min="0" step="5" value="25"></div>
    </div>
    <div class="gmf-toggle-row"><div><strong>Anonymous</strong><span>Hide learner identity in results</span></div><label class="gmf-switch"><input type="checkbox"><span class="gmf-switch__track"></span></label></div>
    <div class="gmf-toggle-row"><div><strong>Allow multiple selections</strong><span>Learners can pick more than one option</span></div><label class="gmf-switch"><input type="checkbox"><span class="gmf-switch__track"></span></label></div>
    <div class="gmf-toggle-row"><div><strong>Show results to learners</strong><span>After they respond</span></div><label class="gmf-switch"><input type="checkbox" checked><span class="gmf-switch__track"></span></label></div>
    <div class="gmf-modal__foot" style="padding:16px 0 0;border-top:none;">
        <button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button>
        <button class="gmf-btn" type="submit">Save Poll</button>
    </div>
</form>
<?php gmf_modal_close(); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
