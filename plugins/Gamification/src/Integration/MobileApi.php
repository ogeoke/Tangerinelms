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
use Plugin\Gamification\Services\LearnerRewardsService;
use Plugin\Gamification\Services\LevelCatalogService;
use Plugin\Gamification\Services\NotificationService;
use Plugin\Gamification\Services\PollResponseService;
use Plugin\Gamification\Services\QuizAttemptService;
use Plugin\Gamification\Services\RedemptionService;
use Plugin\Gamification\Services\RewardImageResponder;
use Plugin\Gamification\Services\RewardImageStorage;
use Plugin\Gamification\Services\RuleCatalogService;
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
    private string $runKey;
    /** @var callable|null what runs after a quiz submission is saved (default: the plugin's own delivery of the events it raised) */
    private $quizDeliver;

    /**
     * The services are built on $db (the request's tenant-scoped connection by default; a test passes its own). $filesBase is the web path of the files folder
     * (default: the LMS's). $runKey is the server-side secret that seals a started quiz run (see quizStart); without one, quizzes cannot be started.
     */
    public function __construct(?Db $db = null, string $siteUrl = '', ?BadgeCatalogService $badgeCatalog = null, ?string $filesBase = null, string $runKey = '', ?callable $quizDeliver = null)
    {
        $this->filesBase = $filesBase;
        $this->runKey = $runKey;
        $this->quizDeliver = $quizDeliver;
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

    // ---- Rewards, polls, quizzes and the guide (the same services as the learner pages) --------------------------

    /** The points catalogue, the balance, the learner's redemptions with their status history, and the gifts won in challenges. */
    public function rewards(int $userId): array
    {
        $service = $this->rewardService();
        $catalogue = $service->catalogue($userId);

        return $this->camel([
            'balance' => $catalogue['balance'],
            'rewards' => array_map(fn(array $r): array => $this->withImage($r), $catalogue['rewards']),
            'summary' => $service->summary($userId),
            'history' => array_map(fn(array $r): array => $this->withImage($r), $service->history($userId)),
            'gifts' => array_map(fn(array $r): array => $this->withImage($r), $service->gifts($userId)),
        ]);
    }

    /**
     * Ask for a reward. $requestId is a UUID the app makes once per tap (the "uuid" of the reward card is one): sending the same request twice is one request.
     *
     * @throws \Plugin\Gamification\Catalog\CatalogException 404 / 409 (not enough points, out of stock, not eligible...) / 422
     */
    public function redeemReward(int $userId, int $rewardId, string $requestId, ?string $note = null): array
    {
        $result = (new RedemptionService($this->db))->submit($userId, $rewardId, $requestId, $note);

        return $this->camel(['created' => (bool)$result['created'], 'redemption' => $this->redemptionOf($userId, (int)$result['redemption']['id'])]);
    }

    /** Cancel the learner's own pending request; the points are released. */
    public function cancelRedemption(int $userId, int $redemptionId): array
    {
        (new RedemptionService($this->db))->cancelOwn($userId, $redemptionId);

        return $this->camel(['redemption' => $this->redemptionOf($userId, $redemptionId)]);
    }

    /** "How it works": points, badges, levels and rewards from the site's own configuration. */
    public function guide(int $userId): array
    {
        return $this->camel($this->rewardService()->guide($userId, $this->catalog(), $this->badgeCatalog, new RuleCatalogService($this->db)));
    }

    public function polls(int $userId): array
    {
        return $this->camel($this->pollService()->board($userId));
    }

    /**
     * Vote in a poll: $answer has "options" (the chosen option ids, for choice polls) or "rating" (rating polls). One response per learner; answering again
     * leaves the first one standing ("already").
     *
     * @throws \Plugin\Gamification\Catalog\CatalogException 404 / 409 / 422
     */
    public function votePoll(int $userId, int $pollId, array $answer): array
    {
        $result = $this->pollService()->respond($pollId, $userId, ['options' => $answer['options'] ?? null, 'rating' => $answer['rating'] ?? null]);

        return $this->camel(['status' => $result['status'], 'poll' => $result['card']]);
    }

    /** The learner's quizzes with their state, best score and attempts left. */
    public function quizzes(int $userId): array
    {
        return $this->camel($this->quizService()->board($userId));
    }

    /**
     * Start an attempt: the questions WITHOUT the answer key, and a run token.
     *
     * The run (learner, tenant, quiz, attempt number, the server's start time, the fingerprint of the scoring) is what decides the deadline and the attempt,
     * so it must not come from the app. The web keeps it in the browser session; an app has no session, so the run is sealed here with a secret only the
     * server knows (HMAC-SHA256) and handed back as `runToken`. The app sends the token unchanged with the answers; a token that was changed, made for
     * another learner or quiz, or made by another site is refused. Nothing is stored: a run that is never submitted costs no attempt.
     *
     * @throws \Plugin\Gamification\Catalog\CatalogException 404 / 409 (no attempt left, not open, no questions)
     */
    public function quizStart(int $userId, int $quizId): array
    {
        if ($this->runKey === '') {
            throw \Plugin\Gamification\Catalog\CatalogException::conflict('Quizzes cannot be taken in the app on this site yet.');
        }
        $started = $this->quizService()->start($quizId, $userId);

        return $this->camel(['quiz' => $started['quiz'], 'runToken' => $this->sealRun($started['run']->toArray())]);
    }

    /**
     * Submit the answers of a started attempt. $answers = question id => chosen option id. The score, the pass or fail and the XP are decided on the server;
     * a second submission of the same attempt answers "already" with the first result. A run whose time is up is refused (409, QuizAttemptService::EXPIRED).
     *
     * @param \Plugin\Gamification\Events\Actor|null $actor who submits (from the request); null = unknown
     * @throws \Plugin\Gamification\Catalog\CatalogException 404 / 409 / 422
     */
    public function quizSubmit(int $userId, int $quizId, string $runToken, $answers, $actor = null): array
    {
        $run = $this->openRun($runToken);
        if ($run === null) {
            throw \Plugin\Gamification\Catalog\CatalogException::conflict(QuizAttemptService::RUN_INVALID);
        }
        $result = $this->quizService()->submit($quizId, $userId, $run, $answers, $actor);

        return $this->camel(['status' => $result['status'], 'result' => $result['result'], 'quiz' => $result['card']]);
    }

    private function quizService(): QuizAttemptService
    {
        return new QuizAttemptService($this->db, $this->terms, null, null, $this->quizDeliver);
    }

    /** The run as a token: base64url(json) "." HMAC-SHA256 of that text with the server secret. */
    private function sealRun(array $run): string
    {
        $body = rtrim(strtr(base64_encode((string)json_encode($run)), '+/', '-_'), '=');

        return $body . '.' . hash_hmac('sha256', 'gamification-quiz-run|' . $body, $this->runKey);
    }

    private function openRun(string $token): ?\Plugin\Gamification\Quizzes\QuizRun
    {
        $parts = explode('.', $token);
        if ($this->runKey === '' || count($parts) !== 2 || $parts[0] === '' || !hash_equals(hash_hmac('sha256', 'gamification-quiz-run|' . $parts[0], $this->runKey), $parts[1])) {
            return null;
        }
        $json = base64_decode(strtr($parts[0], '-_', '+/'), true);

        return $json === false ? null : \Plugin\Gamification\Quizzes\QuizRun::fromArray(json_decode($json, true));
    }

    /** What the protected reward image route sends for this learner: ['status', 'headers', 'file']. $query has reward, redemption or award = the id. */
    public function rewardImage(int $userId, array $query, ?string $ifNoneMatch = null): array
    {
        $responder = new RewardImageResponder($this->db, RewardImageStorage::forTenant($this->db->scope()->tenantId()));

        return $responder->resolve('lms', $userId, $query, $ifNoneMatch);
    }

    private function rewardService(): LearnerRewardsService
    {
        return new LearnerRewardsService($this->db, $this->terms);
    }

    private function pollService(): PollResponseService
    {
        return new PollResponseService($this->db, $this->terms);
    }

    /** One of the learner's redemptions in the shape of rewards()['history']. */
    private function redemptionOf(int $userId, int $id): array
    {
        foreach ($this->rewardService()->history($userId) as $row) {
            if ((int)$row['id'] === $id) {
                return $this->withImage($row);
            }
        }

        return [];
    }

    /** The web address of a reward picture (a session route) becomes the API address, absolute. */
    private function withImage(array $row): array
    {
        if (!empty($row['image'])) {
            $row['image'] = $this->absolute((string)preg_replace('#^index\.php\?r=lms/gamification/rewardimage&#', '/api/gamification/rewardImage?', (string)$row['image']));
        }

        return $row;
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
