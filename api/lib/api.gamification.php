<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

use FormaLms\lib\Get;
use FormaLms\lib\FormaUser;

defined('IN_FORMA') or exit('Direct access is forbidden.');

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
            $currentUser = FormaUser::getCurrentUser();
            if ($currentUser->isAnonymous()) {
                http_response_code(401);
                return ['success' => false, 'message' => 'User is not authenticated'];
            }

            $idst = $currentUser->getIdSt();

            if (!class_exists('TigaAlms')) {
                require_once _base_ . '/plugins/Tiga/Features/appLms/admin/models/TigaAlms.php';
            }
            $tiga = new TigaAlms();

            $board = $tiga->getPointLeadersBoard($idst);

            $leaders = [];
            foreach (($board['leaders'] ?? []) as $leader) {
                $leader['userimage'] = $this->absoluteImageUrl($leader['userimage'] ?? '');
                $leaders[] = $leader;
            }

            $currentUserBoard = $board['current_user'] ?? null;
            if ($currentUserBoard) {
                $currentUserBoard['userimage'] = $this->absoluteImageUrl($currentUserBoard['userimage'] ?? '');
            }

            $year = (int)date('Y');
            $totalPoints = $tiga->getTotalUserPoints($idst, $year);
            $level = $tiga->getUserLevel($idst, $year);

            return [
                'success' => true,
                'message' => 'Leaderboard fetched successfully',
                'data' => [
                    'leaders' => $leaders,
                    'current_user' => $currentUserBoard ?: [
                        'useridst' => (int)$idst,
                        'fullname' => $currentUser->getFullName(),
                        'userpoints' => (int)$totalPoints,
                        'userimage' => $this->absoluteImageUrl(getUserProfilePicture($idst)),
                        'position' => null,
                    ],
                    'summary' => [
                        'total_points' => (int)$totalPoints,
                        'level' => (int)($level['user_level'] ?? 1),
                        'year' => $year,
                    ],
                ],
            ];
        } catch (\Throwable $e) {
            http_response_code(500);
            return ['success' => false, 'message' => 'An unexpected error occurred: ' . $e->getMessage()];
        }
    }

    private function absoluteImageUrl($path)
    {
        return $this->normalizeWebUrl($path);
    }
}
