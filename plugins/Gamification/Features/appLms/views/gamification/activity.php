<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
// Learner Activity: a filter toolbar (event-type filters + search) above
// one history card of events, newest first, with "Load more activity".
// Filtering, search and paging happen server side in
// ActivityService::page() (M8a: the learner's own persisted gamification
// activity, in the database); every control is a link or a GET
// form (r=lms/gamification/activity&filter=&q=&limit=), so each view is a
// URL. initActivity (gamification-learner.js) turns "Load more" into an
// in-place append of the next rows.
$gmfTitle = 'Activity';
$gmfSubtitle = 'Your full ' . \Plugin\Gamification\Services\TerminologyService::current()->xpPlural() . ' and reward history.';
include __DIR__ . '/partials/_page-open.php';

$url = static function (array $change = []) use ($filter, $search): string {
    $query = array_merge(['filter' => $filter, 'q' => $search], $change);
    $query = array_filter($query, static fn($v, $k) => !($k === 'filter' && $v === 'all') && $v !== '' && $v !== null, ARRAY_FILTER_USE_BOTH);
    return gmf_query_url('lms/gamification/activity', $query);
};
$filtered = $filter !== 'all' || $search !== '';
?>
<div class="gmf-activity">
    <div class="gmf-act-toolbar">
        <nav class="gmf-act-filters" aria-label="Filter activity">
            <?php foreach ($filters as $key => $label): ?>
                <a href="<?= gmf_e($url(['filter' => $key])) ?>" class="gmf-act-filter<?= $key === $filter ? ' is-active' : '' ?>"<?= $key === $filter ? ' aria-current="page"' : '' ?>>
                    <?= gmf_e($label) ?><?php if ($key === 'all'): ?> <span class="gmf-act-filter__count" aria-label="<?= (int)$allTotal ?> activities"><?= number_format($allTotal) ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <form class="gmf-act-search" method="get" action="index.php" role="search">
            <input type="hidden" name="r" value="lms/gamification/activity">
            <?php if ($filter !== 'all'): ?><input type="hidden" name="filter" value="<?= gmf_e($filter) ?>"><?php endif; ?>
            <label class="gmf-search-field gmf-act-search__field">
                <i data-lucide="search" aria-hidden="true"></i>
                <input type="search" name="q" value="<?= gmf_e($search) ?>" placeholder="Search activity&hellip;" aria-label="Search activity" autocomplete="off" maxlength="100">
            </label>
            <button type="submit" class="gmf-sr-only">Search</button>
        </form>
    </div>

    <section class="gmf-card gmf-act-card" aria-label="Activity history">
        <?php if ($rows): ?>
            <ol class="gmf-act-list" data-gmf-activity-list>
                <?php foreach ($rows as $r): ?>
                    <li class="gmf-act-row" id="gmf-activity-<?= gmf_e($r['id']) ?>" data-gmf-activity-row>
                        <span class="gmf-act-row__icon gmf-pastel-<?= gmf_e($r['tone']) ?>" aria-hidden="true"><i data-lucide="<?= gmf_e($r['icon']) ?>"></i></span>
                        <div class="gmf-act-row__text">
                            <div class="gmf-act-row__title"><?= gmf_e($r['title']) ?></div>
                            <div class="gmf-act-row__desc"><?= gmf_e($r['detail']) ?></div>
                        </div>
                        <div class="gmf-act-row__xp"><?php if ($r['xp_label']): ?><span class="gmf-xp-pill <?= $r['xp_negative'] ? 'gmf-xp-pill--negative' : 'gmf-xp-pill--earned' ?>"><?= gmf_e($r['xp_label']) ?></span><?php endif; ?></div>
                        <time class="gmf-act-row__when" datetime="<?= gmf_e($r['iso']) ?>"><span><?= gmf_e($r['date_label']) ?></span><span class="gmf-act-row__sep" aria-hidden="true">&middot;</span><span><?= gmf_e($r['time_label']) ?></span></time>
                    </li>
                <?php endforeach; ?>
            </ol>
            <?php if ($nextLimit): ?>
                <div class="gmf-act-more">
                    <a class="gmf-btn gmf-btn--outline" href="<?= gmf_e($url(['limit' => $nextLimit]) . '#gmf-activity-' . rawurlencode(end($rows)['id'])) ?>" data-gmf-activity-more data-limit="<?= (int)$nextLimit ?>">
                        <i data-lucide="chevron-down" aria-hidden="true"></i> Load more activity
                    </a>
                </div>
            <?php endif; ?>
            <p class="gmf-sr-only" aria-live="polite" data-gmf-activity-status>Showing <?= count($rows) ?> of <?= (int)$total ?> activities</p>
        <?php elseif ($filtered): ?>
            <?php gmf_empty_state('search-x', 'No matching activity', 'Try another filter or search term.', '<a class="gmf-btn gmf-btn--outline gmf-btn--sm gmf-act-reset" href="index.php?r=lms/gamification/activity">Show all activity</a>'); ?>
        <?php else: ?>
            <?php gmf_empty_state('history', 'No activity yet', 'Your ' . \Plugin\Gamification\Services\TerminologyService::current()->xpPlural() . ', badges, achievements and challenge activity will appear here as you participate in learning.'); ?>
        <?php endif; ?>
    </section>
</div>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
