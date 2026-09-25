<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
// Shared Gamification admin navigation, included once by _page-open.php for
// every admin page. One item list drives both presentations:
//   - the pill rail (wide/medium screens). All pills show when they fit;
//     when they don't, the rail scrolls horizontally with contextual arrows
//     and edge fades (initAdminNav in gamification-admin.js);
//   - the "Gamification section" selector (mobile), a disclosure listing
//     every section with the current one checked.
// CSS shows exactly one of the two; pills never wrap onto a second row.
$gmfNavItems = [
    'overview' => ['Overview', 'house'],
    'rules' => ['Rules', 'file-text'],
    'levels' => ['Levels', 'chart-no-axes-column-increasing'],
    'badges' => ['Badges', 'award'],
    'achievements' => ['Achievements', 'target'],
    'challenges' => ['Challenges', 'flag'],
    'leaderboards' => ['Leaderboards', 'trophy'],
    'polls' => ['Polls', 'vote'],
    'quizzes' => ['Quizzes', 'circle-help'],
    'learners' => ['Learners', 'users'],
    'activity' => ['Activity / Transactions', 'arrow-left-right'],
    'eventlog' => ['Event Log', 'history'],
    'settings' => ['Settings', 'settings'],
];
$gmfActiveKey = isset($gmfNavItems[$active ?? '']) ? $active : 'overview';
$gmfNavUrl = static function (string $key): string {
    return 'index.php?r=adm/gamification/' . $key;
};
?>
<nav class="gmf-admin-nav" aria-label="Gamification administration" data-gmf-admin-nav>
    <div class="gmf-admin-nav__bar">
        <button type="button" class="gmf-admin-nav__arrow gmf-admin-nav__arrow--left" data-gmf-nav-scroll="-1" aria-label="Scroll navigation left" hidden><i data-lucide="chevron-left" aria-hidden="true"></i></button>
        <div class="gmf-admin-nav__viewport" data-gmf-nav-viewport>
            <ul class="gmf-pillnav">
                <?php foreach ($gmfNavItems as $key => [$label, $icon]): ?>
                    <li><a class="<?= $gmfActiveKey === $key ? 'is-active' : '' ?>" href="<?= gmf_e($gmfNavUrl($key)) ?>"<?= $gmfActiveKey === $key ? ' aria-current="page"' : '' ?>><?= gmf_e($label) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <button type="button" class="gmf-admin-nav__arrow gmf-admin-nav__arrow--right" data-gmf-nav-scroll="1" aria-label="Scroll navigation right" hidden><i data-lucide="chevron-right" aria-hidden="true"></i></button>
    </div>

    <div class="gmf-admin-nav__mobile">
        <span class="gmf-admin-nav__mobile-label" id="gmf-admin-nav-label">Gamification section</span>
        <details class="gmf-admin-nav__select" data-gmf-nav-select>
            <summary aria-labelledby="gmf-admin-nav-label gmf-admin-nav-current">
                <i data-lucide="<?= gmf_e($gmfNavItems[$gmfActiveKey][1]) ?>" aria-hidden="true"></i>
                <span id="gmf-admin-nav-current"><?= gmf_e($gmfNavItems[$gmfActiveKey][0]) ?></span>
                <i data-lucide="chevron-down" class="gmf-admin-nav__caret" aria-hidden="true"></i>
            </summary>
            <ul class="gmf-admin-nav__menu">
                <?php foreach ($gmfNavItems as $key => [$label, $icon]): ?>
                    <li><a class="gmf-admin-nav__option<?= $gmfActiveKey === $key ? ' is-active' : '' ?>" href="<?= gmf_e($gmfNavUrl($key)) ?>"<?= $gmfActiveKey === $key ? ' aria-current="page"' : '' ?>>
                        <i data-lucide="<?= gmf_e($icon) ?>" aria-hidden="true"></i>
                        <span><?= gmf_e($label) ?></span>
                        <?php if ($gmfActiveKey === $key): ?><i data-lucide="check" class="gmf-admin-nav__check" aria-hidden="true"></i><?php endif; ?>
                    </a></li>
                <?php endforeach; ?>
            </ul>
        </details>
    </div>
</nav>
