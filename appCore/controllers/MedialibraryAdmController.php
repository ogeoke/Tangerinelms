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
            $this->audit('Media Library Access', 'Media Library access denied: no permission to view it', 'media.library_access',
                \Tangerine365\lib\Audit\AuditLog::RESULT_DENIED);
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
            $this->audit('Media Deletion', 'Media deletion refused: the request could not be verified', 'media.deleted',
                \Tangerine365\lib\Audit\AuditLog::RESULT_DENIED, ['Requested IDs' => $this->idsForLog()]);
            $this->json(['success' => false, 'message' => 'The request could not be verified. Reload the page and try again.'], 400);

            return;
        }
        if (!$this->permissions['mod']) {
            $this->audit('Media Deletion', 'Media deletion refused: no permission to delete media', 'media.deleted',
                \Tangerine365\lib\Audit\AuditLog::RESULT_DENIED, ['Requested IDs' => $this->idsForLog()]);
            $this->json(['success' => false, 'message' => "You don't have permission to delete media."], 403);

            return;
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
        if (!$ids) {
            $this->json(['success' => false, 'message' => 'Select at least one file.'], 422);

            return;
        }

        require_once _base_ . '/lib/lib.upload.php';
        $done = $partial = $failed = [];
        $rows = $this->rows($ids);
        // only rows the scoped query returns can be deleted: another tenant's file id is simply not found
        foreach ($rows as $row) {
            $fileRemoved = $row['stored'] !== '' && $row['status'] === 'ok' ? sl_unlink(self::FOLDER . $row['stored']) : null;
            $item = $this->auditItem($row);
            if (!sql_query('DELETE FROM %adm_user_file WHERE id = ' . (int) $row['id'])) {
                $failed[] = $item + ['reason' => 'delete_failed'];
            } elseif ($fileRemoved === false) {
                $partial[] = $item + ['reason' => 'stored_file_not_deleted'];
            } else {
                $done[] = $item;
            }
        }
        $found = array_column($rows, 'id');
        $notFound = array_map(static fn ($id) => \Tangerine365\lib\Audit\AuditLog::resource('media', $id, 'Unknown file', ['reason' => 'not_found_or_out_of_scope']),
            array_values(array_diff($ids, $found)));
        $deleted = count($done) + count($partial);

        $groups = ['deleted' => ['Deleted', $done], 'partial' => ['Deleted, stored file left on the server', $partial],
            'failed' => ['Could not be deleted', $failed], 'not_found' => ['Not found or outside your scope', $notFound]];
        $outcomes = [];
        foreach ($groups as $key => [$label, $items]) {
            if ($items) {
                $outcomes[] = ['key' => $key, 'label' => $label, 'total' => count($items), 'items' => $items];
            }
        }
        $problems = count($partial) + count($failed) + count($notFound);
        if ($deleted && $problems) {
            $result = \Tangerine365\lib\Audit\AuditLog::RESULT_PARTIAL;
        } else {
            $result = $deleted ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED;
        }
        $single = count($ids) === 1 && count($rows) === 1 ? $rows[0] : null;
        if ($single) {
            $summary = $failed ? 'Media could not be deleted from the media library'
                : ($partial ? 'Media deleted from the media library; its stored file could not be deleted' : 'Media deleted from the media library');
            $context = [
                'Source' => 'Media Library',
                'Uploaded By' => $single['username'] ?: $single['owner'],
                'Media Type' => $single['kind'],
                'File Size' => $single['bytes'] ? $single['bytes'] . ' bytes' : null,
                'Stored File' => $single['status'] === 'link' ? 'External link (nothing stored)'
                    : ($single['status'] === 'missing' ? 'Already missing' : ($partial ? 'Could not be deleted' : 'Deleted')),
            ];
        } else {
            $summary = $deleted
                ? ($deleted === 1 ? '1 file' : "$deleted files") . ' deleted from the media library' . ($problems ? '; some could not be' : '')
                : 'No files deleted from the media library';
            $context = ['Source' => 'Media Library', 'Requested' => count($ids), 'Deleted' => $deleted, 'Not Deleted' => count($failed) + count($notFound)];
        }
        $this->audit('Media Deletion', $summary, 'media.deleted', $result, $context,
            $single ? \Tangerine365\lib\Audit\AuditLog::resource('media', $single['id'], $single['name'], ['label' => 'Media']) : null,
            $single ? [] : $outcomes);

        $this->json(['success' => true, 'deleted' => $deleted]);
    }

    /** JSON POST file: one image or video stored as the current admin's upload, through the File Browser's checks. */
    public function upload()
    {
        $sent = (string) ($_SERVER['HTTP_X_SIGNATURE'] ?? $_POST['authentic_request'] ?? '');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !hash_equals(Util::getSignature(), $sent)) {
            $this->json(['success' => false, 'message' => 'The request could not be verified. Reload the page and try again.'], 400);

            return;
        }
        if (!$this->permissions['mod']) {
            $this->json(['success' => false, 'message' => "You don't have permission to upload media."], 403);

            return;
        }
        if (empty($_FILES['file']['tmp_name'])) {
            $this->json(['success' => false, 'message' => 'Choose a file to upload.'], 422);

            return;
        }

        $mime = (string) (mime_content_type($_FILES['file']['tmp_name']) ?: '');
        $type = str_starts_with($mime, 'image/') ? 'image' : (str_starts_with($mime, 'video/') ? 'media' : 'file');
        $result = MediagalleryAdmController::storeUpload($type, 'media library');
        if ($result['error']) {
            $this->json(['success' => false, 'message' => $result['error']], 422);

            return;
        }
        $this->json(['success' => true, 'id' => $result['id']]);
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

    /** One media library audit event; a single file is the resource, a bulk delete lists its files in outcomes. */
    private function audit(string $action, string $summary, string $eventType, string $result, array $context = [], ?array $resource = null, array $outcomes = []): void
    {
        \Tangerine365\lib\Audit\AuditLog::record($action, array_filter([
            'summary' => $summary,
            'result' => $result,
            'event_type' => $eventType,
            'category' => 'media',
            'resource' => $resource,
            'context' => $context,
            'outcomes' => $outcomes,
        ]));
    }

    /** A library row as an audit item: the file and whose it was. */
    private function auditItem(array $row): array
    {
        return \Tangerine365\lib\Audit\AuditLog::resource('media', $row['id'], $row['name'], array_filter([
            'uploaded_by' => $row['username'] ?: $row['owner'],
            'size' => $row['bytes'] ? $row['bytes'] . ' bytes' : '',
            'file_missing' => $row['status'] === 'missing' ? 'yes' : '',
        ], 'strlen'));
    }

    /** The ids a refused delete asked for, for the audit log only. */
    private function idsForLog(): string
    {
        return mb_substr(implode(', ', array_map('intval', (array) ($_POST['ids'] ?? []))), 0, 300);
    }

    private function json(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }
}
