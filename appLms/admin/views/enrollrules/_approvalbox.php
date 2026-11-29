<?php
/*
 * The approval box of a rule screen: does the rule ask for approval before people are enrolled, and who approves.
 * Needs: $id_rule, $approvalBox (ready, need, approvers, admins, waiting), $er (the text helper).
 */
if (empty($approvalBox['ready'])) {
    return;
}
$h = static function ($v): string {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
};
?>
<style>
.er-approval { border: 1px solid var(--er-line); border-radius: 12px; background: var(--theme-surface, #fff); padding: 14px 16px; margin: 0 0 16px; }
.er-approval h3 { margin: 0 0 6px; font-size: 15px; font-weight: 600; }
.er-approval p { margin: 0 0 10px; font-size: 13px; color: var(--theme-text-muted, #6b7280); }
.er-approval label { display: flex; align-items: center; gap: 8px; margin: 0; font-weight: 400; font-size: 14px; cursor: pointer; }
.er-approval .er-who { max-height: 160px; overflow: auto; border: 1px solid var(--er-line); border-radius: 8px; padding: 6px 10px; margin: 6px 0 12px; }
.er-approval .er-who label { padding: 4px 0; }
.er-approval .er-link { margin-left: 12px; font-size: 13px; }
</style>
<div class="er-approval">
<?php echo Form::openForm('rule_approval_form', 'index.php?r=alms/enrollrules/saveapproval&amp;id_rule=' . (int) $id_rule); ?>
    <h3><?php echo $h($er('_ER_APPROVAL', 'Approval')); ?></h3>
    <p><?php echo $h($er('_ER_APPROVAL_HELP', 'When this is on, nobody is enrolled by the rule until an approver accepts. The approver is told by e-mail (Settings > Event manager) and decides in the list of requests.')); ?></p>
    <label><input type="checkbox" name="need_approval" value="1"<?php echo $approvalBox['need'] ? ' checked="checked"' : ''; ?>> <?php echo $h($er('_ER_APPROVAL_NEED', 'Ask for approval before people are enrolled')); ?></label>
    <p style="margin-top:10px"><?php echo $h($er('_ER_APPROVAL_WHO', 'Who approves (nobody chosen: the super administrators)')); ?></p>
    <div class="er-who">
<?php foreach ($approvalBox['admins'] as $admin) { ?>
        <label><input type="checkbox" name="approvers[]" value="<?php echo (int) $admin['idst']; ?>"<?php echo in_array($admin['idst'], $approvalBox['approvers'], true) ? ' checked="checked"' : ''; ?>> <?php echo $h($admin['name']); ?> <span style="color:var(--theme-text-muted,#6b7280)">(<?php echo $h($admin['userid']); ?>)</span></label>
<?php } ?>
    </div>
    <button type="submit" class="forma-button"><?php echo $h($er('_ER_APPROVAL_SAVE', 'Save approval settings')); ?></button>
    <a class="er-link" href="index.php?r=alms/enrollrules/approvals"><?php echo $h($er('_ER_APPROVAL_REQUESTS', 'Requests waiting for approval')); ?><?php echo $approvalBox['waiting'] ? ' (' . (int) $approvalBox['waiting'] . ')' : ''; ?></a>
<?php echo Form::closeForm(); ?>
</div>
