<?php
$e = static function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$value = static function (string $name, $default = '') use ($configs) { return isset($configs[$name]['param_value']) ? $configs[$name]['param_value'] : $default; };
$cloud = function_exists('isCloudInstance') && isCloudInstance();
$action = $value('Proctoring_violation_action', 'flag');
$others = ['Proctoring_rules', 'Proctoring_violation_interval', 'Proctoring_violation_action', 'Proctoring_violation_limit', 'Proctoring_storage_limit_mb', 'Proctoring_summary_email', 'Proctoring_summary_quiet_hours'];
?>
<div class="title_block">
    <h1><a href="index.php?r=alms/proctoring/show">Proctoring</a></h1>
</div>
<div class="std_block proc-page">
    <?php $active = 'settings'; include __DIR__ . '/tabs.php'; ?>
    <?php echo Form::openForm('proctoring_config_form', 'index.php?r=alms/proctoring/saveconfig'); ?>
    <input type="hidden" id="active_tab" name="active_tab" value="<?php echo $e($regroup); ?>">

    <section class="proc-card">
        <h3 class="proc-h">What is recorded and checked</h3>
        <p class="proc-sub">Each can be switched on or off for every proctored test.</p>
        <div class="proc-grid">
            <?php
            if (!empty($configs)) {
                foreach ($configs as $param => $config) {
                    if (!in_array($param, $others, true)) {
                        echo '<div class="proc-field"><label for="' . $e($config['param_name']) . '">' . $e(Lang::t('_' . strtoupper($config['param_name']), 'standard')) . '</label>'
                            . $model->printSelectBox($config['param_name'], $config['param_value']) . '</div>';
                    }
                }
            }
            ?>
        </div>
    </section>

    <section class="proc-card">
        <h3 class="proc-h">Violations</h3>
        <p class="proc-sub">What happens when an attempt has many violations. The decision is made by the server, not the learner's browser.</p>
        <div class="proc-grid">
            <div class="proc-field">
                <label for="Proctoring_violation_interval">Violation reporting interval (seconds)</label>
                <input type="number" min="1" id="Proctoring_violation_interval" name="option[Proctoring_violation_interval]" class="form-control" value="<?php echo $e($value('Proctoring_violation_interval', 30)); ?>" />
                <small>The shortest time between two violations of the same kind.</small>
            </div>
            <div class="proc-field">
                <label for="Proctoring_violation_limit">Violation limit</label>
                <input type="number" min="0" max="1000" id="Proctoring_violation_limit" name="option[Proctoring_violation_limit]" class="form-control" value="<?php echo (int) $value('Proctoring_violation_limit', 10); ?>" />
                <small>Violations in one attempt that trigger the action. 0 means nothing happens by itself.</small>
            </div>
            <div class="proc-field proc-wide">
                <label for="Proctoring_violation_action">When the limit is reached</label>
                <select id="Proctoring_violation_action" name="option[Proctoring_violation_action]" class="form-control">
                    <option value="flag"<?php echo $action !== 'fail' ? ' selected' : ''; ?>>Flag the attempt for a teacher to review</option>
                    <option value="fail"<?php echo $action === 'fail' ? ' selected' : ''; ?>>End the test and fail the attempt</option>
                </select>
            </div>
        </div>
    </section>

    <section class="proc-card">
        <h3 class="proc-h">Recordings</h3>
        <p class="proc-sub">
            Every recording is deleted <strong>90 days</strong> after its test, and you are told by e-mail 14 days before, so that you can download it. The violations of the attempt stay.
            To keep recordings longer your account needs more space.
        </p>
        <?php if (!$cloud) { ?>
            <div class="proc-grid">
                <div class="proc-field">
                    <label for="Proctoring_storage_limit_mb">Space for recordings (megabytes)</label>
                    <input type="number" min="0" id="Proctoring_storage_limit_mb" name="option[Proctoring_storage_limit_mb]" class="form-control" value="<?php echo (int) $value('Proctoring_storage_limit_mb', 0); ?>" />
                    <small>When this is full, new recordings are not kept. 0 means no limit.</small>
                </div>
            </div>
        <?php } else { ?>
            <p class="proc-sub">The space of your account is set by the platform; see the Storage tab.</p>
        <?php } ?>
    </section>

    <section class="proc-card">
        <h3 class="proc-h">Notifications</h3>
        <p class="proc-sub">
            You are not told for each violation. When a proctored test is over, the administrators get <strong>one e-mail</strong> with a CSV file: every attempt, the violations of each kind, the risk and what was decided.
            Attempts that are flagged also show in the bell of the top bar until someone reviews them. The learner is told once if an attempt was ended and failed.
            All the proctoring messages are in <strong>Settings &gt; Event manager</strong>, where each one can be switched off, and their wording is in the e-mail templates.
        </p>
        <div class="proc-grid">
            <div class="proc-field">
                <label for="Proctoring_summary_email">Send the summary e-mail</label>
                <?php echo $model->printSelectBox('Proctoring_summary_email', $value('Proctoring_summary_email', 'on')); ?>
            </div>
            <div class="proc-field">
                <label for="Proctoring_summary_quiet_hours">Hours after the last attempt</label>
                <input type="number" min="0" max="72" id="Proctoring_summary_quiet_hours" name="option[Proctoring_summary_quiet_hours]" class="form-control" value="<?php echo (int) $value('Proctoring_summary_quiet_hours', 3); ?>" />
                <small>The test is taken as over when no attempt is running and the last one ended this many hours ago. Then the summary is sent.</small>
            </div>
        </div>
    </section>

    <section class="proc-card">
        <h3 class="proc-h">Rules the learner agrees to</h3>
        <p class="proc-sub">Shown before the test starts. The learner must tick that they agree; the time and this text are kept with the attempt.</p>
        <div class="proc-field proc-rules">
            <?php echo Form::getTextarea('', 'Proctoring_rules', 'option[Proctoring_rules]', $value('Proctoring_rules', '')); ?>
        </div>
    </section>

    <div class="proc-save">
        <button type="submit" name="save" id="save" class="btn btn-primary"><?php echo $e(Lang::t('_SAVE', 'transaction')); ?></button>
    </div>
    <?php echo Form::closeForm(); ?>
</div>
