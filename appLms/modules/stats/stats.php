<?php defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/organization/orglib.php');
require_once _lms_ . '/lib/lib.stats.php';

Util::get_css('lms-scormplayer.css', false, true);

class StatOrg_TreeDb extends OrgDirDb
{
    public $stat_filter_on_items = false;
    public $filterGroup = false;

    public function _getOtherTables($tname = false)
    {
        $prefix = $GLOBALS['prefix_lms'];
        if ($this->filterGroup !== false) {
            echo "\n\n<!-- filterGroup: " . $this->filterGroup . '-->';
            if ($tname === false) {
                return ' LEFT JOIN ' . $prefix . '_organization_access'
                    . ' ON ( ' . $prefix . '_organization.idOrg = ' . $prefix . '_organization_access.idOrgAccess '
                    . '   AND ' . $prefix . '_organization_access.kind = \'group\' )';
            } /*.' LEFT JOIN '.$prefix.'_coursegroupuser'
            .' ON ('.$prefix."_organization_access.kind = 'group'"
            .'     AND '.$prefix.'_organization_access.value = '.$prefix.'_coursegroupuser.idGroup )';*/
            else {
                return ' LEFT JOIN ' . $prefix . '_organization_access'
                    . ' ON ( ' . $tname . '.idOrg = ' . $prefix . '_organization_access.idOrgAccess '
                    . '   AND ' . $prefix . '_organization_access.kind = \'group\' )';
            }
            /*.' LEFT JOIN '.$prefix.'_coursegroupuser'
            .' ON ('.$prefix."_organization_access.kind = 'group'"
            .'     AND '.$prefix.'_organization_access.value = '.$prefix.'_coursegroupuser.idGroup )';*/
        } else {
            return '';
        }
    }

    public function _getOtherFields($tname = false)
    {
        if ($tname === false) {
            return ', title, objectType, idResource, idCategory, idUser, '
                . 'idAuthor, version, difficult, description, language, '
                . 'resource, objective, dateInsert, isTerminator, idParam, visible, milestone, width, height, publish_from, publish_to, access, publish_for ';
        } else {
            return ', ' . $tname . '.title,' . $tname . '.objectType,'
                . $tname . '.idResource, ' . $tname . '.idCategory, '
                . $tname . '.idUser, ' . $tname . '.idAuthor, ' . $tname . '.version, '
                . $tname . '.difficult, ' . $tname . '.description, '
                . $tname . '.language, ' . $tname . '.resource, '
                . $tname . '.objective, ' . $tname . '.dateInsert , '
                . $tname . '.idCourse,'
                . $tname . '.prerequisites, '
                . $tname . '.isTerminator, '
                . $tname . '.idParam, '
                . $tname . '.visible, '
                . $tname . '.milestone, '
                . $tname . '.width,'
                . $tname . '.height, '
                . $tname . '.publish_from, '
                . $tname . '.publish_to, '
                . $tname . '.access, '
                . $tname . '.publish_for ';
        }
    }

    public function _getFilter($tname = false)
    {
        $prefix = $GLOBALS['prefix_lms'];
        $result = '';
        if ($tname === false) {
            if ($this->stat_filter_on_items) {
                $result .= " AND (idCourse = '" . $this->idCourse . "')"
                    . ' AND (idObject <> 0)';
            } else {
                $result .= " AND (idCourse = '" . $this->idCourse . "')";
            }
        } else {
            if ($this->stat_filter_on_items) {
                $result .= ' AND (' . $tname . ".idCourse = '" . $this->idCourse . "')"
                    . ' AND (' . $tname . '.idObject <> 0)';
            } else {
                $result .= ' AND (' . $tname . ".idCourse = '" . $this->idCourse . "')";
            }
        }
        if ($this->filterGroup !== false) {
            $result .= ' AND ( ' . $prefix . "_organization_access.value = '" . (int)$this->filterGroup . "'"
                . '  OR ' . $prefix . '_organization_access.value IS NULL '
                . ')';
            /*if( $tname === FALSE )
                $result .= ' AND ( '.$prefix.'_organization.idOrg = '.$prefix.'_organization_access.idOrgAccess '
                          .'   AND '.$prefix.'_organization_access.kind = \'group\' )';
            else
                $result .= ' AND ( '.$tname.'.idOrg = '.$prefix.'_organization_access.idOrgAccess '
                          .'   AND '.$prefix.'_organization_access.kind = \'group\' )';*/
        }

        return $result;
    }

    public function _getJoinFilter($tname = false)
    {
        return false;
        if ($this->filterGroup !== false) {
            $prefix = $GLOBALS['prefix_lms'];

            return $tname . '.idOrg = ' . $prefix . '_organization_access.idOrgAccess';
        } else {
            return false;
        }
    }
}

define('ONEUSERVIEW', '1');
define('ITEMSVIEW', '2');

class StatOrg_TreeView extends Org_TreeView
{
    public $kindOfView = ONEUSERVIEW;
    public $stat_idUser;

    public function extendedParsing($arrayState, $arrayExpand, $arrayCompress)
    {
    }

    public function printElement(&$stack, $level)
    {
        $out = TreeView::printElement($stack, $level);
        if ($this->kindOfView == ONEUSERVIEW) {
            $out .= $this->printElementOneUser($stack, $level);
        } else {
            $out .= $this->printElementItem($stack, $level);
        }

        return $out;
    }

    public function printElementItem(&$stack, $level)
    {
        if ($level > 0) {
            $arrData = $stack[$level]['folder']->otherValues;
            if (is_array($arrData) && $arrData[3] != '') {
                // a link to the object's own page (its name in the heading, a way back): the tree's play button only
                // appended the report under this list, with the list's heading
                return '<a class="OrgPlay" href="index.php?modname=stats&amp;op=statitem&amp;idItem=' . (int) $stack[$level]['folder']->id . '"'
                    . ' title="' . $this->_getOpPlayTitle() . '"><i data-lucide="eye" aria-hidden="true"></i></a>';
            }
        }
    }

    public function printElementOneUser(&$stack, $level)
    {
        if ($level > 0) {
            $arrData = $stack[$level]['folder']->otherValues;
            if (is_array($arrData) && $arrData[3] != '') {
                require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/track.object.php');
                $status = Track_Object::getStatusFromId(
                    $stack[$level]['folder']->id,
                    $this->stat_idUser);

                return printReport($status, true, ($arrData[1] !== '' ? true : false));
            } else {
                $this->tdb->stat_filter_on_items = true;
                $totC = getSubStatStatusCount($this->stat_idUser,
                    $this->tdb->idCourse,
                    ['completed', 'passed'],
                    $stack[$level]['folder'],
                    $this->tdb);
                $totF = getSubStatStatusCount($this->stat_idUser,
                    $this->tdb->idCourse,
                    ['failed'],
                    $stack[$level]['folder'],
                    $this->tdb);
                $tot = count($this->tdb->getDescendantsId($stack[$level]['folder']));
                $this->tdb->stat_filter_on_items = true;
                $out = '<div class="fright" >';
                $out .= renderProgress($totC, $totF, $tot, 130);
                $out .= '</div>';

                return $out;
            }
        }
    }
}

/**
 * This function print a colored box based on given $status
 * If $returnToCaller id TRUE the function return the output string and
 *  don't put out it.
 *
 * @param string $status the status of the box to be printed
 * @param bool $returnToCaller optional parameter; put it to TRUE to get
 *                               avoid output and give it as return of function
 **/
function printReport($status, $returnToCaller = false, $show_progress = true)
{
    switch ($status) {
        case 'completed':
        case 'passed':
            $div_class = 'reportcomplete';
            break;
        case 'failed':
            $div_class = 'reportfailed';
            break;
        default:
            $div_class = 'reportincomplete';
            break;
    }
    if ($show_progress) {
        $strOut = '<div class="report_on_tree ' . $div_class . '" >';
        if (isset($GLOBALS['statusLabels'][$status])) {
            $strOut .= $GLOBALS['statusLabels'][$status];
        } else {
            $strOut .= Lang::t($status, 'standard');
        }
        $strOut .= '</div>';
    } else {
        $strOut = '';
    }
    if ($returnToCaller) {
        return $strOut;
    } else {
        echo $strOut;
    }
}

function getSubStatStatusCount($stat_idUser, $stat_idCourse, $arrStauts, $folder, &$tdb)
{
    $prefix = $GLOBALS['prefix_lms'];
    $arrItems = $tdb->getDescendantsId($folder);
    if ($arrItems === false) {
        return 0;
    }
    $query = 'SELECT count(ct.idreference)'
        . ' FROM ' . $prefix . '_commontrack ct, ' . $prefix . '_organization org'
        . ' WHERE (ct.idReference = org.idOrg)'
        . "   AND (idUser = '" . (int)$stat_idUser . "')"
        . "   AND (idCourse = '" . (int)$stat_idCourse . "')"
        . '   AND (idOrg IN (' . implode(',', $arrItems) . '))'
        . "   AND (status IN ('" . implode("','", $arrStauts) . "'))";
    if (($rsItems = sql_query($query)) === false) {
        echo $query;
        UiFeedback::error('Error on query to get user count based on status');

        return;
    }

    [$tot] = sql_fetch_row($rsItems);

    //sql_free_result( $rsItems );
    return $tot;
}

define('STATFILTER_ALL_GROUP', -1);
define('STATFILTER_ALL_STATUS', -1000);
define('STATFILTER_ALL_EDITION', -1);

function statuserfilter()
{
    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.table.php');
    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.form.php');
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.subscribe.php');

    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');

    $view_all_perm = checkPerm('view_all_statuser', true);

    $lang = Tangerine365Language::createInstance('stats', 'lms');
    $out = $GLOBALS['page'];
    $form = new Form();
    $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();;

    $out->setWorkingZone('content');

    $GLOBALS['module_assigned_name'][$GLOBALS['modname']] = $lang->def('_STATFORUSER');

    $og = useNewUi();
    $out->add($og
        ? getContentHeader('User stats', [], 'Progress of each learner on this course\'s learning objects.')
        : getTitleArea($lang->def('_STATFORUSER'), 'stats'));
    $out->add($og ? '<div class="std_block og-cstats">' : '<div class="std_block">');

    $group_filter = Tangerine365\lib\Get::req('group_filter', DOTY_INT, STATFILTER_ALL_GROUP);
    $status_filter = Tangerine365\lib\Get::req('status_filter', DOTY_INT, STATFILTER_ALL_STATUS);
    $editions_filter = Tangerine365\lib\Get::req('editions_filter', DOTY_INT, STATFILTER_ALL_EDITION);
    $date_filter = Tangerine365\lib\Get::req('date_filter', DOTY_INT, STATFILTER_ALL_EDITION);
    $user_filter = Tangerine365\lib\Get::req('user_filter', DOTY_MIXED, '');
    $user_filter_sql = sql_escape_string((string) $user_filter); // the name filter goes into LIKE clauses: a quote used to break the query

    $cs = new CourseSubscribe_Manager();
    /*
     * Print form for group and status selection
     */
    $out->add(Form::openForm('statuserfilter', 'index.php?modname=stats&amp;op=statuser', $og ? 'og-cstats__form' : false));
    if ($og) {
        // filter card: the same Form:: fields as below, laid out label-on-top by 1gov-pages.css (.og-cstats__filters)
        $out->add('<section class="og-panel og-cstats__filters" aria-label="Filters"><h2 class="og-panel__title">Filter learners</h2><div class="og-cstats__filter-grid">');
    }

    // ------- Filter on group
    $arr_idst = $aclManager->getBasePathGroupST('/lms/course/' . (int)$idCourse . '/group');
    $arr_result_groups = $aclManager->getGroups($arr_idst);

    $std_content = $aclManager->getContext();
    $aclManager->setContext('/lms/course/' . (int)$idCourse . '/group');

    $arr_groups = [STATFILTER_ALL_GROUP => $lang->def('_ALL')];
    foreach ($arr_result_groups as $idst_group => $info_group) {
        if (!$info_group[ACL_INFO_GROUPHIDDEN]) {
            $arr_groups[$idst_group] = $aclManager->relativeId($info_group[ACL_INFO_GROUPID]);
        }
    }
    $aclManager->setContext($std_content);

    $out->add(Form::getTextField(Lang::t('_FULLNAME', 'standard'), 'user_filter', 'user_filter', 255, $user_filter));

    $out->add(Form::getDropdown(
        $lang->def('_GROUPS'),
        'group_filter',
        'group_filter',
        $arr_groups,
        $group_filter
    ));

    // ------ Filter on status
    $arr_status = [STATFILTER_ALL_STATUS => $lang->def('_FILTERSTATUSSELECTONEOPTION')];
    $arr_status = $arr_status + $cs->getUserStatus();
    $out->add(Form::getDropdown(
        ($og ? Lang::t('_STATUS', 'standard') : $lang->def('_ORDER_BY')) /* it filters by status */,
        'status_filter',
        'status_filter',
        $arr_status,
        $status_filter
    ));

    //--- filter on edition ------------------------------------------------------

    //retrieve edition
    $query = 'SELECT * FROM %lms_course_editions WHERE id_course = ' . (int)$idCourse;
    $res = sql_query($query);

    //is there more any edition ?
    if (sql_num_rows($res) > 0) {
        $arr_editions = [STATFILTER_ALL_EDITION => $lang->def('_FILTEREDITIONSELECTONEOPTION')];

        //list of editions for the dropdown, in the format: "[code] name (date_begin - date_end)"
        while ($einfo = sql_fetch_object($res)) {
            $_label = '';
            if ($einfo->code != '') {
                $_label .= '[' . $einfo->code . '] ';
            }
            if ($einfo->name != '') {
                $_label .= $einfo->neme;
            }
            if (($einfo->date_begin != '' || $einfo->date_begin) && ($einfo->date_end != '' || $einfo->date_end)) {
                $_label .= ' (' . Format::date($einfo->date_begin, 'date')
                    . ' - ' . Format::date($einfo->date_end, 'date') . ')';
            }
            if ($_label == '') {
                //...
            }
            $arr_editions[$einfo->id_edition] = $_label;
        }

        //draw editions dropdown
        $out->add(Form::getDropdown(
            $lang->def('_FILTEREDITIONSELECTTITLE'),
            'editions_filter',
            'editions_filter',
            $arr_editions,
            $editions_filter));
    }
    //--- filter on class ------------------------------------------------------

    //retrieve class (date)
    $query = 'SELECT dt.id_date, dt.code, dt.name, MIN( dy.date_begin ) AS sub_start_date, MAX( dy.date_end ) AS sub_end_date
		FROM %lms_course_date AS dt
		JOIN %lms_course_date_day AS dy ON dy.id_date = dt.id_date
		WHERE dt.id_course = ' . (int)$idCourse . '  AND dy.deleted = 0
		GROUP BY dt.id_date, dt.code, dt.name
		ORDER BY sub_start_date';
    $res = sql_query($query);

    //is there more any edition ?
    if (sql_num_rows($res) > 0) {
        $arr_date = [STATFILTER_ALL_EDITION => $lang->def('_FILTEREDITIONSELECTONEOPTION')];

        //list of editions for the dropdown, in the format: "[code] name (date_begin - date_end)"
        while ($einfo = sql_fetch_object($res)) {
            $_label = '';
            if ($einfo->code != '') {
                $_label .= '[' . $einfo->code . '] ';
            }
            if ($einfo->name != '') {
                $_label .= $einfo->neme;
            }
            if (($einfo->sub_start_date != '' || $einfo->sub_start_date) && ($einfo->sub_end_date != '' || $einfo->sub_end_date)) {
                $_label .= ' (' . Format::date($einfo->sub_start_date, 'date')
                    . ' - ' . Format::date($einfo->sub_end_date, 'date') . ')';
            }
            if ($_label == '') {
                //...
            }
            $arr_date[$einfo->id_date] = $_label;
        }

        //draw editions dropdown
        $out->add(Form::getDropdown(
            $lang->def('_FILTEREDITIONSELECTTITLE'),
            'date_filter',
            'date_filter',
            $arr_date,
            $date_filter));
    }

    //------------------------------------------------------------------------------

    if (isset($_POST['start_filter']) && $_POST['start_filter'] = 1) {
        $out->add(Form::getCheckBox($lang->def('_FILTEROBJECTFINISHED'), 'start_filter', 'start_filter', '1', true));
    } else {
        $out->add(Form::getCheckBox($lang->def('_FILTEROBJECTFINISHED'), 'start_filter', 'start_filter', '1'));
    }

    if ($og) {
        $out->add('</div><div class="og-cstats__filter-actions">'
            . '<button type="submit" class="btn btn-primary" id="gofilter" name="gofilter" value="1"><i data-lucide="filter" aria-hidden="true"></i> ' . $lang->def('_SEARCH') . '</button>'
            . '<a class="btn btn-default" href="index.php?modname=stats&amp;op=statuser">Reset</a></div></section>');
    } else {
        $out->add('<br/>');
        $out->add(Form::getButton('gofilter', 'gofilter', $lang->def('_SEARCH'), 'forma-button my-4'));
    }

    /*
     * Get all students of course that is contained in selected group
     * For any student compute progress
     */

    $tabStat = new Table(Tangerine365\lib\Get::sett('visuItem'), $lang->def('_STATS_USERS'), $lang->def('_STATS_USERS'));
    $tabStat->initNavBar('ini', 'button');
    $limit = $tabStat->getSelectedElement();

    // step 2) load all students of course in selected group
    $lev = false;
    $group_all_members = false;
    if ($group_filter != STATFILTER_ALL_GROUP) {
        $group_all_members = $aclManager->getGroupAllUser($group_filter);
    }
    $students = getSubscribedInfo(
        (int)$idCourse,
        false,
        $lev,
        true,
        ($status_filter != STATFILTER_ALL_STATUS ? $status_filter : false),
        ($editions_filter != STATFILTER_ALL_EDITION ? $editions_filter : false),//false,
        true,
        $user_filter,
        $group_all_members,
        $limit,
        ($date_filter != STATFILTER_ALL_EDITION ? $date_filter : false)
    );

    $query = 'SELECT COUNT(*)'
        . ' FROM %lms_courseuser AS cu'
        . ($user_filter !== '' ? ' JOIN ' . $GLOBALS['prefix_fw'] . '_user AS u ON u.idst = cu.idUser' : '')
        . ' WHERE cu.idCourse = ' . (int)$idCourse
        . ($status_filter != STATFILTER_ALL_STATUS ? " AND cu.status = '" . $status_filter . "'" : '')
        . ($user_filter !== '' ? " AND (u.firstname LIKE '%" . $user_filter_sql . "%' OR u.lastname LIKE '%" . $user_filter_sql . "%' OR u.userid LIKE '%" . $user_filter_sql . "%')" : '')
        . ($group_all_members !== false ? ' AND cu.idUser IN (' . implode(',', array_map('intval', $group_all_members ?: [0])) . ')' : ''); // was "c.idUser": no such alias, the query failed whenever a group was chosen

    [$total_user] = sql_fetch_row(sql_query($query));

    //apply sub admin filters, if needed
    if (!$view_all_perm && \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() == '/framework/level/admin') {
        //filter users
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.preference.php');
        $ctrlManager = new ControllerPreference();
        $ctrl_users = $ctrlManager->getUsers(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
        foreach ($students as $idst => $user_course_info) {
            if (!in_array($idst, $ctrl_users)) {
                // Elimino gli studenti non amministrati
                unset($students[$idst]);
            }
        }
        $total_user = count($students);
    }

    $content_h = [
        $lang->def('_USERNAME'),
        $lang->def('_STATS_FULLNAME'),
        $lang->def('_STATUS'),
        ["value"=>$lang->def('_LEARNING_OBJECTS') . "<br>(Total Completed, Total Failed, Total Items)","colspan"=>3],
        $lang->def('_PROGRESS'),
    ];
    $type_h = ['', '', 'image', 'image', 'image'];
    if ($og) {
        $tabStat = new Table(Tangerine365\lib\Get::sett('visuItem'), '', $lang->def('_STATS_USERS'), 'table-hover align-middle og-cstats__table');
        $tabStat->initNavBar('ini', 'button');
        $content_h = [$lang->def('_USERNAME'), $lang->def('_STATS_FULLNAME'), $lang->def('_STATUS'), 'Completed', 'Failed', 'Learning objects', $lang->def('_PROGRESS')];
        $type_h = ['', '', '', 'align_center', 'align_center', 'align_center', ''];
    }

    $tabStat->setColsStyle($type_h);
    $tabStat->addHead($content_h);

    $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();;
    $acl = \Tangerine365\lib\Tangerine365::getAcl();

    //apply sub admin filters, if needed
    if ($view_all_perm && \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() == '/framework/level/admin') {
        //filter users
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.preference.php');
        $ctrlManager = new ControllerPreference();
        $ctrl_users = $ctrlManager->getUsers(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
        foreach ($students as $idst => $user_course_info) {
            if (!in_array($idst, $ctrl_users)) {
                // Elimino gli studenti non amministrati
                unset($students[$idst]);
            }
        }
    }

    // search memebers of the selected group

    foreach ($students as $idst => $user_course_info) {
        if ($group_filter == STATFILTER_ALL_GROUP || in_array($idst, $group_all_members)) {
            $user_info = $aclManager->getUser($idst, false);

            if ($user_info != false) {
                $totItems = getNumCourseItems((int)$idCourse,
                    false,
                    $idst,
                    false);
                $totComplete = getStatStatusCount($idst,
                    (int)$idCourse,
                    ['completed', 'passed']
                );
                $totFailed = getStatStatusCount($idst,
                    (int)$idCourse,
                    ['failed']
                );
                $stat_status = $cs->getUserStatusTr($user_course_info['status']);
                if ($og) {
                    // same rows and links as below (incl. the "only learners who have started" filter);
                    // completed / failed / total counts and their progress bar, plus counters for the tiles
                    if (isset($_POST['start_filter']) && !$totComplete) {
                        continue;
                    }
                    $og_n = ($og_n ?? 0) + 1;
                    $og_status_count[(int) $user_course_info['status']] = ($og_status_count[(int) $user_course_info['status']] ?? 0) + 1;
                    $og_pct_sum = ($og_pct_sum ?? 0) + ($totItems > 0 ? $totComplete / $totItems : 0);
                    $pc = $totItems > 0 ? round($totComplete / $totItems * 100) : 0;
                    $pf = $totItems > 0 ? round($totFailed / $totItems * 100) : 0;
                    $tone = (int) $user_course_info['status'] === _CUS_END ? 'success' : ((int) $user_course_info['status'] === _CUS_BEGIN ? 'warning' : 'info');
                    $tabStat->addBody([
                        '<a href="index.php?modname=stats&amp;op=statoneuser&amp;idUser=' . $idst . '">' . $aclManager->relativeId($user_info[ACL_INFO_USERID]) . '</a>',
                        $user_info[ACL_INFO_FIRSTNAME] . ' ' . $user_info[ACL_INFO_LASTNAME],
                        // opens the change-status dialog below (the page it links to is the fallback)
                        '<a class="og-badge og-badge--' . $tone . ' js-og-status" href="index.php?modname=stats&amp;op=modstatus&amp;idUser=' . $idst . '" title="Change status"'
                            . ' data-user="' . (int) $idst . '" data-status="' . (int) $user_course_info['status'] . '"'
                            . ' data-name="' . htmlspecialchars(trim($user_info[ACL_INFO_FIRSTNAME] . ' ' . $user_info[ACL_INFO_LASTNAME]) ?: $aclManager->relativeId($user_info[ACL_INFO_USERID]), ENT_QUOTES, 'UTF-8') . '">' . $stat_status . '</a>',
                        '<span class="og-count og-count--threads">' . (int) $totComplete . '</span>',
                        '<span class="og-count og-count--posts">' . (int) $totFailed . '</span>',
                        (int) $totItems,
                        $totItems > 0
                            ? '<div class="og-cstats__bar" title="' . (int) $totComplete . ' completed, ' . (int) $totFailed . ' failed of ' . (int) $totItems . '">'
                                . '<div class="progress" role="progressbar" aria-label="Learning objects completed" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $pc . '">'
                                . '<div class="progress-bar" style="width:' . $pc . '%"></div><div class="progress-bar bg-danger" style="width:' . $pf . '%"></div></div>'
                                . '<span>' . $pc . '%</span></div>'
                            : '<span class="og-forum__last-meta">No learning objects</span>',
                    ]);

                    continue;
                }

                if (isset($_POST['start_filter']) && $_POST['start_filter'] = 1) {
                    if ($totComplete) {
                        // now print entry
                        $content = ['<a href="index.php?modname=stats&amp;op=statoneuser&amp;idUser=' . $idst . '" >'
                            . $aclManager->relativeId($user_info[ACL_INFO_USERID]) . '</a>',
                            $user_info[ACL_INFO_LASTNAME] . '&nbsp;' . $user_info[ACL_INFO_FIRSTNAME],
                            '<a href="index.php?modname=stats&amp;op=modstatus&amp;idUser=' . $idst . '">'
                            . $stat_status . '</a>',];

                        $content[] = $totComplete . '/' . $totFailed . '/' . $totItems;
                        $content[] = renderProgress($totComplete, $totFailed, $totItems);
                        $tabStat->addBody($content);
                    }
                } else {
                    // now print entry
                    $content = ['<a href="index.php?modname=stats&amp;op=statoneuser&amp;idUser=' . $idst . '" >'
                        . $aclManager->relativeId($user_info[ACL_INFO_USERID]) . '</a>',
                        $user_info[ACL_INFO_LASTNAME] . '&nbsp;' . $user_info[ACL_INFO_FIRSTNAME],
                        '<a href="index.php?modname=stats&amp;op=modstatus&amp;idUser=' . $idst . '">'
                        . $stat_status . '</a>',];

                    //$content[] = $totComplete . '/' . $totFailed . '/' . $totItems;
                    $content[] = $totComplete;
                    $content[] = $totFailed;
                    $content[] = $totItems;
                    $content[] = renderProgress($totComplete, $totFailed, $totItems);
                    $tabStat->addBody($content);
                }
            }
        }
    }
    if ($og) {
        $og_n = $og_n ?? 0;
        $c = $og_status_count ?? [];
        $out->add('<ul class="og-cstats__tiles">'
            . '<li class="og-cstats__tile"><span class="og-cstats__tile-value">' . (int) $total_user . '</span><span class="og-cstats__tile-label">Learners matching</span></li>'
            . '<li class="og-cstats__tile"><span class="og-cstats__tile-value">' . (int) ($c[_CUS_END] ?? 0) . '</span><span class="og-cstats__tile-label">Completed (this page)</span></li>'
            . '<li class="og-cstats__tile"><span class="og-cstats__tile-value">' . (int) ($c[_CUS_BEGIN] ?? 0) . '</span><span class="og-cstats__tile-label">In progress (this page)</span></li>'
            . '<li class="og-cstats__tile"><span class="og-cstats__tile-value">' . ($og_n ? round(($og_pct_sum ?? 0) / $og_n * 100) . '%' : '&mdash;') . '</span><span class="og-cstats__tile-label">Average objects completed</span></li>'
            . '</ul>'
            . '<section class="og-panel og-cstats__panel"><header class="og-panel__head"><div><h2 class="og-panel__title">Learners</h2>'
            . '<p class="og-panel__sub">Open a username for the learner\'s object-by-object report; open a status to change it.</p></div></header>'
            . ($og_n > 0
                ? '<div class="table-responsive">' . $tabStat->getTable() . '</div>' . $tabStat->getNavBar($limit, $total_user)
                : '<div class="og-empty"><span class="og-empty__icon"><i data-lucide="users" aria-hidden="true"></i></span><p class="og-empty__title">No learners match these filters</p><p class="og-empty__text">Change or reset the filters.</p></div>')
            . '</section>');
        $out->add(Form::closeForm());
        $out->add(ogStatusDialogScript($cs->getUserStatus()));
        $out->add('</div>');

        return;
    }
    $out->add($tabStat->getTable());
    $out->add($tabStat->getNavBar($limit, $total_user));
    $out->add(Form::closeForm());
    $out->add('</div>');
}

function statoneuser()
{
    $lang = Tangerine365Language::createInstance('stats', 'lms');
    $out = $GLOBALS['page'];
    $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();;

    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');

    $out->setWorkingZone('content');
    $og = useNewUi();
    if (!$og) {
        $out->add(getTitleArea($lang->def('_STATFORUSER'), 'stats', false, true));
        $out->add('<div class="std_block">');
    }

    $idst = (int)$_GET['idUser'];
    $user_info = $aclManager->getUser($idst, false);

    $orgDb = new StatOrg_TreeDb();
    $treeView = new StatOrg_TreeView($orgDb, $idCourse);
    $treeView->stat_idUser = $idst;
    $treeView->parsePositionData($_POST, $_POST, $_POST);

    // print container div and form
    if ($og) {
        // 1Gov: learner report = the course's learning-object tree with this learner's status on each item (same tree,
        // same POST navigation), then the selected object's report as before
        $og_name = trim($user_info[ACL_INFO_FIRSTNAME] . ' ' . $user_info[ACL_INFO_LASTNAME]) ?: $aclManager->relativeId($user_info[ACL_INFO_USERID]);
        $out->add(getContentHeader('Learner report', [], 'Learning objects of ' . strip_tags((string) $og_name) . ' in this course.',
                [['label' => 'User stats', 'class' => 'btn btn-default', 'url' => 'index.php?modname=stats&amp;op=statuser', 'icon' => '<i data-lucide="arrow-left" aria-hidden="true"></i>']])
            . '<div class="std_block og-cstats og-cstats--tree">'
            . '<section class="og-panel og-cstats__panel og-cstats__tree"><header class="og-panel__head"><div><h2 class="og-panel__title">Learning objects</h2>'
            . '<p class="og-panel__sub">Status for this learner; open an object for its detailed report.</p></div></header>');
    } else {
        $out->add(getBackUi('index.php?modname=stats&amp;op=statuser', $lang->def('_BACK')));
        $out->add('<div class="title">'
            . $lang->def('_STATFORUSER') . ' ' . $user_info[ACL_INFO_FIRSTNAME] . ' ' . $user_info[ACL_INFO_LASTNAME]
            . '</div>');
    }
    $out->add('<form name="orgshow" method="post"'
        . ' action="index.php?modname=stats&amp;op=statoneuser&amp;idUser=' . $idst . '"'
        . ' >' . "\n"
        . '<input type="hidden" id="authentic_request_org" name="authentic_request" value="' . Util::getSignature() . '" />');

    $out->add($treeView->load());
    $out->add('</form>');
    if ($og) {
        $out->add('</section>');
    }
    // print form for import action

    // display track if exists
    $item = $orgDb->getFolderById($treeView->getSelectedFolderId());
    $values = $item->otherValues;

    $param = $treeView->printState(false);
    $arrBack_Url = ['address' => 'index.php?modname=stats&op=statoneuser&idUser=' . $treeView->stat_idUser,
        'end_address' => 'index.php?modname=stats&op=statoneuser&idUser=' . $treeView->stat_idUser,
        'param' => $param,
    ];

    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/track.object.php');
    //find idTrack
    $idTrack = Track_Object::getIdTrackFromCommon($treeView->getSelectedFolderId(), $treeView->stat_idUser);

    if ($idTrack) {
        $lo = createLOTrack($idTrack,
            $values[REPOFIELDOBJECTTYPE],
            $values[REPOFIELDIDRESOURCE],
            $values[ORGFIELDIDPARAM],
            $arrBack_Url);

        if ($lo !== false) {
            $GLOBALS['wrong_way_to_pass_parameter'] = $lo->idReference; //$values[REPOFIELDIDRESOURCE];
            if ($og) {
                // the card is opened before the report: some object types add their report to the page themselves
                $out->add('<section class="og-panel og-cstats__panel og-cstats__report"><header class="og-panel__head"><div><h2 class="og-panel__title">'
                    . htmlspecialchars(trim(strip_tags((string) ($values[REPOFIELDTITLE] ?? 'Selected learning object'))), ENT_QUOTES, 'UTF-8') . '</h2></div></header>');
                $html = $lo->loadReport($treeView->stat_idUser);
                if (is_string($html) && $html !== '') {
                    $out->add($html);
                }
                $out->add('</section>');
            } else {
                $out->add($lo->loadReport($treeView->stat_idUser));
            }
        }
    }
    $out->add('</div>');
}

function statcourse()
{
    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.form.php');

    $lang = Tangerine365Language::createInstance('stats', 'lms');
    $out = $GLOBALS['page'];

    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');

    $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();;
    $form = new Form();

    if (isset($_POST['group_filter'])) {
        $group_filter = $_POST['group_filter'];
    } else {
        $group_filter = '';
    }

    $orgDb = new StatOrg_TreeDb();
    if ($group_filter != '') {
        $orgDb->filterGroup = $group_filter;
    }
    $treeView = new StatOrg_TreeView($orgDb, $idCourse);
    $treeView->kindOfView = ITEMSVIEW;

    $treeView->parsePositionData($_POST, $_POST, $_POST);
    if ($treeView->op == 'playitem') {
        Util::jump_to(' index.php?modname=stats&op=statitem&idItem=' . $treeView->getItemToPlay());
    }
    $og = useNewUi();

    $out->setWorkingZone('content');
    $out->add($og
        ? getContentHeader('Learning object stats', [], 'Open a learning object to see how learners did on it.')
        : getTitleArea(lang::t('_STATCOURSE', 'menu_course')));
    $out->add($og ? '<div class="std_block og-cstats og-cstats--tree">' : '<div class="std_block">');
    $out->add(Form::openForm('orgshow', 'index.php?modname=stats&amp;op=statcourse', $og ? 'og-cstats__form' : false));
    if ($og) {
        $out->add('<section class="og-panel og-cstats__filters" aria-label="Filters"><h2 class="og-panel__title">Filter learners</h2><div class="og-cstats__filter-grid">');
    }

    /*
     * Print form for group selection
     */
    // ------- Filter on group
    $arr_idst = $aclManager->getBasePathGroupST('/lms/course/' . (int)$idCourse . '/');
    $arr_result_groups = $aclManager->getGroups($arr_idst);
    $arr_groups = ['' => $lang->def('_ALL')];

    $std_content = $aclManager->getContext();
    $aclManager->setContext('/lms/course/' . (int)$idCourse . '/group');

    $arr_groups = ['' => $lang->def('_ALL')];
    foreach ($arr_result_groups as $idst_group => $info_group) {
        if (!$info_group[ACL_INFO_GROUPHIDDEN]) {
            $arr_groups[$idst_group] = $aclManager->relativeId($info_group[ACL_INFO_GROUPID]);
        }
    }
    $aclManager->setContext($std_content);

    $out->add(Form::getDropdown(
        $lang->def('_GROUPS'),
        'group_filter',
        'group_filter',
        $arr_groups,
        $group_filter));

    if ($og) {
        // same tree widget (it posts its own position data in this form); restyled by 1gov-pages.css
        $out->add('</div><div class="og-cstats__filter-actions"><button type="submit" class="btn btn-primary" id="gofilter" name="gofilter" value="1"><i data-lucide="filter" aria-hidden="true"></i> ' . $lang->def('_SEARCH') . '</button></div></section>'
            . '<section class="og-panel og-cstats__panel og-cstats__tree"><header class="og-panel__head"><div><h2 class="og-panel__title">Learning objects</h2>'
            . '<p class="og-panel__sub">The course\'s learning objects in course order.</p></div></header>' . $treeView->load() . '</section>'
            // an object's name opens its own page, like its eye link (a folder's name still opens and closes it)
            . '<script>document.addEventListener("click", function (e) {'
            . 'var name = e.target.closest(".og-cstats__tree input.TreeItem"); if (!name) { return; }'
            . 'var link = name.closest("td") && name.closest("td").querySelector("a.OrgPlay");'
            . 'if (link) { e.preventDefault(); window.location.href = link.href; }'
            . '});</script>');
    } else {
        $out->add(Form::getButton('gofilter', 'gofilter', $lang->def('_SEARCH'), 'forma-button my-4'));
        $out->add($treeView->load());
    }

    $out->add(Form::closeForm());
    // print form for import action

    $out->add('</div>');

    $idFolder = $treeView->getSelectedFolderId();
    if ($idFolder != 0) {
        $item = $orgDb->getFolderById($idFolder);
        $values = $item->otherValues;

        $param = $treeView->printState(false);
        $arrBack_Url = ['address' => 'index.php?modname=stats&op=statcourse',
            'end_address' => 'index.php?modname=stats&op=statcourse',
            'param' => $param,
        ];
        $lo = createLOTrack(null,
            $values[REPOFIELDOBJECTTYPE],
            $values[REPOFIELDIDRESOURCE],
            $values[ORGFIELDIDPARAM],
            $arrBack_Url);

        if ($lo !== false) {
            $out->add($lo->loadObjectReport());
        } else {
            if (Tangerine365\lib\Get::sett('do_debug') == 'on') {
                $out->add('<!-- createLOTrack fallita' .
                    'oggetto type: ' . $values[REPOFIELDOBJECTTYPE] . '<br/>' .
                    ' resource id: ' . $values[REPOFIELDIDRESOURCE] . '<br/>' .
                    'param id: ' . $values[ORGFIELDIDPARAM] . ' -->');
            }
        }
    }
}

/**
 * Print statistic on one item.
 *
 **/
function statitem()
{
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/track.object.php');

    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.form.php');
    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.table.php');
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.subscribe.php');

    $view_all_perm = checkPerm('view_all_statcourse', true);

    $cs = new CourseSubscribe_Manager();

    $lang = Tangerine365Language::createInstance('stats', 'lms');
    $out = $GLOBALS['page'];

    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');
    $form = new Form();
    $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();;
    $acl = \Tangerine365\lib\Tangerine365::getAcl();

    $idItem = (int)$_GET['idItem'];

    $group_filter = Tangerine365\lib\Get::req('group_filter', DOTY_INT, -1);
    $status_filter = Tangerine365\lib\Get::req('status_filter', DOTY_INT, -1);
    $user_filter = Tangerine365\lib\Get::req('user_filter', DOTY_MIXED, '');
    $user_filter_sql = sql_escape_string((string) $user_filter); // the name filter goes into LIKE clauses: a quote used to break the query
    $editions_filter = 0;


    list($titleLO, $objectType) = sql_fetch_row(sql_query('SELECT title, objectType FROM '
        . $GLOBALS['prefix_lms'] . '_organization'
        . " WHERE idOrg='" . $idItem . "'"));

    $tabStat = new Table(Tangerine365\lib\Get::sett('visuItem'), $lang->def('_STATSITEM') . $titleLO, $lang->def('_STATSITEM') . $titleLO);
    $tabStat->initNavBar('ini', 'button');
    $limit = $tabStat->getSelectedElement();

    $lev = false;
    $group_all_members = false;
    if ($group_filter != '-1') {
        $group_all_members = $aclManager->getGroupAllUser($group_filter);
    }
    $students = getSubscribedInfo(
        (int)$idCourse,
        false,
        $lev,
        true,
        ($status_filter != -1 ? $status_filter : false),
        ($editions_filter != -1 ? $editions_filter : false),//false,
        true,
        $user_filter,
        $group_all_members,
        $limit);

    $query = 'SELECT COUNT(*)'
        . ' FROM %lms_courseuser AS cu'
        . ($user_filter !== '' ? ' JOIN ' . $GLOBALS['prefix_fw'] . '_user AS u ON u.idst = cu.idUser' : '')
        . ' WHERE cu.idCourse = ' . (int)$idCourse
        . ($status_filter != -1 ? " AND cu.status = '" . $status_filter . "'" : '')
        . ($user_filter !== '' ? " AND (u.firstname LIKE '%" . $user_filter_sql . "%' OR u.lastname LIKE '%" . $user_filter_sql . "%' OR u.userid LIKE '%" . $user_filter_sql . "%')" : '')
        . ($group_all_members !== false ? ' AND cu.idUser IN (' . implode(',', array_map('intval', $group_all_members ?: [0])) . ')' : ''); // was "c.idUser" (no such alias), as in statuserfilter

    [$total_user] = sql_fetch_row(sql_query($query));

    //apply sub admin filters, if needed
    if ($view_all_perm && \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() == '/framework/level/admin') {
        //filter users
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.preference.php');
        $ctrlManager = new ControllerPreference();
        $ctrl_users = $ctrlManager->getUsers(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
        foreach ($students as $idst => $user_course_info) {
            if (!in_array($idst, $ctrl_users)) {
                // Elimino gli studenti non amministrati
                unset($students[$idst]);
            }
        }
        $total_user = count($students);
    }

    // get idst of the access in item
    $query = 'SELECT value FROM %lms_organization_access'
        . " WHERE idOrgAccess = '" . $idItem . "'";
    if (($rs = sql_query($query)) === false) {
        UiFeedback::error('Error on query to load item access');

        return;
    }

    $arr_access = [];
    while (list($value) = sql_fetch_row($rs)) {
        $arr_access[] = $value;
    }

    $out->setWorkingZone('content');
    $og = useNewUi();
    if ($og) {
        $out->add(getContentHeader(strip_tags((string) $titleLO), [], 'How the learners of this course did on this learning object (' . htmlspecialchars((string) Lang::t('_LONAME_' . $objectType, 'storage', [], false, (string) $objectType), ENT_QUOTES, 'UTF-8') . ').',
                [['label' => 'Learning object stats', 'class' => 'btn btn-default', 'url' => 'index.php?modname=stats&amp;op=statcourse', 'icon' => '<i data-lucide="arrow-left" aria-hidden="true"></i>']])
            . '<div class="std_block og-cstats">');
        $out->add(Form::openForm('orgshow', 'index.php?modname=stats&amp;op=statitem&amp;idItem=' . $idItem, 'og-cstats__form'));
    } else {
        $out->add(getTitleArea($lang->def('_STATSITEM') . $titleLO, 'stats'));
        $out->add('<div class="std_block">'
            . getBackUi('index.php?modname=stats&amp;op=statcourse', $lang->def('_BACK')));
        $out->add(Form::openForm('orgshow', 'index.php?modname=stats&amp;op=statitem&amp;idItem=' . $idItem));
    }
    if (isset($_POST['view_open_quest'])) {
        $query_resource = 'SELECT idResource' .
            ' FROM %lms_organization' .
            " WHERE idOrg = '" . $idItem . "'";

        [$id_poll] = sql_fetch_row(sql_query($query_resource));

        $query_quest = 'SELECT id_quest, title_quest' .
            ' FROM %lms_pollquest' .
            " WHERE id_poll = '" . $id_poll . "'" .
            " AND type_quest = 'extended_text'";

        $result_quest = sql_query($query_quest);

        $type_h = [''];
        $cont_h = [$lang->def('_ANSWER')];

        while (list($id_quest, $title_quest) = sql_fetch_row($result_quest)) {
            $tb = new Table(400, $title_quest);
            $tb->setColsStyle($type_h);
            $tb->addHead($cont_h);

            $query_answer = 'SELECT more_info' .
                ' FROM %lms_polltrack_answer' .
                " WHERE id_quest = '" . $id_quest . "'";

            $result_answer = sql_query($query_answer);

            while (list($answer) = sql_fetch_row($result_answer)) {
                $cont = [];
                $cont[] = $answer;

                $tb->addBody($cont);
            }

            $out->add($tb->getTable() . '<br/>');
        }

        $out->add(
            Form::openButtonSpace()
            . Form::getButton('back', 'back', $lang->def('_BACK'))
            . Form::closeButtonSpace()
        );
    } else {
        $arr_idst = $aclManager->getBasePathGroupST('/lms/course/' . (int)$idCourse . '/group');
        $arr_result_groups = $aclManager->getGroups($arr_idst);

        $std_content = $aclManager->getContext();
        $aclManager->setContext('/lms/course/' . (int)$idCourse . '/group');

        $arr_groups = [-1 => $lang->def('_ALL')];
        foreach ($arr_result_groups as $idst_group => $info_group) {
            if (!$info_group[ACL_INFO_GROUPHIDDEN]) {
                $arr_groups[$idst_group] = $aclManager->relativeId($info_group[ACL_INFO_GROUPID]);
            }
        }

        $aclManager->setContext($std_content);

        if ($og) {
            $out->add('<section class="og-panel og-cstats__filters" aria-label="Filters"><h2 class="og-panel__title">Filter learners</h2><div class="og-cstats__filter-grid">');
        }
        $out->add(Form::getTextField(Lang::t('_FULLNAME', 'standard'), 'user_filter', 'user_filter', 255, $user_filter));

        $out->add(Form::getDropdown(
            $lang->def('_GROUPS'),
            'group_filter',
            'group_filter',
            $arr_groups,
            $group_filter));

        // ------ Filter on status
        $arr_status = [-1 => $lang->def('_FILTERSTATUSSELECTONEOPTION'),
            _CUS_SUBSCRIBED => $lang->def('_USER_STATUS_SUBS'),
            _CUS_BEGIN => $lang->def('_USER_STATUS_BEGIN'),
            _CUS_END => $lang->def('_END'),
            _CUS_SUSPEND => $lang->def('_SUSPENDED'),
        ];
        $out->add(Form::getDropdown(
            $lang->def('_STATUS'),
            'status_filter',
            'status_filter',
            $arr_status,
            $status_filter));

        if ($og) {
            // the legacy call below passes the button class as the page *zone*, so its Search button is never shown
            $out->add('</div><div class="og-cstats__filter-actions"><button type="submit" class="btn btn-primary" id="gofilter" name="gofilter" value="1"><i data-lucide="filter" aria-hidden="true"></i> ' . $lang->def('_SEARCH') . '</button>'
                . '<a class="btn btn-default" href="index.php?modname=stats&amp;op=statitem&amp;idItem=' . $idItem . '">Reset</a></div></section>');
        } else {
            $out->add(Form::getButton('gofilter', 'gofilter', $lang->def('_SEARCH')), 'forma-button my-4');
        }

        //-----------------------------------------
        $content_h = [
            $lang->def('_USERNAME'),
            $lang->def('_STATS_FULLNAME'),
            $lang->def('_STATUS'),
            $lang->def('_PROGRESS'),
        ];
        $type_h = ['', '', 'image', 'image', ''];
        if ($og) {
            $tabStat = new Table(Tangerine365\lib\Get::sett('visuItem'), '', $lang->def('_STATSITEM') . $titleLO, 'table-hover align-middle og-cstats__table');
            $tabStat->initNavBar('ini', 'button');
            $content_h = [$lang->def('_USERNAME'), $lang->def('_STATS_FULLNAME'), 'Course status', 'Status on this object'];
            $type_h = ['', '', '', ''];
            $og_count = ['done' => 0, 'failed' => 0, 'progress' => 0, 'none' => 0];
        }
        $tabStat->setColsStyle($type_h);
        $tabStat->addHead($content_h);

        //-----------------------------------------
        foreach ($students as $idst => $user_course_info) {
            $user_info = $aclManager->getUser($idst, false);
            if ($user_info != false) {
                $arr_allst = $acl->getUserAllST($user_info[ACL_INFO_USERID]);

                if (count($arr_access) === 0 || count(array_intersect($arr_access, $arr_allst)) > 0) {
                    $status = Track_Object::getStatusFromId(
                        $idItem,
                        $idst);
                    // NOTE: How to get stat_status for users?
                    $stat_status = $cs->getUserStatusTr($user_course_info['status']);
                    if ($og) {
                        $k = in_array($status, ['completed', 'passed'], true) ? 'done' : ($status === 'failed' ? 'failed' : ($status === 'not attempted' ? 'none' : 'progress'));
                        ++$og_count[$k];
                        $tone = ['done' => 'success', 'failed' => 'danger', 'progress' => 'warning', 'none' => 'muted'][$k];
                        $tabStat->addBody([
                            '<a href="index.php?modname=stats&amp;op=statoneuseroneitem&amp;idUser=' . $idst . '&amp;idItem=' . $idItem . '">' . $aclManager->relativeId($user_info[ACL_INFO_USERID]) . '</a>',
                            $user_info[ACL_INFO_FIRSTNAME] . ' ' . $user_info[ACL_INFO_LASTNAME],
                            $stat_status,
                            '<span class="og-badge og-badge--' . $tone . '">' . strip_tags(printReport($status, true)) . '</span>',
                        ]);

                        continue;
                    }
                    $tabStat->addBody(
                        ['<a href="index.php?modname=stats&amp;op=statoneuseroneitem&amp;idUser=' . $idst . '&amp;idItem=' . $idItem . '" >'
                            . $aclManager->relativeId($user_info[ACL_INFO_USERID]) . '</a>',
                            $user_info[ACL_INFO_LASTNAME] . '&nbsp;' . $user_info[ACL_INFO_FIRSTNAME],
                            $stat_status,
                            printReport($status, true),
                        ]
                    );
                }
            }
        }
        if ($og) {
            $og_rows = array_sum($og_count);
            $out->add('<ul class="og-cstats__tiles">'
                . '<li class="og-cstats__tile"><span class="og-cstats__tile-value">' . (int) $total_user . '</span><span class="og-cstats__tile-label">Learners matching</span></li>'
                . '<li class="og-cstats__tile"><span class="og-cstats__tile-value">' . $og_count['done'] . '</span><span class="og-cstats__tile-label">Completed or passed (this page)</span></li>'
                . '<li class="og-cstats__tile"><span class="og-cstats__tile-value">' . $og_count['progress'] . '</span><span class="og-cstats__tile-label">In progress (this page)</span></li>'
                . '<li class="og-cstats__tile"><span class="og-cstats__tile-value">' . $og_count['failed'] . '</span><span class="og-cstats__tile-label">Failed (this page)</span></li>'
                . '<li class="og-cstats__tile"><span class="og-cstats__tile-value">' . $og_count['none'] . '</span><span class="og-cstats__tile-label">Not attempted (this page)</span></li>'
                . '</ul>'
                . '<section class="og-panel og-cstats__panel"><header class="og-panel__head"><div><h2 class="og-panel__title">Learners</h2>'
                . '<p class="og-panel__sub">Open a username for that learner\'s attempts on this object.</p></div></header>'
                . ($og_rows > 0
                    ? '<div class="table-responsive">' . $tabStat->getTable() . '</div>' . $tabStat->getNavBar($limit, $total_user)
                    : '<div class="og-empty"><span class="og-empty__icon"><i data-lucide="users" aria-hidden="true"></i></span><p class="og-empty__title">No learners match these filters</p><p class="og-empty__text">Change or reset the filters.</p></div>')
                . '</section>');
        } else {
            $out->add($tabStat->getTable());
            $out->add($tabStat->getNavBar($limit, $total_user));
        }

        $query = 'SELECT idResource' .
            ' FROM %lms_organization' .
            " WHERE idOrg = '" . $idItem . "'";

        [$id_poll] = sql_fetch_row(sql_query($query));

        $query = 'SELECT id_quest' .
            ' FROM %lms_pollquest' .
            " WHERE id_poll = '" . $id_poll . "'" .
            " AND type_quest = 'extended_text'";

        $result = sql_query($query);

        if (sql_num_rows($result) && $objectType == 'poll') {
            $out->add(
                Form::openButtonSpace()
                . '<br/>'
                . Form::getButton('view_open_quest', 'view_open_quest', $lang->def('_VIEW_OPEN_QUEST'))
                . Form::closeButtonSpace()
            );
        }
    }

    $out->add(Form::closeForm());
    $out->add('</div>' . "\n");
}

/**
 * Callback for make link in scorm renderer.
 *
 * @param $text string the text
 * @param $idItemDetail string the unique id of item
 *
 * @return string the link to be renderd
 **/
function cbMakeReportLink($text, $idItemDetail)
{
    if (isset($_GET['idItem'])) {
        $idItem = (int)$_GET['idItem'];
        $backto = 'statoneuseroneitem';
    }
    if (isset($GLOBALS['wrong_way_to_pass_parameter'])) {
        $idItem = (int)$GLOBALS['wrong_way_to_pass_parameter'];
        $backto = 'statoneuser';
    }
    $idst_user = (int)$_GET['idUser'];

    return '<a href="index.php?modname=stats&amp;op=statoneuseroneitemdetail&amp;idUser=' . $idst_user . '&amp;idItem=' . $idItem . '&amp;idItemDetail=' . $idItemDetail . '&amp;backto=' . $backto . '" >'
        . $text . '</a>';
}

/**
 * Print statistics for one user and one item
 *  $_GET['idUser']
 *  $_GET['idItem'].
 **/
/** new UI: the page header of one learner on one learning object, with a way back */
function ogLearnerObjectHeader($user_info, $titleLO, $objectType, $backUrl, $backLabel): string
{
    $learner = trim(($user_info[ACL_INFO_FIRSTNAME] ?? '') . ' ' . ($user_info[ACL_INFO_LASTNAME] ?? ''));
    $type = (string) Lang::t('_LONAME_' . $objectType, 'storage', [], false, (string) $objectType);

    return getContentHeader(($learner !== '' ? $learner : 'Learner') . ' — ' . trim(strip_tags((string) $titleLO)), [],
            'How this learner did on this learning object (' . htmlspecialchars($type, ENT_QUOTES, 'UTF-8') . ').',
            [['label' => $backLabel, 'class' => 'btn btn-default', 'url' => $backUrl, 'icon' => '<i data-lucide="arrow-left" aria-hidden="true"></i>']])
        . '<div class="std_block og-cstats">';
}

/**
 * new UI: the object's tracking report in a card. Some object types return their report, others add it to the page
 * themselves: the card is opened first and closed after, so it holds the report either way.
 *
 * @param callable|null $report prints or returns the report; null when the learner has no tracking of the object
 */
function ogLearnerObjectPanel($title, $sub, ?callable $report): void
{
    $out = $GLOBALS['page'];
    $out->add('<section class="og-panel og-cstats__panel og-cstats__report"><header class="og-panel__head"><div><h2 class="og-panel__title">' . $title . '</h2>'
        . '<p class="og-panel__sub">' . $sub . '</p></div></header>', 'content');
    if ($report === null) {
        $out->add('<div class="og-empty"><span class="og-empty__icon"><i data-lucide="file-x" aria-hidden="true"></i></span><p class="og-empty__title">No activity yet</p><p class="og-empty__text">This learner has not opened this learning object.</p></div>', 'content');
    } else {
        $html = $report();
        if (is_string($html) && $html !== '') {
            $out->add($html, 'content');
        }
    }
    $out->add('</section></div>', 'content');
}

function statoneuseroneitem()
{
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/track.object.php');

    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.form.php');
    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.table.php');

    $lang = Tangerine365Language::createInstance('stats', 'lms');
    $out = $GLOBALS['page'];
    $form = new Form();
    $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();;
    $acl = \Tangerine365\lib\Tangerine365::getAcl();

    $idItem = (int)$_GET['idItem'];
    $idst_user = (int)$_GET['idUser'];

    $out->setWorkingZone('content');
    $idOrg = sanitizeInt($_GET['idItem']);
    [$titleLO, $objectType] = sql_fetch_row(sql_query('SELECT title, objectType FROM '
        . $GLOBALS['prefix_lms'] . '_organization'
        . " WHERE idOrg='" . $idOrg . "'"));
    $user_info = $aclManager->getUser($idst_user, false);

    if (useNewUi()) {
        $out->add(ogLearnerObjectHeader($user_info, $titleLO, $objectType, 'index.php?modname=stats&amp;op=statitem&amp;idItem=' . $idItem, trim(strip_tags((string) $titleLO))));
        $loTrack = createLOTrackShort($idItem, $idst_user, 'index.php?modname=stats&op=statitem&idItem=' . $idItem);
        // the object's full report (a test: each question; SCORM: each part, open one for its attempts); a file, link or
        // page keeps no more than its status, so that is what it shows
        $hasReport = $loTrack !== false && (new ReflectionMethod($loTrack, 'loadReport'))->getDeclaringClass()->getName() !== 'Track_Object';
        $sub = ['test' => 'Each question with this learner\'s answer and score.',
            'scormorg' => 'Each part of the package; open a status for its attempts.'][$objectType] ?? 'This learner\'s status on it.';
        ogLearnerObjectPanel('Results on this object', $sub,
            $loTrack === false ? null : function () use ($loTrack, $idst_user, $idItem, $hasReport) {
                if ($hasReport) {
                    return $loTrack->loadReport($idst_user);
                }
                $status = (string) Track_Object::getStatusFromId($idItem, $idst_user);
                $tone = in_array($status, ['completed', 'passed'], true) ? 'success' : ($status === 'failed' ? 'danger' : ($status === '' || $status === 'not attempted' ? 'muted' : 'warning'));

                return '<p class="og-cstats__status-only">Status: <span class="og-badge og-badge--' . $tone . '">'
                    . htmlspecialchars((string) Lang::t($status !== '' ? $status : 'not attempted', 'standard'), ENT_QUOTES, 'UTF-8') . '</span>'
                    . ' <span class="text-muted">This kind of learning object keeps no detailed report.</span></p>';
            });

        return;
    }
    $out->add(getTitleArea($lang->def('_STATSUSERITEM'), 'stats'));
    $out->add('<div class="std_block">'
        . getBackUi('index.php?modname=stats&amp;op=statitem&amp;idItem=' . $idItem, $lang->def('_BACK')));

    $out->add('<div class="title">'
        . $lang->def('_STATFORUSER') . ' ' . $user_info[ACL_INFO_FIRSTNAME] . ' ' . $user_info[ACL_INFO_LASTNAME] . ' '
        . $lang->def('_STATSFORITEM') . ' <img src="' . getPathImage() . 'lobject/' . $objectType . '.gif"'
        . ' alt="' . $objectType . '" />' . $titleLO
        . '</div>');

    $loTrack = createLOTrackShort($idItem,
        $idst_user,
        'index.php?modname=stats&op=statitem&idItem=' . $idItem);
    if ($loTrack === false) {
        $out->add($lang->def('_STATNOTRACKFORUSER'));
    } else {
        $out->add($loTrack->loadReport($idst_user));
    }
    $out->add('</div>');
}

/**
 * Print statistics for one user and one item
 *  $_GET['idUser']
 *  $_GET['idItem'].
 **/
function statoneuseroneitemdetails()
{
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/track.object.php');

    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.form.php');
    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.table.php');

    $lang = Tangerine365Language::createInstance('stats', 'lms');
    $out = $GLOBALS['page'];
    $form = new Form();
    $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();;
    $acl = \Tangerine365\lib\Tangerine365::getAcl();

    $backto = $_GET['backto'];
    $idItem = (int)$_GET['idItem'];
    $idst_user = (int)$_GET['idUser'];
    $idItemDetail = (int)$_GET['idItemDetail'];

    $out->setWorkingZone('content');
    $idOrg = sanitizeInt($_GET['idItem']);
    [$titleLO, $objectType] = sql_fetch_row(sql_query('SELECT title, objectType FROM '
        . $GLOBALS['prefix_lms'] . '_organization'
        . " WHERE idOrg='" . $idOrg . "'"));
    $user_info = $aclManager->getUser($idst_user, false);
    // only this page's own sub-pages may be the way back
    $backto = in_array($backto, ['statoneuseroneitem', 'statoneuseroneitemdetail'], true) ? $backto : 'statoneuseroneitem';

    if (useNewUi()) {
        $out->add(ogLearnerObjectHeader($user_info, $titleLO, $objectType,
            'index.php?modname=stats&amp;op=' . $backto . '&amp;idUser=' . $idst_user . '&amp;idItem=' . $idItem, 'Back'));
        $loTrack = createLOTrackShort($idItem, $idst_user, 'index.php?modname=stats&op=statitem&idItem=' . $idItem);
        ogLearnerObjectPanel('Attempt details', 'What the learner did in this part of the object.',
            $loTrack === false ? null : function () use ($loTrack, $idst_user, $idItemDetail, $idItem) { return $loTrack->loadReportDetail($idst_user, $idItemDetail, $idItem); });

        return;
    }
    $out->add(getTitleArea($lang->def('_STATSUSERITEM'), 'stats'));
    $out->add('<div class="std_block">'
        . getBackUi('index.php?modname=stats&amp;op=' . $backto . '&amp;idUser=' . $idst_user . '&amp;idItem=' . $idItem, $lang->def('_BACK')));

    $out->add('<div class="title">'
        . $lang->def('_STATFORUSER') . ' ' . $user_info[ACL_INFO_FIRSTNAME] . ' ' . $user_info[ACL_INFO_LASTNAME] . ' '
        . $lang->def('_STATSFORITEM') . ' <img src="' . getPathImage() . 'lobject/' . $objectType . '.gif"'
        . ' alt="' . $objectType . '" />' . $titleLO
        . '</div>');
    $loTrack = createLOTrackShort($idItem,
        $idst_user,
        'index.php?modname=stats&op=statitem&idItem=' . $idItem);
    if ($loTrack === false) {
        $out->add($lang->def('_STATNOTRACKFORUSER'));
    } else {
        $out->add($loTrack->loadReportDetail($idst_user, $idItemDetail, $idItem));
    }
    $out->add('</div>');
}

/**
 * Print statistics history for one user and one item
 *  $_GET['idUser']
 *  $_GET['idItem'].
 **/
function statoneuseroneitemhistory()
{
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/track.object.php');

    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.form.php');
    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.table.php');

    $lang = Tangerine365Language::createInstance('stats', 'lms');
    $out = $GLOBALS['page'];
    $form = new Form();
    $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();;
    $acl = \Tangerine365\lib\Tangerine365::getAcl();

    $backto = $_GET['backto'];
    $idItem = (int)$_GET['idItem'];
    $idst_user = (int)$_GET['idUser'];
    $idItemDetail = (int)$_GET['idItemDetail'];

    $out->setWorkingZone('content');
    $out->add(getTitleArea($lang->def('_STATSUSERITEM'), 'stats'));
    $out->add('<div class="std_block">'
        . getBackUi('index.php?modname=stats&amp;op=' . $backto . '&amp;idUser=' . $idst_user . '&amp;idItem=' . $idItem, $lang->def('_BACK')));
    //$out->add( $form->openForm( 'orgshow', 'index.php?modname=stats&amp;op=statitem&amp;idItem='.$idItem ) );
    $idOrg = sanitizeInt($_GET['idItem']);
    [$titleLO, $objectType] = sql_fetch_row(sql_query('SELECT title, objectType FROM '
        . $GLOBALS['prefix_lms'] . '_organization'
        . " WHERE idOrg='" . $idOrg . "'"));

    $user_info = $aclManager->getUser($idst_user, false);

    $out->add('<div class="title">'
        . $lang->def('_STATFORUSER') . ' ' . $user_info[ACL_INFO_FIRSTNAME] . ' ' . $user_info[ACL_INFO_LASTNAME] . ' '
        . $lang->def('_STATSFORITEM') . ' <img src="' . getPathImage() . 'lobject/' . $objectType . '.gif"'
        . ' alt="' . $objectType . '" />' . $titleLO
        . '</div>');
    $loTrack = createLOTrackShort($idItem,
        $idst_user,
        'index.php?modname=stats&op=statitem&idItem=' . $idItem);
    if ($loTrack === false) {
        $out->add($lang->def('_STATNOTRACKFORUSER'));
    } else {
        $out->add($loTrack->loadReportDetailHistory($idst_user, $idItemDetail, $idItem));
    }
    $out->add('</div>');
}

/**
 * new UI: a learner's course status is changed in a dialog on User stats, not on a page of its own. It posts the same
 * form as that page (op=upstatus), so the save, the audit and the way back stay the same.
 */
function ogStatusDialogScript(array $statuses): string
{
    $options = [];
    foreach ($statuses as $value => $label) {
        $options[(string) $value] = strip_tags((string) $label);
    }
    $json = function ($v) { return json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); };

    return '<script>(function () {'
        . 'var statuses = ' . $json($options) . ', token = ' . $json((string) Util::getSignature()) . ';'
        . 'document.addEventListener("click", function (e) {'
        . '  var chip = e.target.closest(".js-og-status"); if (!chip || typeof Swal === "undefined") { return; }'
        . '  e.preventDefault();'
        . '  Swal.fire({ title: "Change course status", text: chip.dataset.name, input: "select", inputOptions: statuses,'
        . '    inputValue: chip.dataset.status, showCancelButton: true, confirmButtonText: "Save", cancelButtonText: "Cancel",'
        . '    reverseButtons: true, inputValidator: function (v) { return v === chip.dataset.status ? "Choose a different status." : null; }'
        . '  }).then(function (result) {'
        . '    if (!result.isConfirmed) { return; }'
        . '    var f = document.createElement("form"); f.method = "post"; f.action = "index.php?modname=stats&op=upstatus";'
        . '    [["authentic_request", token], ["idUser", chip.dataset.user], ["status", result.value]].forEach(function (p) {'
        . '      var i = document.createElement("input"); i.type = "hidden"; i.name = p[0]; i.value = p[1]; f.appendChild(i); });'
        . '    document.body.appendChild(f); f.submit();'
        . '  });'
        . '});'
        . '})();</script>';
}

function modstatus()
{
    require_once _base_ . '/lib/lib.form.php';
    require_once _lms_ . '/lib/lib.subscribe.php';
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');

    $lang = Tangerine365Language::createInstance('stats', 'lms');
    $out = $GLOBALS['page'];
    $form = new Form();
    $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();;

    $idUser = (int)$_GET['idUser'];
    //$idItem = (int)$_GET['idItem'];

    $user_info = $aclManager->getUser($idUser, false);

    $out->setWorkingZone('content');
    $out->add(getTitleArea($lang->def('_STATUS') . ' ' . $user_info[ACL_INFO_FIRSTNAME] . ' ' . $user_info[ACL_INFO_LASTNAME], 'stats'));
    $out->add('<div class="std_block">'
        . getBackUi('index.php?modname=stats&amp;op=statuser&amp;idUser=' . $idUser, $lang->def('_BACK')));

    $query = "
	SELECT status
	FROM %lms_courseuser
	WHERE idUser = " . $idUser . "
		AND idCourse = '" . (int)$idCourse . "'";
    list($status) = sql_fetch_row(sql_query($query));

    $out->add(Form::openForm('modstatus', 'index.php?modname=stats&amp;op=upstatus'));

    $out->add(Form::getHidden('idUser', 'idUser', $idUser));

    $cs = new CourseSubscribe_Manager();
    $arr_status = $cs->getUserStatus();
    $out->add(Form::getDropdown(
        $lang->def('_STATUS'),
        'status',
        'status',
        $arr_status,
        $status));

    $out->add(Form::getButton('gofilter', 'gofilter', $lang->def('_SAVE')));
    $out->add(Form::closeForm());
    $out->add('</div>');
}

function upstatus()
{
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');
    $oldStatus = sql_fetch_row(sql_query('SELECT status FROM %lms_courseuser WHERE idUser = ' . (int) $_POST['idUser'] . ' AND idCourse = ' . (int) $idCourse));
    if (!saveTrackStatusChange($_POST['idUser'], $idCourse, $_POST['status'])) {
        UiFeedback::error(_OPERATION_FAILURE);

        return;
    }
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.subscribe.php');
    $auditStatuses = (new CourseSubscribe_Manager())->getUserStatus();
    \Tangerine365\lib\Audit\AuditLog::record('Enrollment Status Change', [
        'summary' => 'Enrollment updated',
        'event_type' => 'enrollment.status_changed',
        'category' => 'enrollment',
        'resource' => \Tangerine365\lib\Audit\AuditLog::course((int) $idCourse),
        'related' => [\Tangerine365\lib\Audit\AuditLog::user((int) $_POST['idUser'])],
        'related_label' => 'User',
        'changes' => ['status' => ['label' => 'Status', 'old' => $oldStatus ? (string) ($auditStatuses[$oldStatus[0]] ?? $oldStatus[0]) : '', 'new' => (string) ($auditStatuses[$_POST['status']] ?? $_POST['status'])]],
        'context' => ['Source' => 'Course statistics'],
    ]);
    Util::jump_to('index.php?modname=stats&op=statuser');
}

function exportTxt()
{
    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.download.php');

    $id_quest = importVar('id_quest', true, 0);

    $query_quest = 'SELECT id_quest, title_quest' .
        ' FROM %lms_pollquest' .
        " WHERE id_quest = '" . $id_quest . "'";

    $result_quest = sql_query($query_quest);

    [$id_quest, $title_quest] = sql_fetch_row($result_quest);

    $filename = str_replace('?', '', $title_quest) . '.txt';

    $txt = $title_quest . "\r\n" . "\r\n";

    $query_answer = 'SELECT more_info' .
        ' FROM %lms_polltrack_answer' .
        " WHERE id_quest = '" . $id_quest . "'";

    $result_answer = sql_query($query_answer);

    $separator = "--------------------\r\n";
    while (list($answer) = sql_fetch_row($result_answer)) {
        $txt .= $separator . $answer . "\r\n";
    }

    sendStrAsFile($txt, $filename);
}


// the course stats are staff pages: learning-object stats need view_course, everything else (user stats, a learner's
// report, status changes, exports) needs view_user. The menu hides them from learners, this blocks reaching them by URL.
// a course page opened with no course selected (only a superadmin gets this far; checkPerm stops everyone else) used
// to end in fatal errors on the course-scoped code below: go to My Courses instead
if ((int) \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse') <= 0) {
    Util::jump_to('index.php?r=lms/mycourses/show');
}
checkPerm(in_array($GLOBALS['op'], ['statcourse', 'statitem'], true) ? 'view_course' : 'view_user');

// the course menu tab of each sub-page: one learner's pages are under User stats, one object's under Learning object stats
$GLOBALS['course_menu_op'] = [
    'statoneuser' => 'statuser', 'modstatus' => 'statuser', 'upstatus' => 'statuser',
    // one learner on one object: opened from that object's page
    'statitem' => 'statcourse', 'statoneuseroneitem' => 'statcourse', 'statoneuseroneitemdetail' => 'statcourse',
    'statoneuseroneitemdetails' => 'statcourse', 'statoneuseroneitemhistory' => 'statcourse',
][$GLOBALS['op'] ?? ''] ?? null;

switch ($GLOBALS['op']) {  // ---------------------------------------------------------------------
    case 'statuser':
        statuserfilter();
        break;
    case 'statoneuser':
        statoneuser();
        break;
    case 'statcourse':
        statcourse();
        break;
    case 'statitem':
        statitem();
        break;
    case 'statoneuseroneitem':
        statoneuseroneitem();
        break;
    case 'statoneuseroneitemdetail':
        statoneuseroneitemdetails();
        break;
    case 'statoneuseroneitemhistory':
        statoneuseroneitemhistory();
        break;
    case 'modstatus':
        modstatus();
        break;
    case 'upstatus':
        upstatus();
        break;

    case 'modpagel':
        modpagel();
        break;

    case 'showsema':
        showsema();
        break;

    case 'add_atvt':
        add_edit_atvt();
        break;

    case 'edit_atvt':
        add_edit_atvt('edit');
        break;

    case 'del_atvt':
        confdel();
        break;

    case 'export_txt':
        exportTxt();
        break;
}
