<?php

namespace Plugin\Gamification\Integration;

use Plugin\Gamification\Admin\BadgePresenter;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Services\ActivityService;
use Plugin\Gamification\Services\BadgeArtworkStorage;
use Plugin\Gamification\Services\BadgeCatalogService;
use Plugin\Gamification\Services\ChallengeLearnerService;
use Plugin\Gamification\Services\LeaderboardService;
use Plugin\Gamification\Services\LearnerCatalogService;
use Plugin\Gamification\Services\LevelCatalogService;
use Plugin\Gamification\Services\NotificationService;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\StreakService;
use Plugin\Gamification\Services\TerminologyService;
use Plugin\Gamification\Streaks\StreakCalculator;
use Plugin\Gamification\Streaks\StreakPresenter;

/**
 * What the mobile app gets from Gamification: the same figures as the learner screens of the LMS (hub, badges, achievements, challenges, standings,
 * activity, notifications), from the same services, for the signed-in learner only. Every method takes the learner's id from the authenticated request,
 * never from a request value, and returns plain arrays (the API layer, api/lib/api.gamification.php, wraps them). Nothing here writes except joining a
 * challenge (the same rules as the web page) and claiming the learner's own queued notifications.
 *
 * Keys are camelCase; image addresses are absolute so the app can load them as they are.
 */
final class MobileApi
{
    private Db $db;
    private string $siteUrl;
    private SettingsService $settings;
    private TerminologyService $terms;
    private BadgeCatalogService $badgeCatalog;
    private ?string $filesBase;

    /** The services are built on $db (the request's tenant-scoped connection by default; a test passes its own). $filesBase is the web path of the files folder (default: the LMS's). */
    public function __construct(?Db $db = null, string $siteUrl = '', ?BadgeCatalogService $badgeCatalog = null, ?string $filesBase = null)
    {
        $this->filesBase = $filesBase;
        $this->db = $db ?? Db::current();
        $this->siteUrl = rtrim($siteUrl, '/');
        $this->settings = new SettingsService($this->db);
        $this->terms = TerminologyService::fromSettings($this->settings);
        $this->badgeCatalog = $badgeCatalog ?? new BadgeCatalogService($this->db, BadgeArtworkStorage::forTenant($this->db->scope()->tenantId()));
    }

    /** The hub: level, XP, progress, counters, recent badges, rank, streak, challenges and recent activity. */
    public function overview(int $userId): array
    {
        (new LevelCatalogService($this->db))->ensureDefaults();
        $terms = $this->terms;
        $catalog = $this->catalog();
        $progress = $catalog->level($userId);
        $counts = $catalog->counts($userId);
        $board = $this->leaderboards()->hub($userId);
        $settings = $this->settings;

        $streak = null;
        if ($settings->get('module_streaks')) {
            $streaks = new StreakService($this->db);
            $today = StreakCalculator::dayOf(new \DateTimeImmutable('now'), new \DateTimeZone(date_default_timezone_get()));
            $streak = StreakPresenter::hub($streaks->learnerView($userId, $today, $streaks->mask()), (string)$settings->get('streak_qualifying_activity'));
        }
        $cards = ['featured' => null, 'resume' => null];
        try {
            $cards = $this->challenges()->hub($userId) + $cards;
        } catch (\Throwable $e) {
            // challenges must not stop the hub from loading
        }

        return $this->camel([
            'xp' => (int)$progress['xp'],
            'xpLabel' => $terms->formatXp((int)$progress['xp']),
            'terminology' => ['xp' => $terms->xp(), 'xpPlural' => $terms->xpPlural(), 'symbol' => $terms->symbol()],
            'level' => $this->level($progress['level']),
            'nextLevel' => $this->level($progress['next']),
            'levelProgress' => (int)$progress['percent'],
            'xpToNextLevel' => (int)$progress['remaining'],
            'badgeCount' => (int)$counts['badges'],
            'badgesThisMonth' => (int)$counts['badges_this_month'],
            'achievementCount' => (int)$counts['achievements'],
            'achievementsThisMonth' => (int)$counts['achievements_this_month'],
            'recentBadges' => array_map(fn(array $b): array => $this->badge($b), $catalog->recentBadges($userId, 4, $terms)),
            'rank' => is_int($board['rank']) ? $board['rank'] : null,
            'rankVisible' => $board['rank'] !== false,
            'rankedTotal' => (int)$board['rankedTotal'],
            'streak' => $streak,
            'featuredChallenge' => $cards['featured'],
            'resumeChallenge' => $cards['resume'],
            'recentActivity' => (new ActivityService($this->db, $terms))->forLearner($userId, 5),
        ]);
    }

    /** All visible badges, with whether and when the learner earned each. */
    public function badges(int $userId): array
    {
        $gallery = $this->catalog()->badgeGallery($userId, $this->terms);

        return [
            'badges' => array_map(fn(array $b): array => $this->badge($b), $gallery['badges']),
            'counts' => $gallery['counts'],
            'recentDays' => (int)$gallery['recentDays'],
        ];
    }

    public function achievements(int $userId): array
    {
        $rows = $this->catalog()->achievements($userId);

        return [
            'achievements' => array_map(static function (array $a): array {
                return [
                    'id' => (int)$a['id'], 'name' => (string)$a['name'], 'description' => (string)$a['description'], 'icon' => (string)$a['icon'],
                    'target' => (int)$a['target'], 'current' => (int)$a['current'], 'state' => (string)$a['state'], 'tracked' => (bool)$a['tracked'],
                    'xpReward' => (int)$a['xp_reward'], 'unlockedAt' => $a['unlocked_at'],
                ];
            }, $rows),
            'earned' => count(array_filter($rows, static fn(array $a): bool => $a['state'] === 'earned')),
            'total' => count($rows),
        ];
    }

    /** The learner's challenges in three groups: active, upcoming, completed. */
    public function challengeBoard(int $userId): array
    {
        $board = $this->challenges()->board($userId);

        return $this->camel(['active' => $board['sections']['active'], 'upcoming' => $board['sections']['upcoming'], 'completed' => $board['sections']['completed']]);
    }

    /** Join an opt-in challenge for the signed-in learner; returns the learner's card. Throws CatalogException (404, 409) like the web page. */
    public function joinChallenge(int $userId, int $challengeId): array
    {
        return $this->camel($this->challenges()->join($challengeId, $userId));
    }

    /** The leaderboard for a period ('' = the tenant's default), with a name search and a page number. */
    public function standings(int $userId, string $period = '', string $search = '', int $page = 1): array
    {
        $result = $this->leaderboards()->standings($userId, ['period' => $period, 'q' => $search, 'page' => $page]);
        $row = static function (?array $r): ?array {
            if ($r === null) {
                return null;
            }

            return [
                'rank' => $r['rank'], 'name' => (string)$r['name'], 'initials' => (string)$r['initials'], 'level' => (int)$r['level'],
                'xp' => (int)$r['xp'], 'xpLabel' => (string)$r['xp_label'], 'badgeCount' => (int)$r['badges'],
                'streak' => $r['streak'], 'streakLabel' => $r['streak_label'], 'isYou' => (bool)$r['is_you'],
            ];
        };

        return [
            'period' => $result['period'], 'periods' => $result['periods'], 'visibility' => $result['visibility'],
            'rows' => array_map($row, $result['rows']), 'you' => $row($result['pinned']),
            'total' => (int)$result['total'], 'page' => (int)$result['page'], 'pages' => (int)$result['pages'],
        ];
    }

    /** The learner's own activity (points, badges, challenges...), filtered, searched and paged by a growing limit. */
    public function activity(int $userId, string $filter = 'all', string $search = '', int $limit = 0): array
    {
        $query = ['filter' => $filter, 'q' => $search];
        if ($limit > 0) {
            $query['limit'] = $limit;
        }
        $page = (new ActivityService($this->db, $this->terms))->page($userId, $query);

        return $this->camel([
            'filters' => $page['filters'], 'filter' => $page['filter'], 'items' => $page['rows'],
            'total' => (int)$page['total'], 'limit' => (int)$page['limit'], 'nextLimit' => $page['nextLimit'],
        ]);
    }

    /** The learner's queued celebrations (new badge, level up, ...). Each call claims what it returns, so an item is delivered once. */
    public function notifications(int $userId, bool $announce = false): array
    {
        $toasts = (new NotificationService($this->db, $this->settings, $this->terms))->deliver($userId, null, $announce);

        return ['notifications' => $this->camel($toasts)];
    }

    // ----------------------------------------------------------------------------------------------------------------

    private function catalog(): LearnerCatalogService
    {
        return new LearnerCatalogService($this->db, $this->badgeCatalog, $this->filesBase ?? BadgePresenter::filesBaseUrl());
    }

    private function leaderboards(): LeaderboardService
    {
        return new LeaderboardService($this->db, $this->settings, $this->terms);
    }

    private function challenges(): ChallengeLearnerService
    {
        return new ChallengeLearnerService($this->db, $this->terms);
    }

    /** snake_case keys of the pass-through structures (streak, challenge cards, activity items, toasts) become camelCase, like the rest. */
    private function camel(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && strpos($key, '_') !== false) {
                $key = lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $key))));
            }
            $out[$key] = is_array($value) ? $this->camel($value) : $value;
        }

        return $out;
    }

    private function level(?array $l): ?array
    {
        return $l === null ? null : ['id' => (int)$l['id'], 'number' => (int)$l['number'], 'name' => (string)$l['name'], 'minXp' => (int)$l['min_xp'], 'icon' => (string)$l['icon'], 'tone' => (string)$l['tone']];
    }

    private function badge(array $b): array
    {
        return [
            'id' => (int)$b['id'], 'name' => (string)$b['name'], 'description' => (string)$b['description'], 'requirement' => (string)$b['requirement'],
            'icon' => (string)$b['icon'], 'tone' => (string)$b['tone'], 'rarity' => (string)$b['rarity'],
            'image' => $this->absolute((string)($b['artwork_url'] ?? '')), 'xpReward' => (int)$b['xp'], 'xpLabel' => (string)$b['xp_label'],
            'earned' => (bool)$b['earned'], 'times' => (int)$b['times'], 'earnedAt' => $b['earned_at'], 'recent' => (bool)$b['recent'],
        ];
    }

    private function absolute(string $url): string
    {
        if ($url === '' || preg_match('#^https?://#i', $url) || $this->siteUrl === '') {
            return $url;
        }

        return $this->siteUrl . '/' . ltrim($url, '/');
    }
}
