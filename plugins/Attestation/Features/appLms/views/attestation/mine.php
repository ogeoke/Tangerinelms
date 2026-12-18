<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\Attestation\Attestation;

/** @var array $mine the learner's attestations in this course */
/** @var array $course */
/** @var string $error */
/** @var int $idCourse */
/** @var string $courseUrl */
echo getContentHeader('My attestations', [], $course['name']);
if ($error !== '') {
    echo getErrorUi($h($error));
} elseif ($res === 'accepted') {
    echo getResultUi('Thank you. Your attestation has been recorded.');
}
?>
<div class="og-panel att-panel">
    <?php if (!$mine): ?>
        <p class="mb-0">This course has no attestation for you to answer.</p>
    <?php endif; ?>
    <?php foreach ($mine as $a): [$label, $tone] = Attestation::STATES[$a['state']]; ?>
        <div class="att-mine">
            <div><strong><?php echo $h($a['title']); ?></strong>
                <div class="text-muted small"><?php
                    echo $a['submission'] ? ucfirst($a['submission']['decision']) . ' on ' . $h($a['submission']['submitted_at']) . ' · Version ' . Attestation::versionLabel($a['submission']['version'])
                            . ($a['state'] === 'accepted' && ($until = Attestation::validUntil($a, $a['submission']['submitted_at'])) ? ' · Valid until ' . date('Y-m-d', $until) : '')
                        : ($a['due'] || $a['satisfied'] ? '' : (['before_lo' => 'Needed before ' . $h(Attestation::plain($a['lo_title'])), 'after_lo' => 'Opens when you finish ' . $h(Attestation::plain($a['lo_title']))][$a['placement']]
                            ?? 'Opens when you finish the course activities')); ?></div></div>
            <span class="og-badge og-badge--<?php echo $tone; ?>"><?php echo $label; ?></span>
            <?php if (Attestation::canAnswer($a)): ?>
                <a class="btn btn-default btn-sm" href="index.php?r=lms/attestation/show&amp;id_course=<?php echo $idCourse; ?>&amp;id=<?php echo (int) $a['id']; ?>"><?php echo $a['satisfied'] ? 'Submit again' : 'Respond'; ?></a>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
<p><a class="btn btn-primary" href="<?php echo $h($courseUrl); ?>">Continue to the course</a></p>
