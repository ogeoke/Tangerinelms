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

/**
 * Class DashboardBlockWelcomeLms.
 */
class DashboardBlockWelcomeLms extends DashboardBlockLms
{
    public function parseConfig($jsonConfig)
    {
        $this->parseBaseConfig($jsonConfig);
    }

    public function getAvailableTypesForBlock()
    {
        return self::ALLOWED_TYPES;
    }

    public function getForm()
    {
        $form = parent::getForm();

        $form[] = DashboardBlockForm::getFormItem($this, 'welcome_text', DashboardBlockForm::FORM_TYPE_TEXT, false);

        return $form;
    }

    public function getViewData()
    {
        $data = $this->getCommonViewData();
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $user = $acl_man->getUser(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), null);
        $data['data'] = [
            'firstname' => $user[2],
            'lastname' => $user[3],
            'platform' => Tangerine365\lib\Get::sett('page_title'),
        ];

        $title = str_replace('u0027', '\'', array_key_exists('title',$this->data ?? []) ? $this->data['title'] : '');
        $msg = str_replace('u0027', '\'', array_key_exists('welcome_text',$this->data ?? []) ? $this->data['welcome_text'] : '');


        $msg = Lang::t($msg ?: '_DASHBOARD_WELCOME_MESSAGE', 'dashboardsetting');


        $placeholders = array_keys($data['data']);
        foreach ($placeholders as $placeholder) {
            $msg = str_replace("[$placeholder]", $data['data'][$placeholder], $msg);
        }
        $data['msg'] = $msg;
        $data['title'] = $title;

        if (useNewUi()) {
            require_once _lms_ . '/lib/lib.onegov_learner.php';
            $overview = OneGovLearner::overview((int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
            $overview['timeThisWeek'] = OneGovLearner::duration($overview['secondsThisWeek']);
            $data['overview'] = $overview;
        }

        return $data;
    }

    /**
     * @return string
     */
    public function getViewPath()
    {
        return $this->viewPath;
    }

    /**
     * @return string
     */
    public function getViewFile()
    {
        return $this->viewFile;
    }

    public function getLink()
    {
        return;
    }

    public function getRegisteredActions()
    {
        return [];
    }
}
