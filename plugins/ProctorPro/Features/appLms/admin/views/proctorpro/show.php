<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\ProctorPro\ProctorPro;

/** @var string $rules */
/** @var array $defaults */
/** @var string $faceMatchThreshold */
/** @var string $noiseThresholdDb */
/** @var string $ffmpegPath */
/** @var string $privacyNotice */
/** @var int $retentionDays */
/** @var int $maxAwaySeconds */
/** @var int $breakMinutes */
/** @var int $notifyMin */
/** @var bool $canEdit */
/** @var array $stats */
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$disabled = $canEdit ? '' : ' disabled';

echo getContentHeader(
    '<span class="pp-title-icon" aria-hidden="true"><i data-lucide="scan-face"></i></span>' . $e(Lang::t('_PROCTORPRO', 'menu')),
    [['label' => 'E-learning'], ['label' => Lang::t('_PROCTORPRO', 'menu'), 'url' => 'index.php?r=alms/proctorpro/show']],
    'Settings for every test proctored by ProctorPro. A test uses these unless its own test options are set to custom settings.'
);
?>
<link rel="stylesheet" href="<?php echo $e(ProctorPro::assetUrl('proctorpro.css')); ?>">
<div class="std_block proctorpro-admin">
    <?php /* the learner dashboard's stat cards (1gov-learner.css: og-section-head, og-stats, og-stat) */ ?>
    <div class="og-section-head"><h2>Overview</h2></div>
    <div class="og-stats">
        <div class="og-stat og-stat--emerald">
            <span class="og-stat__icon"><i data-lucide="shield-check" aria-hidden="true"></i></span>
            <span class="og-stat__body"><strong><?php echo $stats['tests']; ?></strong><span>Proctored Tests</span></span>
        </div>
        <div class="og-stat og-stat--blue">
            <span class="og-stat__icon"><i data-lucide="sliders-horizontal" aria-hidden="true"></i></span>
            <span class="og-stat__body"><strong><?php echo $stats['tests'] - $stats['custom']; ?></strong><span>Use Global Settings</span></span>
        </div>
        <div class="og-stat og-stat--orange">
            <span class="og-stat__icon"><i data-lucide="video" aria-hidden="true"></i></span>
            <span class="og-stat__body"><strong><?php echo $stats['sessions']; ?></strong><span>Sessions (Last 30 Days)</span></span>
        </div>
        <div class="og-stat og-stat--violet">
            <span class="og-stat__icon"><i data-lucide="triangle-alert" aria-hidden="true"></i></span>
            <span class="og-stat__body"><strong><?php echo $stats['flagged']; ?></strong><span>Sessions With Violations</span></span>
        </div>
    </div>

    <?php echo Form::openForm('proctorpro_settings', 'index.php?r=alms/proctorpro/save'); ?>
    <fieldset<?php echo $disabled; ?>>

        <section class="proctorpro-card" aria-labelledby="pp-rules-title">
            <h2 id="pp-rules-title">Proctoring rules</h2>
            <p class="text-muted">Shown on the introduction page of every proctored test. The learner must accept them before starting.</p>
            <?php echo Form::getTextarea('Rules', 'pp_rules', 'pp[rules]', $rules); ?>
        </section>

        <section class="proctorpro-card" aria-labelledby="pp-privacy-title">
            <h2 id="pp-privacy-title">Privacy and data retention</h2>
            <p class="text-muted">Shown to the learner with the rules, under "How your data is handled". The retention period is added automatically.</p>
            <?php echo Form::getTextarea('Privacy notice', 'pp_privacy', 'pp[privacy_notice]', $privacyNotice); ?>
            <label class="form-label mt-3" for="pp_retention">Delete recordings, photos and snapshots after (days, 0 = keep)</label>
            <input class="form-control proctorpro-narrow" type="number" min="0" max="3650" id="pp_retention" name="pp[retention_days]" value="<?php echo $retentionDays; ?>" aria-describedby="pp_retention_help">
            <p class="form-text" id="pp_retention_help">Finished sessions older than this are deleted for good once a day by the scheduler task "ProctorPro Retention Task", including their violation records.</p>
        </section>

        <section class="proctorpro-card" aria-labelledby="pp-defaults-title">
            <h2 id="pp-defaults-title">Default test settings</h2>
            <p class="text-muted">Used by tests set to "Use the global ProctorPro settings". Changes apply to their next attempt.</p>
            <fieldset class="mb-3"><legend class="fs-6">Checks</legend>
                <?php echo ProctorPro::detectorChecklist('pp[default_detectors]', $defaults['detectors'], 'pp_d_'); ?>
            </fieldset>
            <label class="form-label" for="pp_auto">Submit the test automatically after this many medium or high violations (0 = never)</label>
            <input class="form-control proctorpro-narrow" type="number" min="0" max="999" id="pp_auto" name="pp[default_auto_submit_after]" value="<?php echo (int) $defaults['auto_submit_after']; ?>">
            <label class="form-label mt-3" for="pp_away">Submit the test when the learner is out of the camera view for (seconds, 0 = never)</label>
            <input class="form-control proctorpro-narrow" type="number" min="0" max="600" id="pp_away" name="pp[max_away_seconds]" value="<?php echo $maxAwaySeconds; ?>" aria-describedby="pp_away_help">
            <p class="form-text" id="pp_away_help">Applies to every proctored test with face checks. At least 10 seconds; the learner is warned halfway.</p>
            <label class="form-label mt-3" for="pp_break">Break time allowed per exam (minutes in total, 0 = no breaks)</label>
            <input class="form-control proctorpro-narrow" type="number" min="0" max="120" id="pp_break" name="pp[break_minutes]" value="<?php echo $breakMinutes; ?>" aria-describedby="pp_break_help">
            <p class="form-text" id="pp_break_help">Learners get a <em>Take a break</em> button. During a break the proctoring checks pause and the exam is covered, but recording continues and the test timer keeps running. Breaks are shown on the review timeline.</p>
        </section>

        <section class="proctorpro-card" aria-labelledby="pp-alerts-title">
            <h2 id="pp-alerts-title">Alerts</h2>
            <p class="text-muted">When a proctored attempt ends with enough violations, or was submitted automatically, the course teachers and course administrators are alerted. They are also alerted when a learner appeals a review decision, and the learner is told when a reviewer decides or answers their appeal. Tests with custom settings choose their own alerts.</p>
            <fieldset class="mb-3"><legend class="fs-6">Default alerts</legend>
                <div class="form-check"><input class="form-check-input" type="checkbox" id="pp_notify_email" name="pp[notify_email]" value="1"<?php echo $defaults['notify_email'] ? ' checked' : ''; ?>>
                    <label class="form-check-label" for="pp_notify_email">By email</label></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" id="pp_notify_app" name="pp[notify_app]" value="1"<?php echo $defaults['notify_app'] ? ' checked' : ''; ?>>
                    <label class="form-check-label" for="pp_notify_app">In the notification bell</label></div>
            </fieldset>
            <label class="form-label" for="pp_notify_min">An attempt is flagged from this many medium or high violations</label>
            <input class="form-control proctorpro-narrow" type="number" min="1" max="999" id="pp_notify_min" name="pp[notify_min_violations]" value="<?php echo $notifyMin; ?>" aria-describedby="pp_notify_min_help">
            <p class="form-text" id="pp_notify_min_help">Applies to every test. An attempt submitted automatically is always flagged.</p>
        </section>

        <section class="proctorpro-card" aria-labelledby="pp-key-title">
            <h2 id="pp-key-title">Key configuration</h2>
            <div class="mb-3">
                <label class="form-label" for="pp_face">Face match threshold</label>
                <input class="form-control proctorpro-narrow" type="number" min="0.3" max="0.9" step="0.05" id="pp_face" name="pp[face_match_threshold]" value="<?php echo $e($faceMatchThreshold); ?>" aria-describedby="pp_face_help">
                <p class="form-text" id="pp_face_help">How closely the face in view must match the enrolled face (0.3 to 0.9). Higher is stricter; 0.5 is recommended.</p>
            </div>
            <div class="mb-3">
                <label class="form-label" for="pp_noise">Noise threshold (dBFS)</label>
                <input class="form-control proctorpro-narrow" type="number" min="-60" max="-10" step="1" id="pp_noise" name="pp[noise_threshold_db]" value="<?php echo $e($noiseThresholdDb); ?>" aria-describedby="pp_noise_help">
                <p class="form-text" id="pp_noise_help">Sound louder than this for more than half of any 2 seconds is reported (-60 to -10). -35 catches normal speech nearby; raise it towards -30 or -25 for noisy rooms.</p>
            </div>
            <div>
                <label class="form-label" for="pp_ffmpeg">ffmpeg path</label>
                <input class="form-control" type="text" id="pp_ffmpeg" name="pp[ffmpeg_path]" value="<?php echo $e($ffmpegPath); ?>" placeholder="/usr/bin/ffmpeg" aria-describedby="pp_ffmpeg_help">
                <p class="form-text" id="pp_ffmpeg_help">Absolute path to ffmpeg on the server. Optional: recordings are seekable without it; ffmpeg adds an index that makes seeking in long recordings faster. Leave empty if ffmpeg is not installed.</p>
            </div>
        </section>

        <?php if ($canEdit): ?>
            <div class="form-actions-row pt-2"><?php echo Form::getButton('save', 'save', Lang::t('_SAVE', 'standard')); ?></div>
        <?php endif; ?>
    </fieldset>
    <?php echo Form::closeForm(); ?>
</div>
