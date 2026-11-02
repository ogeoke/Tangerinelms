<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
// Contextual actions of one redemption or challenge gift, by its CURRENT status: a primary button, an overflow menu
// for the rest, and "View" to the details page. Only transitions the server would accept are offered; the server
// checks every one again (RewardStatus tables, guarded updates, accounting and stock rules).
// In: $kind ('redemption'|'gift'), $d (row), $csrfToken, $listQuery, $inDetail (bool).
use Plugin\Gamification\Services\RewardStatus;

if (!function_exists('gmf_rw_action')) {
    /** A small POST form: one operation on one record, optionally with a required reason. */
    function gmf_rw_action(string $op, int $id, string $label, string $csrf, string $back, bool $reason = false, string $class = 'gmf-btn gmf-btn--ghost gmf-btn--sm', ?array $viewCtx = null): string
    {
        $html = '<form method="post" action="index.php?r=adm/gamification/redemptions" class="gmf-rw-act' . ($reason ? ' gmf-rw-act--reason' : '') . '">'
            . '<input type="hidden" name="authentic_request" value="' . gmf_e($csrf) . '"><input type="hidden" name="op" value="' . gmf_e($op) . '"><input type="hidden" name="id" value="' . $id . '">'
            . '<input type="hidden" name="back" value="' . gmf_e(ltrim($back, '&')) . '">';
        if ($viewCtx !== null) {
            $html .= '<input type="hidden" name="view" value="' . gmf_e($viewCtx[0]) . '"><input type="hidden" name="view_id" value="' . (int)$viewCtx[1] . '">';
        }
        $html .= $reason ? '<input type="text" name="reason" maxlength="500" required placeholder="Reason (the learner can see it)" aria-label="Reason for ' . gmf_e($label) . '">' : '<input type="hidden" name="reason" value="">';
        return $html . '<button type="submit" class="' . $class . '">' . gmf_e($label) . '</button></form>';
    }
}

$inDetail = !empty($inDetail);
$id = (int)$d['id'];
$s = (string)$d['status'];
$view = $inDetail ? [$kind, $id] : null;
$detailUrl = 'index.php?r=adm/gamification/redemptions&view=' . $kind . '&id=' . $id . $listQuery;
$primary = null;
$menu = [];
if ($kind === 'redemption') {
    $course = $d['snap_type'] === 'course';
    $op = (string)($d['op_status'] ?? '');
    $canRelease = !$course || $op === '' || $op === 'failed';
    if ($s === RewardStatus::PENDING) {
        $primary = gmf_rw_action('approve', $id, 'Approve', $csrfToken, $listQuery, false, 'gmf-btn gmf-btn--sm', $view);
        $menu[] = gmf_rw_action('reject', $id, 'Reject', $csrfToken, $listQuery, true, 'gmf-btn gmf-btn--ghost gmf-btn--sm', $view);
    } elseif ($s === RewardStatus::APPROVED && !$course) {
        $primary = gmf_rw_action('fulfil', $id, 'Fulfil', $csrfToken, $listQuery, false, 'gmf-btn gmf-btn--sm', $view);
        $menu[] = gmf_rw_action('ready', $id, 'Mark ready for collection', $csrfToken, $listQuery, false, 'gmf-btn gmf-btn--ghost gmf-btn--sm', $view);
        $menu[] = gmf_rw_action('cancel', $id, 'Cancel request', $csrfToken, $listQuery, true, 'gmf-btn gmf-btn--ghost gmf-btn--sm', $view);
    } elseif ($s === RewardStatus::APPROVED && $course) {
        if ($op === 'failed') {
            $primary = gmf_rw_action('retry_enrolment', $id, 'Retry enrolment', $csrfToken, $listQuery, false, 'gmf-btn gmf-btn--sm', $view);
        }
        if ($canRelease) {
            $menu[] = gmf_rw_action('reject', $id, 'Reject', $csrfToken, $listQuery, true, 'gmf-btn gmf-btn--ghost gmf-btn--sm', $view);
        }
    } elseif ($s === RewardStatus::READY) {
        $primary = gmf_rw_action('fulfil', $id, 'Fulfil', $csrfToken, $listQuery, false, 'gmf-btn gmf-btn--sm', $view);
        $menu[] = gmf_rw_action('cancel', $id, 'Cancel request', $csrfToken, $listQuery, true, 'gmf-btn gmf-btn--ghost gmf-btn--sm', $view);
    }
} else {
    if ($s === RewardStatus::QUALIFIED) {
        $primary = gmf_rw_action('gift_ready', $id, 'Mark ready', $csrfToken, $listQuery, false, 'gmf-btn gmf-btn--sm', $view);
        $menu[] = gmf_rw_action('gift_fulfil', $id, 'Mark fulfilled', $csrfToken, $listQuery, false, 'gmf-btn gmf-btn--ghost gmf-btn--sm', $view);
        $menu[] = gmf_rw_action('gift_cancel', $id, 'Cancel award', $csrfToken, $listQuery, true, 'gmf-btn gmf-btn--ghost gmf-btn--sm', $view);
    } elseif ($s === RewardStatus::AWAITING_STOCK) {
        $primary = gmf_rw_action('allocate', (int)$d['reward_id'], 'Allocate stock', $csrfToken, $listQuery, false, 'gmf-btn gmf-btn--ghost gmf-btn--sm', $view);
        $menu[] = gmf_rw_action('gift_cancel', $id, 'Cancel award', $csrfToken, $listQuery, true, 'gmf-btn gmf-btn--ghost gmf-btn--sm', $view);
    } elseif ($s === RewardStatus::READY) {
        $primary = gmf_rw_action('gift_fulfil', $id, 'Mark fulfilled', $csrfToken, $listQuery, false, 'gmf-btn gmf-btn--sm', $view);
        $menu[] = gmf_rw_action('gift_cancel', $id, 'Cancel award', $csrfToken, $listQuery, true, 'gmf-btn gmf-btn--ghost gmf-btn--sm', $view);
    }
}
?>
<div class="gmf-rw-actions-wrap">
    <?php if ($primary !== null): ?><?= $primary ?><?php elseif (!$inDetail): ?><a class="gmf-btn gmf-btn--ghost gmf-btn--sm" href="<?= gmf_e($detailUrl) ?>">View</a><?php endif; ?>
    <?php if (!$inDetail || $menu): ?>
    <details class="gmf-rw-menu" data-gmf-rw-menu>
        <summary class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" aria-label="More actions"><i data-lucide="ellipsis" aria-hidden="true"></i></summary>
        <div class="gmf-rw-menu__list" role="menu">
            <?php if (!$inDetail): ?><a href="<?= gmf_e($detailUrl) ?>" role="menuitem">View details</a><?php endif; ?>
            <?php foreach ($menu as $item): ?><?= $item ?><?php endforeach; ?>
        </div>
    </details>
    <?php endif; ?>
</div>
