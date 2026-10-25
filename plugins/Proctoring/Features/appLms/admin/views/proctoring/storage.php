<?php
$e = static function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$mb = static function (int $bytes) { return number_format($bytes / 1048576, $bytes >= 10485760 ? 0 : 1); };
$percent = $limit > 0 ? min(100, (int) round($used * 100 / $limit)) : 0;
?>
<div class="title_block">
    <h1><a href="index.php?r=alms/proctoring/show">Proctoring</a></h1>
</div>
<div class="std_block proc-page">
    <?php $active = 'storage'; include __DIR__ . '/tabs.php'; ?>
    <p class="proc-lead">
        The space the recordings of proctored tests use. Every recording is deleted <strong><?php echo (int) $retention['days']; ?> days</strong> after its test; the violations of the attempt stay.
        You are told by e-mail <?php echo (int) $retention['warn']; ?> days before, so that you can download what you need.
        <?php echo $can_keep ? 'You may keep recordings longer (the Keep button in the Attempts tab); they use your space.' : 'To keep recordings longer than that, your account needs more space: ask for it.'; ?>
    </p>

    <div class="proc-meter-box">
        <div class="proc-meter-text">
            <strong><?php echo $e($mb($used)); ?> MB</strong> used
            <?php if ($limit > 0) { ?>
                of <strong><?php echo $e($mb($limit)); ?> MB</strong> (<?php echo (int) $percent; ?>%)
            <?php } else { ?>
                <span class="proc-sub">: no limit is set</span>
            <?php } ?>
        </div>
        <?php if ($limit > 0) { ?>
            <div class="proc-meter"><div class="proc-meter-fill<?php echo $percent >= 100 ? ' is-full' : ($percent >= 90 ? ' is-high' : ''); ?>" style="width: <?php echo (int) $percent; ?>%"></div></div>
            <p class="proc-sub">
                <?php if ($percent >= 100) { ?>The space is full: new recordings are not kept, but the violations are still recorded. Download and delete recordings in the Attempts tab, or ask for more space.
                <?php } elseif ($percent >= 70) { ?>The space is filling up. You are told by e-mail at 70%, 90% and 100%.
                <?php } else { ?>You are told by e-mail at 70%, 90% and 100%.<?php } ?>
                <?php echo $source === 'own' ? '' : ' The space is set by the platform; to have more, ask the platform.'; ?>
            </p>
        <?php } ?>
    </div>

    <?php if ($platform) { ?>
        <h3 class="proc-h">Space of each client</h3>
        <p class="proc-sub">Only you can set these. 0 means no limit. A client with no figure of its own gets the default.</p>
        <div class="proc-table-wrap">
        <table class="proc-table">
            <thead><tr><th>Client</th><th>Used (MB)</th><th>Space (MB)</th><th></th></tr></thead>
            <tbody>
            <?php
            $rows = $overview + [0 => ['mb' => null, 'used' => 0]];
            ksort($rows);
            foreach ($rows as $id => $row) { ?>
                <tr>
                    <td data-label="Client"><?php echo $id === 0 ? 'Default for every client' : 'Client ' . (int) $id; ?></td>
                    <td data-label="Used (MB)"><?php echo $id === 0 ? '' : $e($mb((int) $row['used'])); ?></td>
                    <td data-label="Space (MB)" colspan="2">
                        <?php echo Form::openForm('proc_limit_' . (int) $id, 'index.php?r=alms/proctoring/setlimit'); ?>
                        <input type="hidden" name="tenant" value="<?php echo (int) $id; ?>" />
                        <input type="number" min="0" name="mb" class="form-control proc-mb" value="<?php echo $row['mb'] === null ? '' : (int) $row['mb']; ?>" placeholder="<?php echo $id === 0 ? 'no default' : 'default'; ?>" />
                        <button type="submit" class="btn btn-default btn-sm">Save</button>
                        <?php echo Form::closeForm(); ?>
                    </td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
        </div>
        <p class="proc-sub">Leave the box empty and save to remove a figure (the client then follows the default).</p>
    <?php } ?>
</div>
