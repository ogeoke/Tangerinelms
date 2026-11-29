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

if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
    accessDenied();
}

require_once \Tangerine365\lib\Tangerine365::inc(_lib_ . '/formatable/include.php');

function outPageView($link)
{
    $lang = Tangerine365Language::createInstance('statistic', 'lms');
    $for = importVar('for', false, 'week');
    $times = ['day', 'week', 'month', 'year'];
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');
    $labels = [];
    $series = [];

    $dateend = date('Y-m-d H:i:s');
    $walk = [];
    $chartData = [];
    switch ($for) {
        case 'day':
            $dateinit = date('Y-m-d H:i:s', time() - 24 * 3600);
            $start_num = substr($dateinit, 11, 2);
            $colums = 24;
            $select = getQuery("ModuleStatistics", "dayCase")['select'];
            $group_by = getQuery("ModuleStatistics", "dayCase")['group_by'];

            for ($i = 1; $i <= $colums; ++$i) {
                $c = (($i + $start_num) % $colums);
                $chartData[$c] = [
                    'x_axis' => $c,
                    'y_axis' => 0,
                ];
            }
            break;
        case 'week':
            $dateinit = date('Y-m-d H:i:s', time() - 7 * 24 * 3600);
            $start_num = date('w', time() - 7 * 24 * 3600);
            $colums = 7;
            $select = getQuery("ModuleStatistics", "weekCase")['select'];
            $group_by = getQuery("ModuleStatistics", "weekCase")['group_by'];
            for ($i = 1; $i <= $colums; ++$i) {
                $c = (($start_num + $i) % $colums) + 1;
                $walk_name[] = $lang->def('_WEEK_DAY_' . $c . '_SHORT');
                $chartData[$c] = [
                    'x_axis' => $lang->def('_WEEK_DAY_' . ($c - 1) . '_SHORT'),
                    'y_axis' => 0,
                ];
            }
            break;
        case 'month':
            $dateinit = date('Y-m-d H:i:s', time() - 30 * 24 * 3600); // was "echo $dateinit = …": printed the raw date on the page
            $y = date('Y', time() - 30 * 24 * 3600);
            $m = date('m', time() - 30 * 24 * 3600);
            $start_num = substr($dateinit, 8, 2) - 1;
            $colums = 31;
            $limit = cal_days_in_month(CAL_GREGORIAN, ($m), $y);
            $select = ' DAY(timeof) AS from_time ';
            $group_by = ' DAY(timeof) ';
            for ($i = 1; $i <= $colums; ++$i) {
                $c = (($start_num + $i) % $limit);
                if ($c == 0) {
                    $c = $limit;
                }
                $walk[] = $c;
                $chartData[$c] = [
                    'x_axis' => $c,
                    'y_axis' => 0,
                ];
            }
            break;
        case 'year':
            $dateinit = date('Y-m-d H:i:s', time() - 365 * 24 * 3600);
            $start_num = substr($dateinit, 5, 2);
            $colums = 12;
            $select = ' MONTH(timeof) AS from_time ';
            $group_by = ' MONTH(timeof) ';
            for ($i = 1; $i <= $colums; ++$i) {
                $c = (($start_num + $i) % $colums);
                if ($c == 0) {
                    $c = $colums;
                }
                $walk[] = $c;
                $chartData[$c] = [
                    'x_axis' => Lang::t('_MONTH_' . ($c < 10 ? '0' : '') . $c, 'standard'),
                    'y_axis' => 0,
                ];
            }
            break;
        default:
            break;
    }

    $view_all_perm = checkPerm('view_all', true);
    $course_man = new Man_Course();
    $course_user = Man_Course::getIdUserOfLevel($idCourse);

    //apply sub admin filters, if needed
    if (!$view_all_perm && \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() == '/framework/level/admin') {
        //filter users
        require_once _base_ . '/lib/lib.preference.php';
        $ctrlManager = new ControllerPreference();
        $ctrl_users = $ctrlManager->getUsers(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
        $course_user = array_intersect($course_user, $ctrl_users);
    }

    $query_stat = 'SELECT' . $select . ", COUNT(*) as count
	FROM %lms_trackingeneral
	WHERE idCourse='" . $idCourse . "'";
    if (!$view_all_perm && \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() == '/framework/level/admin') {
        $query_stat .= ' AND idUser IN (' . implode(',', $course_user) . ') ';
    }
    if ($_REQUEST['op'] == 'userdetails' && isset($_REQUEST['id'])) {
        $query_stat .= ' AND idUser = ' . (int)$_REQUEST['id'];
    }
    $query_stat .= " AND timeof >= '" . $dateinit . "' AND timeof <= '" . $dateend . "'
	GROUP BY " . $group_by . "
	ORDER BY from_time";
    $max = 0;
    $re_stat = sql_query($query_stat);

    foreach ($re_stat as $row) {
        $number = $row['count'];
        if ($number > $max) {
            $max = $number;
        }

        $chartData[$row['from_time']]['y_axis'] = $number;
    }
    if (useNewUi()) {
        ogUsageChart($link, $for, $times, $chartData, $lang);

        return;
    }
    Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/addons/jquery/chartist/chartist.min.js', true, true);
    Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/addons/jquery/chartist-plugin-pointlabels/chartist-plugin-pointlabels.min.js', true, true);
    Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/addons/jquery/chartist/chartist.min.css', true, true);

    foreach ($chartData as $row) {
        $labels[] = $row['x_axis'];
        $series[] = $row['y_axis'];
    }

    $totalViews = (int) array_sum($series);
    $viewsLabel = $totalViews . ' ' . ($totalViews === 1 ? 'page view' : 'page views');

    $toggle = '<div class="cs-toggle" role="group" aria-label="Period">';
    foreach ((array) $times as $value) {
        if ($for == $value) {
            $toggle .= '<span class="is-active" aria-current="true">' . $lang->def('_FOR_' . $value) . '</span>';
        } else {
            $toggle .= '<a href="' . $link . '&amp;for=' . $value . '" title="' . $lang->def('_FOR_TITLE_' . $value) . '">' . $lang->def('_FOR_' . $value) . '</a>';
        }
    }
    $toggle .= '</div>';

    cout('<div class="cs-card cs-views">'
        . '<div class="cs-card-head"><div><h2 class="cs-card-title">Page views</h2><p class="cs-card-sub">' . $viewsLabel . '</p></div>' . $toggle . '</div>'
        . '<div class="cs-chart"><canvas id="statistic_chart"></canvas></div>'
        . '</div>', 'content');

    $dataset = [
        'label' => $lang->def('_PAGE_VIEW'),
        'data' => $series,
        'borderWidth' => 1,
        'backgroundColor' => [],
        'borderColor' => [],
        'pointHoverRadius' => 5,
        'hoverBackgroundColor' => [],
        'borderRadius' => 4,
        'maxBarThickness' => 64,
    ];

    $chartString = '<script type="text/javascript">$(document).ready(function () {';
    $chartString .= '
    var dataset = ' . \Tangerine365\lib\Serializer\Tangerine365Serializer::getInstance()->encode($dataset, 'json') . ";
    var backgroundColor = getComputedStyle(document.documentElement).getPropertyValue('--color-primary');
    var borderColor = getComputedStyle(document.documentElement).getPropertyValue('--color-primary');

        dataset.data.forEach(function(number) {
           dataset.backgroundColor.push(backgroundColor);
           dataset.borderColor.push(borderColor);
           dataset.hoverBackgroundColor.push(borderColor);
});

    const statsChart = new window.frontend.modules.Chart($(\"#statistic_chart\"), {
    type: 'bar',
    data: {
        labels: " . \Tangerine365\lib\Serializer\Tangerine365Serializer::getInstance()->encode($labels, 'json') . ',
        datasets: [ dataset ]
    },
    options: {
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            x: { grid: { color: "#e5e7eb" } },
            y: {
                beginAtZero: true,
                ticks: { precision: 0 },
                grid: { color: "#e5e7eb" }
            }
        }
    }
});';

    $chartString .= '});</script>';
    cout($chartString, 'content');
}

function statistic()
{
    checkPerm('view');

    require_once _base_ . '/lib/lib.table.php';
    require_once _lms_ . '/lib/lib.course.php';
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');

    $view_all_perm = checkPerm('view_all', true);

    $lang = Tangerine365Language::createInstance('statistic', 'lms');
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    $course_man = new Man_Course();
    $course_user = Man_Course::getIdUserOfLevel($idCourse);

    //apply sub admin filters, if needed
    if (!$view_all_perm && \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() == '/framework/level/admin') {
        //filter users
        require_once _base_ . '/lib/lib.preference.php';
        $ctrlManager = new ControllerPreference();
        $ctrl_users = $ctrlManager->getUsers(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
        $course_user = array_intersect($course_user, $ctrl_users);
    }

    $users_list = $acl_man->getUsers($course_user);
    if (useNewUi()) {
        ogUsageStatsPage($users_list, $lang, $acl_man);

        return;
    }
    $GLOBALS['page']->add(
        '<div class="cs-page">'
        . '<div class="cs-head"><div class="cs-head-text">'
        . '<h1 class="cs-heading">' . Lang::t('_STAT', 'menu_course') . '</h1>'
        . '<p class="cs-subtitle">Review course page views and user activity.</p></div>'
        . '<a class="cs-btn cs-btn-outline" href="index.php?r=coursestats/exportUsageStatistics" title="' . Lang::t('_EXPORT_CSV', 'report') . '">'
        . '<i data-lucide="file-spreadsheet"></i><span>' . Lang::t('_EXPORT_CSV', 'report') . '</span></a>'
        . '</div>', 'content'
    );

    if (Tangerine365\lib\Get::sett('tracking') == 'on') {
        outPageView('index.php?modname=statistic&amp;op=statistic');
    }
    $tb = new Table(0, $lang->def('_USERS_LIST_CAPTION'), $lang->def('_USERS_LIST_SUMMARY'));

    $type_h = ['', '', ''];
    $cont_h = [
        $lang->def('_USERNAME'),
        $lang->def('_LASTNAME'),
        $lang->def('_FIRSTNAME'),
    ];
    $tb->setColsStyle($type_h);
    $tb->addHead($cont_h);
    foreach ($users_list as $user_info ) {
        $cont = [
            '<a href="index.php?modname=statistic&amp;op=userdetails&amp;id=' . $user_info[ACL_INFO_IDST] . '" '
            . 'title="' . $lang->def('_DETAILS') . ' : ' . $acl_man->relativeId($user_info[ACL_INFO_USERID]) . '">'
            . $acl_man->relativeId($user_info[ACL_INFO_USERID]) . '</a>',
            $user_info[ACL_INFO_LASTNAME],
            $user_info[ACL_INFO_FIRSTNAME],
        ];
        $tb->addBody($cont);
    }

    $GLOBALS['page']->add(getTable($tb, '_USERS_LIST_CAPTION', 'stats_users_list', 'Search name or username', 'users') . '</div>', 'content');
}

function getTable($tb, $title = null, $id = '', $searchPlaceholder = 'Search', $unit = 'entries')
{
    $table_head = '';
    foreach ($tb->table_head as $row) {
        $table_head .= '<tr>';
        foreach ($row->cells as $cell) {
            $table_head .= '<th>' . $cell->abbr . '</th>';
        }
        $table_head .= '</tr>';
    }

    $table_body = '';
    foreach ($tb->table_body as $row) {
        $table_body .= '<tr>';
        foreach ($row->cells as $cell) {
            $table_body .= '<td>' . $cell->label . '</td>';
        }
        $table_body .= '</tr>';
    }

    $jsPlaceholder = json_encode($searchPlaceholder);
    $jsUnit = json_encode($unit);

    return '<div class="cs-card cs-table-card">'
        . '<div class="cs-card-head"><h2 class="cs-card-title">' . ($title !== null ? Lang::t($title, 'statistic') : '') . '</h2><div class="cs-search-slot"></div></div>'
        . '<div class="cs-table-wrap">
        <table class="table table-striped table-bordered display cs-table" style="width:100%" id="' . $id . '">
          <thead>' .
        $table_head
        . '</thead>
          <tbody>' .
        $table_body
        . '</tbody>
        </table></div></div>'

        . '<script>
        $(function() {
          var tableId = "#' . $id . '";

          $(tableId).FormaTable({
            processing: true,
            serverSide: false,
            pagingType: "full_numbers",
            order: [[ 0, "asc" ]],
          });

          var api = $(tableId).DataTable();
          var card = $(tableId).closest(".cs-card");
          var filter = $("#' . $id . '_filter");
          filter.find("input").attr("placeholder", ' . $jsPlaceholder . ').attr("aria-label", ' . $jsPlaceholder . ');
          card.find(".cs-search-slot").append(filter);
          var unit = ' . $jsUnit . ';
          function updateInfo() {
            var i = api.page.info();
            $("#' . $id . '_info").text(i.recordsDisplay === 0 ? "No " + unit : "Showing " + (i.start + 1) + "-" + i.end + " of " + i.recordsDisplay + " " + unit);
          }
          $(tableId).on("draw.dt", updateInfo);
          updateInfo();
        });
        </script>';
}

function userdetails()
{
    checkPerm('view');
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');
    require_once _base_ . '/lib/lib.table.php';

    $idst_user = importVar('id', true, 0);
    $ord = importVar('ord');
    $inv = importVar('inv', true, 0);
    $link = 'index.php?modname=statistic&amp;op=userdetails&amp;id=' . $idst_user . '';

    $lang = Tangerine365Language::createInstance('statistic', 'lms');
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    $user_info = &$acl_man->getUser($idst_user, false);

    $page_title = [
        'index.php?modname=statistic&amp;op=statistic' => $lang->def('_STATISTICS'),
        ($user_info[ACL_INFO_LASTNAME] . $user_info[ACL_INFO_FIRSTNAME]
            ? $user_info[ACL_INFO_LASTNAME] . ' ' . $user_info[ACL_INFO_FIRSTNAME]
            : $acl_man->relativeId($user_info[ACL_INFO_USERID])),
    ];

    // Find modulename -> name int his course
    require_once _lms_ . '/lib/lib.course.php';
    $course_man = new Man_Course();
    $mods_names = &$course_man->getModulesName($idCourse);

    // find total time in the course
    $query_time = "
	SELECT SUM(" . sql_gettime_difference('enterTime', 'lastTime') . ")
	FROM %lms_tracksession
	WHERE idCourse = '" . (int) $idCourse ."' AND idUser = '" . $idst_user . "'";
    list($tot_time) = sql_fetch_row(sql_query($query_time));

    $query_track = "
	SELECT idEnter, enterTime, lastTime, " . sql_gettime_difference('enterTime', 'lastTime') . " AS howm,
		numOp, lastFunction, lastOp, session_id
	FROM %lms_tracksession
	WHERE idCourse = '" . (int) $idCourse . "' AND idUser = '" . $idst_user . "'
	ORDER BY ";

    $img_down = '<img src="' . getPathImage() . 'standard/ord_asc.png" alt="' . $lang->def('_ORD_ASC_TITLE') . '" '
        . 'title="' . $lang->def('_ORD_ASC_TITLE') . '" />';
    $img_up = '<img src="' . getPathImage() . 'standard/ord_desc.png" alt="' . $lang->def('_ORD_DESC_ALT') . '" '
        . 'title="' . $lang->def('_ORD_DESC_TITLE') . '" />';
    $image_hm = $image_nop = $image_sst = '';
    switch ($ord) {
        case 'hm':
            $query_track .= ' howm ' . ($inv ? '  ' : ' DESC ');
            $order_for = $lang->def('_HOW_MUCH_TIME');
            $image_hm = ($inv ? $img_down : $img_up);
            break;
        case 'nop':
            $query_track .= ' numOp ' . ($inv ? '  ' : 'DESC');
            $order_for = $lang->def('_NUMBER_OF_OP');
            $image_nop = ($inv ? $img_down : $img_up);
            break;
        default:
            $query_track .= ' enterTime ' . ($inv ? ' DESC ' : '');
            $order_for = $lang->def('_SESSION_STARTED');
            $image_sst = ($inv ? $img_down : $img_up);
            break;
    }
    //$query_track .= " LIMIT " . $ini . ", " . Tangerine365\lib\Get::sett('visuItem');
    $re_tracks = sql_query($query_track);
    $og = useNewUi();
    if ($og) {
        $og_name = strip_tags((string) end($page_title));
        $GLOBALS['page']->add(getContentHeader('Usage details', [], 'Sessions of ' . $og_name . ' in this course.',
                [['label' => 'Usage stats', 'class' => 'btn btn-default', 'url' => 'index.php?modname=statistic&amp;op=statistic', 'icon' => '<i data-lucide="arrow-left" aria-hidden="true"></i>']])
            . '<div class="std_block og-cstats">', 'content');
        $og_sessions = 0;
        $og_ops = 0;
        $og_last = null;
    } else {
        $GLOBALS['page']->add(
            getTitleArea($page_title, 'statistic')
            . getBackUi('index.php?modname=statistic&amp;op=statistic', $lang->def('_BACK')), 'content');
    }

    $tb = new Table(0, $lang->def('_USERS_LIST_DETAILS_CAPTION'), $lang->def('_USERS_LIST_DETAILS_SUMMARY'));

    $type_h = ['', '', 'align_center', 'align_center', ''];
    $cont_h = [
        '<a href="' . $link . '&amp;ord=sst&amp;inv=' . ($ord == 'sst' && $inv ? '0' : '1') . '" title="' . $lang->def('_ORD_FOR_SST') . '">'
        . $image_sst . ' ' . $lang->def('_SESSION_STARTED') . '</a>',
        $lang->def('_LAST_ACTION_AT'),
        '<a href="' . $link . '&amp;ord=hm&amp;inv=' . ($ord == 'hm' && $inv ? '0' : '1') . '" title="' . $lang->def('_ORD_FOR_HM') . '">'
        . $image_hm . ' ' . $lang->def('_HOW_MUCH_TIME') . '</a>',
        '<a href="' . $link . '&amp;ord=nop&amp;inv=' . ($ord == 'nop' && $inv ? '0' : '1') . '" title="' . $lang->def('_ORD_FOR_NOP') . '">'
        . $image_nop . ' ' . $lang->def('_NUMBER_OF_OP') . '</a>',
        $lang->def('_LAST_OP'),
    ];
    if (Tangerine365\lib\Get::sett('tracking') == 'on') {
        $cont_h[] = '<img src="' . getPathImage() . 'standard/view.png" title="' . $lang->def('_VIEW_SESSION_DETAILS') . '" '
            . 'alt="' . $lang->def('_VIEW_SESSION_DETAILS_ALT') . '" />';
        $type_h[] = 'image';
        if (!$og) { // 1Gov: the chart comes after the summary tiles (below)
            outPageView($link);
        }
    }
    $tb->setColsStyle($type_h);
    $tb->addHead($cont_h);
    $type_h[2] = 'align_right';
    $tb->setColsStyle($type_h);
    $total_sec = 0;
    $chartData = [];
    while (list($id_enter, $session_start_at, $last_action_at, $how, $num_op, $last_module, $last_op, $session_id) = sql_fetch_row($re_tracks)) {
        $hours = (int) ($how / 3600);
        $minutes = (int) (($how % 3600) / 60);
        $seconds = (int) ($how % 60);
        if ($minutes < 10) {
            $minutes = '0' . $minutes;
        }
        if ($seconds < 10) {
            $seconds = '0' . $seconds;
        }

        $readable = $hours . 'h ' . $minutes . 'm ' . $seconds . 's ';
        $start = Format::date($session_start_at,false, true);
        if ($og) {
            ++$og_sessions;
            $og_ops += (int) $num_op;
            $og_last = ($og_last === null || $last_action_at > $og_last) ? $last_action_at : $og_last;
        }
        $cont = $og ? [
            ogSortableDate($session_start_at, $start),
            ogSortableDate($last_action_at, Format::date($last_action_at, false, true)),
            $readable,
            (int) $num_op,
            ogActionLabel($last_module, $last_op, (array) $mods_names),
        ] : [
            $start,
            Format::date($last_action_at, false, true),
            $readable,
            $num_op,
            '<span class="text_bold">' . (isset($mods_names[$last_module]) ? $mods_names[$last_module] : $last_module) . '</span> [' . $last_op . ']',
        ];
        if (Tangerine365\lib\Get::sett('tracking') == 'on') {
            $cont[] = '<a href="index.php?modname=statistic&amp;op=sessiondetails&amp;id=' . $idst_user . '&amp;id_enter=' . $id_enter
                . '&amp;sid=' . $session_id . '" '
                . 'title="' . $lang->def('_VIEW_SESSION_DETAILS') . ' : ' . $start . '">'
                . '<img src="' . getPathImage() . 'standard/view.png" alt="' . $lang->def('_VIEW_SESSION_DETAILS_ALT') . ' : ' . $start . '" /></a>';
        }
        $tb->addBody($cont);
    }

    $hours = (int) ($tot_time / 3600);
    $minutes = (int) (($tot_time % 3600) / 60);
    $seconds = (int) ($tot_time % 60);
    if ($minutes < 10) {
        $minutes = '0' . $minutes;
    }
    if ($seconds < 10) {
        $seconds = '0' . $seconds;
    }

    if ($og) {
        cout('<ul class="og-cstats__tiles">'
            . '<li class="og-cstats__tile"><span class="og-cstats__tile-value">' . $hours . 'h ' . $minutes . 'm</span><span class="og-cstats__tile-label">' . $lang->def('_USER_TOTAL_TIME') . '</span></li>'
            . '<li class="og-cstats__tile"><span class="og-cstats__tile-value">' . $og_sessions . '</span><span class="og-cstats__tile-label">Sessions</span></li>'
            . '<li class="og-cstats__tile"><span class="og-cstats__tile-value">' . $og_ops . '</span><span class="og-cstats__tile-label">' . $lang->def('_NUMBER_OF_OP') . '</span></li>'
            . '<li class="og-cstats__tile"><span class="og-cstats__tile-value og-cstats__tile-value--sm">' . ($og_last ? Format::date($og_last, false, true) : '&mdash;') . '</span><span class="og-cstats__tile-label">' . $lang->def('_LAST_ACTION_AT') . '</span></li>'
            . '</ul>', 'content');
        if (Tangerine365\lib\Get::sett('tracking') == 'on') {
            outPageView($link); // the same chart, filtered to this learner (op=userdetails&id=)
        }
        cout('<section class="og-panel og-cstats__panel"><header class="og-panel__head"><div><h2 class="og-panel__title">Sessions</h2>'
            . '<p class="og-panel__sub">Each time this learner entered the course; open one for its page-by-page detail.</p></div></header>'
            . ($og_sessions > 0
                ? getTable($tb, null, 'stats_user_details')
                : '<div class="og-empty"><span class="og-empty__icon"><i data-lucide="calendar-x" aria-hidden="true"></i></span><p class="og-empty__title">No sessions recorded</p><p class="og-empty__text">This learner has not entered the course yet.</p></div>')
            . '</section></div>', 'content');

        return;
    }
    cout(
        '<div>'
        . '<span class="text_bold">' . $lang->def('_USER_TOTAL_TIME') . ' : </span>' . $hours . 'h ' . $minutes . 'm ' . $seconds . 's '
        . getTable($tb, '_USERS_LIST_DETAILS_CAPTION', 'stats_user_details', 'Search sessions', 'sessions')
        . getBackUi('index.php?modname=statistic&amp;op=statistic', $lang->def('_BACK'))
        . '</div>', 'content');
}

function sessiondetails()
{
    checkPerm('view');
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $idCourse = $session->get('idCourse');
    require_once _base_ . '/lib/lib.table.php';

    $idst_user = importVar('id', true, 0);
    $id_enter = importVar('id_enter', true, 0);
    $p_ini = importVar('p_ini');
    $link = 'index.php?modname=statistic&amp;op=sessiondetails&amp;id=' . $idst_user . '&amp;id_enter=' . $id_enter;

    $nav_bar = new NavBar('ini', Tangerine365\lib\Get::sett('visuItem'), 0, 'link');
    $nav_bar->setLink($link . '&amp;p_ini=' . $p_ini);
    $ini = $nav_bar->getSelectedElement();

    $lang = Tangerine365Language::createInstance('statistic', 'lms');
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    $user_info = &$acl_man->getUser($idst_user, false);

    // the pages of one session: tracked with its idEnter, or (older rows) with idEnter 0 and the same PHP session id.
    // - the count uses the same condition, so the pager matches the list (it used to leave out the session-id rows)
    // - the session id from the URL is escaped (it went into the query as typed)
    // - an empty session id matches nothing: it used to attach every untracked row of the learner to the session
    $sid = (string) importVar('sid');
    $where_track = "g.idCourse = '" . (int) $idCourse . "' AND g.idUser = '" . (int) $idst_user . "' AND "
        . ($sid !== ''
            ? " ( g.idEnter = '" . (int) $id_enter . "' OR (  g.idEnter = 0 AND g.session_id = '" . sql_escape_string($sid) . "' ) ) "
            : " g.idEnter = '" . (int) $id_enter . "' ");
    $query_track = "
	SELECT g.".sql_format_column('function').", g.type, g.timeof, UNIX_TIMESTAMP(g.timeof) AS unix_time
	FROM %lms_trackingeneral AS g
	WHERE " . $where_track
        . " ORDER BY g.timeof
	LIMIT " . $ini . ", " . Tangerine365\lib\Get::sett("visuItem");
    $re_tracks = sql_query($query_track);

    $query_tot_track = "
	SELECT COUNT(*)
	FROM %lms_trackingeneral AS g
	WHERE " . $where_track;
    list($tot_elem) = sql_fetch_row(sql_query($query_tot_track));
    $nav_bar->setElementTotal($tot_elem);

    // Find modulename -> name int his course
    require_once _lms_ . '/lib/lib.course.php';
    $course_man = new Man_Course();
    $mods_names = &$course_man->getModulesName($idCourse);

    $page_title = [
        'index.php?modname=statistic&amp;op=statistic' => $lang->def('_STATISTICS'),
        'index.php?modname=statistic&amp;op=userdetails&amp;id=' . $idst_user . '&amp;p_ini=' . $p_ini => (
        $user_info[ACL_INFO_LASTNAME] . $user_info[ACL_INFO_FIRSTNAME]
            ? $user_info[ACL_INFO_LASTNAME] . ' ' . $user_info[ACL_INFO_FIRSTNAME]
            : $acl_man->relativeId($user_info[ACL_INFO_USERID])),
        $lang->def('_VIEW_SESSION_DETAILS'),
    ];
    $og = useNewUi();
    if ($og) {
        $GLOBALS['page']->add(getContentHeader('Session details', [], 'Pages opened by ' . strip_tags((string) $page_title['index.php?modname=statistic&amp;op=userdetails&amp;id=' . $idst_user . '&amp;p_ini=' . $p_ini]) . ' during one session.',
                [['label' => 'Usage details', 'class' => 'btn btn-default', 'url' => 'index.php?modname=statistic&amp;op=userdetails&amp;id=' . $idst_user . '&amp;p_ini=' . $p_ini, 'icon' => '<i data-lucide="arrow-left" aria-hidden="true"></i>']])
            . '<div class="std_block og-cstats">', 'content');
    } else {
        $GLOBALS['page']->add(
            getTitleArea($page_title, 'statistic')
            . '<div class="std_block">'
            . getBackUi('index.php?modname=statistic&amp;op=userdetails&amp;id=' . $idst_user . '&amp;p_ini=' . $p_ini, $lang->def('_BACK')), 'content');
    }

    $tb = new Table(0, $lang->def('_VIEW_SESSION_DETAILS'), $lang->def('_VIEW_SESSION_DETAILS'));

    $type_h = ['', '', ''];
    $cont_h = [
        $lang->def('_DATE'),
        $lang->def('_TYPE_OF_OPERATION'),
        $lang->def('_TIME_IN'),
    ];
    $tb->setColsStyle($type_h);
    $tb->addHead($cont_h);
    $type_h[2] = 'align_right';
    $tb->setColsStyle($type_h);
    $total_sec = 0;
    $read_previous = false;
    while ($read = sql_fetch_assoc($re_tracks)) {
        if ($read_previous !== false) {
            $time_in = $read['unix_time'] - $read_previous['unix_time'];
            $hours = (int) ($time_in / 3600);
            $minutes = (int) (($time_in % 3600) / 60);
            $seconds = (int) ($time_in % 60);
            if ($minutes < 10) {
                $minutes = '0' . $minutes;
            }
            if ($seconds < 10) {
                $seconds = '0' . $seconds;
            }

            $readable = $hours . 'h ' . $minutes . 'm ' . $seconds . 's ';
            $cont = [
                $og ? ogSortableDate($read_previous['timeof'], Format::date($read_previous['timeof'], false, true)) : Format::date($read_previous['timeof'], false, true),
                $og ? ogActionLabel($read_previous['function'], $read_previous['type'], (array) $mods_names)
                    : '<span class="text_bold">' . (isset($mods_names[$read_previous['function']]) ? $mods_names[$read_previous['function']] : $read_previous['function'])
                    . '</span> [' . $read_previous['type'] . ']',
                $readable,
            ];
            $tb->addBody($cont);
        }
        $read_previous = $read;
    }
    if ($og && $read_previous === false) {
        // nothing recorded for this session (the legacy page printed an empty row from a missing record)
        $GLOBALS['page']->add('<div class="og-empty"><span class="og-empty__icon"><i data-lucide="mouse-pointer-click" aria-hidden="true"></i></span>'
            . '<p class="og-empty__title">No pages recorded for this session</p><p class="og-empty__text">Page tracking may have been off at the time.</p></div></div>', 'content');

        return;
    }
    $query_last_track = "
	SELECT g.".sql_format_column('function').", g.type, g.timeof, UNIX_TIMESTAMP(g.timeof) AS unix_time
	FROM %lms_trackingeneral AS g
	WHERE g.idCourse = '" . (int) $idCourse . "' AND g.idUser = '" . $idst_user . "' AND g.idEnter = '" . $id_enter . "'
	LIMIT " . ($ini + Tangerine365\lib\Get::sett("visuItem")) . ", 1";
    $re_track = sql_query($query_last_track);
    if (sql_num_rows($re_track) > 0) {
        $read = sql_fetch_assoc($re_track);
        $time_in = $read['unix_time'] - $read_previous['unix_time'];
        $hours = (int) ($time_in / 3600);
        $minutes = (int) (($time_in % 3600) / 60);
        $seconds = (int) ($time_in % 60);
        if ($minutes < 10) {
            $minutes = '0' . $minutes;
        }
        if ($seconds < 10) {
            $seconds = '0' . $seconds;
        }

        $readable = $hours . 'h ' . $minutes . 'm ' . $seconds . 's ';
    } else {
        $readable = '';
    }

    $cont = [
        $og ? ogSortableDate($read_previous['timeof'], Format::date($read_previous['timeof'])) : Format::date($read_previous['timeof']),
        $og ? ogActionLabel($read_previous['function'], $read_previous['type'], (array) $mods_names)
            : '<span class="text_bold">' . (isset($mods_names[$read_previous['function']]) ? $mods_names[$read_previous['function']] : $read_previous['function'])
            . '</span> [' . $read_previous['type'] . ']',
        $readable,
    ];
    $tb->addBody($cont);
    if ($og) {
        // the operations of one page of the session; the pager was never shown, so long sessions were cut off
        $GLOBALS['page']->add('<ul class="og-cstats__tiles">'
            . '<li class="og-cstats__tile"><span class="og-cstats__tile-value">' . (int) $tot_elem . '</span><span class="og-cstats__tile-label">Pages opened</span></li>'
            . '</ul><section class="og-panel og-cstats__panel"><header class="og-panel__head"><div><h2 class="og-panel__title">Pages in order</h2>'
            . '<p class="og-panel__sub">Time spent is the gap until the next page.</p></div></header>'
            . getTable($tb, null, 'stats_session_detail') . $nav_bar->getNavBar($ini) . '</section></div>', 'content');

        return;
    }
    $GLOBALS['page']->add(
        getTable($tb, '_VIEW_SESSION_DETAILS', 'stats_session_detail')
        . getBackUi('index.php?modname=statistic&amp;op=userdetails&amp;id=' . $idst_user . '&amp;p_ini=' . $p_ini, $lang->def('_BACK'))
        . '</div>', 'content');
}

// ---------------------------------------------------------------------------------------------------------
// 1Gov (Gov Knowledge) Usage stats: same data as outPageView()/statistic() (trackingeneral page views of the
// course, the course's learners), shown as period tabs, summary tiles, a height-bound chart and a learner table.
// ---------------------------------------------------------------------------------------------------------

/** Page-view chart for the period ($chartData: x_axis label, y_axis count, as built by outPageView). */
function ogUsageChart(string $link, string $for, array $times, array $chartData, $lang): void
{
    $labels = [];
    $series = [];
    $total = 0;
    $peak = null;
    foreach ($chartData as $row) {
        $labels[] = (string) $row['x_axis'];
        $series[] = (int) $row['y_axis'];
        $total += (int) $row['y_axis'];
        if ((int) $row['y_axis'] > 0 && ($peak === null || (int) $row['y_axis'] > $peak[1])) {
            $peak = [(string) $row['x_axis'], (int) $row['y_axis']];
        }
    }
    $tabs = '';
    foreach ($times as $t) {
        $tabs .= $for === $t
            ? '<span class="og-cstats__tab is-active" aria-current="true">' . $lang->def('_FOR_' . $t) . '</span>'
            : '<a class="og-cstats__tab" href="' . $link . '&amp;for=' . $t . '" title="' . $lang->def('_FOR_TITLE_' . $t) . '">' . $lang->def('_FOR_' . $t) . '</a>';
    }
    $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8', false);
    $GLOBALS['page']->add(
        '<section class="og-panel og-cstats__panel"><header class="og-panel__head"><div><h2 class="og-panel__title">' . $lang->def('_PAGE_VIEW') . '</h2>'
        . '<p class="og-panel__sub">Pages opened in this course during the selected period.</p></div>'
        . '<nav class="og-cstats__tabs" aria-label="Period">' . $tabs . '</nav></header>'
        . '<ul class="og-cstats__tiles">'
        . '<li class="og-cstats__tile"><span class="og-cstats__tile-value">' . number_format($total) . '</span><span class="og-cstats__tile-label">Page views</span></li>'
        . '<li class="og-cstats__tile"><span class="og-cstats__tile-value">' . ($peak ? $e($peak[0]) : '&mdash;') . '</span><span class="og-cstats__tile-label">' . ($peak ? 'Busiest (' . number_format($peak[1]) . ((int) $peak[1] === 1 ? ' view)' : ' views)') : 'Busiest') . '</span></li>'
        . '</ul>'
        . ($total > 0
            ? '<div class="og-cstats__chart"><canvas id="statistic_chart" role="img" aria-label="' . $e($lang->def('_PAGE_VIEW')) . ': ' . $e(number_format($total)) . '"></canvas></div>'
                . '<script>$(function () {
                    var css = getComputedStyle(document.body), c = (css.getPropertyValue("--og-primary") || "#177248").trim();
                    new window.frontend.modules.Chart($("#statistic_chart"), {
                        type: "bar",
                        data: { labels: ' . json_encode($labels) . ', datasets: [{ label: ' . json_encode((string) $lang->def('_PAGE_VIEW')) . ', data: ' . json_encode($series) . ', backgroundColor: c, borderRadius: 4, maxBarThickness: 36 }] },
                        options: { maintainAspectRatio: false, plugins: { legend: { display: false } },
                            scales: { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { grid: { display: false } } } }
                    });
                });</script>'
            : '<div class="og-empty"><span class="og-empty__icon"><i data-lucide="chart-no-axes-column" aria-hidden="true"></i></span><p class="og-empty__title">No page views in this period</p><p class="og-empty__text">Choose a longer period to see earlier activity.</p></div>')
        . '</section>', 'content');
}

function ogUsageStatsPage(array $users_list, $lang, $acl_man): void
{
    $GLOBALS['page']->add(getContentHeader('Usage stats', [], 'How often this course is opened, and by whom.',
            [['label' => Lang::t('_EXPORT_CSV', 'report'), 'class' => 'btn btn-default', 'url' => 'index.php?r=coursestats/exportUsageStatistics', 'icon' => '<i data-lucide="file-down" aria-hidden="true"></i>']])
        . '<div class="std_block og-cstats">', 'content');
    if (Tangerine365\lib\Get::sett('tracking') == 'on') {
        outPageView('index.php?modname=statistic&amp;op=statistic');
    } else {
        $GLOBALS['page']->add('<div class="og-empty"><span class="og-empty__icon"><i data-lucide="chart-no-axes-column" aria-hidden="true"></i></span><p class="og-empty__title">Page tracking is off</p><p class="og-empty__text">Turn on tracking in the platform settings to record page views.</p></div>', 'content');
    }
    $tb = new Table(0, $lang->def('_USERS_LIST_CAPTION'), $lang->def('_USERS_LIST_SUMMARY'));
    $tb->setColsStyle(['', '', '']);
    $tb->addHead([$lang->def('_USERNAME'), $lang->def('_LASTNAME'), $lang->def('_FIRSTNAME')]);
    foreach ($users_list as $user_info) {
        $tb->addBody([
            '<a href="index.php?modname=statistic&amp;op=userdetails&amp;id=' . $user_info[ACL_INFO_IDST] . '" title="' . $lang->def('_DETAILS') . ' : ' . $acl_man->relativeId($user_info[ACL_INFO_USERID]) . '">'
                . $acl_man->relativeId($user_info[ACL_INFO_USERID]) . '</a>',
            $user_info[ACL_INFO_LASTNAME],
            $user_info[ACL_INFO_FIRSTNAME],
        ]);
    }
    $n = count($users_list);
    $GLOBALS['page']->add('<section class="og-panel og-cstats__panel"><header class="og-panel__head"><div><h2 class="og-panel__title">Learners</h2>'
        . '<p class="og-panel__sub">' . $n . ' ' . ($n === 1 ? 'person' : 'people') . ' on this course · open one to see their own activity.</p></div></header>'
        . ($n > 0 ? getTable($tb, null, 'stats_users_list') : '<div class="og-empty"><p class="og-empty__title">No learners yet</p></div>')
        . '</section></div>', 'content');
}

/**
 * The page a tracked action was on, for people: the course's name for its module, the translation of a menu key
 * (_COURSE_LIST), "—" when nothing was recorded; the routine view/home operation is left out.
 */
function ogActionLabel($module, $op, array $modsNames): string
{
    $module = trim((string) $module);
    if ($module === '') {
        return '&mdash;';
    }
    if (isset($modsNames[$module])) {
        $name = (string) $modsNames[$module];
    } elseif ($module[0] === '_') {
        $name = (string) Lang::t($module, 'menu', [], false, '');
        if ($name === '' || $name === $module) {
            $name = ucfirst(strtolower(str_replace('_', ' ', trim($module, '_'))));
        }
    } else {
        $name = ucfirst(str_replace('_', ' ', $module));
    }
    $op = trim((string) $op);
    $suffix = ($op === '' || in_array($op, ['view', 'home'], true)) ? '' : ' <span class="text-muted">(' . htmlspecialchars(str_replace('_', ' ', $op), ENT_QUOTES, 'UTF-8') . ')</span>';

    return '<span class="text_bold">' . htmlspecialchars(strip_tags($name), ENT_QUOTES, 'UTF-8') . '</span>' . $suffix;
}

/** a date cell that the table sorts by date, not by its dd-mm-yyyy text */
function ogSortableDate($dbDate, $shown): string
{
    $t = strtotime((string) $dbDate);

    return '<span hidden>' . ($t ? date('Y-m-d H:i:s', $t) : '') . '</span>' . $shown;
}

function statisticDispatch($op)
{
    // a course page opened with no course selected (only a superadmin gets this far; checkPerm stops everyone else) used
    // to end in fatal errors on the course-scoped code below: go to My Courses instead
    if ((int) \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse') <= 0) {
        Util::jump_to('index.php?r=lms/mycourses/show');
    }
    switch ($op) {
        case 'statistic':
            statistic();
            break;
        case 'userdetails':
            userdetails();
            break;
        case 'sessiondetails':
            sessiondetails();
            break;
    }
}
