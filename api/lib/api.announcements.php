<?php

use Tangerine365\lib\Tangerine365User;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';

/** Authenticated facade over course announcements (advice). */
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
            $page = max(1, (int)($params['page'] ?? 1));
            $limit = max(1, min(50, (int)($params['limit'] ?? 20)));
            $unreadOnly = !empty($params['unreadOnly']) || !empty($params['unread_only']);
            $courses = $this->findEnrolledCourses();

            if (!$courses) {
                return $this->listResponse([], $page, $limit);
            }

            $archived = $this->getArchivedAdviceIds();
            $query = 'SELECT a.idAdvice, a.title, a.description, a.important, a.author,'
                . ' a.posted, a.idCourse, c.name AS courseName'
                . ' FROM %lms_advice AS a'
                . ' INNER JOIN %lms_course AS c ON c.idCourse = a.idCourse'
                . ' WHERE a.idCourse IN (' . implode(',', $courses) . ')'
                . ' ORDER BY a.posted DESC';
            $res = sql_query($query);
            $items = [];

            while ($res && ($row = sql_fetch_assoc($res))) {
                $id = (int)$row['idAdvice'];
                $isRead = isset($archived[$id]);
                if ($unreadOnly && $isRead) {
                    continue;
                }

                $body = Layout::cleanSlashes((string)$row['description']);
                $items[] = [
                    'id' => $id,
                    'title' => Layout::cleanSlashes((string)$row['title']),
                    'body' => $this->absolutizeUrls($body),
                    'bodyText' => trim(html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                    'author' => (string)$row['author'],
                    'category' => (string)$row['courseName'],
                    'source' => 'LMS',
                    'tag' => (int)$row['important'] === 1 ? 'Important' : null,
                    'postedDate' => !empty($row['posted']) ? date(DATE_ATOM, strtotime($row['posted'])) : null,
                    'isRead' => $isRead,
                    'courseId' => (int)$row['idCourse'],
                    'courseName' => (string)$row['courseName'],
                ];
            }

            return $this->listResponse($items, $page, $limit);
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

        $idUser = (int)Tangerine365User::getCurrentUser()->getIdSt();
        $result = sql_query("SELECT idUser FROM %lms_adviceuser WHERE idAdvice=$id AND idUser=$idUser");
        if ($result && sql_num_rows($result) > 0) {
            $saved = sql_query("UPDATE %lms_adviceuser SET archivied='1' WHERE idAdvice=$id AND idUser=$idUser");
        } else {
            $saved = sql_query("INSERT INTO %lms_adviceuser (idUser, idAdvice, archivied) VALUES ($idUser, $id, '1')");
        }

        if (!$saved) {
            http_response_code(500);
            return ['success' => false, 'message' => 'Unable to mark announcement as read'];
        }

        return ['success' => true, 'message' => 'Announcement marked as read', 'data' => [
            'id' => $id, 'isRead' => true, 'unreadCount' => $this->unreadCount(),
        ]];
    }

    public function unreadCount(): int
    {
        $response = $this->index(['page' => 1, 'limit' => 1, 'unreadOnly' => 1]);
        return !empty($response['success']) ? (int)$response['meta']['total'] : 0;
    }

    private function findEnrolledCourses(): array
    {
        $idUser = (int)Tangerine365User::getCurrentUser()->getId();
        $excluded = [];

        require_once _lms_ . '/lib/lib.coursepath.php';
        $coursepathManager = new Coursepath_Manager();
        $subscriptions = $coursepathManager->getUserSubscriptionsInfo($idUser);
        if (!empty($subscriptions)) {
            $pathCourses = $coursepathManager->getAllCourses(array_keys($subscriptions));
            if (count($pathCourses) > 1 && \Tangerine365\lib\Get::sett('on_path_in_mycourses') === 'off') {
                $query = 'SELECT idCourse FROM %lms_courseuser WHERE idUser=' . $idUser
                    . ' AND level <= 3 AND idCourse IN (' . implode(',', array_map('intval', $pathCourses)) . ')';
                $result = sql_query($query);
                while ($result && ($row = sql_fetch_assoc($result))) {
                    $excluded[] = (int)$row['idCourse'];
                }
            }
        }

        $query = 'SELECT c.idCourse FROM %lms_course AS c'
            . ' JOIN %lms_courseuser AS cu ON c.idCourse = cu.idCourse'
            . ' WHERE cu.idUser=' . $idUser;
        if ($excluded) {
            $query .= ' AND c.idCourse NOT IN (' . implode(',', $excluded) . ')';
        }
        $query .= ' ORDER BY c.idCourse';

        $result = sql_query($query);
        $courses = [];
        while ($result && ($row = sql_fetch_assoc($result))) {
            $courses[] = (int)$row['idCourse'];
        }

        return array_values(array_unique($courses));
    }

    private function getArchivedAdviceIds(): array
    {
        $idUser = (int)Tangerine365User::getCurrentUser()->getIdSt();
        $result = sql_query("SELECT DISTINCT idAdvice FROM %lms_adviceuser WHERE idUser=$idUser AND COALESCE(archivied, '0')='1'");
        $ids = [];
        while ($result && ($row = sql_fetch_assoc($result))) {
            $ids[(int)$row['idAdvice']] = true;
        }

        return $ids;
    }

    private function canView(int $id): bool
    {
        $courses = $this->findEnrolledCourses();
        if (!$courses) {
            return false;
        }

        $result = sql_query('SELECT idAdvice FROM %lms_advice WHERE idAdvice=' . $id
            . ' AND idCourse IN (' . implode(',', $courses) . ')');

        return $result && sql_num_rows($result) > 0;
    }

    /** Rewrite relative media/link URLs in editor HTML so clients outside the web app can load them. */
    private function absolutizeUrls(string $html): string
    {
        if ($html === '') {
            return $html;
        }

        $base = rtrim((string)\Tangerine365\lib\Get::site_url(), '/') . '/';
        $parts = parse_url($base);
        $origin = isset($parts['scheme'], $parts['host'])
            ? $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '')
            : rtrim($base, '/');

        $resolve = static function (string $url) use ($base, $origin): string {
            $url = trim($url);
            if ($url === '' || preg_match('#^([a-z][a-z0-9+.-]*:|//|\#)#i', $url)) {
                return $url;
            }
            if ($url[0] === '/') {
                return $origin . $url;
            }

            return $base . preg_replace('#^(\.\.?/)+#', '', $url);
        };

        $html = preg_replace_callback(
            '#\b(src|href|poster|data)\s*=\s*(["\'])(.*?)\2#is',
            static fn ($m) => $m[1] . '=' . $m[2] . $resolve($m[3]) . $m[2],
            $html
        );

        return preg_replace_callback(
            '#url\(\s*(["\']?)(.*?)\1\s*\)#i',
            static fn ($m) => 'url(' . $m[1] . $resolve($m[2]) . $m[1] . ')',
            $html
        );
    }

    private function listResponse(array $items, int $page, int $limit): array
    {
        $total = count($items);

        return [
            'success' => true,
            'message' => 'Announcements fetched successfully',
            'data' => array_slice($items, ($page - 1) * $limit, $limit),
            'meta' => ['total' => $total, 'page' => $page, 'limit' => $limit],
        ];
    }
}
