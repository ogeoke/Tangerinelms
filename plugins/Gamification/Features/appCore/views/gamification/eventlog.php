<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
?>
<div class="gmf-chip" style="margin-bottom:14px;"><i data-lucide="terminal" aria-hidden="true"></i> Diagnostic view &mdash; the real PHP plugin will subscribe to equivalent LMS events (see the planning document, &sect;28)</div>
<div class="gmf-filters">
    <input type="search" placeholder="Search events&hellip;" aria-label="Search events">
    <select aria-label="Filter by event type"><option>All event types</option><option>lms.course_user.updated</option><option>lms.test.complete</option><option>core.user.logged_in</option><option>lms.certificate_user.assigned</option></select>
</div>
<?php if ($events): ?>
<div class="gmf-table-wrap">
    <table class="gmf-table">
        <thead><tr><th>Event</th><th>Learner</th><th>Context</th><th>Rules Evaluated</th><th>Result</th><th>When</th></tr></thead>
        <tbody>
        <?php foreach ($events as $e): ?>
            <tr>
                <td data-label="Event"><code><?= gmf_e($e['event']) ?></code></td>
                <td data-label="Learner"><?= gmf_e($e['learner']) ?></td>
                <td data-label="Context"><?= gmf_e($e['context']) ?></td>
                <td data-label="Rules Evaluated"><?= $e['rules_evaluated'] ? gmf_e(implode(', ', $e['rules_evaluated'])) : '<span class="gmf-muted">none</span>' ?></td>
                <td data-label="Result"><?= gmf_e($e['result']) ?></td>
                <td data-label="When"><?= gmf_e($e['at']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
    <?php gmf_empty_state('terminal', 'No events observed yet', 'Once the plugin is wired to real LMS events, they will appear here.'); ?>
<?php endif; ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
