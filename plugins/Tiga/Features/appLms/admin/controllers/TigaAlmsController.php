<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2022 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

class TigaAlmsController extends AlmsController
{
    public const mod_name = 'tiga';

    protected $model;
    protected $queryString;
    protected $requestObj;

    protected $cssPath;
    protected $jsPath;
    protected $acl_man;
    protected $json;

    public function init()
    {
        $this->model = new TigaAlms();

        $this->json = new Services_JSON();

        $this->requestObj = $this->request->request->all();

        $this->queryString = $this->request->query->all();

        $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        $this->cssPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Tiga/Features/appLms/admin/views/tiga/tigacss.css?v=' . time();
        $this->jsPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Tiga/Features/appLms/admin/views/tiga/tigascript.js?v=' . time();

        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        $this->model->updateAllStatuses();
    }

    /**
     * Return the path to the views.
     *
     * @return string
     */
    public function viewPath()
    {
        return _plugins_ . '/Tiga/Features/appLms/admin/views';
    }

    public function gamification()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $this->parseMessage();

        $settingsData = $this->model->getSettings();
        $badges = $this->model->getBadges();
        $active_tab = Tangerine365\lib\Get::req('active_tab', DOTY_MIXED, 'points');
        $this->gamificationHandler(['action' => 'login']);
        $notifydata = $this->getnotifications();
        $params = [
            'pointSettings' => $settingsData['points'],
            'badgeSettings' => $settingsData['badges'],
            'levelSettings' => $settingsData['levels'],
            'globalSettings' => $settingsData['global'],
            'badges' => $badges,
            'active_tab' => $active_tab,
            'notifydata' => $notifydata,
            'gmodel' => $this->model
        ];
        $this->render('setting', $params);
    }

    public function getSettings($tab_name = null, $field_name = null)
    {
        return $this->model->getSettings($tab_name, $field_name);
    }

    public function saveconfig()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $requestData = [];
        $tab_name = $this->queryString['type'];
        switch ($tab_name) {
            case 'points':
                $login_points = Tangerine365\lib\Get::req('login_points', DOTY_STRING, 1);
                $enable_login_points = Tangerine365\lib\Get::req('enable_login_points', DOTY_STRING, 'false');
                $course_points = Tangerine365\lib\Get::req('course_points', DOTY_STRING, 1);
                $enable_course_points = Tangerine365\lib\Get::req('enable_course_points', DOTY_STRING, 'false');
                $certificate_points = Tangerine365\lib\Get::req('certificate_points', DOTY_STRING, 1);
                $enable_certificate_points = Tangerine365\lib\Get::req('enable_certificate_points', DOTY_STRING, 'false');
                $test_points = Tangerine365\lib\Get::req('test_points', DOTY_STRING, 1);
                $enable_test_points = Tangerine365\lib\Get::req('enable_test_points', DOTY_STRING, 'false');
                $discussion_points = Tangerine365\lib\Get::req('discussion_points', DOTY_STRING, 1);
                $enable_discussion_points = Tangerine365\lib\Get::req('enable_discussion_points', DOTY_STRING, 'false');
                $competence_points = Tangerine365\lib\Get::req('competence_points', DOTY_STRING, 1);
                $enable_competence_points = Tangerine365\lib\Get::req('enable_competence_points', DOTY_STRING, 'false');
                $enable_points = Tangerine365\lib\Get::req('enable_points', DOTY_STRING, 'false');
                $requestData[$tab_name] = [
                    'login_points' => $login_points,
                    'enable_login_points' => $enable_login_points,
                    'course_points' => $course_points,
                    'enable_course_points' => $enable_course_points,
                    'certificate_points' => $certificate_points,
                    'enable_certificate_points' => $enable_certificate_points,
                    'test_points' => $test_points,
                    'enable_test_points' => $enable_test_points,
                    'discussion_points' => $discussion_points,
                    'enable_discussion_points' => $enable_discussion_points,
                    'competence_points' => $competence_points,
                    'enable_competence_points' => $enable_competence_points
                ];
                $requestData['global'] = ['enable_points' => $enable_points];
                break;
            case 'badges':
                $login_badge = Tangerine365\lib\Get::req('login_badge', DOTY_STRING, 'false');
                $course_badge = Tangerine365\lib\Get::req('course_badge', DOTY_STRING, 'false');
                $certificate_badge = Tangerine365\lib\Get::req('certificate_badge', DOTY_STRING, 'false');
                $test_badge = Tangerine365\lib\Get::req('test_badge', DOTY_STRING, 'false');
                $discussion_badge = Tangerine365\lib\Get::req('discussion_badge', DOTY_STRING, 'false');
                $enable_badges = Tangerine365\lib\Get::req('enable_badges', DOTY_STRING, 'false');
                $requestData[$tab_name] = [
                    'login_badge' => $login_badge,
                    'course_badge' => $course_badge,
                    'certificate_badge' => $certificate_badge,
                    'test_badge' => $test_badge,
                    'discussion_badge' => $discussion_badge
                ];
                $requestData['global'] = ['enable_badges' => $enable_badges];
                break;
            case 'levels':
                $point_level = Tangerine365\lib\Get::req('point_level', DOTY_STRING, 1);
                $enable_point_level = Tangerine365\lib\Get::req('enable_point_level', DOTY_STRING, 'false');
                $course_level = Tangerine365\lib\Get::req('course_level', DOTY_STRING, 1);
                $enable_course_level = Tangerine365\lib\Get::req('enable_course_level', DOTY_STRING, 'false');
                $badge_level = Tangerine365\lib\Get::req('badge_level', DOTY_STRING, 1);
                $enable_badge_level = Tangerine365\lib\Get::req('enable_badge_level', DOTY_STRING, 'false');
                $enable_levels = Tangerine365\lib\Get::req('enable_levels', DOTY_STRING, 'false');
                $requestData[$tab_name] = [
                    'point_level' => $point_level,
                    'enable_point_level' => $enable_point_level,
                    'course_level' => $course_level,
                    'enable_course_level' => $enable_course_level,
                    'badge_level' => $badge_level,
                    'enable_badge_level' => $enable_badge_level
                ];
                $requestData['global'] = ['enable_levels' => $enable_levels];
                break;
            case 'leaderboard':
                $enable_leaderboard = Tangerine365\lib\Get::req('enable_leaderboard', DOTY_STRING, 'false');
                $show_levels = Tangerine365\lib\Get::req('show_levels', DOTY_STRING, 'false');
                $show_points = Tangerine365\lib\Get::req('show_points', DOTY_STRING, 'false');
                $show_badges = Tangerine365\lib\Get::req('show_badges', DOTY_STRING, 'false');
                $requestData['global'] = [
                    'enable_leaderboard' => $enable_leaderboard,
                    'show_levels' => $show_levels,
                    'show_points' => $show_points,
                    'show_badges' => $show_badges
                ];
                break;
            default:
        }

        $res = $this->model->insertOrUpdateSettings($requestData);

        if ($res) {
            Events::trigger('core.logger.activitylog', [
                'action' => "$tab_name Gamification Update",
                'details' => "$tab_name Changes: <br>" .
                    "An update has been made on $tab_name gamification Setting <br>",
                'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
                'other_info' => ''
            ]);
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=' . $tab_name . '&res=ok');
        } else {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=' . $tab_name . '&res=err');
        }

    }

    public function updatebadge()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        require_once \Tangerine365\lib\Tangerine365::inc(_lib_ . '/lib.upload.php');

        $badgeid = $this->requestObj['badgeid'];
        $badgetype = $this->requestObj['badgetype'];
        $badgetitle = $this->requestObj['badgetitle'];
        $badgefile = $_FILES['badgefile'] ?? null;

        $badgeDetail = $this->model->getBadges($badgeid);
        $currentBadgeFileName = $badgeDetail['filename'] ?? "";

        $path = str_replace('\\', '/', _files_ . '/tiga/badges/' . strtolower($badgetype) . "/");
        if (!is_dir($path)) {
            mkdir($path, 0777, true);
        }

        $extension = $badgefile && !empty($badgefile['name'])
            ? pathinfo($badgefile['name'], PATHINFO_EXTENSION)
            : pathinfo($currentBadgeFileName, PATHINFO_EXTENSION);

        $newBaseName = strtolower(str_replace(' ', '_', $badgetitle));

        $saveFile = $currentBadgeFileName;

        if ($badgefile && is_uploaded_file($badgefile['tmp_name'])) {
            if (!in_array(strtolower($extension), ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)
                || \Validator::uploadRejection($badgefile['tmp_name'], $badgefile['name']) !== null) {
                Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=customize&res=err');
            }
            $timestamp = time();
            $saveFile = "{$newBaseName}_{$timestamp}.{$extension}";
            $fullPath = $path . $saveFile;

            // Delete old file if exists
            if (!empty($currentBadgeFileName) && file_exists($path . $currentBadgeFileName)) {
                @unlink($path . $currentBadgeFileName);
            }

            if (!move_uploaded_file($badgefile['tmp_name'], $fullPath)) {
                Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=customize&res=err');
            }
        }

        $requestData = [
            'id' => $badgeid,
            'title' => $badgetitle,
            'filename' => $saveFile,
        ];

        $res = $this->model->updateBadge($requestData);

        Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=customize&res=' . ($res ? 'ok' : 'err'));
    }

    public function resetbadge()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $badgeId = (int)($_GET['id'] ?? 0);
        $badgeType = strtolower(trim($_GET['type'] ?? ''));

        if (!$badgeId || !$badgeType) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=customize&res=err');
            return;
        }

        $badgeDetail = $this->model->getBadges($badgeId);
        $currentBadgeFile = $badgeDetail['filename'] ?? '';

        $path = str_replace('\\', '/', _files_ . '/tiga/badges/' . $badgeType . '/');

        if (!empty($currentBadgeFile) && file_exists($path . $currentBadgeFile)) {
            unlink($path . $currentBadgeFile);
        }

        // Update DB to remove custom file and use default
        $this->model->updateBadge([
            'id' => $badgeId,
            'filename' => '',
        ]);

        Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=customize&res=reset_ok');
    }

    public function gamificationHandler($requestData)
    {
        if (empty($requestData) || !isset($requestData['action'])) {
            return;
        }

        $action = $badgeType = $requestData['action'];
        $userIdst = $requestData['userIdst'] ?? '';
        if (empty($userIdst)) {
            $curUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
            $userIdst = $curUser->getIdSt();
        } else {
            $user = $this->acl_man->getUser($userIdst, null);
            $curUser = new \Tangerine365\lib\Tangerine365User($user[1]);
        }

        switch ($action) {
            case 'login':
                //assign point based on last login
                $lastLoginTime = $requestData['lastEnter'] ?? $curUser->getLastEnter($userIdst);
                if (date('Y-m-d', strtotime($lastLoginTime)) !== date('Y-m-d')) {
                    $pointData = [
                        'user_idst' => $userIdst,
                        'type' => 'login'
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
                        'user_idst' => $userIdst,
                        'type' => 'course',
                        'last_course_id' => $courseId,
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
                        'user_idst' => $userIdst,
                        'type' => 'certificate',
                        'last_certificate_id' => $certificateId,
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
                        'user_idst' => $userIdst,
                        'type' => 'test',
                        'last_test_id' => $testId,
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
                    'user_idst' => $userIdst,
                    'type' => 'discussion',
                    'last_discussion_id' => $discussionId,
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
                        'user_idst' => $userIdst,
                        'type' => 'competence',
                        'last_competence_id' => $competenceId,
                    ];
                    $this->model->setPoint($pointData);
                }
                break;
            default:
        }

        //Upgrade user level
        $this->assignUserBadge($userIdst, $badgeType);
        $this->upgradeUserLevel($userIdst);

    }

    public function assignUserBadge($userIdst, $badgeType)
    {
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
        $badge_type = $typeMap[$badgeType];
        $badgeTypeName = "{$badgeType}_badge";
        $badgeEnabled = $this->model->getSettings('global', 'enable_badges') ?? false;
        $badgeTypeEnabled = $this->model->getSettings('badges', $badgeTypeName) ?? false;
        if ($badgeEnabled && $badgeTypeEnabled) {
            $this->model->assignUserBadge($userIdst, $badge_type, $threshold);
        }
    }

    public function upgradeUserLevel($userIdst, $year_received = null)
    {
        if (empty($userIdst)) {
            return false;
        }
        $year_received = $year_received ?? date('Y');

        $levelEnabled = $this->getSettings('global', 'enable_levels') ?? false;

        if (!$levelEnabled) {
            return false;
        }

        $result = $this->model->handleUserLevelUpgrade($userIdst, $year_received);

        return $result;
    }

    public function getTigaImagePath()
    {
        return Tangerine365\lib\Get::abs_path('') . _folder_plugins_ . '/Tiga/Features/appLms/admin/views/tiga/images/';
    }

    public function getGamificationDashboardGui()
    {
        $userIdst = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $user = $this->acl_man->getUser($userIdst, null);

        $fullname = ucwords($user[2] . ' ' . $user[3]);

        $userPointRecord = $this->model->getPoints($userIdst);
        $userLevelRec = $this->model->getUserLevel($userIdst);
        $pointRecs = $this->model->getSettings('points');

        $output = [
            'fullname' => $fullname,
            'coursesCount' => $this->model->getUserCompletedCourseCount($userIdst),//$userPointRecord['course_counts'],
            'certificatesCount' => $this->model->getUserCertificatesCount($userIdst), //$userPointRecord['certificate_counts'],
            'totalPoints' => $this->model->getTotalUserPoints($userIdst),
            'badgesCount' => $this->model->getUserBadgeCount($userIdst),
            'userLevel' => $userLevelRec['user_level'], //$this->model->getNumberOrdinal($userLevelRec['user_level']),
            'pointLeadersBoard' => $this->model->getPointLeadersBoard($userIdst),
            'pointRecs' => $pointRecs,
            'levelLeadersBoard' => $this->model->getLevelLeadersBoard(),
            'levelRecs' => $this->model->getSettings('levels'),
            'badgeLeadersBoard' => $this->model->getBadgeLeadersBoard(),
            'imagePath' => $this->getTigaImagePath(),
            'tigaViewPath' => $this->viewPath() . "/tiga",
            'tigaView' => 'tigadashboard.html.twig'
        ];

        return $output;
    }

    public function mybadges()
    {
        $userIdst = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        // var_dump("My Badges Collection");

        $badges = $this->model->getUserBadge($userIdst);
        $params = $this->buildBadgePage($badges);
        $this->render('tigauserbadges', $params);
    }

    /** A text of the badge page from the Language management (module badges), with the English text as fallback. */
    private function badgeText(string $key, string $english, array $replace = []): string
    {
        $text = Lang::t($key, 'badges', [], false, $english);
        if ($text === '' || $text === $key) {
            $text = $english;
        }

        return $replace ? strtr($text, $replace) : $text;
    }

    /** Groups, totals, progress and hover texts of the My Badge Collection page. */
    private function buildBadgePage(array $badges): array
    {
        $groups = [
            'activity' => ['Activity badges', 'flame', 'Awarded for logging in to the platform.'],
            'learning' => ['Learning badges', 'graduation-cap', 'Awarded for completing courses.'],
            'certification' => ['Certification badges', 'award', 'Awarded for obtaining certifications.'],
            'test' => ['Test badges', 'file-check', 'Awarded for passing tests.'],
            'communication' => ['Communication badges', 'message-circle', 'Awarded for taking part in discussions (topics and comments).'],
        ];
        $sections = [];
        $earnedAll = 0;
        $totalAll = 0;
        foreach ($badges as $type => $list) {
            $def = $groups[$type] ?? [ucfirst((string) $type) . ' badges', 'badge-check', ''];
            $earned = 0;
            $nextFound = false;
            $items = [];
            foreach ($list as $badge) {
                $has = !empty($badge['user_has_badge']);
                $desc = (string) $badge['description'];
                $tags = ['{title}' => $badge['title'], '{what}' => $desc];
                $isNext = false;
                if ($has) {
                    ++$earned;
                    $hover = $this->badgeText('_BADGE_HOVER_EARNED', '{title}: you earned this badge for {what}.', $tags);
                } elseif (!$nextFound) {
                    $nextFound = $isNext = true;
                    $hover = $this->badgeText('_BADGE_HOVER_NEXT', '{title}: your next goal in this group. Reach {what} to earn it.', $tags);
                } else {
                    $hover = $this->badgeText('_BADGE_HOVER_LOCKED', '{title}: not earned yet. It is awarded for {what}.', $tags);
                }
                $items[] = [
                    'title' => $badge['title'],
                    'description' => $desc,
                    'path' => $badge['badgepath'],
                    'has' => $has,
                    'next' => $isNext,
                    'hover' => $hover,
                ];
            }
            $total = count($items);
            $earnedAll += $earned;
            $totalAll += $total;
            $sections[] = [
                'type' => $type,
                'label' => $this->badgeText('_BADGE_GROUP_' . strtoupper((string) $type), $def[0]),
                'icon' => $def[1],
                'hover' => $this->badgeText('_BADGE_GROUPDESC_' . strtoupper((string) $type), $def[2]),
                'earned' => $earned,
                'total' => $total,
                'percent' => $total ? (int) round($earned * 100 / $total) : 0,
                'line' => $this->badgeText('_BADGE_OF_LINE', '{earned} of {total} earned', ['{earned}' => (string) $earned, '{total}' => (string) $total]),
                'badges' => $items,
            ];
        }

        $tags = fn (int $e, int $t) => ['{earned}' => (string) $e, '{total}' => (string) $t];

        return [
            'sections' => $sections,
            'earnedAll' => $earnedAll,
            'totalAll' => $totalAll,
            'percentAll' => $totalAll ? (int) round($earnedAll * 100 / $totalAll) : 0,
            'year' => date('Y'),
            'texts' => [
                'title' => $this->badgeText('_BADGE_TITLE', 'My Badge Collection'),
                'intro' => $this->badgeText('_BADGE_INTRO', 'Badges are awarded for what you do on the platform. They are counted for {year}.', ['{year}' => date('Y')]),
                'total' => $this->badgeText('_BADGE_TOTAL', '{earned} of {total} badges earned', $tags($earnedAll, $totalAll)),
                'dashboard' => $this->badgeText('_BADGE_DASHBOARD', 'Dashboard'),
                'earned' => $this->badgeText('_BADGE_EARNED', 'Earned'),
                'locked' => $this->badgeText('_BADGE_LOCKED', 'Not earned yet'),
                'next' => $this->badgeText('_BADGE_NEXT', 'Next goal'),
                'download' => $this->badgeText('_BADGE_DOWNLOAD', 'Download'),
                'downloadHover' => $this->badgeText('_BADGE_DOWNLOAD_HOVER', 'Save this badge as an image'),
                'complete' => $this->badgeText('_BADGE_COMPLETE', 'All badges of this group earned'),
                'empty' => $this->badgeText('_BADGE_EMPTY', 'There are no badges yet.'),
            ],
        ];
    }

    public function create_notification()
    {
        $msg_code = Tangerine365\lib\Get::req('msg_code', DOTY_ALPHANUM, '');
        $msg = '';
        if (!empty($msg_code)) {
            if ($msg_code == 'title_empty') {
                $msg = 'Title cannot be empty';
            } elseif ($msg_code == 'event_empty') {
                $msg = 'Event cannot be empty';
            } elseif ($msg_code == 'body_empty') {
                $msg = 'Body cannot be empty';
            }
        }
        switch (Tangerine365\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'ok':
                UIFeedback::info(!empty($msg) ? $msg : Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
                break;
            case 'err':
                UIFeedback::error(!empty($msg) ? $msg : Lang::t('_OPERATION_FAILURE', 'standard'));
                break;
        }

        $usersList = $this->model->getUsersList();
        $courseList = $this->model->getCourseList();
        $params = [
            'userslist' => $usersList,
            'courselist' => $courseList
        ];
        $this->render('notificationform', $params);
    }

    public function edit_notification()
    {
        $id = $this->queryString['id'];
        if (empty($id)) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=notification');
            return;
        }
        $msg_code = Tangerine365\lib\Get::req('msg_code', DOTY_ALPHANUM, '');
        $msg = '';
        if (!empty($msg_code)) {
            if ($msg_code == 'title_empty') {
                $msg = 'Title cannot be empty';
            } elseif ($msg_code == 'event_empty') {
                $msg = 'Event cannot be empty';
            } elseif ($msg_code == 'body_empty') {
                $msg = 'Body cannot be empty';
            }
        }
        switch (Tangerine365\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'ok':
                UIFeedback::info(!empty($msg) ? $msg : Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
                break;
            case 'err':
                UIFeedback::error(!empty($msg) ? $msg : Lang::t('_OPERATION_FAILURE', 'standard'));
                break;
        }

        $usersList = $this->model->getUsersList();
        $courseList = $this->model->getCourseList();
        $notifydata = $this->model->getnotifications($id);
        $params = [
            'userslist' => $usersList,
            'courselist' => $courseList,
            'action' => 'edit',
            'notifydata' => $notifydata
        ];
        $this->render('notificationform', $params);
    }

    public function savenotification()
    {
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
            Util::jump_to('index.php?r=alms/tiga/create_notification&res=err&msg_code=' . $msg_code);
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
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=notification&res=ok');
        } else {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=notification&res=err');
        }
    }

    public function delete_notification()
    {
        $id = $this->queryString['id'];
        if (empty($id)) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=notification');
            return;
        }
        $res = $this->model->deleteNotification($id);
        // var_dump($res);exit;
        if ($res) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=notification&res=ok');
        } else {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=notification&res=err');
        }
    }

    public function getnotifications()
    {
        return $this->model->getnotifications();
    }

//POLLS
    public function create_poll()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $this->parseMessage();

        $params = [];
        $this->render('pollform', $params);
    }

    public function edit_poll()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $pollid = $this->queryString['pollid'];

        if (empty($pollid)) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=polls');
            return;
        }

        $this->parseMessage();

        $polldata = $this->model->getPoll($pollid, true);
        $params = [
            'action' => 'edit',
            'polldata' => $polldata
        ];
        $this->render('pollform', $params);
    }

    public function savepoll()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $pollid = isset($this->requestObj['pollid']) ? $this->requestObj['pollid'] : null;
        $question = $this->requestObj['question'];
        $startdate = isset($this->requestObj['startdate']) ? new DateTime($this->requestObj['startdate']) : null;
        $enddate = isset($this->requestObj['enddate']) ? new DateTime($this->requestObj['enddate']) : null;

        // Swap startdate and enddate if startdate is greater than enddate
        if ($startdate && $enddate && $startdate > $enddate) {
            $temp = $startdate;
            $startdate = $enddate;
            $enddate = $temp;
        }

        $startdate = $startdate ? $startdate->format('Y-m-d H:i:s') : null;
        $enddate = $enddate ? $enddate->format('Y-m-d H:i:s') : null;

        // Get current date and time
        $currentDateTime = new DateTime('now');
        $currentDateTime = $currentDateTime->format('Y-m-d H:i:s');

        $status = isset($this->requestObj['status']) ? $this->requestObj['status'] : 0;
        //Determine the status if not already set to completed
        if ($status != 2) {
            if ($currentDateTime < $startdate) {
                $status = 0; // Pending
            } elseif ($currentDateTime >= $startdate && $currentDateTime <= $enddate) {
                $status = 1; // In-progress
            } else {
                $status = 2; // Completed
            }
        }

        $option_texts = isset($this->requestObj['option_text']) ? $this->requestObj['option_text'] : [];
        $created_by = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        $msg_code = '';

        if (empty($question)) {
            $msg_code = 'quest_empty';
        } elseif (empty($option_texts)) {
            $msg_code = 'opts_empty';
        }

        if (!empty($msg_code)) {
            $redirectUrl = $pollid ? 'index.php?r=alms/tiga/edit_poll&pollid=' . $pollid : 'index.php?r=alms/tiga/create_poll';
            Util::jump_to($redirectUrl . '&res=err&msg_code=' . $msg_code);
        }

        $res = $this->model->savepoll($pollid, $question, $startdate, $enddate, $status, $option_texts, $created_by);
        if($res){
            $action = ($pollid) ? "Poll Update" : "Poll Creation";
            $this->model->triggerEvent($action, $pollid, $question);
        }
        $msg_code = $pollid ? ($res ? 'pollupd_ok' : 'pollupd_err') : ($res ? 'pollcreate_ok' : 'pollcreate_err');
        Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=polls&res=' . ($res ? 'ok' : 'err') . '&msg_code=' . $msg_code);
    }

    public function clone_poll()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $pollid = $this->queryString['pollid'];
        if (empty($pollid)) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=polls');
            return;
        }
        $created_by = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        $res = $this->model->clonePoll($pollid, $created_by);
        if ($res) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=polls&msg_code=pollclone_ok');
        } else {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=polls&msg_code=pollclone_err');
        }
    }

    public function delete_poll()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $pollid = $this->queryString['pollid'];
        if (empty($pollid)) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=polls');
            return;
        }
        $res = $this->model->deletePoll($pollid);
        if ($res) {
            $poll_title = $this->model->getItemText($pollid, "poll");
            $this->model->triggerEvent("Poll Deletion", $pollid, $poll_title);
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=polls&msg_code=polldel_ok');
        } else {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=polls&msg_code=polldel_err');
        }
    }

    public function poll_report()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $this->parseMessage();

        $pollid = $this->queryString['pollid'];

        if (empty($pollid)) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=polls');
            return;
        }

        $pollreport = $this->model->getPollVotes($pollid);

        $params = [
            'polldata' => $pollreport
        ];
        $this->render('pollreport', $params);
    }

    public function getPoll($pollId = null, $includeOptions = false, $limit = null)
    {
        return $this->model->getPoll($pollId, $includeOptions, $limit);
    }

    public function save_pollvote()
    {
        $this->parseMessage();

        $userId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $pollId = isset($this->requestObj['pollId']) ? $this->requestObj['pollId'] : null;
        $optionId = isset($this->requestObj['optionId']) ? $this->requestObj['optionId'] : null;

        if (empty($userId) || empty($pollId) || empty($optionId)) {
            $response = ['success' => false, 'message' => 'Insufficient data provied'];
            echo $this->json->encode($response);
            return;
        }

        // Save the vote
        $result = $this->model->saveVote($userId, $pollId, $optionId);

        // Prepare response
        if ($result) {
            $pollreport = $this->model->getPollVotes($pollId);
            $response = ['success' => true, 'message' => 'Vote saved successfully', 'pollreport' => $pollreport];
        } else {
            $response = ['success' => false, 'message' => 'User has already voted or failed to save vote'];
        }

        echo $this->json->encode($response);
        exit;
    }

    public function updatePollStatuses()
    {
        $this->model->updatePollStatuses();
    }

    public function reset_pollvotes()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $pollid = $this->queryString['pollid'];
        if (empty($pollid)) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=polls');
            return;
        }
        $res = $this->model->resetPollVotes($pollid);
        if ($res) {
            $poll_title = $this->model->getItemText($pollid, "poll");
            $this->model->triggerEvent("Poll Reset", $pollid, $poll_title);
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=polls&res=ok');
        } else {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=polls&res=err');
        }
    }

    public function parseMessage()
    {
        $msg_code = Tangerine365\lib\Get::req('msg_code', DOTY_ALPHANUM, '');
        $msg = '';

        // Define message mapping
        $messages = [
            'title_empty' => 'Title cannot be empty',
            'quest_empty' => 'Question cannot be empty',
            'opts_empty' => 'Options cannot be empty',
            'pollcreate_ok' => 'Poll saved successfully',
            'pollcreate_err' => 'An error occurred while creating poll',
            'pollupd_ok' => 'Poll updated successfully',
            'pollupd_err' => 'An error occurred while updating poll',
            'polldel_ok' => 'Poll deleted successfully',
            'polldel_err' => 'An error occurred while deleting poll',
            'assign_ok' => 'Users assigned successfully!',
            'assign_err' => 'There was an error while assigning users',
            'reset_ok' => 'Badge reset successfully — default badge restored.',
            'reset_err' => 'An error occurred while resetting badge.',
            'quizcreate_ok' => 'Quiz created successfully',
            'quizcreate_err' => 'AN error occurred while creating quiz',
            'passmark_exceeded' => 'Passmark should be between 0 and 100',
        ];

        // Set message based on msg_code
        if (isset($messages[$msg_code])) {
            $msg = $messages[$msg_code];
        }

        // Determine the result if $res is not set
        $res = Tangerine365\lib\Get::req('res', DOTY_ALPHANUM, '');
        if (empty($res) && !empty($msg_code)) {
            $res = strpos($msg_code, '_err') !== false ? 'err' : 'ok';
        }

        // Provide feedback based on result
        switch ($res) {
            case 'ok':
                UIFeedback::info(!empty($msg) ? $msg : Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
                break;
            case 'err':
                UIFeedback::error(!empty($msg) ? $msg : Lang::t('_OPERATION_FAILURE', 'standard'));
                break;
        }
    }

    public function create_quiz()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $this->parseMessage();

        $params = [];
        $this->render('quizform', $params);
    }

    public function edit_quiz()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $quizid = $this->queryString['quizid'];

        if (empty($quizid)) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=quiz');
            return;
        }

        $this->parseMessage();

        $quizdata = $this->model->getQuiz($quizid, true);
        $params = [
            'action' => 'edit',
            'quizdata' => $quizdata
        ];
        $this->render('quizform', $params);
    }

    public function savequiz()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $quizid = isset($this->requestObj['quizid']) ? $this->requestObj['quizid'] : null;
        $title = $this->requestObj['title'];
        $description = $this->requestObj['description'] ?? '';
        $pass_mark = $this->requestObj['pass_mark'] ?? '';
        $point_incentive = $this->requestObj['point_incentive'] ?? '';
        $startdate = isset($this->requestObj['startdate']) ? new DateTime($this->requestObj['startdate']) : null;
        $startdate = isset($this->requestObj['startdate']) ? new DateTime($this->requestObj['startdate']) : null;
        $enddate = isset($this->requestObj['enddate']) ? new DateTime($this->requestObj['enddate']) : null;

        // Swap startdate and enddate if startdate is greater than enddate
        if ($startdate && $enddate && $startdate > $enddate) {
            $temp = $startdate;
            $startdate = $enddate;
            $enddate = $temp;
        }

        $startdate = $startdate ? $startdate->format('Y-m-d H:i:s') : null;
        $enddate = $enddate ? $enddate->format('Y-m-d H:i:s') : null;

        // Get current date and time
        $currentDateTime = new DateTime('now');
        $currentDateTime = $currentDateTime->format('Y-m-d H:i:s');

        $status = isset($this->requestObj['status']) ? $this->requestObj['status'] : 0;

        //Determine the status if not already set to completed
        if (empty($quizid)) {
            $quiz_action = "Quiz Creation";
            $status = 3;
        } else {
            $quiz_action = "Quiz Update";
            if($status != 2){
                $status = $this->model->determineQuizStatus($quizid);
            }
        }

        $created_by = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        $msg_code = '';

        if (empty($title)) {
            $msg_code = 'title_empty';
        }

        if (!empty($msg_code)) {
            $redirectUrl = $quizid ? 'index.php?r=alms/tiga/edit_quiz&quizid=' . $quizid : 'index.php?r=alms/tiga/create_quiz';
            Util::jump_to($redirectUrl . '&res=err&msg_code=' . $msg_code);
        }
        if($pass_mark < 0 || $pass_mark > 100){
            $redirectUrl = $quizid ? 'index.php?r=alms/tiga/edit_quiz&quizid=' . $quizid : 'index.php?r=alms/tiga/create_quiz';
            Util::jump_to($redirectUrl . '&res=err&msg_code=passmark_exceeded');
        }

        $res = $this->model->savequiz($quizid, $title, $description, $pass_mark, $point_incentive, $startdate, $enddate, $status, $created_by);
        $msg_code = $quizid ? ($res ? 'quizupd_ok' : 'quizupd_err') : ($res ? 'quizcreate_ok' : 'quizcreate_err');
        // Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=quiz&res=' . ($res ? 'ok' : 'err') . '&msg_code=' . $msg_code);

        if ($res) {
            $this->model->triggerEvent($quiz_action, $quizid, $title);
            Util::jump_to('index.php?r=alms/tiga/manage_questions&quizid=' . $res . '&res=ok&msg_code=' . $msg_code);
        } else {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=quiz&res=err&msg_code=' . $msg_code);
        }

    }

    public function getQuiz($quizId = null, $includeQuestions = false, $limit = null)
    {
        return $this->model->getQuiz($quizId, $includeQuestions, $limit);
    }

    public function cloneQuiz()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $quizid = $this->queryString['quizid'];
        if (empty($quizid)) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=quiz');
            return;
        }
        $created_by = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

        $res = $this->model->cloneQuiz($quizid, $created_by);
        if ($res) {
            $quiz_title = $this->model->getItemText($quizid, "quiz");
            $this->model->triggerEvent("Quiz Clone", $quizid, $quiz_title);
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=quiz&msg_code=quizclone_ok');
        } else {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=quiz&msg_code=quizclone_err');
        }
    }

    public function delete_quiz()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $quizid = $this->queryString['quizid'];
        if (empty($quizid)) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=quiz');
            return;
        }
        $res = $this->model->deleteQuiz($quizid);
        if ($res) {
            $quiz_title = $this->model->getItemText($quizid, "quiz");
            $this->model->triggerEvent("Quiz Deletion", $quizid, $quiz_title);
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=quiz&msg_code=quizdel_ok');
        } else {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=quiz&msg_code=quizdel_err');
        }
    }

    public function reset_quizscore()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $quizid = $this->queryString['quizid'];
        if (empty($quizid)) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=quiz');
            return;
        }
        $res = $this->model->resetQuizScore($quizid);
        if ($res) {
            $quiz_title = $this->model->getItemText($quizid, "quiz");
            $this->model->triggerEvent("Quiz Reset", $quizid, $quiz_title);
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=quiz&quizreset=ok');
        } else {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=quiz&quizreset=err');
        }
    }

    public function manage_questions()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $this->parseMessage();

        //$this->generateRandomQuestionsAndOptions();

        $quizid = $this->queryString['quizid'];

        if (empty($quizid)) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=quiz');
            return;
        }

        $quizQuuestions = $this->model->getQuiz($quizid, true);

        $params = [
            'quizdata' => $quizQuuestions
        ];
        $this->render('questions_list', $params);
    }

    public function add_question()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $quizid = $this->queryString['quizid'];

        if (empty($quizid)) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=quiz');
            return;
        }

        $this->parseMessage();

        $quizdata = $this->model->getQuiz($quizid, true);
        $params = [
            'quizdata' => $quizdata
        ];
        $this->render('questionform', $params);
    }

    public function edit_question()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $quizid = $this->queryString['quizid'];
        $qid = $this->queryString['qid'];

        if (empty($quizid) || empty($qid)) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=quiz');
            return;
        }

        $this->parseMessage();

        $quizdata = $this->model->getQuiz($quizid, false);
        $questiondata = $this->model->getQuestion($qid, true);
        $params = [
            'action' => 'edit',
            'quizdata' => $quizdata,
            'questiondata' => $questiondata
        ];
        $this->render('questionform', $params);
    }


    public function save_question()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $quizId = $this->requestObj['quizid'];
        $questionId = isset($this->requestObj['qid']) ? $this->requestObj['qid'] : null;
        $question = $this->requestObj['question'];
        $option_texts = isset($this->requestObj['option_text']) ? $this->requestObj['option_text'] : [];
        $correctOption = $this->requestObj['correct_option'];
        $question_type = 'SC';

        $msg_code = '';

        if (empty($question)) {
            $msg_code = 'quest_empty';
        } elseif (empty($option_texts)) {
            $msg_code = 'opts_empty';
        }
        if (empty($quizId)) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=quiz');
        }

        if (!empty($msg_code)) {
            $redirectUrl = $quizId ? 'index.php?r=alms/tiga/edit_question&quizid=' . $quizId . '&qid=' . $questionId : 'index.php?r=alms/tiga/add_question&quizid=' . $quizId;
            Util::jump_to($redirectUrl . '&res=err&msg_code=' . $msg_code);
        }


        $res = $this->model->saveQuestion($quizId, $questionId, $question, $question_type, $option_texts, $correctOption);
        $msg_code = $questionId ? ($res ? 'quizupd_ok' : 'quizupd_err') : ($res ? 'quizcreate_ok' : 'quizcreate_err');
        Util::jump_to('index.php?r=alms/tiga/manage_questions&quizid=' . $quizId . '&res=' . ($res ? 'ok' : 'err') . '&msg_code=' . $msg_code);
    }

    public function delete_question()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $quizid = $this->queryString['quizid'];
        $qid = $this->queryString['qid'];

        if (empty($qid) && !empty($quizid)) {
            Util::jump_to('index.php?r=alms/tiga/manage_questions&quizid=' . $quizid);
            return;
        } else if (empty($qid) && empty($quizid)) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=quiz');
            return;
        }

        if (empty($quizid)) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=quiz');
            return;
        }

        $this->parseMessage();

        $res = $this->model->deleteQuestion($qid);
        if ($res) {
            Util::jump_to('index.php?r=alms/tiga/manage_questions&quizid=' . $quizid . '&msg_code=quizdel_ok');
        } else {
            Util::jump_to('index.php?r=alms/tiga/manage_questions&quizid=' . $quizid . '&msg_code=quizdel_err');
        }
    }

    public function getPollToRender()
    {
        $userId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        return $this->model->getPollToRender($userId);
    }

    public function getQuizToRender()
    {
        $userId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        return $this->model->getQuizToRender($userId);
    }

    public function getItemToRender()
    {
        $userId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        return $this->model->getItemToRender($userId);
    }

    public function loadquiz()
    {
        $userId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $quizId = isset($this->requestObj['quizid']) ? $this->requestObj['quizid'] : null;
        $userQuiz = $this->model->loadUserQuiz($userId, $quizId);

        echo $this->json->encode($userQuiz);
        exit;

    }

    public function save_user_quiz()
    {
        $userId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $userQuizId = $this->requestObj['userQuizId'];
        $quizId = $this->requestObj['quizId'];
        $quizAnswers = $this->json->decode($this->requestObj['quizAnswers']);

        // Validate the data (you should implement your own validation logic)
        if (empty($userQuizId) || empty($quizId) || empty($quizAnswers)) {
            echo $this->json->encode(['success' => false, 'message' => 'Invalid input data.']);
            exit;
        }

        $resp = $this->model->saveQuizAnswers($userId, $quizId, $userQuizId, $quizAnswers);
        if ($resp) {
            $resp['trophy_image'] = $this->getTigaImagePath() . 'trophy.png';
            $resp['quizData'] = $this->getQuiz($quizId);
            $resp['dashboardUrl'] = Tangerine365\lib\Get::site_url() . _folder_lms_ . '/index.php?r=lms/mycourses/show&mycourses_tab=tb_dashboard&sop=unregistercourse';
        }

        echo $this->json->encode($resp);
        exit;
    }

    public function quiz_report()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
        $this->parseMessage();

        $quizid = $this->queryString['quizid'];

        if (empty($quizid)) {
            Util::jump_to('index.php?r=alms/tiga/gamification&active_tab=quiz');
            return;
        }

        $quizreport = $this->model->getQuizReport($quizid);

        $params = [
            'quizData' => $quizreport['quizData'] ?? [],
            'reportData' => $quizreport['record'] ?? [],
            'gmodel' => $this->model
        ];
        $this->render('quiz_report', $params);
    }

    public function getBadge($badgeId, $userIdst = null)
    {
        if (empty($badgeId)) {
            return [];
        }

        $userIdst = $userIdst ?: \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $debug = true;
        $user = $this->acl_man->getUser($userIdst, null);

        if ($this->model->userHasBadge($userIdst, $badgeId) || $debug) {
            return [
                'siteUrl' => Tangerine365\lib\Get::site_url(),
                'badgeData' => $this->model->getBadges($badgeId),
                'user_firstname' => $user['firstname'],
                'user_lastname' => $user['lastname'],
            ];
        }

        return [];
    }


    public function getGamificationDashboard()
    {
        return <<<HTML
        <!-- Control Sidebar -->
  <aside class="control-sidebar">

	<div class="rpanel-title"><span class="pull-right btn btn-circle btn-danger"><i class="ion ion-close text-white" data-toggle="control-sidebar"></i></span> </div>  <!-- Create the tabs -->
    <ul class="nav nav-tabs control-sidebar-tabs">
      <li class="nav-item"><a href="#control-sidebar-home-tab" data-bs-toggle="tab" class="active"><i class="mdi mdi-message-text"></i></a></li>
      <li class="nav-item"><a href="#control-sidebar-settings-tab" data-bs-toggle="tab"><i class="mdi mdi-playlist-check"></i></a></li>
    </ul>
    <!-- Tab panes -->
    <div class="tab-content">
      <!-- Home tab content -->
      <div class="tab-pane active" id="control-sidebar-home-tab">
          <div class="flexbox">
			<a href="javascript:void(0)" class="text-grey">
				<i class="ti-more"></i>
			</a>
			<p>Users</p>
			<a href="javascript:void(0)" class="text-end text-grey"><i class="ti-plus"></i></a>
		  </div>
		  <div class="lookup lookup-sm lookup-right d-none d-lg-block">
			<input type="text" name="s" placeholder="Search" class="w-p100">
		  </div>
          <div class="media-list media-list-hover mt-20">
			<div class="media py-10 px-0">
			  <a class="avatar avatar-lg status-success" href="#">
				<img src="../images/avatar/1.jpg" alt="...">
			  </a>
			  <div class="media-body">
				<p class="fs-16">
				  <a class="hover-primary" href="#"><strong>Tyler</strong></a>
				</p>
				<p>Praesent tristique diam...</p>
				  <span>Just now</span>
			  </div>
			</div>

			<div class="media py-10 px-0">
			  <a class="avatar avatar-lg status-danger" href="#">
				<img src="../images/avatar/2.jpg" alt="...">
			  </a>
			  <div class="media-body">
				<p class="fs-16">
				  <a class="hover-primary" href="#"><strong>Luke</strong></a>
				</p>
				<p>Cras tempor diam ...</p>
				  <span>33 min ago</span>
			  </div>
			</div>

			<div class="media py-10 px-0">
			  <a class="avatar avatar-lg status-warning" href="#">
				<img src="../images/avatar/3.jpg" alt="...">
			  </a>
			  <div class="media-body">
				<p class="fs-16">
				  <a class="hover-primary" href="#"><strong>Evan</strong></a>
				</p>
				<p>In posuere tortor vel...</p>
				  <span>42 min ago</span>
			  </div>
			</div>

			<div class="media py-10 px-0">
			  <a class="avatar avatar-lg status-primary" href="#">
				<img src="../images/avatar/4.jpg" alt="...">
			  </a>
			  <div class="media-body">
				<p class="fs-16">
				  <a class="hover-primary" href="#"><strong>Evan</strong></a>
				</p>
				<p>In posuere tortor vel...</p>
				  <span>42 min ago</span>
			  </div>
			</div>

			<div class="media py-10 px-0">
			  <a class="avatar avatar-lg status-success" href="#">
				<img src="../images/avatar/1.jpg" alt="...">
			  </a>
			  <div class="media-body">
				<p class="fs-16">
				  <a class="hover-primary" href="#"><strong>Tyler</strong></a>
				</p>
				<p>Praesent tristique diam...</p>
				  <span>Just now</span>
			  </div>
			</div>

			<div class="media py-10 px-0">
			  <a class="avatar avatar-lg status-danger" href="#">
				<img src="../images/avatar/2.jpg" alt="...">
			  </a>
			  <div class="media-body">
				<p class="fs-16">
				  <a class="hover-primary" href="#"><strong>Luke</strong></a>
				</p>
				<p>Cras tempor diam ...</p>
				  <span>33 min ago</span>
			  </div>
			</div>

			<div class="media py-10 px-0">
			  <a class="avatar avatar-lg status-warning" href="#">
				<img src="../images/avatar/3.jpg" alt="...">
			  </a>
			  <div class="media-body">
				<p class="fs-16">
				  <a class="hover-primary" href="#"><strong>Evan</strong></a>
				</p>
				<p>In posuere tortor vel...</p>
				  <span>42 min ago</span>
			  </div>
			</div>

			<div class="media py-10 px-0">
			  <a class="avatar avatar-lg status-primary" href="#">
				<img src="../images/avatar/4.jpg" alt="...">
			  </a>
			  <div class="media-body">
				<p class="fs-16">
				  <a class="hover-primary" href="#"><strong>Evan</strong></a>
				</p>
				<p>In posuere tortor vel...</p>
				  <span>42 min ago</span>
			  </div>
			</div>

		  </div>

      </div>
      <!-- /.tab-pane -->
      <!-- Settings tab content -->
      <div class="tab-pane" id="control-sidebar-settings-tab">
          <div class="flexbox">
			<a href="javascript:void(0)" class="text-grey">
				<i class="ti-more"></i>
			</a>
			<p>Todo List</p>
			<a href="javascript:void(0)" class="text-end text-grey"><i class="ti-plus"></i></a>
		  </div>
        <ul class="todo-list mt-20">
			<li class="py-15 px-5 by-1">
			  <!-- checkbox -->
			  <input type="checkbox" id="basic_checkbox_1" class="filled-in">
			  <label for="basic_checkbox_1" class="mb-0 h-15"></label>
			  <!-- todo text -->
			  <span class="text-line">Nulla vitae purus</span>
			  <!-- Emphasis label -->
			  <small class="badge bg-danger"><i data-lucide="clock"></i> 2 mins</small>
			  <!-- General tools such as edit or delete-->
			  <div class="tools">
				<i data-lucide="pencil"></i>
				<i data-lucide="trash-2"></i>
			  </div>
			</li>
			<li class="py-15 px-5">
			  <!-- checkbox -->
			  <input type="checkbox" id="basic_checkbox_2" class="filled-in">
			  <label for="basic_checkbox_2" class="mb-0 h-15"></label>
			  <span class="text-line">Phasellus interdum</span>
			  <small class="badge bg-info"><i data-lucide="clock"></i> 4 hours</small>
			  <div class="tools">
				<i data-lucide="pencil"></i>
				<i data-lucide="trash-2"></i>
			  </div>
			</li>
			<li class="py-15 px-5 by-1">
			  <!-- checkbox -->
			  <input type="checkbox" id="basic_checkbox_3" class="filled-in">
			  <label for="basic_checkbox_3" class="mb-0 h-15"></label>
			  <span class="text-line">Quisque sodales</span>
			  <small class="badge bg-warning"><i data-lucide="clock"></i> 1 day</small>
			  <div class="tools">
				<i data-lucide="pencil"></i>
				<i data-lucide="trash-2"></i>
			  </div>
			</li>
			<li class="py-15 px-5">
			  <!-- checkbox -->
			  <input type="checkbox" id="basic_checkbox_4" class="filled-in">
			  <label for="basic_checkbox_4" class="mb-0 h-15"></label>
			  <span class="text-line">Proin nec mi porta</span>
			  <small class="badge bg-success"><i data-lucide="clock"></i> 3 days</small>
			  <div class="tools">
				<i data-lucide="pencil"></i>
				<i data-lucide="trash-2"></i>
			  </div>
			</li>
			<li class="py-15 px-5 by-1">
			  <!-- checkbox -->
			  <input type="checkbox" id="basic_checkbox_5" class="filled-in">
			  <label for="basic_checkbox_5" class="mb-0 h-15"></label>
			  <span class="text-line">Maecenas scelerisque</span>
			  <small class="badge bg-primary"><i data-lucide="clock"></i> 1 week</small>
			  <div class="tools">
				<i data-lucide="pencil"></i>
				<i data-lucide="trash-2"></i>
			  </div>
			</li>
			<li class="py-15 px-5">
			  <!-- checkbox -->
			  <input type="checkbox" id="basic_checkbox_6" class="filled-in">
			  <label for="basic_checkbox_6" class="mb-0 h-15"></label>
			  <span class="text-line">Vivamus nec orci</span>
			  <small class="badge bg-info"><i data-lucide="clock"></i> 1 month</small>
			  <div class="tools">
				<i data-lucide="pencil"></i>
				<i data-lucide="trash-2"></i>
			  </div>
			</li>
			<li class="py-15 px-5 by-1">
			  <!-- checkbox -->
			  <input type="checkbox" id="basic_checkbox_7" class="filled-in">
			  <label for="basic_checkbox_7" class="mb-0 h-15"></label>
			  <!-- todo text -->
			  <span class="text-line">Nulla vitae purus</span>
			  <!-- Emphasis label -->
			  <small class="badge bg-danger"><i data-lucide="clock"></i> 2 mins</small>
			  <!-- General tools such as edit or delete-->
			  <div class="tools">
				<i data-lucide="pencil"></i>
				<i data-lucide="trash-2"></i>
			  </div>
			</li>
			<li class="py-15 px-5">
			  <!-- checkbox -->
			  <input type="checkbox" id="basic_checkbox_8" class="filled-in">
			  <label for="basic_checkbox_8" class="mb-0 h-15"></label>
			  <span class="text-line">Phasellus interdum</span>
			  <small class="badge bg-info"><i data-lucide="clock"></i> 4 hours</small>
			  <div class="tools">
				<i data-lucide="pencil"></i>
				<i data-lucide="trash-2"></i>
			  </div>
			</li>
			<li class="py-15 px-5 by-1">
			  <!-- checkbox -->
			  <input type="checkbox" id="basic_checkbox_9" class="filled-in">
			  <label for="basic_checkbox_9" class="mb-0 h-15"></label>
			  <span class="text-line">Quisque sodales</span>
			  <small class="badge bg-warning"><i data-lucide="clock"></i> 1 day</small>
			  <div class="tools">
				<i data-lucide="pencil"></i>
				<i data-lucide="trash-2"></i>
			  </div>
			</li>
			<li class="py-15 px-5">
			  <!-- checkbox -->
			  <input type="checkbox" id="basic_checkbox_10" class="filled-in">
			  <label for="basic_checkbox_10" class="mb-0 h-15"></label>
			  <span class="text-line">Proin nec mi porta</span>
			  <small class="badge bg-success"><i data-lucide="clock"></i> 3 days</small>
			  <div class="tools">
				<i data-lucide="pencil"></i>
				<i data-lucide="trash-2"></i>
			  </div>
			</li>
		  </ul>
      </div>
      <!-- /.tab-pane -->
    </div>
  </aside>
  <!-- /.control-sidebar -->
  <!-- Add the sidebar's background. This div must be placed immediately after the control sidebar -->
  <div class="control-sidebar-bg"></div>
HTML;
    }

    public function getTigaSwitch()
    {
        return <<<HTML
        <!-- Control Sidebar Toggle Button -->
          <li class="btn-group nav-item d-lg-inline-flex d-none">
              <a href="#" data-toggle="control-sidebar" title="Gamification" class="waves-effect waves-light nav-link full-screen">
                <i class="icon-Gamepad"><span class="path1"></span><span class="path2"></span></i>
            </a>
          </li>
        HTML;
    }

    public function createDefaultTigaBadgesForTenant($tenantId)
    {
        return $this->model->createDefaultTigaBadgesForTenant($tenantId);
    }
}


