<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
$modules = $settings['modules'];
$moduleLabels = ['leaderboards' => 'Leaderboards', 'challenges' => 'Challenges', 'achievements' => 'Achievements', 'streaks' => 'Streaks', 'polls' => 'Polls', 'quizzes' => 'Gamification Quizzes', 'notifications' => 'Notifications'];
?>
<form data-gmf-settings-form>
    <div class="gmf-grid gmf-grid--2">
        <section class="gmf-card">
            <div class="gmf-card__header"><div><h3>General</h3></div></div>
            <div class="gmf-toggle-row"><div><strong>Enable Gamification</strong><span>Master switch for the whole plugin</span></div><label class="gmf-switch"><input type="checkbox" <?= $settings['enable_gamification'] ? 'checked' : '' ?>><span class="gmf-switch__track"></span></label></div>
            <div class="gmf-field-row" style="margin-top:12px;">
                <div class="gmf-field"><label>Singular name</label><input type="text" name="xp_singular" value="<?= gmf_e($settings['terminology']['singular']) ?>"></div>
                <div class="gmf-field"><label>Plural name</label><input type="text" name="xp_plural" value="<?= gmf_e($settings['terminology']['plural']) ?>"></div>
            </div>
            <p><span class="gmf-muted">Preview:</span> <strong data-gmf-terminology-preview></strong></p>
            <div class="gmf-toggle-row"><div><strong>Show on learner dashboard</strong><span>Compact summary widget</span></div><label class="gmf-switch"><input type="checkbox" <?= $settings['show_on_dashboard'] ? 'checked' : '' ?>><span class="gmf-switch__track"></span></label></div>
            <div class="gmf-toggle-row"><div><strong>Show achievement popups</strong><span>Celebration toasts</span></div><label class="gmf-switch"><input type="checkbox" <?= $settings['show_popups'] ? 'checked' : '' ?>><span class="gmf-switch__track"></span></label></div>
        </section>

        <section class="gmf-card">
            <div class="gmf-card__header"><div><h3>Modules</h3><p>Turn individual features on or off.</p></div></div>
            <?php foreach ($moduleLabels as $key => $label): ?>
                <div class="gmf-toggle-row"><div><strong><?= gmf_e($label) ?></strong></div><label class="gmf-switch"><input type="checkbox" <?= !empty($modules[$key]) ? 'checked' : '' ?>><span class="gmf-switch__track"></span></label></div>
            <?php endforeach; ?>
        </section>
    </div>

    <div class="gmf-grid gmf-grid--2" style="margin-top:16px;">
        <section class="gmf-card">
            <div class="gmf-card__header"><div><h3>Notifications</h3></div></div>
            <div class="gmf-field-row">
                <div class="gmf-field"><label>Position</label><select><option <?= $settings['notifications']['position'] === 'top-right' ? 'selected' : '' ?>>Top Right</option><option <?= $settings['notifications']['position'] === 'bottom-right' ? 'selected' : '' ?>>Bottom Right</option></select></div>
                <div class="gmf-field"><label>Celebration level</label><select><option <?= $settings['notifications']['celebration'] === 'none' ? 'selected' : '' ?>>None</option><option <?= $settings['notifications']['celebration'] === 'subtle' ? 'selected' : '' ?>>Subtle</option><option <?= $settings['notifications']['celebration'] === 'standard' ? 'selected' : '' ?>>Standard</option></select></div>
            </div>
            <?php foreach (['xp' => 'XP notifications', 'badge' => 'Badge notifications', 'achievement' => 'Achievement notifications', 'level_up' => 'Level-up notifications'] as $key => $label): ?>
                <div class="gmf-toggle-row"><div><strong><?= gmf_e($label) ?></strong></div><label class="gmf-switch"><input type="checkbox" <?= !empty($settings['notifications'][$key]) ? 'checked' : '' ?>><span class="gmf-switch__track"></span></label></div>
            <?php endforeach; ?>
            <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--block" style="margin-top:12px;" data-gmf-preview-toast><i data-lucide="eye" aria-hidden="true"></i> Preview a celebration toast</button>
        </section>

        <section class="gmf-card">
            <div class="gmf-card__header"><div><h3>Leaderboard &amp; Streak</h3></div></div>
            <div class="gmf-field-row">
                <div class="gmf-field"><label>Default period</label><select><option>All Time</option><option>Month</option><option>Week</option></select></div>
                <div class="gmf-field"><label>Default scope</label><select><option>Global</option><option>Department</option><option>Course</option></select></div>
            </div>
            <div class="gmf-toggle-row"><div><strong>Anonymize leaderboard</strong></div><label class="gmf-switch"><input type="checkbox" <?= !empty($settings['leaderboard']['anonymize']) ? 'checked' : '' ?>><span class="gmf-switch__track"></span></label></div>
            <div class="gmf-toggle-row"><div><strong>Show department</strong></div><label class="gmf-switch"><input type="checkbox" <?= !empty($settings['leaderboard']['show_department']) ? 'checked' : '' ?>><span class="gmf-switch__track"></span></label></div>
            <div class="gmf-field" style="margin-top:12px;"><label>Streak qualifying activity</label>
                <select>
                    <option>Login</option>
                    <option selected>Course / learning object progress</option>
                    <option>Quiz or test attempt</option>
                    <option>Any tracked activity</option>
                </select>
            </div>
            <div class="gmf-field"><label>Leaderboard visibility</label><select><option selected>Everyone</option><option>Admins only</option><option>Learner and their own row only</option></select></div>
        </section>
    </div>

    <div style="display:flex;justify-content:flex-end;margin-top:18px;">
        <button class="gmf-btn" type="submit">Save Settings</button>
    </div>
</form>
<script>
document.querySelector('[data-gmf-preview-toast]').addEventListener('click', function () {
    window.Gamification.toast({ kind: 'level', eyebrow: 'Level up!', title: 'You reached Level 4 — Expert', body: '', major: true });
});
</script>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
