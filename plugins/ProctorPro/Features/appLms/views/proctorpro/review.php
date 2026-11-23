<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\ProctorPro\ProctorPro;

/** @var int $idTrack */
/** @var array $sessions newest first */
/** @var string $learner */
/** @var string $testTitle */
/** @var array $decisions session id => latest decision */
/** @var array $openAppeals session id => open appeals */
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
// opened from the grade book: Back returns to its Detail tab, and the session pages keep the way back
$fromGradebook = (\Tangerine365\lib\Get::req('from', DOTY_ALPHANUM, '') === 'gradebook');
$fromParam = $fromGradebook ? '&from=gradebook' : '';
$duration = static function (array $s): string {
    if (empty($s['ended_at'])) {
        return '–';
    }
    $sec = max(0, strtotime($s['ended_at']) - strtotime($s['started_at']));

    return $sec >= 3600 ? sprintf('%d:%02d:%02d', intdiv($sec, 3600), intdiv($sec, 60) % 60, $sec % 60) : sprintf('%d:%02d', intdiv($sec, 60), $sec % 60);
};
?>
<link rel="stylesheet" href="<?php echo $e(ProctorPro::assetUrl('proctorpro.css')); ?>">
<div class="proctorpro-review std_block">
    <?php if ($fromGradebook): ?>
    <a class="proctorpro-back" href="index.php?r=lms/coursereport/coursereport#details"><i data-lucide="arrow-left" aria-hidden="true"></i> Back to the grade book</a>
    <?php endif; ?>
    <h1 class="h3">Proctoring review</h1>
    <p class="text-muted"><?php echo $e($learner); ?> · <?php echo $e($testTitle); ?> · <?php echo count($sessions); ?> session<?php echo count($sessions) === 1 ? '' : 's'; ?></p>

    <div class="table-responsive">
        <table class="table table-hover align-middle proctorpro-sessions">
            <caption class="visually-hidden">Proctoring sessions of this attempt, newest first</caption>
            <thead>
                <tr>
                    <th scope="col">Session</th>
                    <th scope="col">Outcome</th>
                    <th scope="col">Started</th>
                    <th scope="col">Duration</th>
                    <th scope="col">Violations</th>
                    <th scope="col">Risk score</th>
                    <th scope="col">Decision</th>
                    <th scope="col"><span class="visually-hidden">Actions</span></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($sessions as $index => $s):
                $number = count($sessions) - $index;
                [$label, $tone] = ProctorPro::outcome($s);
                $risk = (int) $s['risk_score'];
                $riskTone = $risk >= 9 ? 'danger' : ($risk >= 4 ? 'warning' : 'success');
                $hasReference = is_file(ProctorPro::dir($s) . '/reference.jpg'); ?>
                <tr>
                    <td>
                        <span class="proctorpro-session-id">
                            <?php if ($hasReference): ?>
                                <img src="<?php echo $e('ajax.server.php?r=lms/proctorpro/media&session_id=' . (int) $s['id'] . '&file=reference.jpg'); ?>" alt="" width="40" height="30" loading="lazy">
                            <?php endif; ?>
                            <strong>#<?php echo $number; ?></strong>
                        </span>
                    </td>
                    <td><span class="badge text-bg-<?php echo $tone; ?>"><?php echo $e($label); ?></span></td>
                    <td><?php echo $e($s['started_at']); ?></td>
                    <td><?php echo $duration($s); ?></td>
                    <td><?php echo (int) $s['violation_count']; ?></td>
                    <td><span class="badge text-bg-<?php echo $riskTone; ?>"><?php echo $risk; ?></span></td>
                    <td>
                        <?php if (isset($decisions[(int) $s['id']])): [$dl, $dt] = ProctorPro::DECISIONS[$decisions[(int) $s['id']]['decision']]; ?>
                            <span class="badge text-bg-<?php echo $dt; ?>"><?php echo $dl; ?></span>
                        <?php else: ?>
                            <span class="text-muted">Not reviewed</span>
                        <?php endif; ?>
                        <?php if (!empty($openAppeals[(int) $s['id']])): ?><span class="badge text-bg-primary">Appeal open</span><?php endif; ?>
                    </td>
                    <td class="text-end">
                        <a class="forma-button btn-sm" href="<?php echo $e('index.php?r=lms/proctorpro/review&id_track=' . $idTrack . '&id_session=' . (int) $s['id'] . $fromParam); ?>"
                           aria-label="View session <?php echo $number; ?>">View</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
