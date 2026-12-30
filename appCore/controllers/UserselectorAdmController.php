<?php

use Tangerine365\lib\Selectors\Multiuserselector\MultiUserSelector;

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


class UserselectorAdmController extends AdmController
{
    protected $multiUserSelector;

    protected $tabFilters =  array();

    protected $requestObj;

    protected $requestArray = [];

    protected $selection = 'user';


    public $tabs = ['user' => false,
                        'group' => false,
                        'org' => false,
                        'role' => false,
                        'level' => false];

    public function init()
    {
        $this->requireLogin();

        $this->_mvc_name = 'multiuserselector';
        $this->requestObj = $this->request->getMethod() == 'POST' ? $this->request->request : $this->request->query;
        $this->requestArray = array_merge($this->request->request->all(), $this->request->query->all());
        $this->multiUserSelector = new MultiUserSelector($this->requestArray);

        if (array_key_exists('instance', $this->requestArray)) {
            $instanceType = $this->requestArray['instance'];

            $this->multiUserSelector->setAccessProcessor($instanceType);

            if(\Util::config('multiuserselector.use_filter.' . $instanceType)) {
                $this->tabs = array_diff_key($this->tabs, array_flip(['org', 'role']));
            }
        }

        $tabs = array_key_exists('tab_filters', $this->requestArray) ? $this->requestArray['tab_filters'] : array_keys($this->tabs);

        // wherever groups can be chosen, the three user levels (User, Administrator, Super administrator) can be chosen too
        if (is_array($tabs) && in_array('group', $tabs, true) && !in_array('level', $tabs, true)) {
            $tabs[] = 'level';
        }

        if(count($tabs)) {
            foreach ($tabs as $tabFilter) {
                if (!in_array($tabFilter, array_keys($this->tabs))) {
                    //non è un filtro accettato lo skippo
                    continue;
                }
                $this->tabs[$tabFilter] = true;
                $dataSelectorName = ucfirst($tabFilter) . 'DataSelector';

                $this->multiUserSelector->setDataSelectors($dataSelectorName, $tabFilter);
            }

            $this->selection = $tabs[0];
        }
        return $this;
    }



    public function show()
    {
        $selectedData = [];
        $accessSelection = [];
        $learningFilter = 'none';
        $idOrg = 0;
        $disableAjax = array_key_exists('disable_ajax', $this->requestArray) ? true : false;
        $instanceValue = $this->requestArray['instance'];
        $instanceId = array_key_exists('id', $this->requestArray) ?  $this->requestArray['id'] : 0;
        $showSelectAll = array_key_exists('showSelectAll', $this->requestArray) ? $this->requestArray['showSelectAll'] : false;
        $showUserAlert = array_key_exists('showUserAlert', $this->requestArray) ? $this->requestArray['showUserAlert'] : false;
        $clearSelection = array_key_exists('clearSelection', $this->requestArray) ? $this->requestArray['clearSelection'] : false;
        $selectAllValue = 1;

        if ($instanceValue) {
            if ($clearSelection) {
                $this->multiUserSelector->getAccessProcessor()->setSessionData($instanceValue, []);
            }
            $accessSelection = $this->multiUserSelector->getAccessProcessor()->getSessionData($instanceValue, true);
            if ($instanceId) {
                $accessSelection = $this->multiUserSelector->getAccessList($instanceId, true);
            }
        }


        if (array_key_exists('selected_tab', $this->requestArray) && in_array($this->requestArray['selected_tab'], array_keys($this->tabs))) {
            $this->selection = $this->requestArray['selected_tab'];
        }

        foreach ($this->tabs as $tabKey => $tab) {

            if(!$tab) {
                continue;
            }
            $multiUserSelectorTab = $this->multiUserSelector->retrieveDataSelector($tabKey);

            $columns[$tabKey] = $multiUserSelectorTab->getColumns();
            if (count($multiUserSelectorTab::ADDITIONAL_COLS)) {
                $hiddenColumns = $multiUserSelectorTab->getHiddenColumns();
                $columns[$tabKey] = array_merge($columns[$tabKey], $hiddenColumns);
            }

            if ($disableAjax) {
                $requestParams['op'] = 'selectall';
                $selectedData[$tabKey] = $multiUserSelectorTab->getData($requestParams);
            }
        }

        // Everyone only when it is saved, or nothing is (an empty list is open to all): a saved selection of
        // users, groups or nodes must show as such, not as Everyone
        if ($showSelectAll) {
            $allValue = $this->multiUserSelector->getSelectedAllValue();
            $saved = array_filter((array) ($accessSelection ?? []));
            $selectAllValue = (empty($saved) || in_array($allValue, $saved['org'] ?? [])) ? $allValue : 0;
        }

        if(\Util::config('multiuserselector.use_filter.' . $instanceValue)) {
            $learningFilter = \Util::config('multiuserselector.use_filter.' . $instanceValue);
            $idOrg =  $instanceId;
        }


        // 1Gov: a learning object's access list says which object it is and how to get back to the course's list
        $ogHeader = '';
        if (useNewUi() && $instanceId && in_array($instanceValue, ['organization', 'pubrepo', 'homerepo'], true)) {
            $tables = ['organization' => ['%lms_organization', 'idOrg'], 'pubrepo' => ['%lms_repo', 'idRepo'], 'homerepo' => ['%lms_homerepo', 'idRepo']];
            [$table, $key] = $tables[$instanceValue];
            $row = sql_fetch_row(sql_query('SELECT title, objectType FROM ' . $table . ' WHERE ' . $key . ' = ' . (int) $instanceId));
            if ($row) {
                $ogHeader = ogLoEditContext('Manage access', (string) $row[0], (string) $row[1], '../appLms/index.php?r=lms/lomanager/show', 'h1')
                    . '<p class="og-loedit__intro">Choose the users and groups who can open this learning object, then save.</p>';
            }
        }
        // the report builder: the selector is its second step
        if ($instanceValue === 'reportuser') {
            require_once _lms_ . '/admin/modules/report/report_ui.php';
            $reportData = (array) \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('report_tempdata');
            $isEdit = strpos((string) $instanceId, '_') !== false;
            $backUrl = $isEdit
                ? 'index.php?modname=report&amp;op=modify_name&amp;modid=' . (int) explode('_', (string) $instanceId)[1]
                : 'index.php?modname=report&amp;op=report_category';
            $ogHeader = report_ui_header(report_ui_step_title($reportData), 2, 'Choose who the report should include.', $isEdit, [
                ['label' => 'Back', 'url' => $backUrl, 'class' => 'rb-btn', 'icon' => '<i data-lucide="arrow-left"></i>'],
            ]);
        }
        // 1Gov: the selector's breadcrumb leads back through the pages that opened it, named as those pages name themselves
        if (useNewUi() && $ogHeader === '') {
            $title = rtrim(Lang::t('_MULTIUSERSELECTOR_TITLE', 'standard'), ':');
            // User area in LMS: the Edit view rights buttons of a menu entry, tab or block open the selector
            $middleAreaTrail = [['E-learning Configuration', null], [Lang::t('_MIDDLE_AREA', 'menu'), '../appCore/index.php?modname=middlearea&amp;op=view_area&amp;of_platform=lms']];
            if (in_array($instanceValue, ['lmsmenu', 'lmstab', 'lmsblock'], true)) {
                $title = Lang::t('_VIEW_PERMISSION', 'standard') . ': ' . lcfirst($title);
            }
            // the parent links are written as ../appCore or ../appLms, so they resolve from either app
            $newsletterTrail = [['Contents', null], [Lang::t('_NEWSLETTER', 'admin_newsletter'), '../appCore/index.php?modname=newsletter&amp;of_platform=framework&amp;op=newsletter']];
            $gamificationTrail = [['Gamification Configuration', '../appCore/index.php?r=alms/tiga/gamification']];
            $trail = [
                'lmsmenu' => $middleAreaTrail,
                'lmstab' => $middleAreaTrail,
                'lmsblock' => $middleAreaTrail,
                'group' => [[Lang::t('_GROUPS', 'admin_directory'), 'index.php?r=adm/groupmanagement/show']],
                'role' => [[Lang::t('_FUNCTIONAL_ROLE', 'fncroles'), 'index.php?r=adm/functionalroles/show']],
                'competence' => [['Skills & Competencies', 'index.php?r=adm/competences/show']],
                'multiplecoursesubscription' => [[Lang::t('_COURSE', 'course'), '../appCore/index.php?r=alms/course/show']],
                'coursesubscription' => [[Lang::t('_COURSES', 'course'), '../appCore/index.php?r=alms/course/show']],
                'coursepath' => [[Lang::t('_COURSEPATH', 'coursepath'), '../appCore/index.php?modname=coursepath&op=pathlist&of_platform=lms']],
                'orgnode' => [['User Management', 'index.php?r=adm/usermanagement/show']],
                'adminmanager' => [[Lang::t('_ADMIN_MANAGER', 'menu'), 'index.php?r=adm/adminmanager/show']],
                'message' => [[Lang::t('_MESSAGES', 'menu_over'), '../appLms/index.php?r=message/show']],
                'communication' => [['Contents', null], ['Manage Communications', '../appCore/index.php?r=alms/communication/show']],
                'aggregatedcertificate' => [['E-learning', null], ['Certificates Management', null], [Lang::t('_TITLE_META_CERTIFICATE', 'certificate'), '../appCore/index.php?r=alms/aggregatedcertificate/show']],
                'rule' => [['E-learning', null], [Lang::t('_ENROLLRULES', 'enrollrules'), '../appCore/index.php?r=alms/enrollrules/show']],
                'advicecourse' => [[Lang::t('_ADVICE', 'advice'), '../appLms/index.php?modname=advice&amp;op=advice&amp;tab=advice']],
                'learninggroup' => [[Lang::t('_GROUPS', 'groups'), '../appLms/index.php?modname=groups']],
                'reportschedule' => [[Lang::t('_REPORT', 'report'), '../appLms/index.php?modname=report&amp;op=reportlist'], [Lang::t('_SCHEDULE', 'report'), '../appLms/index.php?modname=report&amp;op=report_schedule']],
                'newsletter' => $newsletterTrail,
                'newslettercourse' => $newsletterTrail,
                'dashboardsetting' => [['Settings', null], ['Dashboard settings', '../appCore/index.php?r=adm/dashboardsettings/show']],
                'jitsimeet' => [[Lang::t('_VIDEOCONFERENCE', 'conference'), '../appLms/index.php?modname=jitsimeet&amp;op=show']],
                'tigapoll' => $gamificationTrail,
                'tigaquiz' => $gamificationTrail,
            ];
            $crumbs = [];
            foreach ($trail[$instanceValue] ?? [] as [$label, $url]) {
                $crumbs[] = ['label' => $label, 'url' => $url];
            }
            $crumbs[] = ['label' => $title];
            $ogHeader = getContentHeader($title, $crumbs);
        }
        $this->render('show', ['og_header' => $ogHeader, 'tabs' => $this->tabs,
                            'selection'=> $this->selection,
                            'columns' => $columns,
                            'ajax' => $disableAjax,
                            'selectedData' => $selectedData,
                            'instanceValue' => $instanceValue,
                            'instanceId' => $instanceId,
                            'accessSelection' => $accessSelection,
                            'showSelectAll' => $showSelectAll,
                            'showUserAlert' => $showUserAlert,
                            'selectAllValue' => $selectAllValue,
                            'learningFilter' => $learningFilter,
                            'idOrg' => $idOrg,
                            'debug' => array_key_exists('debug', $this->requestArray) ? $this->requestArray['debug'] : false
                        ]);
    }


    public function getDataTask()
    {

        $dataType = $this->requestArray['dataType'];
        $params = array_merge($this->requestArray, ['json_format' => true]);

        switch($dataType) {
            case 'user':
            case 'group':
            case 'role':
            case 'level':
                $response = $this->multiUserSelector->retrieveDataselector($dataType)->getData($params);

                break;
            default:


                $response = $this->multiUserSelector->retrieveDataselector('org')->getData($this->requestArray);
                break;
        }

        echo $response;
    }


    public function associate()
    {

        $instanceId = $this->requestArray['id'];

        $selection =  explode(',', $this->requestArray['selected']);
        $exclusion =  explode(',', $this->requestArray['excluded']);
        $allSelections =  explode(',', $this->requestArray['allselection']);
        $allIdst =  array_key_exists('all_idst', $this->requestArray) ? (int) $this->requestArray['all_idst'] : 0;

        //if allidst is checked empty all selections

        if ($allIdst) {
            $allSelections = $selection = $exclusion = [];
            $selection[] = $allIdst;
        }
        if (count($allSelections)) {
            foreach ($allSelections as $allSelection) {
                if (in_array($allSelection, array_keys($this->tabs))) {
                    $boundSelection = $this->multiUserSelector->retrieveDataselector($allSelection)->getAllSelection($exclusion);

                    $cleanArray = array_diff(array_unique($selection), $exclusion); //remove exclude delements

                    $selection = array_unique(array_merge($cleanArray, $boundSelection));
                }
            }
        }

        $result = $this->multiUserSelector->associate($instanceId, $selection);

        $responseMethod = 'response' . ucfirst($result['type']);
        if(method_exists($this, $responseMethod)) {
            $this->$responseMethod($result);
        } else {
            throw new Exception('$responseMethod not implemented');
        }

    }


    public function getOrgChartData()
    {
        $accessSelection = [];

        $instanceValue = $this->requestArray['instance'];
        $instanceId = $this->requestArray['id'];

        if ($instanceValue && $instanceId) {
            $accessSelection = $this->multiUserSelector->getAccessList($instanceValue, $instanceId);
        }

        $params['selected_nodes'] = $accessSelection;
        echo $this->multiUserSelector->retrieveDataselector('org')->getData($this->requestArray);
    }


    public function responseRedirect(array $params)
    {
        return Util::jump_to($params['redirect'],'', $params['folder']);
    }

    public function responseRender(array $params)
    {
        $this->_mvc_name = $params['subFolderView'];

        return $this->render($params['view'], $params['params'], false, $params['additionalPaths']);
    }
}
