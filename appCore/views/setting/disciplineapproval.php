<?php
/*
 * Disciplines that learners added from their CV, waiting for approval.
 * Variables: $pending (array of rows), $available (bool: the approval columns exist).
 */
$e = function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
echo getTitleArea('Discipline approvals');
?>
<div class="std_block">
    <div class="app-card_shadow p-4">
        <p>
            When a learner's CV names a field of study that is not in the Discipline list, the learner can add it.
            It stays <strong>pending</strong>: only that learner sees it. <strong>Approve</strong> to make it available to everyone, or
            <strong>Reject</strong> to remove it (profiles that used it are cleared).
            You can fix the wording first under
            <a href="index.php?r=adm/setting/sysvariables&amp;active_tab=3">System Variables &rarr; Discipline</a>.
        </p>

        <?php if (!$available) { ?>
            <div class="alert alert-warning">The approval feature is not set up yet: run the latest database migrations.</div>
        <?php } elseif (empty($pending)) { ?>
            <div class="alert alert-success mb-0">Nothing is waiting for approval.</div>
        <?php } else { ?>
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">Discipline</th>
                        <th scope="col">Short Code</th>
                        <th scope="col">Added by</th>
                        <th scope="col">Added on</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($pending as $row) { ?>
                    <tr>
                        <td><strong><?php echo $e($row['description']); ?></strong></td>
                        <td><?php echo $e($row['code']); ?></td>
                        <td><?php echo $e($row['added_by_name']); ?></td>
                        <td><?php echo $e($row['added_at']); ?></td>
                        <td>
                            <?php echo Form::openForm('discipline_decision_' . (int) $row['id'], 'index.php?r=adm/setting/decidediscipline', 'd-inline', false, '', '', ''); ?>
                                <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                                <button type="submit" name="decision" value="approve" class="forma-button btn-sm">Approve</button>
                                <button type="submit" name="decision" value="reject" class="forma-button forma-button-v1 btn-sm"
                                        onclick="return confirm('Reject and remove this discipline? Profiles that used it will be cleared.');">Reject</button>
                            <?php echo Form::closeForm(); ?>
                        </td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        <?php } ?>
    </div>
</div>
