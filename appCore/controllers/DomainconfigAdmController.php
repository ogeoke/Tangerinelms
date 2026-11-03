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


class DomainconfigAdmController extends AdmController
{

    protected $model;

    protected $requestObj;

    protected $title = ' _DOMAIN_CONFIG';
    public array $queryString;
    public UsermanagementAdm $userModel;
    public MailconfigAdm $mailModel;

    public function init()
    {
        parent::init();

        $this->model = new DomainconfigAdm();
        $this->mailModel = new MailconfigAdm();
        $this->userModel = new UsermanagementAdm();
        $this->requestObj = $this->request->request->all();

        $this->queryString = $this->request->query->all();

    }


    public function show() {
        if (\Tangerine365\lib\Tangerine365::errorsExists()) {
            UIFeedback::error(\Tangerine365\lib\Tangerine365::getFormattedErrors(true));
        }

        $params = $this->getFieldsParams();
        $params['title'] = $this->title;

        $domainConfigId = array_key_exists('domainConfigId', $this->queryString) ? $this->queryString['domainConfigId'] : null;

        $params['domains'] = $this->model->get($domainConfigId, $params['mailConfigs'], $params['orgs']);
        $params['insertUrl'] = 'index.php?r=adm/domainconfig/insert';
        if($domainConfigId) {
            $params['item'] = $this->model->read($this->queryString['domainConfigId']);
            $params['insertUrl'] .= '&parentId='.$this->queryString['domainConfigId'];
        }



        $this->render('show', $params);
    }


    public function insert() {
        if (\Tangerine365\lib\Tangerine365::errorsExists()) {
            UIFeedback::error(\Tangerine365\lib\Tangerine365::getFormattedErrors(true));
        }
        $params = $this->getFieldsParams();
        $params['title'] = Lang::t('_INSERT', 'standard');

        if(array_key_exists('parentId', $this->queryString)) {
            $params['parentId'] = $this->queryString['parentId'];
        }

        $eventData = \Events::trigger('core.domainconfig.mask', $params);

        $params['additionalTabs'] = $eventData['additionalTabs'];

        $this->render('view', $params);
    }

    public function edit() {
        if (\Tangerine365\lib\Tangerine365::errorsExists()) {
            UIFeedback::error(\Tangerine365\lib\Tangerine365::getFormattedErrors(true));
        }
        $params = $this->getFieldsParams();
        $params['title'] = Lang::t('_MOD', 'standard');

        if($this->queryString['id']) {
            $params['item'] = $this->model->read($this->queryString['id']);
            $params['id'] = $this->queryString['id'];
        }


        $eventData = \Events::trigger('core.domainconfig.mask', $params);

        $params['additionalTabs'] = $eventData['additionalTabs'];
        $this->render('view', $params);
    }



    public function save() {

        $auditId = $this->requestObj['id'] ?? null;
        $auditOld = $auditId ? ($this->model->read($auditId) ?: []) : [];

        if(!$this->model->save($this->requestObj)) {
            $view = 'view';
        } else {
            $view = 'show';
            $auditFields = ['title' => 'Title', 'domain' => 'Domain', 'template' => 'Template', 'orgId' => 'Organization node', 'mailConfigId' => 'Mail configuration'];
            $auditNew = [];
            foreach ($auditFields as $auditKey => $auditLabel) {
                $auditNew[$auditKey] = $this->requestObj[$auditKey] ?? null;
            }
            $auditOldValues = [];
            foreach ($auditFields as $auditKey => $auditLabel) {
                $auditOldValues[$auditKey] = $auditOld[$auditKey] ?? null;
            }
            \Tangerine365\lib\Audit\AuditLog::record($auditId ? 'Domain Configuration Edit' : 'Domain Configuration Creation', [
                'summary' => $auditId ? 'Domain configuration updated' : 'Domain configuration created',
                'event_type' => $auditId ? 'domain_config.updated' : 'domain_config.created',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('domain_config', $auditId, $this->requestObj['title'] ?? null, ['label' => 'Domain Configuration']),
                'changes' => $auditId ? \Tangerine365\lib\Audit\AuditLog::diff($auditOldValues, $auditNew, ['labels' => $auditFields]) : [],
                'context' => $auditId ? [] : ['Domain' => $this->requestObj['domain'] ?? '', 'Template' => $this->requestObj['template'] ?? ''],
            ]);
            if($this->requestObj['parentId']) {
                $view .= '&domainConfigId=' . $this->requestObj['parentId'];
            }


            if($this->requestObj['id'] && $this->model->read($this->requestObj['id'])['parentId']) {
                ;
                $view .= '&domainConfigId=' . $this->model->read($this->requestObj['id'])['parentId'];
            }

        }
        return Util::jump_to('index.php?r=adm/domainconfig/'.$view);

    }

    public function getFieldsParams() {

        $templates = getTemplateList();
        $params['templates'] = array_combine($templates, $templates);
        $params['mailConfigs'] = $this->mailModel->getList();
        $params['additionalTabs'] = [];
        $tree_names = $this->userModel->getAllFolders(false);

        $nodes = [];
        foreach ($tree_names as &$node) {
            $node_name = $node->translation ?: $node->code;
            $nodes[$node->idOrg] = sanitizeData($node_name);
        }
        asort($nodes);

        $params['orgs'] = $nodes;

        return $params;
    }

    public function delete() {

        $backlink = 'index.php?r=adm/domainconfig/show';
        $item = $this->model->read($this->queryString['id']);
        $result = $this->model->delete($this->queryString['id']);
        if ($result) {
            \Tangerine365\lib\Audit\AuditLog::record('Domain Configuration Deletion', [
                'summary' => 'Domain configuration deleted',
                'event_type' => 'domain_config.deleted',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('domain_config', $this->queryString['id'], is_array($item) ? ($item['title'] ?? null) : null, ['label' => 'Domain Configuration']),
                'context' => is_array($item) ? ['Domain' => $item['domain'] ?? ''] : [],
            ]);
        }
        if($item['parentId'] && $this->model->checkChildren($item['parentId'])) {
            $backlink .= '&domainConfigId=' . $item['parentId'];
        }

        return Util::jump_to($backlink);

    }



}