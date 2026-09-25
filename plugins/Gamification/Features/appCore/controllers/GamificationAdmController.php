<?php

defined('IN_FORMA') or exit('Direct access is forbidden.');

use Plugin\Gamification\Support\GamificationMockData;

class GamificationAdmController extends AdmController
{
    public $name = 'gamification';

    public function init()
    {
        $this->requirePermission('view');
        $base = \FormaLms\lib\Get::rel_path('base') . '/plugins/Gamification/assets/';
        $dir = _plugins_ . '/Gamification/assets/';
        Util::get_css($base . 'css/gamification.css?v=' . (int)@filemtime($dir . 'css/gamification.css'), true, true);
        Util::get_js($base . 'js/gamification-core.js?v=' . (int)@filemtime($dir . 'js/gamification-core.js'), true, true, 'text/javascript', 'defer');
        Util::get_js($base . 'js/gamification-admin.js?v=' . (int)@filemtime($dir . 'js/gamification-admin.js'), true, true, 'text/javascript', 'defer');
    }

    /**
     * Loads the shared Lucide icon picker (registry + component) for a page
     * that renders gmf_icon_field() fields; the view must also be rendered
     * with 'gmfIconPicker' => true so _page-close.php outputs the modal.
     * Only pages with icon fields pay for the ~150 KB icon registry.
     */
    private function useIconPicker(): void
    {
        $base = \FormaLms\lib\Get::rel_path('base') . '/plugins/Gamification/assets/';
        $dir = _plugins_ . '/Gamification/assets/';
        foreach (['js/gamification-icon-registry.js', 'js/gamification-icon-picker.js'] as $file) {
            Util::get_js($base . $file . '?v=' . (int)@filemtime($dir . $file), true, true, 'text/javascript', 'defer');
        }
    }

    public function viewPath()
    {
        return _plugins_ . '/Gamification/Features/appCore/views';
    }

    public function overview()
    {
        $base = \FormaLms\lib\Get::rel_path('base') . '/plugins/Gamification/assets/';
        $dir = _plugins_ . '/Gamification/assets/';
        // Chart.js is only needed on this one screen, so it's loaded here
        // rather than in init() - it never reaches the other 13 admin
        // pages or any non-Gamification LMS page.
        Util::get_js($base . 'vendor/chart.umd.min.js?v=' . (int)@filemtime($dir . 'vendor/chart.umd.min.js'), true, true, 'text/javascript', 'defer');
        Util::get_js($base . 'js/gamification-charts.js?v=' . (int)@filemtime($dir . 'js/gamification-charts.js'), true, true, 'text/javascript', 'defer');

        $this->render('overview', [
            'active' => 'overview',
            'kpis' => GamificationMockData::overviewKpis(),
            'periods' => GamificationMockData::overviewPeriods(),
            'xpChartData' => GamificationMockData::overviewXpChartData(),
            'analytics' => GamificationMockData::analytics(),
            'mostEarnedBadges' => GamificationMockData::overviewMostEarnedBadges(),
            'recentActivity' => GamificationMockData::overviewRecentActivity(),
            'leaderboard' => array_slice(GamificationMockData::leaderboard(), 0, 5),
        ]);
    }

    public function rules()
    {
        $this->render('rules', ['gmfTitle' => 'Reward rules', 'gmfSubtitle' => 'Award points and badges when LMS events occur — no code required.', 'active' => 'rules', 'rules' => GamificationMockData::rules(), 'frequencyPolicies' => GamificationMockData::ruleFrequencyPolicies(), 'ruleBuilder' => GamificationMockData::ruleBuilderDefinition()]);
    }

    /**
     * Legacy route. The standalone XP & Points page was removed: point
     * terminology now lives in Settings -> General, and manual XP
     * adjustments are made per learner from Learners. Kept only so old
     * links/bookmarks land on Settings instead of an error.
     */
    public function xppoints()
    {
        Util::jump_to('index.php?r=adm/gamification/settings');
    }

    public function levels()
    {
        $this->useIconPicker();
        $this->render('levels', ['gmfTitle' => 'Levels', 'gmfSubtitle' => 'Define the level ladder learners climb through.', 'active' => 'levels', 'gmfIconPicker' => true, 'levels' => GamificationMockData::levels(), 'levelSummary' => GamificationMockData::levelSummary(), 'levelsPerPage' => 10, 'levelDescriptionMax' => GamificationMockData::LEVEL_DESCRIPTION_MAX]);
    }

    public function badges()
    {
        $this->useIconPicker();
        $this->render('badges', ['gmfTitle' => 'Badges', 'gmfSubtitle' => 'Manage the badge catalog.', 'active' => 'badges', 'gmfIconPicker' => true, 'badges' => GamificationMockData::badgeCatalog(), 'badgeSummary' => GamificationMockData::badgeSummary(), 'badgesPerPage' => 8, 'badgeCategories' => GamificationMockData::badgeCategories(), 'badgeRarities' => GamificationMockData::badgeRarities(), 'badgeCriteriaOptions' => GamificationMockData::badgeCriteriaOptions(), 'badgeDescriptionMax' => GamificationMockData::BADGE_DESCRIPTION_MAX, 'pointLabel' => GamificationMockData::terminology()['plural']]);
    }

    public function achievements()
    {
        $this->useIconPicker();
        $this->render('achievements', ['gmfTitle' => 'Achievements', 'gmfSubtitle' => 'Manage progress-based achievements.', 'active' => 'achievements', 'achievements' => GamificationMockData::achievementCatalog(), 'achievementSummary' => GamificationMockData::achievementSummary(), 'achievementsPerPage' => 6, 'badgesByName' => GamificationMockData::badgeCatalogByName(), 'badges' => GamificationMockData::badgeCatalog(), 'gmfIconPicker' => true, 'progressTypes' => GamificationMockData::achievementProgressTypes(), 'scopeOptions' => GamificationMockData::achievementScopeOptions(), 'courses' => GamificationMockData::courseOptions(), 'badgeCategories' => GamificationMockData::badgeCategories(), 'levels' => GamificationMockData::levels(), 'pointLabel' => GamificationMockData::terminology()['plural'], 'achievementDescriptionMax' => GamificationMockData::ACHIEVEMENT_DESCRIPTION_MAX]);
    }

    public function challenges()
    {
        $this->useIconPicker();
        $this->render('challenges', ['gmfTitle' => 'Challenges', 'gmfSubtitle' => 'Individual, time-boxed challenges — no team challenges.', 'active' => 'challenges', 'gmfIconPicker' => true, 'challenges' => GamificationMockData::challengeCatalog(), 'challengeSummary' => GamificationMockData::challengeSummary(), 'challengeTypes' => GamificationMockData::challengeTypes(), 'challengeStatuses' => GamificationMockData::challengeStatuses(), 'challengesPerPage' => 6, 'participantPool' => GamificationMockData::learners(), 'challengeBuilder' => GamificationMockData::challengeBuilderDefinition()]);
    }

    public function leaderboards()
    {
        $this->render('leaderboards', ['gmfTitle' => 'Leaderboards', 'gmfSubtitle' => 'Configure ranking behaviour and preview current standings.', 'active' => 'leaderboards', 'standings' => GamificationMockData::leaderboardStandings(), 'departments' => GamificationMockData::leaderboardDepartments(), 'config' => GamificationMockData::leaderboardConfig(), 'standingsPerPage' => 10]);
    }

    public function polls()
    {
        $this->render('polls', ['gmfTitle' => 'Polls', 'gmfSubtitle' => 'Create and monitor gamification polls. Lightweight questions that reward participation.', 'active' => 'polls', 'polls' => GamificationMockData::pollCatalog(), 'pollStatuses' => GamificationMockData::pollStatuses(), 'pollFilters' => GamificationMockData::pollFilters(), 'today' => date('Y-m-d')]);
    }

    public function quizzes()
    {
        $this->render('quizzes', ['gmfTitle' => 'Gamification Quizzes', 'gmfSubtitle' => 'Lightweight gamification quizzes — separate from the LMS\'s formal Test/Assessment module.', 'active' => 'quizzes', 'quizzes' => GamificationMockData::quizCatalog(), 'quizSummary' => GamificationMockData::quizSummary(), 'quizStatuses' => GamificationMockData::quizStatuses(), 'quizFilters' => GamificationMockData::quizFilters(), 'quizzesPerPage' => 6, 'today' => date('Y-m-d')]);
    }

    public function learners()
    {
        // ?id= preselects a learner (default: the reference learner, Priya
        // Natarajan); the page then switches learners client-side.
        $directory = GamificationMockData::learnerDirectory();
        $selectedId = max(0, (int)\FormaLms\lib\Get::req('id', DOTY_INT, 0));
        if (!in_array($selectedId, array_column($directory, 'id'), true)) {
            $selectedId = (int)(array_values(array_filter($directory, static fn($l) => $l['name'] === 'Priya Natarajan'))[0]['id'] ?? $directory[0]['id']);
        }
        $this->render('learners', [
            'gmfTitle' => 'Learners', 'gmfSubtitle' => 'Inspect and manually adjust an individual learner\'s gamification profile.', 'active' => 'learners',
            'learners' => $directory, 'selectedId' => $selectedId,
            'profiles' => GamificationMockData::learnerProfiles(),
            'learnerSummary' => GamificationMockData::learnerSummary(),
            'learnerTotal' => GamificationMockData::LEARNER_TOTAL,
            'levels' => GamificationMockData::levels(),
            'badgeOptions' => array_column(GamificationMockData::badgeCatalog(), 'name'),
            'achievementOptions' => array_column(GamificationMockData::achievements(), 'name'),
            'learnersPerPage' => 10,
        ]);
    }

    public function activity()
    {
        $this->render('activity', ['gmfTitle' => 'Activity / Transactions', 'gmfSubtitle' => 'Full auditable XP and reward ledger.', 'active' => 'activity', 'transactions' => GamificationMockData::transactionLedger(), 'transactionsPerPage' => 8]);
    }

    public function eventlog()
    {
        $this->render('eventlog', ['gmfTitle' => 'Event Log', 'gmfSubtitle' => 'Raw LMS events captured by the Gamification plugin for diagnostics and rule evaluation.', 'active' => 'eventlog', 'events' => GamificationMockData::eventLog(), 'eventsPerPage' => 8]);
    }

    public function settings()
    {
        $this->render('settings', ['gmfTitle' => 'Settings', 'gmfSubtitle' => 'Configure terminology, modules, notifications and privacy.', 'active' => 'settings', 'settings' => GamificationMockData::settingsDefaults()]);
    }

    private function requirePermission(string $token): void
    {
        if (!checkPerm($token, true, 'gamification', 'framework')) {
            http_response_code(403);
            exit('Access denied.');
        }
    }
}
