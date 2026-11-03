<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2022 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden');


class RegcodemanAlmsController extends AlmsController
{
    protected Services_JSON $json;
    protected RegcodemanAlms $model;
    protected $queryString;
    protected $requestObj;
    protected $sessionPrefix;

    protected $cssPath;
    protected $jsPath;

    public function init()
    {
        $this->model = new RegcodemanAlms();
        $this->json = new Services_JSON();
        $this->requestObj = $this->request->request->all();
        $this->queryString = $this->request->query->all();
        $this->sessionPrefix = 'regcodeman';

        $this->cssPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/RegCodeManager/Features/appLms/admin/views/regcodeman/regcodeman.css?v=' . time();
        $this->jsPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/RegCodeManager/Features/appLms/admin/views/regcodeman/regcodeman.js?v=' . time();

        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);
    }

    /**
     * Return the path to the views.
     *
     * @return string
     */
    public function viewPath()
    {
        return _plugins_ . '/RegCodeManager/Features/appLms/admin/views';
    }

    protected function _setSessionValue($index, $value)
    {
        $this->session->set($this->sessionPrefix . '_' . $index, $value);
        $this->session->save();
    }

    protected function _removeSessionValue($index)
    {
        $this->session->remove($this->sessionPrefix . '_' . $index);
        $this->session->save();
    }

    protected function _getSessionValue($index, $default = false)
    {
        if (!$this->session->has($this->sessionPrefix . '_' . $index)) {
            $this->session->set($this->sessionPrefix . '_' . $index, $default);
            $this->session->save();
        }

        return $this->session->get($this->sessionPrefix . '_' . $index);
    }

    protected function _issetSessionValue($index)
    {
        return $this->session->has($this->sessionPrefix . '_' . $index);
    }

    protected function _saveUploadReport($report)
    {
        $this->_setSessionValue('upload_report', $report);
    }

    private function handleMessages(): array
    {
        $msg = \Tangerine365\lib\Get::req('res', DOTY_ALPHANUM, '');
        $messages = [];

        switch (strtolower($msg)) {
            case 'ok':
                $messages[] = ['type' => 'success', 'message' => \Lang::t('_OPERATION_SUCCESS', 'standard')];
                break;
            case 'err':
                $messages[] = ['type' => 'danger', 'message' => \Lang::t('_OPERATION_FAILURE', 'standard')];
                break;
            case 'no_email':
                $messages[] = ['type' => 'danger', 'message' => 'User email is required'];
                break;
            case 'code_exists':
                $messages[] = ['type' => 'danger', 'message' => 'A registration code already exists for this email.'];
                break;
            case 'invalid_file_type':
                $messages[] = ['type' => 'danger', 'message' => 'Invalid file type. Only .csv files are accepted.'];
                break;
            case 'not_found':
                $messages[] = ['type' => 'danger', 'message' => 'CSV file not found or unreadable.'];
                break;
            case 'invalid_file':
                $messages[] = ['type' => 'danger', 'message' => 'The uploaded filetype is invalid. Please try again.'];
                break;
            case 'no_file':
                $messages[] = ['type' => 'danger', 'message' => 'No upload file provided. Please try again.'];
                break;
            case 'bulk_done':
                $message = 'Bulk upload completed.';
                if (!empty($this->_getSessionValue('upload_report'))) {
                    $message .= ' <a href="index.php?r=alms/regcodeman/downloadReport" class="forma-button">Download Report</a>';
                }
                $messages[] = ['type' => 'success', 'message' => $message];
                break;
        }

        return $messages;
    }

    public function showTask()
    {
        $messages = $this->handleMessages();

        $page = Tangerine365\lib\Get::req('page', DOTY_INT, 1);

        $codeList = $this->model->getCodeList($page);

        $params = [
            'codeList' => $codeList['records'],
            'pagination' => $codeList['pagination'],
            'messages' => $messages,
        ];

        $this->render('show', $params);
    }

    public function downloadReportTask()
    {
        $data = $this->_getSessionValue('upload_report');
        $this->_removeSessionValue('upload_report');

        if (empty($data)) {
            Util::jump_to("index.php?r=alms/regcodeman/show&res=no_data");
            return;
        }

        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="bulk_upload_report.csv"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');
        fputcsv($output, ['Email', 'Status', 'Code', 'Message']);

        foreach ($data as $row) {
            fputcsv($output, [
                $row['email'] ?? '',
                $row['status'] ?? '',
                $row['code'] ?? '',
                $row['message'] ?? ''
            ]);
        }

        fclose($output);
        exit;
    }

    public function generateTask()
    {
        $email = Tangerine365\lib\Get::req('email', DOTY_STRING, null);
        $sendEmail = isset($_POST['send_email']);
        $expiresAt = $_POST['expires_at'];

        if (empty($email)) {
            Util::jump_to("index.php?r=alms/regcodeman/show&res=no_email");
            return;
        }

        $result = $this->model->generateCode($email, $sendEmail, $expiresAt);

        // the generated code value is never logged
        \Tangerine365\lib\Audit\AuditLog::record('Registration Code Generation', [
            'summary' => $result === true ? 'Registration code generated for an email address' : 'Registration code generation failed',
            'event_type' => 'registration_code.created',
            'category' => 'settings',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('registration_code', null, $email, ['label' => 'Registration Code']),
            'context' => ['Email Sent' => $sendEmail ? 'yes' : 'no', 'Expires At' => (string) $expiresAt, 'Outcome' => is_string($result) ? $result : ($result === true ? 'created' : 'failed')],
            'result' => $result === true ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
        ]);

        if ($result === true) {
            Util::jump_to("index.php?r=alms/regcodeman/show&res=ok");
        } elseif ($result === 'code_exists') {
            Util::jump_to("index.php?r=alms/regcodeman/show&res=code_exists");
        } else {
            Util::jump_to("index.php?r=alms/regcodeman/show&res=err");
        }
    }

    public function bulkgenerateTask()
    {
        $sendEmail = isset($_POST['send_email']);
        $expiresAt = $_POST['expires_at'];
        $csvFile = $_FILES['csv_file'];
        $csvFilePath = $csvFile['tmp_name'];
        $base_url = "index.php?r=alms/regcodeman/show";

        if (empty($csvFile['name'])) {
            Util::jump_to($base_url . '&res=no_file');
        } elseif (!file_exists($csvFilePath) || !is_readable($csvFilePath)) {
            Util::jump_to($base_url . '&res=not_found');
        } elseif (!Validator::validateCSV($csvFilePath)) {
            Util::jump_to($base_url . '&res=invalid_file');
        } else {
            $result = $this->model->bulkGenerateFromCSV($csvFilePath, $sendEmail, $expiresAt);
            \Tangerine365\lib\Audit\AuditLog::record('Registration Codes Bulk Generation', [
                'summary' => 'Registration codes generated from a CSV file',
                'event_type' => 'registration_code.created',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('registration_code', null, 'Bulk generation', ['label' => 'Registration Code']),
                'context' => ['File' => (string) $csvFile['name'], 'Email Sent' => $sendEmail ? 'yes' : 'no', 'Expires At' => (string) $expiresAt],
            ]);
            $this->_saveUploadReport($result);
            Util::jump_to($base_url . '&res=bulk_done');
        }
    }

    public function deleteTask()
    {
        $id = Tangerine365\lib\Get::req('id', DOTY_INT, '');

        $res = $this->model->deleteCode($id);

        if ($res) {
            \Tangerine365\lib\Audit\AuditLog::record('Registration Code Deletion', [
                'summary' => 'Registration code deleted',
                'event_type' => 'registration_code.deleted',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('registration_code', $id, null, ['label' => 'Registration Code']),
            ]);
        }

        Util::jump_to("index.php?r=alms/regcodeman/show&res=" . ($res ? 'ok' : 'err'));
    }

    public function processTask()
    {
        $action = Tangerine365\lib\Get::req('form_action', DOTY_STRING, null);

        switch ($action) {
            case 'resend_code':
                $selected_ids = Tangerine365\lib\Get::req('selected_ids', DOTY_MIXED, []);
                $res = $this->model->resendCode($selected_ids);

                \Tangerine365\lib\Audit\AuditLog::record('Registration Code Resend', [
                    'summary' => $res ? 'Registration codes resent by email' : 'Resending registration codes failed',
                    'event_type' => 'registration_code.resent',
                    'category' => 'settings',
                    'resource' => \Tangerine365\lib\Audit\AuditLog::resource('registration_code', null, 'Selected codes', ['label' => 'Registration Code']),
                    'context' => ['Codes' => is_array($selected_ids) ? count($selected_ids) : 1],
                    'result' => $res ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
                ]);

                Util::jump_to("index.php?r=alms/regcodeman/show&res=" . ($res ? 'ok' : 'err'));
                return;

            case 'delete_selected':
                $selected_ids = Tangerine365\lib\Get::req('selected_ids', DOTY_MIXED, []);
                $res = $this->model->deleteCode($selected_ids);

                if ($res) {
                    \Tangerine365\lib\Audit\AuditLog::record('Registration Codes Deletion', [
                        'summary' => 'Registration codes deleted',
                        'event_type' => 'registration_code.deleted',
                        'category' => 'settings',
                        'resource' => \Tangerine365\lib\Audit\AuditLog::resource('registration_code', null, 'Selected codes', ['label' => 'Registration Code']),
                        'context' => ['Codes' => is_array($selected_ids) ? count($selected_ids) : 1],
                    ]);
                }

                Util::jump_to("index.php?r=alms/regcodeman/show&res=" . ($res ? 'ok' : 'err'));
                return;
        }

        Util::jump_to("index.php?r=alms/regcodeman/show");
    }

    public function resendTask()
    {
        $id = Tangerine365\lib\Get::req('id', DOTY_INT, null);

        if ($id === null) {
            Util::jump_to("index.php?r=alms/regcodeman/show&res=err");
            return;
        }

        $res = $this->model->resendCode([$id]);

        \Tangerine365\lib\Audit\AuditLog::record('Registration Code Resend', [
            'summary' => $res ? 'Registration code resent by email' : 'Resending a registration code failed',
            'event_type' => 'registration_code.resent',
            'category' => 'settings',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('registration_code', $id, null, ['label' => 'Registration Code']),
            'result' => $res ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
        ]);

        Util::jump_to("index.php?r=alms/regcodeman/show&res=" . ($res ? 'ok' : 'err'));
    }


    public function exportcsv()
    {
        $codes = $this->model->getAllCodes();

        $filename = 'registration_codes_export.csv';

        \Tangerine365\lib\Audit\AuditLog::record('Registration Codes Export', [
            'summary' => 'Registration codes exported to CSV',
            'event_type' => 'registration_code.exported',
            'category' => 'settings',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('registration_code', null, 'Registration codes export', ['label' => 'Registration Code']),
            'context' => ['Codes Exported' => is_array($codes) ? count($codes) : 0],
        ]);

        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');

        fputcsv($output, ['Email', 'Code', 'Used', 'Expires At', 'Created At']);

        foreach ($codes as $code) {
            fputcsv($output, [
                $code['email'] ?? '',
                $code['code'] ?? '',
                $code['used'] ? 'Yes' : 'No',
                !empty($code['expires_at']) ? date('Y-m-d H:i:s', strtotime($code['expires_at'])) : '',
                !empty($code['created_at']) ? date('Y-m-d H:i:s', strtotime($code['created_at'])) : '',
            ]);
        }

        fclose($output);
        exit;
    }
}
