<?php
echo getTitleArea([
    'index.php?r=alms/enrollrules/show' => Lang::t('_ENROLLRULES', 'enrollrules'),
    Lang::t('_ER_APPROVALS', 'enrollrules', [], false, 'Approvals'),
]);
$er = static function (string $key, string $english, array $vars = []): string {
    return Lang::t($key, 'enrollrules', $vars, false, $english);
};
$h = static function ($v): string {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
};
$messages = [
    'approved' => $er('_ER_MSG_APPROVED', 'Approved: the people are enrolled.'),
    'rejected' => $er('_ER_MSG_REJECTED', 'Refused: nobody was enrolled.'),
    'closed' => $er('_ER_MSG_CLOSED', 'This request was already decided.'),
    'forbidden' => $er('_ER_MSG_FORBIDDEN', 'You are not an approver of this request.'),
    'unknown' => $er('_ER_MSG_UNKNOWN', 'That request was not found.'),
    'failed' => $er('_ER_MSG_FAILED', 'The enrolment failed. The request is waiting again; you can accept it again.'),
];
$statusText = ['pending' => $er('_ER_ST_PENDING', 'Waiting'), 'approved' => $er('_ER_ST_APPROVED', 'Approved'), 'rejected' => $er('_ER_ST_REJECTED', 'Refused')];
$why = [
    '_LOG_USERS_TO_GROUP' => $er('_ER_WHY_GROUP', 'People were added to a group'),
    '_LOG_USERS_TO_FNCROLE' => $er('_ER_WHY_ROLE', 'People were given a company role'),
    '_LOG_USERS_TO_ORGCHART' => $er('_ER_WHY_ORG', 'People were added to a department'),
    '_NEW_USER' => $er('_ER_WHY_NEW', 'New user, or the rule was applied to the existing users'),
    '_USER_ASSIGNED_TO_TREE' => $er('_ER_WHY_TREE', 'A user was added to a department'),
];
?>
<div class="std_block er-screen">
<?php include __DIR__ . '/_entitycourses_css.php'; ?>
<style>
.er-status { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 12px; background: var(--er-soft); }
.er-status.pending { background: #fffaeb; color: #93370d; }
.er-status.rejected { background: #fef3f2; color: #912018; }
.er-detail { border: 1px solid var(--er-line); border-radius: 12px; background: var(--theme-surface, #fff); padding: 16px; margin: 0 0 16px; }
.er-detail h3 { margin: 0 0 4px; font-size: 16px; }
.er-detail ul { margin: 6px 0 12px 18px; padding: 0; font-size: 13px; }
.er-detail textarea { width: 100%; box-sizing: border-box; min-height: 60px; margin: 6px 0 10px; }
.er-flash { padding: 10px 14px; border-radius: 8px; margin: 0 0 14px; background: var(--er-soft); }
.er-sec { font-size: 15px; font-weight: 600; margin: 18px 0 8px; }
</style>
<?php if (isset($messages[$msg])) { ?><p class="er-flash"><?php echo $h($messages[$msg]); ?></p><?php } ?>
<?php if (!$ready) { ?>
    <p class="er-empty"><?php echo $h($er('_ER_APPROVAL_OFF', 'The approval step is not installed on this site yet (the database update has not run).')); ?></p>
</div>
<?php return; } ?>

<?php if ($detail) { ?>
    <div class="er-detail">
        <h3><?php echo $h($detail['rule']); ?> <span class="er-status <?php echo $h($detail['status']); ?>"><?php echo $h($statusText[$detail['status']] ?? $detail['status']); ?></span></h3>
        <p class="er-count" style="display:block"><?php echo $h($why[$detail['trigger']] ?? $detail['trigger']); ?> · <?php echo $h($er('_ER_REQUESTED', 'Requested')); ?> <?php echo $h($detail['created_at']); ?><?php echo $detail['requested_by'] !== '' ? ' · ' . $h($detail['requested_by']) : ''; ?></p>
        <p><?php echo $h($er('_ER_DETAIL_HELP', 'If you accept, these people are enrolled in these courses. If you refuse, nobody is enrolled.')); ?></p>
<?php foreach ($detail['courses_list'] as $course) { ?>
        <strong><?php echo $h($course['name']); ?></strong> <span class="er-count"><?php echo $h($er('_ER_PEOPLE_N', '{n} people', ['{n}' => count($course['users'])])); ?></span>
        <ul><?php foreach (array_slice($course['users'], 0, 50) as $name) { ?><li><?php echo $h($name); ?></li><?php } ?><?php if (count($course['users']) > 50) { ?><li>… <?php echo $h($er('_ER_AND_MORE', 'and {n} more', ['{n}' => count($course['users']) - 50])); ?></li><?php } ?></ul>
<?php } ?>
<?php if ($detail['can_decide']) { ?>
        <?php echo Form::openForm('rule_approval_decide', 'index.php?r=alms/enrollrules/decideapproval&amp;id=' . (int) $detail['id']); ?>
            <label for="er-comment"><?php echo $h($er('_ER_COMMENT', 'Comment (optional)')); ?></label>
            <textarea id="er-comment" name="comment"></textarea>
            <button type="submit" name="approve" value="1" class="forma-button"><?php echo $h($er('_ER_APPROVE', 'Accept and enrol')); ?></button>
            <button type="submit" name="reject" value="1" class="forma-button forma-button-v1"><?php echo $h($er('_ER_REJECT', 'Refuse')); ?></button>
        <?php echo Form::closeForm(); ?>
<?php } elseif ($detail['status'] !== 'pending') { ?>
        <p><?php echo $h($detail['reviewer']); ?> · <?php echo $h($detail['reviewed_at']); ?><?php echo $detail['comment'] !== '' ? ' · ' . $h($detail['comment']) : ''; ?></p>
<?php } ?>
    </div>
<?php } ?>

<p class="er-sec"><?php echo $h($er('_ER_WAITING', 'Waiting for approval')); ?></p>
<?php if (!$pending) { ?>
    <p class="er-empty" style="padding-left:0"><?php echo $h($er('_ER_NOTHING_WAITING', 'Nothing is waiting for your approval.')); ?></p>
<?php } else { ?>
    <div class="er-box"><table class="er-table">
        <thead><tr><th><?php echo $h($er('_ER_RULE', 'Rule')); ?></th><th><?php echo $h($er('_ER_BECAUSE', 'Because')); ?></th><th><?php echo $h($er('_ER_PEOPLE', 'People')); ?></th><th><?php echo $h($er('_ER_COURSES', 'Courses')); ?></th><th><?php echo $h($er('_ER_REQUESTED', 'Requested')); ?></th><th></th></tr></thead>
        <tbody>
<?php foreach ($pending as $r) { ?>
            <tr class="er-datarow"><td><span class="er-name"><?php echo $h($r['rule']); ?></span></td><td><?php echo $h($why[$r['trigger']] ?? $r['trigger']); ?></td><td><?php echo (int) $r['people']; ?></td><td><?php echo (int) $r['courses']; ?></td><td><?php echo $h($r['created_at']); ?></td>
                <td class="er-c3"><a class="er-add" style="text-decoration:none;display:inline-block" href="index.php?r=alms/enrollrules/approvals&amp;open=<?php echo (int) $r['id']; ?>"><?php echo $h($r['can_decide'] ? $er('_ER_REVIEW', 'Review') : $er('_ER_VIEW', 'View')); ?></a></td></tr>
<?php } ?>
        </tbody>
    </table></div>
<?php } ?>

<p class="er-sec"><?php echo $h($er('_ER_DECIDED', 'Decided lately')); ?></p>
<?php if (!$done) { ?>
    <p class="er-empty" style="padding-left:0"><?php echo $h($er('_ER_NOTHING_DECIDED', 'Nothing yet.')); ?></p>
<?php } else { ?>
    <div class="er-box"><table class="er-table">
        <thead><tr><th><?php echo $h($er('_ER_RULE', 'Rule')); ?></th><th><?php echo $h($er('_ER_RESULT', 'Result')); ?></th><th><?php echo $h($er('_ER_PEOPLE', 'People')); ?></th><th><?php echo $h($er('_ER_BY', 'Decided by')); ?></th><th><?php echo $h($er('_ER_ON', 'On')); ?></th><th></th></tr></thead>
        <tbody>
<?php foreach ($done as $r) { ?>
            <tr class="er-datarow"><td><span class="er-name"><?php echo $h($r['rule']); ?></span></td><td><span class="er-status <?php echo $h($r['status']); ?>"><?php echo $h($statusText[$r['status']] ?? $r['status']); ?></span></td><td><?php echo (int) $r['people']; ?></td><td><?php echo $h($r['reviewer']); ?></td><td><?php echo $h($r['reviewed_at']); ?></td>
                <td class="er-c3"><a class="er-add" style="text-decoration:none;display:inline-block" href="index.php?r=alms/enrollrules/approvals&amp;open=<?php echo (int) $r['id']; ?>"><?php echo $h($er('_ER_VIEW', 'View')); ?></a></td></tr>
<?php } ?>
        </tbody>
    </table></div>
<?php } ?>
</div>
