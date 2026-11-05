<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Authenticated mobile facade for the LMS Communication module.
 */

use Tangerine365\lib\Tangerine365User;
use Tangerine365\lib\Get;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';

class Communications_API extends API
{
    /** @var CommunicationAlms */
    private $model;

    public function __construct()
    {
        parent::__construct();
        $this->needAuthentication = true;
        require_once _lms_ . '/admin/models/CommunicationAlms.php';
        require_once _lms_ . '/models/UpdatesLms.php';
        $this->model = new CommunicationAlms();
    }

    /**
     * List communications visible through learning_communication_access.
     *
     * Route: GET /api/communications
     * Filters: status=unread|read|all, page, limit, search
     */
    public function index($params)
    {
        try {
            $user = Tangerine365User::getCurrentUser();
            if ($user->isAnonymous()) {
                http_response_code(401);
                return ['success' => false, 'message' => 'User is not authenticated'];
            }

            $status = strtolower((string)($params['status'] ?? 'unread'));
            if (!in_array($status, ['unread', 'read', 'all'], true)) {
                http_response_code(422);
                return ['success' => false, 'message' => 'Invalid communication status filter'];
            }

            $page = max(1, (int)($params['page'] ?? 1));
            $limit = max(1, min(50, (int)($params['limit'] ?? 20)));
            $filter = ['viewer' => $this->accessEntities()];
            if (!$filter['viewer']) {
                return [
                    'success' => true,
                    'message' => 'Communications fetched successfully',
                    'data' => ['communications' => []],
                    'meta' => ['total' => 0, 'page' => $page, 'limit' => $limit, 'totalPages' => 0, 'unreadCount' => 0],
                ];
            }
            if (!empty($params['search'])) {
                $filter['text'] = sql_escape_string(trim((string)$params['search']));
            }

            $rows = $this->getRows($status, (int)$user->getId(), $filter);
            $total = count($rows);
            $rows = array_slice($rows, ($page - 1) * $limit, $limit);

            return [
                'success' => true,
                'message' => 'Communications fetched successfully',
                'data' => ['communications' => array_values($rows)],
                'meta' => [
                    'total' => $total,
                    'page' => $page,
                    'limit' => $limit,
                    'totalPages' => (int)ceil($total / $limit),
                    'unreadCount' => $this->countUnread(),
                ],
            ];
        } catch (\Throwable $e) {
            http_response_code(500);
            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }

    /** Route: GET|POST /api/communications/getCommunication (param: communicationId). */
    public function getCommunication($params)
    {
        if (!in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'POST'], true)) {
            http_response_code(405);
            return ['success' => false, 'message' => 'Method not allowed'];
        }

        try {
            $id = (int)($params['communicationId'] ?? 0);
            if ($id <= 0) {
                http_response_code(422);
                return ['success' => false, 'message' => 'Missing communication reference'];
            }

            return $this->detail($id);
        } catch (\Throwable $e) {
            http_response_code(500);
            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }

    /** Route: GET /api/communications/unread. */
    public function unread($params)
    {
        $params['status'] = 'unread';
        return $this->index($params);
    }

    /** Route: GET /api/communications/history. */
    public function history($params)
    {
        $params['status'] = 'read';
        return $this->index($params);
    }

    /** Route: POST /api/communications/read (form field: communicationId). Text communications only. */
    public function read($params)
    {
        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            http_response_code(405);
            return ['success' => false, 'message' => 'Method not allowed'];
        }

        try {
            $id = (int)($params['communicationId'] ?? 0);
            $communication = $this->accessibleCommunication($id);
            if ($communication === null) {
                http_response_code(404);
                return ['success' => false, 'message' => 'Communication not found'];
            }
            if ((string)$communication['type_of'] !== 'none') {
                http_response_code(422);
                return ['success' => false, 'message' => 'This communication is completed by opening its learning resource'];
            }

            $idUser = (int)Tangerine365User::getCurrentUser()->getId();
            $statusColumn = isMssql() ? '[status]' : '`status`';
            $track = sql_query('SELECT ' . $statusColumn . ' AS track_status FROM %lms_communication_track'
                . ' WHERE idReference=' . $id . ' AND idUser=' . $idUser);
            $tracked = $track ? sql_fetch_assoc($track) : false;
            if (!$tracked) {
                if (!$this->model->markAsRead($id, $idUser)) {
                    throw new \RuntimeException('Unable to track communication');
                }
            } elseif (!in_array($tracked['track_status'], ['completed', 'passed'], true)) {
                $now = date('Y-m-d H:i:s');
                sql_query("UPDATE %lms_communication_track SET $statusColumn='completed', dateAttempt='$now'"
                    . ' WHERE idReference=' . $id . ' AND idUser=' . $idUser);
            }

            UpdatesLms::resetCache();
            return ['success' => true, 'message' => 'Communication marked as read', 'data' => [
                'id' => $id, 'isRead' => true, 'unreadCount' => $this->countUnread(),
            ]];
        } catch (\Throwable $e) {
            http_response_code(500);
            return ['success' => false, 'message' => 'The communication could not be updated.'];
        }
    }

    public function countUnread(): int
    {
        $user = Tangerine365User::getCurrentUser();
        $viewer = $this->accessEntities();
        if (!$viewer) {
            return 0;
        }
        $rows = $this->model->findAllUnread(0, 0, 'publish_date', 'DESC', (int)$user->getId(), [
            'viewer' => $viewer,
        ]);
        return count($this->normalizeRows($rows, false));
    }

    private function detail(int $id)
    {
        $communication = $this->accessibleCommunication($id);
        if ($communication === null) {
            http_response_code(404);
            return ['success' => false, 'message' => 'Communication not found'];
        }

        $unreadIds = $this->unreadIds();
        $category = !empty($communication['id_category'])
            ? $this->model->getCategoryName((int)$communication['id_category'])
            : '';
        $communication['categoryTitle'] = $category;

        return [
            'success' => true,
            'message' => 'Communication fetched successfully',
            'data' => $this->normalize($communication, isset($unreadIds[$id]) ? false : true),
        ];
    }

    private function accessibleCommunication(int $id)
    {
        if ($id <= 0) {
            return null;
        }
        $viewer = $this->accessEntities();
        if (!$viewer) {
            return null;
        }
        $row = $this->model->findByPk($id, $viewer);
        return is_array($row) && (int)($row['id_comm'] ?? 0) === $id ? $row : null;
    }

    private function getRows(string $status, int $idUser, array $filter): array
    {
        $rows = [];
        if ($status !== 'read') {
            $rows = array_merge($rows, $this->normalizeRows(
                $this->model->findAllUnread(0, 0, 'publish_date', 'DESC', $idUser, $filter),
                false
            ));
        }
        if ($status !== 'unread') {
            $rows = array_merge($rows, $this->normalizeRows(
                $this->model->findAllReaded(0, 0, 'publish_date', 'DESC', $idUser, $filter),
                true
            ));
        }
        usort($rows, static function (array $left, array $right): int {
            return strcmp((string)$right['publishDate'], (string)$left['publishDate']);
        });
        return $rows;
    }

    private function normalizeRows($rows, bool $isRead): array
    {
        $normalized = [];
        foreach ((array)$rows as $row) {
            $id = (int)($row['id_comm'] ?? 0);
            if ($id > 0) {
                $normalized[$id] = $this->normalize($row, $isRead);
            }
        }
        return array_values($normalized);
    }

    private function normalize(array $row, bool $isRead): array
    {
        $id = (int)$row['id_comm'];
        $type = (string)($row['type_of'] ?? 'none');
        return [
            'id' => $id,
            'title' => (string)($row['title'] ?? ''),
            'description' => (string)($row['description'] ?? ''),
            'category' => (string)($row['categoryTitle'] ?? ''),
            'course' => (string)($row['courseName'] ?? ''),
            'courseId' => isset($row['id_course']) ? (int)$row['id_course'] : null,
            'publishDate' => !empty($row['publish_date']) ? date(DATE_ATOM, strtotime($row['publish_date'])) : null,
            'type' => $type,
            'isRead' => $isRead,
            'action' => [
                'type' => $type === 'none' ? 'markRead' : ($type === 'file' ? 'download' : 'play'),
                'resourceId' => !empty($row['id_resource']) ? (int)$row['id_resource'] : null,
                'url' => $type === 'none' ? null : $this->playUrl($id),
            ],
        ];
    }

    private function unreadIds(): array
    {
        $user = Tangerine365User::getCurrentUser();
        $viewer = $this->accessEntities();
        if (!$viewer) {
            return [];
        }
        $rows = $this->model->findAllUnread(0, 0, 'publish_date', 'DESC', (int)$user->getId(), [
            'viewer' => $viewer,
        ]);
        $ids = [];
        foreach ((array)$rows as $row) {
            $ids[(int)$row['id_comm']] = true;
        }
        return $ids;
    }

    private function playUrl(int $id): string
    {
        return rtrim((string)Get::site_url(), '/') . '/index.php?r=communication/play&id_comm=' . $id;
    }

    private function accessEntities(): array
    {
        return array_values(array_filter(array_unique(array_map(
            'intval',
            (array)Tangerine365User::getCurrentUser()->getArrSt()
        )), static function (int $id): bool {
            return $id > 0;
        }));
    }
}
