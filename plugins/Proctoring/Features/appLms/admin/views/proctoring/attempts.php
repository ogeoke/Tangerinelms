<?php
$e = static function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$statusText = ['flagged' => 'Flagged', 'failed' => 'Failed', 'cleared' => 'Cleared'];
$riskText = ['none' => 'Low', 'medium' => 'Medium', 'high' => 'High'];
$query = static function (array $f, int $page) { return 'index.php?r=alms/proctoring/attempts&' . http_build_query(array_filter($f, 'strlen') + ['page' => $page]); };
?>
<div class="title_block">
    <h1><a href="index.php?r=alms/proctoring/show">Proctoring</a></h1>
</div>
<div class="std_block proc-page">
    <?php $active = 'attempts'; include __DIR__ . '/tabs.php'; ?>
    <p class="proc-lead">
        Proctored test attempts with violations.
        <?php if ($settings['limit'] > 0) { ?>
            At <?php echo (int) $settings['limit']; ?> violations an attempt is <strong><?php echo $settings['action'] === 'fail' ? 'failed' : 'flagged'; ?></strong>; this is set in the Settings tab.
        <?php } else { ?>
            No violation limit is set, so attempts are not flagged or failed by themselves.
        <?php } ?>
    </p>

    <?php if (!empty($soon['count'])) { ?>
        <div class="proc-banner">
            <strong><?php echo (int) $soon['count']; ?> recording<?php echo $soon['count'] === 1 ? '' : 's'; ?></strong>
            <?php echo $soon['count'] === 1 ? 'is' : 'are'; ?> within <?php echo (int) $soon['warn']; ?> days of being deleted<?php echo $soon['first'] ? ', the first on <strong>' . $e(date('j F Y', (int) $soon['first'])) . '</strong>' : ''; ?>.
            Download what you need before then. Recordings are kept for <?php echo (int) $retention['days']; ?> days; to keep them longer your account needs more space. The violations of an attempt stay after its recording is deleted.
        </div>
    <?php } ?>
    <form method="get" action="index.php" class="proc-filters">
        <input type="hidden" name="r" value="alms/proctoring/attempts" />
        <input type="text" name="q" value="<?php echo $e($filter['q']); ?>" placeholder="Search learner, test or course" class="form-control" />
        <select name="risk" class="form-control">
            <option value="">All risk levels</option>
            <?php foreach ($riskText as $k => $label) { echo '<option value="' . $k . '"' . ($filter['risk'] === $k ? ' selected' : '') . '>' . $label . ' risk</option>'; } ?>
        </select>
        <select name="status" class="form-control">
            <option value="">All statuses</option>
            <option value="open"<?php echo $filter['status'] === 'open' ? ' selected' : ''; ?>>Not reviewed</option>
            <?php foreach ($statusText as $k => $label) { echo '<option value="' . $k . '"' . ($filter['status'] === $k ? ' selected' : '') . '>' . $label . '</option>'; } ?>
        </select>
        <select name="course" class="form-control">
            <option value="">All courses</option>
            <?php foreach ($courses as $id => $name) { echo '<option value="' . (int) $id . '"' . ((string) $filter['course'] === (string) $id ? ' selected' : '') . '>' . $e($name) . '</option>'; } ?>
        </select>
        <button type="submit" class="btn btn-primary">Filter</button>
        <a href="index.php?r=alms/proctoring/attempts" class="btn btn-default">Reset</a>
    </form>

    <?php if (empty($rows)) { ?>
        <p class="proc-empty">No proctored attempts match.</p>
    <?php } else { ?>
        <div class="proc-table-wrap">
        <table class="proc-table">
            <thead><tr><th>Learner</th><th>Course</th><th>Test</th><th>Date</th><th>Violations</th><th>Risk</th><th>Status</th><th>Recording</th><th>Consent</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $row) { ?>
                <tr>
                    <td data-label="Learner"><?php echo $e($row['name']); ?></td>
                    <td data-label="Course"><?php echo $e($row['course_name']); ?></td>
                    <td data-label="Test"><?php echo $e($row['test_title']); ?></td>
                    <td data-label="Date"><?php echo $e($row['date_attempt']); ?></td>
                    <td data-label="Violations"><?php echo (int) $row['violations']; ?></td>
                    <td data-label="Risk"><span class="proc-badge proc-risk-<?php echo $e($row['risk']); ?>"><?php echo $e($riskText[$row['risk']] ?? ''); ?></span></td>
                    <td data-label="Status"><?php echo $row['review_status'] ? '<span class="proc-badge proc-status-' . $e($row['review_status']) . '">' . $e($statusText[$row['review_status']] ?? $row['review_status']) . '</span>' : 'Not reviewed'; ?></td>
                    <td data-label="Recording">
                        <?php if ($row['has_video']) { ?>
                            <a href="../appLms/index.php?r=lms/proctoring/video&amp;idTrack=<?php echo (int) $row['idTrack']; ?>&amp;mode=view" target="_blank" rel="noopener">Watch</a> ·
                            <a href="../appLms/index.php?r=lms/proctoring/video&amp;idTrack=<?php echo (int) $row['idTrack']; ?>&amp;mode=download">Download</a>
                            <div class="proc-sub"><?php
                                if ((int) $row['video_held'] === 1) { echo 'Kept'; }
                                elseif ($row['expires']) { echo 'Deleted on ' . $e(date('j M Y', $row['expires'])) . ($row['expires'] - time() <= $retention['warn'] * 86400 ? ' <span class="proc-badge proc-risk-medium">soon</span>' : ''); }
                            ?><?php if (!empty($row['video_bytes'])) { echo ' · ' . $e(number_format($row['video_bytes'] / 1048576, 1)) . ' MB'; } ?></div>
                        <?php } elseif (!empty($row['video_deleted_at'])) { ?>
                            <?php echo $row['video_deleted_reason'] === 'storage_full' ? 'Not kept (space full)' : 'Deleted'; ?>
                        <?php } else { ?>
                            No recording
                        <?php } ?>
                    </td>
                    <td data-label="Consent"><?php echo !empty($row['consented_at']) ? 'Yes' : 'Not recorded'; ?></td>
                    <td class="proc-actions">
                        <a href="../appLms/index.php?r=lms/proctoring/report&amp;idTrack=<?php echo (int) $row['idTrack']; ?>" class="btn btn-default btn-sm">Violations (CSV)</a>
                        <?php if ($row['has_video']) { ?>
                            <?php echo Form::openForm('proc_hold_' . (int) $row['idTrack'], 'index.php?r=alms/proctoring/hold'); ?>
                            <input type="hidden" name="idTrack" value="<?php echo (int) $row['idTrack']; ?>" />
                            <input type="hidden" name="on" value="<?php echo (int) $row['video_held'] === 1 ? '0' : '1'; ?>" />
                            <?php if ((int) $row['video_held'] === 1 || $can_keep) { ?>
                            <button type="submit" class="btn btn-default btn-sm"><?php echo (int) $row['video_held'] === 1 ? 'Release hold' : 'Keep'; ?></button>
                            <?php } else { ?>
                            <button type="button" class="btn btn-default btn-sm" disabled="disabled" title="Recordings are kept for 90 days. To keep them longer your account needs more space.">Keep (needs more space)</button>
                            <?php } ?>
                            <?php echo Form::closeForm(); ?>
                            <?php echo Form::openForm('proc_del_' . (int) $row['idTrack'], 'index.php?r=alms/proctoring/deletevideo'); ?>
                            <input type="hidden" name="idTrack" value="<?php echo (int) $row['idTrack']; ?>" />
                            <button type="submit" class="btn btn-default btn-sm" onclick="return confirm('Delete this recording now? The violations of the attempt are kept.');">Delete video</button>
                            <?php echo Form::closeForm(); ?>
                        <?php } ?>
                        <?php if (!empty($row['idCourse'])) { ?>
                            <a href="../appLms/index.php?r=lms/coursereport/coursereport&amp;id_course=<?php echo (int) $row['idCourse']; ?>" class="btn btn-default btn-sm">Open course report</a>
                        <?php } ?>
                        <?php if ($row['review_status'] === 'flagged') { ?>
                            <?php echo Form::openForm('proc_clear_' . (int) $row['idTrack'], 'index.php?r=alms/proctoring/clearflag'); ?>
                            <input type="hidden" name="idTrack" value="<?php echo (int) $row['idTrack']; ?>" />
                            <button type="submit" class="btn btn-default btn-sm">Clear flag</button>
                            <?php echo Form::closeForm(); ?>
                        <?php } ?>
                    </td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
        </div>
        <?php if ($pages > 1) { ?>
            <div class="proc-pager">
                <?php if ($page > 1) { echo '<a href="' . $e($query($filter, $page - 1)) . '">Previous</a>'; } ?>
                <span>Page <?php echo (int) $page; ?> of <?php echo (int) $pages; ?> (<?php echo (int) $total; ?> attempts)</span>
                <?php if ($page < $pages) { echo '<a href="' . $e($query($filter, $page + 1)) . '">Next</a>'; } ?>
            </div>
        <?php } ?>
    <?php } ?>
</div>
