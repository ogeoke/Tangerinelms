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

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');


class MailconfigAdmController extends AdmController
{
    /** @var MailconfigAdm */
    protected $model;

    protected $mailer;

    protected $requestObj;

    protected $title = ' _MAIL_CONFIG';
    public array $queryString;

    public function init()
    {
        parent::init();

        $this->model = new MailconfigAdm();

        $this->requestObj = $this->request->request->all();

        $this->queryString = $this->request->query->all();

        $this->mailer = new Tangerine365\lib\Mailer\Tangerine365Mailer((int) $this->queryString['mailConfigId']);

    }


    public function show() {
        if (\Tangerine365\lib\Tangerine365::errorsExists()) {
            UIFeedback::error(\Tangerine365\lib\Tangerine365::getFormattedErrors(true));
        }

        if($this->checkConfigDatabase())
        {
            $params['title'] = $this->title;

            $params['settings'] = $this->model->get();

            $this->render('show', $params);

        }

    }


    public function insert() {
        if (\Tangerine365\lib\Tangerine365::errorsExists()) {
            UIFeedback::error(\Tangerine365\lib\Tangerine365::getFormattedErrors(true));
        }

        if($this->checkConfigDatabase()) {
            $params['title'] = Lang::t('_INSERT', 'standard');

            $params['settings'] = $this->model->getSettings();

            $params['required_fields'] = $this->model->getRequiredSettings();

            $this->render('view', $params);
        }

    }

    public function edit() {
        if (\Tangerine365\lib\Tangerine365::errorsExists()) {
            UIFeedback::error(\Tangerine365\lib\Tangerine365::getFormattedErrors(true));
        }

        if($this->checkConfigDatabase()) {
            $params['title'] = Lang::t('_MOD', 'standard');

            $params['settings'] = $this->model->getSettings();

            $params['item'] = $this->model->getConfigItem($this->queryString['id']);

            $params['required_fields'] = $this->model->getRequiredSettings();

            $params['id'] = $this->queryString['id'];
            $this->render('view', $params);
        }

    }

    public function upsert() {

        if($this->checkConfigDatabase()) {
            $auditId = $this->requestObj['id'] ?? null;
            $auditOld = $auditId ? @(array) $this->model->getConfigItem($auditId) : [];
            $validatedParams = $this->model->upsert($this->requestObj);

            if($validatedParams['error']) {
                $view = $validatedParams['view'];


            } else {
                $view = 'show';
                // secrets (SMTP password) are redacted by AuditLog::diff
                $auditNew = array_intersect_key($this->requestObj, $this->model->getSettings());
                \Tangerine365\lib\Audit\AuditLog::record($auditId ? 'Mail Configuration Edit' : 'Mail Configuration Creation', [
                    'summary' => $auditId ? 'Mail configuration updated' : 'Mail configuration created',
                    'event_type' => $auditId ? 'mail_config.updated' : 'mail_config.created',
                    'category' => 'settings',
                    'resource' => \Tangerine365\lib\Audit\AuditLog::resource('mail_config', $auditId, $this->requestObj['title'] ?? null, ['label' => 'Mail Configuration']),
                    'changes' => $auditId ? \Tangerine365\lib\Audit\AuditLog::diff($auditOld, $auditNew) : [],
                    'context' => $auditId ? [] : ['Host' => $this->requestObj['host'] ?? '', 'Port' => $this->requestObj['port'] ?? ''],
                ]);
            }
            return Util::jump_to('index.php?r=adm/mailconfig/'.$view);

        }


    }

    public function delete() {
        if($this->checkConfigDatabase()) {
            $auditItem = @(array) $this->model->getConfigItem($this->queryString['id']);
            $validatedParams = $this->model->delete($this->queryString['id']);
            if ($validatedParams) {
                \Tangerine365\lib\Audit\AuditLog::record('Mail Configuration Deletion', [
                    'summary' => 'Mail configuration deleted',
                    'event_type' => 'mail_config.deleted',
                    'category' => 'settings',
                    'resource' => \Tangerine365\lib\Audit\AuditLog::resource('mail_config', $this->queryString['id'], $auditItem['title'] ?? null, ['label' => 'Mail Configuration']),
                ]);
            }

            return Util::jump_to('index.php?r=adm/mailconfig/show');
        }


    }

    public function setSystem() {

        if($this->checkConfigDatabase()) {
            $this->model->toggleSystem($this->queryString['id']);
            \Tangerine365\lib\Audit\AuditLog::record('Mail Configuration Set As System', [
                'summary' => 'Mail configuration set as the system configuration',
                'event_type' => 'mail_config.updated',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('mail_config', $this->queryString['id'], null, ['label' => 'Mail Configuration']),
            ]);

            echo json_encode(["result" => "ok"]);
        }

    }

    public function setActive() {

        if($this->checkConfigDatabase()) {
            $this->model->toggleActive($this->queryString['id']);
            \Tangerine365\lib\Audit\AuditLog::record('Mail Configuration Activation Toggle', [
                'summary' => 'Mail configuration active status toggled',
                'event_type' => 'mail_config.updated',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('mail_config', $this->queryString['id'], null, ['label' => 'Mail Configuration']),
            ]);

            echo json_encode(["result" => "ok"]);

        }


    }

    public function testMail() {

        $recipients = explode(";", $this->queryString['recipient']);
        $result = $this->mailer->testMail($recipients);

        echo json_encode(["result" => $result[$recipients[0]]]);

    }

    private function checkConfigDatabase()  {

        if($this->mailer && method_exists($this->mailer->getHandler(), 'isEnabledDatabase') && !$this->mailer->getHandler()::isEnabledDatabase()) {
            $this->render('disabled_config', []);
            return false;
        }

        return true;
    }



}