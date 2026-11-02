<?php

/*
 * Content Marketplace: the library of free courses, for the client sites (Zercom side).
 *
 * Routes (all GET, answered only when this site is a publisher, setting marketplace_publisher = on):
 *   /api/marketplace/categories                 the categories of the published courses
 *   /api/marketplace/courses?q=&category=&page= the published courses, one page
 *   /api/marketplace/course?id=                 one published course
 *   /api/marketplace/image?id=                  its picture
 *   /api/marketplace/package?id=                its SCORM package (zip); each download is counted for the site
 * A client site is known by the headers X-Marketplace-Site (its id) and X-Marketplace-Key (its key); no LMS user is involved.
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';

class Marketplace_API extends API
{
    private const PER_PAGE = 12;

    public function __construct()
    {
        parent::__construct();
        // the client sites are not LMS users: they are checked with their own key in site()
        $this->needAuthentication = false;
        require_once _base_ . '/plugins/Marketplace/lib/autoload.php';
    }

    /** @return array|null the registered site of the request; null after the error was answered */
    private function site(): ?array
    {
        if (!\Plugin\Marketplace\Support\Settings::publisher() || !\PluginManager::is_plugin_active('Marketplace')) {
            http_response_code(404);

            return null;
        }
        $id = (string)($_SERVER['HTTP_X_MARKETPLACE_SITE'] ?? '');
        $key = (string)($_SERVER['HTTP_X_MARKETPLACE_KEY'] ?? '');
        $site = (new \Plugin\Marketplace\Library\SiteAuth())->authenticate($id, $key);
        if ($site === null) {
            http_response_code(401);
        }

        return $site;
    }

    private function denied(): array
    {
        return ['success' => false, 'message' => http_response_code() === 404 ? 'The library is not available.' : 'This site is not allowed to read the library.'];
    }

    public function categories($params = []): array
    {
        if ($this->site() === null) {
            return $this->denied();
        }

        return ['success' => true, 'data' => (new \Plugin\Marketplace\Library\LibraryRepository())->categories()];
    }

    public function courses($params = []): array
    {
        if ($this->site() === null) {
            return $this->denied();
        }
        $repo = new \Plugin\Marketplace\Library\LibraryRepository();
        $page = max(1, (int)($params['page'] ?? 1));
        $q = mb_substr((string)($params['q'] ?? ''), 0, 100, 'UTF-8');
        $category = mb_substr((string)($params['category'] ?? ''), 0, 100, 'UTF-8');
        $rows = $repo->courses('published', $q, $category, ($page - 1) * self::PER_PAGE, self::PER_PAGE);

        return ['success' => true, 'data' => [
            'courses' => array_map(static function (array $r): array {
                return \Plugin\Marketplace\Library\LibraryService::publicView($r, false);
            }, $rows),
            'total' => $repo->countCourses('published', $q, $category),
            'page' => $page,
            'per_page' => self::PER_PAGE,
        ]];
    }

    private function published(array $params): ?array
    {
        $course = (new \Plugin\Marketplace\Library\LibraryRepository())->course((int)($params['id'] ?? 0));

        return $course !== null && $course['status'] === 'published' ? $course : null;
    }

    public function course($params = []): array
    {
        if ($this->site() === null) {
            return $this->denied();
        }
        $course = $this->published($params);
        if ($course === null) {
            http_response_code(404);

            return ['success' => false, 'message' => 'That course is not in the library.'];
        }

        return ['success' => true, 'data' => \Plugin\Marketplace\Library\LibraryService::publicView($course)];
    }

    public function image($params = []): array
    {
        if ($this->site() === null) {
            return $this->denied();
        }
        $course = $this->published($params);
        $file = $course ? \Plugin\Marketplace\Library\LibraryService::storageDir() . '/' . basename((string)$course['image_file']) : '';
        if ($course === null || empty($course['image_file']) || !is_file($file)) {
            http_response_code(404);

            return ['success' => false, 'message' => 'There is no picture.'];
        }
        $info = @getimagesize($file);
        $this->sendFile($file, $info ? $info['mime'] : 'application/octet-stream', 'image');
    }

    public function package($params = []): array
    {
        $site = $this->site();
        if ($site === null) {
            return $this->denied();
        }
        $course = $this->published($params);
        $file = $course ? \Plugin\Marketplace\Library\LibraryService::storageDir() . '/' . basename((string)$course['package_file']) : '';
        if ($course === null || !is_file($file)) {
            http_response_code(404);

            return ['success' => false, 'message' => 'That course is not in the library.'];
        }
        (new \Plugin\Marketplace\Library\LibraryRepository())->recordDownload((int)$site['id'], (int)$course['id'], (int)$course['version']);
        $this->sendFile($file, 'application/zip', 'package-' . (int)$course['id'] . '-v' . (int)$course['version'] . '.zip');
    }

    /** Sends a file as the answer, without the JSON wrapping of the API, and ends the request. */
    private function sendFile(string $file, string $type, string $name): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . $type);
        header('Content-Length: ' . filesize($file));
        header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $name) . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=3600');
        readfile($file);
        exit;
    }
}
