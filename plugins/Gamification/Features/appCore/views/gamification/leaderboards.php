<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
?>
<div class="gmf-grid gmf-grid--sidebar">
    <section class="gmf-card">
        <div class="gmf-card__header"><div><h3>Standings Preview</h3><p>All time &middot; Global</p></div></div>
        <div class="gmf-table-wrap">
            <table class="gmf-table">
                <thead><tr><th>Rank</th><th>Learner</th><th>Level</th><th>XP</th><th>Badges</th><th>Streak</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($leaderboard, 0, 8) as $row): ?>
                    <tr>
                        <td data-label="Rank"><span class="gmf-rank gmf-rank--<?= (int)$row['rank'] ?>"><?= (int)$row['rank'] ?></span></td>
                        <td data-label="Learner"><span class="gmf-avatar"><?= gmf_e($row['initials']) ?></span> <?= gmf_e($row['name']) ?> <span class="gmf-muted">&middot; <?= gmf_e($row['department']) ?></span></td>
                        <td data-label="Level">Lvl <?= (int)$row['level']['number'] ?></td>
                        <td data-label="XP"><span class="gmf-xp-pill"><?= number_format($row['xp']) ?> XP</span></td>
                        <td data-label="Badges"><?= (int)$row['badges'] ?></td>
                        <td data-label="Streak"><?= (int)$row['streak'] ?> days</td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <aside class="gmf-card">
        <div class="gmf-card__header"><div><h3>Configuration</h3></div></div>
        <div class="gmf-field"><label>Default period</label><select><option>All Time</option><option>Month</option><option>Week</option></select></div>
        <div class="gmf-field"><label>Default scope</label><select><option>Global</option><option>Department</option><option>Course</option></select></div>
        <div class="gmf-toggle-row"><div><strong>Leaderboards enabled</strong><span>Show to learners</span></div><label class="gmf-switch"><input type="checkbox" checked><span class="gmf-switch__track"></span></label></div>
        <div class="gmf-toggle-row"><div><strong>Show department</strong><span>Displayed as a column</span></div><label class="gmf-switch"><input type="checkbox" checked><span class="gmf-switch__track"></span></label></div>
        <div class="gmf-toggle-row"><div><strong>Anonymize</strong><span>Show initials only</span></div><label class="gmf-switch"><input type="checkbox"><span class="gmf-switch__track"></span></label></div>
        <p class="gmf-muted" style="font-size:12.5px;margin-top:10px;">A learner outside the visible ranking always sees their own row pinned to the bottom of their leaderboard view.</p>
        <button type="button" class="gmf-btn gmf-btn--block" data-gmf-demo-save>Save Configuration</button>
    </aside>
</div>
<script>document.querySelector('[data-gmf-demo-save]').addEventListener('click', function () { window.Gamification.toast({ kind: 'xp', eyebrow: 'Demo only', title: 'Leaderboard configuration saved', body: 'Nothing was saved — this is a Phase 2 UI preview.' }); });</script>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
