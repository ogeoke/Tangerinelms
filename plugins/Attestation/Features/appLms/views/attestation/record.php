<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\Attestation\Attestation;

/** @var array $a */
/** @var array $history the learner's submissions, newest first, as recorded */
/** @var string $back */
echo getContentHeader('Attestation record', [['label' => 'Attestations', 'url' => 'index.php?r=lms/attestation/manage'], ['label' => 'Learners', 'url' => $back], ['label' => 'Record']],
    $history ? $history[0]['full_name'] : 'This learner has not answered yet.',
    $history ? [['label' => 'Download PDF', 'class' => 'btn btn-default att-download att-download--pdf', 'url' => 'index.php?r=lms/attestation/export&amp;id=' . (int) $a['id'] . '&amp;id_user=' . (int) $history[0]['id_user'],
        'icon' => '<i data-lucide="file-type" aria-hidden="true"></i>']] : []);
foreach ($history as $s): ?>
    <section class="og-panel att-panel">
        <h2><?php echo $h($s['title']); ?> · Version <?php echo Attestation::versionLabel($s['version']); ?>
            <span class="og-badge og-badge--<?php echo $s['decision'] === 'accepted' ? 'success' : 'danger'; ?>"><?php echo ucfirst($h($s['decision'])); ?></span></h2>
        <div class="att-statement"><?php echo $s['statement']; // the purified wording shown to the learner ?></div>
        <dl class="att-details">
            <?php foreach (Attestation::recordDetails($s) as $label => $value): ?><div><dt><?php echo $label; ?></dt><dd><?php echo $h($value); ?></dd></div><?php endforeach; ?>
            <?php if (!empty($s['signature'])): ?><div><dt>Signature</dt><dd><img class="att-signature-image" alt="Signature of <?php echo $h($s['full_name']); ?>" src="data:image/png;base64,<?php echo $h($s['signature']); ?>"></dd></div><?php endif; ?>
        </dl>
    </section>
<?php endforeach; ?>
