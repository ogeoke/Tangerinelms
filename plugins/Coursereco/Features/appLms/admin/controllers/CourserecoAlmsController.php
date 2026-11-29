<?php

/*
 * Emaillogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

class CourserecoAlmsController extends AlmsController
{
    public const mod_name = 'coursereco';

    protected $model;
    protected $queryString;
    protected $requestObj;

    protected $cssPath;
    protected $jsPath;
    protected $json;
    protected $acl_man;

    public function init()
    {
        $this->model = new CourserecoAlms();

        $this->requestObj = $this->request->request->all();

        $this->queryString = $this->request->query->all();
        $this->json = new Services_JSON();
        $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        $this->cssPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Coursereco/Features/appLms/admin/views/coursereco/coursereco.css?v=' . time();
        $this->jsPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Coursereco/Features/appLms/admin/views/coursereco/coursereco.js?v=' . time();
    }

    /**
     * Return the path to the views.
     *
     * @return string
     */
    public function viewPath()
    {
        return _plugins_ . '/Coursereco/Features/appLms/admin/views';
    }

    public function show()
    {
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        switch (Tangerine365\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'ok':
                UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
                break;
            case 'err':
                UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard'));
                break;
        }

        if (\Tangerine365\lib\Tangerine365::errorsExists()) {
            UIFeedback::error(\Tangerine365\lib\Tangerine365::getFormattedErrors(true));
        }

        $page = Tangerine365\lib\Get::req('page', DOTY_INT, 1);

        $recommeder = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $recommendations = $this->model->getRecommendations($recommeder, $page);

        $params = [
            'recommendations' => $recommendations['records'],
            'pagination' => $recommendations['pagination'],
        ];

        $this->render('show', $params);
    }

      public function recommend()
      {
        require_once _base_ . '/lib/lib.form.php';
        require_once _base_ . '/lib/lib.userselector.php';
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');

        $course_selector = new Selector_Course();
        $user_selector = new UserSelector();

        //Step info
        $step = Tangerine365\lib\Get::req('step', DOTY_INT, 1);

        $model = new SubscriptionAlms();

        if (isset($_POST['okselector']) || isset($_POST['next'])) {
          ++$step;
        }

        if (isset($_POST['back'])) {
          --$step;
        }

        if (isset($_POST['undo']) || isset($_POST['cancelselector'])) {
          $step = 0;
        }

        switch ($step) {
          case '0':
            Util::jump_to('index.php?r=alms/coursereco/show');
            break;

          case '1':

            //vedo la sessione
            if (isset($_POST['back'])) {
              $course_selector->parseForState($_POST);

              $course_selection = urlencode(Util::serialize($course_selector->getSelection()));

              $user_selector->addFormInfo(Form::getHidden('course_selection', 'course_selection', $course_selection));
            }

            $user_selector->show_user_selector = true;
            $user_selector->show_group_selector = false;
            $user_selector->show_orgchart_selector = false;
            $user_selector->show_fncrole_selector = false;

            if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
              require_once _base_ . '/lib/lib.preference.php';
              $adminManager = new AdminPreference();
              $admin_tree = $adminManager->getAdminTree(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
              $admin_users = $this->acl_man->getAllUsersFromIdst($admin_tree);

              $user_selector->setUserFilter('user', $admin_users);
              $user_selector->setUserFilter('group', $admin_tree);
            }

            if (isset($_GET['load'])) {
              $user_selector->resetSelection([]);
            }

            if (isset($_POST['user_selection'])) {
              $user_selector->resetSelection(Util::unserialize(urldecode($_POST['user_selection'])));
            }

            $user_selector->setUserFilter('exclude', [$this->acl_man->getAnonymousId(), \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()]);

            $this->render('recommend_1', ['user_selector' => $user_selector]);
            break;

          case '2':
            $id_cat = Tangerine365\lib\Get::req('id_cat', DOTY_INT, 0);

            if (isset($_POST['okselector'])) {
              $_selection = $user_selector->getSelection();
              $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
              $user_selected = $acl_man->getAllUsersFromSelection($_selection);

              if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
                require_once _base_ . '/lib/lib.preference.php';
                $adminManager = new AdminPreference();
                $admin_tree = $adminManager->getAdminTree(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
                $admin_users = $this->acl_man->getAllUsersFromIdst($admin_tree);

                $user_selected = array_intersect($user_selected, $admin_users);

                if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
                  $to_subscribe = count($user_selected);

                  $admin_pref = new AdminPreference();
                  $pref = $admin_pref->getAdminRules(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
                  if ($pref['admin_rules.limit_course_subscribe'] == 'on') {
                    $user_pref = new UserPreferences(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
                    $subscribed_count = $user_pref->getPreference('user_subscribed_count');
                    if ($subscribed_count + $to_subscribe > $pref['admin_rules.max_course_subscribe']) {
                      $this->render('invalid', [
                        'message' => Lang::t('_SUBSCRIBE_LIMIT_REACHED', 'subscribe'),
                        'back_url' => 'index.php?r=alms/coursereco/show',
                      ]);

                      return;
                    }
                  }
                }
              }

              if (count($user_selected) == 0) {
                Util::jump_to('index.php?r=alms/coursereco/recommend');
              }

              $model->setUserData(urlencode(Util::serialize($user_selected)));
            }
            $course_selector->parseForState($_POST);
            if (isset($_POST['course_selection'])) {
              $course_selector->resetSelection(Util::unserialize(urldecode($_POST['course_selection'])));
            } elseif (isset($_POST['okselector'])) {
              $course_selector->resetSelection([]);
            }

            $user_selection = (isset($_POST['user_selection']) ? $_POST['user_selection'] : $model->getUserData());

            $this->render('recommend_2', ['model' => $model, 'id_cat' => $id_cat, 'course_selector' => $course_selector, 'user_selection' => $user_selection]);
            break;

          case '3':
            $user_selection = $_POST['user_selection'];

            if (isset($_POST['course_selection'])) {
              $course_selection = $_POST['course_selection'];
            } else {
              $course_selector->parseForState($_POST);
              $course_selection = urlencode(Util::serialize($course_selector->getSelection()));
            }
            $user_selected = Util::unserialize(urldecode($user_selection));
            $course_selected = Util::unserialize(urldecode($course_selection));

            if (count($course_selected) == 0) {
                Util::jump_to('index.php?r=alms/coursereco/recommend');
              }

            $res = $this->model->addRecommendation(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $user_selected, $course_selected);


            Util::jump_to('index.php?r=alms/coursereco/show&res=' . ($res ? 'ok': 'err'));
            //End case 3
            break;
        }
      }

    public function delete()
    {
        $id = Tangerine365\lib\Get::req('id', DOTY_INT, '');

        $res = $this->model->deleteRecommendation($id);

        Util::jump_to("index.php?r=alms/coursereco/show&result=" . ($res ? 'ok' : 'err'));
    }

    public function bulk_delete()
    {
        $selected_ids = Tangerine365\lib\Get::req('selected_ids', DOTY_MIXED, []);

        $res = $this->model->deleteRecommendation($selected_ids);

        Util::jump_to("index.php?r=alms/coursereco/show&result=" . ($res ? 'ok' : 'err'));
    }

    public function getUserRecommendations(){
      return $this->model->getUserRecommendations(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
    }


    public function accept()
    {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');
        $recommendation_id = Tangerine365\lib\Get::req('id', DOTY_INT, []);

        $recommendation = $this->model->getRecommendationById($recommendation_id);

        if(empty($recommendation)){
          Util::jump_to("index.php?r=lms/mycourses/show");
          return;
        }

        $this->model->updateStatus($recommendation_id,'accepted');
        $id_user = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $id_course = $recommendation['course_id'];
        $subscribed = false;

        $formaCourse = new Tangerine365Course($id_course);

        require_once _lms_ . '/admin/models/SubscriptionAlms.php';
        $model = new SubscriptionAlms($id_course);

        $course_info = $model->getCourseInfoForSubscription();
        $userinfo = $this->acl_man->getUser($id_user, false);

        $level_idst = $formaCourse->getCourseLevel($id_course);

        if (count($level_idst) == 0 || $level_idst[1] == '') {
            $level_idst = Tangerine365Course::createCourseLevel($id_course);
        }

        $waiting = $course_info['subscribe_method'] == 1; // need approval

        $userlevel_subscrip = $this->get_userlevel_subscription($id_user);    //UG

        $this->acl_man->addToGroup($level_idst[$userlevel_subscrip], $id_user);    //UG

        if ($model->subscribeUser($id_user, $userlevel_subscrip, $waiting, false, false, $overbooking)) {        //UG
            $res['success'] = true;
            $res['new_status_code'] = '';

            if ($waiting !== 1) {
               $subscribed = true;
            }

            $this->sendSubscriptionNotification($id_user, $id_course, $course_info, $userinfo, $waiting, $overbooking);
        }
        else {
            $this->acl_man->removeFromGroup($level_idst[3], $id_user);
            $this->model->updateStatus($recommendation_id,'pending');

        }

        if($subscribed){
            //redirect to the course
            Util::jump_to("index.php?modname=course&op=aula&idCourse=$id_course");
        }

        Util::jump_to("index.php?r=lms/mycourses/show");
    }

    public function get_userlevel_subscription($idu)
    {
        $level = 3;        // default subscription level = Student
        $reg_code = '';
        $reg_code = Tangerine365\lib\Get::cfg('registration_code_gu', '');
        if (Tangerine365\lib\Get::cfg('register_type_guestuser') && $reg_code != '') {
            $uma = new UsermanagementAdm();
            $array_folder = $uma->getFoldersFromCode($reg_code);
            $userfolders = $uma->getUserFoldersCode($idu);
            if (in_array($reg_code, $userfolders)) {
                // it's a guest user , register to guest level
                $level = 1;            // Guest user level subscription = Guest
            }
        }

        return $level;
    }


    public function sendSubscriptionNotification($id_user, $id_course, $course_info, $userinfo, $waiting, $overbooking){
            // message to user that is waiting
            require_once _base_ . '/lib/lib.eventmanager.php';

            $acl = \Tangerine365\lib\Tangerine365::getAcl();
            $acl_man = &$this->acl_man;

            $recipients = [];

            // get all admins
            $idst_group_admin = $acl->getGroupST(ADMIN_GROUP_ADMIN);
            $idst_admin = $acl_man->getGroupMembers($idst_group_admin);

            require_once _adm_ . '/lib/lib.adminmanager.php';

            foreach ($idst_admin as $id_admin) {
                $adminManager = new AdminManager();
                $acl_manager = &$acl_man;

                // st = organization, get all orgs related to the user
                $idst_associated = $adminManager->getAdminTree($id_admin);

                $array_user = $acl_manager->getAllUsersFromIdst($idst_associated);

                $array_user = array_unique($array_user);

                $control_user = array_search(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $array_user);
                if ($control_user === 0) {
                    $control_user = true;
                }

                $query = 'SELECT COUNT(*)'
                    . ' FROM ' . Tangerine365\lib\Get::cfg('prefix_fw') . '_admin_course'
                    . " WHERE idst_user = '" . $id_admin . "'"
                    . " AND type_of_entry = 'course'"
                    . ' AND id_entry in (-1,0,' . $id_course . ')';


                list($control_course) = sql_fetch_row(sql_query($query));

                $query = 'SELECT COUNT(*)'
                    . ' FROM ' . Tangerine365\lib\Get::cfg('prefix_fw') . '_admin_course'
                    . " WHERE idst_user = '" . $id_admin . "'"
                    . " AND type_of_entry = 'coursepath'"
                    . ' AND id_entry IN'
                    . ' ('
                    . ' SELECT id_path'
                    . ' FROM ' . Tangerine365\lib\Get::cfg('prefix_lms') . '_coursepath_courses'
                    . " WHERE id_item = '" . $id_course . "'"
                    . ' )';

                list($control_coursepath) = sql_fetch_row(sql_query($query));

                $query = 'SELECT COUNT(*)'
                    . ' FROM ' . Tangerine365\lib\Get::cfg('prefix_fw') . '_admin_course'
                    . " WHERE idst_user = '" . $id_admin . "'"
                    . " AND type_of_entry = 'catalogue'"
                    . ' AND id_entry IN'
                    . ' ('
                    . ' SELECT idCatalogue'
                    . ' FROM ' . Tangerine365\lib\Get::cfg('prefix_lms') . '_catalogue_entry'
                    . " WHERE idEntry = '" . $id_course . "'"
                    . ' )';

                list($control_catalogue) = sql_fetch_row(sql_query($query));

                if ($control_user && ($control_course || $control_coursepath || $control_catalogue)) {
                    $recipients[] = $id_admin;
                }
            }

            //also include course admins, teachers and moderators
            $sql = "SELECT idUser FROM learning_courseuser WHERE idCourse = $id_course AND (level = 6 OR level = 7)";
            $query = sql_query($sql);
            while ($row = sql_fetch_object($query)) {
                $recipients[] = $row->idUser;
            }

            //filter duplicate addresses
            $recipients = array_unique($recipients);

            $array_subst = [
                '[url]' => Tangerine365\lib\Get::site_url(),
                '[course]' => $course_info['name'],
                '[firstname]' => $userinfo[ACL_INFO_FIRSTNAME],
                '[lastname]' => $userinfo[ACL_INFO_LASTNAME],
                '[course_start_date]' => $course_info['date_begin'],
                '[course_end_date]' => $course_info['date_end'],
                '[userid]' => \Tangerine365\lib\Tangerine365::getAclManager()->relativeId($uinfo[ACL_INFO_USERID]),
            ];



            $msg_composer = new EventMessageComposer('subscribe', 'lms');
            if ($overbooking) {
                $subject_key = '_NEW_USER_OVERBOOKING_SUBSCRIBED_SUBJECT';
                $body_key = '_NEW_USER_OVERBOOKING_SUBSCRIBED_TEXT';

                $msg_composer->setSubjectLangText('email', $subject_key, false);
                $msg_composer->setBodyLangText('email', $body_key, $array_subst);

                $msg_composer->setSubjectLangText('sms', $subject_key . '_SMS', false);
                $msg_composer->setBodyLangText('sms', $body_key . '_SMS', $array_subst);
                createNewAlert('UserCourseInsertOverbooking', 'subscribe', 'insert', '1', 'User overbooked subscribed with moderation', $recipients, $msg_composer);
            }
            else {
                $description = 'User subscribed';
                if ($waiting) {
                    $description .= ' with moderation';
                    $subject_key = '_NEW_USER_SUBS_WAITING_SUBJECT';
                    $body_key = '_NEW_USER_SUBS_WAITING_TEXT';
                    $myevent = 'UserCourseInsertModerate';
                }
                else {
                    $subject_key = '_NEW_USER_SUBSCRIBED_SUBJECT_MODERATORS';
                    $body_key = '_NEW_USER_SUBSCRIBED_TEXT_MODERATORS';
                    $myevent = 'UserCourseInserted';
                    $res['subscribed'] = true;
                    $res['course_id'] = $id_course;

                    $this->model->sendAlert([$id_user], $course_info, 1);
                }

                $msg_composer->setSubjectLangText('email', $subject_key, false);
                $msg_composer->setBodyLangText('email', $body_key, $array_subst);

                $msg_composer->setSubjectLangText('sms', '_TO_NEW_USER_TEXT_SMS', false);
                $msg_composer->setBodyLangText('sms', '_TO_NEW_USER_TEXT_SMS', $array_subst);

                createNewAlert($myevent, 'subscribe', 'insert', '1', $description, $recipients, $msg_composer);
            }
    }

    public function reject(){
        $recommendation_id = Tangerine365\lib\Get::req('id', DOTY_INT, []);
        $res = $this->model->updateStatus($recommendation_id,'rejected');

        Util::jump_to("index.php?r=lms/mycourses/show");
    }

    public function remindTask()
    {
        $id = Tangerine365\lib\Get::req('id', DOTY_INT, null);

        if ($id === null) {
            Util::jump_to("index.php?r=alms/coursereco/show&result=err");
            return;
        }

        $res = $this->model->remindUser($id);

        Util::jump_to("index.php?r=alms/coursereco/show&result=" . ($res ? 'ok' : 'err'));
    }
}


