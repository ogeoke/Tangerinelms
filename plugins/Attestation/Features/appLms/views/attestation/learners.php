<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\Attestation\Attestation;

/** @var array $a */
/** @var array $learners */
/** @var bool $canExempt */
/** @var string $error */
$downloads = [];
foreach ($learners ? ['xlsx' => ['Excel', 'file-spreadsheet'], 'pdf' => ['PDF', 'file-type'], 'html' => ['HTML', 'file-code']] : [] as $format => [$name, $icon]) {
    $downloads[] = ['label' => $name, 'class' => "btn btn-default att-download att-download--$format", 'url' => 'index.php?r=lms/attestation/export&amp;id=' . (int) $a['id'] . '&amp;format=' . $format,
        'icon' => '<i data-lucide="' . $icon . '" aria-hidden="true"></i>', 'attributes' => ['title' => "Download learners as $name", 'aria-label' => "Download learners as $name"]];
}
echo getContentHeader($h($a['title']), [['label' => 'Attestations', 'url' => 'index.php?r=lms/attestation/manage'], ['label' => 'Learners']], 'Learners and their current status', $downloads);
if ($error !== '') {
    echo getErrorUi($h($error));
} elseif ($res === 'saved') {
    echo getResultUi('Exemption updated.');
}
?>
<div class="og-panel att-panel table-responsive">
    <table class="table align-middle mb-0">
        <caption class="visually-hidden">Learners of this course</caption>
        <thead><tr><th scope="col">Learner</th><th scope="col">Status</th><th scope="col">Last answer</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
        <tbody>
        <?php if (!$learners): ?><tr><td colspan="4" class="text-muted">This course has no learners.</td></tr><?php endif; ?>
        <?php foreach ($learners as $l): [$label, $tone] = Attestation::STATES[$l['state']]; $s = $l['submission']; ?>
            <tr>
                <td><strong><?php echo $h($l['name']); ?></strong><div class="text-muted small"><?php echo $h($l['username']); ?></div></td>
                <td><span class="og-badge og-badge--<?php echo $tone; ?>"><?php echo $label; ?></span>
                    <?php if ($l['held']): ?><span class="og-badge og-badge--warning">Completion on hold</span><?php endif; ?>
                    <?php if ($l['reason'] !== ''): ?><div class="text-muted small">Reason: <?php echo $h($l['reason']); ?></div><?php endif; ?></td>
                <td><?php if ($s): ?><a href="index.php?r=lms/attestation/record&amp;id=<?php echo (int) $a['id']; ?>&amp;id_user=<?php echo $l['id_user']; ?>"><?php echo ucfirst($h($s['decision'])); ?> on <?php echo $h($s['submitted_at']); ?></a>
                    <div class="text-muted small">Version <?php echo Attestation::versionLabel($s['version']); ?></div><?php else: ?><span class="text-muted">None</span><?php endif; ?></td>
                <td class="att-actions">
                    <?php if ($canExempt && $l['state'] === 'exempted'): ?>
                        <form method="post" action="index.php?r=lms/attestation/revoke" onsubmit="return confirm('Remove this exemption? The learner will have to attest.')">
                            <input type="hidden" name="authentic_request" value="<?php echo $h($signature); ?>">
                            <input type="hidden" name="id" value="<?php echo (int) $a['id']; ?>">
                            <input type="hidden" name="id_user" value="<?php echo $l['id_user']; ?>">
                            <button class="btn btn-default btn-sm" type="submit" aria-label="Remove exemption of <?php echo $h($l['name']); ?>">Remove exemption</button>
                        </form>
                    <?php elseif ($canExempt && !in_array($l['state'], ['accepted', 'not_required'], true)): ?>
                        <details>
                            <summary aria-label="Exempt <?php echo $h($l['name']); ?>">Exempt</summary>
                            <form method="post" action="index.php?r=lms/attestation/exempt">
                                <input type="hidden" name="authentic_request" value="<?php echo $h($signature); ?>">
                                <input type="hidden" name="id" value="<?php echo (int) $a['id']; ?>">
                                <input type="hidden" name="id_user" value="<?php echo $l['id_user']; ?>">
                                <label for="att-reason-<?php echo $l['id_user']; ?>">Reason</label>
                                <textarea class="form-control" id="att-reason-<?php echo $l['id_user']; ?>" name="reason" rows="2" minlength="5" maxlength="1000" required></textarea>
                                <button class="btn btn-primary btn-sm" type="submit">Save exemption</button>
                            </form>
                        </details>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
