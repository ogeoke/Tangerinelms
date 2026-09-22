<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
?>
<div class="gmf-page__actions" style="justify-content:flex-end;display:flex;margin-bottom:14px;">
    <button type="button" class="gmf-btn" data-gmf-open-modal="gmf-modal-quiz"><i data-lucide="plus" aria-hidden="true"></i> Create Quiz</button>
</div>
<p class="gmf-muted" style="font-size:13px;margin-bottom:14px;">Lightweight, engagement-only quizzes. These are separate from the LMS's formal Test/Assessment module and never affect course completion or certificates.</p>
<?php if ($quizzes): ?>
<div class="gmf-table-wrap">
    <table class="gmf-table">
        <thead><tr><th>Quiz</th><th>Status</th><th>Questions</th><th>Pass Score</th><th>XP Reward</th><th>Participants</th><th>Avg. Score</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($quizzes as $quiz): ?>
            <tr>
                <td data-label="Quiz"><strong><?= gmf_e($quiz['title']) ?></strong><br><span class="gmf-muted" style="font-size:12px;"><?= gmf_e($quiz['description']) ?></span></td>
                <td data-label="Status"><span class="gmf-chip <?= gmf_status_class($quiz['status']) ?>"><?= gmf_e($quiz['status']) ?></span></td>
                <td data-label="Questions"><?= count($quiz['questions']) ?></td>
                <td data-label="Pass Score"><?= (int)$quiz['pass_score'] ?>%</td>
                <td data-label="XP Reward">+<?= (int)$quiz['xp_reward'] ?> XP <span class="gmf-muted">(+<?= (int)$quiz['perfect_bonus'] ?> perfect)</span></td>
                <td data-label="Participants"><?= number_format($quiz['participants']) ?></td>
                <td data-label="Avg. Score"><?= (int)$quiz['average_score'] ?>%</td>
                <td data-label="" class="gmf-table__actions"><button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-open-modal="gmf-modal-quiz">Edit</button></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
    <?php gmf_empty_state('zap', 'No quizzes yet', 'Create a gamification quiz to boost engagement.', '<button type="button" class="gmf-btn" data-gmf-open-modal="gmf-modal-quiz">Create Quiz</button>'); ?>
<?php endif; ?>

<?php gmf_modal_open('gmf-modal-quiz', 'Gamification Quiz', '', 'lg'); ?>
<form data-gmf-demo-form="Quiz saved">
    <div class="gmf-field"><label>Title</label><input type="text" placeholder="e.g. Product Essentials Sprint"></div>
    <div class="gmf-field"><label>Description</label><textarea rows="2"></textarea></div>
    <div class="gmf-field"><label>Questions</label>
        <textarea rows="5" placeholder="Question | Option A | Option B | Option C* | Option D&#10;(mark the correct option with an asterisk)"></textarea>
        <small>One question per line, pipe-delimited, correct option marked with *. Parsed client-side only for this preview.</small>
    </div>
    <div class="gmf-field-row">
        <div class="gmf-field"><label>Pass score (%)</label><input type="number" min="0" max="100" value="70"></div>
        <div class="gmf-field"><label>Attempts allowed</label><input type="number" min="1" value="3"></div>
        <div class="gmf-field"><label>XP reward</label><input type="number" min="0" step="10" value="100"></div>
        <div class="gmf-field"><label>Perfect-score bonus</label><input type="number" min="0" step="10" value="50"></div>
    </div>
    <div class="gmf-field-row">
        <div class="gmf-field"><label>Start date</label><input type="date" value="<?= date('Y-m-d') ?>"></div>
        <div class="gmf-field"><label>End date</label><input type="date" value="<?= date('Y-m-d', strtotime('+60 days')) ?>"></div>
        <div class="gmf-field"><label>Badge / achievement reward (optional)</label><select><option value="">None</option><option>First Steps</option><option>Quiz Champion</option></select></div>
    </div>
    <div class="gmf-toggle-row"><div><strong>Include in leaderboard</strong><span>Best score contributes to overall standing</span></div><label class="gmf-switch"><input type="checkbox"><span class="gmf-switch__track"></span></label></div>
    <div class="gmf-modal__foot" style="padding:16px 0 0;border-top:none;">
        <button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button>
        <button class="gmf-btn" type="submit">Save Quiz</button>
    </div>
</form>
<?php gmf_modal_close(); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
