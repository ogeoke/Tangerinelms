<?php
defined('IN_FORMA') or exit('Direct access is forbidden');
include_once _plugins_ . '/Tangerine365Logger/Features/Events/LoggerEvent.php';
include_once _plugins_ . '/Tangerine365Logger/Features/lib/AuditLogTabState.php';
include_once _plugins_ . '/Tangerine365Logger/Features/lib/AuditLogPresenter.php';

class LmsloggerAlmsController extends AlmsController
{
    public const mod_name = 'lmslogger';
    protected $model;
    protected $cssPath;
    protected $jsPath;

    public function init()
    {
        $this->model = new LmsloggerAlms();
        $base = \FormaLms\lib\Get::rel_path('base') . '/plugins/Tangerine365Logger/Features/appLms/admin/views/lmslogger/';
        $this->cssPath = $base . 'lmslogger.css?v=1.2.0';
        $this->jsPath = $base . 'lmslogger.js?v=1.2.0';
    }

    public function viewPath()
    {
        return _plugins_ . '/Tangerine365Logger/Features/appLms/admin/views';
    }

    private function specialUser()
    {
        return in_array(\FormaLms\lib\FormaUser::getCurrentUser()->getUserId(), getSpecialUsersArray());
    }

    private function e($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }

    private function filters()
    {
        return [
            'search' => \FormaLms\lib\Get::req('search', DOTY_MIXED, ''), 'userid' => \FormaLms\lib\Get::req('userid', DOTY_MIXED, ''),
            'action' => \FormaLms\lib\Get::req('action', DOTY_MIXED, ''), 'ip' => \FormaLms\lib\Get::req('ip', DOTY_MIXED, ''),
            'severity' => \FormaLms\lib\Get::req('severity', DOTY_ALPHANUM, ''), 'start_date' => \FormaLms\lib\Get::req('start_date', DOTY_MIXED, ''),
            'end_date' => \FormaLms\lib\Get::req('end_date', DOTY_MIXED, ''),
        ];
    }

    public function show()
    {
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);
        switch (\FormaLms\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'ok':
                UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
                break;
            case 'err':
                UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard'));
                break;
        }
        $showSystem = $this->specialUser();
        $tabState = AuditLogTabState::resolve(
            \FormaLms\lib\Get::req('active_tab', DOTY_ALPHANUM, 'activitylogs'),
            $showSystem
        );
        $tab = $tabState['active_tab'];
        $type = $tabState['log_type'];
        $filters = $this->filters();
        $actions = $this->model->getLogActions($tabState['log_type_id']);
        if ($filters['action'] !== '' && !in_array($filters['action'], $actions, true)) {
            $filters['action'] = '';
        }
        $limit = \FormaLms\lib\Get::req('limit', DOTY_INT, 25);
        $page = \FormaLms\lib\Get::req('page', DOTY_INT, 1);
        $sort = \FormaLms\lib\Get::req('sort', DOTY_ALPHANUM, 'created_at');
        $direction = \FormaLms\lib\Get::req('direction', DOTY_ALPHANUM, 'desc');
        $logs = $this->model->getAuditLogs($type, $filters, $page, $limit, $sort, $direction);
        $this->render('show', ['logrecords' => $logs, 'statistics' => $this->model->getStatistics(), 'actionsArr' => $actions,
            'filters' => $filters, 'active_tab' => $tab, 'showSystemLogs' => $showSystem, 'sort' => $sort, 'direction' => $direction]);
    }

    public function createLog($info = [])
    {
        require_once \FormaLms\lib\Forma::inc(_plugins_ . '/Tangerine365Logger/Features/lib/lib.clientinfo.php');
        $client = ClientInfo::getClientInfo();
        $current = \FormaLms\lib\FormaUser::getCurrentUser()->getUserId() ?? '';
        $userid = $current;
        if ($userid === '' || strtolower((string)$userid) === '/anonymous' || strtolower((string)$userid) === 'anonymous') $userid = $info['userid'] ?? '';
        if ($userid === '' || empty($info['action'])) return false;
        $trace = $info['debuginfo'] ?? debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 4);
        $debug = [];
        if (is_array($trace)) foreach ($trace as $item) $debug[] = 'File: ' . ($item['file'] ?? 'Unknown') . ', (Line: ' . ($item['line'] ?? 'Unknown') . '), Function: ' . (($item['class'] ?? '') . ($item['type'] ?? '') . ($item['function'] ?? 'Unknown'));
        else $debug[] = (string)$trace;
        if (!empty($info['parsed_query'])) $debug[] = 'Parsed Query: ' . $info['parsed_query'];
        if (!empty($info['other_info'])) $debug[] = 'Other Info: ' . $info['other_info'];
        if (!empty($info['exception']) && $info['exception'] instanceof Throwable) $debug[] = 'Exception: ' . $info['exception']->getMessage() . "\n" . $info['exception']->getTraceAsString();
        $data = array_merge($client, [
            'logtype' => $info['logtype'] ?? 'activity', 'userid' => $userid, 'action' => $info['action'], 'detail' => $info['details'] ?? '',
            'url' => $info['page_url'] ?? ($_SERVER['HTTP_REFERER'] ?? ''), 'originatingfile' => $info['originating_file'] ?? ($_SERVER['SCRIPT_FILENAME'] ?? ''),
            'debuginfo' => 'Date: ' . date('Y-m-d H:i:s') . "\n" . implode("\n", $debug), 'severity' => $info['severity'] ?? '',
            'event_type' => $info['event_type'] ?? '', 'category' => $info['category'] ?? '', 'metadata' => $this->metadataFor($info['metadata'] ?? null),
        ]);
        return $this->model->insLogRecord($data);
    }

    /**
     * Normalises event metadata to JSON, redacting sensitive keys as a second
     * line of defence for callers that do not go through AuditLog.
     */
    private function metadataFor($metadata)
    {
        if (is_string($metadata)) {
            $decoded = trim($metadata) === '' ? [] : json_decode($metadata, true);
            if (!is_array($decoded)) return '';
            $metadata = $decoded;
        }
        if (!is_array($metadata) || !$metadata) return '';
        return \FormaLms\lib\Audit\AuditLog::encodeMetadata(\FormaLms\lib\Audit\AuditLog::sanitize($metadata));
    }

    private function presentation(array $log)
    {
        $view = AuditLogPresenter::present($log);
        return [
            'result' => $view['result'], 'result_label' => $view['result_label'], 'summary' => $view['summary'],
            'resource_title' => $view['resource_title'], 'resource_type' => (string)($view['resource']['label'] ?? ''),
            'resource_fields' => $view['resource_fields'], 'related_label' => $view['related_label'], 'related' => $view['related'],
            'related_total' => $view['related_total'], 'changes' => $view['changes'], 'context' => $view['context'],
        ];
    }

    private function requestedLog()
    {
        $log = $this->model->getLogById(\FormaLms\lib\Get::req('id', DOTY_INT, 0));
        if (!$log || ($log['logtype'] === 'system' && !$this->specialUser())) return null;
        return $log;
    }

    public function viewlog()
    {
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);
        $log = $this->requestedLog();
        if (!$log) {
            Util::jump_to('index.php?r=alms/lmslogger/show&result=err');
            return;
        }
        $this->render('viewlog', ['logDetails' => $log, 'presentation' => AuditLogPresenter::present($log), 'view' => true]);
    }

    public function logdetails()
    {
        $log = $this->requestedLog();
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store, private');
        if (!$log) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'message' => 'Unable to load log details.']);
            exit;
        }

        echo json_encode([
            'ok' => true,
            'log' => [
                'id' => (int)$log['id'],
                'action' => (string)($log['action'] ?? ''),
                'logtype' => (string)($log['logtype'] ?? 'activity'),
                'severity' => (string)($log['severity'] ?? 'info'),
                'event_type' => (string)($log['event_type'] ?? ''),
                'category' => (string)($log['category'] ?? ''),
                'userid' => (string)($log['userid'] ?? ''),
                'ip' => (string)($log['ip'] ?? ''),
                'browser' => (string)($log['browser'] ?? ''),
                'osplatform' => (string)($log['osplatform'] ?? ''),
                'date' => !empty($log['created_at']) ? \Format::date($log['created_at'], 'datetime', true) : '',
                'url' => (string)($log['url'] ?? ''),
                'originatingfile' => (string)($log['originatingfile'] ?? ''),
                'detail' => AuditLogPresenter::present($log)['description'],
                'debuginfo' => preg_replace('/<br\s*\/?>/i', "\n", stripslashes((string)($log['debuginfo'] ?? ''))),
                'presentation' => $this->presentation($log),
                'pdf_url' => 'index.php?r=alms/lmslogger/downloadlog&id=' . (int)$log['id'],
                'text_url' => 'index.php?r=alms/lmslogger/exportlogtext&id=' . (int)$log['id'],
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    private function textFor(array $log)
    {
        return AuditLogPresenter::toText($log);
    }

    public function exportlogtext()
    {
        $log = $this->requestedLog();
        if (!$log) {
            Util::jump_to('index.php?r=alms/lmslogger/show&result=err');
            return;
        }
        @ob_end_clean();
        $name = 'auditlog_' . (int)$log['id'] . '_' . date('Ymd_His') . '.txt';
        header('Content-Type: text/plain; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        echo $this->textFor($log);
        exit;
    }

    public function downloadlog()
    {
        $log = $this->requestedLog();
        if (!$log) {
            Util::jump_to('index.php?r=alms/lmslogger/show&result=err');
            return;
        }
        require_once \FormaLms\lib\Forma::inc(_base_ . '/lib/pdf/lib.pdf.php');
        // TCPDF renders <pre> in its core Courier font, which has no arrow glyph
        $html = '<h1>Audit Log Details</h1><pre style="white-space:pre-wrap">' . $this->e(str_replace('→', '->', $this->textFor($log))) . '</pre>';
        $pdf = new PDF('P');
        $pdf->SetFont('dejavusans', '', 10);
        $pdf->SetMargins(10, 10, 10);
        $pdf->getPdf($html, 'auditlog_' . (int)$log['id'] . '_' . date('Ymd_His'), '', false, false, false);
        exit;
    }

    public function exportcsv()
    {
        $tab = \FormaLms\lib\Get::req('active_tab', DOTY_ALPHANUM, 'activitylogs');
        if ($tab === 'systemlogs' && !$this->specialUser()) $tab = 'activitylogs';
        $logs = $this->model->getAuditLogs($tab === 'systemlogs' ? 'system' : 'activity', $this->filters(), \FormaLms\lib\Get::req('page', DOTY_INT, 1), \FormaLms\lib\Get::req('limit', DOTY_INT, 25));
        @ob_end_clean();
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="auditlogs_' . date('Ymd_His') . '.csv"');
        $out = fopen('php://output', 'wb');
        fputcsv($out, ['Date', 'User', 'Action', 'Resource', 'IP Address', 'URL', 'Status']);
        foreach ($logs['data'] as $row) fputcsv($out, [$row['created_at'], $row['userid'], $row['action'], AuditLogPresenter::resourceSummary($row), $row['ip'], $row['url'], $row['severity']]);
        fclose($out);
        exit;
    }

    public function clearlog()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !$this->specialUser()) {
            Util::jump_to('index.php?r=alms/lmslogger/show&active_tab=systemlogs&result=err');
            return;
        }
        $ok = $this->model->clearSystemLogs();
        Util::jump_to('index.php?r=alms/lmslogger/show&active_tab=systemlogs&result=' . ($ok ? 'ok' : 'err'));
    }
}
