<?php
/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

//use FormaLms\lib\Helpers\HelperTool;

defined('IN_FORMA') or exit('Direct access is forbidden.');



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
        parent::init();

        $this->model = new MailtemplateAdm();

        $this->requestObj = $this->request->request->all();

        $this->queryString = $this->request->query->all();

        $this->mailer = FormaLms\lib\Mailer\FormaMailer::getInstance();

    }

    public function show() {
        if (\FormaLms\lib\Forma::errorsExists()) {
            UIFeedback::error(\FormaLms\lib\Forma::getFormattedErrors());
        }

        $params['title'] = $this->title;

        $params['settings'] = $this->model->get();
        $params['isSpecialUser'] = isSpecialUser();

        $this->render('show', $params);

    }

    public function insert() {
        if (\FormaLms\lib\Forma::errorsExists()) {
            UIFeedback::error(\FormaLms\lib\Forma::getFormattedErrors());
        }

        $params['title'] = Lang::t('_INSERT', 'standard');

        $params['settings'] = $this->model->getSettings();

        $params['required_fields'] = $this->model->getRequiredSettings();

        $params['tags'] = $this->model->getEmailFields();

        $this->render('view', $params);

    }

    public function edit() {
        if (\FormaLms\lib\Forma::errorsExists()) {
            UIFeedback::error(\FormaLms\lib\Forma::getFormattedErrors());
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
        $this->model->toggleActive($this->queryString['id']);
        echo json_encode(["result" => "ok"]);

    }

    public function testMail() {
        $recipients = explode(";", $this->queryString['recipient']);
        $templateCode = $this->queryString['mailTemplateId'];
        $templateDet = $this->model->getTemplate($templateCode);
        $body ='';
        $subject='Test Email';
        $sender = "info@zercomsystems.com";
        if(!empty($templateDet)){
            $body = $templateDet['body'];
            $subject =  $templateDet['subject'];
        }
        $bodyElArray =[
            'fullname' => 'Test Username'
        ];
        //$body = HelperTool::shortCodeReplacer($body,$bodyElArray);
        // $result = $this->mailer->testMail($recipients);
        $result = $this->mailer->SendMail($recipients, $subject, $body, $sender);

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
