<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\ProctorPro\ProctorPro;

/** @var int $idTrack */
/** @var int $number */
/** @var array $session */
/** @var array $media */
/** @var array $violations */
/** @var bool $hasReference */
/** @var string $learner */
/** @var string $testTitle */
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$clock = static fn ($ms) => sprintf('%02d:%02d:%02d', intdiv($ms, 3600000), intdiv($ms, 60000) % 60, intdiv($ms, 1000) % 60);
$file = static fn ($name) => 'ajax.server.php?r=lms/proctorpro/media&session_id=' . (int) $session['id'] . '&file=' . rawurlencode($name);
$severity = [1 => 'Low', 2 => 'Medium', 3 => 'High'];
$s = $session;
?>
<link rel="stylesheet" href="<?php echo $e(ProctorPro::assetUrl('proctorpro.css')); ?>">
<div class="proctorpro-review std_block">
    <a class="proctorpro-back" href="<?php echo $e('index.php?r=lms/proctorpro/review&id_track=' . $idTrack); ?>"><i data-lucide="arrow-left" aria-hidden="true"></i> All sessions</a>
    <h1 class="h3">Proctoring review · Session <?php echo $number; ?></h1>
    <p class="text-muted"><?php echo $e($learner); ?> · <?php echo $e($testTitle); ?></p>

    <section class="proctorpro-session" aria-label="Session <?php echo $number; ?>">
        <header class="proctorpro-session-head">
            <?php if ($hasReference): ?>
                <img class="proctorpro-reference" src="<?php echo $e($file('reference.jpg')); ?>" alt="Face enrolled at the start of this session" width="96" height="72">
            <?php endif; ?>
            <dl>
                <div><dt>Status</dt><dd><?php echo $e($s['status']); ?><?php echo $s['end_reason'] ? ' (' . $e(str_replace('_', ' ', $s['end_reason'])) . ')' : ''; ?></dd></div>
                <div><dt>Started</dt><dd><?php echo $e($s['started_at']); ?></dd></div>
                <div><dt>Ended</dt><dd><?php echo $e($s['ended_at'] ?: '–'); ?></dd></div>
                <div><dt>Violations</dt><dd><?php echo (int) $s['violation_count']; ?> · risk score <?php echo (int) $s['risk_score']; ?></dd></div>
            </dl>
        </header>

        <?php if ($s['status'] === 'failed'): ?>
            <p class="alert alert-danger">The recording could not be assembled: <?php echo $e($s['merge_error']); ?></p>
        <?php elseif ($s['status'] === 'active'): ?>
            <p class="text-muted">This session is still in progress. The recording is available once it ends.</p>
        <?php elseif (!$media): ?>
            <p class="text-muted">No recording was uploaded for this session.</p>
        <?php endif; ?>

        <div class="proctorpro-videos">
            <?php foreach ($media as $m): ?>
                <figure>
                    <video controls preload="metadata" src="<?php echo $e($file($m['file'])); ?>"
                           data-kind="<?php echo $e($m['kind']); ?>" data-offset="<?php echo (int) $m['offset_ms']; ?>"></video>
                    <figcaption><?php echo $m['kind'] === 'screen' ? 'Screen' : 'Camera and microphone'; ?>
                        <?php echo $m['segment'] > 1 ? ' · part ' . (int) $m['segment'] . ' (from ' . $clock((int) $m['offset_ms']) . ')' : ''; ?>
                        <?php echo $m['gaps'] ? ' · ' . count($m['gaps']) . ' missing piece(s), playback may jump' : ''; ?></figcaption>
                </figure>
            <?php endforeach; ?>
        </div>

        <?php if ($violations): ?>
        <table class="table table-sm proctorpro-violations">
            <caption class="visually-hidden">Violations, in order. Select a time to play the recordings from that moment.</caption>
            <thead><tr><th scope="col">Time</th><th scope="col">Violation</th><th scope="col">Severity</th><th scope="col">Detail</th><th scope="col">Snapshot</th></tr></thead>
            <tbody>
            <?php foreach ($violations as $v): ?>
                <tr class="proctorpro-sev-<?php echo (int) $v['severity']; ?>">
                    <td><button type="button" class="btn btn-link p-0 proctorpro-seek" data-offset="<?php echo (int) $v['offset_ms']; ?>"><?php echo $clock((int) $v['offset_ms']); ?></button></td>
                    <td><?php echo $e(ucfirst(strtolower(str_replace('_', ' ', $v['type'])))); ?></td>
                    <td><?php echo $severity[(int) $v['severity']] ?? ''; ?></td>
                    <td><?php echo $e($v['detail']); ?></td>
                    <td><?php if ($v['snapshot']): ?><a href="<?php echo $e($file($v['snapshot'])); ?>" target="_blank" rel="noopener"><img src="<?php echo $e($file($v['snapshot'])); ?>" alt="Camera at the time of this violation" width="64" height="48" loading="lazy"></a><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </section>
</div>
<script>
document.addEventListener('click', function (e) {
    var btn = e.target.closest('.proctorpro-seek');
    if (!btn) return;
    var at = +btn.dataset.offset;
    // each kind may have several parts: play the part that covers this moment
    ['screen', 'camera'].forEach(function (kind) {
        var parts = [].slice.call(document.querySelectorAll('video[data-kind="' + kind + '"]'))
            .filter(function (v) { return +v.dataset.offset <= at; });
        var video = parts[parts.length - 1];
        if (video) { video.currentTime = Math.max(0, (at - video.dataset.offset) / 1000 - 2); video.play(); }
    });
});
</script>
