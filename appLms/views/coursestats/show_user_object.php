<?php
$base_url = 'index.php?r=lms/coursestats/show';
$user_url = 'index.php?r=lms/coursestats/show_user&id_user=' . (int) $id_user;
$back_url = $from_user ? $user_url : $base_url;
$back_label = $from_user ? 'Back to user activity' : 'Back to users/objects grid';

$esc = function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};

$loTypeLabels = ['test' => 'Test', 'scormorg' => 'SCORM', 'poll' => 'Poll', 'htmlpage' => 'Page', 'item' => 'File', 'faq' => 'FAQ', 'glossary' => 'Glossary', 'link' => 'Link', 'video' => 'Video', 'authoring' => 'Authoring', 'folder' => 'Folder'];
$typeLabel = $loTypeLabels[$info->LO_type] ?? ucfirst((string) $info->LO_type);

$rawStatus = strtolower(trim((string) $info->status));
$statusType = 'muted';
if (in_array($rawStatus, ['completed', 'passed'], true)) {
    $statusType = 'done';
} elseif (in_array($rawStatus, ['failed'], true)) {
    $statusType = 'danger';
} elseif (in_array($rawStatus, ['in-progress', 'in progress', 'incomplete', 'attempted'], true)) {
    $statusType = 'progress';
}
$statusLabel = $tracked ? $info->status : Lang::t('not_attempted', 'standard');
$fullName = trim($info->firstname . ' ' . $info->lastname);
$na = 'Not available';
$score = ($tracked && $info->score !== '' && $info->score !== null && $info->score !== '-') ? $info->score : $na;
$canReset = !empty($permissions['mod']);
?>
<div class="cs-page">
    <div class="cs-crumbs-row">
        <nav class="cs-crumbs" aria-label="Breadcrumb">
            <a href="<?php echo $esc($base_url); ?>"><?php echo Lang::t('_COURSESTATS', 'menu_course'); ?></a>
            <span class="cs-crumb-sep">&rsaquo;</span>
            <a href="<?php echo $esc($user_url); ?>"><?php echo $esc($info->userid); ?></a>
            <span class="cs-crumb-sep">&rsaquo;</span>
            <span>Learning object</span>
        </nav>
        <a class="cs-back" href="<?php echo $esc($back_url); ?>"><i data-lucide="arrow-left"></i><span><?php echo $esc($back_label); ?></span></a>
    </div>

    <h1 class="cs-heading cs-heading-wrap"><?php echo $esc($info->LO_name); ?></h1>

    <?php if (!empty($result_message)) {
    echo '<div class="cs-message">' . $result_message . '</div>';
} ?>

    <div class="cs-summary cs-summary-stacked">
        <div><span><?php echo Lang::t('_NAME', 'standard'); ?></span><strong><?php echo $esc($fullName); ?></strong></div>
        <div><span><?php echo Lang::t('_USERNAME', 'standard'); ?></span><strong><?php echo $esc($info->userid); ?></strong></div>
        <div><span>Course status</span><strong><?php echo $esc($info->course_status); ?></strong></div>
        <div><span>First access</span><strong><?php echo $esc($info->course_first_access); ?></strong></div>
        <div><span><?php echo Lang::t('_COMPLETED', 'course'); ?></span><strong><?php echo $esc($info->course_date_complete); ?></strong></div>
    </div>

    <div class="cs-card cs-lo-card">
        <div class="cs-card-head">
            <h2 class="cs-card-title">Learning object details</h2>
            <span class="cs-chip"><i data-lucide="box"></i><?php echo $esc($typeLabel); ?></span>
        </div>

        <div class="cs-lo-grid">
            <section class="cs-lo-panel">
                <h3 class="cs-lo-panel-title">Progress</h3>
                <dl class="cs-dl">
                    <dt>Status</dt>
                    <dd><span class="cs-pill cs-pill-<?php echo $statusType; ?>"><?php echo $esc($statusLabel); ?></span></dd>
                    <dt>Score</dt>
                    <dd><?php echo $esc($score); ?></dd>
                </dl>
            </section>
            <section class="cs-lo-panel">
                <h3 class="cs-lo-panel-title">Access and completion</h3>
                <dl class="cs-dl">
                    <dt>First access</dt>
                    <dd><?php echo $esc($info->first_access); ?></dd>
                    <dt>Last access</dt>
                    <dd><?php echo $esc($info->last_access); ?></dd>
                    <dt>First completion</dt>
                    <dd><?php echo $esc($info->first_complete); ?></dd>
                    <dt>Last completion</dt>
                    <dd><?php echo $esc($info->last_complete); ?></dd>
                </dl>
            </section>
        </div>

        <?php if (!$tracked) { ?>
        <div class="cs-empty">
            <i data-lucide="file-clock"></i>
            <strong>No activity recorded</strong>
            <p>Access and completion details will appear when this learner starts the activity.</p>
        </div>
        <?php } ?>

        <?php
if (is_object($object_lo) && method_exists($object_lo, 'loadReport')) {
    $report = $object_lo->loadReport($id_user, true);
    if (trim((string) $report) !== '') {
        echo '<div class="cs-report">' . $report . '</div>';
    }
}
?>

        <?php if ($canReset) {
    $_url = 'index.php?r=coursestats/reset&amp;id_user=' . (int) $id_user . '&amp;id_lo=' . (int) $id_lo; ?>
        <div class="cs-card-foot">
            <span class="cs-muted">Reset this learner's progress for this learning object.</span>
            <a href="<?php echo $_url; ?>" class="cs-btn cs-btn-outline cs-reset-lo" title="<?php echo $esc(Lang::t('_RESET', 'course')); ?>">
                <i data-lucide="refresh-cw"></i><span>Reset</span>
            </a>
        </div>
        <?php
} ?>
    </div>
</div>

<script>
$(document).on('click', '.cs-reset-lo', function(e) {
    if (!confirm("Reset this learner's progress for this learning object? This cannot be undone.")) {
        e.preventDefault();
    }
});
</script>
