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

if (!\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
    /**
     * @version  $Id: catalogue.php 573 2006-08-23 09:38:54Z fabio $
     *
     * @category Course managment
     *
     * @author	 Fabio Pirovano <fabio [at] docebo [dot] com>
     */
    function catlist()
    {
        checkPerm('view',false,false,'lms');

        require_once _base_ . '/lib/lib.table.php';

        $lang = Tangerine365Language::createInstance('catalogue', 'lms');
        $out = &$GLOBALS['page'];

        $mod_perm = checkPerm('mod',true,false,'lms');
        $title_area = $lang->def('_CATALOGUE');

        // Retriving data
        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
            $all_courses = false;

            require_once _base_ . '/lib/lib.preference.php';
            $adminManager = new AdminPreference();
            $admin_courses = $adminManager->getAdminCourse(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
            if (isset($admin_courses['course'][0])) {
                $all_courses = true;
            }
            if (isset($admin_courses['course'][-1])) {
                require_once _lms_ . '/lib/lib.catalogue.php';
                $cat_man = new Catalogue_Manager();

                $admin_courses['catalogue'] = $cat_man->getUserAllCatalogueId(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
            }

            if ($all_courses) {
                $query_catalogue = '
                SELECT idCatalogue, name, description
                FROM %lms_catalogue
                WHERE 1
			    ORDER BY name';
            } elseif (empty($admin_courses['catalogue'])) {
                $query_catalogue = '
                SELECT idCatalogue, name, description
                FROM %lms_catalogue
                WHERE 1 = 0
                ORDER BY name';
            } else {
                $query_catalogue = '
                SELECT idCatalogue, name, description
                FROM %lms_catalogue
                WHERE idCatalogue IN (' . implode(',', $admin_courses['catalogue']) . ')
                ORDER BY name';
            }
        } else {
            $query_catalogue = '
		SELECT idCatalogue, name, description
		FROM %lms_catalogue
		ORDER BY name';
        }
        $re_catalogue = sql_query($query_catalogue);

        // Table
        $tb_catalogue = new Table(0, false/*$lang->def('_CATALOGUE')*/, $lang->def('_CATALOGUE_SUMMARY'));

        // Table intestation
        $type_h = ['', '', 'image'];
        $cont_h = [
        $lang->def('_NAME'),
        $lang->def('_DESCRIPTION'),
        '<i data-lucide="list" title="Assign Course"></i>',
    ];
        if ($mod_perm) {
            $type_h[] = 'image';
            $cont_h[] = '<i data-lucide="users" title="' . $lang->def('_ASSIGN_USERS') . '"></i>';

            //--- new: subscription action ---------------------------------------------
            $type_h[] = 'image';
            $cont_h[] = '<span ><i data-lucide="plus" title="' . $lang->def('_SUBSCRIBE') . '"></i></span>';
            //--------------------------------------------------------------------------

            $type_h[] = 'image';
            $type_h[] = 'image';
            $cont_h[] = '<i data-lucide="pencil" title="' . $lang->def('_MOD') . '"></i>';

            if (!Tangerine365\lib\Get::cfg('demo_mode')) {
                $cont_h[] = '<i data-lucide="trash-2" title="' . $lang->def('_DEL') . '"></i>';
            }
        }
        $tb_catalogue->setColsStyle($type_h);
        $tb_catalogue->addHead($cont_h);

        // Table content
        while (list($id, $name, $description) = sql_fetch_row($re_catalogue)) {
            $length = 100;
            $description = Util::purge($description); //strip html tags
            $description = stripslashes($description);
            $description = html_entity_decode($description, ENT_QUOTES, 'UTF-8');
            if (strlen($description) > $length) {
                $description = substr($description, 0, $length);
            }
            $description = htmlentities($description, ENT_QUOTES, 'UTF-8');

            if (courses_count($id) != '0') {
                $cont = [
            $name,
            $description,
            '<a href="index.php?modname=catalogue&amp;op=entrylist&amp;id=' . $id . '" '
                . 'title="Assign Course : ' . strip_tags($name) . '">'
            . '<i data-lucide="list" title="Assign Course : ' . strip_tags($name) . '"></i></a>', ];
            } else {
                $cont = [
            $name,
            $description,
            '<a href="index.php?modname=catalogue&amp;op=entrylist&amp;id=' . $id . '"><i data-lucide="list" title="Assign Course : ' . strip_tags($name) . '"></i></a>', ];
            }

            if ($mod_perm) {
                $cont[] = '<a href="index.php?modname=catalogue&amp;op=modcatalogueassoc&amp;load=1&amp;id_catalogue=' . $id . '" '
                        . 'title="' . $lang->def('_ASSIGN_USERS') . ' : ' . strip_tags($name) . '"><i data-lucide="users" title="' . $lang->def('_ASSIGN_USERS') . ' : ' . strip_tags($name) . '"></i></a>';


                //--- new: subscription action -------------------------------------------
                $cont[] = '<a href="index.php?r=alms/subscription/cataloguesubscribeusers&amp;id_catalogue=' . $id . '" '
                        . 'title="' . $lang->def('_SUBSCRIBE') . ' : ' . strip_tags($name) . '"><i data-lucide="plus" title="' . $lang->def('_SUBSCRIBE') . ' : ' . strip_tags($name) . '"></i></a>';
                //.'<img src="'.getPathImage().'subscribe/add_subscribe.gif" alt="'.$lang->def('_ALT_SUBSCRIBE').' : '
                //------------------------------------------------------------------------

                $cont[] = '<a href="index.php?modname=catalogue&amp;op=modcatalogue&amp;id=' . $id . '" '
                        . 'title="' . $lang->def('_MOD') . ' : ' . strip_tags($name) . '"><i data-lucide="pencil" title="' . $lang->def('_MOD') . ' : ' . strip_tags($name) . '"></i></a>';

                if (!Tangerine365\lib\Get::cfg('demo_mode')) {
                    $cont[] = '<a href="index.php?modname=catalogue&amp;op=delcatalogue&amp;id=' . $id . '" '
                            . 'title="' . $lang->def('_DEL') . ' : ' . strip_tags($name) . '"><i data-lucide="trash-2" title="' . $lang->def('_DEL') . ' : ' . strip_tags($name) . '"></i></a>';
                }
            }
            $tb_catalogue->addBody($cont);
        }

        require_once _base_ . '/lib/lib.dialog.php';
        setupHrefDialogBox('a[href*=delcatalogue]');

        // Action for new catalogue
        if ($mod_perm) {
            $tb_catalogue->addActionAdd(
            '<a href="index.php?modname=catalogue&amp;op=newcatalogue" title="' . $lang->def('_NEW_CATALOGUE') . '"><i data-lucide="file-plus-2" class="me-5" title="' . $lang->def('_NEW_CATALOGUE') . '"></i>'
            . $lang->def('_NEW_CATALOGUE') . '</a>');
        }
        $out->add(getContentHeader($title_area, [
            ['label' => 'E-learning'],
            ['label' => $title_area]
        ])
        . '<div class="std_block">', 'content');

        /*if(isset($_POST['result']))
        switch($_POST['result']) {
            case "ok" : 	$out->add(getResultUi($lang->def('_OPERATION_SUCCESSFUL')), 'content');	break;
            case "err" :	$out->add(getErrorUi($lang->def('_OPERATION_ERROR')), 'content');	break;
        }*/
        switch (Tangerine365\lib\Get::req('result', DOTY_ALPHANUM, '')) {
        case 'ok':  UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard')); break;
        case 'err':  UIFeedback::error(Lang::t('_OPERATION_ERROR', 'standard')); break;
    }

        //result of catalogue subscribe operation
        $res = Tangerine365\lib\Get::req('res', DOTY_INT, -2);
        if ($res != -2) {
            if ($res >= 0) {
                UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
            }
            if ($res < 0) {
                UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard'));
            }
        }

        $out->add(
        $tb_catalogue->getTable()
        . '</div>', 'content');
    }

    function mancatalogue($load_id = false)
    {
        checkPerm('mod',false,false,'lms');

        require_once _base_ . '/lib/lib.form.php';

        $lang = Tangerine365Language::createInstance('catalogue', 'lms');
        $out = &$GLOBALS['page'];

        if ($load_id === false) {
            $name = '';
            $description = '';
        } else {
            // Retriving data
            $query_catalogue = '
		SELECT name, description
		FROM ' . $GLOBALS['prefix_lms'] . "_catalogue
		WHERE idCatalogue = '" . (int) $load_id . "'";
            list($name, $description) = sql_fetch_row(sql_query($query_catalogue));
        }

        $title = ($load_id === false ? $lang->def('_NEW_CATALOGUE') : $name);
        $breadcrumb_label = ($load_id === false ? $lang->def('_NEW_CATALOGUE') : ucfirst(Lang::t('_EDIT', 'standard')));

        $out->add(getContentHeader($title, [
            ['label' => $lang->def('_CATALOGUE'), 'url' => 'index.php?modname=catalogue&amp;op=catlist'],
            ['label' => $breadcrumb_label]
        ])
        . '<div class="std_block">'
        . Form::openForm('mancatalogue', 'index.php?modname=catalogue&amp;op=savecatalogue&of_platform=lms')
        . ($load_id === false ? '' : Form::getHidden('id_cat', 'id_cat', $load_id))
        . Form::openElementSpace()
        . Form::getTextfield($lang->def('_NAME'), 'name', 'name', 255, $name)
        . Form::getTextarea($lang->def('_DESCRIPTION'), 'description', 'description', $description)
        . Form::closeElementSpace()
        . Form::openButtonSpace()
        . Form::getButton('save', 'save', $lang->def('_SAVE'))
        . Form::getButton('undo', 'undo', $lang->def('_UNDO'), 'forma-button forma-button-v1')
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
    }

    function savecatalogue()
    {
        checkPerm('mod',false,false,'lms');
        $name = sanitizeData($_POST['name']);
        $desc = sanitizeData($_POST['description']);
        if (isset($_POST['id_cat'])) {
            $idCatalogue = sanitizeInt($_POST['id_cat']);
            // Update entry
            $query_catalogue = '
		UPDATE ' . $GLOBALS['prefix_lms'] . "_catalogue
		SET name = '" . $name . "',
			description = '" . $desc . "'
		WHERE idCatalogue = '" . $idCatalogue . "'";
            $old_catalogue = ['name' => getCatalogueName($idCatalogue)];
            $re = sql_query($query_catalogue);
            \Tangerine365\lib\Audit\AuditLog::record('Catalogue Edit', [
                'summary' => $re ? 'Catalogue updated' : 'Catalogue updated (operation failed)',
                'event_type' => 'catalogue.updated',
                'category' => 'course',
                'result' => $re ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('catalogue', $idCatalogue, stripslashes($name)),
                'changes' => \Tangerine365\lib\Audit\AuditLog::diff($old_catalogue, ['name' => stripslashes($name)]),
            ]);
        } else {
            // Create a new entry
            $query_catalogue = '
		INSERT INTO ' . $GLOBALS['prefix_lms'] . "_catalogue
		( name, description ) VALUES
		( '" . $name . "', '" . $desc . "' )";
            $re = sql_query($query_catalogue);
            $new_id_cat = $re ? sql_insert_id() : null;
            if($re){
                updateTenantIdAfterInsert($GLOBALS['prefix_lms'] . "_catalogue", null, 'idCatalogue');
            }
            if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
                list($id_cat) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));
                require_once _base_ . '/lib/lib.preference.php';
                $adminManager = new AdminPreference();
                $adminManager->addAdminCatalogue($id_cat, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
                assignCatalogueToTenant($id_cat);
            }
            \Tangerine365\lib\Audit\AuditLog::record('Catalogue Creation', [
                'summary' => $re ? 'Catalogue created' : 'Catalogue created (operation failed)',
                'event_type' => 'catalogue.created',
                'category' => 'course',
                'result' => $re ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('catalogue', $new_id_cat, stripslashes($name)),
            ]);
        }
        Util::jump_to('index.php?modname=catalogue&op=catlist&result=' . ($re ? 'ok' : 'err'));
    }

    function delcatalogue()
    {
        checkPerm('mod',false,false,'lms');

        if (Tangerine365\lib\Get::cfg('demo_mode')) {
            exit('Cannot delete catalogue during demo mode.');
        }

        $id_cat = Tangerine365\lib\Get::req('id', DOTY_INT, 0);

        if (Tangerine365\lib\Get::req('confirm', DOTY_INT, 0) == 1) {
            $re = true;
            $re = true;
            $deleted_catalogue_name = getCatalogueName($id_cat); // read before it is deleted
            if (!sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_catalogue_member
		WHERE idCatalogue = '" . $id_cat . "'")) {
                Util::jump_to('index.php?modname=coursepath&op=pathlist&result=err');
            }

            if (!sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_catalogue_entry
		WHERE idCatalogue = '" . $id_cat . "'")) {
                Util::jump_to('index.php?modname=coursepath&op=pathlist&result=err');
            }

            if (!sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_catalogue
		WHERE idCatalogue = '" . $id_cat . "'")) {
                Util::jump_to('index.php?modname=coursepath&op=pathlist&result=err');
            }

            \Tangerine365\lib\Audit\AuditLog::record('Catalogue Deletion', [
                'summary' => 'Catalogue deleted',
                'event_type' => 'catalogue.deleted',
                'category' => 'course',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('catalogue', $id_cat, $deleted_catalogue_name),
            ]);
            Util::jump_to('index.php?modname=catalogue&op=catlist&result=' . ($re ? 'ok' : 'err'));
        }
    }

    function getCatalogueName($id)
    {
        $query_catalogue = '
	SELECT name
	FROM ' . $GLOBALS['prefix_lms'] . "_catalogue
	WHERE idCatalogue = '" . (int) $id . "'";
        list($name) = sql_fetch_row(sql_query($query_catalogue));

        return $name;
    }

    function courses_count($id_cat)
    {
        $query_count = '
	SELECT idEntry
	FROM ' . $GLOBALS['prefix_lms'] . "_catalogue_entry
	WHERE idCatalogue = '" . $id_cat . "'";
        $re_entry = sql_query($query_count);

        $output = sql_fetch_row($re_entry);

        return is_array($output) ? (int) $output[0] : 0;
    }

    function entrylist()
    {
        checkPerm('view',false,false,'lms');

        require_once _base_ . '/lib/lib.table.php';
        require_once _base_ . '/lib/lib.form.php';

        require_once _lms_ . '/lib/lib.coursepath.php';
        require_once _lms_ . '/lib/lib.course.php';

        $lang = Tangerine365Language::createInstance('catalogue', 'lms');
        $out = $GLOBALS['page'];

        $id_cat = Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        $cat_name = getCatalogueName($id_cat);

        $mod_perm = checkPerm('mod',true,false,'lms');
        $title_area = [
        'index.php?modname=catalogue&amp;op=catlist' => $lang->def('_CATALOGUE'),
        $cat_name,
    ];
        $tb_entry = new Table(/*0, $lang->def('_ENTRY_CAPTION'), $lang->def('_ENTRY_SUMMARY')*/);

        $query_entry = '
	SELECT idEntry, type_of_entry
	FROM ' . $GLOBALS['prefix_lms'] . "_catalogue_entry
	WHERE idCatalogue = '" . $id_cat . "'";
        $re_entry = sql_query($query_entry);

        $courses = [];
        $coursepath = [];
        while (list($id, $t_o_entry) = sql_fetch_row($re_entry)) {
            if ($t_o_entry == 'course') {
                $courses[$id] = $id;
            } else {
                $coursepath[$id] = $id;
            }
        }
        $coursepath_man = new CoursePath_Manager();
        $coursespath_name = &$coursepath_man->getNames($coursepath);

        $course_name = getCoursesInfo($courses);

        $cont_h = [$lang->def('_CODE'), $lang->def('_NAME'), $lang->def('_TYPE')];
        $type_h = ['', '', ''];
        if ($mod_perm) {
            $type_h[] = 'image';
            $cont_h[] = '<i data-lucide="trash-2" title="' . $lang->def('_DEL') . '"></i>';
        }
        $tb_entry->setColsStyle($type_h);
        $tb_entry->addHead($cont_h);

        $all_courses = true;

        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
            $all_courses = false;

            require_once _base_ . '/lib/lib.preference.php';
            $adminManager = new AdminPreference();
            $admin_courses = $adminManager->getAdminCourse(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
            if (isset($admin_courses['course'][0])) {
                $all_courses = true;
            } elseif (isset($admin_courses['course'][-1])) {
                require_once _lms_ . '/lib/lib.catalogue.php';
                $cat_man = new Catalogue_Manager();

                $user_catalogue = $cat_man->getUserAllCatalogueId(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
                if (count($user_catalogue) > 0) {
                    $courses = [0];

                    foreach ($user_catalogue as $id_cat) {
                        $catalogue_course = &$cat_man->getCatalogueCourse($id_cat, true);

                        $courses = array_merge($courses, $catalogue_course);
                    }

                    foreach ($courses as $id_course) {
                        if ($id_course != 0) {
                            $admin_courses['course'][$id_course] = $id_course;
                        }
                    }
                } elseif (Tangerine365\lib\Get::sett('on_catalogue_empty', 'off') == 'on') {
                    $all_courses = true;
                }
            } else {
                $array_courses = [];
                $array_courses = array_merge($array_courses, $admin_courses['course']);

                if (!empty($admin_courses['coursepath'])) {
                    require_once _lms_ . '/lib/lib.coursepath.php';
                    $path_man = new Catalogue_Manager();
                    $coursepath_course = &$path_man->getAllCourses($admin_courses['coursepath']);
                    $array_courses = array_merge($array_courses, $coursepath_course);
                }
                if (!empty($admin_courses['catalogue'])) {
                    require_once _lms_ . '/lib/lib.catalogue.php';
                    $cat_man = new Catalogue_Manager();
                    foreach ($admin_courses['catalogue'] as $id_cat) {
                        $catalogue_course = &$cat_man->getCatalogueCourse($id_cat, true);
                        $array_courses = array_merge($array_courses, $catalogue_course);
                    }
                }
                $admin_courses['course'] = array_merge($admin_courses['course'], $array_courses);
            }
        }

        if (is_array($course_name)) {
            foreach ($course_name as $course) {
                $cont = [$course['code'], $course['name'], $lang->def('_COURSE')];
                if ($mod_perm) {
                    if (isset($admin_courses['course'][$course['id']]) || $all_courses) {
                        $cont[] = '<a href="index.php?modname=catalogue&amp;op=delentry&amp;id_cat=' . $id_cat . '&amp;type=course&amp;id_entry=' . $course['id'] . '" '
                            . 'title="' . $lang->def('_REMOVE_ENTRY') . ' : ' . strip_tags($course['name']) . '"><i data-lucide="trash-2" title="' . $lang->def('_DEL') . ' : ' . strip_tags($course['name']) . '"></i>'
                            . '</a>';
                    } else {
                        $cont[] = '';
                    }
                }
                $tb_entry->addBody($cont);
            }
        }
        if (is_array($coursespath_name)) {
            foreach ($coursespath_name as $id => $coursepath) {
                $cont = [$coursepath, $lang->def('_COURSEPATH')];
                // #bugfix 1141
                $tmp_code = $coursepath_man->getCoursepathInfo($id);
                $path_code = $tmp_code['path_code'];
                array_unshift($cont, $path_code);
                // end bugfix

                if ($mod_perm) {
                    if (isset($admin_courses['coursepath'][$id]) || $all_courses) {
                        $cont[] = '<a href="index.php?modname=catalogue&amp;op=delentry&amp;id_cat=' . $id_cat . '&amp;type=coursepath&amp;id_entry=' . $id . '" '
                            . 'title="' . $lang->def('_REMOVE_ENTRY') . ' : ' . strip_tags($coursepath) . '"><i data-lucide="trash-2" title="' . $lang->def('_DEL') . ' : ' . strip_tags($coursepath) . '"></i>'
                        . '</a>';
                    } else {
                        $cont[] = '';
                    }
                }
                $tb_entry->addBody($cont);
            }
        }

        $select_entry = ['course' => $lang->def('_COURSE'), 'coursepath' => $lang->def('_COURSEPATH')];
        if ($mod_perm) {
            $tb_entry->addActionAdd(
            /*'<a href="index.php?modname=catalogue&amp;op=import&amp;id_cat='.$id_cat.'&amp;load=1" title="'.$lang->def('_IMPORT_NEW_ENTRY').'">'
            .'<img src="'.getPathImage('fw').'standard/import.gif" alt="'.$lang->def('_IMPORT').'" /> '
            .$lang->def('_IMPORT').'</a>'*/
            '<a href="index.php?modname=catalogue&amp;op=import&amp;id_cat=' . $id_cat . '&amp;load=1" '
            . ' title="' . Lang::t('_IMPORT', 'catalogue') . '"><i data-lucide="file-input" class="me-5"></i><span>' . Lang::t('_IMPORT', 'catalogue') . '</span></a>'
        );
        }

        switch (Tangerine365\lib\Get::req('result', DOTY_ALPHANUM, '')) {
        case 'ok':  UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard')); break;
        case 'err':  UIFeedback::error(Lang::t('_OPERATION_ERROR', 'standard')); break;
    }

        $title = $cat_name;
        $out->add(getContentHeader($title, [
            ['label' => $lang->def('_CATALOGUE'), 'url' => 'index.php?modname=catalogue&amp;op=catlist'],
            ['label' => $title]
        ])
        . '<div class="std_block">'
        . getBackUi('index.php?modname=catalogue&amp;op=catlist', $lang->def('_BACK'))
        . $tb_entry->getTable()
        . getBackUi('index.php?modname=catalogue&amp;op=catlist', $lang->def('_BACK'))
        . '</div>', 'content');

        if ($mod_perm) {
            require_once _base_ . '/lib/lib.dialog.php';
            setupHrefDialogBox('a[href*=delentry]');
        }
    }

    function updateCatalogueEntry(&$new_sel, &$old_sel, $type, $id_cat)
    {
        $re = true;
        $to_add = array_diff($new_sel, $old_sel);
        $to_del = array_diff($old_sel, $new_sel);
        foreach ($to_add as $id) {
            $re = $re && sql_query('
		INSERT INTO ' . $GLOBALS['prefix_lms'] . "_catalogue_entry
		( idEntry, type_of_entry, idCatalogue ) VALUES
		( '" . $id . "', '" . $type . "', '" . $id_cat . "') ");
        }
        foreach ($to_del as $id) {
            $re = $re && sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_catalogue_entry
		WHERE idEntry = '" . $id . "' AND type_of_entry = '" . $type . "' AND idCatalogue = '" . $id_cat . "'");
        }

        return $re;
    }

    function import()
    {
        checkPerm('mod',false,false,'lms');
        require_once _lms_ . '/lib/lib.course_managment.php';

        $lang = Tangerine365Language::createInstance('catalogue', 'lms');
        $id_cat = importVar('id_cat', true, 0);
        $out = &$GLOBALS['page'];
        $out->setWorkingZone('content');

        $sel = new Course_Manager();
        $sel->show_catalogue_selector = false;
        $sel->setLink('index.php?modname=catalogue&amp;op=import');

        if (isset($_POST['undo'])) {
            Util::jump_to('index.php?modname=catalogue&amp;op=entrylist&amp;id=' . $id_cat);
        }
        if (isset($_GET['load']) || isset($_POST['save_selection'])) {
            $course_initial_sel = [];
            $coursepath_initial_sel = [];
            $query = '
		SELECT idEntry, type_of_entry
		FROM ' . $GLOBALS['prefix_lms'] . "_catalogue_entry
		WHERE idCatalogue = '" . $id_cat . "'";
            $re_entry = sql_query($query);
            while (list($id, $type) = sql_fetch_row($re_entry)) {
                switch ($type) {
                case 'course': 		$course_initial_sel[$id] = $id; break;
                case 'coursepath': 	$coursepath_initial_sel[$id] = $id; break;
            }
            }
            if (isset($_GET['load'])) {
                $sel->resetCourseSelection($course_initial_sel);
                $sel->resetCoursePathSelection($coursepath_initial_sel);
            }
        }
        if (isset($_POST['save_selection'])) {
            $re = true;
            $course = $sel->getCourseSelection($_POST);
            $re = $re && updateCatalogueEntry($course, $course_initial_sel, 'course', $id_cat);

            $coursepath = $sel->getCoursePathSelection($_POST);
            $re = $re && updateCatalogueEntry($coursepath, $coursepath_initial_sel, 'coursepath', $id_cat);
            \Tangerine365\lib\Audit\AuditLog::record('Catalogue Entries Edit', [
                'summary' => $re ? 'Catalogue courses and learning plans updated' : 'Catalogue courses and learning plans updated (operation failed)',
                'event_type' => 'catalogue.entries_updated',
                'category' => 'course',
                'result' => $re ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('catalogue', $id_cat, getCatalogueName($id_cat)),
                'context' => [
                    'Courses added' => count(array_diff($course, $course_initial_sel)),
                    'Courses removed' => count(array_diff($course_initial_sel, $course)),
                    'Learning plans added' => count(array_diff($coursepath, $coursepath_initial_sel)),
                    'Learning plans removed' => count(array_diff($coursepath_initial_sel, $coursepath)),
                ],
            ]);

            Util::jump_to('index.php?modname=catalogue&amp;op=entrylist&amp;id=' . $id_cat . '&amp;result=' . ($re ? 'ok' : 'err'));
        }
        $cat_name = getCatalogueName($id_cat);
        $title = $lang->def('_IMPORT_NEW_ENTRY') . ' ' . $lang->def('_COURSE');
        $out->add(getContentHeader($title, [
            ['label' => $lang->def('_CATALOGUE'), 'url' => 'index.php?modname=catalogue&amp;op=catlist'],
            ['label' => $cat_name, 'url' => 'index.php?modname=catalogue&amp;op=entrylist&amp;id=' . $id_cat],
            ['label' => $title]
        ])
        . '<div class="std_block">'
        . Form::openForm('mancoursepath', 'index.php?modname=catalogue&amp;op=import')
        . Form::getHidden('id_cat', 'id_cat', $id_cat)

        . $sel->loadSelector(true, true)

        . Form::openButtonSpace()
        . Form::getButton('save_selection', 'save_selection', $lang->def('_SAVE'))
        . Form::getButton('undo', 'undo', $lang->def('_UNDO'), 'forma-button forma-button-v1')
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>', 'content');
    }

    function delentry()
    {
        checkPerm('mod',false,false,'lms');

        $id_cat = importVar('id_cat', false);
        $type_of_entry = importVar('type', false);
        $id_entry = importVar('id_entry', true, 0);
        $id_arr = [$id_entry];

        $query_catalogue = '
	SELECT idCatalogue
	FROM ' . $GLOBALS['prefix_lms'] . "_catalogue_entry
	WHERE idCatalogue = '" . $id_cat . "' AND idEntry = '" . $id_entry . "' AND type_of_entry = '" . $type_of_entry . "'";
        list($id_cat) = sql_fetch_row(sql_query($query_catalogue));

        if (Tangerine365\lib\Get::req('confirm', DOTY_INT, 0)) {
            $re = true;
            if (!sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_catalogue_entry
		WHERE idCatalogue = '" . $id_cat . "' AND idEntry = '" . $id_entry . "' AND type_of_entry = '" . $type_of_entry . "'")) {
                Util::jump_to('index.php?modname=coursepath&op=pathlist&result=err');
            }

            \Tangerine365\lib\Audit\AuditLog::record('Catalogue Entry Removal', [
                'summary' => 'Entry removed from catalogue',
                'event_type' => 'catalogue.entry_deleted',
                'category' => 'course',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('catalogue', $id_cat, getCatalogueName($id_cat)),
                'context' => ['Entry Type' => $type_of_entry, 'Entry ID' => $id_entry],
            ]);
            Util::jump_to('index.php?modname=catalogue&op=entrylist&id=' . $id_cat . '&result=' . ($re ? 'ok' : 'err'));
        }
    }

    function addToCatologue($memebers, $id_catalogue)
    {
        $re = true;
        reset($memebers);
        foreach ($memebers as $id_m) {
            $query_insert = '
		INSERT INTO ' . $GLOBALS['prefix_lms'] . "_catalogue_member
		( idCatalogue, idst_member ) VALUES
		( '" . $id_catalogue . "', '" . $id_m . "' )";
            $re = $re && sql_query($query_insert);

            // add event member, user in core_group_member
            $data = Events::trigger('lms.catalog.member.assigned', [
            'idCatalogue' => $id_catalogue,
            'idst_member' => $id_m,
        ]);
        }
        reset($memebers);

        return $re;
    }

    function removeFromCatologue($memebers, $id_catalogue)
    {
        $re = true;
        reset($memebers);
        foreach ($memebers as $id_m) {
            $query_delete = '
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_catalogue_member
		WHERE idCatalogue = '" . $id_catalogue . "' AND idst_member = '" . $id_m . "'";
            $re = $re && sql_query($query_delete);

            // remove event member
            $data = Events::trigger('lms.catalog.member.unassigned', [
          'idCatalogue' => $id_catalogue,
          'idst_member' => $id_m,
      ]);
        }
        reset($memebers);

        return $re;
    }

    function modcatalogueassoc()
    {
        checkPerm('mod',false,false,'lms');

        $lang = Tangerine365Language::createInstance('catalogue', 'lms');
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        require_once _lms_ . '/lib/lib.course.php';
        require_once _base_ . '/lib/lib.form.php';
        require_once _base_ . '/lib/lib.userselector.php';

        $id_catalogue = importVar('id_catalogue', true, 0);
        $out = &$GLOBALS['page'];

        $user_select = new UserSelector();
        $user_select->show_user_selector = true;
        $user_select->show_group_selector = true;
        $user_select->show_orgchart_selector = true;
        $user_select->show_orgchart_simple_selector = false;
        $user_select->multi_choice = true;

        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
            require_once _base_ . '/lib/lib.preference.php';
            $adminManager = new AdminPreference();
            $admin_tree = $adminManager->getAdminTree(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
            $admin_users = $acl_man->getAllUsersFromIdst($admin_tree);

            $user_select->setUserFilter('user', $admin_users);
            $user_select->setUserFilter('group', $admin_tree);
        }

        if (isset($_POST['okselector'])) {
            $old_members = [];
            $re_members = sql_query('
		SELECT idst_member
		FROM ' . $GLOBALS['prefix_lms'] . "_catalogue_member
		WHERE idCatalogue = '" . $id_catalogue . "'");
            while (list($id_members) = sql_fetch_row($re_members)) {
                $old_members[$id_members] = $id_members;
            }
            $new_members = $user_select->getSelection($_POST);
            $to_add = array_diff($new_members, $old_members);
            $to_del = array_diff($old_members, $new_members);

            $re = true;
            $re = $re && addToCatologue($to_add, $id_catalogue);
            $re = $re && removeFromCatologue($to_del, $id_catalogue);
            \Tangerine365\lib\Audit\AuditLog::record('Catalogue Members Edit', [
                'summary' => $re ? 'Users and groups assigned to catalogue updated' : 'Users and groups assigned to catalogue updated (operation failed)',
                'event_type' => 'catalogue.members_updated',
                'category' => 'course',
                'result' => $re ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('catalogue', $id_catalogue, getCatalogueName($id_catalogue)),
                'context' => ['Users and groups added' => count($to_add), 'Users and groups removed' => count($to_del)],
            ]);

            Util::jump_to('index.php?modname=catalogue&op=catlist&result=' . ($re ? 'ok' : 'err'));
        }

        if (isset($_GET['load'])) {
            $members = [];
            $re_members = sql_query('
		SELECT idst_member
		FROM ' . $GLOBALS['prefix_lms'] . "_catalogue_member
		WHERE idCatalogue = '" . $id_catalogue . "'");

            while (list($id_members) = sql_fetch_row($re_members)) {
                $members[$id_members] = $id_members;
            }
            $user_select->resetSelection($members);
        }
        $cat_name = getCatalogueName($id_catalogue);
        $title_area = getContentHeader($cat_name, [
            ['label' => $lang->def('_CATALOGUE'), 'url' => 'index.php?modname=catalogue&amp;op=catlist'],
            ['label' => $cat_name]
        ]);
        cout($title_area . '<div class="std_block">', 'content');

        $user_select->loadSelector('index.php?modname=catalogue&amp;op=modcatalogueassoc&amp;id_catalogue=' . $id_catalogue,
            false,
            $lang->def('_ASSIGN_USERS'),
            true);
    }

    function catalogueDispatch($op)
    {
        if (isset($_POST['undo'])) {
            $op = 'catlist';
        }
        if (isset($_POST['undoentry'])) {
            $op = 'entrylist';
        }
        if (isset($_POST['cancelselector'])) {
            $op = 'catlist';
        }

        switch ($op) {
        case 'catlist':
            catlist();
         break;

        case 'newcatalogue':
            mancatalogue(false);
         break;
        case 'modcatalogue':
            mancatalogue(importVar('id', false, 0));
         break;
        case 'savecatalogue':
            savecatalogue();
         break;

        case 'delcatalogue':
            delcatalogue();
         break;

        case 'entrylist':
            entrylist();
         break;

        case 'import':
            import();
         break;

        case 'delentry':
            delentry();
         break;

        case 'modcatalogueassoc':
            modcatalogueassoc();
         break;
    }
    }
}
