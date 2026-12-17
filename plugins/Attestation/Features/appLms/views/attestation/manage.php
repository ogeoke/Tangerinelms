<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\Attestation\Attestation;

/** @var int $sent */
/** @var int $failed */
/** @var array $attestations each with 'states' (state => number of learners) and 'can_delete' */
$messages = [
    'saved' => 'Attestation saved.', 'deleted' => 'Attestation deleted.', 'missing' => 'That attestation no longer exists.',
    'in_use' => 'This attestation has answers or exemptions, so it cannot be deleted. Switch it off instead.',
    'emailed' => $sent + $failed === 0 ? 'Attestation saved. No learner who completed the course still has to answer, so no email was sent.'
        : "Attestation saved. Emails sent: $sent." . ($failed ? " Not sent: $failed (no valid email address, or the mail server refused them)." : ''),
    'emaillater' => 'Attestation saved, but no email was sent because its effective date has not come yet. Edit it on or after that date to send the email.',
];
echo getContentHeader('Attestations', [], 'Statements learners confirm in this course.',
    $attestations ? [['label' => 'New attestation', 'class' => 'btn btn-primary', 'url' => 'index.php?r=lms/attestation/edit', 'icon' => '<i data-lucide="plus" aria-hidden="true"></i>']] : []);
if (isset($messages[$res])) {
    echo in_array($res, ['saved', 'deleted', 'emailed'], true) ? getResultUi($messages[$res]) : getErrorUi($messages[$res]);
}
?>
<?php if (!$attestations): ?>
    <div class="og-empty">
        <span class="og-empty__icon"><i data-lucide="file-check-2" aria-hidden="true"></i></span>
        <p class="og-empty__title">No attestations yet</p>
        <p class="og-empty__text">Ask learners to confirm they understood the course, or to accept a policy.</p>
        <a class="btn btn-primary" href="index.php?r=lms/attestation/edit">New attestation</a>
    </div>
<?php else: ?>
    <div class="og-panel att-panel table-responsive">
        <table class="table align-middle mb-0">
            <caption class="visually-hidden">Attestations of this course</caption>
            <thead>
                <tr><th scope="col">Attestation</th><th scope="col">Placement</th><th scope="col">Holds</th><th scope="col">Learners</th><th scope="col">Status</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr>
            </thead>
            <tbody>
            <?php foreach ($attestations as $a):
                $id = (int) $a['id'];
                $holds = array_keys(array_filter([(['before_lo' => 'That object', 'after_lo' => 'Objects after it'][$a['placement']] ?? 'Course access') => $a['block_progress'], 'Completion' => $a['block_completion'], 'Certificate' => $a['block_certificate']]));
                $applies = Attestation::applies($a); ?>
                <tr>
                    <td><a href="index.php?r=lms/attestation/edit&amp;id=<?php echo $id; ?>"><strong><?php echo $h($a['title']); ?></strong></a>
                        <div class="text-muted small"><?php echo $h(Attestation::TYPES[$a['type']] ?? ''); ?> · Version <?php echo Attestation::versionLabel($a['version']); ?></div></td>
                    <td><?php echo $h(Attestation::placementLabel($a)); ?></td>
                    <td><?php echo $holds ? $h(implode(', ', $holds)) : '<span class="text-muted">Nothing</span>'; ?></td>
                    <td>
                        <?php foreach (Attestation::STATES as $state => [$label, $tone]) {
                            if (!empty($a['states'][$state])) {
                                echo '<span class="og-badge og-badge--' . $tone . '">' . $label . ': ' . (int) $a['states'][$state] . '</span> ';
                            }
                        } ?>
                        <?php echo $a['states'] ? '' : '<span class="text-muted">No learners</span>'; ?>
                    </td>
                    <td><span class="og-badge og-badge--<?php echo $applies ? 'success' : 'muted'; ?>"><?php
                        echo $applies ? 'On' : ((int) $a['enabled'] ? 'Starts ' . $h(substr((string) $a['valid_from'], 0, 10)) : 'Off'); ?></span></td>
                    <td class="att-actions">
                        <a class="btn btn-default btn-sm" href="index.php?r=lms/attestation/learners&amp;id=<?php echo $id; ?>" aria-label="Learners of <?php echo $h($a['title']); ?>">Learners</a>
                        <a class="btn btn-default btn-sm" href="index.php?r=lms/attestation/preview&amp;id=<?php echo $id; ?>" aria-label="Preview <?php echo $h($a['title']); ?>">Preview</a>
                        <?php if ($a['can_delete']): ?>
                            <form method="post" action="index.php?r=lms/attestation/delete" onsubmit="return confirm('Delete this attestation?')">
                                <input type="hidden" name="authentic_request" value="<?php echo $h($signature); ?>">
                                <input type="hidden" name="id" value="<?php echo $id; ?>">
                                <button class="btn btn-default btn-sm" type="submit" aria-label="Delete <?php echo $h($a['title']); ?>">Delete</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
