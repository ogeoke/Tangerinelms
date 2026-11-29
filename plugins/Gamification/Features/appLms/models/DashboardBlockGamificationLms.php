<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _plugins_ . '/Gamification/src/bootstrap.php';
require_once _lms_ . '/models/DashboardBlockLms.php';

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Admin\BadgePresenter;
use Plugin\Gamification\Services\BadgeCatalogService;
use Plugin\Gamification\Services\LeaderboardService;
use Plugin\Gamification\Services\LearnerCatalogService;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\TerminologyService;

/**
 * Learner dashboard block: "My Achievements" (XP, level, badges, progress to the next level) and
 * "Leaderboard Ranking" (the Hub's mini leaderboard). Replaces the TIGA dashboard widget; added to a
 * layout from Admin > Dashboard settings like any core block. All data comes from the plugin's own
 * services, so leaderboard visibility and anonymisation settings apply unchanged.
 */
class DashboardBlockGamificationLms extends DashboardBlockLms
{
    public function __construct($jsonConfig)
    {
        parent::__construct($jsonConfig);
        $this->viewPath = _plugins_ . '/Gamification/Features/appLms/views/dashboard';
        $this->viewFile = 'gamification';
    }

    public function parseConfig($jsonConfig)
    {
        $this->parseBaseConfig($jsonConfig);
    }

    public function getAvailableTypesForBlock()
    {
        return [self::TYPE_4COL, self::TYPE_2COL];
    }

    public function getViewPath()
    {
        return $this->viewPath;
    }

    public function getViewFile()
    {
        return $this->viewFile;
    }

    public function getLink()
    {
        return 'index.php?r=lms/gamification/hub';
    }

    public function getRegisteredActions()
    {
        return [];
    }

    public function getViewData()
    {
        $data = $this->getCommonViewData();
        $data['gamification'] = null;
        try {
            $data['gamification'] = $this->gamification((int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        } catch (\Throwable $e) {
            // The block shows its empty state; the dashboard keeps rendering.
            error_log('[Gamification] dashboard block: ' . $e->getMessage());
        }

        return $data;
    }

    private function gamification(int $userId): array
    {
        $db = Db::current();
        $terms = TerminologyService::current();
        $learner = new LearnerCatalogService($db, BadgeCatalogService::current(), BadgePresenter::filesBaseUrl());
        $progress = $learner->level($userId);
        $board = (new LeaderboardService($db, SettingsService::current(), $terms))->hub($userId);

        return [
            'xp' => $progress['xp'],
            'xpLabel' => $terms->xpPlural(),
            'level' => $progress['level'],
            'next' => $progress['next'],
            'percent' => $progress['percent'],
            'remaining' => $progress['remaining'],
            'remainingLabel' => $terms->formatXp((int) $progress['remaining']),
            'badges' => $learner->counts($userId)['badges'],
            // false: learners may not see standings (leaderboard_visibility / module_leaderboards)
            'leaderboardVisible' => $board['rank'] !== false,
            'leaders' => $board['leaders'],
            'asOf' => date('d/m/Y'),
        ];
    }
}
