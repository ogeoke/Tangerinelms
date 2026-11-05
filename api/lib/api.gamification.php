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

use Tangerine365\lib\Get;
use Tangerine365\lib\Tangerine365User;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';
require_once _base_ . '/lib/lib.utils.php';

/**
 * Gamification API for mobile applications.
 */
class Gamification_API extends API
{
    public function __construct()
    {
        parent::__construct();
        $this->needAuthentication = true;
    }

    /**
     * The older leaderboard, built on the Tiga plugin (was /api/gamification/leaderboard before the Gamification plugin's own leaderboard took that
     * name). Kept for app versions that still read Tiga points; new app work uses leaderboard().
     *
     * Route: GET /api/gamification/legacyLeaderboard
     *
     * Reuses the existing Tiga gamification model computation
     * (getPointLeadersBoard, getTotalUserPoints, getUserLevel).
     *
     * @param array $params Request parameters
     * @return array Leaderboard data
     */
    public function legacyLeaderboard($params)
    {
        try {
            $currentUser = Tangerine365User::getCurrentUser();
            if ($currentUser->isAnonymous()) {
                http_response_code(401);
                return ['success' => false, 'message' => 'User is not authenticated'];
            }

            $idst = $currentUser->getIdSt();

            if (!class_exists('TigaAlms')) {
                require_once _base_ . '/plugins/Tiga/Features/appLms/admin/models/TigaAlms.php';
            }
            $tiga = new TigaAlms();

            $pointRules = [];
            $levelUpRules = [];
            try {
                $pointRules = $tiga->getPointRules();
                $levelUpRules = $tiga->getLevelUpRules();
            } catch (\Throwable $e) {
                // Rule configuration must not prevent the leaderboard from loading.
            }

            $board = $tiga->getPointLeadersBoard($idst);

            $leaderIds = array_map(static function (array $leader): int {
                return (int)($leader['useridst'] ?? 0);
            }, array_values($board['leaders'] ?? []));
            $leaderSummary = $tiga->getUsersGamificationSummary($leaderIds, (int)date('Y'));
            $leaders = [];
            foreach (($board['leaders'] ?? []) as $leader) {
                $leaderId = (int)($leader['useridst'] ?? 0);
                $leader['userimagePath'] = $this->normalizeWebPath($leader['userimage'] ?? '');
                $leader['userimage'] = $this->absoluteImageUrl($leader['userimagePath']);
                $leader['level'] = (int)($leaderSummary[$leaderId]['level'] ?? 1);
                $leader['badgeCount'] = (int)($leaderSummary[$leaderId]['badgeCount'] ?? 0);
                $leaders[] = $leader;
            }

            $currentUserBoard = $board['current_user'] ?? null;
            if ($currentUserBoard) {
                $currentUserBoard['userimagePath'] = $this->normalizeWebPath($currentUserBoard['userimage'] ?? '');
                $currentUserBoard['userimage'] = $this->absoluteImageUrl($currentUserBoard['userimagePath']);
            }

            $year = (int)date('Y');
            $totalPoints = $tiga->getTotalUserPoints($idst, $year);
            $level = $tiga->getUserLevel($idst, $year);
            $badgeCount = $tiga->getUserBadgeCount($idst, $year);

            $normalized = [];
            foreach ($leaders as $leader) {
                $normalized[] = [
                    'rank' => (int)($leader['position'] ?? 0),
                    'userId' => (int)($leader['useridst'] ?? 0),
                    'name' => (string)($leader['fullname'] ?? ''),
                    'avatar' => (string)($leader['userimage'] ?? ''),
                    'avatarPath' => (string)($leader['userimagePath'] ?? ''),
                    'points' => (int)($leader['userpoints'] ?? 0),
                    'level' => (int)($leader['level'] ?? 1),
                    'badgeCount' => (int)($leader['badgeCount'] ?? 0),
                ];
            }

            $currentRank = $currentUserBoard ? (int)($currentUserBoard['position'] ?? 0) : null;
            $current = [
                'rank' => $currentRank ?: null,
                'points' => (int)$totalPoints,
                'level' => (int)($level['user_level'] ?? 1),
                'badgeCount' => (int)$badgeCount,
            ];

            return [
                'success' => true,
                'message' => 'Leaderboard fetched successfully',
                'data' => [
                    'currentUser' => $current,
                    'leaderboard' => $normalized,
                    'leaders' => $leaders,
                    'current_user' => $currentUserBoard ?: [
                        'useridst' => (int)$idst,
                        'fullname' => $currentUser->getFullName(),
                        'userpoints' => (int)$totalPoints,
                        'userimage' => $this->absoluteImageUrl(getUserProfilePicture($idst)),
                        'userimagePath' => $this->normalizeWebPath(getUserProfilePicture($idst)),
                        'position' => null,
                    ],
                    'summary' => [
                        'total_points' => (int)$totalPoints,
                        'level' => (int)($level['user_level'] ?? 1),
                        'year' => $year,
                    ],
                    'pointRules' => $pointRules,
                    'levelUpRules' => $levelUpRules,
                ],
            ];
        } catch (\Throwable $e) {
            http_response_code(500);
            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }

    // ------------------------------------------------------------------------------------------------------------
    // The learner's own Gamification (the Gamification plugin), for the mobile app. Same figures and rules as the
    // learner screens of the LMS (plugins/Gamification/src/Integration/MobileApi.php). The learner is always the
    // authenticated user, never a request value.
    //
    //   GET  /api/gamification/overview          level, XP, progress, counters, recent badges, rank, streak, challenges, activity
    //   GET  /api/gamification/badges            every visible badge and whether the learner earned it
    //   GET  /api/gamification/achievements      achievements with progress
    //   GET  /api/gamification/challenges        active, upcoming and completed challenges
    //   POST /api/gamification/joinChallenge     id = the challenge to join (opt-in challenges)
    //   GET  /api/gamification/leaderboard       period, q (name search), page
    //   GET  /api/gamification/activity          filter, q, limit
    //   POST /api/gamification/notifications     claims the learner's queued celebrations (each is delivered once)
    // ------------------------------------------------------------------------------------------------------------

    /**
     * Who may use the endpoints: a signed-in learner of a site where the Gamification plugin is active, installed and switched on, and who has the
     * plugin's "view" permission (the same checks as the learner screens). Returns the learner's id, or the error answer to send.
     *
     * @return int|array
     */
    private function gate()
    {
        try {
            return $this->checkAccess();
        } catch (\Throwable $e) {
            error_log('[Gamification API] access check: ' . get_class($e) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
            http_response_code(500);

            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }

    /** @return int|array */
    private function checkAccess()
    {
        $currentUser = Tangerine365User::getCurrentUser();
        if ($currentUser->isAnonymous()) {
            http_response_code(401);

            return ['success' => false, 'message' => 'User is not authenticated'];
        }
        if (!\PluginManager::is_plugin_active('Gamification')) {
            http_response_code(404);

            return ['success' => false, 'message' => 'Gamification is not available on this site.'];
        }
        require_once _plugins_ . '/Gamification/src/bootstrap.php';
        if (!\Plugin\Gamification\Install\SchemaGuard::readyForLms()) {
            http_response_code(503);

            return ['success' => false, 'message' => 'Gamification is not available at the moment.'];
        }
        try {
            $enabled = \Plugin\Gamification\Services\SettingsService::current()->isEnabled();
        } catch (\Plugin\Gamification\Infrastructure\TenantScopeException $e) {
            $enabled = false;
        }
        // the REST bootstrap does not load the LMS permission helpers (as in api.course.php and api.knowledge-ai.php)
        require_once _lms_ . '/lib/lib.permission.php';
        if (!$enabled || !checkPerm('view', true, 'gamification', true)) {
            http_response_code(403);

            return ['success' => false, 'message' => 'Gamification is not enabled for you.'];
        }

        return (int) $currentUser->getIdSt();
    }

    private function mobile(): \Plugin\Gamification\Integration\MobileApi
    {
        return new \Plugin\Gamification\Integration\MobileApi(null, rtrim((string) Get::sett('url'), '/'), null, null, $this->runKey());
    }

    /**
     * The secret that seals a started quiz run (see MobileApi::quizStart): derived from what only this server and this site know (the database settings
     * and the site address), so a run token cannot be made by the app or accepted by another site.
     */
    private function runKey(): string
    {
        $parts = [(string) Get::cfg('db_host', ''), (string) Get::cfg('db_name', ''), (string) Get::cfg('db_user', ''), (string) Get::cfg('db_pass', ''), (string) Get::sett('url')];

        return hash('sha256', 'gamification-quiz-run-key|' . implode('|', $parts));
    }

    /** Runs one endpoint behind the gate and wraps its answer in the API envelope. */
    private function serve(callable $work, string $message)
    {
        $userId = $this->gate();
        if (!is_int($userId)) {
            return $userId;
        }
        try {
            return ['success' => true, 'message' => $message, 'data' => $work($userId, $this->mobile())];
        } catch (\Plugin\Gamification\Catalog\CatalogException $e) {
            http_response_code($e->status());
            $answer = ['success' => false, 'message' => $e->getMessage()];
            if ($e->getMessage() === \Plugin\Gamification\Services\QuizAttemptService::EXPIRED) {
                $answer['expired'] = true; // the app starts the quiz again: no attempt was used
            }

            return $answer;
        } catch (\Throwable $e) {
            error_log('[Gamification API] ' . get_class($e) . ': ' . $e->getMessage());
            http_response_code(500);

            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }

    public function overview($params)
    {
        return $this->serve(static function (int $userId, $api) {
            return $api->overview($userId);
        }, 'Gamification overview fetched successfully');
    }

    public function badges($params)
    {
        return $this->serve(static function (int $userId, $api) {
            return $api->badges($userId);
        }, 'Badges fetched successfully');
    }

    public function achievements($params)
    {
        return $this->serve(static function (int $userId, $api) {
            return $api->achievements($userId);
        }, 'Achievements fetched successfully');
    }

    public function challenges($params)
    {
        return $this->serve(static function (int $userId, $api) {
            return $api->challengeBoard($userId);
        }, 'Challenges fetched successfully');
    }

    public function joinChallenge($params)
    {
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            http_response_code(405);

            return ['success' => false, 'message' => 'Use POST to join a challenge.'];
        }
        $id = (int) ($params['id'] ?? 0);
        if ($id < 1) {
            http_response_code(422);

            return ['success' => false, 'message' => 'The challenge id is missing.'];
        }

        return $this->serve(static function (int $userId, $api) use ($id) {
            return ['challenge' => $api->joinChallenge($userId, $id)];
        }, 'Challenge joined');
    }

    /** The Gamification leaderboard (the same standings as the LMS leaderboard page). */
    public function leaderboard($params)
    {
        $period = preg_replace('/[^a-z0-9_]/i', '', (string) ($params['period'] ?? ''));
        $search = (string) ($params['q'] ?? '');
        $page = max(1, (int) ($params['page'] ?? 1));

        return $this->serve(static function (int $userId, $api) use ($period, $search, $page) {
            return $api->standings($userId, $period, $search, $page);
        }, 'Leaderboard fetched successfully');
    }

    public function activity($params)
    {
        $filter = preg_replace('/[^a-z0-9_]/i', '', (string) ($params['filter'] ?? 'all'));
        $search = (string) ($params['q'] ?? '');
        $limit = (int) ($params['limit'] ?? 0);

        return $this->serve(static function (int $userId, $api) use ($filter, $search, $limit) {
            return $api->activity($userId, $filter === '' ? 'all' : $filter, $search, $limit);
        }, 'Activity fetched successfully');
    }

    public function rewards($params)
    {
        return $this->serve(static function (int $userId, $api) {
            return $api->rewards($userId);
        }, 'Rewards fetched successfully');
    }

    private function mustPost(string $what)
    {
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            http_response_code(405);

            return ['success' => false, 'message' => 'Use POST to ' . $what . '.'];
        }

        return null;
    }

    public function redeemReward($params)
    {
        if (($refused = $this->mustPost('ask for a reward')) !== null) {
            return $refused;
        }
        $id = (int) ($params['id'] ?? 0);
        $requestId = (string) ($params['requestId'] ?? '');
        if ($id < 1 || $requestId === '') {
            http_response_code(422);

            return ['success' => false, 'message' => 'id (the reward) and requestId (a UUID made by the app for this tap) are required.'];
        }
        $note = isset($params['note']) ? (string) $params['note'] : null;

        return $this->serve(static function (int $userId, $api) use ($id, $requestId, $note) {
            return $api->redeemReward($userId, $id, $requestId, $note);
        }, 'Reward requested');
    }

    public function cancelRedemption($params)
    {
        if (($refused = $this->mustPost('cancel a request')) !== null) {
            return $refused;
        }
        $id = (int) ($params['id'] ?? 0);
        if ($id < 1) {
            http_response_code(422);

            return ['success' => false, 'message' => 'The request id is missing.'];
        }

        return $this->serve(static function (int $userId, $api) use ($id) {
            return $api->cancelRedemption($userId, $id);
        }, 'Request cancelled');
    }

    /** The picture of a reward, a redemption or a gift of this learner (the app adds its auth=<token> parameter, as for every call). */
    public function rewardImage($params)
    {
        $userId = $this->gate();
        if (!is_int($userId)) {
            return $userId;
        }
        try {
            $query = [];
            foreach (['reward', 'redemption', 'award'] as $key) {
                if (isset($params[$key])) {
                    $query[$key] = $params[$key];
                }
            }
            $answer = $this->mobile()->rewardImage($userId, $query, $_SERVER['HTTP_IF_NONE_MATCH'] ?? null);
        } catch (\Throwable $e) {
            error_log('[Gamification API] ' . get_class($e) . ': ' . $e->getMessage());
            http_response_code(500);

            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code($answer['status']);
        foreach ($answer['headers'] as $name => $value) {
            header($name . ': ' . $value);
        }
        if ($answer['file'] !== null) {
            readfile($answer['file']);
        }
        exit;
    }

    public function guide($params)
    {
        return $this->serve(static function (int $userId, $api) {
            return $api->guide($userId);
        }, 'Guide fetched successfully');
    }

    public function polls($params)
    {
        return $this->serve(static function (int $userId, $api) {
            return $api->polls($userId);
        }, 'Polls fetched successfully');
    }

    public function votePoll($params)
    {
        if (($refused = $this->mustPost('vote')) !== null) {
            return $refused;
        }
        $id = (int) ($params['id'] ?? 0);
        if ($id < 1) {
            http_response_code(422);

            return ['success' => false, 'message' => 'The poll id is missing.'];
        }
        $answer = ['options' => $params['options'] ?? null, 'rating' => $params['rating'] ?? null];

        return $this->serve(static function (int $userId, $api) use ($id, $answer) {
            return $api->votePoll($userId, $id, $answer);
        }, 'Vote recorded');
    }

    public function quizzes($params)
    {
        return $this->serve(static function (int $userId, $api) {
            return $api->quizzes($userId);
        }, 'Quizzes fetched successfully');
    }

    public function quizStart($params)
    {
        if (($refused = $this->mustPost('start a quiz')) !== null) {
            return $refused;
        }
        $id = (int) ($params['id'] ?? 0);
        if ($id < 1) {
            http_response_code(422);

            return ['success' => false, 'message' => 'The quiz id is missing.'];
        }

        return $this->serve(static function (int $userId, $api) use ($id) {
            return $api->quizStart($userId, $id);
        }, 'Quiz started');
    }

    public function quizSubmit($params)
    {
        if (($refused = $this->mustPost('submit a quiz')) !== null) {
            return $refused;
        }
        $id = (int) ($params['id'] ?? 0);
        $token = (string) ($params['runToken'] ?? '');
        $answers = $params['answers'] ?? null;
        if ($id < 1 || $token === '' || !is_array($answers)) {
            http_response_code(422);

            return ['success' => false, 'message' => 'id (the quiz), runToken (from quizStart) and answers (question id => option id) are required.'];
        }

        return $this->serve(static function (int $userId, $api) use ($id, $token, $answers) {
            return $api->quizSubmit($userId, $id, $token, $answers, \Plugin\Gamification\Infrastructure\Tangerine365Actor::current());
        }, 'Quiz submitted');
    }

    public function notifications($params)
    {
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            http_response_code(405);

            return ['success' => false, 'message' => 'Use POST to receive notifications.'];
        }

        return $this->serve(static function (int $userId, $api) {
            return $api->notifications($userId, true);
        }, 'Notifications fetched successfully');
    }

    private function absoluteImageUrl($path)
    {
        return $this->normalizeWebUrl($path);
    }
}
