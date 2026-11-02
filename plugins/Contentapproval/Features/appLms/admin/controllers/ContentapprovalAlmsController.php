<?php

/*
 * Contentapproval
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

class ContentapprovalAlmsController extends AlmsController
{
    public const mod_name = 'contentapproval';

    protected $model;
    protected $queryString;
    protected $requestObj;
    protected $json;

    protected $cssPath;
    protected $jsPath;

    public function init()
    {
        require_once _base_ . '/lib/lib.json.php';
        $this->json = new Services_JSON();
        $this->model = new ContentapprovalAlms();
        $this->requestObj = $this->request->request->all();
        $this->queryString = $this->request->query->all();

        $this->cssPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Contentapproval/Features/appLms/admin/views/contentapproval/contentapproval.css?v='.time();
        $this->jsPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Contentapproval/Features/appLms/admin/views/contentapproval/contentapproval.js?v='.time();
    }

    /**
     * Return the path to the views.
     *
     * @return string
     */
    public function viewPath()
    {
        return _plugins_ . '/Contentapproval/Features/appLms/admin/views';
    }

    public function show()
    {
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        switch (Tangerine365\lib\Get::req('res', DOTY_ALPHANUM, '')) {
            case 'ok': UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard')); break;
            case 'err': UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard')); break;
        }

        $courseFilter = Tangerine365\lib\Get::req('course_filter', DOTY_MIXED, '');
        $uploadDateFilter = Tangerine365\lib\Get::req('upload_date_filter', DOTY_MIXED, '');
        $active_tab = Tangerine365\lib\Get::req('active_tab', DOTY_MIXED, 'pending_approval');
        $page = Tangerine365\lib\Get::req('page', DOTY_INT, 1);

        $filtered = false;
        $filtered = !empty($courseFilter) || !empty($uploadDateFilter);

        $approvalRecords = $this->model->getAdminApprovalHistory($active_tab, $courseFilter, $uploadDateFilter, $page);
        $courseArr = $this->model->getApprovalCourses();

        $params=[
            'approvalRecords'  => $approvalRecords,
            'activeTab' => $active_tab,
            'courseArr'=> $courseArr,
            'courseFilter' => $courseFilter,
            'uploadDateFilter' => $uploadDateFilter,
            'filtered' => $filtered,
            'model' => $this->model
        ];

        $this->render('show', $params);
    }

    public function updateTask(){
        $selectedIds = Tangerine365\lib\Get::req('selected_ids', DOTY_MIXED, []);
        $action = Tangerine365\lib\Get::req('action', DOTY_MIXED, '');
        $comment = Tangerine365\lib\Get::req('contentapproval_comment', DOTY_STRING, '');

        if(empty($selectedIds) || empty($action)){
            \Util::jump_to('index.php?r=alms/contentapproval/show&res=err');
        }

        $res = $this->model->processContent($selectedIds,$action, $comment);

        \Tangerine365\lib\Audit\AuditLog::record('Content Approval Decision', [
            'summary' => $res ? 'Content approval decision recorded' : 'Content approval decision failed',
            'event_type' => 'content_approval.decided',
            'category' => 'course',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('content_approval', null, 'Content approval', ['label' => 'Content Approval']),
            'context' => ['Decision' => (string) $action, 'Items' => is_array($selectedIds) ? count($selectedIds) : 1, 'Comment' => (string) $comment],
            'result' => $res ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
        ]);

        return \Util::jump_to('index.php?r=alms/contentapproval/show&res='. ($res ? 'ok' : 'err'));
    }

}


