<?php

/*
 * Failmailslogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden');
include _plugins_ . '/Failmailslogger/Features/Events/MailsloggerEvent.php';

class MailsloggerAlmsController extends AlmsController
{
    public const mod_name = 'mailslogger';

    protected $model;
    protected $queryString;
    protected $requestObj;

    protected $cssPath;
    protected $jsPath;

    public function init()
    {
        $this->model = new MailsloggerAlms();

        $this->requestObj = $this->request->request->all();

        $this->queryString = $this->request->query->all();

        $this->cssPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/Failmailslogger/Features/appLms/admin/views/mailslogger/lmslogger.css?v='.time();
        $this->jsPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/Failmailslogger/Features/appLms/admin/views/mailslogger/lmslogger.js?v='.time();
    }

    /**
     * Return the path to the views.
     *
     * @return string
     */
    public function viewPath()
    {
        return _plugins_ . '/Failmailslogger/Features/appLms/admin/views';
    }

    public function show()
    {
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        switch (FormaLms\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'ok': UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard')); break;
            case 'err': UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard')); break;
            case 'err_resend': UIFeedback::error('Error resending email please check the log and try again'); break;
        }

        $startdateFilter = FormaLms\lib\Get::req('startdate', DOTY_MIXED, '');
        $enddateFilter = FormaLms\lib\Get::req('enddate', DOTY_MIXED, '');
        $statusFilter = FormaLms\lib\Get::req('status', DOTY_MIXED, '');
        $page = FormaLms\lib\Get::req('page', DOTY_INT, 1);

        // Swap dates if startdate is greater than enddate
        if (!empty($startdateFilter) && !empty($enddateFilter)) {
            if (strtotime($startdateFilter) > strtotime($enddateFilter)) {
                $temp = $startdateFilter;
                $startdateFilter = $enddateFilter;
                $enddateFilter = $temp;
            }
        }

        $filtered = !empty($startdateFilter) || !empty($enddateFilter) || !empty($statusFilter);

        $mailLogs = $this->model->getMailLogs($statusFilter, $startdateFilter, $enddateFilter, $page);

        $params=[
            'mailLogs'  => $mailLogs,
            'startdateFilter' => $startdateFilter,
            'enddateFilter' => $enddateFilter,
            'statusFilter' => $statusFilter,
            'filtered' => $filtered
        ];

        $this->render('show', $params);
    }

    public function createLog($logData = []) {
        if (empty($logData['mail_data'])) {
            return;
        }

        $mailData = $logData['mail_data'];
        $failureReason = isset($logData['failure_reason']) ? $logData['failure_reason'] : '';

        $this->model->insLogRecord([
            'mail_data' => $mailData,
            'failure_reason' => $failureReason
        ]);
    }

    public function delete(){
        $mailId = FormaLms\lib\Get::req('id', DOTY_INT, 2);

        $res = $this->model->deleteLog($mailId);

        Util::jump_to("index.php?r=alms/mailslogger/show&result=".($res ? 'ok' : 'err'));
    }

    public function resend(){
        $mailId = FormaLms\lib\Get::req('id', DOTY_INT, 2);

        $res = $this->model->resendMail($mailId);

        $msg = 'err';

        switch($res){
            case 1:
                $msg = 'err';
                break;
            case 2:
                $msg = 'err_resend';
                break;
            case 0:
            default:
                $msg = 'err';
                break;
        }

        Util::jump_to("index.php?r=alms/mailslogger/show&result=".$msg);
    }
}


