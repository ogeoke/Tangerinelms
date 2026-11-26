<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Tangerine365\appCore\Template\Services\ClientService;

/**
 * Contents > Media Library: every file people uploaded through the editor's File Browser (core_user_file),
 * across users, with search, filters, missing-file detection and delete. Scoped to the current tenant's users
 * like the user list; a platform super admin sees everyone.
 */
class MedialibraryAdmController extends AdmController
{
    private const PAGE_SIZE = 40;
    private const TYPES = ['image', 'media', 'file', 'link'];
    private const SORTS = ['newest', 'oldest', 'largest', 'name'];
    private const FOLDER = '/common/users/';

    protected array $permissions = [];

    public function init()
    {
        parent::init();
        $this->requireLogin();
        $this->permissions = [
            'view' => checkPerm('view', true, 'medialibrary', 'framework'),
            'mod' => checkPerm('mod', true, 'medialibrary', 'framework'),
        ];
        if (!$this->permissions['view']) {
            if (defined('IS_AJAX')) {
                $this->json(['success' => false, 'message' => 'Not allowed'], 403);
                exit;
            }
            http_response_code(403);
            accessDenied();
        }
    }

    public function show()
    {
        $this->render('show', [
            'canDelete' => $this->permissions['mod'],
            'signature' => Util::getSignature(),
            // a remote file store (fsmethod) cannot be checked from here, so "missing" is only offered for local files
            'canCheckFiles' => !fsMethod(),
        ]);
    }

    /** JSON: one page of files for the filters, plus totals for the whole library. */
    public function items()
    {
        $q = mb_strtolower(mb_substr(trim((string) Tangerine365\lib\Get::req('q', DOTY_MIXED, '')), 0, 100));
        $type = (string) Tangerine365\lib\Get::req('type', DOTY_ALPHANUM, '');
        $status = (string) Tangerine365\lib\Get::req('status', DOTY_ALPHANUM, '');
        $sort = (string) Tangerine365\lib\Get::req('sort', DOTY_ALPHANUM, 'newest');
        $page = max(1, (int) Tangerine365\lib\Get::req('page', DOTY_INT, 1));
        $sort = in_array($sort, self::SORTS, true) ? $sort : 'newest';

        // ponytail: whole library in PHP (the file check cannot run in SQL); fine to tens of thousands of rows,
        // move search/type/sort/paging into SQL if a site outgrows that
        $all = $this->rows();
        $stats = ['files' => count($all), 'bytes' => 0, 'missing' => 0, 'uploaders' => count(array_unique(array_column($all, 'user_id')))];
        foreach ($all as $row) {
            $stats['bytes'] += $row['bytes'];
            $stats['missing'] += $row['status'] === 'missing' ? 1 : 0;
        }

        $rows = array_values(array_filter($all, static function (array $row) use ($q, $type, $status) {
            if ($type !== '' && in_array($type, self::TYPES, true) && $row['kind'] !== $type) {
                return false;
            }
            if ($status === 'missing' && $row['status'] !== 'missing') {
                return false;
            }

            return $q === '' || str_contains(mb_strtolower($row['name'] . ' ' . $row['owner'] . ' ' . $row['username']), $q);
        }));
        usort($rows, static function (array $a, array $b) use ($sort) {
            switch ($sort) {
                case 'oldest': return [$a['uploaded'], $a['id']] <=> [$b['uploaded'], $b['id']];
                case 'largest': return $b['bytes'] <=> $a['bytes'];
                case 'name': return strnatcasecmp($a['name'], $b['name']);
                default: return [$b['uploaded'], $b['id']] <=> [$a['uploaded'], $a['id']];
            }
        });

        $total = count($rows);
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min($page, $pages);

        $this->json([
            'success' => true,
            'items' => array_slice($rows, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'stats' => $stats,
        ]);
    }

    /** JSON POST ids[]: deletes the entries (and their stored files) that are in this admin's scope. */
    public function remove()
    {
        $sent = (string) ($_SERVER['HTTP_X_SIGNATURE'] ?? $_POST['authentic_request'] ?? '');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !hash_equals(Util::getSignature(), $sent)) {
            $this->json(['success' => false, 'message' => 'The request could not be verified. Reload the page and try again.'], 400);

            return;
        }
        if (!$this->permissions['mod']) {
            $this->json(['success' => false, 'message' => "You don't have permission to delete media."], 403);

            return;
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
        if (!$ids) {
            $this->json(['success' => false, 'message' => 'Select at least one file.'], 422);

            return;
        }

        require_once _base_ . '/lib/lib.upload.php';
        $deleted = 0;
        // only rows the scoped query returns can be deleted: another tenant's file id is simply not found
        foreach ($this->rows($ids) as $row) {
            if ($row['stored'] !== '' && $row['status'] !== 'missing') {
                sl_unlink(self::FOLDER . $row['stored']);
            }
            if (sql_query('DELETE FROM %adm_user_file WHERE id = ' . (int) $row['id'])) {
                ++$deleted;
                \Tangerine365\lib\Audit\AuditLog::record('Media Deletion', [
                    'summary' => 'Media removed from the media library',
                    'event_type' => 'media.deleted',
                    'category' => 'media',
                    'resource' => \Tangerine365\lib\Audit\AuditLog::resource('media', $row['id'], $row['name'], ['label' => 'Media']),
                    'context' => ['Media Type' => $row['kind'], 'Uploaded By' => $row['username'], 'Missing File' => $row['status'] === 'missing' ? 'Yes' : 'No'],
                ]);
            }
        }

        $this->json(['success' => true, 'deleted' => $deleted]);
    }

    /**
     * The library's rows the current admin may see, newest first; only the given ids when $ids is set.
     *
     * @param int[] $ids
     */
    private function rows(array $ids = []): array
    {
        $query = 'SELECT f.id, f.user_idst, f.type, f.fname, f.real_fname, f.media_url, f.size, f.uldate,'
            . ' u.userid, u.firstname, u.lastname'
            . ' FROM %adm_user_file AS f LEFT JOIN %adm_user AS u ON u.idst = f.user_idst'
            . ' WHERE 1 = 1'
            . (isBaseSuperAdmin() ? '' : getTenantQuery('%adm_user', 'u', 'tenant_id', false))
            . ($ids ? ' AND f.id IN (' . implode(',', array_map('intval', $ids)) . ')' : '')
            . ' ORDER BY f.id DESC';
        $result = sql_query($query);
        if (!$result) {
            return [];
        }

        $local = !fsMethod();
        $baseUrl = fsMethod()
            ? Tangerine365\lib\Get::cfg('fsfilepath') . self::FOLDER
            : ClientService::getInstance()->getBaseUrl() . '/' . _folder_files_ . self::FOLDER;

        $rows = [];
        while ($r = sql_fetch_assoc($result)) {
            $isLink = trim((string) $r['media_url']) !== '';
            $stored = (string) $r['real_fname'];
            if ($isLink) {
                $status = 'link';
            } elseif (!$local) {
                $status = 'unknown';
            } else {
                $status = $stored !== '' && is_file(_files_ . self::FOLDER . $stored) ? 'ok' : 'missing';
            }
            $owner = trim($r['firstname'] . ' ' . $r['lastname']);
            $username = ltrim((string) $r['userid'], '/');
            $rows[] = [
                'id' => (int) $r['id'],
                'user_id' => (int) $r['user_idst'],
                'name' => (string) $r['fname'],
                'stored' => $isLink ? '' : $stored,
                'kind' => $isLink ? 'link' : (in_array($r['type'], ['image', 'media'], true) ? $r['type'] : 'file'),
                'url' => $isLink ? (string) $r['media_url'] : $baseUrl . rawurlencode($stored),
                'bytes' => (int) $r['size'],
                'uploaded' => (string) $r['uldate'],
                'owner' => $owner !== '' ? $owner : ($username !== '' ? $username : 'Deleted user'),
                'username' => $username,
                'status' => $status,
            ];
        }

        return $rows;
    }

    private function json(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }
}
