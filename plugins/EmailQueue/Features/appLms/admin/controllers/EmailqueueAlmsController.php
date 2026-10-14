<?php

/*
 * Emailqueue
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden');

class EmailqueueAlmsController extends AlmsController
{
    public const mod_name = 'emailqueue';

    protected $model;
    protected $queryString;
    protected $requestObj;

    protected $cssPath;
    protected $jsPath;
    protected $json;

    public function init()
    {
        $this->model = new EmailqueueAlms();

        $this->requestObj = $this->request->request->all();

        $this->queryString = $this->request->query->all();
        $this->json = new Services_JSON();

        $this->cssPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/EmailQueue/Features/appLms/admin/views/emailqueue/emailqueue.css?v=' . time();
        $this->jsPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/EmailQueue/Features/appLms/admin/views/emailqueue/emailqueue.js?v=' . time();
    }

    /**
     * Return the path to the views.
     *
     * @return string
     */
    public function viewPath()
    {
        return _plugins_ . '/EmailQueue/Features/appLms/admin/views';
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

        $mailQueues = $this->model->getAllQueuedEmails($recipientFilter, $subjectFilter, $statusFilter, $startdateFilter, $enddateFilter, $page);

        $params = [
            'queues' => $mailQueues['records'],
            'pagination' => $mailQueues['pagination'],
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
        $id = FormaLms\lib\Get::req('id', DOTY_INT);

        $res = $this->model->deleteQueue($id);
        if ($res) {
            \FormaLms\lib\Audit\AuditLog::record('Queued Email Deletion', [
                'summary' => 'Queued email deleted',
                'event_type' => 'email_queue.deleted',
                'category' => 'settings',
                'resource' => \FormaLms\lib\Audit\AuditLog::resource('queued_email', $id, null, ['label' => 'Queued Email']),
            ]);
        }

        Util::jump_to("index.php?r=alms/emailqueue/show&result=" . ($res ? 'ok' : 'err'));
    }

    public function sendnow()
    {
        $id = FormaLms\lib\Get::req('id', DOTY_INT);

        $res = $this->model->sendNow($id);
        \FormaLms\lib\Audit\AuditLog::record('Queued Email Send Now', [
            'summary' => $res ? 'Queued email sent immediately' : 'Sending a queued email immediately failed',
            'event_type' => 'email_queue.sent',
            'category' => 'settings',
            'resource' => \FormaLms\lib\Audit\AuditLog::resource('queued_email', $id, null, ['label' => 'Queued Email']),
            'result' => $res ? \FormaLms\lib\Audit\AuditLog::RESULT_SUCCESS : \FormaLms\lib\Audit\AuditLog::RESULT_FAILED,
        ]);

        Util::jump_to("index.php?r=alms/emailqueue/show&result=" . ($res ? 'ok' : 'err'));
    }

    public function getqueue() {
        $response = [
            'success' => false,
            'message' => 'An error occurred while retrieving the email data',
        ];

        $postData = file_get_contents('php://input');

        $data = json_decode($postData, true);

        if ($data) {
            $logid = $data['logid'];

            $res = $this->model->getQueueById($logid);
            if($res){
                $response = [
                    'success' => true,
                    'message' => 'Email data retrieved successfully',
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


