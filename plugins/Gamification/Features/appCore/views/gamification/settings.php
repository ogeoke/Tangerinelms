<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';

// Five setting cards in a two-column console (General & Terminology,
// Modules, Learner Experience, Leaderboard & Streak, Notifications) and a
// Reset / Save action bar. $settings is the tenant's saved configuration
// (SettingsForm::viewModel); field names map to setting keys in
// Settings\SettingsForm. Save posts the form to this same page
// (initSettingsForm in gamification-admin.js); the server validates it and
// stores it for the current tenant. "Reset to defaults" fills the form with
// SettingsSchema's defaults ($settingsDefaultsState) for review before Save.
$modules = $settings['modules'];
$terminology = $settings['terminology'];
$notifications = $settings['notifications'];
$leaderboard = $settings['leaderboard'];
$moduleRows = [
    'leaderboards' => ['Leaderboards', 'Show competitive learner rankings.', 'trophy', 'yellow'],
    'challenges' => ['Challenges', 'Enable individual time-limited challenges.', 'flag', 'red'],
    'achievements' => ['Achievements', 'Reward learners for reaching milestones.', 'award', 'green'],
    'streaks' => ['Streaks', 'Track and reward consistent learning activity.', 'flame', 'orange'],
    'polls' => ['Polls', 'Enable participation-based polls.', 'chart-column', 'blue'],
    'quizzes' => ['Gamification Quizzes', 'Enable lightweight reward quizzes.', 'circle-help', 'purple'],
    'notifications' => ['Notifications', 'Allow in-app gamification notifications.', 'bell', 'red'],
];
$notificationRows = [
    'xp' => [$terminology['plural'] . ' notifications', 'Notify when learners earn ' . $terminology['plural'] . '.', 'star'],
    'badge' => ['Badge notifications', 'Notify when learners earn badges.', 'award'],
    'achievement' => ['Achievement notifications', 'Notify when learners unlock achievements.', 'trophy'],
    'level_up' => ['Level-up notifications', 'Notify when learners reach a new level.', 'chevrons-up'],
    'new_items' => ['New item notifications', 'Notify once when a new challenge, poll, quiz or achievement becomes available.', 'bell-ring'],
];
$options = [
    'position' => ['top-right' => 'Top Right', 'top-left' => 'Top Left', 'bottom-right' => 'Bottom Right', 'bottom-left' => 'Bottom Left'],
    'celebration' => ['none' => 'None', 'subtle' => 'Subtle', 'standard' => 'Standard'],
    'period' => ['all-time' => 'All Time', 'month' => 'Month', 'week' => 'Week'],
    'streak' => ['login' => 'Login', 'course_progress' => 'Course / learning object progress', 'quiz_attempt' => 'Quiz or test attempt', 'any' => 'Any tracked activity'],
    'visibility' => ['everyone' => 'Everyone', 'admins' => 'Admins only', 'own_row' => 'Learner and their own row only'],
];
$select = static function (string $id, string $name, array $choices, string $selected): void {
    echo '<select id="' . gmf_e($id) . '" name="' . gmf_e($name) . '">';
    foreach ($choices as $value => $label) {
        echo '<option value="' . gmf_e($value) . '"' . ($value === $selected ? ' selected' : '') . '>' . gmf_e($label) . '</option>';
    }
    echo '</select>';
};
// One settings row: icon | title + description | switch.
$row = static function (string $id, string $name, bool $checked, string $title, string $description, string $icon, string $tone = 'blue'): void {
    echo '<div class="gmf-setting-row">';
    echo '<span class="gmf-setting-row__icon gmf-pastel-' . gmf_e($tone) . '" aria-hidden="true"><i data-lucide="' . gmf_e($icon) . '"></i></span>';
    echo '<div class="gmf-setting-row__text"><label for="' . gmf_e($id) . '">' . gmf_e($title) . '</label><span id="' . gmf_e($id) . '-help">' . gmf_e($description) . '</span></div>';
    echo '<label class="gmf-switch"><input type="checkbox" id="' . gmf_e($id) . '" name="' . gmf_e($name) . '" aria-describedby="' . gmf_e($id) . '-help"' . ($checked ? ' checked' : '') . '><span class="gmf-switch__track"></span></label>';
    echo '</div>';
};
?>
<form class="gmf-settings" data-gmf-settings-form novalidate method="post" action="index.php?r=adm/gamification/settings"
      data-gmf-csrf="<?= gmf_e($csrfToken) ?>"
      data-gmf-settings-defaults="<?= gmf_e(json_encode($settingsDefaultsState)) ?>">
    <div class="gmf-settings__grid">
        <section class="gmf-card gmf-settings__card gmf-settings__card--general" aria-labelledby="gmf-set-general">
            <div class="gmf-card__header"><div><h3 id="gmf-set-general">General &amp; Terminology</h3><p>Core configuration for the gamification experience.</p></div></div>
            <div class="gmf-setting-master">
                <span class="gmf-setting-master__icon" aria-hidden="true"><i data-lucide="settings"></i></span>
                <div class="gmf-setting-row__text">
                    <label for="gmf-set-enable">Enable Gamification</label>
                    <span id="gmf-set-enable-help">Master switch for the whole plugin. Disabling Gamification hides learner-facing gamification features without deleting configuration.</span>
                </div>
                <label class="gmf-switch"><input type="checkbox" id="gmf-set-enable" name="enable_gamification" aria-describedby="gmf-set-enable-help"<?= $settings['enable_gamification'] ? ' checked' : '' ?>><span class="gmf-switch__track"></span></label>
            </div>

            <div class="gmf-settings__subsection" role="group" aria-labelledby="gmf-set-terminology">
                <h4 id="gmf-set-terminology">Point Terminology</h4>
                <p>Customize how points are described to learners across the platform.</p>
                <div class="gmf-settings__row gmf-settings__row--3">
                    <div class="gmf-field"><label for="gmf-xp-singular">Singular name</label><input type="text" id="gmf-xp-singular" name="xp_singular" value="<?= gmf_e($terminology['singular']) ?>" maxlength="<?= (int)$settingsLimits['xp_singular'] ?>" required></div>
                    <div class="gmf-field"><label for="gmf-xp-plural">Plural name</label><input type="text" id="gmf-xp-plural" name="xp_plural" value="<?= gmf_e($terminology['plural']) ?>" maxlength="<?= (int)$settingsLimits['xp_plural'] ?>" required></div>
                    <div class="gmf-field"><label for="gmf-xp-symbol">Symbol (optional)</label><input type="text" id="gmf-xp-symbol" name="xp_symbol" value="<?= gmf_e($terminology['symbol']) ?>" placeholder="e.g. pt" maxlength="<?= (int)$settingsLimits['xp_symbol'] ?>"></div>
                </div>
                <div class="gmf-field">
                    <label for="gmf-xp-preset"><?= help_tip_label('Preset', 'A preset fills the singular name, plural name and symbol fields with a ready set of words. You can edit those fields afterwards.') ?></label>
                    <select id="gmf-xp-preset" data-gmf-terminology-preset data-presets="<?= gmf_e(json_encode($settings['terminology_presets'])) ?>" aria-describedby="gmf-xp-preset-help">
                        <?php foreach ($settings['terminology_presets'] as $preset): ?>
                            <option value="<?= gmf_e($preset['label']) ?>"><?= gmf_e($preset['label']) ?></option>
                        <?php endforeach; ?>
                        <option value="">Custom</option>
                    </select>
                    <small id="gmf-xp-preset-help">Choosing a preset fills the fields above &mdash; you can still edit them freely.</small>
                </div>
                <div class="gmf-settings-preview" aria-live="polite">
                    <span class="gmf-settings-preview__icon" aria-hidden="true"><i data-lucide="trophy"></i></span>
                    <div>
                        <span class="gmf-settings-preview__label">Preview</span>
                        <strong data-gmf-terminology-preview>3,750 <?= gmf_e($terminology['plural']) ?></strong>
                        <small>This is how points will appear to learners.</small>
                    </div>
                </div>
            </div>
        </section>

        <section class="gmf-card gmf-settings__card gmf-settings__card--learner" aria-labelledby="gmf-set-learner">
            <div class="gmf-card__header"><div><h3 id="gmf-set-learner">Learner Experience</h3><p>Control what learners see and how achievements are displayed.</p></div></div>
            <div class="gmf-setting-list">
                <?php $row('gmf-set-dashboard', 'show_on_dashboard', (bool)$settings['show_on_dashboard'], 'Show on learner dashboard', 'Display a compact gamification summary widget.', 'layout-dashboard'); ?>
                <?php $row('gmf-set-popups', 'show_popups', (bool)$settings['show_popups'], 'Show achievement popups', 'Show celebration toasts when learners earn rewards.', 'party-popper'); ?>
                <?php $row('gmf-set-badge-sharing', 'badge_sharing', (bool)$settings['badge_sharing'], 'Let learners share badges', 'Learners can share an earned badge on LinkedIn, X, Facebook or WhatsApp. Sharing makes a public page with the learner\'s name and the badge; they can stop sharing at any time.', 'share-2'); ?>
                <?php $row('gmf-set-open-badges', 'open_badges', (bool)$settings['open_badges'], 'Open Badges 3.0 credentials', 'Learners can download an earned badge as a signed Open Badges 3.0 credential to keep in a digital wallet or import into other platforms. Anyone can verify it, and it is revoked when the badge is.', 'badge-check'); ?>
            </div>
        </section>

        <section class="gmf-card gmf-settings__card gmf-settings__card--modules" aria-labelledby="gmf-set-modules">
            <div class="gmf-card__header"><div><h3 id="gmf-set-modules">Modules</h3><p>Turn individual gamification features on or off.</p></div></div>
            <div class="gmf-setting-list">
                <?php foreach ($moduleRows as $key => [$title, $description, $icon, $tone]): ?>
                    <?php $row('gmf-set-module-' . $key, 'modules[' . $key . ']', !empty($modules[$key]), $title, $description, $icon, $tone); ?>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="gmf-card gmf-settings__card gmf-settings__card--leaderboard" aria-labelledby="gmf-set-leaderboard">
            <div class="gmf-card__header"><div><h3 id="gmf-set-leaderboard">Leaderboard &amp; Streak</h3><p>Configure default behaviour for leaderboards and streak tracking.</p></div></div>
            <div class="gmf-settings__panel" role="group" aria-labelledby="gmf-set-lb-defaults">
                <h4 id="gmf-set-lb-defaults">Leaderboard defaults</h4>
                <div class="gmf-settings__row">
                    <div class="gmf-field"><label for="gmf-set-period">Default period</label><?php $select('gmf-set-period', 'leaderboard[default_period]', $options['period'], $leaderboard['default_period']); ?></div>
                </div>
                <div class="gmf-setting-list">
                    <?php $row('gmf-set-anonymize', 'leaderboard[anonymize]', !empty($leaderboard['anonymize']), 'Anonymize leaderboard', 'Hide learner names and show ranks only.', 'eye-off'); ?>
                </div>
            </div>
            <div class="gmf-settings__panel" role="group" aria-labelledby="gmf-set-streak">
                <h4 id="gmf-set-streak">Streak configuration</h4>
                <div class="gmf-settings__row">
                    <div class="gmf-field"><label for="gmf-set-streak-activity"><?= help_tip_label('Streak qualifying activity', 'The activity that counts toward a learning streak: a login, course or learning object progress, a quiz or test attempt, or any tracked activity.') ?></label><?php $select('gmf-set-streak-activity', 'streak[qualifying_activity]', $options['streak'], $settings['streak']['qualifying_activity']); ?>
                        <?php if (!$streakSummaries['current']): ?>
                            <small class="gmf-streak-summary-status" data-gmf-streak-status="updating"><i data-lucide="refresh-cw" aria-hidden="true"></i> Streak values in reports are updating for this setting<?= $streakSummaries['total'] > 0 ? ' (' . number_format($streakSummaries['done']) . ' of ' . number_format($streakSummaries['total']) . ' learners)' : '' ?><?= $streakSummaries['failed'] > 0 ? '; ' . number_format($streakSummaries['failed']) . ' will be retried' : '' ?>. The event worker finishes this in the background; learner screens are already up to date.</small>
                        <?php elseif (!empty($streakSummaries['reconciling'])): ?>
                            <small class="gmf-streak-summary-status" data-gmf-streak-status="reconciling"><i data-lucide="refresh-cw" aria-hidden="true"></i> Learning-streak achievements are being checked in the background<?= $streakSummaries['reconciled_learners'] > 0 ? ' (' . number_format($streakSummaries['reconciled_learners']) . ' learners checked so far' . ($streakSummaries['reconcile_failed'] > 0 ? '; some will be retried' : '') . ')' : '' ?>. Streak values in reports are up to date.</small>
                        <?php else: ?>
                            <small class="gmf-streak-summary-status" data-gmf-streak-status="current">Changing it updates streak values in reports in the background; recorded activity is kept.</small>
                        <?php endif; ?>
                    </div>
                    <div class="gmf-field"><label for="gmf-set-visibility"><?= help_tip_label('Leaderboard visibility', 'Who can see the leaderboard rows: everyone, admins only, or the learner and their own row only.') ?></label><?php $select('gmf-set-visibility', 'privacy[leaderboard_visibility]', $options['visibility'], $settings['privacy']['leaderboard_visibility']); ?></div>
                </div>
            </div>
        </section>

        <section class="gmf-card gmf-settings__card gmf-settings__card--notifications" aria-labelledby="gmf-set-notifications">
            <div class="gmf-card__header"><div><h3 id="gmf-set-notifications">Notifications</h3><p>Configure how and when learners receive gamification notifications.</p></div></div>
            <div class="gmf-settings__row">
                <div class="gmf-field"><label for="gmf-set-position"><?= help_tip_label('Position', 'The corner of the screen where gamification notifications appear.') ?></label><?php $select('gmf-set-position', 'notifications[position]', $options['position'], $notifications['position']); ?></div>
                <div class="gmf-field"><label for="gmf-set-celebration"><?= help_tip_label('Celebration level', 'Whether learners see a celebration toast when they earn a reward. None shows no toast, but rewards are still granted.') ?></label><?php $select('gmf-set-celebration', 'notifications[celebration]', $options['celebration'], $notifications['celebration']); ?></div>
            </div>
            <div class="gmf-settings__row">
                <div class="gmf-field"><label for="gmf-set-expiry">Show rewards earned in the last (hours)</label><input type="number" id="gmf-set-expiry" name="notifications[expiry_hours]" value="<?= (int)$notifications['expiry_hours'] ?>" min="1" max="720" step="1" inputmode="numeric" required aria-describedby="gmf-set-expiry-help"><small id="gmf-set-expiry-help">A reward the learner has not seen within this time is not shown later (1&ndash;720 hours; default 48).</small></div>
            </div>
            <div class="gmf-setting-list gmf-setting-list--grid">
                <?php foreach ($notificationRows as $key => [$title, $description, $icon]): ?>
                    <?php $row('gmf-set-notify-' . $key, 'notifications[' . $key . ']', !empty($notifications[$key]), $title, $description, $icon); ?>
                <?php endforeach; ?>
            </div>
            <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--block gmf-settings__preview-toast" data-gmf-preview-toast><i data-lucide="eye" aria-hidden="true"></i> Preview a celebration toast</button>
            <div class="gmf-settings__preview-note" data-gmf-preview-note role="status" aria-live="polite"></div>
        </section>
    </div>

    <div class="gmf-settings__actions">
        <button type="button" class="gmf-btn gmf-btn--outline" data-gmf-settings-reset><i data-lucide="rotate-ccw" aria-hidden="true"></i> Reset to defaults</button>
        <span class="gmf-settings__dirty" data-gmf-settings-dirty role="status" hidden><i data-lucide="circle-dot" aria-hidden="true"></i> Unsaved changes</span>
        <button type="submit" class="gmf-btn"><i data-lucide="save" aria-hidden="true"></i> Save Settings</button>
    </div>
</form>

<?php
// Historical completion protection: rules and achievements that predate it keep counting every completion until opted in.
$hp = $historicalProtection;
$hpRules = count($hp['legacy']['rules']);
$hpAchievements = count($hp['legacy']['achievements']);
?>
<section class="gmf-card gmf-settings__card gmf-settings__card--historical" aria-labelledby="gmf-set-historical">
    <div class="gmf-card__header"><div><h3 id="gmf-set-historical">Historical completion protection</h3>
        <p>Rules and achievements reward only learning completed after they became active. Tangerine365 reporting an old completion again (a re-opened learning object, a re-saved course) earns nothing.</p></div></div>
    <?php if ($hp['outcome'] === 'done'): ?>
        <p class="gmf-callout gmf-callout--success" role="status">Protection is now on for <?= (int)$hp['rules'] ?> rule<?= $hp['rules'] === 1 ? '' : 's' ?> and <?= (int)$hp['achievements'] ?> achievement<?= $hp['achievements'] === 1 ? '' : 's' ?>. The change is recorded in the audit log.</p>
    <?php elseif ($hp['outcome'] === 'confirm'): ?>
        <p class="gmf-callout gmf-callout--warning" role="alert">Nothing was changed: tick the confirmation first.</p>
    <?php elseif ($hp['outcome'] === 'denied' || $hp['outcome'] === 'error'): ?>
        <p class="gmf-callout gmf-callout--warning" role="alert">Nothing was changed: the request could not be completed. Reload the page and try again.</p>
    <?php endif; ?>
    <?php if ($hpRules + $hpAchievements === 0): ?>
        <p class="gmf-settings__hint">Every active rule and achievement is protected.</p>
    <?php else: ?>
        <p><strong><?= $hpRules ?> active rule<?= $hpRules === 1 ? '' : 's' ?> and <?= $hpAchievements ?> active achievement<?= $hpAchievements === 1 ? '' : 's' ?></strong> were created before this protection existed and still count every completion, however old.
            Turning it on makes them count only activity completed from now on. Nothing already earned changes.</p>
        <form method="post" action="index.php?r=adm/gamification/historicalprotection" class="gmf-settings__historical-form">
            <input type="hidden" name="authentic_request" value="<?= gmf_e($csrfToken) ?>">
            <input type="hidden" name="kind" value="all">
            <label class="gmf-check"><input type="checkbox" name="confirm" value="1" required> Only completions from now on should earn or count for these rules and achievements.</label>
            <button type="submit" class="gmf-btn gmf-btn--outline"><i data-lucide="shield-check" aria-hidden="true"></i> Turn on protection</button>
        </form>
    <?php endif; ?>
</section>

<?php gmf_modal_open('gmf-modal-settings-reset', 'Reset settings to defaults?', '', '', 'gmf-modal--confirm'); ?>
<p class="gmf-confirm__text">Every setting on this page will return to its default value. Any changes you haven&rsquo;t saved will be lost.</p>
<?php gmf_modal_close(
    '<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal data-gmf-autofocus>Cancel</button>'
    . '<button type="button" class="gmf-btn gmf-btn--danger" data-gmf-settings-reset-confirm>Reset to defaults</button>'
); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
