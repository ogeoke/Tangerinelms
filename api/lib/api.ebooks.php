<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

use Tangerine365\lib\Tangerine365User;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';

/**
 * Ebooks API for mobile applications and integrations: the library of books every person of the company can read, the same as the Ebooks screens of the LMS.
 * Which books are visible, and whether a book may be downloaded, is chosen by an administrator in the LMS, never through this API. What each route returns is
 * built in plugins/Ebooks/src/Integration/MobileApi.php; the document is Docs/EBOOKS-API.md.
 *
 *   GET  /api/ebooks/library    q (search), category: recent, books, favourites, categories
 *   GET  /api/ebooks/book       id: one book with its description and the person's progress
 *   GET  /api/ebooks/cover      id: the cover picture (the file itself)
 *   GET  /api/ebooks/file       id: the PDF for reading (the file itself, with Range support)
 *   GET  /api/ebooks/chapter    id, i: one chapter of an EPUB as safe HTML
 *   GET  /api/ebooks/asset      id, p: a picture of an EPUB (the file itself)
 *   GET  /api/ebooks/download   id: the file to keep, only when the book allows it
 *   POST /api/ebooks/progress   id, position, total: where the person is
 *   POST /api/ebooks/favourite  id: switches the favourite mark
 */
class Ebooks_API extends API
{
    public function __construct()
    {
        parent::__construct();
        $this->needAuthentication = true;
    }

    /** a visible text through the plugin's Text::t (English is the source) */
    private static function t(string $text, array $vars = []): string
    {
        try {
            if (!class_exists('Plugin\Ebooks\Plugin', false)) {
                require_once _plugins_ . '/Ebooks/Plugin.php';
            }
            \Plugin\Ebooks\Plugin::bootstrap();

            return \Plugin\Ebooks\Support\Text::t($text, $vars);
        } catch (\Throwable $e) {
            return $vars ? strtr($text, $vars) : $text;
        }
    }

    /**
     * Who may use the endpoints: a signed-in person of a site where the Ebooks plugin is active and the library is switched on. Returns the person's id, or
     * the error answer to send.
     *
     * @return int|array
     */
    private function gate()
    {
        try {
            $user = Tangerine365User::getCurrentUser();
            if ($user->isAnonymous()) {
                http_response_code(401);

                return ['success' => false, 'message' => self::t('User is not authenticated')];
            }
            if (!\PluginManager::is_plugin_active('Ebooks')) {
                http_response_code(404);

                return ['success' => false, 'message' => self::t('Ebooks is not available on this site.')];
            }
            if (!class_exists('Plugin\Ebooks\Plugin', false)) {
                require_once _plugins_ . '/Ebooks/Plugin.php';
            }
            \Plugin\Ebooks\Plugin::bootstrap();
            if (!\Plugin\Ebooks\Plugin::isAvailable()) {
                http_response_code(404);

                return ['success' => false, 'message' => self::t('The library is switched off.')];
            }
            \Plugin\Ebooks\Support\Audit::$channel = 'API';

            return (int) $user->getIdSt();
        } catch (\Throwable $e) {
            error_log('[Ebooks API] access check: ' . get_class($e) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
            http_response_code(500);

            return ['success' => false, 'message' => self::t('An unexpected error occurred. Please try again later.')];
        }
    }

    /** Runs one endpoint behind the gate and wraps its answer in the API envelope. */
    private function serve(callable $work, string $message)
    {
        $userId = $this->gate();
        if (!is_int($userId)) {
            return $userId;
        }
        try {
            return ['success' => true, 'message' => self::t($message), 'data' => $work($userId, new \Plugin\Ebooks\Integration\MobileApi())];
        } catch (\Plugin\Ebooks\Integration\ApiException $e) {
            http_response_code($e->status());

            return ['success' => false, 'message' => self::t($e->getMessage())];
        } catch (\Throwable $e) {
            error_log('[Ebooks API] ' . get_class($e) . ': ' . $e->getMessage());
            http_response_code(500);

            return ['success' => false, 'message' => self::t('An unexpected error occurred. Please try again later.')];
        }
    }

    /** Sends a file (the route ends here) or answers with the error envelope. */
    private function sendFile(array $params, string $what)
    {
        $id = (int) ($params['id'] ?? 0);
        if ($id < 1) {
            return $this->missing('The book id is missing.');
        }
        $userId = $this->gate();
        if (!is_int($userId)) {
            return $userId;
        }
        try {
            $book = (new \Plugin\Ebooks\Integration\MobileApi())->fileOf($userId, $id, $what);
        } catch (\Plugin\Ebooks\Integration\ApiException $e) {
            http_response_code($e->status());

            return ['success' => false, 'message' => self::t($e->getMessage())];
        } catch (\Throwable $e) {
            error_log('[Ebooks API] ' . get_class($e) . ': ' . $e->getMessage());
            http_response_code(500);

            return ['success' => false, 'message' => self::t('An unexpected error occurred. Please try again later.')];
        }
        if ($what === 'cover') {
            header('Cache-Control: private, max-age=3600');
            \Plugin\Ebooks\Support\Files::send(\Plugin\Ebooks\Support\Files::path($book['cover_key']), \Plugin\Ebooks\Service\BookService::coverMime($book['cover_key']), 'cover', false);
        }
        if ($what === 'download') {
            $name = preg_replace('/[^A-Za-z0-9 _.-]+/', '', $book['title']) ?: 'book';
            \Plugin\Ebooks\Support\Files::send(\Plugin\Ebooks\Support\Files::path($book['file_key']), $book['format'] === 'pdf' ? 'application/pdf' : 'application/epub+zip', $name . '.' . $book['format'], true);
        }
        \Plugin\Ebooks\Support\Files::send(\Plugin\Ebooks\Support\Files::path($book['file_key']), 'application/pdf', 'book.pdf', false);
    }

    /** a change must be a POST */
    private function mustPost(string $what)
    {
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            http_response_code(405);

            return ['success' => false, 'message' => self::t('Use POST to {what}.', ['{what}' => self::t($what)])];
        }

        return null;
    }

    private function missing(string $what)
    {
        http_response_code(422);

        return ['success' => false, 'message' => self::t($what)];
    }

    public function library($params)
    {
        $search = (string) ($params['q'] ?? '');
        $category = (int) ($params['category'] ?? 0);

        return $this->serve(static function (int $userId, $api) use ($search, $category) {
            return $api->library($userId, $search, $category);
        }, 'Library fetched successfully');
    }

    public function book($params)
    {
        $id = (int) ($params['id'] ?? 0);
        if ($id < 1) {
            return $this->missing('The book id is missing.');
        }

        return $this->serve(static function (int $userId, $api) use ($id) {
            return $api->book($userId, $id);
        }, 'Book fetched successfully');
    }

    public function cover($params)
    {
        return $this->sendFile($params, 'cover');
    }

    public function file($params)
    {
        return $this->sendFile($params, 'file');
    }

    public function download($params)
    {
        return $this->sendFile($params, 'download');
    }

    public function chapter($params)
    {
        $id = (int) ($params['id'] ?? 0);
        $index = max(1, (int) ($params['i'] ?? 1));
        if ($id < 1) {
            return $this->missing('The book id is missing.');
        }

        return $this->serve(static function (int $userId, $api) use ($id, $index) {
            return $api->chapter($userId, $id, $index);
        }, 'Chapter fetched successfully');
    }

    public function asset($params)
    {
        $id = (int) ($params['id'] ?? 0);
        $path = (string) ($params['p'] ?? '');
        if ($id < 1 || $path === '') {
            return $this->missing('The book id is missing.');
        }
        $userId = $this->gate();
        if (!is_int($userId)) {
            return $userId;
        }
        try {
            $asset = (new \Plugin\Ebooks\Integration\MobileApi())->asset($userId, $id, $path);
        } catch (\Plugin\Ebooks\Integration\ApiException $e) {
            http_response_code($e->status());

            return ['success' => false, 'message' => self::t($e->getMessage())];
        } catch (\Throwable $e) {
            error_log('[Ebooks API] ' . get_class($e) . ': ' . $e->getMessage());
            http_response_code(500);

            return ['success' => false, 'message' => self::t('An unexpected error occurred. Please try again later.')];
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . $asset['mime']);
        header('Content-Length: ' . strlen($asset['data']));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=3600');
        echo $asset['data'];
        exit;
    }

    public function progress($params)
    {
        if (($refused = $this->mustPost('save the reading progress')) !== null) {
            return $refused;
        }
        $id = (int) ($params['id'] ?? 0);
        if ($id < 1) {
            return $this->missing('The book id is missing.');
        }
        $position = (int) ($params['position'] ?? 1);
        $total = (int) ($params['total'] ?? 0);

        return $this->serve(static function (int $userId, $api) use ($id, $position, $total) {
            return $api->saveProgress($userId, $id, $position, $total);
        }, 'Progress saved');
    }

    public function favourite($params)
    {
        if (($refused = $this->mustPost('change the favourite mark')) !== null) {
            return $refused;
        }
        $id = (int) ($params['id'] ?? 0);
        if ($id < 1) {
            return $this->missing('The book id is missing.');
        }

        return $this->serve(static function (int $userId, $api) use ($id) {
            return $api->toggleFavourite($userId, $id);
        }, 'Favourite mark changed');
    }
}
