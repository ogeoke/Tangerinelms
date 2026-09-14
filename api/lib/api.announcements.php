<?php

use FormaLms\lib\FormaUser;

defined('IN_FORMA') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';

/** Authenticated facade over the LMS internal-news feature. */
class Announcements_API extends API
{
    public function __construct()
    {
        parent::__construct();
        $this->needAuthentication = true;
    }

    public function index($params)
    {
        try {
            require_once _lms_ . '/lib/lib.middlearea.php';
            $middleArea = new Man_MiddleArea();
            if (!$middleArea->currentCanAccessObj('news')) {
                http_response_code(403);
                return ['success' => false, 'message' => 'Announcements are not available to this user'];
            }

            $idUser = (int)FormaUser::getCurrentUser()->getIdSt();
            $page = max(1, (int)($params['page'] ?? 1));
            $limit = max(1, min(50, (int)($params['limit'] ?? 20)));
            $unreadOnly = !empty($params['unreadOnly']) || !empty($params['unread_only']);
            $language = FormaUser::getCurrentUser()->getUserPreference()->getLanguage();
            $query = 'SELECT n.idNews,n.publish_date,n.title,n.short_desc,n.long_desc,n.important,n.viewer'
                . ' FROM %lms_news_internal n'
                . " WHERE (n.language='" . sql_escape_string($language) . "' OR n.language='all')"
                . ' ORDER BY n.important DESC,n.publish_date DESC';
            $res = sql_query($query);
            $visible = [];
            while ($res && ($row = sql_fetch_assoc($res))) {
                $readers = $this->deserializeReaders($row['viewer'] ?? null);
                $isRead = in_array($idUser, $readers, true);
                if ($unreadOnly && $isRead) {
                    continue;
                }
                $visible[] = [
                    'id' => (int)$row['idNews'],
                    'title' => Layout::cleanSlashes((string)$row['title']),
                    'body' => Layout::cleanSlashes((string)($row['long_desc'] ?: $row['short_desc'])),
                    'author' => 'Administrator', 'category' => 'System', 'source' => 'LMS',
                    'tag' => (int)$row['important'] === 1 ? 'Important' : null,
                    'postedDate' => !empty($row['publish_date']) ? date(DATE_ATOM, strtotime($row['publish_date'])) : null,
                    'isRead' => $isRead,
                ];
            }
            $total = count($visible);
            $items = array_slice($visible, ($page - 1) * $limit, $limit);
            return ['success' => true, 'message' => 'Announcements fetched successfully', 'data' => $items,
                'meta' => ['total' => $total, 'page' => $page, 'limit' => $limit]];
        } catch (\Throwable $e) {
            http_response_code(500);
            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.'];
        }
    }

    public function read($params)
    {
        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            http_response_code(405);
            return ['success' => false, 'message' => 'Method not allowed'];
        }
        $id = isset($params['announcementId']) ? (int)$params['announcementId'] : 0;
        if ($id <= 0 || !$this->canView($id)) {
            http_response_code(404);
            return ['success' => false, 'message' => 'Announcement not found'];
        }
        $idUser = (int)FormaUser::getCurrentUser()->getIdSt();
        $result = sql_query('SELECT viewer FROM %lms_news_internal WHERE idNews=' . $id);
        $row = $result ? sql_fetch_assoc($result) : false;
        if (!$row) {
            http_response_code(404);
            return ['success' => false, 'message' => 'Announcement not found'];
        }
        $readers = $this->deserializeReaders($row['viewer'] ?? null);
        if (!in_array($idUser, $readers, true)) {
            $readers[] = $idUser;
            $serialized = sql_escape_string(serialize(array_values(array_unique($readers))));
            if (!sql_query("UPDATE %lms_news_internal SET viewer='$serialized' WHERE idNews=$id")) {
                http_response_code(500);
                return ['success' => false, 'message' => 'Unable to mark announcement as read'];
            }
        }
        $count = $this->unreadCount();
        return ['success' => true, 'message' => 'Announcement marked as read', 'data' => [
            'id' => $id, 'isRead' => true, 'unreadCount' => $count,
        ]];
    }

    public function unreadCount(): int
    {
        $response = $this->index(['page' => 1, 'limit' => 1, 'unreadOnly' => 1]);
        return !empty($response['success']) ? (int)$response['meta']['total'] : 0;
    }

    private function canView(int $id): bool
    {
        require_once _lms_ . '/lib/lib.middlearea.php';
        if (!(new Man_MiddleArea())->currentCanAccessObj('news')) {
            return false;
        }

        $language = FormaUser::getCurrentUser()->getUserPreference()->getLanguage();
        $result = sql_query('SELECT idNews FROM %lms_news_internal WHERE idNews=' . $id
            . " AND (language='" . sql_escape_string($language) . "' OR language='all')");

        return $result && sql_num_rows($result) > 0;
    }

    private function deserializeReaders($viewer): array
    {
        if (!is_string($viewer) || $viewer === '') {
            return [];
        }

        $readers = @unserialize($viewer, ['allowed_classes' => false]);
        if (!is_array($readers)) {
            return [];
        }

        return array_values(array_unique(array_map('intval', $readers)));
    }
}
