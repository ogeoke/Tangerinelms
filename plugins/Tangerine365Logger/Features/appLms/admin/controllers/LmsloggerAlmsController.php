<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden');

include _plugins_ . '/Tangerine365Logger/Features/Events/LoggerEvent.php';

class LmsloggerAlmsController extends AlmsController
{
    public const mod_name = 'lmslogger';

    protected $model;
    protected $queryString;
    protected $requestObj;

    protected $cssPath;
    protected $jsPath;

    public function init()
    {
        $this->model = new LmsloggerAlms();

        $this->requestObj = $this->request->request->all();

        $this->queryString = $this->request->query->all();

        $this->cssPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/Tangerine365Logger/Features/appLms/admin/views/lmslogger/lmslogger.css?v='.time();
        $this->jsPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/Tangerine365Logger/Features/appLms/admin/views/lmslogger/lmslogger.js?v='.time();
    }

    /**
     * Return the path to the views.
     *
     * @return string
     */
    public function viewPath()
    {
        return _plugins_ . '/Tangerine365Logger/Features/appLms/admin/views';
    }

    public function show()
    {
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        switch (FormaLms\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'ok': UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard')); break;
            case 'err': UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard')); break;
        }
        $useridfilter = FormaLms\lib\Get::req('userid', DOTY_MIXED, '');
        $actionfilter = FormaLms\lib\Get::req('action', DOTY_MIXED, '');
        $startdatefilter = FormaLms\lib\Get::req('start_date', DOTY_MIXED, '');
        $enddatefilter = FormaLms\lib\Get::req('end_date', DOTY_MIXED, '');
        $active_tab = FormaLms\lib\Get::req('active_tab', DOTY_MIXED, 'activitylogs');
        $page = FormaLms\lib\Get::req('page', DOTY_INT, 1);

        $curUser = \FormaLms\lib\FormaUser::getCurrentUser();
        $userid = $curUser->getUserId() ?? '';

        $filtered = false;
        $filterArr = [
                'userid'     => $useridfilter,
                'action'     => $actionfilter,
                'start_date' => $startdatefilter,
                'end_date'   => $enddatefilter,
        ];
        $filtered = !empty($useridfilter) || !empty($actionfilter) || !empty($startdatefilter) || !empty($enddatefilter);

        $showSystemLogs = false;
        if(in_array($userid, getSpecialUsersArray())){
            $showSystemLogs = true;
        }

         if(!in_array($userid, getSpecialUsersArray()) && $active_tab == 'systemlogs'){
             Util::jump_to("index.php?r=alms/lmslogger/show");
             return;
         }

        $logType = $active_tab == 'systemlogs' ? 'system' : 'activity';
        $logTypeId = $active_tab == 'systemlogs' ? 2 : 1;

        $logrecords = $this->model->getAuditLogs($logType, $filterArr, $page);
        $actionsArr = $this->model->getLogActions($logTypeId);

        $params=[
            'logrecords'  => $logrecords,
            'active_tab' => $active_tab,
            'actionsArr'=> $actionsArr,
            'useridfilter' => $useridfilter,
            'actionfilter' => $actionfilter,
            'startdatefilter' => $startdatefilter,
            'enddatefilter' => $enddatefilter,
            'filtered' => $filtered,
            'showSystemLogs' => $showSystemLogs
        ];

        $this->render("show", $params);
    }

    public function createLog($logInfo=[]){
        require_once \FormaLms\lib\Forma::inc(_plugins_ . '/Tangerine365Logger/Features/lib/lib.clientinfo.php');
        $clientInfo = ClientInfo::getClientInfo();
        $curUser = \FormaLms\lib\FormaUser::getCurrentUser();
        $userid = $curUser->getUserId() ?? '';
        $event_userid = isset($logInfo['userid']) ? $logInfo['userid'] : '';

        if (empty($userid) || strtolower($userid) === '/anonymous' || strtolower($userid) === 'anonymous') {
            if (!empty($event_userid)) {
                $userid = $event_userid;
            } else {
                return;
            }
        }
        if(isset($logInfo['action']) && empty($logInfo['action'])){
            return;
        }

        $current_datetime = date("Y-m-d H:i:s");

        $otherInfo          = isset($logInfo['other_info'])      ? $logInfo['other_info']        : '';
        $exception          = isset($logInfo['exception'])       ? $logInfo['exception']         : null;
        $parsedQuery        = isset($logInfo['parsed_query'])    ? $logInfo['parsed_query']      : null;
        $logtype            = isset($logInfo['logtype']) && !empty($logInfo['logtype'])         ? $logInfo['logtype']           : 'activity';
        $action             = isset($logInfo['action'])          ? $logInfo['action']            : '';
        $details            = isset($logInfo['details'])         ? $logInfo['details']           : '';
		$page_url           = isset($logInfo['page_url']) && !empty($logInfo['page_url'])       ? $logInfo['page_url']          : (isset($_SERVER['HTTP_REFERER'])    ? $_SERVER['HTTP_REFERER']      : '');
		$originating_file   = isset($logInfo['originating_file'])? $logInfo['originating_file']  : (isset($_SERVER['SCRIPT_FILENAME']) ? $_SERVER['SCRIPT_FILENAME']  : '');
        $debug_trace_info   = isset($logInfo['debuginfo']) && !empty($logInfo['debuginfo'])     ? $logInfo['debuginfo'] : debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3);

        $debug_info = [];
        foreach ($debug_trace_info as $trace) {
            $file = isset($trace['file']) ? sanitizeData($trace['file']) : 'Unknown file';
            $line = isset($trace['line']) ? sanitizeData($trace['line']) : 'Unknown line';
            $function = isset($trace['function']) ? sanitizeData($trace['function']) : 'Unknown function';
            $class = isset($trace['class']) ? sanitizeData($trace['class']) : '';
            $type = isset($trace['type']) ? sanitizeData($trace['type']) : '';
            $function_with_class = !empty($class) ? $class . $type . $function : $function;
            $debug_info[] = "File: $file, (Line: " . $line . "), Function: $function_with_class";
        }

        // Prepare the error message
        $debuginfo = "Date: " . $current_datetime . "<br/>";
        $debuginfo .= "File: $file, (Line: " . $line . "), Function: $function_with_class <br/>";
        $debuginfo .= implode("<br/>", $debug_info)."<br/>";
        $debuginfo .= (!empty($parsedQuery) ? "Parsed Query: " . $parsedQuery . "<br/>" : '');
        $debuginfo .= (!empty($otherInfo) ? "Other Info: " . $otherInfo . "<br/>" : '');

        if (!empty($exception)) {
            $debuginfo .= "Exception: " . $exception->getMessage() . "<br/>";
            $debuginfo .= "Trace: " . $exception->getTraceAsString() . "<br/>";
        }

        $otherData = [
            'logtype'=> $logtype,
            'userid' => $userid,
            'url' => $page_url,
            'originatingfile' => $originating_file,
            'action' => $action,
            'detail' => $details,
            'debuginfo' => $debuginfo
        ];

        $logData = array_merge($otherData,$clientInfo);

        $this->model->insLogRecord($logData);
    }

    public function viewlog(){
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        $logId = $this->queryString['id'];
        $logDetails = $this->model->getAuditLogs('', ['id'=> $logId]);

        if(empty($logId) || empty($logDetails)){
            Util::jump_to("index.php?r=alms/lmslogger/show&active_tab={$logRec['logtype']}&result=err");
            return;
        }

        $params = [
            'logDetails' => $logDetails['data'][0],
            'view' => true
        ];
        $this->render('viewlog', $params);
    }

    public function downloadlog(){
        $logId = $this->queryString['id'];
        $logRec = $this->model->getAuditLogs('', ['id'=> $logId]);

        if(empty($logId) || empty($logRec)){
            Util::jump_to("index.php?r=alms/lmslogger/show&active_tab={$logRec['logtype']}&result=err");
            return;
        }
        $logDetails = $logRec['data'][0];
        $html = '
        <style>
            .lmslogger-table th, .lmslogger-table td{
                vertical-align:middle;
                text-align: left;
                padding: 8px;
            }
            .lmslogger-table td:first-child{
                width: 15%;font-weight: bold;
              }
        </style>

        <div><br></div>
        <div style="text-align:center; font-size:15pt; color:var(--color-primary)"><br><b>AUDIT LOG DETAILS</b><br></div>
        <div>
            <table class="lmslogger-table"  cellpadding="12" border="1"  align="center"  width="100%" id="lmslogger-logview-table">
                <tr>
                    <td style="width: 15%;font-weight: bold;">Log Date</td>
                    <td style="width:85%;">'.(!empty($logDetails['created_at']) ? \Format::date($logDetails['created_at'], 'datetime', true) : '').'</td>
                </tr>
                <tr>
                    <td style="width: 15%;font-weight: bold;">Log Type</td>
                    <td style="width:85%;">'.$logDetails['logtype'].'</td>
                </tr>
                <tr>
                    <td style="width: 15%;font-weight: bold;">User ID</td>
                    <td style="width:85%;">'.$logDetails['userid'].'</td>
                </tr>
                <tr>
                    <td style="width: 15%;font-weight: bold;">IP</td>
                    <td style="width:85%;">'.$logDetails['ip'].'</td>
                </tr>
                <tr>
                    <td style="width: 15%;font-weight: bold;">OS Platform</td>
                    <td style="width:85%;">'.$logDetails['osplatform'].'</td>
                </tr>
                <tr>
                    <td style="width: 15%;font-weight: bold;">Browser</td>
                    <td style="width:85%;">'.$logDetails['browser'].'</td>
                </tr>
                <tr>
                    <td style="width: 15%;font-weight: bold;">Action</td>
                    <td style="width:85%;">'.$logDetails['action'].'</td>
                </tr>
                <tr>
                    <td style="width: 15%;font-weight: bold;">Detail</td>
                    <td style="width:85%;">'.stripslashes($logDetails['detail']).'</td>
                </tr>
                <tr>
                    <td style="width: 15%;font-weight: bold;">URL</td>
                    <td style="width:85%;">'.$logDetails['url'].'</td>
                </tr>
                <tr>
                    <td style="width: 15%;font-weight: bold;">Originating File</td>
                    <td style="width:85%;">'.$logDetails['originatingfile'].'</td>
                </tr>
                <tr>
                    <td style="width: 15%;font-weight: bold;">Debug Info</td>
                    <td style="width:85%;">'.stripslashes($logDetails['debuginfo']).'</td>
                </tr>
            </table>
        </div>
        <br><br>';

        $name = 'auditlog_' . $logDetails['id'] . '_' . Date('Ymd_hms');
        $bgimage = '';
        $orientation = 'P';

        $this->getPdf($html, $name, $bgimage, $orientation, false, false);
    }

    public function getPdf($html, $name, $img = false, $orientation = 'P', $download = true, $facs_simile = false, $for_saving = false)
    {
        require_once \FormaLms\lib\Forma::inc(_base_ . '/lib/pdf/lib.pdf.php');

        $pdf = new PDF($orientation);

        $pdf->SetFont('dejavusans', '', 10);
        $pdf->SetMargins(5, 10, 5);

        $pdf->SetAutoPageBreak(true, 12);

        $pdf->setPrintFooter(true);

        if ($for_saving) {
            return $pdf->getPdf($html, $name, $img, $download, $facs_simile, $for_saving);
        } else {
            $pdf->getPdf($html, $name, $img, $download, $facs_simile, $for_saving);
        }
    }

    public function exportlogtext() {
        @ob_end_clean();
        $logId = $this->queryString['id'];
        $logRec = $this->model->getAuditLogs('', ['id' => $logId]);

        if (empty($logId) || empty($logRec)) {
            Util::jump_to("index.php?r=alms/lmslogger/show&active_tab={$logRec['logtype']}&result=err");
            return;
        }

        $logDetails = $logRec['data'][0];
        $logText = "AUDIT LOG DETAILS\n\n";
        $logText .= "Log Date: " . (!empty($logDetails['created_at']) ? \Format::date($logDetails['created_at'], 'datetime', true) : '') . "\n";
        $logText .= "Log Type: " . $logDetails['logtype'] . "\n";
        $logText .= "User ID: " . $logDetails['userid'] . "\n";
        $logText .= "IP: " . $logDetails['ip'] . "\n";
        $logText .= "OS Platform: " . $logDetails['osplatform'] . "\n";
        $logText .= "Browser: " . $logDetails['browser'] . "\n";
        $logText .= "Action: " . $logDetails['action'] . "\n";
        $logText .= "Detail: " .stripslashes($logDetails['detail']) . "\n";
        $logText .= "URL: " . $logDetails['url'] . "\n";
        $logText .= "Originating File: " . $logDetails['originatingfile'] . "\n";
        $logText .= "Debug Info: " . stripslashes($logDetails['debuginfo']) . "\n";

        $fileName = 'auditlog_' . $logDetails['id'] . '_' . Date('Ymd_hms') . '.txt';
        $filePath = sys_get_temp_dir() . '/' . $fileName;

        // Save log details to a text file
        file_put_contents($filePath, $logText);

        // Download the text file
        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . basename($filePath) . '"');
        header('Content-Length: ' . filesize($filePath));
        readfile($filePath);

        // Delete the text file after downloading
        unlink($filePath);
        exit();
    }

    public function clearlog(){
        $logtype = FormaLms\lib\Get::req('logtype', DOTY_INT, 2);
        if($logtype == 1){
            Util::jump_to("index.php?r=alms/lmslogger/show");
            return;
        }
        $res = $this->model->clearLogs($logtype);
        $active_tab = $logtype == 2 ? '&active_tab=systemlogs' : '';

        Util::jump_to("index.php?r=alms/lmslogger/show".$active_tab."&result=".($res ? 'ok' : 'err'));
    }
}


