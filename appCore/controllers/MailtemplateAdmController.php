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

//use Tangerine365\lib\Helpers\HelperTool;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');



class MailtemplateAdmController extends AdmController
{
    /** @var MailtemplateAdm */ // Changed class name here
    protected $model;

    protected $mailer;

    protected $requestObj;

    protected $title = ' _MAIL_TEMPLATE';
    public array $queryString;

    public function init()
    {
        // Event Manager links and redirects here using its own view permission.
        if (!checkPerm('view_event_manager', true, 'event_manager', 'framework')) {
            parent::init();
        }

        $this->model = new MailtemplateAdm();

        $this->requestObj = $this->request->request->all();

        $this->queryString = $this->request->query->all();

        $this->mailer = Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();

    }

    public function show() {
        if (\Tangerine365\lib\Tangerine365::errorsExists()) {
            UIFeedback::error(\Tangerine365\lib\Tangerine365::getFormattedErrors());
        }

        $validPerPage = [10, 25, 50, 100];
        $search  = \Tangerine365\lib\Get::req('search', DOTY_STRING, '');
        $page    = (int) \Tangerine365\lib\Get::req('page', DOTY_INT, 1);
        $perPage = (int) \Tangerine365\lib\Get::req('per_page', DOTY_INT, 25);

        if ($page < 1) {
            $page = 1;
        }
        if (!in_array($perPage, $validPerPage)) {
            $perPage = 25;
        }

        $totalCount   = $this->model->getTotalCount($search);
        $totalPages   = max(1, (int) ceil($totalCount / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $startIndex   = ($page - 1) * $perPage;
        $settings     = $this->model->getPaginated($startIndex, $perPage, $search);

        $from = $totalCount > 0 ? $startIndex + 1 : 0;
        $to   = min($startIndex + count($settings), $totalCount);

        $params['title']       = $this->title;
        $params['settings']    = $settings;
        $params['isSpecialUser'] = isSpecialUser();

        // pagination
        $params['search']      = $search;
        $params['currentPage']  = $page;
        $params['perPage']      = $perPage;
        $params['totalCount']   = $totalCount;
        $params['totalPages']   = $totalPages;
        $params['from']         = $from;
        $params['to']           = $to;
        $params['validPerPage'] = $validPerPage;

        $this->render('show', $params);

    }

    public function insert() {
        if (\Tangerine365\lib\Tangerine365::errorsExists()) {
            UIFeedback::error(\Tangerine365\lib\Tangerine365::getFormattedErrors());
        }

        $params['title'] = Lang::t('_INSERT', 'standard');

        $params['settings'] = $this->model->getSettings();

        $params['required_fields'] = $this->model->getRequiredSettings();

        $params['tags'] = $this->model->getEmailFields();

        $this->render('view', $params);

    }

    public function edit() {
        if (\Tangerine365\lib\Tangerine365::errorsExists()) {
            UIFeedback::error(\Tangerine365\lib\Tangerine365::getFormattedErrors());
        }

        $params['title'] = Lang::t('_MOD', 'standard');

        $params['settings'] = $this->model->getSettings();

        $params['item'] = $this->model->getConfigItem($this->queryString['id']);

        $params['tags'] = $this->model->getEmailFields();

        $params['required_fields'] = $this->model->getRequiredSettings();

        $params['id'] = $this->queryString['id'];
        $this->render('view', $params);

    }

    public function upsert() {
        $validatedParams = $this->model->upsert($this->requestObj);

        if($validatedParams['error']) {
            $view = $validatedParams['view'];
        } else {
            $view = 'show';
        }
        return Util::jump_to('index.php?r=adm/mailtemplate/'.$view);

    }

    public function delete() {
        $this->model->delete($this->queryString['id']);

        return Util::jump_to('index.php?r=adm/mailtemplate/show');
    }


    public function setActive() {
        $result = $this->model->toggleActive($this->queryString['id']);
        if ($result) {
            \Tangerine365\lib\Audit\AuditLog::record('Mail template active toggle', [
                'summary' => 'Mail template active status toggled',
                'event_type' => 'mail_template.updated',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('mail_template', $this->queryString['id'], null, ['label' => 'Mail Template']),
            ]);
        }
        echo json_encode(["result" => "ok"]);

    }

    public function testMail() {
        $recipients = explode(";", $this->queryString['recipient']);
        $templateCode = $this->queryString['mailTemplateId'];
        $templateDet = $this->model->getTemplate($templateCode);
        $body ='';
        $subject='Test Email';
        if(!empty($templateDet)){
            $body = $templateDet['body'];
            $subject =  $templateDet['subject'];
        }
        $bodyElArray =[
            'fullname' => 'Test Username'
        ];
        //$body = HelperTool::shortCodeReplacer($body,$bodyElArray);
        // $result = $this->mailer->testMail($recipients);
        $result = $this->mailer->SendMail($recipients, $subject, $body);

        echo json_encode(["result" => $result[$recipients[0]]]);

    }

    public function getTemplate($templateCode, $templatePart = null){
        $templateData = $this->model->getTemplate($templateCode);

        if (empty($templateData)) {
            if ($templatePart !== null && !empty($templatePart)) {
                return '';
            }
            return [];
        }

        if ($templatePart !== null && !empty($templatePart) && array_key_exists($templatePart, $templateData)) {
            return $templateData[$templatePart];
        }

        return $templateData;
    }



}
