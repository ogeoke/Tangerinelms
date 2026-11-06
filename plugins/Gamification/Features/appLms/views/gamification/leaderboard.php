<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
// Learner Leaderboard: a period / scope / search toolbar and one ranked
// table card with server-side paging. Filtering, ranking, the search and
// the page slice all happen in the database (LeaderboardService, M7);
// every control is a plain link or GET form, so each view is a URL
// (r=lms/gamification/leaderboard&period=&q=&page=).
// Streaks (S4): the learner's effective current streak today, display only
// (ranking stays XP-based); no streak column or text while the Streaks
// module is off.
$gmfTitle = 'Leaderboard';
$gmfSubtitle = 'See how you rank against other learners.';
include __DIR__ . '/partials/_page-open.php';

$params = ['period' => $period, 'scope' => $scope, 'q' => $search];
$defaults = ['period' => $defaultPeriod, 'scope' => 'global', 'q' => '', 'page' => 1];
$url = static function (array $change = []) use ($params, $defaults): string {
    $query = array_filter(array_merge($params, $change), static fn($v, $k) => $v !== $defaults[$k], ARRAY_FILTER_USE_BOTH);
    return gmf_query_url('lms/gamification/leaderboard', $query);
};
$columns = ($showDepartment ? 7 : 6) - ($showStreaks ? 0 : 1);

$row = static function (array $r) use ($showDepartment, $showStreaks): void { ?>
    <tr class="<?= $r['is_you'] ? 'is-you' : '' ?>"<?= $r['is_you'] ? ' aria-current="true"' : '' ?>>
        <td class="gmf-lbl-table__rank"><span class="gmf-rank gmf-rank--<?= $r['rank'] <= 3 ? (int)$r['rank'] : 'plain' ?>"><?= (int)$r['rank'] ?></span></td>
        <td>
            <div class="gmf-lbl-learner">
                <?php if ($r['avatar']): ?>
                    <img class="gmf-avatar" src="<?= gmf_e($r['avatar']) ?>" alt="">
                <?php else: ?>
                    <span class="gmf-avatar" aria-hidden="true"><?= gmf_e($r['initials']) ?></span>
                <?php endif; ?>
                <div class="gmf-lbl-learner__text">
                    <span class="gmf-lbl-learner__name"><strong><?= gmf_e($r['name']) ?></strong><?php if ($r['is_you']): ?> <span class="gmf-lbl-you">&middot; You</span><?php endif; ?></span>
                    <span class="gmf-lbl-learner__meta">
                        <?php if ($showDepartment && $r['department'] !== ''): ?><span class="gmf-lbl-learner__dept"><?= gmf_e($r['department']) ?></span><?php endif; ?>
                        <span class="gmf-lbl-learner__stats">Level <?= (int)$r['level'] ?> &middot; <?= (int)$r['badges'] ?> <?= $r['badges'] === 1 ? 'badge' : 'badges' ?><?php if ($showStreaks): ?> &middot; <?= $r['streak'] ? (int)$r['streak'] . '-day streak' : 'No streak' ?><?php endif; ?></span>
                    </span>
                </div>
            </div>
        </td>
        <?php if ($showDepartment): ?><td class="gmf-lbl-col-dept"><?= gmf_e($r['department']) ?></td><?php endif; ?>
        <td class="gmf-lbl-col-level">Level <?= (int)$r['level'] ?></td>
        <td class="gmf-lbl-table__xp"><span class="gmf-xp-pill"><?= gmf_e($r['xp_label']) ?></span></td>
        <td class="gmf-lbl-col-badges"><span class="gmf-lbl-stat"><i data-lucide="award" aria-hidden="true"></i><?= (int)$r['badges'] ?><span class="gmf-sr-only"> badges</span></span></td>
        <?php if ($showStreaks): ?><td class="gmf-lbl-col-streak"><span class="gmf-lbl-stat gmf-lbl-stat--streak<?= $r['streak'] ? '' : ' is-zero' ?>"><i data-lucide="flame" aria-hidden="true"></i><?= gmf_e($r['streak_label']) ?><span class="gmf-sr-only"> current streak</span></span></td><?php endif; ?>
    </tr>
<?php };
?>
<div class="gmf-lbl">
    <div class="gmf-lbl-toolbar">
        <nav class="gmf-segmented" aria-label="Leaderboard period">
            <?php foreach ($periods as $key => $label): ?>
                <a href="<?= gmf_e($url(['period' => $key])) ?>" class="gmf-segmented__item<?= $key === $period ? ' is-active' : '' ?>"<?= $key === $period ? ' aria-current="page"' : '' ?>><?= gmf_e($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <form class="gmf-lbl-toolbar__form" method="get" action="index.php" role="search" data-gmf-lb-form>
            <input type="hidden" name="r" value="lms/gamification/leaderboard">
            <?php if ($period !== $defaultPeriod): ?><input type="hidden" name="period" value="<?= gmf_e($period) ?>"><?php endif; ?>
            <?php if (count($scopes) > 1): ?>
                <label class="gmf-sr-only" for="gmf-lb-scope">Leaderboard scope</label>
                <select id="gmf-lb-scope" name="scope" class="gmf-manage-card__filter gmf-lbl-scope" data-gmf-lb-autosubmit>
                    <?php foreach ($scopes as $key => $label): ?><option value="<?= gmf_e($key) ?>"<?= $key === $scope ? ' selected' : '' ?>><?= gmf_e($label) ?></option><?php endforeach; ?>
                </select>
            <?php endif; ?>
            <label class="gmf-search-field gmf-lbl-search">
                <i data-lucide="search" aria-hidden="true"></i>
                <input type="search" name="q" value="<?= gmf_e($search) ?>" placeholder="Search learners&hellip;" aria-label="Search learners" autocomplete="off" maxlength="100">
            </label>
            <button type="submit" class="gmf-sr-only">Apply</button>
        </form>
    </div>

    <section class="gmf-card gmf-lbl-card" aria-label="Leaderboard standings">
        <div class="gmf-lbl-scroll">
            <table class="gmf-lbl-table<?= $showDepartment ? '' : ' is-hide-department' ?>">
                <thead>
                <tr>
                    <th scope="col" class="gmf-lbl-table__rank">Rank</th>
                    <th scope="col">Learner</th>
                    <?php if ($showDepartment): ?><th scope="col" class="gmf-lbl-col-dept">Department</th><?php endif; ?>
                    <th scope="col" class="gmf-lbl-col-level">Level</th>
                    <th scope="col" class="gmf-lbl-table__xp"><?= gmf_e(\Plugin\Gamification\Support\GamificationMockData::terminology()['plural']) ?></th>
                    <th scope="col" class="gmf-lbl-col-badges">Badges</th>
                    <?php if ($showStreaks): ?><th scope="col" class="gmf-lbl-col-streak">Streak</th><?php endif; ?>
                </tr>
                </thead>
                <tbody>
                <?php if ($rows): ?>
                    <?php foreach ($rows as $r) {
                        $row($r);
                    } ?>
                    <?php if ($pinned): ?>
                        <tr class="gmf-lbl-gap" aria-hidden="true"><td colspan="<?= $columns ?>">&hellip;</td></tr>
                        <?php $row($pinned); ?>
                    <?php endif; ?>
                <?php else: ?>
                    <tr class="gmf-lbl-empty-row">
                        <td colspan="<?= $columns ?>">
                            <?php if ($visibility === 'none'): ?>
                                <?php gmf_empty_state('eye-off', 'Leaderboard not available', 'Standings are not shown to learners.'); ?>
                            <?php elseif ($search !== ''): ?>
                                <?php gmf_empty_state('search-x', 'No learners match "' . $search . '"', 'Try a different name.', '<a class="gmf-btn gmf-btn--outline gmf-btn--sm" href="' . gmf_e($url(['q' => ''])) . '">Clear search</a>'); ?>
                            <?php else: ?>
                                <?php gmf_empty_state('trophy', 'No rankings yet', 'Standings appear here once learners start earning ' . \Plugin\Gamification\Support\GamificationMockData::terminology()['plural'] . '.'); ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="gmf-lbl-footer">
            <span class="gmf-table-footer__count"><?= $total ? 'Showing ' . number_format($from) . '&ndash;' . number_format($to) . ' of ' . number_format($total) . ($total === 1 ? ' learner' : ' learners') : 'No learners to show' ?></span>
            <?php if ($pages > 1):
                $window = array_unique(array_filter([1, $page - 1, $page, $page + 1, $pages], static fn($p) => $p >= 1 && $p <= $pages));
                sort($window); ?>
                <nav class="gmf-pagination gmf-pagination--compact" aria-label="Leaderboard pages">
                    <?php if ($page > 1): ?><a href="<?= gmf_e($url(['page' => $page - 1])) ?>" aria-label="Previous page"><i data-lucide="arrow-left" aria-hidden="true"></i></a><?php else: ?><span class="is-disabled" aria-hidden="true"><i data-lucide="arrow-left"></i></span><?php endif; ?>
                    <?php $prev = 0; foreach ($window as $p): ?>
                        <?php if ($p - $prev > 1): ?><span class="gmf-pagination__gap" aria-hidden="true">&hellip;</span><?php endif; ?>
                        <a href="<?= gmf_e($url(['page' => $p])) ?>" class="<?= $p === $page ? 'is-active' : '' ?>"<?= $p === $page ? ' aria-current="page"' : '' ?> aria-label="Page <?= $p ?>"><?= $p ?></a>
                    <?php $prev = $p; endforeach; ?>
                    <?php if ($page < $pages): ?><a href="<?= gmf_e($url(['page' => $page + 1])) ?>" aria-label="Next page"><i data-lucide="arrow-right" aria-hidden="true"></i></a><?php else: ?><span class="is-disabled" aria-hidden="true"><i data-lucide="arrow-right"></i></span><?php endif; ?>
                </nav>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
