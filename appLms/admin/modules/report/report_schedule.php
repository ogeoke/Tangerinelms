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

//users selector
function schedule_recipients($idrep)
{
    checkPerm('mod');

    $lang = Tangerine365Language::createInstance('report', 'framework');

    if (Tangerine365\lib\Get::req('schedule_undo', DOTY_MIXED, false)) {
        //$back_op = Tangerine365\lib\Get::req()
        $back_url = 'index.php?modname=report&op=schedulelist&idrep=' . $idrep;
        Util::jump_to($back_url);
    }

    $back_url = 'index.php?modname=report&op=report_schedule&idrep=' . $idrep;
    $jump_url = 'index.php?modname=report&op=report_schedule&idrep=' . $idrep;
    $end_url = 'index.php?modname=report&op=schedulelist&idrep=' . $idrep;

    require_once _base_ . '/lib/lib.form.php';
    require_once _adm_ . '/lib/lib.directory.php';
    require_once _base_ . '/lib/lib.userselector.php';
    require_once _lms_ . '/lib/lib.report.php';
    //require_once($GLOBALS['where_lms'].'/lib/lib.course.php');

    $aclManager = new Tangerine365ACLManager();
    $user_select = new UserSelector();

    $lang = Tangerine365Language::createInstance('report', 'framework');

    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    if (!isset($_POST['is_updating'])) {
        //save filter, if needed
        require_once _lms_ . '/lib/lib.report.php';
        //save schedulation data in session
        if (!$session->has('schedule_tempdata')) {
            $session->set('schedule_tempdata', []);
            $session->save();
        }

        if (array_key_exists('cron_radio', $_POST) && empty($_POST['schedule_ack'])) {
            // the person did not tick "I understand" (the page also asks for it before the button works): nothing is kept, and the form is shown again
            Util::jump_to('index.php?modname=report&op=report_schedule&idrep=' . (int) $idrep . '&ack=missing');
        }

        if(array_key_exists('cron_radio', $_POST)) {
            switch ($_POST['cron_radio']) {
                case 'day':
                    $sched_info = '';
                    $sched_time = $_POST['cron_daily_time'];
                    break;
                case 'now':
                    $sched_info = '';
                    $sched_time = '';
                    break;
                case 'week':
                    $sched_info = $_POST['cron_weekly'];
                    $sched_time = $_POST['cron_weekly_time'];
                    break;
                case 'month':
                    $sched_info = $_POST['cron_monthly'];
                    $sched_time = $_POST['cron_monthly_time'];
                    break;
                default:
                    $sched_info = '';
                    $sched_time = '';
                    break;
            }

            $scheduleTempData = $session->get('schedule_tempdata', []);

            $scheduleTempData['name'] = $_POST['sched_name'];
            $scheduleTempData['period'] = $_POST['cron_radio'];
            $scheduleTempData['period_info'] = $sched_info;
            $scheduleTempData['time'] = $sched_time;
            $session->set('schedule_tempdata', $scheduleTempData);
            $session->save();

            $user_select->resetSelection($scheduleTempData['recipients']);
        }
    }

    Util::jump_to('index.php?r=adm/userselector/show&instance=reportschedule&id='.$idrep);

    $save_schedule_failed = false;

    if (isset($_POST['cancelselector'])) {
        //Util::jump_to($back_url);
        Util::jump_to('index.php?modname=report&op=schedulelist&idrep=' . $idrep);
    } elseif (isset($_POST['okselector'])) {
        $scheduleTempData = $session->get('schedule_tempdata', []);
        $scheduleUpdate = $session->get('schedule_update', 0);
        $entity_selected = $user_select->getSelection($_POST);

        //$_temp = $ref['recipients'];
        $_name = $scheduleTempData['name'];
        $_time = $scheduleTempData['time'];
        $_period = $scheduleTempData['period'] . ',' . $scheduleTempData['period_info'];

        //get current saved report ID from session (check if report is saved, otherwise -> error)

        if ($scheduleUpdate) {
            $sched = report_update_schedulation($scheduleUpdate, $_name, $_period, $_time, $entity_selected);
        } else {
            $id_report = $idrep;
            $sched = report_save_schedulation($id_report, $_name, $_period, $_time, $entity_selected);
        }

        if ($sched !== false) {
            Util::jump_to($end_url);
        } else {
            $save_schedule_failed = true;
        }
    }

    $error_info = '';
    if ($save_schedule_failed) {
        //$page_title .= ''; //...
        //addforminfo
        $error_info = getErrorUi($lang->def('_OPERATION_FAILURE'));
    }

    //draw selector
    $user_select->show_user_selector = true;
    $user_select->show_group_selector = true;
    $user_select->show_orgchart_selector = true;
    $user_select->show_orgchart_simple_selector = false;

    cout(getTitleArea($lang->def('_SCHEDULE')), 'content'); //add beck url
    cout('<div class="std_block">', 'content');

    //$user_select->setPageTitle($page_title);
    $user_select->addFormInfo(
            getBackUi($back_url, $lang->def('_BACK'), 'content') .
            Form::getHidden('next_step', 'next_step', 'sched_setrecipients') .
            Form::getHidden('is_updating', 'is_updating', 1));
    $user_select->loadSelector(Util::str_replace_once('&', '&amp;', $jump_url),
                false,
                true);

    cout('</div>', 'content');
}

//time and period of schedulation
function schedule_set($idrep, $checkperm = 'mod')
{
    if ($checkperm) {
        checkPerm($checkperm);
    }

    $ref = [];
    $lang = Tangerine365Language::createInstance('report', 'framework');
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    //initialize session data for schedulation, if not updating
    $scheduleTempData = $session->get('schedule_tempdata');
    if (empty($scheduleTempData)) {
        $scheduleTempData = [
                'name' => '',
                'period' => 'day',
                'period_info' => '',
                'time' => '',
                'recipients' => [],
            ];
        $session->set('schedule_tempdata', $scheduleTempData);
        $session->save();
    }

    require_once _base_ . '/lib/lib.form.php';

    $jump_url = 'index.php?modname=report&op=report_schedule&idrep=' . $idrep;
    $back_url = 'index.php?modname=report&op=schedulelist&idrep=' . $idrep;

    $body = Form::openForm('report_schedule_time', $jump_url);

    $body .= //'nome filtro:<input type="text" name="filter_name" value="" />';
            Form::getTextfield(
                $lang->def('_SAVE_SCHED_NAME'), //$label_name,
                'sched_name',
                'sched_name',
                '200', array_key_exists('name',$ref) ? $ref['name']: '') .
            Form::getHidden('next_step', 'next_step', 'sched_setrecipients');

    //create selections for crontab specification
    $month_days = [];
    for ($i = 1; $i <= 31; ++$i) {
        $month_days[$i] = $i; //TO DO : format with 2 digits filling with 0
    }

    $year_months = [];
    for ($i = 1; $i <= 12; ++$i) {
        $year_months[$i] = $i; //TO DO : format with 2 digits filling with 0
    }

    $lang_days = Tangerine365Language::createInstance('calendar', 'lms');
    $week_days = [
            '0' => $lang_days->def('_SUNDAY'),
            '1' => $lang_days->def('_MONDAY'),
            '2' => $lang_days->def('_TUESDAY'),
            '3' => $lang_days->def('_WEDNESDAY'),
            '4' => $lang_days->def('_THURSDAY'),
            '5' => $lang_days->def('_FRIDAY'),
            '6' => $lang_days->def('_SATURDAY'),
        ];

    $body .=

            Form::getRadio($lang->def('_REPORT_NOW'), 'cron_radio_4', 'cron_radio', 'now', (array_key_exists('period',$ref) && $ref['period'] == 'now' ? true : false)) .

            '<div class="form_line_l">' .
            Form::getInputRadio('cron_radio_1',
                'cron_radio',
                'day',
                (array_key_exists('period',$ref) && $ref['period'] == 'day' ? true : false),
                '') .
            ' <label class="label_normal" for="cron_radio_1">' . $lang->def('_REPORT_DAILY') . ', ' . $lang->def('_AT_HOUR') . '</label> ' .
            Form::getInputTimeSelectorField('', 'cron_daily_time', 'cron_daily_time', (array_key_exists('period',$ref) && $ref['period'] == 'day') ? $ref['time'] : '00:00', '') .
            '</div>' .

            '<div class="form_line_l">' .
            Form::getInputRadio('cron_radio_2',
                'cron_radio',
                'week',
                (array_key_exists('period',$ref) && $ref['period'] == 'week' ? true : false),
                '') .
            ' <label class="label_normal" for="cron_radio_2">' . $lang->def('_REPORT_WEEKLY') . '</label> ' .
            Form::getInputDropdown('', 'cron_weekly', 'cron_weekly', $week_days, (array_key_exists('period',$ref) && $ref['period'] == 'week' ? $ref['period_info'] : ''), '') .
            ' <label class="label_normal" for="cron_weekly_time">, ' . $lang->def('_AT_HOUR') . '</label> ' .
            Form::getInputTimeSelectorField('', 'cron_weekly_time', 'cron_weekly_time', (array_key_exists('period',$ref) && array_key_exists('time',$ref) && $ref['period'] == 'week') ? $ref['time'] : '00:00', '') .
            '</div>' .

            '<div class="form_line_l">' .
            Form::getInputRadio('cron_radio_3',
                'cron_radio',
                'month',
                (array_key_exists('period',$ref) && $ref['period'] == 'month' ? true : false),
                '') .
            ' <label class="label_normal" for="cron_radio_3">' . $lang->def('_REPORT_MONTHLY') . '</label> ' .
            Form::getInputDropdown('', 'cron_monthly', 'cron_monthly', $month_days, (array_key_exists('period',$ref) && $ref['period'] == 'month' ? $ref['period_info'] : ''), '') .
            ' <label class="label_normal" for="cron_monthly_time">, ' . $lang->def('_AT_HOUR') . '</label> ' .
            Form::getInputTimeSelectorField('', 'cron_monthly_time', 'cron_monthly_time', array_key_exists('period',$ref) && $ref['period'] == 'month' && array_key_exists('time',$ref) ? $ref['time'] : '00:00', '') .
            '</div>' .

            Form::getHidden('idrep', 'idrep', $idrep);

    require_once __DIR__ . '/report_columns_design.php';   // for report_design_text(): the text of the language, or the English given here when it has none
    $ackText = report_design_text($lang, '_SCHEDULE_ACK', 'I understand that the people I choose will receive this report with everything it contains as I see it, and will see who created it.');
    $ackNeeded = report_design_text($lang, '_SCHEDULE_ACK_NEEDED', 'Tick "I understand" to go on.');
    $body .= '<div class="sch-ack" id="sch-ack"><label class="sch-ack-label"><input type="checkbox" name="schedule_ack" id="schedule_ack" value="1"> <span>' . htmlspecialchars($ackText, ENT_QUOTES, 'UTF-8') . '</span></label>'
        . '<p class="sch-ack-error" id="sch-ack-error" role="alert"' . (isset($_GET['ack']) ? '' : ' hidden') . '>' . htmlspecialchars($ackNeeded, ENT_QUOTES, 'UTF-8') . '</p></div>'
        . '<script>(function(){var c=document.getElementById("schedule_ack"),e=document.getElementById("sch-ack-error");if(!c){return;}c.form.addEventListener("submit",function(ev){var s=ev.submitter;if(s&&s.name==="schedule_confirm"&&!c.checked){ev.preventDefault();e.hidden=false;c.focus();}});c.addEventListener("change",function(){if(c.checked){e.hidden=true;}});})();</script>';

    $body .=
            Form::openButtonSpace() .

            Form::getButton('', 'schedule_confirm', $lang->def('_NEXT')) .
            Form::getButton('', 'schedule_undo', $lang->def('_UNDO')) .

            form::closeButtonSpace();

    $body .= Form::closeForm();

    //output content
    cout(getTitleArea($lang->def('_SCHEDULE')));
    cout('<div class="std_block rpt-page sch-page">');

    cout($body);

    cout('</div>'); //close std_block div
}

function modify_schedulation()
{
    checkPerm('mod');
    //preload schedulation data in session
    require_once _lms_ . '/lib/lib.report.php';
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

    if ($id_sched = Tangerine365\lib\Get::req('id_sched', DOTY_INT, false)) {
        $qry = 'SELECT * FROM ' . $GLOBALS['prefix_lms'] . "_report_schedule WHERE id_report_schedule=$id_sched";
        $row = sql_fetch_assoc(sql_query($qry));

        $recipients = [];
        $qry = 'SELECT * FROM ' . $GLOBALS['prefix_lms'] . "_report_schedule_recipient WHERE id_report_schedule=$id_sched";
        $recs = sql_query($qry);
        while ($trow = sql_fetch_assoc($recs)) {
            $recipients[] = $trow['id_user'];
        }

        $period = explode(',', $row['period']);
        $session->set('schedule_update', $id_sched);
        $session->set('schedule_tempdata', [
            'name' => $row['name'],
            'period' => $period[0],
            'period_info' => $period[1],
            'time' => '',
            'recipients' => $recipients,
        ]);

        $rid = $row['id_report_filter'];
        $session->set('report_saved', true);
        $session->set('report_saved_data', ['id' => $rid, 'name' => getReportNameById($rid)]);
        $session->save();

        schedule_report();
    } else {
        Util::jump_to('index.php?modname=report&op=schedulelist'); //if error jump to start page
    }
}

function schedule_report()
{
    $idrep = Tangerine365\lib\Get::req('idrep', DOTY_INT, false);
    $step = Tangerine365\lib\Get::req('next_step', DOTY_STRING, '');
    checkReport($idrep);
    if ($step == 'sched_setrecipients') {
        schedule_recipients($idrep);
    } else {
        schedule_set($idrep, null);
    }
}

define('_SCHED_KEY_NAME', 'name');
define('_SCHED_KEY_CREATOR', 'creator');
define('_SCHED_KEY_CREATION', 'creation');
define('_SCHED_KEY_REPORT', 'report');
define('_SCHED_KEY_PERIOD', 'period');
define('_SCHED_KEY_NUMUSER', 'numuser');
define('_SCHED_KEY_ENABLED', 'enabled');
define('_SCHED_KEY_MOD', '_modify');
define('_SCHED_KEY_REM', '_remove');

function get_period_text($period, $time)
{
    $output = '';

    $lang = Tangerine365Language::createInstance('report', 'framework');
    $texts = [
        'day' => $lang->def('_REPORT_DAILY'),
        'now' => $lang->def('_REPORT_NOW'),
        'week' => $lang->def('_SCHED_TEXT_WEEK'),
        'month' => $lang->def('_REPORT_MONTHLY'),
    ];

    $lang_days = Tangerine365Language::createInstance('calendar', 'lms');
    $week_days = [
        '0' => $lang_days->def('_SUNDAY'),
        '1' => $lang_days->def('_MONDAY'),
        '2' => $lang_days->def('_TUESDAY'),
        '3' => $lang_days->def('_WEDNESDAY'),
        '4' => $lang_days->def('_THURSDAY'),
        '5' => $lang_days->def('_FRIDAY'),
        '6' => $lang_days->def('_SATURDAY'),
    ];

    $parts = explode(',', $period);

    $output .= $texts[$parts[0]];

    if ($parts[0] == 'week') {
        $output .= ' ' . strtolower($week_days[$parts[1]]) . ', ' . $lang->def('_AT_HOUR') . ' ' . $time;
    }
    if ($parts[0] == 'month') {
        $output .= ' ' . $parts[1] . ', ' . $lang->def('_AT_HOUR') . ' ' . $time;
    }
    if ($parts[0] == 'day') {
        $output .= ', ' . $lang->def('_AT_HOUR') . ' ' . $time;
    }

    return $output;
}

//create box for operations on schedulations
function get_schedulations_table($idrep = false)
{
    checkPerm('view');
    $can_mod = checkPerm('mod', true);

    require_once _base_ . '/lib/lib.table.php';
    Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/widget/dialog/dialog.js', true, true);
    YuiLib::load('selector');

    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();;
    $level = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());

    $admin_cond = '';
    switch ($level) {
        case ADMIN_GROUP_GODADMIN:;
        // no break
        case ADMIN_GROUP_ADMIN: break;
        case ADMIN_GROUP_USER:;
        // no break
        default: $admin_cond .= ' AND schedule.id_creator=' . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(); break;
    }
    $groupByColumns = \Tangerine365\lib\Helpers\MssqlHelper::getTableColumnList( $GLOBALS['prefix_lms'] . '_report_schedule','schedule',['idCourse']);
    $query = 'SELECT schedule.*, sched_user.userid as report_owner, report_filter.filter_name as report_name, ' .
        'COUNT(recipients.id_user) as num_users FROM ' .
        $GLOBALS['prefix_lms'] . '_report_schedule as schedule, ' .
        $GLOBALS['prefix_lms'] . '_report_filter as report_filter, ' . $GLOBALS['prefix_fw'] . '_user as sched_user, ' .
        $GLOBALS['prefix_lms'] . '_report_schedule_recipient as recipients ' .
        'WHERE schedule.id_report_filter=report_filter.id_filter AND sched_user.idst=schedule.id_creator ' .
        'AND recipients.id_report_schedule=schedule.id_report_schedule ' . $admin_cond . ' ' .
        ($idrep ? "AND schedule.id_report_filter=$idrep " : '') .
        'GROUP BY schedule.id_report_schedule, sched_user.userid, report_filter.filter_name'. (!empty($groupByColumns) ? ", ".$groupByColumns : '');

    $lang = Tangerine365Language::createInstance('report', 'framework');
    $output = '';

    $tb = new Table(Tangerine365\lib\Get::sett('visu_course'));
    $tb->initNavBar('ini', 'button');
    $col_type = ['align_center', 'align_center', 'align_center', 'align_center', 'align_center', 'align_center']; //,'image','image');
    $col_content = [
        $lang->def('_NAME'),
        $lang->def('_TAB_REP_CREATOR'),
        $lang->def('_CREATION_DATE'),
        $lang->def('_SEND'),
        $lang->def('_RECIPIENTS'),
        $lang->def('_ACTIVE'), /*,
        '<img src="'.getPathImage().'standard/edit.png" alt="'.$lang->def('_ALT_SCHED_MOD', 'standard').'" title="'.$lang->def('_MOD').'" />',
        '<img src="'.getPathImage().'standard/delete.png" alt="'.$lang->def('_ALT_SCHED_DEL', 'standard').'" title="'.$lang->def('_DEL').'" />'*/
    ];

    if ($can_mod) {
        $col_type[] = 'image';
        $col_type[] = 'image';
        $col_content[] = '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD', 'standard') . '" title="' . $lang->def('_MOD') . '" />';
        $col_content[] = '<img src="' . getPathImage() . 'standard/delete.png" alt="' . $lang->def('_DEL', 'standard') . '" title="' . $lang->def('_DEL') . '" />';
    }

    $tb->setColsStyle($col_type);
    $tb->addHead($col_content);

    $res = sql_query($query);
    if ($res) {
        while ($row = sql_fetch_assoc($res)) {
            $id = $row['id_report_schedule'];
            $recipients_link = 'ajax.adm_server.php?mn=report&amp;plf=lms&amp;op=show_recipients_window&amp;idsched=' . $id;

            $mod_link =
                '<a href="index.php?modname=report&amp;op=sched_mod&amp;id_sched=' . $id . '&amp;idrep=' . $idrep . '" ' .
                ' title="' . $lang->def('_MOD') . '">' .
                '<img src="' . getPathImage() . 'standard/edit.png" alt="' . $lang->def('_MOD') . '" />' .
                '</a>';
            $rem_link =
                '<a href="index.php?modname=report&amp;op=schedulelist&amp;idrep=' . $idrep . '&amp;action=sched_rem&amp;id_sched=' . $id . '" ' .
                ' title="' . $lang->def('_DEL') . '">' .
                '<img src="' . getPathImage() . 'standard/delete.png" alt="' . $lang->def('_DEL') . '" />' .
                '</a>';
            $enabled =
                /*'<input type="checkbox" value="'.$id.'" '.
                ($row['enabled']==1 ? 'checked="checked "' : '').
                'onchange="enable_schedulation(this);" />';*/
                '<image class="handover" src="' . getPathImage('lms') . 'standard/' .
                ($row['enabled'] == 1 ? 'publish.png' : 'unpublish.png') . '" ' .
                'onclick="enable_schedulation(this, ' . $row['id_report_schedule'] . ');" />' .
                '<input type="hidden" id="enable_value_' . $row['id_report_schedule'] . '" ' .
                'value="' . ($row['enabled'] == 1 ? '0' : '1') . '" />';
            $num_users = '<a href="' . $recipients_link . '" title="' . $lang->def('_RECIPIENTS') . '" ' .
                'class="" id="show_recipients_' . $id . '">' .
                $row['num_users'] . '</a>';
            $tb_content = [
                _SCHED_KEY_NAME => $row['name'],
                _SCHED_KEY_CREATOR => $acl_man->relativeId($row['report_owner']),
                _SCHED_KEY_CREATION => Format::date($row['creation_date']),
                _SCHED_KEY_PERIOD => get_period_text($row['period'], $row['time']),
                _SCHED_KEY_NUMUSER => $num_users,
                _SCHED_KEY_ENABLED => $enabled,
            ];

            if ($can_mod) {
                $tb_content[_SCHED_KEY_MOD] = $mod_link;
                $tb_content[_SCHED_KEY_REM] = $rem_link;
            }

            $tb->addBody($tb_content);
        }
    }

    $tb->addActionAdd('
		<a href="index.php?modname=report&amp;op=report_schedule&amp;idrep=' . $idrep . '">' .
    '<img src="' . getPathImage() . 'standard/add.png" ' .
        'title="' . $lang->def('_ADD') . '" /> ' .
    $lang->def('_ADD') . '</a>');

    $output .= $tb->getTable();

    $output .= '<script type="text/javascript">
		YAHOO.util.Event.onDOMReady(function() {
			var links = YAHOO.util.Selector.query("a[id^=show_recipients_]");
			YAHOO.util.Event.addListener(links, "click", function(e) {
				CreateDialog("show_recipients_dialog", {
					width: "600px",
					modal: true,
					close: true,
					visible: false,
					fixedcenter: false,
					constraintoviewport: false,
					draggable: true,
					hideaftersubmit: true,
					isDynamic: true,
					confirmOnly: true,
					ajaxUrl: this.href
				}).call(this, e);
			});
		});
	</script>';

    return $output;
}
