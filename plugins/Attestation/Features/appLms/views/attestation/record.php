<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\Attestation\Attestation;

/** @var array $a */
/** @var array $history the learner's submissions, newest first, as recorded */
/** @var string $back */
echo getContentHeader('Attestation record', [['label' => 'Attestations', 'url' => 'index.php?r=lms/attestation/manage'], ['label' => 'Learners', 'url' => $back], ['label' => 'Record']],
    $history ? $history[0]['full_name'] : 'This learner has not answered yet.');
foreach ($history as $s):
    $details = array_filter([
        'Learner' => $s['full_name'], 'Username' => $s['username'], 'Employee ID' => $s['employee_id'], 'Job role' => $s['job_role'],
        'Course' => trim($s['course_code'] . ' ' . $s['course_name']), 'Answered' => $s['submitted_at'], 'Button pressed' => $s['response_label'],
        'Name typed' => $s['typed_name'], 'IP address' => $s['ip_address'],
    ]); ?>
    <section class="og-panel att-panel">
        <h2><?php echo $h($s['title']); ?> · Version <?php echo Attestation::versionLabel($s['version']); ?>
            <span class="og-badge og-badge--<?php echo $s['decision'] === 'accepted' ? 'success' : 'danger'; ?>"><?php echo ucfirst($h($s['decision'])); ?></span></h2>
        <div class="att-statement"><?php echo $s['statement']; // the purified wording shown to the learner ?></div>
        <dl class="att-details">
            <?php foreach ($details as $label => $value): ?><div><dt><?php echo $label; ?></dt><dd><?php echo $h($value); ?></dd></div><?php endforeach; ?>
        </dl>
    </section>
<?php endforeach; ?>
