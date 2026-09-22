<?php

defined('IN_FORMA') or exit('Direct access is forbidden.');

/*
 * Dashboard integration (Phase 2, §13 of the planning document).
 *
 * Investigation findings: the LMS has a modern, per-user configurable
 * dashboard block system (DashboardsettingsAdmController, the
 * `dashboard_layouts` table, appCore/views/dashboardsettings/*.html.twig)
 * but its set of block types could not be confirmed plugin-extensible
 * without a core code change inside this phase's inspection budget, and
 * the actual learner dashboard content template
 * (appLms/views/home/home-content.html.twig) has no plugin injection
 * point of its own. Per the "no shared core file changes without
 * approval" rule, this phase does NOT modify either of those core files.
 *
 * Instead this reuses the same unconditional, already-proven,
 * plugin-only mechanism KnowledgeAssistant and aichatbot already use in
 * production: `Events::trigger('core.ai.widget')`, fired on every LMS
 * page from appLms/index.php. The listener below only renders on the
 * learner homepage (empty `r` request param) so the result behaves like
 * a dashboard card rather than a floating global widget, and a small
 * JS progressive enhancement (see gamification-core.js) tries to move
 * the card into the dashboard's own content grid, falling back to a
 * fixed-position card if that container is not found. This choice is
 * revisited in a later phase once the native dashboard-block system's
 * extensibility is confirmed with the core team.
 */
Events::listen('core.ai.widget', function ($event) {
    if (!defined('LMS') || LMS !== true) {
        return;
    }

    $route = \FormaLms\lib\Get::req('r', DOTY_MIXED, '');
    if ($route !== '') {
        return;
    }

    if (\FormaLms\lib\Get::sett('Enable_Gamification', 'on') !== 'on') {
        return;
    }

    $user = \FormaLms\lib\FormaUser::getCurrentUser();
    if (!$user->isLoggedIn() || $user->isAnonymous() || !checkPerm('view', true, 'gamification')) {
        return;
    }

    require_once __DIR__ . '/src/Support/GamificationMockData.php';

    $learner = \Plugin\Gamification\Support\GamificationMockData::currentLearner();
    $level = $learner['level'];
    $next = \Plugin\Gamification\Support\GamificationMockData::nextLevel($level);
    $progress = $next ? max(0, min(100, (int)round((($learner['xp'] - $level['min_xp']) / max(1, ($next['min_xp'] - $level['min_xp']))) * 100))) : 100;
    $badges = array_slice(\Plugin\Gamification\Support\GamificationMockData::learnerBadges(), 0, 3);
    $badges = array_values(array_filter($badges, static fn($b) => $b['earned']));

    $escape = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $basePath = \FormaLms\lib\Get::rel_path('base');

    echo '<link rel="stylesheet" href="' . $escape($basePath) . '/plugins/Gamification/assets/css/gamification.css?v=' . (int)@filemtime(__DIR__ . '/assets/css/gamification.css') . '">';
    echo '<div id="gmf-dashboard-widget-root" hidden>';
    echo '<div class="gmf-dash-widget" role="complementary" aria-label="LMS Gamification summary">';
    echo '<div class="gmf-dash-widget__head"><i data-lucide="trophy" aria-hidden="true"></i><strong>LMS Gamification</strong></div>';
    echo '<div class="gmf-dash-widget__level"><span>Level ' . (int)$level['number'] . ' — ' . $escape($level['name']) . '</span><b>' . $escape(\Plugin\Gamification\Support\GamificationMockData::formatXp($learner['xp'])) . '</b></div>';
    echo '<div class="gmf-progress gmf-progress--sm"><div class="gmf-progress__bar" style="width:' . (int)$progress . '%"></div></div>';
    echo '<div class="gmf-dash-widget__stats">';
    echo '<div><i data-lucide="flame" aria-hidden="true"></i><span>' . (int)$learner['streak'] . ' day streak</span></div>';
    echo '<div><i data-lucide="bar-chart-2" aria-hidden="true"></i><span>Rank #' . (int)$learner['rank'] . '</span></div>';
    echo '</div>';
    if ($badges) {
        echo '<div class="gmf-dash-widget__badges">';
        foreach ($badges as $badge) {
            echo '<span class="gmf-dash-widget__badge" title="' . $escape($badge['name']) . '"><i data-lucide="' . $escape($badge['icon']) . '" aria-hidden="true"></i></span>';
        }
        echo '</div>';
    }
    echo '<a class="gmf-btn gmf-btn--block" href="index.php?r=lms/gamification/hub">View Gamification</a>';
    echo '</div></div>';
});
