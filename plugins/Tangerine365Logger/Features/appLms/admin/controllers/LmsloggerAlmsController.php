<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden');

include _plugins_ . '/Tangerine365logger/Features/Events/LoggerEvent.php';

class LmsloggerAlmsController extends AlmsController
{
    public const mod_name = 'lmslogger';

    protected $model;
    protected $queryString;
    protected $requestObj;

    protected $cssPath;
    protected $jsPath;

    public function init()
    {
        $this->model = new LmsloggerAlms();

        $this->requestObj = $this->request->request->all();

        $this->queryString = $this->request->query->all();

        $this->cssPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/Tangerine365logger/Features/appLms/admin/views/lmslogger/lmslogger.css';
        $this->jsPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/Tangerine365logger/Features/appLms/admin/views/lmslogger/lmslogger.js';
    }

    /**
     * Return the path to the views.
     *
     * @return string
     */
    public function viewPath()
    {
        return _plugins_ . '/Tangerine365logger/Features/appLms/admin/views';
    }

    public function show()
    {
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        switch (FormaLms\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'ok': UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard')); break;
            case 'err': UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard')); break;
        }

        $active_tab = FormaLms\lib\Get::req('active_tab', DOTY_MIXED, 'activitylogs');
        $activitylogs = $this->model->getAuditLogs('activity');
        $systemlogs =  $this->model->getAuditLogs('system');
        // $this->createLog();s

        $params=[
            'activitylogs'  => $activitylogs,
            'systemlogs'  => $systemlogs,
            'active_tab' => $active_tab
        ];
        $this->render('show', $params);
    }

    public function createLog($logInfo=[]){
        require_once \FormaLms\lib\Forma::inc(_plugins_ . '/Tangerine365logger/Features/lib/lib.clientinfo.php');
        $clientInfo = ClientInfo::getClientInfo();

        $acl_man = \FormaLms\lib\Forma::getAclManager();
        $curUser = \FormaLms\lib\FormaUser::getCurrentUser();
        $userid = $curUser->getUserId() ?? '';

        $current_datetime = date("Y-m-d H:i:s");

        // Fetch page URL
		$page_url = isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '';

        // Fetch originating file
		$originating_file = isset($_SERVER['SCRIPT_FILENAME']) ? $_SERVER['SCRIPT_FILENAME'] : '';

        $otherInfo = $logInfo['other_info'] ?? '';
        $exception = $logInfo['exception'] ?? null;
        $parsedQuery = $logInfo['parsed_query'] ?? null;
        $logtype = $logInfo['logtype'] ?? 'activity';
        $action = $logInfo['action'] ?? '';
        $details = $logInfo['details'] ?? '';

		// Fetch debug trace info
        $debug_trace_info = debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3);
        $debug_info = [];
        foreach ($debug_trace_info as $trace) {
            $file = isset($trace['file']) ? $trace['file'] : 'Unknown file';
            $line = isset($trace['line']) ? $trace['line'] : 'Unknown line';
            $function = isset($trace['function']) ? $trace['function'] : 'Unknown function';
            $class = isset($trace['class']) ? $trace['class'] : '';
            $type = isset($trace['type']) ? $trace['type'] : '';
            $function_with_class = !empty($class) ? $class . $type . $function : $function;
            $debug_info[] = "File: $file, (Line: " . $line . "), Function: $function_with_class";
        }

        // Prepare the error message
        $debuginfo = "Date: " . $current_datetime . "<br/>";
        $debuginfo .= "File: $file, (Line: " . $line . "), Function: $function_with_class <br/>";
        $debuginfo .= implode("<br/>", $debug_info)."<br/>";
        $debuginfo .= (!empty($parsedQuery) ? "Parsed Query: " . $parsedQuery . "<br/>" : '');
        $debuginfo .= (!empty($otherInfo) ? "Other Info: " . $otherInfo . "<br/>" : '');

        if ($exception !== null) {
            $debuginfo .= "Exception: " . $exception->getMessage() . "<br/>";
            $debuginfo .= "Trace: " . $exception->getTraceAsString() . "<br/>";
        }

        $otherData = [
            'logtype'=> $logtype,
            'userid' => $userid,
            'url' => $page_url,
            'originatingfile' => $originating_file,
            'action' => $action,
            'detail' => $details,
            'debuginfo' => $debuginfo
        ];

        $logData = array_merge($otherData,$clientInfo);

        $this->model->insLogRecord($logData);
    }
    public function viewlog(){
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        $logId = $this->queryString['id'];
        $logtype = $this->queryString['logtype'];
        $logDetails = $this->model->getAuditLogs($logtype, ['id'=> $logId]);

        if(empty($logId) || empty($logDetails)){
            Util::jump_to("index.php?r=alms/lmslogger/show&active_tab=$logtype&result=err");
            return;
        }

        $params = [
            'logDetails' => $logDetails[0],
            'view' => true
        ];
        $this->render('viewlog', $params);
    }

    public function getSettings($tab_name = null, $field_name = null){
        return $this->model->getSettings($tab_name, $field_name);
    }

    public function saveconfig(){
        $requestData = [];
        $tab_name = $this->queryString['type'];
        switch ($tab_name){
            case 'points':
                $login_points = FormaLms\lib\Get::req('login_points', DOTY_STRING, 1);
                $enable_login_points = FormaLms\lib\Get::req('enable_login_points', DOTY_STRING, 'false');
                $course_points = FormaLms\lib\Get::req('course_points', DOTY_STRING, 1);
                $enable_course_points = FormaLms\lib\Get::req('enable_course_points', DOTY_STRING, 'false');
                $certificate_points = FormaLms\lib\Get::req('certificate_points', DOTY_STRING, 1);
                $enable_certificate_points = FormaLms\lib\Get::req('enable_certificate_points', DOTY_STRING, 'false');
                $test_points = FormaLms\lib\Get::req('test_points', DOTY_STRING, 1);
                $enable_test_points = FormaLms\lib\Get::req('enable_test_points', DOTY_STRING, 'false');
                $discussion_points = FormaLms\lib\Get::req('discussion_points', DOTY_STRING, 1);
                $enable_discussion_points = FormaLms\lib\Get::req('enable_discussion_points', DOTY_STRING, 'false');
                $competence_points = FormaLms\lib\Get::req('competence_points', DOTY_STRING, 1);
                $enable_competence_points = FormaLms\lib\Get::req('enable_competence_points', DOTY_STRING, 'false');
                $enable_points = FormaLms\lib\Get::req('enable_points', DOTY_STRING, 'false');
                $requestData[$tab_name] =[
                    'login_points'=>$login_points,
                    'enable_login_points'=>$enable_login_points,
                    'course_points'=>$course_points,
                    'enable_course_points'=>$enable_course_points,
                    'certificate_points'=>$certificate_points,
                    'enable_certificate_points'=>$enable_certificate_points,
                    'test_points'=>$test_points,
                    'enable_test_points'=>$enable_test_points,
                    'discussion_points'=>$discussion_points,
                    'enable_discussion_points'=>$enable_discussion_points,
                    'competence_points'=>$competence_points,
                    'enable_competence_points'=>$enable_competence_points
                ];
                $requestData['global'] = ['enable_points'=>$enable_points];
                break;
            case 'badges':
                $login_badge = FormaLms\lib\Get::req('login_badge', DOTY_STRING, 'false');
                $course_badge = FormaLms\lib\Get::req('course_badge', DOTY_STRING, 'false');
                $certificate_badge = FormaLms\lib\Get::req('certificate_badge', DOTY_STRING, 'false');
                $test_badge = FormaLms\lib\Get::req('test_badge', DOTY_STRING, 'false');
                $discussion_badge = FormaLms\lib\Get::req('discussion_badge', DOTY_STRING, 'false');
                $enable_badges = FormaLms\lib\Get::req('enable_badges', DOTY_STRING, 'false');
                $requestData[$tab_name] =[
                    'login_badge'=>$login_badge,
                    'course_badge'=>$course_badge,
                    'certificate_badge'=>$certificate_badge,
                    'test_badge'=>$test_badge,
                    'discussion_badge'=>$discussion_badge
                ];
                $requestData['global'] = ['enable_badges'=>$enable_badges];
                break;
            case 'levels':
                $login_level = FormaLms\lib\Get::req('login_level', DOTY_STRING, 1);
                $enable_login_level = FormaLms\lib\Get::req('enable_login_level', DOTY_STRING, 'false');
                $course_level = FormaLms\lib\Get::req('course_level', DOTY_STRING, 1);
                $enable_course_level = FormaLms\lib\Get::req('enable_course_level', DOTY_STRING, 'false');
                $badge_level = FormaLms\lib\Get::req('badge_level', DOTY_STRING, 1);
                $enable_badge_level = FormaLms\lib\Get::req('enable_badge_level', DOTY_STRING, 'false');
                $enable_levels = FormaLms\lib\Get::req('enable_levels', DOTY_STRING, 'false');
                $requestData[$tab_name] =[
                    'login_level'=>$login_level,
                    'enable_login_level'=>$enable_login_level,
                    'course_level'=>$course_level,
                    'enable_course_level'=>$enable_course_level,
                    'badge_level'=>$badge_level,
                    'enable_badge_level'=>$enable_badge_level
                ];
                $requestData['global'] = ['enable_levels'=>$enable_levels];
                break;
            case 'leaderboard':
                $enable_leaderboard = FormaLms\lib\Get::req('enable_leaderboard', DOTY_STRING, 'false');
                $show_levels = FormaLms\lib\Get::req('show_levels', DOTY_STRING, 'false');
                $show_points = FormaLms\lib\Get::req('show_points', DOTY_STRING, 'false');
                $show_badges = FormaLms\lib\Get::req('show_badges', DOTY_STRING, 'false');
                $requestData['global'] =[
                    'enable_leaderboard'=>$enable_leaderboard,
                    'show_levels'=>$show_levels,
                    'show_points'=>$show_points,
                    'show_badges'=>$show_badges
                ];
                break;
            default:
        }

        $res = $this->model->insertOrUpdateSettings($requestData);

        if ($res) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=' . $tab_name . '&result=ok');
        } else {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=' . $tab_name . '&result=err');
        }

    }

    public function updatebadge(){
        require_once \FormaLms\lib\Forma::inc(_lib_ . '/lib.upload.php');
        $badgeid = $this->requestObj['badgeid'];
        $badgetype = $this->requestObj['badgetype'];
        $badgetitle = $this->requestObj['badgetitle'];
        $badgefile = $_FILES['badgefile'];

        $badgeDetail = $this->model->getBadges($badgeid);
        $currentBadgeFileName = $badgeDetail['filename'] ?? "";

        $path = str_replace('\\', '/', _files_ . '/tiga/badges/'.strtolower($badgetype)."/");
        $extension = pathinfo($badgefile['name'],PATHINFO_EXTENSION);
        $newFilename = strtolower(str_replace(' ','_',$badgetitle));
        $savefile ="{$newFilename}.{$extension}";
        //if (!file_exists($path . $savefile)) {
            if(!move_uploaded_file($badgefile['tmp_name'],$path . $savefile )){
                Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=customize&result=err');
            }else{
                if(!empty($currentBadgeFileName) && file_exists($path . $currentBadgeFileName)){
                    unlink($path.$currentBadgeFileName);
                }
            }
        //}
        $requestData = [
            'id' => $badgeid,
            'title' => $badgetitle,
            'filename' => $savefile
        ];

        $res = $this->model->updateBadge($requestData);

        if ($res) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=customize&result=ok');
        } else {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=customize&result=err');
        }

    }

    public function gamificationHandler($requestData){
        if(empty($requestData) || !isset($requestData['action'])){
            return;
        }
        // $userIdst = $curUser->getIdSt();
        $acl_man = \FormaLms\lib\Forma::getAclManager();

        $action = $badgeType = $requestData['action'];
        $userIdst = $requestData['userIdst'] ?? '';
        if(empty($userIdst)){
            $curUser = \FormaLms\lib\FormaUser::getCurrentUser();
            $userIdst = $curUser->getIdSt();
        }else{
            $user = $acl_man->getUser($userIdst, null);
            $curUser = new \FormaLms\lib\FormaUser($user[1]);
        }

        switch($action){
            case 'login':
                //assign point based on last login
                $lastLoginTime = $requestData['lastEnter'];//$curUser->getLastEnter($userIdst);
                if (date('Y-m-d', strtotime($lastLoginTime)) !== date('Y-m-d')) {
                    $pointData = [
                        'user_idst'=> $userIdst,
                        'type'=> 'login'
                    ];
                    $this->model->setPoint($pointData);
                }
                break;
            case 'course':
                $courseId = $requestData['courseId'];
                $userPointRecord = $this->model->getPoints($userIdst);
                $lastCourseId = $userPointRecord['last_course_id'];
                if ($courseId != $lastCourseId) {
                    $pointData = [
                        'user_idst'=> $userIdst,
                        'type'=> 'course',
                        'last_course_id'=>$courseId,
                    ];
                    $this->model->setPoint($pointData);
                }
                break;
            case 'certificate':
                $certificateId = $requestData['certificateId'];
                $userPointRecord = $this->model->getPoints($userIdst);
                $lastCertificateId = $userPointRecord['last_certificate_id'];
                if ($certificateId != $lastCertificateId) {
                    $pointData = [
                        'user_idst'=> $userIdst,
                        'type'=> 'certificate',
                        'last_certificate_id'=>$certificateId,
                    ];
                    $this->model->setPoint($pointData);
                }
                break;
            case 'test':
                $testId = $requestData['testId'];
                $userPointRecord = $this->model->getPoints($userIdst);
                $lastTestId = $userPointRecord['last_test_id'];
                if ($testId != $lastTestId) {
                    $pointData = [
                        'user_idst'=> $userIdst,
                        'type'=> 'test',
                        'last_test_id'=>$testId,
                    ];
                    $this->model->setPoint($pointData);
                }
                break;
            case 'discussion':
                $discussionId = $requestData['discussionId'];
                $userPointRecord = $this->model->getPoints($userIdst);
                $lastDiscussionId = $userPointRecord['last_discussion_id'];

                // if ($discussionId != $lastDiscussionId) {
                    $pointData = [
                        'user_idst'=> $userIdst,
                        'type'=> 'discussion',
                        'last_discussion_id'=>$discussionId,
                    ];
                    $this->model->setPoint($pointData);
                // }
                break;
            case 'competence':
                $competenceId = $requestData['competenceId'];
                $userPointRecord = $this->model->getPoints($userIdst);
                $lastcompetenceId = $userPointRecord['last_competence_id'];

                if ($competenceId != $lastcompetenceId) {
                    $pointData = [
                        'user_idst'=> $userIdst,
                        'type'=> 'competence',
                        'last_competence_id'=>$competenceId,
                    ];
                    $this->model->setPoint($pointData);
                }
                break;
            default:
        }

        //Upgrade user level
        $this->assignUserBadge($userIdst,$badgeType);
        $this->upgradeUserLevel($userIdst);

    }

    public function assignUserBadge($userIdst,$badgeType){
        if (empty($userIdst)) {
            return false;
        }

        $typeMap = [
            'login' => 'activity',
            'course' => 'learning',
            'certificate' => 'certification',
            'test' => 'test',
            'discussion' => 'communication'
        ];

        $userPointRecord = $this->model->getPoints($userIdst);
        $countField = "{$badgeType}_counts";
        $threshold = $userPointRecord[$countField];
        $badgeType = $typeMap[$badgeType];
        $badgeTypeName=  "{$badgeType}_badge";
        $badgeEnabled = $this->model->getSettings('global','enable_badges') ?? false;
        $badgeTypeEnabled = $this->model->getSettings('badges',$badgeTypeName) ?? false;
        if($badgeEnabled && $badgeTypeEnabled){
            $this->model->assignUserBadge($userIdst,$badgeType,$threshold);
        }
    }

    public function upgradeUserLevel($userIdst,$year_received = null) {
        if (empty($userIdst)) {
            return false;
        }
        $year_received = $year_received ?? date('Y');

        $totalUserPoints = $this->model->getTotalUserPoints($userIdst, $year_received);
        $badgeCount = $this->model->getUserBadgeCount($userIdst, $year_received);

        $levelConfig = $this->model->getSettings('levels');
        $pointLevelEnabled = $levelConfig['enable_point_level'];
        $point_level = $levelConfig['point_level'];
        $badgeLevelEnabled = $levelConfig['enable_badge_level'];
        $badge_level = $levelConfig['badge_level'];
        $courseLevelEnabled = $levelConfig['enable_course_level'];
        $course_level = $levelConfig['course_level'];

        $levelEnabled = $this->getSettings('global', 'enable_levels') ?? false;

        $userLevelRec = $this->model->getUserLevel($userIdst,$year_received);
        $prev_points  = $userLevelRec['prev_points'] ?? 0;
        $prev_badgecount = $userLevelRec['prev_badgecount'] ?? 0;
        $prev_coursecount = $userLevelRec['prev_coursecount'] ?? 0;
        $courseCount = $prev_coursecount+1;

        if (!$levelEnabled) {
            return false;
        }

        $res = $res1 =$res2 = false;

        // Upgrade user level by points
        if ($pointLevelEnabled && ($totalUserPoints > $prev_points) && ($totalUserPoints >= $point_level)) {
            $newLevel = (int)(($totalUserPoints - $prev_points)/$point_level);
            $levelUpgradeData=[
                'userIdst' => $userIdst,
                'prev_points' => $totalUserPoints,
                'newLevel' => $newLevel,
                'year_received' => $year_received
            ];
            $res = $this->model->upgradeUserLevel($levelUpgradeData);
        }


        // Upgrade user level by badges
        if ($badgeLevelEnabled && ($badgeCount > $prev_badgecount) && ($badgeCount >= $badge_level)) {
            $newLevel = (int)(($badgeCount - $prev_badgecount)/$badge_level);
            $levelUpgradeData=[
                'userIdst' => $userIdst,
                'prev_badgecount' => $badgeCount,
                'newLevel' => $newLevel,
                'year_received' => $year_received
            ];
            $res1 = $this->model->upgradeUserLevel($levelUpgradeData);
        }

         // Upgrade user level by course completed
         if ($courseLevelEnabled && ($courseCount > $prev_coursecount) && ($courseCount >= $course_level)) {
            $newLevel = (int)(($courseCount - $prev_coursecount)/$course_level);
            $levelUpgradeData=[
                'userIdst' => $userIdst,
                'prev_coursecount' => $courseCount,
                'newLevel' => $newLevel,
                'year_received' => $year_received
            ];
            $res2 = $this->model->upgradeUserLevel($levelUpgradeData);
        }


        return $res || $res1 || $res2;
    }

    public function getDashboardData($userIdst){
        if(empty($userIdst)){
            return [];
        }

        $totalUserPoints = $this->model->getTotalUserPoints($userIdst);
        $badgeCount = $this->model->getUserBadgeCount($userIdst);
        $userPointRecord = $this->model->getPoints($userIdst);
        $userLevelRec = $this->model->getUserLevel($userIdst);
        $userLevel = $this->model->getNumberOrdinal($userLevelRec['user_level']);
        $pointLeadersBoard = $this->model->getPointLeadersBoard();
        $pointRecs = $this->model->getSettings('points');
        $levelLeadersBoard = $this->model->getLevelLeadersBoard();
        $levelRecs = $this->model->getSettings('levels');
        $badgeLeadersBoard = $this->model->getBadgeLeadersBoard();

        $output=[
            'coursesCount' => $userPointRecord['course_counts'],
            'certificatesCount' => $userPointRecord['certificate_counts'],
            'totalPoints' => $totalUserPoints,
            'badgesCount' => $badgeCount,
            'userLevel' => $userLevel,
            'pointLeadersBoard'=>$pointLeadersBoard,
            'pointRecs'=>$pointRecs,
            'levelLeadersBoard'=>$levelLeadersBoard,
            'levelRecs'=>$levelRecs,
            'badgeLeadersBoard' => $badgeLeadersBoard,
            'imagePath' => $this->getTigaImagePath(),
            'tigaViewPath' => $this->viewPath()
        ];

        return $output;
    }

    public function getTigaImagePath(){
        return FormaLms\lib\Get::abs_path('') . _folder_plugins_ . '/Tiga/Features/appLms/admin/views/tiga/images/';
    }
    public function getGamificationDashboardGui(){
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);
        $acl_man = \FormaLms\lib\Forma::getAclManager();
        $userIdst = \FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
        $user = $acl_man->getUser($userIdst, null);

        $fullname = ucwords($user[2] . ' '  .$user[3]);

        $totalUserPoints = $this->model->getTotalUserPoints($userIdst);
        $badgeCount = $this->model->getUserBadgeCount($userIdst);
        $userPointRecord = $this->model->getPoints($userIdst);
        $userLevelRec = $this->model->getUserLevel($userIdst);
        $userLevel = $this->model->getNumberOrdinal($userLevelRec['user_level']);
        $pointLeadersBoard = $this->model->getPointLeadersBoard();
        $pointRecs = $this->model->getSettings('points');
        $levelLeadersBoard = $this->model->getLevelLeadersBoard();
        $levelRecs = $this->model->getSettings('levels');
        $badgeLeadersBoard = $this->model->getBadgeLeadersBoard();

        $output=[
            'fullname' => $fullname,
            'coursesCount' => $userPointRecord['course_counts'],
            'certificatesCount' => $userPointRecord['certificate_counts'],
            'totalPoints' => $totalUserPoints,
            'badgesCount' => $badgeCount,
            'userLevel' => $userLevel,
            'pointLeadersBoard'=>$pointLeadersBoard,
            'pointRecs'=>$pointRecs,
            'levelLeadersBoard'=>$levelLeadersBoard,
            'levelRecs'=>$levelRecs,
            'badgeLeadersBoard' => $badgeLeadersBoard,
            'imagePath' => $this->getTigaImagePath(),
            'tigaViewPath' => $this->viewPath() . "/tiga",
            'tigaView' => 'tigadashboard.html.twig'
        ];

        return $output;
    }

    public function mybadges(){
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);
        $userIdst = \FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
        // var_dump("My Badges Collection");

        $badges = $this->model->getUserBadge($userIdst);
        $params = ['badges' => $badges];
        $this->render('tigauserbadges', $params);
    }

    public function create_notification(){
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        $msg_code = FormaLms\lib\Get::req('msg_code', DOTY_ALPHANUM, '');
        $msg='';
        if (!empty($msg_code)) {
            if($msg_code == 'title_empty'){
                $msg = 'Title cannot be empty';
            }elseif ($msg_code == 'event_empty') {
                $msg = 'Event cannot be empty';
            } elseif ($msg_code == 'body_empty') {
                $msg = 'Body cannot be empty';
            }
        }
        switch (FormaLms\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'ok': UIFeedback::info(!empty($msg) ? $msg : Lang::t('_OPERATION_SUCCESSFUL', 'standard')); break;
            case 'err': UIFeedback::error(!empty($msg) ? $msg : Lang::t('_OPERATION_FAILURE', 'standard')); break;
        }

        $usersList =  $this->model->getUsersList();
        $courseList =  $this->model->getCourseList();
        $params = [
            'userslist'=>$usersList,
            'courselist'=>$courseList
        ];
        $this->render('notificationform',$params);
    }

    public function edit_notification(){
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        $id = $this->queryString['id'];
        if(empty($id)){
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=notification');
            return;
        }
        $msg_code = FormaLms\lib\Get::req('msg_code', DOTY_ALPHANUM, '');
        $msg='';
        if (!empty($msg_code)) {
            if($msg_code == 'title_empty'){
                $msg = 'Title cannot be empty';
            }elseif ($msg_code == 'event_empty') {
                $msg = 'Event cannot be empty';
            } elseif ($msg_code == 'body_empty') {
                $msg = 'Body cannot be empty';
            }
        }
        switch (FormaLms\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'ok': UIFeedback::info(!empty($msg) ? $msg : Lang::t('_OPERATION_SUCCESSFUL', 'standard')); break;
            case 'err': UIFeedback::error(!empty($msg) ? $msg : Lang::t('_OPERATION_FAILURE', 'standard')); break;
        }

        $usersList =  $this->model->getUsersList();
        $courseList =  $this->model->getCourseList();
        $notifydata = $this->model->getnotifications($id);
        $params = [
            'userslist'=>$usersList,
            'courselist'=>$courseList,
            'action' => 'edit',
            'notifydata' => $notifydata
        ];
        $this->render('notificationform',$params);
    }

    public function savenotification(){
        // dd( $this->requestObj);
        $id = $this->requestObj['notificationId'] ?? null;
        $title = $this->requestObj['title'];
        $event = $this->requestObj['event'];
        $recipent_type = $this->requestObj['recipents'];
        $recipent_filter = $this->requestObj['recipent_filter'] ?? '';
        $course_filter = $this->requestObj['course_filter'] ?? '';
        $start_date = $this->requestObj['start_date'] ?? '';
        $end_date = $this->requestObj['end_date'] ?? '';
        $body = $this->requestObj['body'] ?? '';
        $status = $this->requestObj['status'] ?? '0';
        $allow_comment = $this->requestObj['allow_comment'] ?? '0';

        $msg_code = '';

        if (empty($title)) {
            $msg_code = 'title_empty';
        } elseif (empty($event)) {
            $msg_code = 'event_empty';
        } elseif (empty($body)) {
            $msg_code = 'body_empty';
        }

        if (!empty($msg_code)) {
            Util::jump_to('index.php?r=alms/tiga/create_notification&result=err&msg_code=' . $msg_code);
        }

        $notificationData = [
            'id' => $id,
            'title' => $title,
            'event' => $event,
            'recipent_type' => $recipent_type,
            'recipents' => $recipent_filter,
            'course_filter' => $course_filter,
            'start_date' => $start_date,
            'end_date' => $end_date,
            'body' => $body,
            'status' => $status,
            'allow_comment' => $allow_comment
        ];

        $res = $this->model->savenotification($notificationData);
        // var_dump($res);exit;
        if ($res) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=notification&result=ok');
        } else {
           Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=notification&result=err');
        }
    }

    public function delete_notification(){
        $id = $this->queryString['id'];
        if(empty($id)){
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=notification');
            return;
        }
        $res = $this->model->deleteNotification($id);
        // var_dump($res);exit;
        if ($res) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=notification&result=ok');
        } else {
           Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=notification&result=err');
        }
    }

    public function getnotifications(){
        return $this->model->getnotifications();
    }

    public function getPdf($html, $name, $img = false, $orientation = 'L', $download = true, $facs_simile = false, $for_saving = false)
    {
      require_once \FormaLms\lib\Forma::inc(_base_ . '/lib/pdf/lib.pdf.php');

      $pdf = new PDF($orientation);

    //   require_once \FormaLms\lib\Forma::inc(_base_ . '/lib/pdf/lib.pdf.php');

    //     $pdf = new PDF($orientation);
    //     $pdf->setEncrypted(FormaLms\lib\Get::cfg('certificate_encryption', true));
    //     $pdf->setPassword(FormaLms\lib\Get::cfg('certificate_password', null));

    //     if ($for_saving) {
    //         return $pdf->getPdf($html, $name, $img, $download, $facs_simile, $for_saving);
    //     } else {
    //         $pdf->getPdf($html, $name, $img, $download, $facs_simile, $for_saving);
    //     }

      $pdf->SetFont('dejavusans', '', 10);
      $pdf->SetMargins(5, 10, 5);

      $pdf->SetAutoPageBreak(true, 12);

      $pdf->setPrintFooter(true);

      $pdf->getPdf($html, $name, $img, $download, $facs_simile, $for_saving);
    }
}


