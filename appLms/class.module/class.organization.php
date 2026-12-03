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

class Module_Organization extends LmsModule
{
    public $treeView = null;
    public $repoDb = null;
    public $select_destination = false;

    //class constructor
    public function __construct($module_name = '')
    {
        parent::__construct('organization');
    }

    public function loadHeader()
    {
        //EFFECTS: write in standard output extra header information
        global $op;
        $GLOBALS['page']->setWorkingZone('page_head');
        $GLOBALS['page']->add('<link href="' . getPathTemplate() . 'style/base-old-treeview.css" rel="stylesheet" type="text/css" />');
        /*$GLOBALS['page']->add( '<link href="'.getPathTemplate().'style/style_organizations.css" rel="stylesheet" type="text/css" />');*/
        return;
    }

    public function initialize()
    {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . "/modules/$this->module_name/$this->module_name.php");
        $ready = false;
        $this->lang = Tangerine365Language::createInstance('organization', 'lms');

        if (isset($_GET['sor']) && false) {
            // reload from previously saved session
            require_once \Tangerine365\lib\Tangerine365::inc(_adm_ . '/lib/lib.sessionsave.php');
            $saveObj = new Session_Save();
            $saveName = $_GET['sor'];
            if ($saveObj->nameExists($saveName)) {
                $this->treeView = &$saveObj->load($saveName);
                $this->repoDb = &$this->treeView->tdb;
                $ready = true;
                $saveObj->delete($saveName);
                $this->treeView->extendedParsing($_REQUEST, $_REQUEST, $_REQUEST);
                $this->treeView->refreshTree();
            }
        }

        if (!$ready) {
            // contruct and initialize TreeView to manage public repository
            $id_course = \Tangerine365\lib\Get::req('courseid', DOTY_INT, $this->session->get('idCourse'));
            $this->repoDb = new OrgDirDb($id_course);

            /* TODO: ACL */
            if (!checkPerm('lesson', true, 'storage')) {
                $this->repoDb->setFilterVisibility(true);
                $this->repoDb->setFilterAccess(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getArrSt());
            }

            $this->treeView = new Org_TreeView($this->repoDb, 'organization', $this->lang->def('_ORGROOTNAME', 'organization'));
            $this->treeView->mod_name = 'organization';
            $this->treeView->setLanguage($this->lang);

            require_once \Tangerine365\lib\Tangerine365::inc(_adm_ . '/lib/lib.sessionsave.php');
            $saveObj = new Session_Save();
            $saveName = 'organization' . $id_course;
            if ($saveObj->nameExists($saveName)) {
                $this->treeView->setState($saveObj->load($saveName));
                $ready = true;
                $saveObj->delete($saveName);
                //$this->treeView->extendedParsing( $_POST, $_POST, $_POST);
                $this->treeView->parsePositionData($_REQUEST, $_REQUEST, $_REQUEST);
                $this->treeView->refreshTree();
            } else {
                //$this->treeView->extendedParsing( $_POST, $_POST, $_POST);
                $this->treeView->parsePositionData($_REQUEST, $_REQUEST, $_REQUEST);
            }
        }
        if ($this->select_destination) {
            $this->treeView->setOption(REPOOPTSHOWONLYFOLDER, true);
        }
    }

    public function isSuperActive()
    {
        if ($this->treeView === null) {
            $this->initialize();
        }
        if ($this->treeView->op == 'movefolder') {
            return true;
        }

        return false;
    }

    public function isFindingDestination()
    {
        return $this->treeView->op == 'copyLOSel';
    }

    public function getUrlParams()
    {
        if ($this->isFindingDestination()) {
            return '&amp;crepo=' . $_GET['crepo'] . '&amp;'
                . $this->treeView->_getOpCopyLOSel() . '=1"';
        }

        return '';
    }

    public function hideTab()
    {
        switch ($this->treeView->op) {
            case 'createLO':
            case 'createLOSel':
            case 'editLO':
            case 'playitem':
            case 'org_categorize':
            case 'org_opcategorize':
            case 'org_select_sco':
            case 'org_categorize_sco':
            case 'org_opproperties':
            case 'org_properties':
            case 'org_opaccess':
            case 'org_access':
                return true;
        }

        $op = Tangerine365\lib\Get::req('op', DOTY_STRING, '');
        switch ($op) {
            case 'org_select_sco':
            case 'org_categorize_sco':
                return true;
        }

        return false;
    }

    public function getExtraTop()
    {
        global $modname;
        if ($this->isFindingDestination()) {
            require_once \Tangerine365\lib\Tangerine365::inc(_adm_ . '/lib/lib.sessionsave.php');
            $saveObj = new Session_Save();
            $saveName = $_GET['crepo'];
            if ($saveObj->nameExists($saveName)) {
                $saveData = &$saveObj->load($saveName);

                return '<div class="std_block">'
                    . '<form id="homereposhow" method="post"'
                    . ' action="index.php?modname=' . $modname
                    . '&amp;op=display&amp;crepo=' . $_GET['crepo'] . '&amp;'
                    . $this->treeView->_getOpCopyLOSel() . '=1"'
                    . ' >' . "\n"
                    . '<input type="hidden" id="authentic_request_org" name="authentic_request" value="' . Util::getSignature() . '" />'
                    . $this->lang->def('_REPOSELECTDESTINATION')
                    . ' <img src="' . getPathImage() . 'lobject/' . $saveData['objectType']
                    . '.gif" alt="' . $saveData['objectType']
                    . '" title="' . $saveData['objectType'] . '"/>'
                    . $saveData['name'];
            }
        }

        return '';
    }

    public function getExtraBottom()
    {
        global $modname;
        if ($this->isFindingDestination()) {
            return '<img src="' . $this->treeView->_getCopyImage() . '" alt="' . $this->lang->def('_REPOPASTELO') . '" /> '
                . '<input type="submit" value="' . $this->lang->def('_REPOPASTELO') . '" class="LVAction"'
                . ' name="' . $this->treeView->_getOpCopyLOEndOk() . '" />'
                . ' <img src="' . $this->treeView->_getCancelImage() . '" alt="' . $this->treeView->_getCancelAlt() . '" />'
                . '<input type="submit" class="LVAction" value="' . $this->treeView->_getCancelLabel() . '"'
                . ' name="' . $this->treeView->_getOpCopyLOEndCancel() . '" id="' . $this->treeView->_getOpCopyLOEndCancel() . '" />'
                . '</form>'
                . '</div>';
        }

        return '';
    }

    public function setOptions($select_destination)
    {
        $this->select_destionation = $select_destination;
        if ($this->treeView !== null) {
            $this->treeView->setOption(REPOOPTSHOWONLYFOLDER, true);
        }
    }

    public function hideLateralMenu()
    {
        if ($this->session->has('test_assessment')) {
            return true;
        }
        if ($this->session->has('direct_play')) {
            return true;
        }

        return false;
    }

    public function loadBody()
    {
        global $op, $modname;

        if ($this->treeView === null) {
            $this->initialize();
        }

        // tree indipendent play lo -----------------------------------------------

        if ($GLOBALS['op'] == 'scorm_track') {
            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/organization/orgresults.php');
            $user = Tangerine365\lib\Get::req('id_user', DOTY_INT, false);
            $org = Tangerine365\lib\Get::req('id_org', DOTY_INT, false);
            getTrackingTable($user, $org);

            return;
        }

        if ($GLOBALS['op'] == 'scorm_history') {
            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/organization/orgresults.php');
            $user = Tangerine365\lib\Get::req('id_user', DOTY_INT, false);
            $obj = Tangerine365\lib\Get::req('id_obj', DOTY_INT, false);
            getHistoryTable($user, $obj);

            return;
        }

        if ($GLOBALS['op'] == 'scorm_interactions') {
            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/organization/orgresults.php'); //__FILE__.'/appLms/modules/organization/orgresults.php');
            $user = Tangerine365\lib\Get::req('id_user', DOTY_INT, false);
            $track = Tangerine365\lib\Get::req('id_track', DOTY_INT, false);
            getInteractionsTable($user, $track);

            return;
        }

        if ($GLOBALS['op'] === 'test_track') {
            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/organization/orgresults.php');
            $user = Tangerine365\lib\Get::req('id_user', DOTY_INT, false);
            $org = Tangerine365\lib\Get::req('id_org', DOTY_INT, false);
            getCompilationTable($user, $org);

            return;
        }

        if ($GLOBALS['op'] === 'track_details') {
            $type = Tangerine365\lib\Get::req('type', DOTY_STRING);
            $user = Tangerine365\lib\Get::req('id_user', DOTY_INT, false);
            $org = Tangerine365\lib\Get::req('id_org', DOTY_INT, false);

            if ($lo_class = createLO($type)) {
                $lo_class->trackDetails($user, $org);
            }

            return;
        }

        if ($GLOBALS['op'] == 'custom_playitem') {

            if(isMobileAppRequest()){
                Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/templates/modern/assets/css/mobileapp_style.css', true, true);
            }

            require_once \Tangerine365\lib\Tangerine365::inc(_adm_ . '/lib/lib.sessionsave.php');
            $saveObj = new Session_Save();
            $saveName = $saveObj->getName('organization' . $this->session->get('idCourse'), true);
            $saveObj->save($saveName, $this->treeView->getState());

            $id_item = \Tangerine365\lib\Get::req('id_item', DOTY_INT, 0);
            if(!$this->repoDb->getFolderById($id_item)){
                // LIMIT, not "TOP 1": TOP is SQL Server only and failed on MySQL (the MSSQL driver rewrites LIMIT)
                $query = "SELECT idCourse from %lms_organization WHERE idOrg = " . (int) $id_item . " LIMIT 0, 1";
                $res = sql_query($query);
                $idCourse = 0;
                if($res && sql_num_rows($res)){
                    list($idCourse) = sql_fetch_row($res);
                }
                // the item belongs to another course than the current one: only open it for a user enrolled in that
                // course (or a superadmin), otherwise any learner could play and complete any course's material by id
                $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
                if ((int) $idCourse > 0 && $user->getUserLevelId() != ADMIN_GROUP_GODADMIN
                    && !sql_num_rows(sql_query('SELECT idUser FROM %lms_courseuser WHERE idUser = ' . (int) $user->getIdSt() . ' AND idCourse = ' . (int) $idCourse))) {
                    $idCourse = 0;
                }
                $this->repoDb = new OrgDirDb($idCourse);
            }
            $folder = $this->repoDb->getFolderById($id_item);
            $idItem = $folder ? $folder->otherValues[REPOFIELDIDRESOURCE] : 0;
            $lo = $folder ? createLO($folder->otherValues[REPOFIELDOBJECTTYPE], $idItem) : false;
            if (!$lo) {
                // an unknown or removed learning object used to end in a fatal error ("... on false", HTTP 500)
                $back = (isset($_GET['edit']) && $_GET['edit']) ? 'index.php?r=lms/lomanager/show' : 'index.php?r=lms/lo/show';
                $GLOBALS['page']->add(useNewUi()
                    ? '<div class="og-empty" role="status"><span class="og-empty__icon"><i data-lucide="file-x" aria-hidden="true"></i></span>'
                        . '<p class="og-empty__title">This material is not available</p>'
                        . '<p class="og-empty__text">It may have been removed from the course.</p>'
                        . '<a class="btn btn-default" href="' . $back . '">Back to course materials</a></div>'
                    : getErrorUi(Lang::t('_OPERATION_FAILURE', 'standard')) . getBackUi($back, Lang::t('_BACK', 'standard')), 'content');

                return;
            }
            if (isset($_GET['edit']) && $_GET['edit']) {
                $back_url = 'index.php?r=lms/lomanager/show';
            } else {
                $back_url = 'index.php?r=lms/lo/show';
            }
            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/track.object.php');

            //#11944 ,  can view LO by teacher
            if (Track_Object::isPrerequisitesSatisfied(
                $folder->otherValues[ORGFIELDPREREQUISITES],
                \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()
            ) || (isset($_GET['edit']) && $_GET['edit'])) {
                $lo->play(
                    $idItem,
                    $folder->otherValues[ORGFIELDIDPARAM],
                    $back_url
                );
            } else {
                if (useNewUi()) {
                    // 1Gov: the prerequisites of this material are not met yet; say so inside the course page (with the
                    // way back) instead of a bare text page. The rule itself is unchanged.
                    $GLOBALS['page']->add('<div class="og-empty" role="status"><span class="og-empty__icon"><i data-lucide="lock" aria-hidden="true"></i></span>'
                        . '<p class="og-empty__title">This material is locked</p>'
                        . '<p class="og-empty__text">Complete the materials it depends on first, then come back to it.</p>'
                        . '<a class="btn btn-default" href="' . $back_url . '">Back to course materials</a></div>', 'content');

                    return;
                }
                exit("You don't have permissions");
            }

            return;
        }

        // tree indipendent play end --------------------------------------------
        if ($GLOBALS['op'] == 'custom_enditem') {
            $lang = Tangerine365Language::createInstance('organization', 'lms');

            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/track.object.php');
            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.stats.php');

            $id_item = importVar('id_item');

            $folder = $this->repoDb->getFolderById($id_item);

            $objectType = $folder->otherValues[REPOFIELDOBJECTTYPE];
            $idResource = $folder->otherValues[REPOFIELDIDRESOURCE];
            $idParams = $folder->otherValues[ORGFIELDIDPARAM];
            $isTerminator = $folder->otherValues[ORGFIELDISTERMINATOR];
            //With this direct_play courses was set as finished if is passed the object automatically without needing to set it as finish course object
            $idCourse = $this->session->get('idCourse');

            if ($isTerminator) {
                require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');
                $idTrack = Track_Object::getIdTrackFromCommon($id_item, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
                $track = createLOTrack($idTrack, $objectType, $idResource, $idParams, '');
                require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.coursecompletion.php');
                $idUser = (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
                // a learner sent back to take new objects must complete them too
                if (($track->getStatus() == 'completed' || $track->getStatus() == 'passed')
                    && !CourseCompletion::hasPendingNewObjects((int) $idCourse, $idUser)) {
                    if (!saveTrackStatusChange((int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), (int) $idCourse, _CUS_END)) {
                        errorCommunication($lang->def('_OPERATION_FAILURE'));

                        return;
                    }
                }
            }

            if (Tangerine365\lib\Get::req('edit', DOTY_INT, 0) > 0) {
                Util::jump_to('index.php?modname=storage&op=display');
            }

            if ($this->session->has('direct_play')) {
                $from = Tangerine365\lib\Get::req('from', DOTY_ALPHANUM, '');
                //reset cache for the notication
                UpdatesLms::resetCache();

                // autoplay with more than an object and the first one is completed

                require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.orgchart.php');
                $orgman = new OrganizationManagement($this->session->get('idCourse'));
                $first_lo = &$orgman->getInfoWhereType(false, $this->session->get('idCourse'));

                if (count($first_lo) >= 2) {
                    // if we have more than an object we need to play the first one until it's completed
                    $obj = array_shift($first_lo);
                    $query = 'SELECT status FROM %lms_commontrack WHERE idReference = ' . (int) $obj['id_org'] . ' AND idUser = ' . (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getId();
                    list($status) = sql_fetch_row(sql_query($query));
                    if ($status == 'completed' || $status == 'passed') {
                        // we have more then one object and the first one is complete, we can go to the course first page
                        $this->session->remove('direct_play');
                        $this->session->save();
                        $first_page = firstPage();
                        $this->session->set('current_main_menu', $first_page['idMain']);
                        $this->session->set('sel_module_id', $first_page['idModule']);
                        $this->session->save();
                        Util::jump_to('index.php?modname=' . $first_page['modulename'] . '&op=' . $first_page['op'] . '&id_module_sel=' . $first_page['idModule']);
                    }
                }
                // back and out of the course
                switch ($from) {
                    case 'catalogue':
                        Util::jump_to('index.php?r=lms/catalog/show&sop=unregistercourse');
                        break;
                    case 'lo_plan':
                        Util::jump_to('index.php?r=lms/mycourses/show&mycourses_tab=tb_elearning&sop=unregistercourse');
                        break;
                    case 'lo_history':
                        Util::jump_to('index.php?r=lms/mycourses/show&mycourses_tab=tb_elearning&current_tab=lo_history&sop=unregistercourse');
                        break;
                    default:
                        Util::jump_to('index.php?r=lms/mycourses/show&mycourses_tab=tb_elearning&sop=unregistercourse');
                        break;
                }
            }
        }

        //--- direct edit item -----------------------------------------------------
        if ($GLOBALS['op'] == 'direct_edit_item') {
            $id_item = Tangerine365\lib\Get::req('id_item', DOTY_INT, 0);
            $this->treeView->op = 'editLO';
        }

        //custom mark object as complete
        if ($GLOBALS['op'] == 'mark_item_as_completed') {
            $id_item = Tangerine365\lib\Get::req('id_item', DOTY_INT, 0);
            if(!$this->repoDb->getFolderById($id_item)){
                // LIMIT, not "TOP 1": TOP is SQL Server only and failed on MySQL (the MSSQL driver rewrites LIMIT)
                $query = "SELECT idCourse from %lms_organization WHERE idOrg = " . (int) $id_item . " LIMIT 0, 1";
                $res = sql_query($query);
                $idCourse = 0;
                if($res && sql_num_rows($res)){
                    list($idCourse) = sql_fetch_row($res);
                }
                // the item belongs to another course than the current one: only open it for a user enrolled in that
                // course (or a superadmin), otherwise any learner could play and complete any course's material by id
                $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
                if ((int) $idCourse > 0 && $user->getUserLevelId() != ADMIN_GROUP_GODADMIN
                    && !sql_num_rows(sql_query('SELECT idUser FROM %lms_courseuser WHERE idUser = ' . (int) $user->getIdSt() . ' AND idCourse = ' . (int) $idCourse))) {
                    $idCourse = 0;
                }
                $this->repoDb = new OrgDirDb($idCourse);
            }
            $folder = $this->repoDb->getFolderById($id_item);
            $idItem = $folder ? $folder->otherValues[REPOFIELDIDRESOURCE] : 0;
            $lo = $folder ? createLO($folder->otherValues[REPOFIELDOBJECTTYPE], $idItem) : false;
            if (!$lo) {
                // an unknown or removed learning object used to end in a fatal error ("... on false", HTTP 500)
                $back = (isset($_GET['edit']) && $_GET['edit']) ? 'index.php?r=lms/lomanager/show' : 'index.php?r=lms/lo/show';
                $GLOBALS['page']->add(useNewUi()
                    ? '<div class="og-empty" role="status"><span class="og-empty__icon"><i data-lucide="file-x" aria-hidden="true"></i></span>'
                        . '<p class="og-empty__title">This material is not available</p>'
                        . '<p class="og-empty__text">It may have been removed from the course.</p>'
                        . '<a class="btn btn-default" href="' . $back . '">Back to course materials</a></div>'
                    : getErrorUi(Lang::t('_OPERATION_FAILURE', 'standard')) . getBackUi($back, Lang::t('_BACK', 'standard')), 'content');

                return;
            }
            if (isset($_GET['edit']) && $_GET['edit']) {
                $back_url = 'index.php?r=lms/lomanager/show';
            } else {
                $back_url = 'index.php?r=lms/lo/show';
            }
            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/track.object.php');

            if (method_exists($lo, 'markAsComplete')) {
                $lo->markAsComplete(
                    $idItem,
                    $folder->otherValues[ORGFIELDIDPARAM],
                    $back_url
                );
            }
            else{
                Util::jump_to($back_url);
            }

            return;
        }

        // normal tree function --------------------------------------------

        $this->treeView->playOnly = ($modname == 'organization');

        // Without an open course a new object is uploaded but never attached (the saved state is keyed by the course),
        // which happens when the session expired and the sign-in lands straight on the content page: stop before the upload.
        if (in_array($this->treeView->op, ['createLO', 'createLOSel'], true) && (int) $this->session->get('idCourse') <= 0) {
            // the content page then shows its "No course is open" note (LomanagerLmsController::noCourseOpenText())
            Util::jump_to('index.php?r=lms/lomanager/show');
        }

        switch ($this->treeView->op) {
            case 'import':
                import($this->treeView);
                break;
            case 'createLO':
                global $modname;
                // save state

                require_once \Tangerine365\lib\Tangerine365::inc(_adm_ . '/lib/lib.sessionsave.php');
                $saveObj = new Session_Save();
                $saveName = $saveObj->getName('organization' . $this->session->get('idCourse'), true);
                $saveObj->save($saveName, $this->treeView->getState());

                $GLOBALS['page']->add($this->treeView->LOSelector($modname, 'index.php?r=lms/lomanagerorganization/completeAction&op=display&sor=' . $saveName . '&'
                    . $this->treeView->_getOpCreateLOEnd() . '=1'), 'content');
                break;
            case 'createLOSel':
                global $modname;
                // save state
                require_once \Tangerine365\lib\Tangerine365::inc(_adm_ . '/lib/lib.sessionsave.php');
                $saveObj = new Session_Save();
                $saveName = $saveObj->getName('organization' . $this->session->get('idCourse'), true);
                $saveObj->save($saveName, $this->treeView->getState());

                $parentId = (int) $_REQUEST['treeview_selected_organization'];
                // start learning object creation
                $lo = createLO($_REQUEST['radiolo']);

                if ($lo !== false) {
                    $lo->create('index.php?r=lms/lomanagerorganization/completeAction&op=display&sor=' . $saveName . '&'
                        . $this->treeView->_getOpCreateLOEnd() . '=1');
                } else {
                    $GLOBALS['page']->addStart(
                        getTitleArea($this->lang->def('_ORGANIZATION', 'organization', 'lms'), 'organization')
                        . '<div class="std_block">',
                        'content'
                    );
                    $GLOBALS['page']->addEnd('</div>', 'content');
                    if (\Tangerine365\lib\Tangerine365::errorsExists()) {
                        UIFeedback::error(\Tangerine365\lib\Tangerine365::getFormattedErrors(true));
                    }
                    organization($this->treeView);
                }
                break;
            case 'editLO':
                global $modname;
                // save state
                require_once \Tangerine365\lib\Tangerine365::inc(_adm_ . '/lib/lib.sessionsave.php');
                $saveObj = new Session_Save();
                $saveName = $saveObj->getName('organization' . $this->session->get('idCourse'), true);
                $saveObj->save($saveName, $this->treeView->getState());

                $folder = $this->repoDb->getFolderById($this->treeView->getSelectedFolderId());
                $lo = createLO($folder->otherValues[REPOFIELDOBJECTTYPE]);
                $lo->edit($folder->otherValues[REPOFIELDIDRESOURCE], 'index.php?r=lms/lo/organization&id_course=1');
                break;
            case 'playitem':
                global $modname;
                // save state
                require_once \Tangerine365\lib\Tangerine365::inc(_adm_ . '/lib/lib.sessionsave.php');
                $saveObj = new Session_Save();
                $saveName = $saveObj->getName('organization' . $this->session->get('idCourse'), true);
                $saveObj->save($saveName, $this->treeView->getState());

                $folder = $this->repoDb->getFolderById($this->treeView->getItemToPlay());

                $lo = createLO($folder->otherValues[REPOFIELDOBJECTTYPE]);

                $idItem = $folder->otherValues[REPOFIELDIDRESOURCE];
                $back_url = 'index.php?r=lms/lomanagerorganization/completeAction&op=organization&sor=' . $saveName . '&'
                    . $this->treeView->_getOpPlayEnd()
                    . '=' . $folder->id;

                $lo->play(
                    $idItem,
                    $folder->otherValues[ORGFIELDIDPARAM],
                    $back_url
                );
                break;
            case 'copyLOSel':
                $GLOBALS['page']->add($this->treeView->load());
                break;
            case 'createLOEnd':
            case 'copyLOEndOk':
            case 'copyLOEndCancel':
                global $modname;
                require_once \Tangerine365\lib\Tangerine365::inc(_adm_ . '/lib/lib.sessionsave.php');
                $saveObj = new Session_Save();
                $saveName = $_GET['crepo'];
                if ($saveObj->nameExists($saveName)) {
                    $saveData = &$saveObj->load($saveName);
                    $saveObj->delete($saveName);
                    Util::jump_to(' index.php?r=lms/lomanagerorganization/completeAction&op=' . $saveData['repo']);
                }
                Util::jump_to('index.php?r=lms/lomanagerorganization/completeAction&op=display');
                break;
            case 'copyLO':
                global $modname;
                // save state
                require_once \Tangerine365\lib\Tangerine365::inc(_adm_ . '/lib/lib.sessionsave.php');
                $saveObj = new Session_Save();
                $saveName = $saveObj->getName('crepo', true);
                $folder = $this->treeView->tdb->getFolderById($this->treeView->selectedFolder);
                $saveData = ['repo' => 'organization',
                    'id' => $this->treeView->getSelectedFolderId(),
                    'objectType' => $folder->otherValues[REPOFIELDOBJECTTYPE],
                    'name' => $folder->otherValues[REPOFIELDTITLE],
                    'idResource' => $folder->otherValues[REPOFIELDIDRESOURCE],
                ];
                $saveObj->save($saveName, $saveData);
                Util::jump_to('index.php?r=lms/lomanagerorganization/completeAction&op=display&crepo=' . $saveName . '&'
                    . $this->treeView->_getOpCopyLOSel() . '=1');
                // no break
            case 'display' :
            case 'organization' :
            default:
                if (\Tangerine365\lib\Tangerine365::errorsExists()) {
                    UIFeedback::error(\Tangerine365\lib\Tangerine365::getFormattedErrors(true));
                }
                organization($this->treeView);

                break;
        }
    }

    public function useExtraMenu()
    {
        return false;
    }

    public function loadExtraMenu()
    {
    }
}

//create class istance
