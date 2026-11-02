<?php

/*
 * Emaillogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden');
require_once _plugins_ . '/Emaillogger/lib/EmailLogRedactor.php';

use Plugin\Emaillogger\EmailLogRedactor;

class EmailloggerAlmsController extends AlmsController
{
    public const mod_name = 'emaillogger';
    private const PAGE_SIZE = 20;

    protected $model;

    public function init()
    {
        // Enforces the "view" Administrator Profile permission for every action, AJAX included.
        parent::init();
        $this->model = new EmailloggerAlms();
    }

    /**
     * Return the path to the views.
     *
     * @return string
     */
    public function viewPath()
    {
        return _plugins_ . '/Emaillogger/Features/appLms/admin/views';
    }

    /**
     * Administrator Profile permission /lms/admin/emaillogger/<token>
     * (see Plugin::ADMIN_PERMISSIONS). Super admins always pass.
     */
    private function can(string $token): bool
    {
        return checkPerm($token, true, self::mod_name, 'lms');
    }

    /** Filters, paging and sorting taken from the request (GET for the list, POST for actions). */
    private function listState(): array
    {
        $filters = EmailloggerAlms::normaliseFilters(array_map(static function ($key) {
            return Tangerine365\lib\Get::req($key, DOTY_STRING, '');
        }, array_combine(array_keys(EmailloggerAlms::FILTERS), array_keys(EmailloggerAlms::FILTERS))));
        $sort = Tangerine365\lib\Get::req('sort', DOTY_ALPHANUM, 'sent_at');

        return [
            'filters' => $filters,
            'page' => max(1, Tangerine365\lib\Get::req('page', DOTY_INT, 1)),
            'sort' => in_array($sort, EmailloggerAlms::SORTABLE, true) ? $sort : 'sent_at',
            'direction' => Tangerine365\lib\Get::req('direction', DOTY_ALPHANUM, 'desc') === 'asc' ? 'asc' : 'desc',
        ];
    }

    private function backToList(string $result): void
    {
        $state = $this->listState();
        $query = array_filter($state['filters'], 'strlen') + ['page' => $state['page'], 'sort' => $state['sort'], 'direction' => $state['direction'], 'result' => $result];
        Util::jump_to('index.php?r=alms/emaillogger/show&' . http_build_query($query, '', '&'));
    }

    /** State-changing actions must be POSTed with the session signature. */
    private function isAuthenticPost(): bool
    {
        $signature = (string)Tangerine365\lib\Get::req('authentic_request', DOTY_STRING, '');

        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $signature !== '' && hash_equals((string)Util::getSignature(), $signature);
    }

    public function show()
    {
        foreach (['css', 'js'] as $type) {
            $file = '/plugins/Emaillogger/Features/appLms/admin/views/emaillogger/lmslogger.' . $type;
            $url = Tangerine365\lib\Get::rel_path('base') . $file . '?v=' . filemtime(_base_ . $file);
            $type === 'css' ? Util::get_css($url, true, true) : Util::get_js($url, true, true);
        }

        switch (Tangerine365\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'deleted':
                UIFeedback::info(Lang::t('_EL_DELETED', 'emaillogger'));
                break;
            case 'ok':
                UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
                break;
            case 'err':
                UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard'));
                break;
            case 'err_resend':
                UIFeedback::error(Lang::t('_EL_RESEND_FAILED', 'emaillogger'));
                break;
            case 'denied':
                UIFeedback::error(Lang::t('_EL_NO_PERMISSION', 'emaillogger'));
                break;
        }

        $state = $this->listState();
        $logs = $this->model->getLogs($state['filters'], $state['page'], self::PAGE_SIZE, $state['sort'], $state['direction']);
        // Subjects and errors can carry codes ("Your OTP is 1234"); the table only ever shows redacted values.
        foreach ($logs['records'] as &$log) {
            $log['subject'] = EmailLogRedactor::redact($log['subject']);
            $log['error_message'] = EmailLogRedactor::redact($log['error_message']);
        }
        unset($log);

        $this->render('show', $state + $logs + [
            'canDelete' => $this->can('del'),
            'canResend' => $this->can('resend'),
            'lastUpdated' => Format::date(date('Y-m-d H:i:s'), 'datetime', true),
        ]);
    }

    public function delete()
    {
        if (!$this->isAuthenticPost() || !$this->can('del')) {
            $this->backToList('denied');
            return;
        }

        $id = Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        $log = $this->model->getLogById($id); // read before deleting, for the audit trail
        $ok = $this->model->deleteLog($id);
        $this->auditEmailLog('Email Log Deleted', $ok ? 'Email log entry deleted' : 'Email log deletion failed', 'emaillog.deleted', $id, $log, $ok);
        $this->backToList($ok ? 'deleted' : 'err');
    }

    /**
     * Audits an action on one email log entry. Only id and recipient are recorded, never subject or body.
     */
    private function auditEmailLog($action, $summary, $eventType, $id, array $log, $ok, array $context = [])
    {
        \Tangerine365\lib\Audit\AuditLog::record($action, [
            'summary' => $summary,
            'event_type' => $eventType,
            'category' => 'security',
            'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('email_log', (int)$id, $log['recipient'] ?? null, ['label' => 'Email Log']),
            'context' => $context + array_filter(['Originally Sent' => $log['sent_at'] ?? $log['created_at'] ?? '']),
        ]);
    }

    public function resend()
    {
        if (!$this->isAuthenticPost() || !$this->can('resend')) {
            $this->backToList('denied');
            return;
        }

        $id = Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        $result = $this->model->resendMail($id);
        $this->auditEmailLog('Email Resent', $result === 1 ? 'Logged email resent' : 'Resending logged email failed', 'emaillog.resent', $id, $this->model->getLogById($id), $result === 1);
        switch ($result) {
            case 1:
                $this->backToList('ok');
                break;
            case 2:
                $this->backToList('err_resend');
                break;
            default:
                $this->backToList('err');
        }
    }

    /**
     * Preview data for one log. Everything returned is redacted server-side; HTML bodies are also purified
     * and rendered by the page in a sandboxed iframe.
     */
    public function getLog()
    {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store, private');

        $log = $this->model->getLogById(Tangerine365\lib\Get::req('id', DOTY_INT, 0));
        if (!$log) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => Lang::t('_EL_LOAD_FAILED', 'emaillogger')]);
            exit;
        }

        echo json_encode(['success' => true, 'data' => $this->previewData($log)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    private function previewData(array $log): array
    {
        $extra = EmailloggerAlms::decodeExtra($log['extra']);
        $params = is_array($extra['params'] ?? null) ? $extra['params'] : [];
        unset($params['mailLoggerId']);
        $body = (string)$log['body'];
        $isHtml = array_key_exists('is_html', $params) ? (bool)$params['is_html'] : $body !== strip_tags($body);
        $body = EmailLogRedactor::redact($body, $isHtml);

        $additional = $params;
        $attachments = array_map(static function ($file) {
            return basename(is_string($file) ? $file : '');
        }, is_array($extra['attachments'] ?? null) ? $extra['attachments'] : []);
        if ($attachments) {
            $additional['attachments'] = implode(', ', $attachments);
        }
        $additional['log_id'] = (int)$log['id'];
        if (!empty($log['updated_at']) && $log['updated_at'] !== $log['created_at']) {
            $additional['updated_at'] = Format::date($log['updated_at'], 'datetime', true);
        }

        return [
            'id' => (int)$log['id'],
            'recipient' => (string)$log['recipient'],
            'sender' => (string)$log['sender'],
            'subject' => EmailLogRedactor::redact($log['subject']),
            'sent_at' => !empty($log['sent_at']) ? Format::date($log['sent_at'], 'datetime', true) : '',
            'status' => $log['status'] === 'success' ? 'success' : 'failed',
            'error_message' => EmailLogRedactor::redact($log['error_message']),
            'is_html' => $isHtml,
            'body' => $isHtml ? $this->purify($body) : $body,
            'additional' => EmailLogRedactor::redactValue($additional),
        ];
    }

    /**
     * Strips scripts, event handlers, forms, frames and javascript: URLs. Remote images are kept here and
     * blocked by the preview iframe's CSP until the administrator chooses to load them.
     */
    private function purify(string $html): string
    {
        $config = HTMLPurifier_Config::createDefault();
        $config->set('Cache.DefinitionImpl', null);
        $config->set('HTML.TidyLevel', 'none');
        $config->set('CSS.AllowTricky', true);
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);

        return (new HTMLPurifier($config))->purify($html);
    }
}
