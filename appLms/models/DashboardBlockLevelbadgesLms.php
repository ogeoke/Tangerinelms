<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Class DashboardBlockLevelbadgesLms.
 *
 * "My level and badges": the learner's level with the progress to the next one, the rank, and the badges the learner has earned (only earned ones, newest first).
 * The figures come from the Gamification plugin through its own services (the same ones as its Hub page); the block shows nothing when the plugin is not active, not ready
 * or switched off, so it can be offered in the Dashboard settings on every site.
 */
class DashboardBlockLevelbadgesLms extends DashboardBlockLms
{
    public const DEFAULT_MAX_BADGES = 4;

    public function parseConfig($jsonConfig)
    {
        $this->parseBaseConfig($jsonConfig);
    }

    public function getAvailableTypesForBlock()
    {
        return self::ALLOWED_TYPES;
    }

    public function getForm()
    {
        $form = parent::getForm();

        $form[] = DashboardBlockForm::getFormItem($this, 'max_badges_number', DashboardBlockForm::FORM_TYPE_NUMBER, false);

        return $form;
    }

    public function getViewData()
    {
        $data = $this->getCommonViewData();
        $data['level'] = $this->getLevel();

        return $data;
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

    /** Whether the Gamification plugin can answer for the signed-in learner (active, installed, switched on, and the learner may see it). */
    private function gamificationAvailable(): bool
    {
        try {
            $plugins = new PluginManager('Gamification');
            if (!$plugins::is_plugin_active('Gamification')) {
                return false;
            }
            if (!class_exists('\Plugin\Gamification\Services\LearnerCatalogService') || !\Plugin\Gamification\Install\SchemaGuard::readyForLms()) {
                return false;
            }
            if (!checkPerm('view', true, 'gamification', true)) {
                return false;
            }

            return (bool) \Plugin\Gamification\Services\SettingsService::current()->isEnabled();
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function getLevel(): array
    {
        $none = ['available' => false];
        if (!$this->gamificationAvailable()) {
            return $none;
        }

        try {
            $userId = (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
            $max = (int) (($this->data ?? [])['max_badges_number'] ?? self::DEFAULT_MAX_BADGES);
            $max = $max > 0 ? min($max, 12) : self::DEFAULT_MAX_BADGES;

            \Plugin\Gamification\Services\LevelCatalogService::current()->ensureDefaults();
            $catalog = new \Plugin\Gamification\Services\LearnerCatalogService(
                \Plugin\Gamification\Infrastructure\Db::current(),
                \Plugin\Gamification\Services\BadgeCatalogService::current(),
                \Plugin\Gamification\Admin\BadgePresenter::filesBaseUrl()
            );
            $terms = \Plugin\Gamification\Services\TerminologyService::current();
            $progress = $catalog->level($userId);
            $counts = $catalog->counts($userId);
            $badges = $catalog->recentBadges($userId, $max, $terms);

            $toNext = '';
            if (!empty($progress['next'])) {
                $toNext = str_replace(['[xp]', '[level]'], [number_format((int) $progress['remaining']), (string) $progress['next']['name']], Lang::t('_DASHBOARD_XP_TO_NEXT', 'dashboard'));
            } else {
                $toNext = Lang::t('_DASHBOARD_MAX_LEVEL', 'dashboard');
            }

            $rank = '';
            try {
                $board = (new \Plugin\Gamification\Services\LeaderboardService(
                    \Plugin\Gamification\Infrastructure\Db::current(),
                    \Plugin\Gamification\Services\SettingsService::current(),
                    $terms
                ))->hub($userId);
                if (!empty($board['rank'])) {
                    $rank = str_replace(['[rank]', '[total]'], [(string) $board['rank'], (string) ($board['rankedTotal'] ?? '')], Lang::t('_DASHBOARD_RANK', 'dashboard'));
                }
            } catch (\Throwable $e) {
                $rank = '';
            }

            $items = [];
            foreach ($badges as $badge) {
                $items[] = [
                    'name' => (string) $badge['name'],
                    'icon' => (string) ($badge['icon'] ?: 'award'),
                    'tone' => (string) $badge['tone'],
                    'artwork' => (string) ($badge['artwork_url'] ?? ''),
                    'earned' => (string) ($badge['earned_long'] ?? ''),
                ];
            }

            return [
                'available' => true,
                'number' => (int) ($progress['level']['number'] ?? 1),
                'name' => (string) ($progress['level']['name'] ?? ''),
                'xp' => number_format((int) $progress['xp']),
                'percent' => max(0, min(100, (int) $progress['percent'])),
                'toNext' => $toNext,
                'rank' => $rank,
                'badgeCount' => (int) $counts['badges'],
                'badges' => $items,
            ];
        } catch (\Throwable $e) {
            return $none;
        }
    }
}