<?php

/*
 * Emaillogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden');
include _plugins_ . '/Emaillogger/Features/Events/MailsloggerEvent.php';

class EmailloggerAlmsController extends AlmsController
{
    public const mod_name = 'emaillogger';

    protected $model;
    protected $queryString;
    protected $requestObj;

    protected $cssPath;
    protected $jsPath;
    protected $json;

    public function init()
    {
        $this->model = new EmailloggerAlms();

        $this->requestObj = $this->request->request->all();

        $this->queryString = $this->request->query->all();
        $this->json = new Services_JSON();

        $this->cssPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/Emaillogger/Features/appLms/admin/views/emaillogger/lmslogger.css?v=' . time();
        $this->jsPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/Emaillogger/Features/appLms/admin/views/emaillogger/lmslogger.js?v=' . time();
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

    public function show()
    {
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        switch (FormaLms\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'ok':
                UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
                break;
            case 'err':
                UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard'));
                break;
            case 'err_resend':
                UIFeedback::error('Error resending email please check the log and try again');
                break;
        }

        $recipientFilter = FormaLms\lib\Get::req('recipient', DOTY_MIXED, '');
        $subjectFilter = FormaLms\lib\Get::req('subject', DOTY_MIXED, '');
        $statusFilter = FormaLms\lib\Get::req('status', DOTY_MIXED, '');
        $startdateFilter = FormaLms\lib\Get::req('startdate', DOTY_MIXED, '');
        $enddateFilter = FormaLms\lib\Get::req('enddate', DOTY_MIXED, '');
        $page = FormaLms\lib\Get::req('page', DOTY_INT, 1);

        // Swap dates if startdate is greater than enddate
        if (!empty($startdateFilter) && !empty($enddateFilter)) {
            if (strtotime($startdateFilter) > strtotime($enddateFilter)) {
                $temp = $startdateFilter;
                $startdateFilter = $enddateFilter;
                $enddateFilter = $temp;
            }
        }

        $filtered = !empty($recipientFilter) || !empty($subjectFilter) || !empty($statusFilter) || !empty($startdateFilter) || !empty($enddateFilter);

        $mailLogs = $this->model->getLogs($recipientFilter, $subjectFilter, $statusFilter, $startdateFilter, $enddateFilter, $page);

        $params = [
            'logs' => $mailLogs['records'],
            'pagination' => $mailLogs['pagination'],
            'recipientFilter' => $recipientFilter,
            'subjectFilter' => $subjectFilter,
            'statusFilter' => $statusFilter,
            'startdateFilter' => $startdateFilter,
            'enddateFilter' => $enddateFilter,
            'filtered' => $filtered
        ];

        $this->render('show', $params);
    }

    public function delete()
    {
        $mailId = FormaLms\lib\Get::req('id', DOTY_INT, 2);

        $res = $this->model->deleteLog($mailId);

        Util::jump_to("index.php?r=alms/emaillogger/show&result=" . ($res ? 'ok' : 'err'));
    }

    public function resend()
    {
        $mailId = FormaLms\lib\Get::req('id', DOTY_INT, 2);

        $res = $this->model->resendMail($mailId);

        $msg = 'err';

        switch ($res) {
            case 1:
                $msg = 'ok';
                break;
            case 2:
                $msg = 'err_resend';
                break;
            case 0:
            default:
                $msg = 'err';
                break;
        }

        Util::jump_to("index.php?r=alms/emaillogger/show&result=" . $msg);
    }

    public function getLog() {
        $response = [
            'success' => false,
            'message' => 'An error occurred while retrieving the email log',
        ];

        $postData = file_get_contents('php://input');

        $data = json_decode($postData, true);

        if ($data) {
            $logid = $data['logid'];

            $res = $this->model->getLogById($logid);
            if($res){
                $response = [
                    'success' => true,
                    'message' => 'Proctoring violation retrieved successfully',
                    'data' => $res
                ];
            }
        } else {
            $response = [
                'success'=> false,
                'message'=> 'An error occurred while retrieving the violations',
            ];
        }

        echo $this->json->encode($response);
    }
}


