<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
use Plugin\Gamification\Services\RewardImageRoute;
use Plugin\Gamification\Services\RewardStatus;

// Details of one points redemption or challenge gift award: learner, reward (snapshot), what happened to the points,
// notes, enrolment state and the full status history. Actions are the same server-checked forms as in the list.
$d = $row;
$isRedemption = $kind === 'redemption';
$status = (string)$d['status'];
$learner = trim((string)($d['u_first'] ?? '') . ' ' . (string)($d['u_last'] ?? '')) ?: 'Learner #' . (int)$d['user_id'];
$image = $isRedemption ? RewardImageRoute::redemption('adm', (int)$d['id'], $d['snap_image_hash'], $d['snap_image_path'] !== null) : RewardImageRoute::award('adm', (int)$d['id'], $d['snap_image_hash'], $d['snap_image_path'] !== null);
$when = static fn($v): string => $v === null ? '&mdash;' : gmf_e(date('d M Y, H:i', strtotime((string)$v)));
$back = 'index.php?r=adm/gamification/redemptions' . $listQuery;
$ref = ($isRedemption ? 'RD-' : 'GA-') . str_pad((string)(int)$d['id'], 5, '0', STR_PAD_LEFT);
$who = static fn(array $e): string => $e['actor_kind'] === 'system' ? 'System' : (isset($actorNames[(int)$e['actor_id']]) ? $actorNames[(int)$e['actor_id']] . ($e['actor_kind'] === 'learner' ? ' (learner)' : '') : ucfirst((string)$e['actor_kind']));
// Points accounting of a redemption: held until it is fulfilled (then permanently spent), or released.
if ($isRedemption) {
    $points = (int)$d['points_cost'];
    if ($d['refunded_at'] !== null) {
        $account = ['Released', $points . ' points were returned to the learner on ' . date('d M Y, H:i', strtotime((string)$d['refunded_at'])) . '.'];
    } elseif ($status === RewardStatus::FULFILLED) {
        $account = ['Spent', $points . ' points are permanently spent. A fulfilled request can no longer be refunded.'];
    } else {
        $account = ['Reserved', $points . ' points are reserved for this request. They are spent when it is fulfilled, or released if it is rejected or cancelled.'];
    }
}
?>
<div class="gmf-rw">
<?php if (!empty($flash)): ?><div class="gmf-notice gmf-notice--<?= $flash['type'] === 'error' ? 'error' : 'success' ?>" role="status"><?= gmf_e($flash['message']) ?></div><?php endif; ?>
<section class="gmf-card gmf-rw-card">
    <div class="gmf-rw-head">
        <div><a class="gmf-rw-back" href="<?= gmf_e($back) ?>"><i data-lucide="arrow-left" aria-hidden="true"></i> Back to redemptions</a>
            <h3 class="gmf-rw-card__title"><?= gmf_e($d['snap_name']) ?> <span class="gmf-rw-badge gmf-rw-badge--<?= gmf_e($status) ?>"><?= gmf_e(RewardStatus::label($status)) ?></span></h3>
            <span class="gmf-rw-sub"><?= gmf_e($ref) ?> &middot; <?= $isRedemption ? 'Points redemption' : 'Challenge gift' ?></span></div>
        <div class="gmf-rw-detail-actions"><?php $inDetail = true; include __DIR__ . '/partials/_redemption-actions.php'; ?></div>
    </div>

    <div class="gmf-rw-detail">
        <div class="gmf-rw-detail__reward">
            <?php if ($image): ?><img src="<?= gmf_e($image) ?>" alt="<?= gmf_e($d['snap_name']) ?>"><?php else: ?><div class="gmf-rw-detail__noimg"><i data-lucide="gift" aria-hidden="true"></i></div><?php endif; ?>
        </div>
        <dl class="gmf-rw-facts">
            <div><dt>Learner</dt><dd><?= gmf_e($learner) ?><?= !empty($d['u_userid']) ? '<span class="gmf-rw-sub">' . gmf_e(ltrim((string)$d['u_userid'], '/')) . (!empty($d['u_email']) ? ' &middot; ' . gmf_e($d['u_email']) : '') . '</span>' : '' ?></dd></div>
            <div><dt>Reward</dt><dd><?= gmf_e($d['snap_name']) ?><span class="gmf-rw-sub"><?= gmf_e((string)$d['snap_description']) ?></span></dd></div>
            <div><dt>Type</dt><dd><?= gmf_e($types[$d['snap_type']] ?? $d['snap_type']) ?></dd></div>
            <?php if ($isRedemption): ?>
                <div><dt>Points</dt><dd><?= number_format((int)$d['points_cost']) ?> <span class="gmf-rw-badge gmf-rw-badge--<?= $account[0] === 'Released' ? 'cancelled' : ($account[0] === 'Spent' ? 'fulfilled' : 'pending') ?>"><?= gmf_e($account[0]) ?></span><span class="gmf-rw-sub"><?= gmf_e($account[1]) ?></span></dd></div>
                <div><dt>Requested</dt><dd><?= $when($d['requested_at']) ?></dd></div>
                <div><dt>Decided</dt><dd><?= $when($d['decided_at']) ?></dd></div>
                <div><dt>Fulfilled</dt><dd><?= $when($d['fulfilled_at']) ?></dd></div>
                <?php if ($d['snap_type'] === 'course'): ?><div><dt>Course enrolment</dt><dd><?= $d['enrolled_at'] !== null ? 'Enrolled ' . $when($d['enrolled_at']) : ($d['op_status'] === 'failed' ? 'Failed after 8 attempts' : ($d['op_status'] === 'pending' ? 'Queued' . ((int)$d['op_attempts'] ? ' (attempt ' . (int)$d['op_attempts'] . ' of 8)' : '') : 'Not started')) ?><?= $d['op_error'] ? '<span class="gmf-rw-sub gmf-rw-sub--danger">' . gmf_e($d['op_error']) . '</span>' : '' ?></dd></div><?php endif; ?>
            <?php else: ?>
                <div><dt>Challenge</dt><dd><?= gmf_e((string)$d['snap_challenge_title']) ?><?= $d['winner_rank'] !== null ? '<span class="gmf-rw-sub">Winner rank ' . (int)$d['winner_rank'] . '</span>' : '' ?></dd></div>
                <div><dt>Points</dt><dd>None charged <span class="gmf-rw-badge gmf-rw-badge--fulfilled">No points deducted</span><span class="gmf-rw-sub">A challenge gift is earned, not bought: it never changes the learner's points.</span></dd></div>
                <div><dt>Awarded</dt><dd><?= $when($d['qualified_at']) ?></dd></div>
                <div><dt>Stock allocated</dt><dd><?= $when($d['allocated_at']) ?><?= $status === RewardStatus::AWAITING_STOCK ? '<span class="gmf-rw-sub">Waiting for stock. It is allocated in winner order when stock is available.</span>' : '' ?></dd></div>
                <div><dt>Fulfilled</dt><dd><?= $when($d['fulfilled_at']) ?></dd></div>
            <?php endif; ?>
            <div class="gmf-rw-facts__wide"><dt>Collection / delivery instructions</dt><dd><?= gmf_e((string)$d['snap_instructions']) ?: '&mdash;' ?></dd></div>
            <?php if ($isRedemption && $d['learner_note']): ?><div class="gmf-rw-facts__wide"><dt>Learner note</dt><dd><?= gmf_e($d['learner_note']) ?></dd></div><?php endif; ?>
            <?php if ($d['admin_note']): ?><div class="gmf-rw-facts__wide"><dt>Administrator note</dt><dd><?= gmf_e($d['admin_note']) ?></dd></div><?php endif; ?>
        </dl>
    </div>
</section>

<section class="gmf-card gmf-rw-card" aria-labelledby="gmf-history-title">
    <h3 class="gmf-rw-card__title" id="gmf-history-title">Status and audit history</h3>
    <?php if (!$events): ?><div class="gmf-rw-empty"><i data-lucide="history" aria-hidden="true"></i><div><strong>No history recorded</strong></div></div>
    <?php else: ?>
    <ol class="gmf-rw-timeline">
        <?php foreach ($events as $e): ?>
            <li>
                <span class="gmf-rw-timeline__dot gmf-rw-timeline__dot--<?= gmf_e((string)$e['to_status']) ?>" aria-hidden="true"></span>
                <div><strong><?= $e['from_status'] === null || $e['from_status'] === '' ? gmf_e(RewardStatus::label((string)$e['to_status'])) : gmf_e(RewardStatus::label((string)$e['from_status'])) . ' &rarr; ' . gmf_e(RewardStatus::label((string)$e['to_status'])) ?></strong>
                    <span class="gmf-rw-sub"><?= gmf_e(date('d M Y, H:i', strtotime((string)$e['created_at']))) ?> &middot; <?= gmf_e($who($e)) ?></span>
                    <?php if ($e['note']): ?><span class="gmf-rw-timeline__note"><?= gmf_e($e['note']) ?></span><?php endif; ?></div>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php endif; ?>
</section>
</div>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
