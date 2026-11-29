<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\ProctorPro\ProctorPro;

/** @var int $idTrack */
/** @var int $number */
/** @var array $session */
/** @var array $media */
/** @var array $violations */
/** @var bool $hasReference */
/** @var bool $hasId */
/** @var array $checks */
/** @var array $decisions newest first */
/** @var array $appeals newest first */
/** @var string $learner */
/** @var string $testTitle */
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$clock = static fn ($ms) => sprintf('%02d:%02d:%02d', intdiv($ms, 3600000), intdiv($ms, 60000) % 60, intdiv($ms, 1000) % 60);
$file = static fn ($name) => 'ajax.server.php?r=lms/proctorpro/media&session_id=' . (int) $session['id'] . '&file=' . rawurlencode($name);
$label = static fn ($type) => ucfirst(strtolower(str_replace('_', ' ', $type)));
$severity = [0 => ['Break', 'info'], 1 => ['Low', 'secondary'], 2 => ['Medium', 'warning'], 3 => ['High', 'danger']];
$icons = [
    'TAB_HIDDEN' => 'app-window', 'FOCUS_LOST' => 'mouse-pointer-click', 'FULLSCREEN_EXIT' => 'minimize',
    'MULTIPLE_MONITORS' => 'monitor', 'CLIPBOARD' => 'clipboard-x', 'NO_FACE' => 'user-x',
    'MULTIPLE_FACES' => 'users', 'FACE_MISMATCH' => 'scan-face', 'FACE_SPOOF' => 'shield-alert',
    'NOISE' => 'volume-2', 'SCREEN_SHARE_STOPPED' => 'monitor-off', 'CAMERA_LOST' => 'video-off',
    'LOOKING_AWAY' => 'eye-off', 'TALKING' => 'message-circle', 'BREAK' => 'coffee',
];
$person = static fn (array $row) => ProctorPro::personName($row);
$current = $decisions[0] ?? null;
$s = $session;
[$outcome, $outcomeTone] = ProctorPro::outcome($s);
$lengthMs = $s['ended_at'] ? max(1000, (strtotime($s['ended_at']) - strtotime($s['started_at'])) * 1000) : 0;
$lengthMs = max($lengthMs, (int) max(array_merge([0], array_column($violations, 'offset_ms'))) + 1000);
$sec = $s['ended_at'] ? max(0, strtotime($s['ended_at']) - strtotime($s['started_at'])) : null;
$durationText = $sec === null ? '–' : ($sec >= 3600 ? sprintf('%d:%02d:%02d', intdiv($sec, 3600), intdiv($sec, 60) % 60, $sec % 60) : sprintf('%d:%02d', intdiv($sec, 60), $sec % 60));
$high = count(array_filter($violations, static fn ($v) => (int) $v['severity'] === 3));
$screens = array_values(array_filter($media, static fn ($m) => $m['kind'] === 'screen'));
$cameras = array_values(array_filter($media, static fn ($m) => $m['kind'] === 'camera'));
$roomScans = array_values(array_filter($media, static fn ($m) => $m['kind'] === 'roomscan'));
$part = static function (array $m) use ($clock): string {
    return ($m['segment'] > 1 ? 'Part ' . (int) $m['segment'] . ' · from ' . $clock((int) $m['offset_ms']) : '')
        . ($m['gaps'] ? ($m['segment'] > 1 ? ' · ' : '') . count($m['gaps']) . ' missing piece(s), playback may jump' : '');
};
$video = static function (array $m, string $label) use ($e, $file, $part): string {
    $note = $part($m);

    return '<figure class="pp-video"><video controls preload="metadata" src="' . $e($file($m['file'])) . '" data-kind="' . $e($m['kind']) . '" data-offset="' . (int) $m['offset_ms'] . '" aria-label="' . $e($label) . '"></video>'
        . ($note !== '' ? '<figcaption>' . $e($note) . '</figcaption>' : '') . '</figure>';
};
?>
<link rel="stylesheet" href="<?php echo $e(ProctorPro::assetUrl('proctorpro.css')); ?>">
<div class="proctorpro-review pp-detail std_block">
    <a class="proctorpro-back" href="<?php echo $e('index.php?r=lms/proctorpro/review&id_track=' . $idTrack . (\Tangerine365\lib\Get::req('from', DOTY_ALPHANUM, '') === 'gradebook' ? '&from=gradebook' : '')); ?>"><i data-lucide="arrow-left" aria-hidden="true"></i> All sessions</a>

    <header class="pp-head">
        <div>
            <h1>Session <?php echo $number; ?> <span class="badge text-bg-<?php echo $outcomeTone; ?>"><?php echo $e($outcome); ?></span>
                <?php if ($current): [$dl, $dt] = ProctorPro::DECISIONS[$current['decision']]; ?>
                    <span class="badge text-bg-<?php echo $dt; ?>">Decision: <?php echo $dl; ?></span>
                <?php else: ?>
                    <span class="badge text-bg-light">Not reviewed</span>
                <?php endif; ?></h1>
            <p><?php echo $e($learner); ?> · <?php echo $e($testTitle); ?> · <?php echo $e($s['started_at']); ?><?php echo $s['ended_at'] ? ' – ' . $e(substr($s['ended_at'], 11)) : ''; ?></p>
        </div>
    </header>

    <div class="og-stats">
        <div class="og-stat og-stat--blue">
            <span class="og-stat__icon"><i data-lucide="clock" aria-hidden="true"></i></span>
            <span class="og-stat__body"><strong><?php echo $durationText; ?></strong><span>Duration</span></span>
        </div>
        <div class="og-stat og-stat--orange">
            <span class="og-stat__icon"><i data-lucide="triangle-alert" aria-hidden="true"></i></span>
            <span class="og-stat__body"><strong><?php echo (int) $s['violation_count']; ?></strong><span>Violations</span></span>
        </div>
        <div class="og-stat og-stat--violet">
            <span class="og-stat__icon"><i data-lucide="shield-alert" aria-hidden="true"></i></span>
            <span class="og-stat__body"><strong><?php echo $high; ?></strong><span>High Severity</span></span>
        </div>
        <div class="og-stat og-stat--emerald">
            <span class="og-stat__icon"><i data-lucide="gauge" aria-hidden="true"></i></span>
            <span class="og-stat__body"><strong><?php echo (int) $s['risk_score']; ?></strong><span>Risk Score</span></span>
        </div>
    </div>

    <?php $res = \Tangerine365\lib\Get::req('res', DOTY_ALPHANUM, ''); if ($res !== ''): ?>
        <p class="alert alert-<?php echo $res === 'ok' ? 'success' : 'danger'; ?>" role="status"><?php echo $res === 'ok' ? 'Saved.' : 'This could not be saved.'; ?></p>
    <?php endif; ?>

    <?php if ($s['status'] === 'failed'): ?>
        <p class="alert alert-danger">The recording could not be assembled: <?php echo $e($s['merge_error']); ?></p>
    <?php elseif ($s['status'] === 'active'): ?>
        <p class="alert alert-info">This session is still in progress. The recording is available once it ends.</p>
    <?php endif; ?>

    <div class="pp-stage">
        <section class="pp-card pp-stage__main" aria-labelledby="pp-screen-title">
            <h2 id="pp-screen-title"><i data-lucide="monitor" aria-hidden="true"></i> Screen</h2>
            <?php foreach ($screens as $m) { echo $video($m, 'Screen recording'); } ?>
            <?php if (!$screens): ?><p class="pp-empty">No screen recording for this session.</p><?php endif; ?>
        </section>

        <div class="pp-stage__side">
            <section class="pp-card" aria-labelledby="pp-camera-title">
                <h2 id="pp-camera-title"><i data-lucide="video" aria-hidden="true"></i> Camera and microphone</h2>
                <?php foreach ($cameras as $m) { echo $video($m, 'Camera recording'); } ?>
                <?php if (!$cameras): ?><p class="pp-empty">No camera recording for this session.</p><?php endif; ?>
            </section>

            <section class="pp-card pp-identity" aria-labelledby="pp-identity-title">
                <h2 id="pp-identity-title"><i data-lucide="scan-face" aria-hidden="true"></i> Enrolled face</h2>
                <?php if ($hasReference): ?>
                    <div class="pp-identity__row">
                        <button type="button" class="pp-thumb" data-src="<?php echo $e($file('reference.jpg')); ?>"
                                data-caption="Face enrolled at the start of session <?php echo $number; ?>" aria-label="Open the enrolled face photo">
                            <img src="<?php echo $e($file('reference.jpg')); ?>" alt="" width="112" height="84">
                        </button>
                        <p class="pp-note">Face checks during the exam compare the person in view with this photo.</p>
                    </div>
                <?php else: ?>
                    <p class="pp-empty">No face was enrolled for this session.</p>
                <?php endif; ?>
                <?php if ($hasId): $idScore = $checks['id_similarity'] ?? null; ?>
                    <div class="pp-identity__row mt-3">
                        <button type="button" class="pp-thumb" data-src="<?php echo $e($file('id.jpg')); ?>"
                                data-caption="Photo ID shown before session <?php echo $number; ?>" aria-label="Open the photo ID image">
                            <img src="<?php echo $e($file('id.jpg')); ?>" alt="" width="112" height="84">
                        </button>
                        <p class="pp-note"><strong>Photo ID</strong><?php echo $idScore !== null ? ' · face match ' . $e(number_format((float) $idScore, 2)) : ''; ?><br>
                            Check that it is a genuine photo ID and the name on it is <strong><?php echo $e($learner); ?></strong>.</p>
                    </div>
                <?php elseif (in_array('idcheck', explode(',', (string) $s['detectors']), true)): ?>
                    <p class="pp-empty mt-3">No photo ID was captured.</p>
                <?php endif; ?>
            </section>

            <?php if ($roomScans || array_key_exists('room_scan', $checks)): ?>
            <section class="pp-card" aria-labelledby="pp-room-title">
                <h2 id="pp-room-title"><i data-lucide="scan" aria-hidden="true"></i> Room and desk scan</h2>
                <?php foreach ($roomScans as $m) { echo $video($m, 'Room and desk scan before the exam'); } ?>
                <?php if (!$roomScans): ?><p class="pp-empty">The room scan was not uploaded.</p><?php endif; ?>
            </section>
            <?php endif; ?>
        </div>
    </div>

    <section class="pp-card" aria-labelledby="pp-violations-title">
        <h2 id="pp-violations-title"><i data-lucide="list-video" aria-hidden="true"></i> Violations</h2>
        <?php if (!$violations): ?>
            <p class="pp-empty">No violations were recorded in this session.</p>
        <?php else: ?>
            <div class="pp-timeline" aria-label="Violations on the session timeline">
                <div class="pp-timeline__track">
                    <?php foreach ($violations as $v): ?>
                        <button type="button" class="pp-timeline__mark pp-sev-<?php echo (int) $v['severity']; ?> proctorpro-seek"
                                style="left: <?php echo round(100 * (int) $v['offset_ms'] / $lengthMs, 2); ?>%"
                                data-offset="<?php echo (int) $v['offset_ms']; ?>"
                                aria-label="<?php echo $e($label($v['type']) . ' at ' . $clock((int) $v['offset_ms']) . ', play from here'); ?>"
                                title="<?php echo $e($label($v['type']) . ' · ' . $clock((int) $v['offset_ms'])); ?>"></button>
                    <?php endforeach; ?>
                </div>
                <div class="pp-timeline__scale" aria-hidden="true"><span>00:00:00</span><span><?php echo $clock($lengthMs); ?></span></div>
            </div>

            <div class="table-responsive">
                <table class="table align-middle pp-violations">
                    <caption class="visually-hidden">Violations in order. Select a time to play both recordings from that moment.</caption>
                    <thead><tr><th scope="col">Time</th><th scope="col">Violation</th><th scope="col">Severity</th><th scope="col">Detail</th><th scope="col">Evidence</th></tr></thead>
                    <tbody>
                    <?php foreach ($violations as $v):
                        [$sevLabel, $sevTone] = $severity[(int) $v['severity']] ?? ['', 'secondary']; ?>
                        <tr>
                            <td><button type="button" class="pp-time proctorpro-seek" data-offset="<?php echo (int) $v['offset_ms']; ?>"
                                        aria-label="Play from <?php echo $clock((int) $v['offset_ms']); ?>"><i data-lucide="play" aria-hidden="true"></i><?php echo $clock((int) $v['offset_ms']); ?></button></td>
                            <td class="pp-type"><i data-lucide="<?php echo $e($icons[$v['type']] ?? 'circle-alert'); ?>" aria-hidden="true"></i> <span><?php echo $e($label($v['type'])); ?></span></td>
                            <td><span class="badge text-bg-<?php echo $sevTone; ?>"><?php echo $sevLabel; ?></span></td>
                            <td class="pp-detail-text"><?php echo $e($v['detail'] ?: '–'); ?></td>
                            <td>
                                <?php if ($v['snapshot']): ?>
                                    <button type="button" class="pp-thumb" data-src="<?php echo $e($file($v['snapshot'])); ?>" data-offset="<?php echo (int) $v['offset_ms']; ?>"
                                            data-caption="<?php echo $e($label($v['type']) . ' · ' . $clock((int) $v['offset_ms']) . ($v['detail'] ? ' · ' . $v['detail'] : '')); ?>"
                                            aria-label="<?php echo $e('Open the camera snapshot of ' . strtolower($label($v['type'])) . ' at ' . $clock((int) $v['offset_ms'])); ?>">
                                        <img src="<?php echo $e($file($v['snapshot'])); ?>" alt="" width="72" height="54" loading="lazy">
                                    </button>
                                <?php else: ?>
                                    <span class="text-muted">–</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="pp-card pp-decision" aria-labelledby="pp-decision-title">
        <h2 id="pp-decision-title"><i data-lucide="gavel" aria-hidden="true"></i> Decision</h2>
        <?php if ($s['status'] === 'active'): ?>
            <p class="pp-empty">A decision can be recorded once the session has ended.</p>
        <?php else: ?>
        <?php echo Form::openForm('pp_decide', 'index.php?r=lms/proctorpro/decide'); ?>
            <input type="hidden" name="id_session" value="<?php echo (int) $s['id']; ?>">
            <fieldset class="pp-decision__options"><legend class="visually-hidden">Decision</legend>
                <?php foreach (ProctorPro::DECISIONS as $value => [$dl, $dt]): ?>
                    <label class="pp-choice pp-choice--<?php echo $dt; ?>">
                        <input type="radio" name="decision" value="<?php echo $value; ?>" required<?php echo $current && $current['decision'] === $value ? ' checked' : ''; ?>> <?php echo $dl; ?>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <label class="form-label" for="pp-notes">Notes (shown to the learner)</label>
            <textarea class="form-control" id="pp-notes" name="notes" rows="3" maxlength="5000"></textarea>
            <button type="submit" class="forma-button mt-2">Record decision</button>
        <?php echo Form::closeForm(); ?>
        <?php endif; ?>

        <?php if ($decisions): ?>
            <h3 class="pp-subtitle">History</h3>
            <ol class="pp-history">
                <?php foreach ($decisions as $d): [$dl, $dt] = ProctorPro::DECISIONS[$d['decision']]; ?>
                    <li><span class="badge text-bg-<?php echo $dt; ?>"><?php echo $dl; ?></span>
                        <span class="text-muted"><?php echo $e($d['decided_at']); ?> · <?php echo $e($person($d)); ?></span>
                        <?php if ($d['notes'] !== '' && $d['notes'] !== null): ?><p><?php echo nl2br($e($d['notes'])); ?></p><?php endif; ?></li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>

        <?php foreach ($appeals as $a): ?>
            <div class="pp-appeal pp-appeal--<?php echo $e($a['status']); ?>">
                <h3 class="pp-subtitle">Appeal from the learner · <?php echo $e($a['created_at']); ?>
                    <span class="badge text-bg-<?php echo $a['status'] === 'open' ? 'primary' : ($a['status'] === 'upheld' ? 'success' : 'secondary'); ?>"><?php echo $e(ucfirst($a['status'])); ?></span></h3>
                <p><?php echo nl2br($e($a['message'])); ?></p>
                <?php if ($a['status'] === 'open'): ?>
                    <?php echo Form::openForm('pp_appeal_' . (int) $a['id'], 'index.php?r=lms/proctorpro/answerappeal'); ?>
                        <input type="hidden" name="id_appeal" value="<?php echo (int) $a['id']; ?>">
                        <label class="form-label" for="pp-response-<?php echo (int) $a['id']; ?>">Answer (shown to the learner)</label>
                        <textarea class="form-control" id="pp-response-<?php echo (int) $a['id']; ?>" name="response" rows="2" maxlength="5000" required></textarea>
                        <div class="d-flex flex-wrap gap-2 mt-2">
                            <button type="submit" name="status" value="upheld" class="forma-button">Uphold the appeal</button>
                            <button type="submit" name="status" value="rejected" class="forma-button forma-button--light">Reject the appeal</button>
                        </div>
                        <p class="pp-note">Upholding an appeal does not change the decision: record a new decision above if it should change.</p>
                    <?php echo Form::closeForm(); ?>
                <?php else: ?>
                    <p class="pp-note"><strong>Answer</strong> · <?php echo $e($a['responded_at']); ?> · <?php echo $e($person($a)); ?><br><?php echo nl2br($e($a['response'])); ?></p>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </section>

    <dialog class="pp-lightbox" aria-labelledby="pp-lightbox-caption">
        <div class="pp-lightbox__bar">
            <p id="pp-lightbox-caption"></p>
            <span class="pp-lightbox__count" aria-live="polite"></span>
            <button type="button" class="pp-icon-btn" data-close aria-label="Close"><i data-lucide="x" aria-hidden="true"></i></button>
        </div>
        <div class="pp-lightbox__body">
            <button type="button" class="pp-icon-btn pp-lightbox__nav" data-step="-1" aria-label="Previous image"><i data-lucide="chevron-left" aria-hidden="true"></i></button>
            <img alt="">
            <button type="button" class="pp-icon-btn pp-lightbox__nav" data-step="1" aria-label="Next image"><i data-lucide="chevron-right" aria-hidden="true"></i></button>
        </div>
        <div class="pp-lightbox__actions">
            <button type="button" class="forma-button" data-play><i data-lucide="play" aria-hidden="true"></i> Play from here</button>
        </div>
    </dialog>
</div>
<script src="<?php echo $e(ProctorPro::assetUrl('review.js')); ?>"></script>
