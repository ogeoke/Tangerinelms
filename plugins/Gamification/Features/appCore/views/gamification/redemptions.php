<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
use Plugin\Gamification\Services\RewardImageRoute;
use Plugin\Gamification\Services\RewardStatus;

// Redemptions administration: two filtered, sorted, server-paged lists (points redemptions and challenge gifts).
// Filters are a plain GET form per section, so every result comes from the database; actions are POST forms handled
// by RewardActionHandler (manage + CSRF + server-side transitions).
parse_str(ltrim($listQuery, '&'), $cur);
$cur['tab'] = $tab; // both tabs keep their own filters, sort and page in the URL; switching tabs carries them along
$u = static fn(array $set): string => 'index.php?r=adm/gamification/redemptions&' . http_build_query(array_filter(array_merge($cur, $set), static fn($v) => $v !== '' && $v !== null), '', '&');
$name = static fn(array $r): string => trim((string)($r['u_first'] ?? '') . ' ' . (string)($r['u_last'] ?? '')) ?: ((string)($r['u_userid'] ?? '') !== '' ? ltrim((string)$r['u_userid'], '/') : 'Learner #' . (int)$r['user_id']);
$initials = static function (string $n): string {
    $parts = preg_split('/\s+/', trim($n)) ?: [];
    return mb_strtoupper(mb_substr($parts[0] ?? '?', 0, 1) . (count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));
};
$when = static fn($v): string => date('d M Y', strtotime((string)$v)) . '<span class="gmf-rw-sub">' . date('H:i', strtotime((string)$v)) . '</span>';
$badge = static fn(string $s): string => '<span class="gmf-rw-badge gmf-rw-badge--' . gmf_e($s) . '">' . gmf_e(RewardStatus::label($s)) . '</span>';
$typeLabel = static fn(string $t): string => $types[$t] ?? $t;
$hiddenOthers = static function (array $own) use ($cur): string {
    $html = '';
    foreach ($cur as $k => $v) {
        if ($k !== 'tab' && !in_array($k, $own, true) && is_string($v) && $v !== '') {
            $html .= '<input type="hidden" name="' . gmf_e($k) . '" value="' . gmf_e($v) . '">';
        }
    }
    return $html;
};
$pager = static function (int $page, int $total, int $per, string $pageKey) use ($u): string {
    $pages = max(1, (int)ceil($total / $per));
    if ($pages <= 1) {
        return '';
    }
    $link = static fn(int $p, string $label, string $aria, bool $on = false): string => '<a href="' . gmf_e($u([$pageKey => $p > 1 ? (string)$p : ''])) . '"' . ($on ? ' class="is-active" aria-current="page"' : '') . ' aria-label="' . gmf_e($aria) . '">' . $label . '</a>';
    $html = $page > 1 ? $link($page - 1, '<i data-lucide="chevron-left" aria-hidden="true"></i>', 'Previous page') : '<span class="is-disabled" aria-hidden="true"><i data-lucide="chevron-left"></i></span>';
    $from = max(1, min($page - 2, $pages - 4));
    for ($p = $from; $p <= min($pages, $from + 4); $p++) {
        $html .= $link($p, (string)$p, 'Page ' . $p, $p === $page);
    }
    $html .= $page < $pages ? $link($page + 1, '<i data-lucide="chevron-right" aria-hidden="true"></i>', 'Next page') : '<span class="is-disabled" aria-hidden="true"><i data-lucide="chevron-right"></i></span>';
    return '<nav class="gmf-pagination gmf-pagination--compact" aria-label="Pagination">' . $html . '</nav>';
};
$sortLink = static fn(string $label, string $key, bool $newest, string $pageKey) => '<a class="gmf-rw-sort" href="' . gmf_e($u([$key => $newest ? 'asc' : '', $pageKey => ''])) . '" aria-label="Sort by ' . gmf_e(strtolower($label)) . ', currently ' . ($newest ? 'newest first' : 'oldest first') . '">' . gmf_e($label) . ' <i data-lucide="' . ($newest ? 'arrow-down' : 'arrow-up') . '" aria-hidden="true"></i></a>';
$count = static fn(int $page, int $per, int $total): string => $total === 0 ? 'No entries' : 'Showing ' . (($page - 1) * $per + 1) . ' to ' . min($total, $page * $per) . ' of ' . $total . ' entries';
$statusOptions = static function (array $statuses, string $selected): string {
    $html = '<option value="">All statuses</option>';
    foreach ($statuses as $s) {
        $html .= '<option value="' . gmf_e($s) . '"' . ($selected === $s ? ' selected' : '') . '>' . gmf_e(RewardStatus::label($s)) . '</option>';
    }
    return $html;
};
$typeOptions = static function (string $selected) use ($types): string {
    $html = '<option value="">All types</option>';
    foreach ($types as $k => $l) {
        $html .= '<option value="' . gmf_e($k) . '"' . ($selected === $k ? ' selected' : '') . '>' . gmf_e($l) . '</option>';
    }
    return $html;
};
$thumb = static fn(?string $url): string => $url ? '<img class="gmf-rw-thumb" src="' . gmf_e($url) . '" alt="" width="40" height="40" loading="lazy">' : '<span class="gmf-rw-thumb gmf-rw-thumb--empty"><i data-lucide="gift" aria-hidden="true"></i></span>';
?>
<div class="gmf-rw">
<?php if (!empty($flash)): ?>
    <div class="gmf-notice gmf-notice--<?= $flash['type'] === 'error' ? 'error' : 'success' ?>" role="status"><?= gmf_e($flash['message']) ?></div>
<?php endif; ?>
<?php if ($failedOperations): ?>
    <div class="gmf-notice gmf-notice--error" role="alert">
        <strong><?= count($failedOperations) ?> course enrolment<?= count($failedOperations) === 1 ? '' : 's' ?> failed after 8 automatic attempts.</strong> Points stay held. Open the request and retry once the LMS issue is fixed:
        <?php foreach ($failedOperations as $op): ?><a href="<?= gmf_e('index.php?r=adm/gamification/redemptions&view=redemption&id=' . (int)$op['redemption_id']) ?>"><?= gmf_e($op['snap_name']) ?></a> <?php endforeach; ?>
    </div>
<?php endif; ?>

<nav class="gmf-rw-tabs" role="tablist" aria-label="Redemptions">
    <a role="tab" id="gmf-tab-redemptions" href="<?= gmf_e($u(['tab' => 'redemptions'])) ?>" aria-selected="<?= $tab === 'redemptions' ? 'true' : 'false' ?>" aria-controls="gmf-panel-redemptions"<?= $tab === 'redemptions' ? ' class="is-active"' : '' ?>>Points redemptions<?php if ($pendingRedemptions > 0): ?> <span class="gmf-rw-tabs__count" title="Requests waiting for a decision"><?= (int)$pendingRedemptions ?></span><?php endif; ?></a>
    <a role="tab" id="gmf-tab-gifts" href="<?= gmf_e($u(['tab' => 'gifts'])) ?>" aria-selected="<?= $tab === 'gifts' ? 'true' : 'false' ?>" aria-controls="gmf-panel-gifts"<?= $tab === 'gifts' ? ' class="is-active"' : '' ?>>Challenge gifts<?php if ($outstandingGifts > 0): ?> <span class="gmf-rw-tabs__count" title="Gifts not yet handed over"><?= (int)$outstandingGifts ?></span><?php endif; ?></a>
</nav>

<?php if ($tab === 'redemptions'): ?>
<section class="gmf-card gmf-rw-card" id="gmf-panel-redemptions" role="tabpanel" aria-labelledby="gmf-tab-redemptions">
    <h3 class="gmf-rw-card__title" id="gmf-redemptions-title">Points redemptions</h3>
    <p class="gmf-rw-lede">Learners spend points on these rewards. Approve, reject or fulfil requests and manage stock.</p>
    <form method="get" action="index.php" class="gmf-rw-toolbar gmf-rw-toolbar--filters" data-gmf-rw-autosubmit>
        <input type="hidden" name="r" value="adm/gamification/redemptions"><input type="hidden" name="tab" value="<?= gmf_e($tab) ?>"><?= $hiddenOthers(['rq', 'rs', 'rt', 'rf', 'rto', 'rp', 'rn']) ?>
        <label class="gmf-search-field gmf-rw-search"><i data-lucide="search" aria-hidden="true"></i><input type="search" name="rq" value="<?= gmf_e($rf['q']) ?>" placeholder="Search learner, reward or reference..." aria-label="Search redemptions" autocomplete="off"></label>
        <div class="gmf-rw-filter"><label for="gmf-rd-status">Status</label><select id="gmf-rd-status" name="rs"><?= $statusOptions($redemptionStatuses, $rf['status']) ?></select></div>
        <div class="gmf-rw-filter"><label for="gmf-rd-type">Reward type</label><select id="gmf-rd-type" name="rt"><?= $typeOptions($rf['type']) ?></select></div>
        <div class="gmf-rw-filter"><label for="gmf-rd-from">From</label><input type="date" id="gmf-rd-from" name="rf" value="<?= gmf_e($rf['from']) ?>"></div>
        <div class="gmf-rw-filter"><label for="gmf-rd-to">To</label><input type="date" id="gmf-rd-to" name="rto" value="<?= gmf_e($rf['to']) ?>"></div>
        <input type="hidden" name="rn" value="<?= (int)$rn ?>"><button type="submit" class="gmf-sr-only">Apply filters</button>
    </form>
    <?php if ($rTotal === 0): ?>
        <div class="gmf-rw-empty"><i data-lucide="package-check" aria-hidden="true"></i><div><strong><?= $rAny ? 'No redemptions match these filters' : 'No redemption requests yet' ?></strong><span><?= $rAny ? 'Try a different search, status or date range.' : 'Requests appear here when learners redeem rewards.' ?></span></div></div>
    <?php else: ?>
    <div class="gmf-rw-table-wrap">
        <table class="gmf-rw-table gmf-rw-table--stack">
            <thead><tr><th scope="col">Learner</th><th scope="col">Reward</th><th scope="col">Type</th><th scope="col">Points</th><th scope="col" aria-sort="<?= $rNew ? 'descending' : 'ascending' ?>"><?= $sortLink('Requested', 'ro', $rNew, 'rp') ?></th><th scope="col">Status</th><th scope="col">Instructions</th><th scope="col"><span class="gmf-sr-only">Actions</span></th></tr></thead>
            <tbody>
            <?php foreach ($redemptions as $d): $n = $name($d); $course = $d['snap_type'] === 'course'; ?>
                <tr>
                    <td data-label="Learner"><div class="gmf-rw-person"><span class="gmf-rw-avatar" aria-hidden="true"><?= gmf_e($initials($n)) ?></span><span><?= gmf_e($n) ?></span></div></td>
                    <td data-label="Reward"><div class="gmf-rw-reward"><?= $thumb(RewardImageRoute::redemption('adm', (int)$d['id'], $d['snap_image_hash'], $d['snap_image_path'] !== null)) ?><div><strong><?= gmf_e($d['snap_name']) ?></strong><span class="gmf-rw-sub"><?= gmf_e((string)$d['snap_description'] !== '' ? $d['snap_description'] : $typeLabel($d['snap_type'])) ?></span></div></div></td>
                    <td data-label="Type"><?= gmf_e($typeLabel($d['snap_type'])) ?></td>
                    <td data-label="Points"><?= number_format((int)$d['points_cost']) ?><?= $d['refunded_at'] !== null ? '<span class="gmf-rw-sub">released</span>' : '' ?></td>
                    <td data-label="Requested"><?= $when($d['requested_at']) ?></td>
                    <td data-label="Status"><?= $badge((string)$d['status']) ?><?php if ($course && $d['op_status'] === 'failed'): ?><span class="gmf-rw-sub gmf-rw-sub--danger">Enrolment failed</span><?php elseif ($course && $d['op_status'] === 'pending' && (int)$d['op_attempts'] > 0): ?><span class="gmf-rw-sub">Retrying (<?= (int)$d['op_attempts'] ?>/8)</span><?php endif; ?></td>
                    <td data-label="Instructions" class="gmf-rw-instr"><?= gmf_e((string)$d['snap_instructions']) ?: '&mdash;' ?></td>
                    <td data-label="Actions" class="gmf-rw-actions-cell"><?php $kind = 'redemption'; include __DIR__ . '/partials/_redemption-actions.php'; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
    <div class="gmf-rw-footer gmf-rw-footer--split">
        <span><?= gmf_e($count($rPage, $rn, $rTotal)) ?></span>
        <form method="get" action="index.php" class="gmf-rw-perpage" data-gmf-rw-autosubmit><input type="hidden" name="r" value="adm/gamification/redemptions"><input type="hidden" name="tab" value="<?= gmf_e($tab) ?>"><?= $hiddenOthers(['rn', 'rp']) ?>
            <label>Rows per page <select name="rn" aria-label="Rows per page"><?php foreach ([10, 25, 50] as $o): ?><option<?= $o === $rn ? ' selected' : '' ?>><?= $o ?></option><?php endforeach; ?></select></label></form>
        <?= $pager($rPage, $rTotal, $rn, 'rp') ?>
    </div>
</section>

<?php else: ?>
<section class="gmf-card gmf-rw-card" id="gmf-panel-gifts" role="tabpanel" aria-labelledby="gmf-tab-gifts">
    <h3 class="gmf-rw-card__title" id="gmf-gifts-title">Challenge gifts</h3>
    <p class="gmf-rw-lede">Earned by completing a challenge. No points are charged.</p>
    <form method="get" action="index.php" class="gmf-rw-toolbar gmf-rw-toolbar--filters" data-gmf-rw-autosubmit>
        <input type="hidden" name="r" value="adm/gamification/redemptions"><input type="hidden" name="tab" value="<?= gmf_e($tab) ?>"><?= $hiddenOthers(['gq', 'gs', 'gc', 'gf', 'gto', 'gp', 'gn']) ?>
        <label class="gmf-search-field gmf-rw-search"><i data-lucide="search" aria-hidden="true"></i><input type="search" name="gq" value="<?= gmf_e($gf['q']) ?>" placeholder="Search learner, challenge or reward..." aria-label="Search challenge gifts" autocomplete="off"></label>
        <div class="gmf-rw-filter"><label for="gmf-gf-status">Status</label><select id="gmf-gf-status" name="gs"><?= $statusOptions($giftStatuses, $gf['status']) ?></select></div>
        <div class="gmf-rw-filter"><label for="gmf-gf-challenge">Challenge</label><select id="gmf-gf-challenge" name="gc"><option value="">All challenges</option><?php foreach ($giftChallenges as $c): ?><option value="<?= (int)$c['id'] ?>"<?= (string)$gf['challenge'] === (string)$c['id'] ? ' selected' : '' ?>><?= gmf_e($c['title']) ?></option><?php endforeach; ?></select></div>
        <div class="gmf-rw-filter"><label for="gmf-gf-from">From</label><input type="date" id="gmf-gf-from" name="gf" value="<?= gmf_e($gf['from']) ?>"></div>
        <div class="gmf-rw-filter"><label for="gmf-gf-to">To</label><input type="date" id="gmf-gf-to" name="gto" value="<?= gmf_e($gf['to']) ?>"></div>
        <input type="hidden" name="gn" value="<?= (int)$gn ?>"><button type="submit" class="gmf-sr-only">Apply filters</button>
    </form>
    <?php if ($gTotal === 0): ?>
        <div class="gmf-rw-empty"><i data-lucide="gift" aria-hidden="true"></i><div><strong><?= $gAny ? 'No gift awards match these filters' : 'No gift awards yet' ?></strong><span><?= $gAny ? 'Try a different search, status or date range.' : 'Awards appear here when learners complete a challenge that offers a gift.' ?></span></div></div>
    <?php else: ?>
    <div class="gmf-rw-table-wrap">
        <table class="gmf-rw-table gmf-rw-table--stack">
            <thead><tr><th scope="col">Learner</th><th scope="col">Challenge</th><th scope="col">Reward</th><th scope="col">Type</th><th scope="col" aria-sort="<?= $gNew ? 'descending' : 'ascending' ?>"><?= $sortLink('Awarded', 'go', $gNew, 'gp') ?></th><th scope="col">Status</th><th scope="col"><span class="gmf-sr-only">Actions</span></th></tr></thead>
            <tbody>
            <?php foreach ($gifts as $d): $n = $name($d); ?>
                <tr>
                    <td data-label="Learner"><div class="gmf-rw-person"><span class="gmf-rw-avatar" aria-hidden="true"><?= gmf_e($initials($n)) ?></span><span><?= gmf_e($n) ?></span></div></td>
                    <td data-label="Challenge"><?= gmf_e((string)$d['snap_challenge_title']) ?><?= $d['winner_rank'] !== null ? '<span class="gmf-rw-sub">Rank ' . (int)$d['winner_rank'] . '</span>' : '' ?></td>
                    <td data-label="Reward"><div class="gmf-rw-reward"><?= $thumb(RewardImageRoute::award('adm', (int)$d['id'], $d['snap_image_hash'], $d['snap_image_path'] !== null)) ?><div><strong><?= gmf_e($d['snap_name']) ?></strong><span class="gmf-rw-sub"><?= gmf_e((string)$d['snap_description']) ?></span></div></div></td>
                    <td data-label="Type"><?= gmf_e($typeLabel($d['snap_type'])) ?></td>
                    <td data-label="Awarded"><?= $when($d['qualified_at']) ?></td>
                    <td data-label="Status"><?= $badge((string)$d['status']) ?></td>
                    <td data-label="Actions" class="gmf-rw-actions-cell"><?php $kind = 'gift'; include __DIR__ . '/partials/_redemption-actions.php'; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
    <div class="gmf-rw-footer gmf-rw-footer--split">
        <span><?= gmf_e($count($gPage, $gn, $gTotal)) ?></span>
        <form method="get" action="index.php" class="gmf-rw-perpage" data-gmf-rw-autosubmit><input type="hidden" name="r" value="adm/gamification/redemptions"><input type="hidden" name="tab" value="<?= gmf_e($tab) ?>"><?= $hiddenOthers(['gn', 'gp']) ?>
            <label>Rows per page <select name="gn" aria-label="Rows per page"><?php foreach ([10, 25, 50] as $o): ?><option<?= $o === $gn ? ' selected' : '' ?>><?= $o ?></option><?php endforeach; ?></select></label></form>
        <?= $pager($gPage, $gTotal, $gn, 'gp') ?>
    </div>
</section>
<?php endif; ?>
</div>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
