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

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class SettingAdmController extends AdmController
{
    protected $model;
    protected $queryString;
    protected $requestObj;
    public Services_JSON $json;

    public function init()
    {
        parent::init();

        $this->model = new SettingAdm();

        $this->requestObj = $this->request->request->all();

        $this->queryString = $this->request->query->all();

        $this->json = new Services_JSON();

    }

    public function showTask()
    {
        switch (Tangerine365\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'ok':
                UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
                break;
            case 'err':
                UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard'));
                break;
        }

        $model = new SettingAdm();
        $regroup = $model->getRegroupUnit();

        $active_tab = Tangerine365\lib\Get::req('active_tab', DOTY_MIXED, 1);
        if (!isset($regroup[$active_tab]) && !empty($regroup)) {
            $active_tab = array_key_first($regroup); // the requested tab is hidden (e.g. an empty Main Options)
        }
        $this->render('show', [
                'model' => $model,
                'regroup' => $regroup,
                'active_tab' => $active_tab,]
        );
    }

    public function sysvariablesTask()
    {
        switch (Tangerine365\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'ok':
                UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
                break;
            case 'err':
                UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard'));
                break;
        }

        $model = new SettingAdm();
        $regroup = $model->getSystemVariablesGroup();

        $active_tab = Tangerine365\lib\Get::req('active_tab', DOTY_MIXED, !empty($regroup) ? array_key_first($regroup) : 1);
        $this->render('systemvariables', [
                'model' => $model,
                'regroup' => $regroup,
                'active_tab' => $active_tab,]
        );
    }

    /**
     * Disciplines that learners added from their CV, waiting for approval. This is the page the
     * "DisciplineApproval" notification links to. Same permission as the rest of System Variables.
     */
    public function disciplineapprovalTask()
    {
        switch (Tangerine365\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'approved':
                UIFeedback::info('The discipline was approved. It is now available to everyone.');
                break;
            case 'rejected':
                UIFeedback::info('The discipline was rejected and removed. Profiles that used it were cleared.');
                break;
            case 'err':
                UIFeedback::error('That discipline could not be updated. It may already have been approved or rejected.');
                break;
        }

        $this->render('disciplineapproval', [
            'pending' => \Tangerine365\lib\CvImport\DisciplineApproval::listPending(),
            'available' => \Tangerine365\lib\CvImport\DisciplineApproval::isAvailable(),
        ]);
    }

    /** Approve or reject one pending discipline (POST only; the form carries the request token). */
    public function decidedisciplineTask()
    {
        $id = (int) Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        $approver = (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $result = 'err';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $decision = Tangerine365\lib\Get::req('decision', DOTY_ALPHANUM, '');
            if ($decision === 'approve' && \Tangerine365\lib\CvImport\DisciplineApproval::approve($id, $approver)) {
                $result = 'approved';
            } elseif ($decision === 'reject' && \Tangerine365\lib\CvImport\DisciplineApproval::reject($id, $approver)) {
                $result = 'rejected';
            }
        }

        Util::jump_to('index.php?r=adm/setting/disciplineapproval&result=' . $result);
    }

    public function savesysvariables()
    {
        $response = [
            'success' => false,
            'message' => 'Sorry an error occured',
        ];
        $id = isset($this->queryString['id']) ? $this->queryString['id'] : '';
        $parent_id = isset($this->queryString['parent_id']) ? $this->queryString['parent_id'] : '0';
        $code = isset($this->queryString['code']) ? $this->queryString['code'] : '';
        $description = isset($this->queryString['description']) ? $this->queryString['description'] : '';

        $requestData = [
            'id' => $id,
            'parent_id' => $parent_id,
            'code' => $code,
            'description' => $description,
        ];
        $auditOld = !empty($id) ? (array) $this->model->getSystemVariable($id) : [];
        $response = $this->model->saveSysVariables($requestData);
        if (!empty($response['success'])) {
            \Tangerine365\lib\Audit\AuditLog::record(!empty($id) ? 'System Variable Edit' : 'System Variable Creation', [
                'summary' => !empty($id) ? 'System variable updated' : 'System variable created',
                'event_type' => !empty($id) ? 'system_variable.updated' : 'system_variable.created',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('system_variable', !empty($id) ? $id : null, $code !== '' ? $code : $description, ['label' => 'System Variable']),
                'changes' => !empty($id) ? \Tangerine365\lib\Audit\AuditLog::diff(
                    ['code' => $auditOld['code'] ?? null, 'description' => $auditOld['description'] ?? null],
                    ['code' => $code !== '' ? $code : ($auditOld['code'] ?? null), 'description' => $description]
                ) : [],
                'context' => ['Parent Id' => (string) $parent_id, 'Description' => $description],
            ]);
        }
        echo json_encode($response);
    }

    public function deletesysvariable()
    {
        $response = [
            'success' => false,
            'message' => 'Sorry an error occured',
        ];
        $id = isset($this->queryString['id']) ? $this->queryString['id'] : '';
        $auditOld = !empty($id) ? (array) $this->model->getSystemVariable($id) : [];
        $res = $this->model->deleteSysVariables($id);
        if ($res) {
            \Tangerine365\lib\Audit\AuditLog::record('System Variable Deletion', [
                'summary' => 'System variable deleted',
                'event_type' => 'system_variable.deleted',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('system_variable', $id, $auditOld['code'] ?? ($auditOld['description'] ?? null), ['label' => 'System Variable']),
            ]);
            $response = [
                'success' => true,
                'message' => 'Record deleted successfully',
            ];
        } else {
            $response = ['message' => 'Unable to delete the selected record Try again!'];
        }

        echo json_encode($response);
    }

    public function downloadsysvariablestemplate()
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="system_variables_import_template.csv"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');
        fputcsv($output, ['Short Code', 'Description']);
        fputcsv($output, ['FIN', 'Finance']);
        fputcsv($output, ['HR', 'Human Resources']);
        fclose($output);
        exit;
    }

    public function importsysvariables()
    {
        $response = [
            'success' => false,
            'message' => 'Sorry an error occured',
        ];

        $parentId = isset($this->queryString['parent_id']) ? $this->queryString['parent_id'] : '0';

        if (empty($_FILES['csv_file']['tmp_name']) || !is_uploaded_file($_FILES['csv_file']['tmp_name'])) {
            $response['message'] = 'No file uploaded. Please select a CSV file.';
            echo json_encode($response);
            return;
        }

        if (!Validator::validateCSV($_FILES['csv_file']['tmp_name'])) {
            $response['message'] = 'Invalid file type. Only .csv files are allowed.';
            echo json_encode($response);
            return;
        }

        $handle = fopen($_FILES['csv_file']['tmp_name'], 'r');
        if ($handle === false) {
            $response['message'] = 'Unable to read the uploaded file.';
            echo json_encode($response);
            return;
        }

        $rows = [];
        while (($row = fgetcsv($handle, 10000, ',')) !== false) {
            $rows[] = $row;
        }
        fclose($handle);

        if (empty($rows)) {
            $response['message'] = 'No valid rows found in the CSV file.';
            echo json_encode($response);
            return;
        }

        $result = $this->model->importSysVariables($parentId, $rows);

        \Tangerine365\lib\Audit\AuditLog::record('System Variables Import', [
            'summary' => 'System variables imported from CSV',
            'event_type' => 'system_variable.imported',
            'category' => 'settings',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('system_variable', null, 'System variables import', ['label' => 'System Variable']),
            'context' => ['Parent Id' => (string) $parentId, 'Imported' => (int) ($result['imported'] ?? 0), 'Skipped' => (int) ($result['skipped'] ?? 0), 'File' => (string) ($_FILES['csv_file']['name'] ?? '')],
            'result' => !empty($result['success']) ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
        ]);

        $message = 'Import completed: ' . $result['imported'] . ' imported, ' . $result['skipped'] . ' skipped.';
        if (!empty($result['errors'])) {
            $message .= ' Check the file for errors and retry.';
        }

        echo json_encode([
            'success' => !empty($result['success']),
            'imported' => $result['imported'],
            'skipped' => $result['skipped'],
            'errors' => $result['errors'],
            'message' => $message,
        ]);
    }

    public function saveTask()
    {
        $model = new SettingAdm();

        $active_tab = importVar('active_tab', false, 1);
        $plugin = Tangerine365\lib\Get::req('plugin');

        if (isset($_POST['undo'])) {
            if ($plugin) {
                Util::jump_to('index.php?r=adm/pluginmanager/showSettings&plugin=' . $plugin);
            } else {
                Util::jump_to('index.php?r=adm/setting/show&active_tab=' . $active_tab);
            }
        }

        // settings upload only images (logos, favicon, backgrounds): refuse the whole save, before anything is written, if one is not
        foreach ($_FILES['option']['name'] ?? [] as $field => $name) {
            if ($_FILES['option']['error'][$field] == UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $rejection = $_FILES['option']['error'][$field] != UPLOAD_ERR_OK ? 'The file could not be uploaded'
                : Validator::imageUploadRejection($_FILES['option']['tmp_name'][$field], $name);
            if ($rejection !== null) {
                Notification::error('"' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '" cannot be uploaded. ' . $rejection . '.', 'Upload rejected');
                Util::jump_to($plugin ? 'index.php?r=adm/pluginmanager/showSettings&plugin=' . $plugin : 'index.php?r=adm/setting/show&active_tab=' . $active_tab);
            }
        }

        if ($model->saveElement($active_tab)) {
            if ($plugin) {
                Util::jump_to('index.php?r=adm/pluginmanager/showSettings&plugin=' . $plugin . '&result=ok');
            } else {
                Util::jump_to('index.php?r=adm/setting/show&active_tab=' . $active_tab . '&result=ok');
            }
        } else {
            if ($plugin) {
                Util::jump_to('index.php?r=adm/pluginmanager/showSettings&plugin=' . $plugin . '&result=err');
            } else {
                Util::jump_to('index.php?r=adm/setting/show&active_tab=' . $active_tab . '&result=err');
            }
        }
    }

    public function clearTwigCache()
    {
        $twigCacheDir = Tangerine365\appCore\Template\TwigManager::getCacheDir();

        $this->rrmdir($twigCacheDir);

        $this->redirectToSettingsShow(true);
    }

    public function rrmdir($dir)
    {
        recursiveRmdir($dir);
    }

    /**
     * Logs hold diagnostics from every tenant: only base (non-tenant) Super Administrators may read or clear them.
     */
    private function canManageApplicationLogs(): bool
    {
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();

        return $user->getUserLevelId() === ADMIN_GROUP_GODADMIN && !$user->isTenantUser();
    }

    private function logsJson(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    public function applicationLogs()
    {
        if (!$this->canManageApplicationLogs()) {
            Util::jump_to('index.php?r=adm/setting/show');
        }

        $this->render('applicationlogs', []);
    }

    /** JSON feed for the log viewer (ajax.adm_server.php?r=adm/setting/applicationLogsData). */
    public function applicationLogsData()
    {
        if (!$this->canManageApplicationLogs()) {
            $this->logsJson(['success' => false, 'message' => 'Not allowed'], 403);

            return;
        }

        require_once _base_ . '/lib/logging/ApplicationLogger.php';

        $type = Tangerine365\lib\Get::req('type', DOTY_ALPHANUM, 'all');
        $type = in_array($type, ['all', 'errors', 'requests'], true) ? $type : 'all';
        $dateOrToday = static function (string $name): string {
            $value = (string) Tangerine365\lib\Get::req($name, DOTY_MIXED, '');

            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : date('Y-m-d');
        };
        $from = $dateOrToday('from');
        $to = $dateOrToday('to');
        $filter = mb_substr(trim((string) Tangerine365\lib\Get::req('q', DOTY_MIXED, '')), 0, 200);
        $limit = (int) Tangerine365\lib\Get::req('limit', DOTY_INT, 200);
        if (!in_array($limit, [50, 100, 200, 500, 1000], true)) {
            $limit = 200;
        }

        try {
            $entries = $type === 'all'
                ? ApplicationLogger::readCombinedRange($from, $to, $filter, $limit)
                : ApplicationLogger::readLogRange($type, $from, $to, $filter, $limit);
        } catch (\Throwable $exception) {
            $this->logsJson(['success' => false, 'message' => 'The logs could not be read'], 500);

            return;
        }

        $this->logsJson(['success' => true, 'entries' => $entries, 'count' => count($entries)]);
    }

    /**
     * Everything matching the viewer's filters, for "Download Filtered". Bounded: it answers 422 with a message
     * when the match is too large instead of returning a truncated set.
     */
    public function applicationLogsExport()
    {
        if (!$this->canManageApplicationLogs()) {
            $this->logsJson(['success' => false, 'message' => 'Not allowed'], 403);

            return;
        }

        require_once _base_ . '/lib/logging/ApplicationLogger.php';

        $type = Tangerine365\lib\Get::req('type', DOTY_ALPHANUM, 'all');
        $type = in_array($type, ['all', 'errors', 'requests'], true) ? $type : 'all';
        $dateOrToday = static function (string $name): string {
            $value = (string) Tangerine365\lib\Get::req($name, DOTY_MIXED, '');

            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : date('Y-m-d');
        };
        $filter = mb_substr(trim((string) Tangerine365\lib\Get::req('q', DOTY_MIXED, '')), 0, 200);

        try {
            $export = ApplicationLogger::exportLogRange($type, $dateOrToday('from'), $dateOrToday('to'), $filter);
        } catch (\Throwable $exception) {
            $this->logsJson(['success' => false, 'message' => 'The logs could not be exported'], 500);

            return;
        }

        if ($export['exceeded']) {
            $this->logsJson([
                'success' => false,
                'message' => 'This export is too large (over ' . number_format($export['limit']) . ' entries or 25 MB). Narrow the date range or search and try again.',
            ], 422);

            return;
        }

        $this->logsJson(['success' => true, 'entries' => $export['entries'], 'count' => count($export['entries'])]);
    }

    /**
     * Clears only the chosen application log category (errors, requests or both). Unlike clearApplicationLogs(),
     * it never touches the legacy SQL error logs. POST only; the framework checks the request signature.
     */
    public function clearApplicationLogsSelection()
    {
        if (!$this->canManageApplicationLogs()) {
            $this->logsJson(['success' => false, 'message' => 'Not allowed'], 403);

            return;
        }
        if (!$this->request->isMethod('POST')) {
            $this->logsJson(['success' => false, 'message' => 'Invalid request'], 405);

            return;
        }

        $scope = (string) Tangerine365\lib\Get::req('scope', DOTY_ALPHANUM, '');
        if (!in_array($scope, ['errors', 'requests', 'all'], true)) {
            $this->logsJson(['success' => false, 'message' => 'Choose which logs to clear'], 422);

            return;
        }

        require_once _base_ . '/lib/logging/ApplicationLogger.php';
        $success = ApplicationLogger::clearLogs($scope);

        \Tangerine365\lib\Audit\AuditLog::record('Application Logs Cleared', [
            'summary' => $success ? 'Application log files cleared (' . $scope . ')' : 'Clearing application log files failed (' . $scope . ')',
            'event_type' => 'system.logs_cleared',
            'category' => 'security',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('system', null, 'Application logs', ['label' => 'System']),
            'context' => ['Scope' => $scope],
            'result' => $success ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
        ]);

        $this->logsJson(['success' => $success, 'message' => $success ? 'Logs cleared' : 'Some log files could not be deleted'], $success ? 200 : 500);
    }

    public function clearApplicationLogs()
    {
        $success = true;

        try {
            require_once _base_ . '/lib/logging/ApplicationLogger.php';
            $success = ApplicationLogger::clearLogs('all');
            $success = $this->clearLegacyLogFiles([
                _base_ . '/sql-error.log',
                _base_ . '/mssql-error.log',
            ]) && $success;
        } catch (\Throwable $exception) {
            $success = false;
        }

        \Tangerine365\lib\Audit\AuditLog::record('Application Logs Cleared', [
            'summary' => $success ? 'Application and error log files cleared' : 'Clearing application and error log files failed',
            'event_type' => 'system.logs_cleared',
            'category' => 'security',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('system', null, 'Application logs', ['label' => 'System']),
            'result' => $success ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
        ]);

        $this->redirectToSettingsShow($success);
    }

    public function correctTenantCourseMenus()
    {
        require_once _lms_ . '/lib/lib.manmenu.php';

        $tenantId = (int) Tangerine365\lib\Get::req('tenant_id', DOTY_INT, 0);
        $dryRun = (bool) Tangerine365\lib\Get::req('dry_run', DOTY_INT, 0);

        if ($tenantId <= 0) {
            UIFeedback::error('A valid tenant ID is required.');
            $this->redirectToSettingsShow(false);
            return;
        }

        $result = correctTenantCoursesMenu($tenantId, $dryRun);
        $message = $result['message'] ?? 'Course menu correction completed.';

        if (!$dryRun) {
            \Tangerine365\lib\Audit\AuditLog::record('Tenant Course Menus Correction', [
                'summary' => 'Course menus corrected for a tenant',
                'event_type' => 'tenant.updated',
                'category' => 'tenant',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('tenant', $tenantId, null, ['label' => 'Tenant']),
                'context' => ['Result' => (string) $message],
                'result' => !empty($result['success']) ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            ]);
        }

        if (!empty($result['success'])) {
            UIFeedback::info($message);
            $this->redirectToSettingsShow(true);
            return;
        }

        UIFeedback::error($message);
        $this->redirectToSettingsShow(false);
    }

    public function correctAllTenantCourseMenus()
    {
        require_once _lms_ . '/lib/lib.manmenu.php';

        $dryRun = (bool) Tangerine365\lib\Get::req('dry_run', DOTY_INT, 0);
        $result = correctAllTenantCoursesMenu($dryRun, true);
        $message = $result['summary'] ?? 'Batch course menu correction completed.';

        if (!$dryRun) {
            \Tangerine365\lib\Audit\AuditLog::record('All Tenants Course Menus Correction', [
                'summary' => 'Course menus corrected for all tenants',
                'event_type' => 'tenant.updated',
                'category' => 'tenant',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('tenant', null, 'All tenants', ['label' => 'Tenant']),
                'context' => ['Result' => (string) $message],
                'result' => !empty($result['success']) ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            ]);
        }

        if (!empty($result['success'])) {
            UIFeedback::info($message);
            $this->redirectToSettingsShow(true);
            return;
        }

        UIFeedback::error($message);
        $this->redirectToSettingsShow(false);
    }

    private function clearLegacyLogFiles(array $files): bool
    {
        $success = true;

        foreach ($files as $file) {
            if (empty($file) || !is_string($file)) {
                continue;
            }

            if (!file_exists($file)) {
                continue;
            }

            $written = @file_put_contents($file, '');
            if ($written === false) {
                $success = false;
            }
        }

        return $success;
    }

    private function resolveSettingsActiveTab(int $default = 1): int
    {
        $activeTab = (int) Tangerine365\lib\Get::req('active_tab', DOTY_INT, 0);

        if ($activeTab > 0) {
            return $activeTab;
        }

        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        if (!empty($referer) && preg_match('/[?&]active_tab=(\d+)/', $referer, $matches)) {
            return (int) $matches[1];
        }

        return $default;
    }

    private function redirectToSettingsShow(bool $success): void
    {
        $activeTab = $this->resolveSettingsActiveTab(MANUAL_UTILS_GROUP);
        $result = $success ? 'ok' : 'err';

        Util::jump_to('index.php?r=adm/setting/show&active_tab=' . $activeTab . '&result=' . $result);
    }

    public function bulkimport()
    {
        $templateArr = $this->getBulkImportTemplates();
        if (is1Gov()) {
            unset($templateArr['questionsfeedback'], $templateArr['questionsnofeedback']);
        }

        foreach ($templateArr as $key => &$template) {
            $template['download_url'] = 'index.php?r=adm/setting/downloadbulkimporttemplate&template=' . rawurlencode($key);
        }
        unset($template);

        $this->render('bulkimport', [
                'import_templates' => $templateArr,
            ]
        );
    }

    public function downloadbulkimporttemplate()
    {
        $templateKey = Tangerine365\lib\Get::req('template', DOTY_ALPHANUM, '');
        $templates = $this->getBulkImportTemplates();

        if (!isset($templates[$templateKey])) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Template not found.';
            exit;
        }

        $template = $templates[$templateKey];
        if (isset($template['generator'])) {
            require_once _base_ . '/lib/lib.download.php';
            sendStrAsFile(QuestionSheetImport::template($template['generator']), $template['filename'], 'UTF-8');
            exit;
        }
        $filePath = _files_lms_ . '/templates/' . $template['filename'];

        if (!is_file($filePath) || !is_readable($filePath)) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Template file is unavailable.';
            exit;
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        session_write_close();

        $filename = $template['filename'];
        header('Content-Type: ' . $template['content_type']);
        header('Content-Disposition: attachment; filename="' . $filename . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
        header('Content-Length: ' . filesize($filePath));
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('X-Content-Type-Options: nosniff');

        readfile($filePath);
        exit;
    }

    private function getBulkImportTemplates(): array
    {
        $templates = [
            'users' => [
                'name' => 'User Creation Template',
                'filename' => 'users_import.csv',
                'content_type' => 'text/csv; charset=utf-8',
                'description' => 'Use this CSV template to create multiple user accounts at once. Provide the required user details, including username, first name, last name, email address, and other relevant details. Each row represents a new user.',
            ],
            'courses' => [
                'name' => 'Course Creation Template',
                'filename' => 'CourseImport.csv',
                'content_type' => 'text/csv; charset=utf-8',
                'description' => 'Use this CSV template to create multiple courses at once. Enter a unique course code, course name for each course, and other relevant information. Each row represents a new course.',
            ],
            'enrollments' => [
                'name' => 'Course Enrollment Template',
                'filename' => 'CourseUserImport.csv',
                'content_type' => 'text/csv; charset=utf-8',
                'description' => "Use this CSV template to enroll multiple existing users into a course. Enter each user's username in the userid column, with one user per row.",
            ],
        ] + $this->getQuestionTemplates();
        // 1Gov accounts come from 1Gov SSO, never created in the LMS: no user creation template there
        if (is1Gov()) {
            unset($templates['users']);
        }

        return $templates;
    }

    /** one CSV template for every type of test question (made by QuestionSheetImport, so it is always the one the import reads) */
    private function getQuestionTemplates(): array
    {
        require_once _lms_ . '/lib/lib.question_sheet_import.php';
        $templates = [];
        foreach (QuestionSheetImport::types() as $key => $def) {
            $templates['questions_' . $key] = [
                'name' => 'Test Questions: ' . $def['label'],
                'filename' => 'test_questions_' . $key . '.csv',
                'content_type' => 'text/csv; charset=utf-8',
                'description' => 'Use this template to upload many questions of this type into a test (open it in Excel, fill it in, upload it as CSV or .xlsx on the test\'s Import screen). ' . $def['help'],
                'generator' => $key,
            ];
        }

        return $templates;
    }

    public function banners()
    {
        $banners = $this->model->getBanners();
        switch ($res = Tangerine365\lib\Get::req('result', DOTY_STRING, '')) {
            case 'ok':
                UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
                break;
            case 'err':
                UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard'));
                break;
            default:
        }

        $this->render('banners', [
                'banners' => $banners,
            ]
        );
    }


    public function manage_banner()
    {
        $bannerId = Tangerine365\lib\Get::req('bannerid', DOTY_INT);
        $msg_code = Tangerine365\lib\Get::req('msg_code', DOTY_STRING, '');
        $message = '';
        if (!empty($msg_code)) {
            switch ($msg_code) {
                case 'ERR_INVALID_TYPE':
                    $message = 'Invalid file type.';
                    break;
                case 'ERR_FILE_TOO_LARGE':
                    $message = 'File size exceeds the limit (2mb).';
                    break;
                case 'ERR_DIMENSIONS_TOO_LARGE':
                    $message = 'Image dimensions are too large (expected dimensions: 1260px by 162px).';
                    break;
                case 'ERR_NO_FILE':
                    $message = 'No file was uploaded. Please select a banner to upload.';
                    break;
                case 'ERR_UPLOAD_FAILED':
                    $message = 'Failed to upload the banner. Please try again.';
                    break;
                case 'ERR_TITLE_REQUIRED':
                    $message = 'Banner Title cannot be empty.';
                    break;
                case 'ERR_INVALID_LINK':
                    $message = 'Please provide a valid link url.';
                    break;
                case 'ERR_BANNER_REQUIRED':
                    $message = 'Banner image is required.';
                    break;
            }
            if (!empty($message)) {
                if (strpos($msg_code, 'ERR_') === 0) {
                    UIFeedback::error($message);
                } else {
                    UIFeedback::info($message);
                }
            }
        }
        $banner = [];
        $action = 'create';
        if (!empty($bannerId)) {
            $banner = $this->model->getBannerById($bannerId);
            $action = 'edit';
        }

        $this->render('bannerform', [
                'banner' => $banner,
                'action' => $action
            ]
        );
    }

    public function savebanner()
    {
        $bannerid = $this->requestObj['bannerid'] ?? '';
        $title = $this->requestObj['title'] ?? '';
        $link = $this->requestObj['link'] ?? '';
        $status = $this->requestObj['status'] ?? 'active';
        $bannerFilename = '';

        $bannerRedirect = !empty($bannerid) ? "&bannerid=$bannerid" : '';

        if (empty($title)) {
            Util::jump_to("index.php?r=adm/setting/manage_banner$bannerRedirect&msg_code=ERR_TITLE_REQUIRED");
            exit;
        }

        if (!empty($link) && filter_var($link, FILTER_VALIDATE_URL) === false) {
            Util::jump_to("index.php?r=adm/setting/manage_banner$bannerRedirect&msg_code=ERR_INVALID_LINK");
            exit;
        }

        if (empty($bannerid)) {
            // Banner ID is empty, so the banner image is required
            if (empty($_FILES['image_path']['tmp_name'])) {
                Util::jump_to("index.php?r=adm/setting/manage_banner&msg_code=ERR_BANNER_REQUIRED");
                exit;
            }
            $banner_resp = $this->isValidBanner($_FILES['image_path']);
            if ($banner_resp !== 'SUCCESS') {
                Util::jump_to("index.php?r=adm/setting/manage_banner&msg_code=$banner_resp");
                exit;
            } else {
                $bannerFilename = $this->uploadbanner($_FILES['image_path'], $bannerid);
            }
        } else {
            $oldBannerData = $this->model->getBannerById($bannerid);
            $oldBannerFile = $oldBannerData['image_path'] ?? '';
            $path = (fsMethod()) ? \Tangerine365\lib\Get::cfg("fsfilepath") . '/common/banners/' :_files_ . '/common/banners/';

            // Banner ID is not empty, so the banner image is not required
            if (!empty($_FILES['image_path']['tmp_name'])) {
                $banner_resp = $this->isValidBanner($_FILES['image_path']);
                if ($banner_resp !== 'SUCCESS') {
                    Util::jump_to("index.php?r=adm/setting/manage_banner$bannerRedirect&msg_code=$banner_resp");
                    exit;
                } else {
                    $bannerFilename = $this->uploadbanner($_FILES['image_path']);
                    if (!empty($bannerFilename) && !empty($oldBannerFile)) {
                        if (is_file("$path$oldBannerFile")) {
                            unlink("$path$oldBannerFile");
                        }
                    }
                }
            }
        }

        if ($this->model->saveBanner($bannerid, $title, $bannerFilename, $link, $status)) {
            \Tangerine365\lib\Audit\AuditLog::record(empty($bannerid) ? 'Application Banner Creation' : 'Application Banner Edit', [
                'summary' => empty($bannerid) ? 'Application banner created' : 'Application banner updated',
                'event_type' => empty($bannerid) ? 'banner.created' : 'banner.updated',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('banner', empty($bannerid) ? null : $bannerid, $title, ['label' => 'Banner']),
                'context' => ['Link' => $link, 'Status' => $status, 'Image Replaced' => $bannerFilename !== '' ? 'yes' : 'no'],
            ]);
            Util::jump_to("index.php?r=adm/setting/banners&result=ok");
        } else {
            Util::jump_to("index.php?r=adm/setting/banners&result=err");
        }
    }

    public function uploadbanner($file, $bannerId = null)
    {
        require_once _base_ . '/lib/lib.upload.php';

        $bannerRedirect = $bannerId !== null ? "&bannerid=$bannerId" : '';

        if (!isset($file) || $file['tmp_name'] == '') {
            $msg_code = 'ERR_NO_FILE';
            Util::jump_to("index.php?r=adm/setting/manage_banner$bannerRedirect&msg_code=$msg_code");
            exit;
        }

        sl_open_fileoperations();
        $path = '/common/banners/';
        if(!fsMethod()){
            if (!is_dir(_files_ . $path)) {
                mkdir(_files_ . $path, 0777, true);
            }
        }
        $path = $path . (substr($path, -1) != '/' && substr($path, -1) != '\\' ? '/' : '');

        $bannerFile = $file['name'];
        $extension = strtolower(pathinfo($bannerFile, PATHINFO_EXTENSION));
        $filename = "footerbanner_" . time() . '.' . $extension;
        $scrFile = $file['tmp_name'];
        $dstFile = "$path$filename";
        $strategy = UploadStrategyFactory::getStrategy();
        $uploadResult = $strategy->upload($srcFile, $dstFile);
        if(!$uploadResult['success']){
            $msg_code = $uploadResult['message'];
            Util::jump_to("index.php?r=adm/setting/manage_banner$bannerRedirect&msg_code=$msg_code");
            exit;
        }

        return $filename;
    }

    public function isValidBanner($file)
    {
        $allowed_extensions = ['jpg', 'jpeg', 'png'];
        $bannerFile = $file['name'];
        $tmp_name = $file['tmp_name'];
        $extension = strtolower(pathinfo($bannerFile, PATHINFO_EXTENSION));

        if (!in_array($extension, $allowed_extensions)) {
            return 'ERR_INVALID_TYPE';
        }

        $maxFileSize = 2 * 1024 * 1024; // 2MB
        if ($file['size'] > $maxFileSize) {
            return 'ERR_FILE_TOO_LARGE';
        }

        list($width, $height) = getimagesize($tmp_name);
        if ($width > 1260 || $height > 162) {
            return 'ERR_DIMENSIONS_TOO_LARGE';
        }

        return 'SUCCESS';
    }

    public function getBanner()
    {
        $bannerId = Tangerine365\lib\Get::req('bannerid', DOTY_INT);
        $banner = $this->model->getBannerById($bannerId);

        echo $this->json->encode($banner);
        exit;
    }

    public function delete_banner()
    {
        $bannerId = Tangerine365\lib\Get::req('bannerid', DOTY_INT);

        $bannerData = $this->model->getBannerById($bannerId);
        if ($this->model->deleteBanner($bannerId)) {
            \Tangerine365\lib\Audit\AuditLog::record('Application Banner Deletion', [
                'summary' => 'Application banner deleted',
                'event_type' => 'banner.deleted',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('banner', $bannerId, is_array($bannerData) ? ($bannerData['title'] ?? null) : null, ['label' => 'Banner']),
            ]);
            Util::jump_to("index.php?r=adm/setting/banners&result=ok");
        } else {
            Util::jump_to("index.php?r=adm/setting/banners&result=err");
        }
    }

    public function resetAppearance()
    {
        $tenantConditions = getTenantSettingsQuery('core_setting');
        $query = "UPDATE core_setting SET param_value='' where pack IN('appearace_settings','logo_and_favicon','background_sett') AND param_name !='Reset_Appearance' $tenantConditions";

        sql_query($query);

        \Tangerine365\lib\Audit\AuditLog::record('Appearance Settings Reset', [
            'summary' => 'Appearance, logo/favicon and background settings reset to defaults',
            'event_type' => 'settings.updated',
            'category' => 'settings',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('settings', 'appearance', 'Appearance settings', ['label' => 'Settings']),
        ]);

        $this->clearTwigCache();
    }

    public function restore_user_courses()
    {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $courses = [];
        $uniqueUsers = [];
        $totalAssignments = 0;

        $queries = [
            "SELECT t.idUser, o.idCourse, 3 as courselevel FROM learning_commontrack t JOIN learning_organization o ON t.idReference = o.idOrg WHERE t.idUser IN (SELECT idst FROM core_user) AND NOT EXISTS (SELECT 1 FROM learning_courseuser cu WHERE cu.idUser = t.idUser AND cu.idCourse = o.idCourse)",
            "SELECT t.idUser, o.idCourse, 3 as courselevel FROM learning_scorm_items_track t JOIN learning_organization o ON t.idReference = o.idOrg WHERE t.idUser IN (SELECT idst FROM core_user) AND NOT EXISTS (SELECT 1 FROM learning_courseuser cu WHERE cu.idUser = t.idUser AND cu.idCourse = o.idCourse)"
        ];
        foreach ($queries as $query) {
            $res = sql_query($query);

            if ($res && sql_num_rows($res) > 0) {
                while ($row = sql_fetch_assoc($res)) {
                    $userId = $row['idUser'];
                    $courseId = $row['idCourse'];
                    $courseLevel = $row['courselevel'];

                    if (!isset($courses[$courseId])) {
                        $courses[$courseId] = [];
                    }

                    if (!isset($courses[$courseId][$userId])) {
                        $courses[$courseId][$userId] = $courseLevel;
                        $uniqueUsers[$userId] = true;
                    }
                }
            }
        }
        if (!empty($courses)) {
            foreach ($courses as $id_course => $user_selected) {
                $course_man = new Man_Course();

                $course_info = $course_man->getCourseInfo($id_course);

                if ($course_info['course_type'] !== 'classroom' && $course_info['course_edition'] == 0) {
                    $model = new SubscriptionAlms($id_course);

                    $course_info = $model->getCourseInfoForSubscription();

                    $can_subscribe = true;
                    $max_num_subscribe = $course_info['max_num_subscribe'];
                    $subscribe_method = $course_info['subscribe_method'];

                    if ($can_subscribe) {
                        $formaCourse = new Tangerine365Course($id_course);

                        $level_idst = $formaCourse->getCourseLevel($id_course);
                        if (count($level_idst) == 0 || $level_idst[1] == '') {
                            $level_idst = Tangerine365Course::createCourseLevel($id_course);
                        }

                        $waiting = 0;
                        $user_subscribed = [];
                        $user_waiting = [];
                        $limited_subscribe = false;
                        $max_subscribe = 0;
                        $direct_subscribe = true;


                        foreach ($user_selected as $id_user => $lv_sel) {
                            if ($lv_sel != 0) {
                                $model->_addToCourseGroup($level_idst[$lv_sel], $id_user);

                                if ($model->subscribeUser($id_user, $lv_sel, $waiting)) {
                                    $totalAssignments++;
                                } else {
                                    $acl_man->removeFromGroup($level_idst[$lv_sel], $id_user);
                                }
                            }
                        }
                    }
                }
            }
        }

        \Tangerine365\lib\Audit\AuditLog::record('Restore User Course Enrollments', [
            'summary' => 'Missing course enrollments restored from tracking data',
            'event_type' => 'enrollment.restored',
            'category' => 'enrollment',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('system', null, 'Course enrollments restore', ['label' => 'System']),
            'context' => ['Users Affected' => count($uniqueUsers), 'Enrollments Restored' => $totalAssignments],
        ]);

//        logDebugData([
//            'total_users' => count($uniqueUsers),
//            'total_assignments' => $totalAssignments
//        ],'Result',false,'admin');
    }

    public function restore_user_group_role(){
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $idst_user = Tangerine365\lib\Get::req('idst', DOTY_INT);
        $arrUserGroups = $acl_man->getGroupsContainer($idst_user);
        $allUserRoles = $acl_man->getRolesContainer($idst_user);

        $usersToUpdate = [];
        if(!empty($arrUserGroups)){
            $query = "select idst from core_user WHERE idst NOT IN (SELECT idstMember FROM core_group_members WHERE idst IN(".implode(',', $arrUserGroups)."))";
            $res = sql_query($query);

            if ($res && sql_num_rows($res) > 0) {
                while ($row = sql_fetch_assoc($res)) {
                    $usersToUpdate[] = $row['idst'];
                }
            }
        }

        if(!empty($usersToUpdate) && !empty($arrUserGroups)){
            $acl_man->addToGroups($arrUserGroups,$usersToUpdate);
            \Tangerine365\lib\Audit\AuditLog::record('Restore User Group Membership', [
                'summary' => 'Group memberships of a user copied to users missing them',
                'event_type' => 'group.members_added',
                'category' => 'user',
                'resource' => \Tangerine365\lib\Audit\AuditLog::user($idst_user),
                'context' => ['Groups' => count($arrUserGroups), 'Users Updated' => count($usersToUpdate)],
            ]);
        }


//        logDebugData(
//            [
//                'Total Groups '=>count($arrUserGroups),
//                'Total User updated'=>count($usersToUpdate)
//            ],'Groups updated',false,'admin');

    }

    public function ldaptest()
    {
        $steps = [];

        $respond = function (bool $success, array $steps) {
            echo $this->json->encode([
                'success' => $success,
                'steps' => $steps
            ]);
            exit;
        };

        $ldap_host = trim(Tangerine365\lib\Get::req('ldap_host', DOTY_STRING));
        $ldap_port = (int)Tangerine365\lib\Get::req('ldap_port', DOTY_INT);
        $base_dn = trim(Tangerine365\lib\Get::req('base_dn', DOTY_STRING));
        $bind_dn = trim(Tangerine365\lib\Get::req('bind_dn', DOTY_STRING));
        $bind_password = Tangerine365\lib\Get::req('bind_password', DOTY_STRING);
        $ldap_uid = trim(Tangerine365\lib\Get::req('ldap_uid', DOTY_STRING));
        $test_user = trim(Tangerine365\lib\Get::req('test_user', DOTY_STRING));

        if ($ldap_host === '') {
            $respond(false, [
                ['ok' => false, 'label' => 'LDAP host is empty']
            ]);
        }

        if (!str_starts_with($ldap_host, 'ldap://') && !str_starts_with($ldap_host, 'ldaps://')) {
            $ldap_host = 'ldap://' . $ldap_host;
        }

        // 1. Connect
        $ldap_conn = @ldap_connect($ldap_host, $ldap_port ?: 389);
        if (!$ldap_conn) {
            $respond(false, [
                ['ok' => false, 'label' => 'LDAP connect failed']
            ]);
        }
        ldap_set_option($ldap_conn, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($ldap_conn, LDAP_OPT_REFERRALS, 0);
        ldap_set_option($ldap_conn, LDAP_OPT_NETWORK_TIMEOUT, 5);

        $steps[] = ['ok' => true, 'label' => 'Connected to LDAP server'];

        // 2. Bind (service account)
        if (!@ldap_bind($ldap_conn, $bind_dn, $bind_password)) {
            $steps[] = [
                'ok' => false,
                'label' => 'Bind failed: ' . ldap_error($ldap_conn)
            ];
            ldap_unbind($ldap_conn);
            $respond(false, $steps);
        }

        $steps[] = ['ok' => true, 'label' => 'Service bind successful'];

        // 3. Filter
        if ($test_user !== '') {
            $filter = sprintf(
                '(%s=%s)',
                $ldap_uid,
                ldap_escape($test_user, '', LDAP_ESCAPE_FILTER)
            );

            $steps[] = ['ok' => true, 'label' => 'Using test user filter'];
        } else {
            $filter = '(objectClass=person)';
            $steps[] = ['ok' => true, 'label' => 'Using base DN sanity search'];
        }

        // 4. Search
        $search = @ldap_search(
            $ldap_conn,
            $base_dn,
            $filter,
            []
        );

        if ($search === false) {
            $steps[] = [
                'ok' => false,
                'label' => 'Search failed: ' . ldap_error($ldap_conn)
            ];
            ldap_unbind($ldap_conn);
            $respond(false, $steps);
        }

        $count = ldap_count_entries($ldap_conn, $search);

        if ($count === 0) {
            $steps[] = [
                'ok' => false,
                'label' => 'Search returned 0 entries'
            ];
            ldap_unbind($ldap_conn);
            $respond(true, $steps);
        }

        // 5. Normalize full attributes
        $entries = ldap_get_entries($ldap_conn, $search);
        $entry = $entries[0];

        // LDAP_TEST_SHOW_ALL_ATTRIBUTES=true in .env: every attribute the directory returned for the entry (to find where a
        // value such as the staff id lives). Off by default: only the attributes in $ATTR_WHITELIST
        $SHOW_ALL_ATTRIBUTES = filter_var(\EnvUtil::getEnv('LDAP_TEST_SHOW_ALL_ATTRIBUTES'), FILTER_VALIDATE_BOOLEAN);

        $ATTR_WHITELIST = [
            'dn',
            'cn',
            'givenname',
            'sn',
            'displayname',
            'samaccountname',
            'userprincipalname',
            'mail',
            'useraccountcontrol',
            'accountexpires',
            'description',
            'whencreated',
            'whenchanged',
            'lastlogontimestamp',
            'memberof',
        ];

        // ldap_get_entries lists the attribute names of the entry at its numeric indexes (lower-cased)
        $attrNames = $ATTR_WHITELIST;
        if ($SHOW_ALL_ATTRIBUTES) {
            $attrNames = [];
            for ($a = 0; $a < ($entry['count'] ?? 0); $a++) {
                $attrNames[] = $entry[$a];
            }
            sort($attrNames);
        }

        $filteredAttrs = [];

        foreach ($attrNames as $attr) {
            $key = strtolower($attr);

            // credentials are never echoed
            if (!isset($entry[$key]) || !is_array($entry[$key]) || in_array($key, ['userpassword', 'unicodepwd'], true)) {
                continue;
            }

            $values = [];
            for ($i = 0; $i < ($entry[$key]['count'] ?? 0); $i++) {
                if (is_string($entry[$key][$i])) {
                    // binary values (objectGUID, objectSid, thumbnailPhoto) are not valid UTF-8 and would break the JSON answer
                    $values[] = mb_check_encoding($entry[$key][$i], 'UTF-8')
                        ? $entry[$key][$i]
                        : '[binary] ' . bin2hex(substr($entry[$key][$i], 0, 32));
                }
            }

            if (!empty($values)) {
                $filteredAttrs[$attr] = $values;
            }
        }

        $steps[] = [
            'ok' => true,
            'label' => 'Search OK (' . $count . ' user(s) found)',
            'data' => [
                'dn' => $entry['dn'] ?? null,
                'attributes' => $filteredAttrs
            ]
        ];
        ldap_unbind($ldap_conn);

        $respond(true, $steps);
    }
}
