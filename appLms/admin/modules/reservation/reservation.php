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

/*
 * @package appLms
 * @subpackage reservation
 * @author Marco Valloni
 */

if (!\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
    require_once _lms_ . '/lib/lib.reservation.php';

    function viewEvent()
    {
        checkPerm('view', false, false, 'lms');

        require_once _base_ . '/lib/lib.navbar.php';
        require_once _base_ . '/lib/lib.table.php';

        $lang = Tangerine365Language::createInstance('reservation');

        $mod_perm = checkPerm('mod', true, false, 'lms');

        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');

        $man_res = new Man_Reservation();

        $acl = \Tangerine365\lib\Tangerine365::getAcl();
        $user_idst = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        $events = [];

        $events = $man_res->viewEvents();

        $out->add(getContentHeader($lang->def('_RESERVATION'), [['label' => 'E-learning'], ['label' => 'Reservation Management'], ['label' => $lang->def('_RESERVATION')]]) . '<div class="std_block">', 'content');

        $error = importVar('error', false, '');

        if ($error !== '') {
            switch ($error) {
                case 'del_event':
                    $out->add(getErrorUi($lang->def('_DEL_EVENT_ERROR')));
                break;
            }
        }

        if (is_array($events) && count($events)) {
            $tb = new Table(10, $lang->def('_EVENT_CAPTION'), $lang->def('_EVENT_CAPTION'));
            $tb->initNavBar('ini', 'button');

            $ini = $tb->getSelectedElement();

            $cont_h =
                [
                $lang->def('_TITLE'),
                $lang->def('_CATEGORY'),
                $lang->def('_DATE'),
                $lang->def('_FROM_TIME'),
                $lang->def('_TO_TIME'),
                $lang->def('_NUMBER_SUBSCRIBED'),
                $lang->def('_AVAILABLE_PLACES'),
                $lang->def('_DEADLINE'),
                ];
            $type_h = ['', '', '', '', '', '', '', ''];
            if ($mod_perm) {
                $type_h = ['', '', '', '', '', '', '', '', 'image', 'image', 'image', 'image' ]; //,'image');
                $cont_h =
                    [
                    $lang->def('_TITLE'),
                    $lang->def('_CATEGORY'),
                    $lang->def('_DATE'),
                    $lang->def('_FROM_TIME'),
                    $lang->def('_TO_TIME'),
                    $lang->def('_NUMBER_SUBSCRIBED'),
                    $lang->def('_AVAILABLE_PLACES'),
                    $lang->def('_DEADLINE'),
                    '<i data-lucide="eye" title="'.$lang->def('_SET_ROOM_VIEW_PERM').'"></i>',
                    '<i data-lucide="user-plus" title="'.$lang->def('_ADD_USER').'"></i>',
                    '<i data-lucide="pencil" title="'.$lang->def('_MOD').'"></i>',
                    '<i data-lucide="trash-2" title="'.$lang->def('_DEL').'"></i>',
                    ];
            }
            $tb->setColsStyle($type_h);
            $tb->addHead($cont_h);
            if ($events) {
                foreach ($events as $event) {
                    $count = [];

                    $count[] = $event[EVENT_TITLE];
                    $count[] = $event[EVENT_CATEGORY_NAME];
                    $count[] = Format::date($event[EVENT_DATE], 'date');
                    $count[] = $event[EVENT_FROM_TIME];
                    $count[] = $event[EVENT_TO_TIME];
                    $count[] = $event[EVENT_USER_SUBSCRIBED] . '/' . $event[EVENT_MAX_USER];
                    $count[] = $event[EVENT_AVAILABLE_PLACES];
                    $count[] = Format::date($event[EVENT_DEADLINE], 'date');
                    if ($mod_perm) {
                        $count[] = '<a href="index.php?modname=reservation&amp;op=set_room_view_perm&amp;id_event=' . $event[EVENT_ID] . '"><i data-lucide="eye" title="' . $lang->def('_SET_ROOM_VIEW_PERM') . '"></i></a>';
                        $count[] = '<a href="index.php?modname=reservation&amp;op=add_registration&amp;id_event='.$event[EVENT_ID].'&amp;id_course='.$event[EVENT_ID_COURSE].'"><i data-lucide="user-plus" title="'.$lang->def('_ADD_USER').'" alt="'.$lang->def('_ALT_ADD_USER').'"></i></a>';
                        $count[] = '<a href="index.php?modname=reservation&amp;op=mod_event&amp;id_event=' . $event[EVENT_ID] . '"><i data-lucide="pencil" title="' . $lang->def('_MOD') . '" alt="' . $lang->def('_MOD') . '"></i></a>';
                        $count[] = '<a href="index.php?modname=reservation&amp;op=del_event&amp;id_event=' . $event[EVENT_ID] . '" title="' . $lang->def('_DEL') . ' : ' . $event[EVENT_TITLE] . '"><i data-lucide="trash-2" title="' . $lang->def('_DEL') . '" alt="' . $lang->def('_DEL') . '"></i></a>';
                    }
                    $tb->addBody($count);
                }

                require_once _base_ . '/lib/lib.dialog.php';
                setupHrefDialogBox('a[href*=del_event]');
            }
            if ($mod_perm) {
                $tb->addActionAdd('<a href="index.php?modname=reservation&amp;op=add_event"><i data-lucide="file-plus-2"></i> '
                    . $lang->def('_NEW_EVENT') . '</a>');
            }
            $out->add($tb->getTable()
            . $tb->getNavBar($ini, count($events))
            . '</div>'
            );
        } else {
            if ($mod_perm) {
                $out->add('<div class="events_action_top"><p><a href="index.php?modname=reservation&amp;op=add_event">' . $lang->def('_NEW_EVENT') . '</a></p></div>', 'content');
            }
            $out->add($lang->def('_NO_RESERVATION_FOUND'), 'content');
        }

        $out->add('</div>', 'content');
    }

    function addEvent()
    {
        checkPerm('view', false, false, 'lms');

        require_once _base_ . '/lib/lib.form.php';
        require_once _lms_ . '/lib/lib.course.php';

        $lang = Tangerine365Language::createInstance('reservation');

        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');

        $man_res = new Man_Reservation();
        $man_course = new Man_Course();

        if (isset($_GET['confirm'])) {
            $confirm = importVar('confirm', true, 0);
            $id_course = importVar('id_course', true, 0);
            $id_laboratory = importVar('id_laboratory', true, 0);
            $id_category = importVar('id_category', true, 0);
            $title = importVar('title', false, '');
            $description = importVar('description', false, '');
            $date = importVar('date', false, '');
            $max_user = importVar('max_user', true, 0);
            $deadline = importVar('deadline', false, '');
            $from_time_h = importVar('from_time_h', false, '');
            $from_time_m = importVar('from_time_m', false, '');
            $to_time_h = importVar('to_time_h', false, '');
            $to_time_m = importVar('to_time_m', false, '');

            $date = Format::pickerToDb($date, 'date');

            $deadline = Format::pickerToDb($deadline, 'date');

            $from_time = $from_time_h . ':' . $from_time_m . ':00';

            $to_time = $to_time_h . ':' . $to_time_m . ':00';

            if ($date < date('Y-m-d')) {
                Util::jump_to('index.php?modname=reservation&op=add_event&amp;error=date');
            }
            if ($date < $deadline) {
                Util::jump_to('index.php?modname=reservation&op=add_event&amp;error=deadline');
            }

            if ($from_time >= $to_time) {
                Util::jump_to('index.php?modname=reservation&op=add_event&amp;error=time');
            }

            if ($confirm) {
                $result = $man_res->addEvents($id_course, $id_laboratory, $id_category, $title, $description, $date, $max_user, $deadline, $from_time, $to_time);
            }
            if ($result) {
                Util::jump_to('index.php?modname=reservation&op=view_event');
            }
            Util::jump_to('index.php?modname=reservation&op=add_event&amp;error=laboratory');
        }

        $out->add(
            getContentHeader($lang->def('_RESERVATION'), [
                ['label' => $lang->def('_RESERVATION'), 'url' => 'index.php?modname=reservation&amp;op=view_event'],
                ['label' => $lang->def('_NEW_EVENT')]
            ])
            . '<div class="std_block">'
        );

        $error = importVar('error', false, '');

        if ($error !== '') {
            switch ($error) {
                case 'date':
                    $out->add(getErrorUi("The selected date is in the past. Please select a future date."));
                break;

                case 'time':
                    $out->add(getErrorUi($lang->def('_WRONG_TIME')));
                break;

                case 'laboratory':
                    $out->add(getErrorUi($lang->def('_LOCATION_BUSY')));
                break;
                
                case 'deadline':
                    $out->add(getErrorUi("The deadline cannot be after the event date. Please select a valid deadline."));
                break;
            }
        }

        $course = [];
        $course = $man_course->getAllCourses();
        $course_id = [];
        foreach ($course as $sources) {
            $course_id[$sources['id_course']] = $sources['name'];
        }

        $out->add(
            Form::openForm('form_event', 'index.php?modname=reservation&amp;op=add_event&amp;confirm=1', 'std_form event-form')
            . Form::openElementSpace()
            . Form::getTextfield($lang->def('_TITLE'), 'title', 'title', 255)
            . Form::getTextarea($lang->def('_DESCRIPTION'), 'description', 'description')
            . Form::getDropdown($lang->def('_COURSE'), 'id_course', 'id_course', $course_id)
            . Form::getDropdown($lang->def('_LOCATION'), 'id_laboratory', 'id_laboratory', $man_res->getLaboratories())
            . Form::getDropdown($lang->def('_CATEGORY'), 'id_category', 'id_category', $man_res->getCategory())
            . Form::getLineDateLocalField($lang->def('_DATE'), 'date', 'date', 'date')
            . Form::getLineDateLocalField($lang->def('_DEADLINE'), 'deadline', 'deadline', 'date')
            . Form::getTextfield($lang->def('_MAX_USER'), 'max_user', 'max_user', 255)
            . Form::getLineBox($lang->def('_FROM_TIME'), Form::getInputDropdown('', 'from_time_h', 'from_time_h', $man_res->getHours(), false, false) . ' : ' . Form::getInputDropdown('', 'from_time_m', 'from_time_m', $man_res->getMinutes(), false, false))
            . Form::getLineBox($lang->def('_TO_TIME'), Form::getInputDropdown('', 'to_time_h', 'to_time_h', $man_res->getHours(), false, false) . ' : ' . Form::getInputDropdown('', 'to_time_m', 'to_time_m', $man_res->getMinutes(), false, false))
            . Form::closeElementSpace()
            . Form::openButtonSpace()
            . Form::getButton('send_event', 'send_event', $lang->def('_NEW_EVENT'))
            . Form::getButton('undo', 'undo', $lang->def('_UNDO'), 'forma-button forma-button-v1')
            . Form::closeButtonSpace()
            . Form::closeForm()
        );

        $out->add('</div>', 'content');
    }

    function modEvent()
    {
        checkPerm('view', false, false, 'lms');

        require_once _base_ . '/lib/lib.form.php';

        $id_event = importVar('id_event', true, 0);

        $lang = Tangerine365Language::createInstance('reservation');

        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');

        $man_res = new Man_Reservation();


        if (isset($_GET['confirm'])) {
            $confirm = importVar('confirm', true, 0);
            $id_course = importVar('id_course', true, 0);
            $id_laboratory = importVar('id_laboratory', true, 0);
            $id_category = importVar('id_category', true, 0);
            $title = importVar('title', false, '');
            $description = importVar('description', false, '');
            $date = importVar('date', false, '');
            $max_user = importVar('max_user', true, 0);
            $deadline = importVar('deadline', false, '');
            $from_time_h = importVar('from_time_h', false, '');
            $from_time_m = importVar('from_time_m', false, '');
            $to_time_h = importVar('to_time_h', false, '');
            $to_time_m = importVar('to_time_m', false, '');

            $date = Format::pickerToDb($date, 'date');

            $deadline = Format::pickerToDb($deadline, 'date');

            $from_time = $from_time_h . ':' . $from_time_m . ':00';

            $to_time = $to_time_h . ':' . $to_time_m . ':00';

            if ($date < date('Y-m-d') || $date < $deadline) {
                Util::jump_to('index.php?modname=reservation&op=mod_event&amp;id_event=' . $id_event . '&amp;error=date');
            }

            if ($from_time >= $to_time) {
                Util::jump_to('index.php?modname=reservation&op=mod_event&amp;id_event=' . $id_event . '&amp;error=time');
            }

            if ($confirm) {
                $result = $man_res->modEvent($id_event, $id_course, $id_laboratory, $id_category, $title, $description, $date, $max_user, $deadline, $from_time, $to_time);
            }
            if ($result) {
                Util::jump_to('index.php?modname=reservation&op=view_event');
            }
            Util::jump_to('index.php?modname=reservation&op=mod_event&amp;id_event=' . $id_event . '&amp;error=laboratory');
        }

        $out->add(
            getContentHeader($lang->def('_RESERVATION'), [
                ['label' => $lang->def('_RESERVATION'), 'url' => 'index.php?modname=reservation&amp;op=view_event'],
                ['label' => ucfirst(Lang::t('_EDIT', 'standard'))]
            ])
            . '<div class="std_block">'
        );

        $error = importVar('error', false, '');

        if ($error !== '') {
            switch ($error) {
                case 'date':
                    $out->add(getErrorUi($lang->def('_WRONG_DATE')));
                break;

                case 'time':
                    $out->add(getErrorUi($lang->def('_WRONG_TIME')));
                break;

                case 'laboratory':
                    $out->add(getErrorUi($lang->def('_LOCATION_BUSY')));
                break;
            }
        }

        $event = [];

        $event = $man_res->getEventInfo($id_event);

        $date = Format::dbToPicker($event[EVENT_DATE], 'date');
        $deadline = Format::dbToPicker($event[EVENT_DEADLINE], 'date');

        $from_time_h = $event[EVENT_FROM_TIME][0] . $event[EVENT_FROM_TIME][1];
        $from_time_m = $event[EVENT_FROM_TIME][3] . $event[EVENT_FROM_TIME][4];

        $to_time_h = $event[EVENT_TO_TIME][0] . $event[EVENT_TO_TIME][1];
        $to_time_m = $event[EVENT_TO_TIME][3] . $event[EVENT_TO_TIME][4];

        $out->add(
            Form::openForm('form_event', 'index.php?modname=reservation&amp;op=mod_event&amp;confirm=1', 'std_form event-form')
            . Form::openElementSpace()
            . Form::getHidden('id_event', 'id_event', $event[EVENT_ID])
            . Form::getHidden('id_course', 'id_course', $event[EVENT_ID_COURSE])
            . Form::getTextfield($lang->def('_TITLE'), 'title', 'title', 255, $event[EVENT_TITLE])
            . Form::getTextarea($lang->def('_DESCRIPTION'), 'description', 'description', $event[EVENT_DESCRIPTION])
            . Form::getDropdown($lang->def('_LOCATION'), 'id_laboratory', 'id_laboratory', $man_res->getLaboratories(), $event[EVENT_ID_LABORATORY])
            . Form::getDropdown($lang->def('_CATEGORY'), 'id_category', 'id_category', $man_res->getCategory(), $event[EVENT_ID_CATEGORY])
            . Form::getLineDateLocalField($lang->def('_DATE'), 'date', 'date', $date)
            . Form::getLineDateLocalField($lang->def('_DEADLINE'), 'deadline', 'deadline', $deadline)
            . Form::getTextfield($lang->def('_MAX_USER'), 'max_user', 'max_user', 255, $event[EVENT_MAX_USER])
            . Form::getLineBox($lang->def('_FROM_TIME'), Form::getInputDropdown('', 'from_time_h', 'from_time_h', $man_res->getHours(), $from_time_h, false) . ' : ' . Form::getInputDropdown('', 'from_time_m', 'from_time_m', $man_res->getMinutes(), $from_time_m, false))
            . Form::getLineBox($lang->def('_TO_TIME'), Form::getInputDropdown('', 'to_time_h', 'to_time_h', $man_res->getHours(), $to_time_h, false) . ' : ' . Form::getInputDropdown('', 'to_time_m', 'to_time_m', $man_res->getMinutes(), $to_time_m, false))
            . Form::closeElementSpace()
            . Form::openButtonSpace()
            . Form::getButton('mod_event', 'mod_event', $lang->def('_SAVE'))
            . Form::getButton('undo', 'undo', $lang->def('_UNDO'), 'forma-button forma-button-v1')
            . Form::closeButtonSpace()
            . Form::closeForm()
        );
        $out->add('</div>', 'content');
    }

    function delEvent()
    {
        checkPerm('view', false, false, 'lms');

        require_once _base_ . '/lib/lib.form.php';

        $id_event = importVar('id_event', true, 0);

        $lang = Tangerine365Language::createInstance('reservation');

        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');

        $man_res = new Man_Reservation();

        if (Tangerine365\lib\Get::req('confirm', DOTY_INT, 0) == 1) {
            $confirm = importVar('confirm', true, 0);

            if ($confirm) {
                $result = $man_res->delEvent($id_event);
            }
            if ($result) {
                Util::jump_to('index.php?modname=reservation&op=view_event');
            } else {
                Util::jump_to('index.php?modname=reservation&op=view_event&error=del_event');
            }
        }

        $GLOBALS['page']->add(
            getContentHeader($lang->def('_RESERVATION'), [
                ['label' => $lang->def('_RESERVATION'), 'url' => 'index.php?modname=reservation&amp;op=view_event'],
                ['label' => $lang->def('_DEL')]
            ])
            . '<div class="std_block">'
            . getDeleteUi($lang->def('_AREYOUSURE'),
                            $lang->def('_EVENT'),
                            true,
                            'index.php?modname=reservation&amp;op=del_event&amp;id_event=' . $id_event . '&amp;confirm=1',
                            'index.php?modname=reservation&amp;op=view_event'
                        )
            . '</div>', 'content'
        );
    }

    function viewCategoy()
    {
        checkPerm('view', false, false, 'lms');

        require_once _base_ . '/lib/lib.form.php';
        require_once _base_ . '/lib/lib.table.php';

        $lang = Tangerine365Language::createInstance('reservation');

        $mod_perm = checkPerm('mod', true, false, 'lms');

        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');

        $man_res = new Man_Reservation();

        $category = [];
        $category = $man_res->viewCategory();

        $out->add(getContentHeader($lang->def('_CATEGORY'), [['label' => 'E-learning'], ['label' => 'Reservation Management'], ['label' => $lang->def('_CATEGORY')]]) . '<div class="std_block">', 'content');

        $error = importVar('error', false, '');

        if ($error !== '') {
            switch ($error) {
                case 'del_category':
                    $out->add(getErrorUi($lang->def('_DEL_CATEGORY_ERROR')));
                break;
            }
        }

        $tb = new Table(10, $lang->def('_CATEGORY_CAPTION'), $lang->def('_CATEGORY_CAPTION'));
        $tb->initNavBar('ini', 'button');

        $ini = $tb->getSelectedElement();

        $cont_h =
                [
                $lang->def('_NAME'),
                $lang->def('_DESCRIPTION'),
                ];
        $type_h = ['', ''];
        if ($mod_perm) {
            $type_h = ['', '', 'image', 'image'];
            $cont_h =
                    [
                    $lang->def('_NAME'),
                    $lang->def('_DESCRIPTION'),
                    '<i data-lucide="pencil" title="' . $lang->def('_MOD') . '"></i>',
                    '<i data-lucide="trash-2" title="' . $lang->def('_DEL') . '"></i>',
                    ];
        }

        $tb->setColsStyle($type_h);
        $tb->addHead($cont_h);
        if ($category) {
            foreach ($category as $categ) {
                $count = [];

                $count[] = $categ[CATEGORY_NAME];

                if ($categ[CATEGORY_MAX_SUBSCRIPTION]) {
                    $count[] = $categ[CATEGORY_MAX_SUBSCRIPTION];
                } else {
                    $count[] = $lang->def('_UNLIMITED_SUBSCRIPTION');
                }

                if ($mod_perm && ($categ[CATEGORY_ID] > 0)) {
                    $count[] = '<a href="index.php?modname=reservation&amp;op=mod_category&amp;id_category=' . $categ[CATEGORY_ID] . '"><i data-lucide="pencil" title="' . $lang->def('_MOD') . '"></i></a>';
                    $count[] = '<a href="index.php?modname=reservation&amp;op=del_category&amp;id_category=' . $categ[CATEGORY_ID] . '" title="' . $lang->def('_DEL') . ' : ' . $categ[CATEGORY_NAME] . '"><i data-lucide="trash-2" title="' . $lang->def('_DEL') . '"></i></a>';
                }else{
                    $count[]='';
                    $count[]='';
                }
                $tb->addBody($count);
            }

            require_once _base_ . '/lib/lib.dialog.php';
            setupHrefDialogBox('a[href*=del_category]');
        }
        if ($mod_perm) {
            $tb->addActionAdd('<a href="index.php?modname=reservation&amp;op=add_category" title="' . $lang->def('_ADD') . '"><i data-lucide="file-plus-2"></i> '
                    . '<span>' . $lang->def('_ADD') . '</span></a>');
        }
        $out->add($tb->getTable()
            . $tb->getNavBar($ini, count($category))
            . '</div>'
            );
    }

    function addCategoy()
    {
        checkPerm('view', false, false, 'lms');

        require_once _base_ . '/lib/lib.form.php';

        $lang = Tangerine365Language::createInstance('reservation');

        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');

        $man_res = new Man_Reservation();

        if (isset($_GET['confirm'])) {
            $confirm = importVar('confirm', true, 0);

            $name = importVar('name', false, '');
            $max_subscription = importVar('max_subscription', true, 0);

            if ($name == '') {
                Util::jump_to('index.php?modname=reservation&op=add_category&amp;error=name');
            }

            if ($confirm) {
                $result = $man_res->addCategory($name, $max_subscription);
            }
            if ($result) {
                Util::jump_to('index.php?modname=reservation&op=view_category');
            }
            Util::jump_to('index.php?modname=reservation&op=add_category&amp;error=category');
        }

        $out->add(
            getContentHeader($lang->def('_CATEGORY'), [
                ['label' => $lang->def('_CATEGORY'), 'url' => 'index.php?modname=reservation&amp;op=view_category'],
                ['label' => $lang->def('_NEW_CATEGORY')]
            ])
            . '<div class="std_block">'
        );

        $error = importVar('error', false, '');

        if ($error !== '') {
            switch ($error) {
                case 'name':
                    $out->add(getErrorUi($lang->def('_WRONG_NAME_CATEGORY')));
                break;

                case 'category':
                    $out->add(getErrorUi($lang->def('_WRONG_INSERT_CATEGORY')));
                break;
            }
        }

        $out->add(
            Form::openForm('form_event', 'index.php?modname=reservation&amp;op=add_category&amp;confirm=1')
            . Form::openElementSpace()
            . Form::getTextfield($lang->def('_NAME'), 'name', 'name', 255)
            . Form::getTextfield($lang->def('_CATEGORY_MAX_SUBSCRIPTION'), 'max_subscription', 'max_subscription', 255, '0')
            . Form::closeElementSpace()
            . Form::openButtonSpace()
            . Form::getButton('send_category', 'send_category', $lang->def('_NEW_CATEGORY'))
            . Form::getButton('undo_cat', 'undo_cat', $lang->def('_UNDO'), 'forma-button forma-button-v1')
            . Form::closeButtonSpace()
            . Form::closeForm()
        );

        $out->add('</div>', 'content');
    }

    function modCategoy()
    {
        checkPerm('view', false, false, 'lms');

        require_once _base_ . '/lib/lib.form.php';

        $id_category = importVar('id_category', true, 0);

        $lang = Tangerine365Language::createInstance('reservation');

        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');

        $man_res = new Man_Reservation();

        if (isset($_GET['confirm'])) {
            $confirm = importVar('confirm', true, 0);

            $name = importVar('name', false, '');
            $max_subscription = importVar('max_subscription', true, 0);

            if ($name == '') {
                Util::jump_to('index.php?modname=reservation&op=mod_category&amp;error=name&amp;id_category=' . $id_category);
            }

            if ($confirm) {
                $result = $man_res->modCategory($id_category, $name, $max_subscription);
            }
            if ($result) {
                Util::jump_to('index.php?modname=reservation&op=view_category');
            }
            Util::jump_to('index.php?modname=reservation&op=mod_category&amp;id_category=' . $id_category . '&amp;error=category');
        }

        $out->add(
            getContentHeader($lang->def('_CATEGORY'), [
                ['label' => $lang->def('_CATEGORY'), 'url' => 'index.php?modname=reservation&amp;op=view_category'],
                ['label' => ucfirst(Lang::t('_EDIT', 'standard'))]
            ])
            . '<div class="std_block">'
        );

        $error = importVar('error', false, '');

        if ($error !== '') {
            switch ($error) {
                case 'name':
                case 'category':
                    $out->add(getErrorUi($lang->def('_OPERATION_FAILURE')));
                break;
            }
        }

        $out->add(
            Form::openForm('form_event', 'index.php?modname=reservation&amp;op=mod_category&amp;confirm=1')
            . Form::openElementSpace()
            . Form::getTextfield($lang->def('_NAME'), 'name', 'name', 255, $man_res->getCategoryName($id_category))
            . Form::getTextfield($lang->def('_CATEGORY_MAX_SUBSCRIPTION'), 'max_subscription', 'max_subscription', 255, $man_res->getCategoryMaxSubscription($id_category))
            . Form::getHidden('id_category', 'id_category', $id_category)
            . Form::closeElementSpace()
            . Form::openButtonSpace()
            . Form::getButton('mod_category', 'mod_category', $lang->def('_SAVE'))
            . Form::getButton('undo_cat', 'undo_cat', $lang->def('_UNDO'), 'forma-button forma-button-v1')
            . Form::closeButtonSpace()
            . Form::closeForm()
        );

        $out->add('</div>', 'content');
    }

    function delCategoy()
    {
        checkPerm('view', false, false, 'lms');

        require_once _base_ . '/lib/lib.form.php';

        $id_category = importVar('id_category', true, 0);

        $lang = Tangerine365Language::createInstance('reservation');

        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');

        $man_res = new Man_Reservation();

        if (Tangerine365\lib\Get::req('confirm', DOTY_INT, 0) == 1) {
            $confirm = importVar('confirm', true, 0);

            if ($confirm) {
                $result = $man_res->delCategory($id_category);
            }
            if ($result) {
                Util::jump_to('index.php?modname=reservation&op=view_category');
            } else {
                Util::jump_to('index.php?modname=reservation&op=view_category&error=del_category');
            }
        }

        $GLOBALS['page']->add(
            getContentHeader($lang->def('_CATEGORY'), [
                ['label' => $lang->def('_CATEGORY'), 'url' => 'index.php?modname=reservation&amp;op=view_category'],
                ['label' => $lang->def('_DEL_CATEGORY_TITLE')]
            ])
            . '<div class="std_block">'
            . getDeleteUi($lang->def('_AREYOUSURE'),
                            $lang->def('_DEL_CATEGORY_INFO'),
                            true,
                            'index.php?modname=reservation&amp;op=del_category&amp;id_category=' . $id_category . '&amp;confirm=1',
                            'index.php?modname=reservation&amp;op=view_category'
                        )
            . '</div>', 'content'
        );
    }

    function viewRegistration()
    {
        checkPerm('view', false, false, 'lms');

        require_once _base_ . '/lib/lib.navbar.php';
        require_once _base_ . '/lib/lib.table.php';

        $lang = Tangerine365Language::createInstance('reservation');

        $mod_perm = checkPerm('mod', true, false, 'lms');

        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');

        $man_res = new Man_Reservation();

        $acl = \Tangerine365\lib\Tangerine365::getAcl();
        $user_idst = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        $events = [];

        $events = $man_res->viewEventsForSubscribedTab();

        $out->add(getContentHeader($lang->def('_RESERVATION'), [['label' => 'E-learning'], ['label' => 'Reservation Management'], ['label' => $lang->def('_RESERVATION')]]) . '<div class="std_block">', 'content');

        $error = importVar('error', false, '');

        if ($error !== '') {
            switch ($error) {
                case 'del_registration':
                    $out->add(getErrorUi($lang->def('_DEL_REGISTRATION_ERROR')));
                break;

                case 'insert':
                    $out->add(getErrorUi($lang->def('_INS_REGISTRATION_ERROR')));
                break;
            }
        }

        if (is_array($events) && count($events)) {
            $tb = new Table(10, $lang->def('_RESERVATION_CAPTION'), $lang->def('_RESERVATION_SUMMARY'));
            $tb->initNavBar('ini', 'button');

            $ini = $tb->getSelectedElement();

            $cont_h =
                [
                $lang->def('_TITLE'),
                $lang->def('_DATE'),
                $lang->def('_NUMBER_SUBSCRIBED'),
                $lang->def('_DEADLINE'),
                ];
            $type_h = ['', '', '', ''];
            if ($mod_perm) {
                $type_h = ['', '', '', '', 'image', 'image', 'image', 'image'];
                $cont_h =
                    [
                    $lang->def('_TITLE'),
                    $lang->def('_DATE'),
                    $lang->def('_NUMBER_SUBSCRIBED'),
                    $lang->def('_DEADLINE'),
                    '<i data-lucide="users" title="' . $lang->def('_VIEW_USER_SUBSCRIBED') . '"></i>',
                    '<i data-lucide="user-plus" title="' . $lang->def('_ADD_USER') . '"></i>',
                    '<i data-lucide="pencil" title="' . $lang->def('_MOD') . '"></i>',
                    '<i data-lucide="trash-2" title="' . $lang->def('_DEL') . '"></i>',
                    ];
            }
            $tb->setColsStyle($type_h);
            $tb->addHead($cont_h);

            if ($events) {
                foreach ($events as $event) {
                    $count = [];

                    $count[] = $event[EVENT_TITLE];
                    $count[] = Format::date($event[EVENT_DATE], 'date');
                    $count[] = $event[EVENT_USER_SUBSCRIBED] . '/' . $event[EVENT_MAX_USER];
                    $count[] = Format::date($event[EVENT_DEADLINE], 'date');
                    if ($mod_perm) {
                        $count[] = '<a href="index.php?modname=reservation&amp;op=view_user_event&amp;id_event=' . $event[EVENT_ID] . '"><i data-lucide="users" title="' . $lang->def('_VIEW_USER_SUBSCRIBED') . '"></i></a>';
                        $count[] = '<a href="index.php?modname=reservation&amp;op=add_registration&amp;id_event=' . $event[EVENT_ID] . '&amp;id_course=' . $event[EVENT_ID_COURSE] . '"><i data-lucide="user-plus" title="' . $lang->def('_ADD_USER') . '"></i></a>';
                        $count[] = '<a href="index.php?modname=reservation&amp;op=mod_event&amp;id_event=' . $event[EVENT_ID] . '"><i data-lucide="pencil" title="' . $lang->def('_MOD') . '"></i></a>';
                        $count[] = '<a href="index.php?modname=reservation&amp;op=del_event&amp;id_event=' . $event[EVENT_ID] . '" title="' . $lang->def('_DEL') . ' : ' . $event[EVENT_TITLE] . '"><i data-lucide="trash-2" title="' . $lang->def('_DEL') . '"></i></a>';
                    }
                    $tb->addBody($count);
                }
            }
            require_once _base_ . '/lib/lib.dialog.php';
            setupHrefDialogBox('a[href*=del_event]');
            if ($mod_perm) {
                $tb->addActionAdd('<a href="index.php?modname=reservation&amp;op=add_event">
					<i data-lucide="file-plus-2"></i> ' . $lang->def('_NEW_EVENT') . '</a>');
            }
            $out->add($tb->getTable()
            . $tb->getNavBar($ini, count($events))
            . '</div>'
            );
        } else {
            if ($mod_perm) {
                $out->add('<div class="events_action_top"><p><a href="index.php?modname=reservation&amp;op=add_event">' . $lang->def('_NEW_EVENT') . '</a></p></div>', 'content');
            }
            $out->add($lang->def('_NO_RESERVATION_FOUND'), 'content');
        }

        $out->add('</div>', 'content');
    }

    function viewUserEvent()
    {
        checkPerm('view', false, false, 'lms');

        require_once _base_ . '/lib/lib.navbar.php';
        require_once _base_ . '/lib/lib.table.php';

        $lang = Tangerine365Language::createInstance('reservation');

        $id_event = importVar('id_event', true, 0);

        $mod_perm = checkPerm('mod', true, false, 'lms');

        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');

        $man_res = new Man_Reservation();

        $acl = \Tangerine365\lib\Tangerine365::getAcl();

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        $user_idst = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        $user_subscribed = [];

        $user_sunscribed = $man_res->getSubscribedUserIdst($id_event);

        $user_info = [];

        $user_info = &$acl_man->getUsers($user_sunscribed);

        $out->add(
            getContentHeader($lang->def('_RESERVATION'), [
                ['label' => $lang->def('_RESERVATION'), 'url' => 'index.php?modname=reservation&amp;op=view_registration'],
                ['label' => $lang->def('_VIEW_EVENT_USER')]
            ])
            . '<div class="std_block">'
        );

        $error = importVar('error', false, '');

        if ($error !== '') {
            switch ($error) {
                case 'del_registration':
                    $out->add(getErrorUi($lang->def('_DEL_REGISTRATION_ERROR')));
                break;
            }
        }

        if ($user_info) {
            $tb = new Table(10, $lang->def('_RESERVATION_CAPTION'), $lang->def('_RESERVATION_SUMMARY'));
            $tb->initNavBar('ini', 'button');

            $ini = $tb->getSelectedElement();

            $cont_h =
                [
                $lang->def('_USERNAME'),
                $lang->def('_FIRSTNAME'),
                $lang->def('_LASTNAME'),
                $lang->def('_EMAIL'),
                ];
            $type_h = ['', '', '', ''];

            if ($mod_perm) {
                $cont_h =
                    [
                    $lang->def('_USERNAME'),
                    $lang->def('_FIRSTNAME'),
                    $lang->def('_LASTNAME'),
                    $lang->def('_EMAIL'),
                    '<i data-lucide="trash-2" title="' . $lang->def('_REM_USER') . '"></i>',
                    ];
                $type_h = ['', '', '', '', 'img'];
            }

            $tb->setColsStyle($type_h);
            $tb->addHead($cont_h);
            if ($user_info) {
                foreach ($user_info as $info_user) {
                    $count = [];

                    $count[] = $acl_man->relativeId($info_user[ACL_INFO_USERID]);
                    $count[] = $info_user[ACL_INFO_FIRSTNAME];
                    $count[] = $info_user[ACL_INFO_LASTNAME];
                    $count[] = $info_user[ACL_INFO_EMAIL];
                    $count[] = '<a href="index.php?modname=reservation&amp;op=del_registration&amp;id_user=' . $info_user[ACL_INFO_IDST] . '&amp;id_event=' . $id_event . '" title="' . $lang->def('_DEL') . ' : ' . $acl_man->relativeId($info_user[ACL_INFO_USERID]) . '"><i data-lucide="trash-2" title="' . $lang->def('_REM_USER') . '"></i></a>';

                    $tb->addBody($count);
                }
            }
            if ($mod_perm) {
                $tb->addActionAdd('<a href="index.php?modname=reservation&amp;op=add_event">
					<i data-lucide="file-plus-2"></i> ' . $lang->def('_NEW_EVENT') . '</a>');
            }
            require_once _base_ . '/lib/lib.dialog.php';
            setupHrefDialogBox('a[href*=del_registration]');
            $out->add($tb->getTable()
            . $tb->getNavBar($ini, count($user_info))
            );
            $out->add('<a href="index.php?modname=reservation&amp;op=excel&amp;id_event=' . $id_event . '" target="_blank">' . $lang->def('_EXPORT_XLS') . '</a>', 'content');
        } else {
            $out->add($lang->def('_NO_USERS_FOUND'), 'content');
        }

        $out->add(getBackUi('index.php?modname=reservation&amp;op=view_registration', $lang->def('_BACK')), 'content');
        $out->add('</div>', 'content');
    }

    function getExcelFile()
    {
        $lang = Tangerine365Language::createInstance('reservation');

        $id_event = importVar('id_event', true, 0);

        $man_res = new Man_Reservation();

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        $user_subscribed = [];

        $user_sunscribed = $man_res->getSubscribedUserIdst($id_event);

        $user_info = [];

        $user_info = &$acl_man->getUsers($user_sunscribed);

        $excel_header = '"' . $lang->def('_USERNAME') . '"' . "\t";
        $excel_header .= '"' . $lang->def('_FIRSTNAME') . '"' . "\t";
        $excel_header .= '"' . $lang->def('_LASTNAME') . '"' . "\t";
        $excel_header .= '"' . $lang->def('_EMAIL') . '"' . "\n";

        if ($user_info) {
            $excel_data = '';

            foreach ($user_info as $info_user) {
                $excel_data .= '"' . $acl_man->relativeId($info_user[ACL_INFO_USERID]) . '"' . "\t";
                $excel_data .= '"' . $info_user[ACL_INFO_FIRSTNAME] . '"' . "\t";
                $excel_data .= '"' . $info_user[ACL_INFO_LASTNAME] . '"' . "\t";
                $excel_data .= '"' . $info_user[ACL_INFO_EMAIL] . '"' . "\n";
            }
        }

        $excel_header = str_replace("\r", '', $excel_header);
        $excel_data = str_replace("\r", '', $excel_data);

        $excel = $excel_header . $excel_data;

        \Tangerine365\lib\Audit\AuditLog::record('Reservation Registrations Export', [
            'summary' => 'Users registered to a reservation event exported to Excel',
            'event_type' => 'reservation.registrations_exported',
            'category' => 'report',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('reservation_event', $id_event),
            'context' => ['Users exported' => is_array($user_info) ? count($user_info) : 0, 'Format' => 'XLS'],
        ]);

        header('Content-type: application/x-msdownload');
        header('Content-Disposition: attachment; filename=students.xls');
        header('Pragma: no-cache');
        header('Expires: 0');

        ob_end_clean();

        echo $excel;

        exit(0);
    }

    function addRegistration()
    {
        checkperm('mod', false, false, 'lms');

        require_once _lms_ . '/lib/lib.course.php';
        require_once _base_ . '/lib/lib.form.php';
        require_once _base_ . '/lib/lib.userselector.php';

        $id_course = importVar('id_course', true, 0);
        $id_event = importVar('id_event', true, 0);

        $man_res = new Man_Reservation();

        $subscribed = [];
        $subscribed = $man_res->getSubscribedUserIdst($id_event);

        $subscribed_empty = [];

        $lang = Tangerine365Language::CreateInstance('reservation');
        $out = &$GLOBALS['page'];

        $user_select = new UserSelector();
        $user_select->show_user_selector = true;
        $user_select->show_group_selector = true;
        $user_select->show_orgchart_selector = false;
        $user_select->show_orgchart_simple_selector = false;

        // ema -- add requested_tab to show user selector
        $user_select->requested_tab = PEOPLEVIEW_TAB;
        if (!$subscribed) {
            $user_select->resetSelection($subscribed_empty);
        } else {
            $user_select->resetSelection($subscribed);
        }

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $user_select->setUserFilter('exclude', [$acl_man->getAnonymousId()]);

        cout(getContentHeader($lang->def('_RESERVATION'), [
            ['label' => $lang->def('_RESERVATION'), 'url' => 'index.php?modname=reservation&amp;op=view_registration'],
            ['label' => $lang->def('_SUBSCRIBE_EVENT')]
        ]) . '<div class="std_block">', 'content');

        $user_select->loadSelector('index.php?modname=reservation&amp;op=add_registration&amp;id_course=' . $id_course . '&amp;id_event=' . $id_event,
                false,
                $lang->def('_CHOOSE_SUBSCRIBE'),
                true);
    }

    function sendRegistration()
    {
        checkPerm('view', false, false, 'lms');

        require_once _base_ . '/lib/lib.userselector.php';

        $id_course = importVar('id_course', true, 0);
        $id_event = importVar('id_event', true, 0);

        $lang = Tangerine365Language::CreateInstance('reservation');
        $out = &$GLOBALS['page'];

        $man_res = new Man_Reservation();

        $id_category = $man_res->getEventCategory($id_event);

        $user_select = new UserSelector();

        $user_subscribed = [];
        $user_subscribed = $man_res->getSubscribedUserIdst($id_event);

        $user_selected = [];
        $user_selected = $user_select->getSelection($_POST);

        $wrong_result = false;

        $user_deleted = array_diff($user_subscribed, $user_selected);

        $wrong_result = false;

        foreach ($user_deleted as $del) {
            $result = $man_res->delSubscription($del, $id_event);

            if (!$result) {
                $wrong_result = true;
            }
        }

        foreach ($user_selected as $user) {
            if ($man_res->controlMaxSubscriptionForCategory($id_category, $user)) {
                $result = $man_res->addSubscription($user, $id_event);

                if (!$result) {
                    $wrong_result = true;
                }
            } else {
                $wrong_result = true;
            }
        }

        if ($wrong_result) {
            Util::jump_to('index.php?modname=reservation&op=view_registration&error=insert');
        }
        Util::jump_to('index.php?modname=reservation&op=view_registration');
    }

    function delRegistration()
    {
        checkPerm('view', false, false, 'lms');

        require_once _base_ . '/lib/lib.form.php';

        $id_event = importVar('id_event', true, 0);
        $id_user = importVar('id_user', true, 0);

        $lang = Tangerine365Language::createInstance('reservation');

        $out = $GLOBALS['page'];
        $out->setWorkingZone('content');

        $man_res = new Man_Reservation();

        if (Tangerine365\lib\Get::req('confirm', DOTY_INT, 0) == 1) {
            $confirm = importVar('confirm', true, 0);

            if ($confirm) {
                $result = $man_res->delSubscription($id_user, $id_event);
            }
            if ($result) {
                Util::jump_to('index.php?modname=reservation&op=view_user_event&id_event=' . $id_event);
            }
            Util::jump_to('index.php?modname=reservation&op=view_user_event&id_event=' . $id_event . '&amp;error=del_registration');
        }

        $GLOBALS['page']->add(
            getContentHeader($lang->def('_RESERVATION'), [
                ['label' => $lang->def('_RESERVATION'), 'url' => 'index.php?modname=reservation&amp;op=view_registration'],
                ['label' => $lang->def('_VIEW_EVENT_USER'), 'url' => 'index.php?modname=reservation&amp;op=view_user_event&amp;id_event=' . $id_event],
                ['label' => $lang->def('_DEL_SUBSCRIPTION_TITLE')]
            ])
            . '<div class="std_block">'
            . getDeleteUi($lang->def('_AREYOUSURE_DEL_SUBSCRIPTION'),
                            $lang->def('_DEL_SUBSCRIPTION_INFO'),
                            true,
                            'index.php?modname=reservation&amp;op=del_registration&amp;id_event=' . $id_event . '&amp;id_user=' . $id_user . '&amp;confirm=1',
                            'index.php?modname=reservation&amp;op=view_user_event&id_event=' . $id_event
                        )
            . '</div>', 'content'
        );
    }
}

function setRoomViewPerm()
{
    checkPerm('view', false, false, 'lms');

    $id_event = importVar('id_event', true, 0);

    require_once _lms_ . '/lib/lib.reservation_perm.php';
    require_once _base_ . '/lib/lib.userselector.php';
    $mdir = new UserSelector();

    $out = &$GLOBALS['page'];
    $out->setWorkingZone('content');
    $lang = Tangerine365Language::createInstance('reservation', 'lms');

    $roomperm = new ReservationRoomPermissions();

    //$res = getTitleArea($lang->def('_RESERVATION_TITLE'), 'reservation');

    $back_url = 'index.php?modname=reservation&op=view_event';

    if (isset($_POST['okselector'])) {
        $arr_selection = $mdir->getSelection($_POST);
        //$arr_unselected=$mdir->getUnselected();

        $roomperm->addReservationPerm('view', $id_event, $arr_selection);
        $roomperm->removeReservationPerm('view', $id_event, $arr_unselected);
        \Tangerine365\lib\Audit\AuditLog::record('Reservation View Permission Edit', [
            'summary' => 'Users allowed to view a reservation event updated',
            'event_type' => 'reservation.permissions_updated',
            'category' => 'course',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('reservation_event', $id_event),
            'context' => ['Users selected' => count((array) $arr_selection)],
        ]);

        Util::jump_to(str_replace('&amp;', '&', $back_url));
    } elseif (isset($_POST['cancelselector'])) {
        Util::jump_to(str_replace('&amp;', '&', $back_url));
    } else {
        if (!isset($_GET['stayon'])) {
            $all_perm = $roomperm->getAllReservationPerm($id_event);
            if (isset($all_perm['view'])) {
                $mdir->resetSelection($all_perm['view']);
            }
        }

        $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();

        $url = 'index.php?modname=reservation&amp;op=set_room_view_perm&amp;id_event=' . $id_event;
        //$mdir->setNFields(0);
        $mdir->show_group_selector = true;
        $mdir->show_orgchart_selector = false;

        list($id_course) = sql_fetch_row(sql_query('SELECT idCourse FROM ' . $GLOBALS['prefix_lms'] . "_reservation_events WHERE idEvent = '" . $id_event . "'"));

        $arr_idstGroup = $acl_manager->getGroupsIdstFromBasePath('/lms/course/' . $id_course . '/subscribed/');
        $me = [\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()];
        $mdir->setUserFilter('exclude', $me);
        $mdir->setUserFilter('group', $arr_idstGroup);

        $mdir->loadSelector($url,
            $lang->def('_VIEW_PERMISSION'), '', true);
    }
}

function checkRoomPerm($perm_arr, $user_idst)
{
    if ((!is_array($perm_arr)) || (count($perm_arr) < 1)) {
        $res = true;
    } elseif (in_array($user_idst, $perm_arr)) {
        $res = true;
    } else {
        $res = false;
    }

    return $res;
}

function reservationDispatch($op)
{
    // events and categories can only be opened by the tenant that owns them
    requireTenantAccess('%lms_reservation_events', 'idEvent', importVar('id_event', true, 0));
    requireTenantAccess('%lms_reservation_category', 'idCategory', importVar('id_category', true, 0));
    if (isset($_POST['undo'])) {
        $op = 'view_event';
    }
    if (isset($_POST['undo_cat'])) {
        $op = 'view_category';
    }
    if (isset($_POST['undo_lab'])) {
        $op = 'view_laboratory';
    }
    if (isset($_POST['okselector'])) {
        if (isset($_GET['id_course'])) {
            $op = 'send_registration';
        }
    }
    if (isset($_POST['cancelselector'])) {
        if (isset($_GET['id_course'])) {
            $op = 'view_registration';
        }
    }
    switch ($op) {
        case 'view_event':
            viewEvent();
        break;

        case 'add_event':
            addEvent();
        break;

        case 'mod_event':
            modEvent();
        break;

        case 'del_event':
            delEvent();
        break;

        case 'view_category':
            viewCategoy();
        break;

        case 'add_category':
            addCategoy();
        break;

        case 'mod_category':
            modCategoy();
        break;

        case 'del_category':
            delCategoy();
        break;

        /*case 'view_laboratory':
            viewLaboratories();
        break;

        case 'add_laboratory':
            addLaboratory();
        break;

        case 'mod_laboratory':
            modLaboratory();
        break;

        case 'del_laboratory':
            delLaboratory();
        break;*/

        case 'view_registration':
            viewRegistration();
        break;

        case 'view_user_event':
            viewUserEvent();
        break;

        case 'excel':
            getExcelFile();
        break;

        case 'add_registration':
            addRegistration();
        break;

        case 'send_registration':
            sendRegistration();
        break;

        case 'del_registration':
            delRegistration();
        break;

        case 'set_room_view_perm':
            setRoomViewPerm();
        break;
    }
}
