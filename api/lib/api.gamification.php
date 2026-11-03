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
     * Get the gamification leaderboard for the authenticated user.
     *
     * Route: GET /api/gamification/leaderboard
     *
     * Reuses the existing Tiga gamification model computation
     * (getPointLeadersBoard, getTotalUserPoints, getUserLevel).
     *
     * @param array $params Request parameters
     * @return array Leaderboard data
     */
    public function leaderboard($params)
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

    private function absoluteImageUrl($path)
    {
        return $this->normalizeWebUrl($path);
    }
}
