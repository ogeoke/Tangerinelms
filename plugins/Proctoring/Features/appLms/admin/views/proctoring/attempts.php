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
            <thead><tr><th>Learner</th><th>Course</th><th>Test</th><th>Date</th><th>Violations</th><th>Risk</th><th>Status</th><th></th></tr></thead>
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
                    <td class="proc-actions">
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
