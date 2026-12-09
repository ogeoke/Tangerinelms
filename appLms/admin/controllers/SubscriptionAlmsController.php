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

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

class SubscriptionAlmsController extends AlmsController
{
  /** @var SubscriptionAlms */
  protected $model;
  protected $json;
  protected $acl_man;
  protected $id_course;
  protected $id_edition;
  protected $id_date;
  protected $data;
  protected $permissions;
  protected $db;
  protected $reached_max_user_subscribed = false;
  public string $link_classroom;
  public string $link_edition;
  public string $link_course;
  public string $link;

  public function init()
  {
    checkPerm('subscribe', false, 'course', 'lms');
    require_once _base_ . '/lib/lib.json.php';
    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.eventmanager.php');

    //Course info
    $this->id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);
    $this->id_edition = Tangerine365\lib\Get::req('id_edition', DOTY_INT, 0);
    $this->id_date = Tangerine365\lib\Get::req('id_date', DOTY_INT, 0);

    $this->model = new SubscriptionAlms($this->id_course, $this->id_edition, $this->id_date);
    $this->json = new \Services_JSON();
    $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    $this->db = \Tangerine365\db\DbConn::getInstance();

    $this->permissions = [
      'subscribe_course' => checkPerm('subscribe', true, 'course', 'lms'),
      'subscribe_coursepath' => checkPerm('subscribe', true, 'coursepath', 'lms'),
      'moderate' => checkPerm('moderate', true, 'course', 'lms'),
    ];

    $this->link = 'alms/subscription';
    $this->link_course = 'alms/course';
    $this->link_edition = 'alms/edition';
    $this->link_classroom = 'alms/classroom';

    $this->checkAdminLimit();
  }

  /**
   * Set the permissions and / or returns the check results.
   *
   * @return bool returns false if no other users can be subscribed
   */
  protected function checkAdminLimit()
  {
    $res = true;

    if ($this->reached_max_user_subscribed) {
      $res = false;
    } elseif (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
      $admin_pref = new AdminPreference();
      $pref = $admin_pref->getAdminRules(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
      /*
             * Array ( [admin_rules.direct_course_subscribe] => on
             * [admin_rules.direct_user_insert] => on
             * [admin_rules.limit_course_subscribe] => on
             * [admin_rules.limit_user_insert] => on
             * [admin_rules.max_course_subscribe] => 1
             * [admin_rules.max_user_insert] => 1 )
             */

      if ($pref['admin_rules.limit_course_subscribe'] == 'on') {
        $user_pref = new UserPreferences(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $subscribed_count = $user_pref->getPreference('user_subscribed_count');
        if ($subscribed_count >= $pref['admin_rules.max_course_subscribe']) {
          // $this->permissions['subscribe_course']=false;
          // $this->permissions['subscribe_coursepath']=false;
          $this->reached_max_user_subscribed = true;
          $res = false;
        }
      }
    }

    return $res;
  }

  /** @var array course descriptors already resolved for audit events in this request */
  private array $auditCourses = [];

  /**
   * Course descriptor for enrollment audit events (one lookup per course per request).
   */
  protected function auditCourse($id_course = null)
  {
    $id_course = (int)($id_course ?: $this->id_course);
    if (!isset($this->auditCourses[$id_course])) {
      require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');
      $this->auditCourses[$id_course] = \Tangerine365\lib\Audit\AuditLog::course($id_course, Man_Course::getCourseInfo($id_course) ?: []);
    }

    return $this->auditCourses[$id_course];
  }

  protected function currentEnrollmentStatus($id_user)
  {
    $row = sql_fetch_row(sql_query('SELECT status FROM %lms_courseuser WHERE idUser = ' . (int)$id_user . ' AND idCourse = ' . (int)$this->id_course));

    return $row ? $row[0] : null;
  }

  /**
   * Records a single field change on one user's enrollment in the current course.
   */
  protected function auditEnrollmentChange($id_user, $action, $eventType, $field, $label, $old, $new)
  {
    $this->auditEnrollment($action, 'Enrollment updated', $eventType, [(int)$id_user => ''], [], null, [
      'changes' => [$field => ['label' => $label, 'old' => (string)$old, 'new' => (string)$new]],
    ]);
  }

  /**
   * idst => username for the given users, resolved with a single query.
   */
  protected function auditUsernames(array $idsts)
  {
    if (!$idsts) {
      return [];
    }
    $users = [];
    foreach ($idsts as $idst) {
      $users[(int)$idst] = '';
    }
    $known = $this->acl_man->getArrUserST(array_slice(array_keys($users), 0, \Tangerine365\lib\Audit\AuditLog::MAX_RELATED), true);
    foreach ((array)$known as $idst => $userid) {
      $users[(int)$idst] = ltrim((string)$userid, '/');
    }

    return $users;
  }

  /**
   * Records an enrollment event for one or more users of the current course.
   *
   * @param array $users idst => username (username may be empty)
   * @param array $extra additional AuditLog::record() keys (changes, result...)
   */
  protected function auditEnrollment($action, $summary, $eventType, array $users, array $context = [], $id_course = null, array $extra = [])
  {
    $allowEmpty = !empty($extra['allow_empty']);
    unset($extra['allow_empty']);
    if (!$users && !$allowEmpty) {
      return;
    }
    if ($this->id_edition) {
      $context = ['Edition ID' => $this->id_edition] + $context;
    }
    if ($this->id_date) {
      $context = ['Classroom Date ID' => $this->id_date] + $context;
    }
    $event = [
      'summary' => $summary,
      'event_type' => $eventType,
      'category' => 'enrollment',
      'resource' => $this->auditCourse($id_course),
      'context' => $context,
    ] + $extra;
    if (!$users) {
      // no identifiable users (e.g. every CSV row named an unknown user): the context carries the counts
    } elseif (count($users) === 1) {
      $event['related'] = [\Tangerine365\lib\Audit\AuditLog::user(key($users))];
      $event['related_label'] = 'User';
    } else {
      $event['related'] = \Tangerine365\lib\Audit\AuditLog::users(array_keys($users), array_values($users));
      $event['related_total'] = count($users);
      $event['related_label'] = 'Users';
    }
    \Tangerine365\lib\Audit\AuditLog::record($action, $event);
  }

  /**
   * One enrollment event for a subscription operation on one course: outcome counts plus the
   * affected users grouped by outcome (AuditLog "outcomes"; each group capped, totals kept).
   *
   * @param array $outcome ['success' => [...], 'skipped' => [...], 'failed' => [...]]; each entry is either an
   *                       idst or ['idst' => int|null, 'username' => .., 'name' => .., 'reason' => ..].
   *                       idst must come from the LMS user record; null when no user was resolved.
   */
  protected function auditSubscription($action, $eventType, array $outcome, array $context = [], $id_course = null, $waiting = false)
  {
    $defaults = ['success' => '', 'skipped' => 'already_enrolled', 'failed' => 'subscription_failed'];
    $groups = [];
    $lookup = [];
    foreach ($defaults as $key => $defaultReason) {
      $groups[$key] = [];
      $seen = [];
      foreach ($outcome[$key] ?? [] as $entry) {
        $item = is_array($entry) ? $entry : ['idst' => $entry];
        $item['idst'] = !empty($item['idst']) ? (int)$item['idst'] : null;
        if ($item['idst'] !== null) {
          if (isset($seen[$item['idst']])) {
            continue;
          }
          $seen[$item['idst']] = true;
          // usernames are only needed for the items that will be stored
          if (!isset($item['username']) && count($groups[$key]) < \Tangerine365\lib\Audit\AuditLog::MAX_RELATED) {
            $lookup[$item['idst']] = true;
          }
        }
        $item['reason'] = ($item['reason'] ?? '') ?: $defaultReason;
        $groups[$key][] = $item;
      }
    }
    $success = count($groups['success']);
    $skipped = count($groups['skipped']);
    $failed = count($groups['failed']);
    $requested = $success + $skipped + $failed;
    if (!$requested) {
      return;
    }
    $usernames = $lookup ? (array)$this->acl_man->getArrUserST(array_keys($lookup), true) : [];

    $one = $requested === 1;
    if ($success) {
      $summary = ($one ? 'User enrolled in course' : 'Users enrolled in course') . ($waiting ? ' (awaiting approval)' : '') . ($failed ? '; some could not be enrolled' : '');
      $context['Enrollment Status'] = $waiting ? 'Waiting for approval' : 'Subscribed';
    } elseif ($failed) {
      $summary = $one ? 'User could not be enrolled in course' : 'Users could not be enrolled in course';
    } else {
      $summary = $one ? 'No new enrollment: user was already enrolled' : 'No new enrollments: users were already enrolled';
    }
    $context += [
      'Requested' => $requested,
      'Successful' => $success,
      'Skipped (Already Enrolled)' => $skipped,
      'Failed' => $failed,
    ];

    $labels = ['success' => 'Successful Users', 'skipped' => 'Skipped Users (Already Enrolled)', 'failed' => 'Failed Users'];
    $outcomes = [];
    foreach ($groups as $key => $items) {
      $outcomes[] = [
        'key' => $key,
        'label' => $labels[$key],
        'total' => count($items),
        'items' => array_map(static function (array $item) use ($usernames) {
          $username = $item['username'] ?? ($item['idst'] !== null ? ($usernames[$item['idst']] ?? '') : '');

          return \Tangerine365\lib\Audit\AuditLog::resource('user', $item['idst'], $item['name'] ?? null, array_filter([
            'username' => ltrim((string)$username, '/'),
            'reason' => $item['reason'],
          ], 'strlen'));
        }, array_slice($items, 0, \Tangerine365\lib\Audit\AuditLog::MAX_RELATED)),
      ];
    }

    if ($success && $failed) {
      $result = \Tangerine365\lib\Audit\AuditLog::RESULT_PARTIAL;
    } else {
      $result = $failed ? \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED : \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS;
    }
    // users are listed in "outcomes", so no separate related list
    $this->auditEnrollment($action, $summary, $eventType, [], $context, $id_course, [
      'result' => $result,
      'outcomes' => $outcomes,
      'allow_empty' => true,
    ]);
  }

  /**
   * One enrollment event for a curriculum (coursepath) subscription change.
   */
  protected function auditCoursepath($action, $summary, $eventType, $id_path, array $idsts, $ok, array $context = [])
  {
    $idsts = array_values(array_filter(array_map('intval', $idsts)));
    if (!$idsts) {
      return;
    }
    $users = $this->auditUsernames($idsts);
    \Tangerine365\lib\Audit\AuditLog::record($action, [
      'summary' => $ok ? $summary : $summary . ' (operation failed)',
      'event_type' => $eventType,
      'category' => 'enrollment',
      'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
      'resource' => \Tangerine365\lib\Audit\AuditLog::resource('coursepath', (int)$id_path, $this->model->getCoursepathNameForSubscription($id_path), ['label' => 'Curriculum']),
      'related' => \Tangerine365\lib\Audit\AuditLog::users(array_keys($users), array_values($users)),
      'related_total' => count($idsts),
      'related_label' => 'Users',
      'context' => $context + ['Users' => count($idsts)],
    ]);
  }

  protected function _getErrorMessage($code)
  {
    return $this->_getMessage($code);
  }

  protected function _getMessage($code)
  {
    $message = '';
    switch ($code) {
      case 'no permission':
        $message = 'You don\'t have the required permission';
        break;
      case 'no options selected':
        $message = 'You have not selected any options';
        break;
    }

    return $message;
  }


  public function show()
  {
    if (!$this->permissions['subscribe_course']) {
      // the user cannot use this function
      $this->render('invalid', [
        'message' => $this->_getErrorMessage('no permission'),
        'back_url' => 'index.php?r=' . $this->link_course . '/show',
      ]);

      return;
    }

    Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/lib/lib.elem_selector.js', true, true);
    Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/lib/js_utils.js', true, true);
    Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/admin/views/subscription/subscription.js', true, true);

    if (isset($_GET['res']) && $_GET['res'] !== '') {
      UIFeedback::info(Lang::t(strtoupper($_GET['res']), 'subscription'));
    }

    if (isset($_GET['err']) && $_GET['err'] !== '') {
      UIFeedback::error(Lang::t(strtoupper($_GET['err']), 'subscription'));
    }

    if (\Tangerine365\lib\Tangerine365::errorsExists()) {
      UIFeedback::error(\Tangerine365\lib\Tangerine365::getFormattedErrors(true));
    }

    Form::loadDatefieldScript(); //some dialogs use date inputs
    $umodel = new UsermanagementAdm();

    $course_info = $this->model->getCourseInfoForSubscription();
    $course_name = ($course_info['code'] !== '' ? '[' . $course_info['code'] . '] ' : '') . $course_info['name'];

    //generate field list for dynamic user column
    require_once _adm_ . '/lib/lib.field.php';
    $fman = new FieldList();
    $fields = $fman->getFlatAllFields(['framework', 'lms']);
    $f_list = [
      'email' => Lang::t('_EMAIL', 'standard'),
      'lastenter' => Lang::t('_DATE_LAST_ACCESS', 'profile'),
      'register_date' => Lang::t('_DIRECTORY_FILTER_register_date', 'admin_directory'),
      'date_complete' => Lang::t('_DATE_COMPLETE', 'certificate'),
      'level' => Lang::t('_LEVEL', 'standard'),
      'language' => Lang::t('_LANGUAGE', 'standard'),
      'employee_id' => 'Employee ID',
      'job_role' => 'Job Role',
    ];
    $f_list = $f_list + $fields;
    $f_selected = $this->json->decode(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getPreference('ui.directory.custom_columns'));
    if ($f_selected == false) {
      $f_selected = ['email'];
    }
    $js_arr = [];
    foreach ($f_list as $key => $value) {
      $js_arr[] = $key . ': ' . $this->json->encode($value);
    }
    $f_list_js = '{' . implode(',', $js_arr) . '}';

    $params = [
      'back_link' => $this->_getBackLink(),
      'id_course' => $this->id_course,
      'id_edition' => $this->id_edition,
      'id_date' => $this->id_date,
      'level_list_js' => $this->_getJsArrayLevel(),
      'status_list_js' => $this->_getJsArrayStatus(),
      'orgchart_list' => $umodel->getOrgChartDropdownList(),
      'is_active_advanced_filter' => false,
      'filter_text' => '',
      'filter_orgchart' => 0,
      'filter_descendants' => false,
      'filter_date_valid' => '',
      'filter_show' => 0,
      'course_name' => $course_name,
      //'sub_start' => $sub_start,
      //'sub_end' => $sub_end,
      //'del_sub' => $del_sub,
      'use_overbooking' => (isset($course_info['overbooking']) ? (bool)$course_info['overbooking'] : false),
      //'info_subscriptions' => $this->model->getSubscriptionsInfo(),
      'num_var_fields' => 1,
      'fieldlist' => $f_list,
      'fieldlist_js' => $f_list_js,
      'selected' => $f_selected,
      'hidden_validity' => false,
      'sendCalendar' => $course_info['sendCalendar'],
    ];

    $this->render('show', $params);
  }

  public function add()
  {
    if (!$this->permissions['subscribe_course']) {
      $this->render('invalid', [
        'message' => $this->_getErrorMessage('no permission'),
        'back_url' => 'index.php?r=' . $this->link_course . '/show',
      ]);

      return;
    } elseif (!$this->checkAdminLimit()) {
      $this->render('invalid', [
        'message' => Lang::t('_SUBSCRIBE_LIMIT_REACHED', 'subscribe'),
        'back_url' => 'index.php?r=' . $this->link_course . '/show',
      ]);

      return;
    }

    require_once _base_ . '/lib/lib.form.php';
    require_once _base_ . '/lib/lib.userselector.php';
    //require_once(_adm_.'/class.module/class.directory.php');

    $user_selector = new UserSelector();
    $cman = new CourseAlms();

    //Course info
    $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);
    $id_edition = Tangerine365\lib\Get::req('id_edition', DOTY_INT, 0);
    $id_date = Tangerine365\lib\Get::req('id_date', DOTY_INT, 0);

    if (isset($_POST['cancelselector'])) {
      Util::jump_to('index.php?r=' . $this->link . '/show&id_course=' . $id_course . '&id_edition=' . $id_edition . '&id_date=' . $id_date);
    }

    $model = new SubscriptionAlms($id_course, $id_edition, $id_date);
    $course_info = [];
    if (isset($_POST['okselector'])) {
      $_selection = $user_selector->getSelection();
      $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
      $user_selected = $acl_man->getAllUsersFromSelection($_selection); //$acl_man->getAllUsersFromIdst($_selection);

      $user_alredy_subscribed = $model->loadUserSelectorSelection();
      $user_selected = array_diff($user_selected, $user_alredy_subscribed);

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
              'back_url' => 'index.php?r=' . $this->link_course . '/show',
            ]);

            return;
          }
        }
      }

      if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
        require_once _base_ . '/lib/lib.preference.php';
        $adminManager = new AdminPreference();
        $admin_users = $adminManager->getAdminUsers(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
        $user_selected = array_intersect($user_selected, $admin_users);
      }

      $user_selected = $acl_man->getUsersFromMixedIdst($user_selected);
      if (count($user_selected) == 0) {
        Util::jump_to('index.php?r=' . $this->link . '/add&id_course=' . $id_course . '&id_edition=' . $id_edition . '&id_date=' . $id_date . '&err=_empty_selection');
      }

      $sel_date_begin_validity = Tangerine365\lib\Get::req('sel_date_begin_validity', DOTY_INT, 0) > 0;
      $sel_date_expire_validity = Tangerine365\lib\Get::req('sel_date_expire_validity', DOTY_INT, 0) > 0;
      $date_begin_validity = $sel_date_begin_validity ? Tangerine365\lib\Get::req('set_date_begin_validity', DOTY_STRING, '') : false;
      $date_expire_validity = $sel_date_expire_validity ? Tangerine365\lib\Get::req('set_date_expire_validity', DOTY_STRING, '') : false;
      if ($date_begin_validity) {
        $date_begin_validity = Format::dateDb($date_begin_validity, 'date');
      }
      if ($date_expire_validity) {
        $date_expire_validity = Format::dateDb($date_expire_validity, 'date');
      }

      $select_level_mode = Tangerine365\lib\Get::req('select_level_mode', DOTY_STRING, '');
      switch ($select_level_mode) {
        case 'students':
          // subscribe the selection with the students level
          require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');
          $course_info = $model->getCourseInfoForSubscription();

          //check if the subscriber is a sub admin and, if true check it's limitation
          $can_subscribe = true;
          $subscribe_method = $course_info['subscribe_method'];
          if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
            $limited_subscribe = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserPreference()->getAdminPreference('admin_rules.limit_course_subscribe');
            $max_subscribe = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserPreference()->getAdminPreference('admin_rules.max_course_subscribe');
            $direct_subscribe = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserPreference()->getAdminPreference('admin_rules.direct_course_subscribe');

            if ($limited_subscribe == 'on') {
              $limited_subscribe = true;
            } else {
              $limited_subscribe = false;
            }
            if ($direct_subscribe == 'on') {
              $direct_subscribe = true;
            } else {
              $direct_subscribe = false;
            }
          } else {
            $limited_subscribe = false;
            $max_subscribe = 0;
            $direct_subscribe = true;
          }

          if ($can_subscribe) {
            require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');
            $formaCourse = new Tangerine365Course($id_course);

            $level_idst = $formaCourse->getCourseLevel($id_course);
            if (count($level_idst) == 0 || $level_idst[1] == '') {
              $level_idst = Tangerine365Course::createCourseLevel($id_course);
            }

            $waiting = 0;
            $user_subscribed = [];
            $user_waiting = [];

            if (!$direct_subscribe) {
              $waiting = 1;
            }

            // do the subscriptions
            $result = true;
            $this->db->start_transaction();
            foreach ($user_selected as $id_user) {
              if (!$limited_subscribe || $max_subscribe) {
                //$this->acl_man->addToGroup($level_idst[3], $id_user);
                $this->model->_addToCourseGroup($level_idst[3], $id_user);

                if ($model->subscribeUser($id_user, 3, $waiting, $date_begin_validity, $date_expire_validity)) {
                  --$max_subscribe;
                } else {
                  $this->acl_man->removeFromGroup($level_idst[3], $id_user);
                  $result = false;
                }
              }
            } //End While
            $this->db->commit();

            // Save limit preference for admin
            if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
              $to_subscribe = count($user_selected);

              if ($pref['admin_rules.limit_course_subscribe'] == 'on') {
                $user_pref->setPreference('user_subscribed_count', $subscribed_count + $to_subscribe);
              }
            }

            reset($user_selected);
            $send_alert = Tangerine365\lib\Get::req('send_alert', DOTY_INT, 0);
            //basically we will consider the alert as a checkbox, the initial state of the checkbox will be setted according to the alert status
            if (!empty($user_selected) && $send_alert) {
              $course_info['id_date'] = $this->id_date;
              $this->model->sendAlert(array_keys($user_selected), $course_info, $send_alert);
            }
          }

          $result = $result > 0 ? '_operation_successful' : '_operation_failed';
          Util::jump_to('index.php?r=' . $this->link . '/show&id_course=' . $id_course . '&id_edition=' . $id_edition . '&id_date=' . $id_date . '&res=' . $result);

          break;
        default:
          break;
      }

      $model->loadSelectedUser($user_selected);

      $course_info = $this->model->getCourseInfoForSubscription();
      $course_name = ($course_info['code'] !== '' ? '[' . $course_info['code'] . '] ' : '') . $course_info['name'];

      $this->render('level', [
        'id_course' => $id_course,
        'id_edition' => $id_edition,
        'id_date' => $id_date,
        'model' => $model,
        'course_info' => $cman->getInfo($id_course, $id_edition, $id_date),
        'num_subscribed' => count($user_selected),
        'send_alert' => Tangerine365\lib\Get::req('send_alert', DOTY_INT, 0),
        'date_begin_validity' => $date_begin_validity,
        'date_expire_validity' => $date_expire_validity,
        'course_name' => $course_name,
      ]);
    } else {
      if (isset($_GET['err']) && $_GET['err'] !== '') {
        UIFeedback::error(Lang::t(strtoupper($_GET['err']), 'subscription'));
      }

      $user_selector->show_user_selector = true;
      $user_selector->show_group_selector = true;
      $user_selector->show_orgchart_selector = true;
      $user_selector->show_orgchart_simple_selector = true;

      $user_alredy_subscribed = [];
      if (isset($_GET['load'])) {
        $user_selector->requested_tab = PEOPLEVIEW_TAB;
        $user_alredy_subscribed = $model->loadUserSelectorSelection();
        $user_selector->resetSelection($user_alredy_subscribed);
      }

      //find if the event manager is configured to send an alert or not in case of new subscription
      list($send_alert) = sql_fetch_row(sql_query('SELECT permission '
        . ' FROM %adm_event_class as ec'
        . ' JOIN %adm_event_manager as em'
        . " WHERE ec.idClass = em.idClass AND ec.class = 'UserCourseInserted' "));

      $course_info = $this->model->getCourseInfoForSubscription();
      $course_name = ($course_info['code'] !== '' ? '[' . $course_info['code'] . '] ' : '') . $course_info['name'];

      $this->render('add', [
        'id_course' => $id_course,
        'id_edition' => $id_edition,
        'id_date' => $id_date,
        'model' => $model,
        'course_info' => $cman->getInfo($id_course, $id_edition, $id_date),
        'user_selector' => $user_selector,
        'user_alredy_subscribed' => $user_alredy_subscribed,
        'send_alert' => ($send_alert == 'mandatory'),
        'course_name' => $course_name,
      ]);
    }
  }

  public function ins()
  {
    if (!$this->permissions['subscribe_course']) {
      $this->render('invalid', [
        'message' => $this->_getErrorMessage('no permission'),
        'back_url' => 'index.php?r=' . $this->link_course . '/show',
      ]);

      return;
    }

    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');

    //Course info
    $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);
    $id_edition = Tangerine365\lib\Get::req('id_edition', DOTY_INT, 0);
    $id_date = Tangerine365\lib\Get::req('id_date', DOTY_INT, 0);

    if (isset($_POST['undo'])) {
      Util::jump_to('index.php?r=' . $this->link . '/show&id_course=' . $id_course . '&id_edition=' . $id_edition . '&id_date=' . $id_date);
    }

    $model = new SubscriptionAlms($id_course, $id_edition, $id_date);

    $course_info = $model->getCourseInfoForSubscription();

    $date_begin_validity = Tangerine365\lib\Get::req('set_date_begin_validity', DOTY_STRING, '');
    $date_expire_validity = Tangerine365\lib\Get::req('set_date_expire_validity', DOTY_STRING, '');

    $can_subscribe = true;
    $subscribe_method = $course_info['subscribe_method'];
    if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
      $limited_subscribe = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserPreference()->getAdminPreference('admin_rules.limit_course_subscribe');
      $max_subscribe = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserPreference()->getAdminPreference('admin_rules.max_course_subscribe');
      $direct_subscribe = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserPreference()->getAdminPreference('admin_rules.direct_course_subscribe');

      if ($limited_subscribe == 'on') {
        $limited_subscribe = true;
      } else {
        $limited_subscribe = false;
      }

      if ($direct_subscribe == 'on') {
        $direct_subscribe = true;
      } else {
        $direct_subscribe = false;
      }
    } else {
      $limited_subscribe = false;
      $max_subscribe = 0;
      $direct_subscribe = true;
    }

    if ($can_subscribe) {
      require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');
      $formaCourse = new Tangerine365Course($id_course);

      $level_idst = &$formaCourse->getCourseLevel($id_course);

      if (count($level_idst) == 0 || $level_idst[1] == '') {
        $level_idst = Tangerine365Course::createCourseLevel($id_course);
      }

      $waiting = 0;
      $user_subscribed = [];
      $user_waiting = [];

      if (!$direct_subscribe) {
        $waiting = 1;
      }

      $user_selected = [];
      if ($_POST['subs']) {
        $subs = explode(',', $_POST['subs']);
        foreach ($subs as $sub) {
          [$user, $level] = explode(':', $sub);
          $user_selected[$user] = $level;
        }
      }

      $this->db->start_transaction();

      // To track event data
      $userModel = new UsermanagementAdm();
      $users = [];
      $outcome = ['success' => [], 'skipped' => [], 'failed' => []];
      foreach ($user_selected as $id_user => $lv_sel) {
        if (!$limited_subscribe || $max_subscribe) {
          if ($lv_sel != 0) {
            // subscribeUser() also returns true for users already enrolled, so check first
            $already = $model->isUserSubscribedToTarget($id_user);
            //$this->acl_man->addToGroup($level_idst[$lv_sel], $id_user);
            $this->model->_addToCourseGroup($level_idst[$lv_sel], $id_user);

            if ($model->subscribeUser($id_user, $lv_sel, $waiting, $date_begin_validity, $date_expire_validity)) {
              --$max_subscribe;
              $outcome[$already ? 'skipped' : 'success'][] = (int)$id_user;

              $profile = $userModel->getProfileData($id_user);
              $data[] = [
                'user' => $profile,
                'level' => $lv_sel,
                'waiting' => $waiting,
                'course_info' => $course_info,
                'date_begin_validity' => $date_begin_validity,
                'date_expire_validity' => $date_expire_validity,
              ];
            } else {
              $this->acl_man->removeFromGroup($level_idst[$lv_sel], $id_user);
              $outcome['failed'][] = (int)$id_user;
            }
          }
        } elseif ($lv_sel != 0) {
          $outcome['failed'][] = ['idst' => (int)$id_user, 'reason' => 'subscription_limit_reached'];
        }
      } //End While
      $this->db->commit();

      $levels = $this->model->getUserLevelList();
      $auditLevels = array_unique(array_intersect_key($user_selected, array_flip($outcome['success'])));
      $this->auditSubscription('Subscribe Users to a course', 'enrollment.created', $outcome, [
        'Level' => implode(', ', array_map(static function ($lv) use ($levels) {
          return $levels[$lv] ?? $lv;
        }, $auditLevels)),
        'Validity Start' => $date_begin_validity,
        'Validity End' => $date_expire_validity,
      ], $id_course, $waiting);

      // Save limit preference for admin
      if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
        $to_subscribe = count($user_selected);

        $admin_pref = new AdminPreference();
        $pref = $admin_pref->getAdminRules(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        if ($pref['admin_rules.limit_course_subscribe'] == 'on') {
          $user_pref = new UserPreferences(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
          $subscribed_count = $user_pref->getPreference('user_subscribed_count');
          $user_pref->setPreference('user_subscribed_count', $subscribed_count + $to_subscribe);
        }
      }

      reset($user_selected);
      $send_alert = Tangerine365\lib\Get::req('send_alert', DOTY_INT, 0);
      //basically we will consider the alert as a checkbox, the initial state of the checkbox will be setted according to the alert status
      if (!empty($user_selected) && $send_alert) {
        $course_info['id_date'] = $this->id_date;
        $this->model->sendAlert(array_keys($user_selected), $course_info, $send_alert);
      }

      $user_selected = [];
      if ($_POST['subs']) {
        $subs = explode(',', $_POST['subs']);
        foreach ($subs as $sub) {
          [$user_id, $level] = explode(':', $sub);
          $user_selected[$user] = $level;

          // Moderator notification
          $userData = $userModel->getProfileData($user_id);
          $username = str_replace('/', '', $userData->userid);

          $array_subst = [
            '[url]' => Tangerine365\lib\Get::site_url(),
            '[firstname]' => $userData->firstname,
            '[lastname]' => $userData->lastname,
            '[course]' => $course_info['name'],
            '[username]' => $username,
            '[course_start_date]' => $course_info['date_begin'],
            '[course_end_date]' => $course_info['date_end'],
            '[userid]' => $username,
          ];

          // message to user that is modified
          $msg_composer = new EventMessageComposer();

          $msg_composer->setSubjectLangText('email', '_NEW_USER_SUBSCRIBED_SUBJECT_MODERATORS', false);
          $msg_composer->setBodyLangText('email', '_NEW_USER_SUBSCRIBED_TEXT_MODERATORS', $array_subst);
          $msg_composer->setBodyLangText('sms', '_NEW_USER_SUBSCRIBED_TEXT_SMS_MODERATORS', $array_subst);

          $recipients = [];
          $sql = "SELECT idUser FROM learning_courseuser WHERE idCourse = $id_course AND (level = 6 OR level = 7)";
          $query = sql_query($sql);
          while ($row = sql_fetch_object($query)) {
            $recipients[] = $row->idUser;
          }

          createNewAlert('UserCourseInsertedModerators', 'directory', 'edit', '1', 'User ' . $username . ' was modified', $recipients, $msg_composer);
        }
      }
    }

    Util::jump_to('index.php?r=' . $this->link . '/show&id_course=' . $id_course . '&id_edition=' . $id_edition . '&id_date=' . $id_date . '&res=_operation_successful');
  }

  protected function _selectall()
  {
    $filter = [
      'text' => Tangerine365\lib\Get::req('filter_text', DOTY_STRING, ''),
      'orgchart' => Tangerine365\lib\Get::req('filter_orgchart', DOTY_INT, 0),
      'descendants' => Tangerine365\lib\Get::req('filter_descendants', DOTY_INT, 0),
      'date_valid' => Tangerine365\lib\Get::req('filter_date_valid', DOTY_STRING, ''),
    ];
    $output = array_values($this->model->getSubscriptionsList($filter));
    echo $this->json->encode($output);
  }

  public function getlist()
  {
    $op = Tangerine365\lib\Get::req('op', DOTY_MIXED, false);
    switch ($op) {
      case 'selectall':
        $this->_selectall();

        return;

        break;
    }

    $start_index = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
    $results = Tangerine365\lib\Get::req('results', DOTY_MIXED, Tangerine365\lib\Get::sett('visuItem', 25));
    $sort = Tangerine365\lib\Get::req('sort', DOTY_MIXED, 'userid');
    $dir = Tangerine365\lib\Get::req('dir', DOTY_MIXED, 'asc');

    $dyn_fields = Tangerine365\lib\Get::req('_dyn_field', DOTY_MIXED, []);

    $filter = [
      'text' => Tangerine365\lib\Get::req('filter_text', DOTY_STRING, ''),
      'orgchart' => Tangerine365\lib\Get::req('filter_orgchart', DOTY_INT, 0),
      'descendants' => Tangerine365\lib\Get::req('filter_descendants', DOTY_INT, 0),
      'date_valid' => Tangerine365\lib\Get::req('filter_date_valid', DOTY_STRING, ''),
      'show' => Tangerine365\lib\Get::req('filter_show', DOTY_INT, 0),
    ];

    $total_user = $this->model->totalUser($filter);
    $array_user = $this->model->loadUser($start_index, $results, $sort, $dir, $filter);

    $list = [];
    $date_complete = [];
    foreach ($array_user as $value) {
      $is_valid_begin = $value['date_begin_validity'];
      $is_valid_expire = $value['date_expire_validity'];

      $del_url = 'ajax.adm_server.php?r=' . $this->link . '/del&id_user=' . $value['id_user']
        . '&id_course=' . $this->id_course . '&id_edition=' . $this->id_edition . '&id_date=' . $this->id_date;

      $record = [
        'id' => $value['id_user'],
        'userid' => highlightText($value['userid'], $filter['text']),
        'fullname' => highlightText($value['fullname'], $filter['text']),
        'level' => $value['level_id'],
        'status' => $value['status_id'],
        'date_begin' => $is_valid_begin ? Format::date($value['date_begin_validity'], 'date') : false,
        'date_expire' => $is_valid_expire ? Format::date($value['date_expire_validity'], 'date') : false,
        'date_begin_timestamp' => $is_valid_begin ? Format::toTimestamp($value['date_begin_validity']) : 0,
        'date_expire_timestamp' => $is_valid_expire ? Format::toTimestamp($value['date_expire_validity']) : 0,
        'del' => $del_url,
      ];
      if (isset($value['overbooking'])) {
        $record['overbooking'] = $value['overbooking'];
        if ($value['overbooking']) {
          $record['status'] = '' . _CUS_OVERBOOKING;
        }
      }
      $list[(int)$value['id_user']] = $record;
      $date_complete[(int)$value['id_user']] = $value['date_complete'];
    }

    //custom fields
    $arr_idst = array_keys($list);
    $umodel = new UsermanagementAdm();
    $field_data = $umodel->getCustomFieldValues($arr_idst);
    foreach ($arr_idst as $idst) {
      $field_data[$idst]['date_complete'] = $date_complete[$idst];
      $list[$idst]['department'] = $field_data[$idst]['department'] ?? '';
      foreach ($dyn_fields as $dindex => $dvalue) {
        $content = '' . (isset($field_data[$idst][$dvalue]) ? $field_data[$idst][$dvalue] : '');
        if ($dvalue == 'level' && $content != '') {
          $content = Lang::t('_DIRECTORY_' . $content, 'admin_directory');
        }
        $list[$idst]['_dyn_field_' . $dindex] = $content;
      }
    }

    $eventResults = Events::trigger('core.users.data.listing', ['list' => $list, 'link' => $this->link, 'idCourse' => $this->id_course, 'idEdition' => $this->id_edition, 'idDate' => $this->id_date]);

    $list = $eventResults['list'];

    $result = [
      'totalRecords' => $total_user,
      'startIndex' => $start_index,
      'sort' => $sort,
      'dir' => $dir,
      'rowsPerPage' => $results,
      'results' => count($list),
      'records' => array_values($list),
    ];

    $this->data = $this->json->encode($result);
    echo $this->data;
  }

  public function del()
  {
    if (!$this->permissions['subscribe_course']) {
      $output = ['success' => false, 'message' => $this->_getMessage('no permission')];
      echo $this->json->encode($output);

      return;
    }

    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');

    $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, 0);
    $formaCourse = new Tangerine365Course($this->id_course);

    $level_idst = &$formaCourse->getCourseLevel($this->id_course);
    $level = $this->model->getUserLevel($id_user);

    if ($this->model->delUser($id_user)) {
      if ($this->id_edition == 0 && $this->id_date == 0) {
        $this->acl_man->removeFromGroup($level_idst[$level], $id_user);
      }
      $res = ['success' => true];
      // Unsubscribe User from a course
      $levels = $this->model->getUserLevelList();
      $this->auditEnrollment('Unsubscribe User from a course', 'User unenrolled from course', 'enrollment.deleted', [(int)$id_user => ''], [
        'Previous Level' => $levels[$level] ?? $level,
      ]);
    } else {
      $res = ['success' => false];
      $this->auditEnrollment('Unsubscribe User from a course', 'User could not be unenrolled from course', 'enrollment.deleted', [(int)$id_user => ''], [], null, [
        'result' => \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
      ]);
    }

    $this->data = $this->json->encode($res);
    echo $this->data;
  }

  public function multidel()
  {
    if (!$this->permissions['subscribe_course']) {
      $output = ['success' => false, 'message' => $this->_getMessage('no permission')];
      echo $this->json->encode($output);

      return;
    }

    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');

    $users = Tangerine365\lib\Get::req('users', DOTY_STRING, '');
    $formaCourse = new Tangerine365Course($this->id_course);
    $output = [];

    if ($users == '') {
      $output = ['success' => true, 'count' => 0, 'total' => 0];
    } else {
      $level_idst = $formaCourse->getCourseLevel($this->id_course);
      $list_users = explode(',', $users);
      $count = 0;
      $total = count($list_users);
      $deleted = [];
      $notEnrolled = [];
      foreach ($list_users as $id_user) {
        $level = $this->model->getUserLevel($id_user);
        // delUser() also reports success for users who were not enrolled, so check first (audit only)
        $wasEnrolled = $this->model->isUserSubscribedToTarget($id_user);
        if ($this->model->delUser($id_user)) {
          if ($this->id_edition == 0 && $this->id_date == 0) {
            $this->acl_man->removeFromGroup($level_idst[$level], $id_user);
          }
          ++$count;
          $deleted[] = $id_user;
          if (!$wasEnrolled) {
            $notEnrolled[] = (int)$id_user;
          }
        } else {
          //...
        }
      }
      $output = ['success' => true, 'count' => $count, 'total' => $total, 'deleted' => $deleted];

      $failed = array_values(array_diff(array_map('intval', $list_users), array_map('intval', $deleted)));
      $removed = array_values(array_diff(array_map('intval', $deleted), $notEnrolled));
      $cap = \Tangerine365\lib\Audit\AuditLog::MAX_RELATED;
      $lookup = array_merge(array_slice($removed, 0, $cap), array_slice($notEnrolled, 0, $cap), array_slice($failed, 0, $cap));
      $names = $lookup ? (array)$this->acl_man->getArrUserST($lookup, true) : [];
      $items = static function (array $ids, $reason) use ($names, $cap) {
        return array_map(static function ($id) use ($names, $reason) {
          return \Tangerine365\lib\Audit\AuditLog::resource('user', (int)$id, null, array_filter([
            'username' => ltrim((string)($names[$id] ?? ''), '/'),
            'reason' => $reason,
          ], 'strlen'));
        }, array_slice($ids, 0, $cap));
      };
      if ($removed && $failed) {
        $result = \Tangerine365\lib\Audit\AuditLog::RESULT_PARTIAL;
      } else {
        $result = $failed ? \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED : \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS;
      }
      if ($removed) {
        $summary = 'Users unenrolled from course' . ($failed ? '; some could not be unenrolled' : '');
      } else {
        $summary = $failed ? 'Users could not be unenrolled from course' : 'No users unenrolled: none were enrolled';
      }
      $this->auditEnrollment('Unsubscribe Users from a course', $summary, 'enrollment.deleted', [], [
        'Requested' => $total,
        'Removed' => count($removed),
        'Skipped (Not Enrolled)' => count($notEnrolled),
        'Failed' => count($failed),
      ], null, [
        'result' => $result,
        'outcomes' => [
          ['key' => 'success', 'label' => 'Unsubscribed Users', 'total' => count($removed), 'items' => $items($removed, '')],
          ['key' => 'skipped', 'label' => 'Skipped Users (Not Enrolled)', 'total' => count($notEnrolled), 'items' => $items($notEnrolled, 'not_enrolled')],
          ['key' => 'failed', 'label' => 'Failed Users', 'total' => count($failed), 'items' => $items($failed, 'unsubscription_failed')],
        ],
        'allow_empty' => true,
      ]);
    }

    $this->data = $this->json->encode($output);
    echo $this->data;
  }

  /**
   * Completes the course of learners who meet the course completion rules but were not marked
   * completed (CourseCompletion::recheckCourse()). POST only, signed, course-level page only.
   */
  public function recheckcompletion()
  {
    $fail = function ($message) {
      echo $this->json->encode(['success' => false, 'message' => $message]);
    };

    // the global signature check does not stop ajax requests, so it is enforced here
    $signature = $_SERVER['HTTP_X_SIGNATURE'] ?? Tangerine365\lib\Get::req('authentic_request', DOTY_STRING, '');
    if (!$this->request->isMethod('post') || !hash_equals((string)Util::getSignature(), (string)$signature)) {
      return $fail(Lang::t('_OPERATION_FAILURE', 'standard'));
    }
    if (!$this->permissions['subscribe_course']) {
      return $fail($this->_getMessage('no permission'));
    }
    if ($this->id_course <= 0 || $this->id_edition || $this->id_date) {
      return $fail(Lang::t('_OPERATION_FAILURE', 'standard'));
    }

    // same course scope (sub-admin courses, tenant) as the course list
    $isGodAdmin = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() == ADMIN_GROUP_GODADMIN;
    if ((int)(new CourseAlms())->getCourseNumber(['idCourse' => $this->id_course]) < 1) {
      return $fail($this->_getMessage('no permission'));
    }
    // sub-admins only manage the users of their tree, as in the subscription list
    $scope = null;
    if (!$isGodAdmin) {
      require_once _base_ . '/lib/lib.preference.php';
      $adminManager = new AdminPreference();
      $scope = (array)$this->acl_man->getAllUsersFromSelection($adminManager->getAdminTree(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST()));
    }

    // ponytail: file lock, one web server only; use a DB lock if the app runs on several servers
    $lock = fopen(sys_get_temp_dir() . '/course_completion_recheck_' . (int)$this->id_course . '.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
      return $fail(Lang::t('_COMPLETION_RECHECK_RUNNING', 'subscribe', [], false, 'A completion recheck is already running for this course. Please wait for it to finish.'));
    }

    try {
      require_once _lms_ . '/lib/lib.coursecompletion.php';
      $out = CourseCompletion::recheckCourse($this->id_course, $scope);
    } finally {
      flock($lock, LOCK_UN);
      fclose($lock);
    }

    if ($out === false) {
      return $fail(Lang::t('_COMPLETION_RECHECK_MANUAL', 'subscribe', [], false,
        'This course is completed manually, not by end object: there are no completion rules to recheck.'));
    }

    $counts = [
      'evaluated' => count($out['completed']) + count($out['not_met']) + count($out['failed']) + $out['already'],
      'completed' => count($out['completed']),
      'already' => $out['already'],
      'not_met' => count($out['not_met']),
      'failed' => count($out['failed']),
    ];
    $failedIds = array_keys($out['failed']);
    $usernames = $out['completed'] || $failedIds ? $this->auditUsernames(array_merge($out['completed'], $failedIds)) : [];
    $items = static function (array $ids, $reason, array $errors = []) use ($usernames) {
      return array_map(static function ($id) use ($usernames, $reason, $errors) {
        return \Tangerine365\lib\Audit\AuditLog::resource('user', $id, null, array_filter([
          'username' => $usernames[$id] ?? '',
          'reason' => $reason,
          'error' => $errors[$id] ?? '',
        ], 'strlen'));
      }, array_slice($ids, 0, \Tangerine365\lib\Audit\AuditLog::MAX_RELATED));
    };
    // usually one cause for every failure: "reason (N users)"
    $failureReasons = [];
    foreach (array_count_values($out['failed']) as $reason => $n) {
      $failureReasons[] = $reason . ' (' . $n . ($n === 1 ? ' user)' : ' users)');
    }

    if ($counts['completed'] && $counts['failed']) {
      $result = \Tangerine365\lib\Audit\AuditLog::RESULT_PARTIAL;
    } else {
      $result = $counts['failed'] ? \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED : \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS;
    }
    $this->auditEnrollment('Course Completion Recheck', $counts['completed']
      ? 'Course completion rechecked: learners marked as completed'
      : 'Course completion rechecked: no learner to mark as completed', 'enrollment.completion_rechecked', [], [
      'Triggered By ID' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST(),
      'Users Evaluated' => $counts['evaluated'],
      'Newly Completed' => $counts['completed'],
      'Already Completed' => $counts['already'],
      'Requirements Not Met' => $counts['not_met'],
      'Errors' => $counts['failed'],
      'Failure Reasons' => $failureReasons,
      // every id, not only the capped outcome list below
      'Newly Completed User IDs' => $out['completed'],
      'Failed User IDs' => $failedIds,
    ], null, [
      'result' => $result,
      'outcomes' => [
        ['key' => 'success', 'label' => 'Newly Completed Users', 'total' => $counts['completed'], 'items' => $items($out['completed'], '')],
        ['key' => 'failed', 'label' => 'Failed Users', 'total' => $counts['failed'], 'items' => $items($failedIds, 'completion_failed', $out['failed'])],
      ],
      'allow_empty' => true,
    ]);

    echo $this->json->encode([
      'success' => true,
      'message' => Lang::t('_COMPLETION_RECHECK_DONE', 'subscribe', [], false, 'Course completion recheck completed.'),
      'counts' => $counts,
      'failure_reasons' => $failureReasons,
      // shown in the result dialog
      'completed_users' => array_values(array_map(static function ($id) use ($usernames) {
        return $usernames[$id] ?? ('#' . $id);
      }, array_slice($out['completed'], 0, \Tangerine365\lib\Audit\AuditLog::MAX_RELATED))),
    ]);
  }

  public function update()
  {
    if (!$this->permissions['subscribe_course']) {
      $output = ['success' => false, 'message' => $this->_getMessage('no permission')];
      echo $this->json->encode($output);

      return;
    }

    $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, 0);
    if ($id_user <= 0) {
      echo $this->json->encode(['succes' => true]);

      return;
    }

    //Update info
    $new_value = Tangerine365\lib\Get::req('new_value', DOTY_STRING, ''); //DOTY_MIXED  DOTY_INT
    $old_value = Tangerine365\lib\Get::req('old_value', DOTY_STRING, ''); //DOTY_MIXED  DOTY_INT
    $col = Tangerine365\lib\Get::req('col', DOTY_STRING, '');

    if ($new_value === $old_value) {
      echo $this->json->encode(['succes' => true]);
    } else {
      $userModel = new UsermanagementAdm();
      $user = $userModel->getProfileData($id_user);

      require_once _lms_ . '/lib/lib.course.php';
      $formaCourse = new Tangerine365Course($this->id_course);

      switch ($col) {
        case 'level':
          require_once _lms_ . '/lib/lib.course.php';

          $level_idst = &$formaCourse->getCourseLevel($this->id_course);
          if (count($level_idst) == 0 || $level_idst[1] == '') {
            $level_idst = Tangerine365Course::createCourseLevel($this->id_course);
          }

          $level = $this->model->getUserLevel($id_user);
          if (!isset($level_idst[$level])) {
            echo $this->json->encode(['succes' => false]);
            break;
          }
          $this->acl_man->removeFromGroup($level_idst[$level], $id_user);

          if (!isset($level_idst[$new_value])) {
            echo $this->json->encode(['succes' => false]);
            break;
          }
          $this->acl_man->addToGroup($level_idst[$new_value], $id_user);

          if ($this->model->updateUserLevel($id_user, $new_value)) {
            echo $this->json->encode(['succes' => true]);
            $levels = $this->model->getUserLevelList();
            $this->auditEnrollmentChange($id_user, 'Enrollment Level Change', 'enrollment.level_changed', 'level', 'Level', $levels[$level] ?? $level, $levels[$new_value] ?? $new_value);
          } else {
            echo $this->json->encode(['succes' => false]);
          }

          break;

        case 'status':
          $status = $this->model->getUserStatusList();

          if (!isset($status[$new_value])) {
            echo $this->json->encode(['succes' => false]);
            break;
          }

          $oldStatus = $this->currentEnrollmentStatus($id_user);
          if ($this->model->updateUserStatus($id_user, $new_value)) {
            echo $this->json->encode(['succes' => true]);
            $this->auditEnrollmentChange($id_user, 'Enrollment Status Change', 'enrollment.status_changed', 'status', 'Status', $oldStatus === null ? '' : ($status[$oldStatus] ?? $oldStatus), $status[$new_value]);

            switch ((int)$new_value) {
              case _CUS_SUSPEND:
                require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.eventmanager.php');

                $uinfo = \Tangerine365\lib\Tangerine365::getAclManager()->getUser($id_user, false);

                $userid = \Tangerine365\lib\Tangerine365::getAclManager()->relativeId($uinfo[ACL_INFO_USERID]);

                $array_subst = [
                  '[url]' => Tangerine365\lib\Get::site_url(),
                  '[firstname]' => $uinfo[ACL_INFO_FIRSTNAME],
                  '[lastname]' => $uinfo[ACL_INFO_LASTNAME],
                  '[username]' => $userid,
                  '[course]' => $formaCourse->course_info['name'],
                  '[course_start_date]' => $formaCourse->course_info['date_begin'],
                  '[course_end_date]' => $formaCourse->course_info['date_end'],
                ];

                // message to user that is odified
                $msg_composer = new EventMessageComposer();

                $msg_composer->setSubjectLangText('email', '_EVENT_COURSE_EVENT_SUSPENDED_USER_SBJ', false);
                $msg_composer->setBodyLangText('email', '_EVENT_COURSE_EVENT_SUSPENDED_USER_TEXT', $array_subst);

                $msg_composer->setBodyLangText('sms', '_EVENT_COURSE_EVENT_SUSPENDED_USER_TEXT_SMS', $array_subst);

                $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();

                $permission_godadmin = $acl_manager->getGroupST(ADMIN_GROUP_GODADMIN);
                $permission_admin = $acl_manager->getGroupST(ADMIN_GROUP_ADMIN);

                $course_man = new Man_Course();
                $recipients = $course_man->getIdUserOfLevel($this->id_course, '6');

                $recipients = array_merge($recipients, $acl_manager->getGroupAllUser($permission_godadmin));
                $recipients = array_merge($recipients, $acl_manager->getGroupAllUser($permission_admin));

                createNewAlert(
                  'UserCourseSuspendedSuperAdmin',
                  'directory',
                  'edit',
                  '1',
                  'User ' . $userid . ' was suspended',
                  $recipients,
                  $msg_composer
                );

                break;
              default:
            }

            Events::trigger('core.course.subscription.status.updated', ['user' => $user, 'status' => ['id' => $new_value, 'name' => $status[$new_value]], 'course' => $formaCourse->course_info]);
          } else {
            echo $this->json->encode(['succes' => false]);
          }

          break;
        case 'date_begin':
          if ($this->model->updateUserDateBeginValidity($id_user, Format::dateDb($new_value, 'date'))) {
            echo $this->json->encode(['succes' => true]);
            $this->auditEnrollmentChange($id_user, 'Enrollment Validity Change', 'enrollment.validity_changed', 'date_begin_validity', 'Validity Start', $old_value, $new_value);
          } else {
            echo $this->json->encode(['succes' => false]);
          }

          break;
        case 'date_expire':
          if ($this->model->updateUserDateExpireValidity($id_user, Format::dateDb($new_value, 'date'))) {
            echo $this->json->encode(['succes' => true]);
            $this->auditEnrollmentChange($id_user, 'Enrollment Validity Change', 'enrollment.validity_changed', 'date_expire_validity', 'Validity End', $old_value, $new_value);
          } else {
            echo $this->json->encode(['succes' => false]);
          }

          break;
        default:
          echo $this->json->encode(['succes' => false]);
      }
    }
  }

  public function fastadd()
  {
    if (!$this->permissions['subscribe_course']) {
      $output = ['success' => false, 'message' => $this->_getMessage('no permission')];
      echo $this->json->encode($output);

      return;
    }

    //Filter on user
    $filter = str_replace('?query=', '', Tangerine365\lib\Get::req('filter', DOTY_MIXED, ''));

    //$this->model->setCourseData($id_course, $id_edition, $id_date);
    $list = $this->model->getFastSubscribeList($filter);

    $output_data = [];
    foreach ($list as $value) {
      $userid = $this->acl_man->relativeId($value['userid']);
      $name = $userid . ' (' . $value['firstname'] . ' ' . $value['lastname'] . ')';
      $row = [];
      $row['id'] = $value['idst'];
      $row['userid'] = $userid;
      $row['name'] = highlightText($name, $filter);
      $output_data[] = $row;
    }

    $output = [];
    $output['succes'] = true;
    $output['count'] = count($output_data); //this may be useless ...
    $output['users'] = $output_data;

    echo $this->json->encode($output);
  }

  public function fastsubscribe()
  {
    if (!$this->permissions['subscribe_course']) {
      $output = ['success' => false, 'message' => $this->_getMessage('no permission')];
      echo $this->json->encode($output);

      return;
    }
    if (!$this->checkAdminLimit()) {
      $output = ['success' => false, 'message' => Lang::t('_SUBSCRIBE_LIMIT_REACHED', 'subscribe')];
      echo $this->json->encode($output);

      return;
    }

    $id_user = Tangerine365\lib\Get::req('idst', DOTY_INT, 0); //user idst
    $userid = Tangerine365\lib\Get::req('userid', DOTY_STRING, ''); //user username
    $result = false;

    if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
      require_once _base_ . '/lib/lib.preference.php';
      $adminManager = new AdminPreference();
      $admin_users = $adminManager->getAdminUsers(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
      $is_admin = true;
    }

    //adjust idst to subscribe
    if ($id_user <= 0) {
      $id_user = false;
      if ($userid != '') {
        $id_user = \Tangerine365\lib\Tangerine365::getAclManager()->getUserST($userid);
      }
    }

    if ($id_user <= 0) {
      $output = ['success' => false, 'message' => $this->_getMessage('invalid user')];
      echo $this->json->encode($output);

      return;
    }

    if (isset($admin_users) && array_search($id_user, $admin_users, false) === false && \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() !== ADMIN_GROUP_GODADMIN) {
      $output = ['success' => false, 'message' => $this->_getMessage('invalid user')];
      echo $this->json->encode($output);

      return;
    } elseif ($id_user) {
      $level = 3; //student level
      $waiting = false;
      $already = $this->model->isUserSubscribedToTarget($id_user);
      $result = $this->model->subscribeUser($id_user, $level, $waiting);

      if (!$result) {
        $this->auditSubscription('Subscribe User to a course', 'enrollment.created', ['failed' => [(int)$id_user]], ['Source' => 'Quick subscription']);
      }

      if ($result) {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');

        $formaCourse = new Tangerine365Course($this->id_course);

        $level_idst = $formaCourse->getCourseLevel($this->model->getIdCourse());

        if (count($level_idst) == 0 || $level_idst[1] == '') {
          $level_idst = Tangerine365Course::createCourseLevel($this->id_course);
        }

        //$this->acl_man->addToGroup($level_idst[$level], $id_user);
        $this->model->_addToCourseGroup($level_idst[$level], $id_user);

        // Save limit preference for admin
        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
          $admin_pref = new AdminPreference();
          $pref = $admin_pref->getAdminRules(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
          if ($pref['admin_rules.limit_course_subscribe'] == 'on') {
            $user_pref = new UserPreferences(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
            $subscribed_count = $user_pref->getPreference('user_subscribed_count');
            $user_pref->setPreference('user_subscribed_count', $subscribed_count + 1);
          }
        }

        //check if we have selected send alert checkbox
        $send_alert = Tangerine365\lib\Get::req('send_alert', DOTY_INT, 0) > 0;

        require_once _base_ . '/lib/lib.eventmanager.php';
        $userModel = new UsermanagementAdm();

        $course_info = $formaCourse->getAllInfo();
        $uinfo = \Tangerine365\lib\Tangerine365::getAclManager()->getUser($id_user, false);

        if ($send_alert) {
          $course_info['id_date'] = $this->id_date;
          $this->model->sendAlert([$id_user], $course_info, $send_alert);
        }

        // Moderator notification
        $username = str_replace('/', '', $uinfo[ACL_INFO_USERID]);
        $reg_code = null;
        if ($nodes = $userModel->getUserFolders($id_user)) {
          $idst_oc = array_keys($nodes)[0];

          if ($query = sql_query("SELECT idOrg FROM %adm_org_chart_tree WHERE idst_oc = $idst_oc LIMIT 1")) {
            $reg_code = sql_fetch_object($query)->idOrg;
          }
        }

        $array_subst = [
          '[url]' => Tangerine365\lib\Get::site_url(),
          '[dynamic_link]' => getCurrentDomain($reg_code) ?: Tangerine365\lib\Get::site_url(),
          '[firstname]' => $uinfo[ACL_INFO_FIRSTNAME],
          '[lastname]' => $uinfo[ACL_INFO_LASTNAME],
          '[course]' => $course_info['name'],
          '[username]' => \Tangerine365\lib\Tangerine365::getAclManager()->relativeId($uinfo[ACL_INFO_USERID]),
          '[course_start_date]' => $course_info['date_begin'],
          '[course_end_date]' => $course_info['date_end'],
          '[userid]' => \Tangerine365\lib\Tangerine365::getAclManager()->relativeId($uinfo[ACL_INFO_USERID]),
        ];

        // User Subscribe to course
        $this->auditCourses[(int)$this->id_course] = \Tangerine365\lib\Audit\AuditLog::course($this->id_course, $course_info);
        $this->auditSubscription('Subscribe User to a course', 'enrollment.created', [($already ? 'skipped' : 'success') => [(int)$id_user]], [
          'Source' => 'Quick subscription',
          'Level' => $this->model->getUserLevelList()[$level] ?? $level,
        ]);

        // message to user that is modified
        $msg_composer = new EventMessageComposer();

        $msg_composer->setSubjectLangText('email', '_NEW_USER_SUBSCRIBED_SUBJECT_MODERATORS', false);
        $msg_composer->setBodyLangText('email', '_NEW_USER_SUBSCRIBED_TEXT_MODERATORS', $array_subst);
        $msg_composer->setBodyLangText('sms', '_NEW_USER_SUBSCRIBED_TEXT_SMS_MODERATORS', $array_subst);

        $recipients = [];
        $sql = 'SELECT idUser FROM learning_courseuser WHERE idCourse = ' . $this->id_course . ' AND (level = 6 OR level = 7)';
        $query = sql_query($sql);
        while ($row = sql_fetch_object($query)) {
          $recipients[] = $row->idUser;
        }

        createNewAlert('UserCourseInsertedModerators', 'directory', 'edit', '1', 'User ' . $username . ' was modified', $recipients, $msg_composer);
      }

      $output = ['success' => $result];
      echo $this->json->encode($output);
    }
  }

  protected function _getBackLink()
  {
    if ($this->id_edition != 0) {
      return getBackUi('index.php?r=' . $this->link_edition . '/show&id_course=' . $this->id_course, Lang::t('_BACK', 'standard'));
    } elseif ($this->id_date != 0) {
      return getBackUi('index.php?r=' . $this->link_classroom . '/classroom&id_course=' . $this->id_course, Lang::t('_BACK', 'standard'));
    } else {
      return getBackUi('index.php?r=' . $this->link_course . '/show', Lang::t('_BACK', 'standard'));
    }
  }

  protected function _getJsArrayLevel()
  {
    $first = true;
    $output = '[';
    $list = $this->model->getUserLevelList();
    foreach ($list as $id_level => $level_translation) {
      if ($first) {
        $first = false;
      } else {
        $output .= ',';
      }
      $output .= '{"value":' . $this->json->encode($id_level) . ',"label":' . $this->json->encode($level_translation) . '}';
    }
    $output .= ']';

    return $output;
  }

  protected function _getJsArrayStatus()
  {
    $first = true;
    $output = '[';
    $list = $this->model->getUserStatusList();
    foreach ($list as $id_status => $status_translation) {
      if ($first) {
        $first = false;
      } else {
        $output .= ', ';
      }
      $output .= '{"value":' . $this->json->encode($id_status) . ',"label":' . $this->json->encode($status_translation) . '}';
    }
    $output .= ']';

    return $output;
  }

  public function multimod_dialog()
  {
    if (!$this->permissions['subscribe_course']) {
      $output = ['success' => false, 'message' => $this->_getMessage('no permission')];
      echo $this->json->encode($output);

      return;
    }

    $output = [];

    if (Tangerine365\lib\Get::req('count_sel', DOTY_INT, 0) <= 0) {
      $output['success'] = true;
      $output['header'] = Lang::t('_MOD', 'subscribe') . '&nbsp;';
      $output['body'] = '<p>' . Lang::t('_EMPTY_SELECTION', 'admin_directory') . '</p>';
      echo $this->json->encode($output);

      return;
    }

    $sel_level = Form::getInputCheckbox('multimod_level_set', 'multimod_level_set', 1, false, '') . ' ';
    $sel_status = Form::getInputCheckbox('multimod_status_set', 'multimod_status_set', 1, false, '') . ' ';
    $sel_date_begin = Form::getInputCheckbox('multimod_date_begin_set', 'multimod_date_begin_set', 1, false, '') . ' ';
    $sel_date_expire = Form::getInputCheckbox('multimod_date_expire_set', 'multimod_date_expire_set', 1, false, '') . ' ';

    $sel_date_complete = Form::getInputCheckbox('multimod_date_complete_set', 'multimod_date_complete_set', 1, false, 'disabled') . ' ';

    $sel_date_begin_reset = Form::getInputCheckbox('multimod_date_begin_reset', 'multimod_date_begin_reset', 1, false, '') . ' ';
    $sel_date_expire_reset = Form::getInputCheckbox('multimod_date_expire_reset', 'multimod_date_expire_reset', 1, false, '') . ' ';

    $body = Form::openForm('multimod_dialog', 'ajax.adm_server.php?r=' . $this->link . '/multimod')
      . Form::getDropdown(Lang::t('_LEVEL', 'subscribe'), 'multimod_level', 'multimod_level', $this->model->getUserLevelList(), '', '', $sel_level)
      . Form::getDropdown(Lang::t('_STATUS', 'subscribe'), 'multimod_status', 'multimod_status', $this->model->getUserStatusList(), '', '', $sel_status)
      . Form::getDateField(Lang::t('_DATE_COMPLETE', 'subscribe'), 'multimod_date_complete', 'multimod_date_complete', '', false, false, '', '', $sel_date_complete)
      . Form::getDatefield(Lang::t('_DATE_BEGIN_VALIDITY', 'subscribe'), 'multimod_date_begin', 'multimod_date_begin', '', false, false, '', '', $sel_date_begin)
      . Form::getDateField(Lang::t('_DATE_EXPIRE_VALIDITY', 'subscribe'), 'multimod_date_expire', 'multimod_date_expire', '', false, false, '', '', $sel_date_expire)

      . Form::openFormLine() . $sel_date_begin_reset . '<p>' . Form::getLabel('multimod_date_begin_reset', Lang::t('_RESET', 'subscribe') . ': ' . Lang::t('_DATE_BEGIN_VALIDITY', 'subscribe')) . '</p>' . Form::closeFormLine()
      . Form::openFormLine() . $sel_date_expire_reset . '<p>' . Form::getLabel('multimod_date_expire_reset', Lang::t('_RESET', 'subscribe') . ': ' . Lang::t('_DATE_EXPIRE_VALIDITY', 'subscribe')) . '</p>' . Form::closeFormLine()

      . Form::getHidden('mod_dialog_users', 'users', '')
      . Form::getHidden('id_course', 'id_course', $this->id_course)
      . Form::getHidden('id_edition', 'id_edition', $this->id_edition)
      . Form::getHidden('id_date', 'id_date', $this->id_date)
      . Form::closeForm();

    $output['success'] = true;
    $output['header'] = Lang::t('_MOD', 'subscribe') . '&nbsp;';
    $output['body'] = $body;
    //$output['script'] = 'YAHOO.util.Dom.get("mod_dialog_users").value = DataTableSelector_subscribed_table.toString();';

    $output['__date_inputs'] = $GLOBALS['date_inputs'];

    echo $this->json->encode($output);
  }

  public function multimod()
  {
    if (!$this->permissions['subscribe_course']) {
      $output = ['success' => false, 'message' => $this->_getMessage('no permission')];
      echo $this->json->encode($output);

      return;
    }

    $output = [];

    $users = Tangerine365\lib\Get::req('users', DOTY_STRING, '');
    if ($users == '') {
      $output['success'] = false;
      $output['message'] = Lang::t('_NO_USER_SELECTED', 'subscribe');
    } else {
      $set_level = Tangerine365\lib\Get::req('multimod_level_set', DOTY_INT, 0);
      $set_status = Tangerine365\lib\Get::req('multimod_status_set', DOTY_INT, 0);
      $set_date_begin = Tangerine365\lib\Get::req('multimod_date_begin_set', DOTY_INT, 0);
      $set_date_expire = Tangerine365\lib\Get::req('multimod_date_expire_set', DOTY_INT, 0);
      $reset_date_begin = Tangerine365\lib\Get::req('multimod_date_begin_reset', DOTY_INT, 0);
      $reset_date_expire = Tangerine365\lib\Get::req('multimod_date_expire_reset', DOTY_INT, 0);

      if ($set_level <= 0 && $set_status <= 0 && $set_date_begin <= 0 && $set_date_expire <= 0 && $reset_date_begin <= 0 && $reset_date_expire <= 0) {
        $output['success'] = false;
        $output['message'] = UIFeedback::info($this->_getMessage('no options selected'), true);
      } else {
        $users_list = explode(',', $users);

        require_once _lms_ . '/lib/lib.subscribe.php';
        $sman = new CourseSubscribe_Manager();

        $res1 = true;
        if ($set_level > 0) {
          $new_level = Tangerine365\lib\Get::req('multimod_level', DOTY_INT, -1);
          if ($new_level > 0) {
            $res1 = $sman->updateUserLeveInCourse($users_list, $this->id_course, $new_level);
          }
        }

        $res2 = true;
        if ($set_status > 0) {
          $new_date_complete = Tangerine365\lib\Get::req('multimod_date_complete', DOTY_STRING, '');
          $new_date_complete = Format::dateDb($new_date_complete, 'date');
          $new_status = Tangerine365\lib\Get::req('multimod_status', DOTY_INT, -999);
          if (in_array($new_status, array_keys($this->model->getUserStatusList()))) {
            $res2 = $sman->updateUserStatusInCourse($users_list, $this->id_course, $new_status, $new_date_complete);
          }

          foreach ($users_list as $user) {
            switch ((int)$new_status) {
              case _CUS_SUSPEND:
                require_once _lms_ . '/lib/lib.course.php';
                $formaCourse = new Tangerine365Course($this->id_course);

                require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.eventmanager.php');

                $uinfo = \Tangerine365\lib\Tangerine365::getAclManager()->getUser($user, false);

                $userid = \Tangerine365\lib\Tangerine365::getAclManager()->relativeId($uinfo[ACL_INFO_USERID]);

                $array_subst = [
                  '[url]' => Tangerine365\lib\Get::site_url(),
                  '[firstname]' => $uinfo[ACL_INFO_FIRSTNAME],
                  '[lastname]' => $uinfo[ACL_INFO_LASTNAME],
                  '[username]' => $userid,
                  '[course]' => $formaCourse->course_info['name'],
                ];

                // message to user that is odified
                $msg_composer = new EventMessageComposer();

                $msg_composer->setSubjectLangText('email', '_EVENT_COURSE_EVENT_SUSPENDED_USER_SBJ', false);
                $msg_composer->setBodyLangText('email', '_EVENT_COURSE_EVENT_SUSPENDED_USER_TEXT', $array_subst);

                $msg_composer->setBodyLangText('sms', '_EVENT_COURSE_EVENT_SUSPENDED_USER_TEXT_SMS', $array_subst);

                $acl_manager = \Tangerine365\lib\Tangerine365::getAclManager();

                $permission_godadmin = $acl_manager->getGroupST(ADMIN_GROUP_GODADMIN);
                $permission_admin = $acl_manager->getGroupST(ADMIN_GROUP_ADMIN);

                $course_man = new Man_Course();
                $recipients = $course_man->getIdUserOfLevel($this->id_course, '6');

                $recipients = array_merge($recipients, $acl_manager->getGroupAllUser($permission_godadmin));
                $recipients = array_merge($recipients, $acl_manager->getGroupAllUser($permission_admin));

                createNewAlert(
                  'UserCourseSuspendedSuperAdmin',
                  'directory',
                  'edit',
                  '1',
                  'User ' . $userid . ' was suspended',
                  $recipients,
                  $msg_composer
                );

                break;
              default:
            }
          }
        }

        $res3 = true;
        if ($set_date_begin > 0) {
          $new_date_begin = Tangerine365\lib\Get::req('multimod_date_begin', DOTY_STRING, '');
          $res3 = $sman->updateUserDateBeginValidityInCourse($users_list, $this->id_course, Format::dateDb($new_date_begin, 'date'));
        }

        $res4 = true;
        if ($set_date_expire > 0) {
          $new_date_expire = Tangerine365\lib\Get::req('multimod_date_expire', DOTY_STRING, '');
          $res4 = $sman->updateUserDateExpireValidityInCourse($users_list, $this->id_course, Format::dateDb($new_date_expire, 'date'));
        }

        $res5 = true;
        if ($reset_date_begin > 0) {
          $res5 = $sman->resetValidityDateBegin($this->id_course, 0, $users_list); //$this->id_edition
        }

        $res6 = true;
        if ($reset_date_expire > 0) {
          $res6 = $sman->resetValidityDateExpire($this->id_course, 0, $users_list); //$this->id_edition
        }

        $success = $res1 && $res2 && $res3 && $res4 && $res5 && $res6;
        $output['success'] = $success;

        $applied = [];
        if ($set_level > 0 && isset($new_level) && $new_level > 0) {
          $applied['Level'] = $this->model->getUserLevelList()[$new_level] ?? $new_level;
        }
        if ($set_status > 0 && isset($new_status)) {
          $applied['Status'] = $this->model->getUserStatusList()[$new_status] ?? $new_status;
        }
        if ($set_date_begin > 0) {
          $applied['Validity Start'] = $new_date_begin ?: '(cleared)';
        }
        if ($set_date_expire > 0) {
          $applied['Validity End'] = $new_date_expire ?: '(cleared)';
        }
        if ($reset_date_begin > 0) {
          $applied['Validity Start'] = 'Reset';
        }
        if ($reset_date_expire > 0) {
          $applied['Validity End'] = 'Reset';
        }
        $failed = array_keys(array_filter(['Level' => !$res1, 'Status' => !$res2, 'Validity Start' => !$res3 || !$res5, 'Validity End' => !$res4 || !$res6]));
        $this->auditEnrollment('Bulk Enrollment Update', $success ? 'Enrollments updated in bulk' : 'Bulk enrollment update partially failed', 'enrollment.bulk_updated', $this->auditUsernames($users_list), $applied + ($failed ? ['Failed Changes' => implode(', ', $failed)] : []), null, [
          'result' => $success ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
          'severity' => $success ? 'success' : 'warning',
        ]);
        if (!$success) {
          $message = '';
          if (!$res1) {
            $message .= 'Unable to change level;';
          } //TO DO: make translation
          if (!$res2) {
            $message .= 'Unable to change status;';
          } //TO DO: make translation
          if (!$res3) {
            $message .= 'Unable to change date begin;';
          } //TO DO: make translation
          if (!$res4) {
            $message .= 'Unable to change date expire;';
          } //TO DO: make translation
          $output['message'] = $message;
        }
      }
    }

    echo $this->json->encode($output);
  }

  public function multiplesubscription()
  {
    if (!$this->permissions['subscribe_course']) {
      $this->render('invalid', [
        'message' => $this->_getErrorMessage('no permission'),
        'back_url' => 'index.php?r=' . $this->link_course . '/show',
      ]);

      return;
    } elseif (!$this->checkAdminLimit()) {
      $this->render('invalid', [
        'message' => Lang::t('_SUBSCRIBE_LIMIT_REACHED', 'subscribe'),
        'back_url' => 'index.php?r=' . $this->link_course . '/show',
      ]);

      return;
    }

    require_once _base_ . '/lib/lib.form.php';
    require_once _base_ . '/lib/lib.userselector.php';
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');

    $course_selector = new Selector_Course();
    //$user_selector = new Module__Directory();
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
        Util::jump_to('index.php?r=' . $this->link_course . '/show');
        break;

      case '1':

        //vedo la sessione
        if (isset($_POST['back'])) {
          $course_selector->parseForState($_POST);

          $course_selection = urlencode(Util::serialize($course_selector->getSelection()));

          $user_selector->addFormInfo(Form::getHidden('course_selection', 'course_selection', $course_selection));
        }

        $user_selector->show_user_selector = true;
        $user_selector->show_group_selector = true;
        $user_selector->show_orgchart_selector = true;
        $user_selector->show_orgchart_simple_selector = true;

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

        $user_selector->setUserFilter('exclude', [$this->acl_man->getAnonymousId()]);

        $this->render('multiple_subscription_1', ['model' => $model, 'user_selector' => $user_selector]);
        break;

      case '2':
        $id_cat = Tangerine365\lib\Get::req('id_cat', DOTY_INT, 0);

        if (isset($_POST['okselector'])) {
          $_selection = $user_selector->getSelection();
          $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
          $user_selected = $acl_man->getAllUsersFromSelection($_selection); //$acl_man->getAllUsersFromIdst($_selection);
          //$user_selected = $user_selector->getSelection();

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
                    'back_url' => 'index.php?r=' . $this->link_course . '/show',
                  ]);

                  return;
                }
              }
            }
          }

          if (count($user_selected) == 0) {
            Util::jump_to('index.php?r=' . $this->link . '/multiplesubscription');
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

        $this->render('multiple_subscription_2', ['model' => $model, 'id_cat' => $id_cat, 'course_selector' => $course_selector, 'user_selection' => $user_selection, 'link' => $this->link, 'link_course' => $this->link_course]);
        break;

      case '3':
        $user_selection = $_POST['user_selection'];

        if (isset($_POST['course_selection'])) {
          $course_selection = $_POST['course_selection'];
        } else {
          $course_selector->parseForState($_POST);
          $course_selection = urlencode(Util::serialize($course_selector->getSelection()));
        }

        $control = $model->controlCoursesWithEdition($course_selector->getSelection());

        if ($control && !isset($_POST['edition_selected'])) {
          $this->render('multiple_subscription_2_2', ['model' => $model, 'course_selection' => $course_selection, 'user_selection' => $user_selection, 'courses' => $course_selector->getSelection()]);
        } else {
          $courses = Util::unserialize(urldecode($course_selection));
          $edition_selected = [];

          foreach ($courses as $id_course) {
            if (isset($_POST['edition_' . $id_course])) {
              $edition_selected[$id_course] = (int)$_POST['edition_' . $id_course];
            }
          }

          $model->loadSelectedUser(Util::unserialize(urldecode($user_selection)));

          $this->render('multiple_subscription_3', ['model' => $model, 'course_selection' => $course_selection, 'user_selection' => $user_selection, 'edition_selected' => urlencode(Util::serialize($edition_selected))]);
        }
        break;

      case '4':
        //Start case 4
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');

        if (isset($_POST['undo'])) {
          Util::jump_to('index.php?r=' . $this->link . '/show&id_course=' . $id_course . '&id_edition=' . $id_edition . '&id_date=' . $id_date);
        }

        $user_selection = $_POST['user_selection'];
        $course_selection = $_POST['course_selection'];
        $edition_selected = $_POST['edition_selected'];

        $user_selected = Util::unserialize(urldecode($user_selection));
        $course_selected = Util::unserialize(urldecode($course_selection));
        $edition_selected = Util::unserialize(urldecode($edition_selected));

        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
          $limited_subscribe = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserPreference()->getAdminPreference('admin_rules.limit_course_subscribe');
          $max_subscribe = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserPreference()->getAdminPreference('admin_rules.max_course_subscribe');
          $direct_subscribe = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserPreference()->getAdminPreference('admin_rules.direct_course_subscribe');

          if ($limited_subscribe == 'on') {
            $limited_subscribe = true;
          } else {
            $limited_subscribe = false;
          }

          if ($direct_subscribe == 'on') {
            $direct_subscribe = true;
          } else {
            $direct_subscribe = false;
          }
        } else {
          $limited_subscribe = false;
          $max_subscribe = 0;
          $direct_subscribe = true;
        }

        $just_subscribed_count = 0;
        foreach ($course_selected as $id_course) {
          $outcome = ['success' => [], 'skipped' => [], 'failed' => []];
          $audit_context = ['Source' => 'Bulk subscription'];
          $course_man = new Man_Course();

          $course_info = $course_man->getCourseInfo($id_course);
          $this->auditCourses[(int)$id_course] = \Tangerine365\lib\Audit\AuditLog::course($id_course, $course_info ?: []);

          $user_selected = [];
          if ($_POST['subs']) {
            $subs = explode(',', $_POST['subs']);
            foreach ($subs as $sub) {
              list($user, $level) = explode(':', $sub);
              $user_selected[$user] = $level;
            }
          }

          if ($course_info['course_type'] !== 'classroom' && $course_info['course_edition'] == 0) {
            $model = new SubscriptionAlms($id_course);

            $course_info = $model->getCourseInfoForSubscription();

            $can_subscribe = true;
            $max_num_subscribe = $course_info['max_num_subscribe'];
            $subscribe_method = $course_info['subscribe_method'];

            if ($can_subscribe) {
              require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');

              $formaCourse = new Tangerine365Course($id_course);

              $level_idst = $formaCourse->getCourseLevel($id_course);
              if (count($level_idst) == 0 || $level_idst[1] == '') {
                $level_idst = Tangerine365Course::createCourseLevel($id_course);
              }

              $waiting = 0;
              $user_subscribed = [];
              $user_waiting = [];

              if (!$direct_subscribe) {
                $waiting = 1;
              }

              foreach ($user_selected as $id_user => $lv_sel) {
                if (!$limited_subscribe || $max_subscribe) {
                  if ($lv_sel != 0) {
                    $already = $model->isUserSubscribedToTarget($id_user);
                    //$this->acl_man->addToGroup($level_idst[$lv_sel], $id_user);
                    $this->model->_addToCourseGroup($level_idst[$lv_sel], $id_user);

                    if ($model->subscribeUser($id_user, $lv_sel, $waiting)) {
                      --$max_subscribe;
                      ++$just_subscribed_count;
                      $outcome[$already ? 'skipped' : 'success'][] = (int)$id_user;
                    } else {
                      $this->acl_man->removeFromGroup($level_idst[$lv_sel], $id_user);
                      $outcome['failed'][] = (int)$id_user;
                    }
                  }
                } elseif ($lv_sel != 0) {
                  $outcome['failed'][] = ['idst' => (int)$id_user, 'reason' => 'subscription_limit_reached'];
                }
              } //End While
              $userLevels = array_key_exists('user_level_sel', $_POST) ? $_POST['user_level_sel'] : [];
              reset($userLevels);
            }
          } elseif (isset($edition_selected[$id_course])) {
            if ($course_info['course_type'] === 'classroom') {
              $audit_context['Classroom Date ID'] = (int)$edition_selected[$id_course];
              $model_t = new SubscriptionAlms($id_course, false, $edition_selected[$id_course]);

              $course_info = $model_t->getCourseInfoForSubscription();

              $can_subscribe = true;
              $max_num_subscribe = $course_info['max_num_subscribe'];
              $subscribe_method = $course_info['subscribe_method'];

              if ($can_subscribe) {
                require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');

                $formaCourse = new Tangerine365Course($id_course);

                $level_idst = &$formaCourse->getCourseLevel($id_course);

                if (count($level_idst) == 0 || $level_idst[1] == '') {
                  $level_idst = Tangerine365Course::createCourseLevel($id_course);
                }

                $waiting = 0;
                $user_subscribed = [];
                $user_waiting = [];

                if (!$direct_subscribe) {
                  $waiting = 1;
                }
                foreach ($user_selected as $id_user => $lv_sel) {
                  if (!$limited_subscribe || $max_subscribe) {
                    if ($lv_sel != 0) {
                      $already = $model_t->isUserSubscribedToTarget($id_user);
                      //$this->acl_man->addToGroup($level_idst[$lv_sel], $id_user);
                      $this->model->_addToCourseGroup($level_idst[$lv_sel], $id_user);

                      if ($model_t->subscribeUser($id_user, $lv_sel, $waiting)) {
                        --$max_subscribe;
                        ++$just_subscribed_count;
                        $outcome[$already ? 'skipped' : 'success'][] = (int)$id_user;
                      } else {
                        $this->acl_man->removeFromGroup($level_idst[$lv_sel], $id_user);
                        $outcome['failed'][] = (int)$id_user;
                      }
                    }
                  } elseif ($lv_sel != 0) {
                    $outcome['failed'][] = ['idst' => (int)$id_user, 'reason' => 'subscription_limit_reached'];
                  }
                } //End While
                $userLevels = array_key_exists('user_level_sel', $_POST) ? $_POST['user_level_sel'] : [];
                reset($userLevels);
              }
            } else {
              $audit_context['Edition ID'] = (int)$edition_selected[$id_course];
              $model_t = new SubscriptionAlms($id_course, $edition_selected[$id_course], false);

              $course_info = $model_t->getCourseInfoForSubscription();

              $can_subscribe = true;
              $max_num_subscribe = $course_info['max_num_subscribe'];
              $subscribe_method = $course_info['subscribe_method'];

              if ($can_subscribe) {
                require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');

                $formaCourse = new Tangerine365Course($id_course);

                $level_idst = &$formaCourse->getCourseLevel($id_course);

                if (count($level_idst) == 0 || $level_idst[1] == '') {
                  $level_idst = Tangerine365Course::createCourseLevel($id_course);
                }

                $waiting = 0;
                $user_subscribed = [];
                $user_waiting = [];

                if (!$direct_subscribe) {
                  $waiting = 1;
                }

                foreach ($_POST['user_level_sel'] as $id_user => $lv_sel) {
                  if (!$limited_subscribe || $max_subscribe) {
                    if ($lv_sel != 0) {
                      $already = $model_t->isUserSubscribedToTarget($id_user);
                      //$this->acl_man->addToGroup($level_idst[$lv_sel], $id_user);
                      $this->model->_addToCourseGroup($level_idst[$lv_sel], $id_user);

                      if ($model_t->subscribeUser($id_user, $lv_sel, $waiting)) {
                        --$max_subscribe;
                        ++$just_subscribed_count;
                        $outcome[$already ? 'skipped' : 'success'][] = (int)$id_user;
                      } else {
                        $this->acl_man->removeFromGroup($level_idst[$lv_sel], $id_user);
                        $outcome['failed'][] = (int)$id_user;
                      }
                    }
                  } elseif ($lv_sel != 0) {
                    $outcome['failed'][] = ['idst' => (int)$id_user, 'reason' => 'subscription_limit_reached'];
                  }
                } //End While

                $userLevels = array_key_exists('user_level_sel', $_POST) ? $_POST['user_level_sel'] : [];
                reset($userLevels);
              }
            }
          }

          $this->auditSubscription('Subscribe Users to a course', 'enrollment.created', $outcome, $audit_context, $id_course, !empty($waiting));
        }

        // Save limit preference for admin
        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
          $admin_pref = new AdminPreference();
          $pref = $admin_pref->getAdminRules(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
          if ($pref['admin_rules.limit_course_subscribe'] == 'on') {
            $user_pref = new UserPreferences(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
            $subscribed_count = $user_pref->getPreference('user_subscribed_count');
            $user_pref->setPreference('user_subscribed_count', $subscribed_count + $just_subscribed_count);
          }
        }

        Util::jump_to('index.php?r=' . $this->link_course . '/show&res=_operation_successful');
        //End case 4
        break;
    }
  }

  public function import_csv()
  {
    if (!$this->permissions['subscribe_course']) {
      $this->render('invalid', [
        'message' => $this->_getErrorMessage('no permission'),
        'back_url' => 'index.php?r=' . $this->link_course . '/show',
      ]);

      return;
    }

    require_once _base_ . '/lib/lib.form.php';

    //Step info
    $step = Tangerine365\lib\Get::req('step', DOTY_INT, 1);

    if (isset($_POST['next'])) {
      ++$step;
    }

    if (isset($_POST['back'])) {
      --$step;
    }

    if (isset($_POST['undo'])) {
      $step = 0;
    }

    switch ($step) {
      case '0':
        Util::jump_to('index.php?r=' . $this->link_course . '/show');
        break;

      case '1':
        $course_info = $this->model->getCourseInfoForSubscription();
        $course_name = ($course_info['code'] !== '' ? '[' . $course_info['code'] . '] ' : '') . $course_info['name'];

        $params = [
          'table' => $tb,
          'id_course' => $this->id_course,
          'id_date' => $this->id_date,
          'id_edition' => $this->id_edition,
          'course_name' => $course_name,
          'course_details' => $this->prepareImportPage($course_info),
          'model' => $this->model,
        ];

        $this->render('import_csv_step_1', $params);
        break;

      case '2':
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.upload.php');
        require_once _adm_ . '/lib/lib.import.php';

        $separator = Tangerine365\lib\Get::req('import_separator', DOTY_MIXED, ',');
        $first_row_header = Tangerine365\lib\Get::req('import_first_row_header', DOTY_BOOL, false);
        $sendAlert = Tangerine365\lib\Get::req('send_alert', DOTY_BOOL, false);
        $import_charset = Tangerine365\lib\Get::req('import_charset', DOTY_MIXED, 'UTF-8');

        $formaCourse = new Tangerine365Course($this->id_course);

        $level_idst = $formaCourse->getCourseLevel($this->id_course);

        if (count($level_idst) == 0 || $level_idst[1] == '') {
          $level_idst = Tangerine365Course::createCourseLevel($this->id_course);
        }

        $back_url = 'index.php?r=' . $this->link . '/show&id_course=' . $this->id_course . '&id_edition=' . $this->id_edition . '&id_date=' . $this->id_date;

        // ----------- file upload -----------------------------------------
        if ($_FILES['file_import']['name'] == '') {
          $this->session->getFlashBag()->add('error', Lang::t('_FILEUNSPECIFIED'));
          Util::jump_to($back_url . '&err=_file_unspecified');
        }
        else {
          $path = '/appCore/';
          $savefile = mt_rand(0, 100) . '_' . time() . '_' . sanitize_filename($_FILES['file_import']['name']);

          if (!file_exists(_files_ . $path . $savefile)) {
            sl_open_fileoperations();

            if (!sl_upload($_FILES['file_import']['tmp_name'], $path . $savefile)) {
              sl_close_fileoperations();
              $this->session->getFlashBag()->add('error', Lang::t('_ERROR_UPLOAD', 'subscribe'));
              Util::jump_to($back_url . '&err=_err_upload');
            }

            sl_close_fileoperations();
          } else {
            $this->session->getFlashBag()->add('error', Lang::t('_ERROR_UPLOAD', 'subscribe'));
            Util::jump_to($back_url . '&err=_err_upload');
          }
        }

        $src = new DeceboImport_SourceCSV([
          'filename' => _files_ . $path . $savefile,
          'separator' => $separator,
          'first_row_header' => $first_row_header,
          'import_charset' => $import_charset,
        ]);

        $src->connect();

        $course_info = $this->model->getCourseInfoForSubscription();

        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
          $limited_subscribe = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserPreference()->getAdminPreference('admin_rules.limit_course_subscribe') == 'on';
          $max_subscribe = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserPreference()->getAdminPreference('admin_rules.max_course_subscribe');
          $direct_subscribe = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserPreference()->getAdminPreference('admin_rules.direct_course_subscribe') == 'on';
        } else {
          $limited_subscribe = false;
          $max_subscribe = 0;
          $direct_subscribe = true;
        }
        $waiting = $direct_subscribe ? 0 : 1;

        $user_subscribed = [];
        $results = [];

        // One result per CSV data row; the raw identifier is kept so failed rows still show what was attempted.
        // These rows are the single source for the results page, the downloadable report and the audit event.
        for ($row = $src->get_first_row(); is_array($row) && !empty($row); $row = $src->get_next_row()) {
          $userid = trim((string) ($row[0] ?? ''));
          // idst stays null unless the LMS user record is found; reason is a machine-readable outcome code
          $result = ['username' => $userid, 'lastname' => '', 'firstname' => '', 'status' => 'failed', 'message' => '', 'idst' => null, 'reason' => ''];
          $user_info = $userid !== '' ? $this->acl_man->getUser(false, $userid) : false;
          // User Management shows tenant users without their prefix: retry a short username with the importing admin's own prefix
          if (!$user_info && $userid !== '' && strpos($userid, '/') === false) {
            $adminParts = explode('/', trim((string) $this->acl_man->getUserid(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()), '/'));
            if (count($adminParts) > 1) {
              $user_info = $this->acl_man->getUser(false, $adminParts[0] . '/' . $userid);
            }
          }

          if ($userid === '') {
            $result['message'] = 'Row has no username.';
            $result['reason'] = 'invalid_csv_row';
          } elseif (!$user_info) {
            $result['message'] = 'User does not exist.';
            $result['reason'] = 'user_not_found';
          } else {
            $id_user = $user_info[ACL_INFO_IDST];
            $result['idst'] = (int) $id_user;
            $result['username'] = $this->acl_man->relativeId($user_info[ACL_INFO_USERID]);
            $result['lastname'] = (string) $user_info[ACL_INFO_LASTNAME];
            $result['firstname'] = (string) $user_info[ACL_INFO_FIRSTNAME];

            if ($this->model->isUserSubscribedToTarget($id_user)) {
              $result['status'] = 'skipped';
              $result['message'] = 'User is already subscribed.';
              $result['reason'] = 'already_enrolled';
            } elseif ($limited_subscribe && !$max_subscribe) {
              $result['message'] = 'Your administrator subscription limit has been reached.';
              $result['reason'] = 'subscription_limit_reached';
            } else {
              $this->model->_addToCourseGroup($level_idst['3'], $id_user);

              if ($this->model->subscribeUser($id_user, '3', $waiting)) {
                $result['status'] = 'success';
                $result['message'] = $waiting ? 'User subscribed; waiting for approval.' : 'User subscribed successfully.';
                $user_subscribed[] = $id_user;
                --$max_subscribe;
              } else {
                $this->acl_man->removeFromGroup($level_idst['3'], $id_user);
                $result['message'] = 'Subscription could not be completed.';
                $result['reason'] = 'subscription_failed';
              }
            }
          }

          $results[] = $result;
        }

        $src->close();
        unset($row);

        sl_open_fileoperations();

        sl_unlink(_files_ . $path . $savefile);

        sl_close_fileoperations();

        $course_name = ($course_info['code'] !== '' ? '[' . $course_info['code'] . '] ' : '') . $course_info['name'];

        if ($sendAlert && $user_subscribed) {
          $course_info['id_date'] = $this->id_date;
          $this->model->sendAlert($user_subscribed, $course_info, $sendAlert);
        }

        $counts = array_count_values(array_column($results, 'status'));
        $outcome = ['success' => [], 'skipped' => [], 'failed' => []];
        foreach ($results as $row) {
          $outcome[$row['status']][] = [
            'idst' => $row['idst'],
            'username' => $row['username'],
            'name' => trim($row['firstname'] . ' ' . $row['lastname']),
            'reason' => $row['reason'],
          ];
        }
        $this->auditSubscription('Import Course Subscriptions', 'enrollment.imported', $outcome, [
          'Source' => 'CSV import',
          'File Name' => basename((string) $_FILES['file_import']['name']),
          'Notification Sent' => $sendAlert && $user_subscribed ? 'Yes' : 'No',
        ], null, $waiting);
        $current_user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $file_code = trim(preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $course_info['code']), '-') ?: 'course-' . $this->id_course;

        $params = [
          'results' => $results,
          'summary' => [
            'total' => count($results),
            'success' => $counts['success'] ?? 0,
            'failed' => $counts['failed'] ?? 0,
            'skipped' => $counts['skipped'] ?? 0,
          ],
          'import_info' => [
            'imported_by' => trim($current_user->getFullName() . ' (' . $this->acl_man->relativeId($current_user->getUserId()) . ')'),
            'date' => date('j M Y, H:i'),
            'file_name' => $_FILES['file_import']['name'],
            'file_size' => (int) $_FILES['file_import']['size'],
          ],
          'report_filename' => 'course-subscription-import-report-' . $file_code . '-' . date('Y-m-d-Hi') . '.csv',
          'id_course' => $this->id_course,
          'id_date' => $this->id_date,
          'id_edition' => $this->id_edition,
          'course_name' => $course_name,
          'course_details' => $this->prepareImportPage($course_info),
        ];

        $this->render('import_csv_step_2', $params);
        break;
      default:
        break;
    }
  }

  /**
   * Loads the import pages' CSS/JS and returns the sidebar course details.
   * Edition/date code+name come from $course_info, the rest from the course row.
   */
  private function prepareImportPage(array $course_info): array
  {
    foreach (['css', 'js'] as $type) {
      $file = '/appLms/admin/views/subscription/import_csv.' . $type;
      $url = Tangerine365\lib\Get::rel_path('base') . $file . '?v=' . filemtime(_base_ . $file);
      $type === 'css' ? Util::get_css($url, true, true) : Util::get_js($url, true, true);
    }

    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');
    $course_row = Man_Course::getCourseInfo($this->id_course) ?: [];
    $category = !empty($course_row['idCategory']) ? (new Man_Course())->getCategory($course_row['idCategory']) : null;
    $status_list = [
      CST_PREPARATION => Lang::t('_CST_PREPARATION', 'course'),
      CST_AVAILABLE => Lang::t('_CST_AVAILABLE', 'course'),
      CST_EFFECTIVE => Lang::t('_CST_CONFIRMED', 'course'),
      CST_CONCLUDED => Lang::t('_CST_CONCLUDED', 'course'),
      CST_CANCELLED => Lang::t('_CST_CANCELLED', 'course'),
    ];

    return [
      'name' => $course_info['name'] ?? '',
      'code' => $course_info['code'] ?? '',
      'category' => $category ? basename($category['path']) : '',
      'type' => getCourseTypes()[$course_row['course_type'] ?? ''] ?? '',
      'status' => $status_list[$course_row['status'] ?? ''] ?? '',
      'status_key' => (int) ($course_row['status'] ?? -1),
      'image' => !empty($course_row['img_course'])
        ? $GLOBALS['where_files_relative'] . '/appLms/' . rtrim(Tangerine365\lib\Get::sett('pathcourse'), '/') . '/' . $course_row['img_course']
        : '',
    ];
  }

  /**
   * Sample CSV for import_csv: the importer only reads column 1 (username).
   * Sent without a BOM, which the importer would otherwise keep in the first username.
   */
  public function import_csv_template()
  {
    if (!$this->permissions['subscribe_course']) {
      $this->render('invalid', [
        'message' => $this->_getErrorMessage('no permission'),
        'back_url' => 'index.php?r=' . $this->link_course . '/show',
      ]);

      return;
    }

    $csv = "username\r\njdoe\r\nasmith\r\n";

    while (ob_get_level()) {
      ob_end_clean();
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="course-subscription-import-template.csv"');
    header('Content-Length: ' . strlen($csv));
    header('Cache-Control: private');
    echo $csv;
    exit();
  }

  public function import_course()
  {
    if (!$this->permissions['subscribe_course']) {
      $this->render('invalid', [
        'message' => $this->_getErrorMessage('no permission'),
        'back_url' => 'index.php?r=' . $this->link_course . '/show',
      ]);

      return;
    }

    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');

    $course_selector = new Selector_Course();
    $course_selector->parseForState($_POST);

    if (isset($_POST['undo'])) {
      Util::jump_to('index.php?r=' . $this->link . '/show&amp;id_course=' . $this->model->getIdCourse());
    }

    if (isset($_POST['import'])) {
      $course_selected = $course_selector->getSelection();

      if (count($course_selected) == 0) {
        Util::jump_to('index.php?r=' . $this->link . '/import_course&amp;load=1&amp;id_course=' . $this->model->getIdCourse() . '&err=_no_course_sel');
      }

      require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');

      $formaCourse = new Tangerine365Course($this->id_course);

      $level_idst = $formaCourse->getCourseLevel($this->id_course);
      if (count($level_idst) == 0 || $level_idst[1] == '') {
        $level_idst = Tangerine365Course::createCourseLevel($this->id_course);
      }

      $query = 'SELECT idUser, MIN(level) AS level'
        . ' FROM %lms_courseuser'
        . ' WHERE idCourse IN (' . implode(',', $course_selected) . ')'
        . ' GROUP BY idUser';

      $result = sql_query($query);

      if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
        $limited_subscribe = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserPreference()->getAdminPreference('admin_rules.limit_course_subscribe');
        $max_subscribe = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserPreference()->getAdminPreference('admin_rules.max_course_subscribe');
        $direct_subscribe = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserPreference()->getAdminPreference('admin_rules.direct_course_subscribe');

        if ($limited_subscribe == 'on') {
          $limited_subscribe = true;
        } else {
          $limited_subscribe = false;
        }

        if ($direct_subscribe == 'on') {
          $direct_subscribe = true;
        } else {
          $direct_subscribe = false;
        }
      } else {
        $limited_subscribe = false;
        $max_subscribe = 0;
        $direct_subscribe = true;
      }

      require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');

      $formaCourse = new Tangerine365Course($this->id_course);

      $level_idst = $formaCourse->getCourseLevel($this->id_course);

      if (count($level_idst) == 0 || $level_idst[1] == '') {
        $level_idst = Tangerine365Course::createCourseLevel($this->id_course);
      }

      $waiting = 0;

      if (!$direct_subscribe) {
        $waiting = 1;
      }

      $outcome = ['success' => [], 'skipped' => [], 'failed' => []];
      while (list($id_user, $level) = sql_fetch_row($result)) {
        if (!$limited_subscribe || $max_subscribe) {
          $already = $this->model->isUserSubscribedToTarget($id_user);
          if ($this->model->subscribeUser($id_user, $level, $waiting)) {
            //$this->acl_man->addToGroup($level_idst[$level], $id_user);
            $this->model->_addToCourseGroup($level_idst[$level], $id_user);
            --$max_subscribe;
            $outcome[$already ? 'skipped' : 'success'][] = (int)$id_user;
          } else {
            $outcome['failed'][] = (int)$id_user;
          }
        } else {
          $outcome['failed'][] = ['idst' => (int)$id_user, 'reason' => 'subscription_limit_reached'];
        }
      }

      $this->auditSubscription('Subscribe Users to a course', 'enrollment.created', $outcome, [
        'Source' => 'Imported from other courses',
        'Source Course IDs' => implode(', ', array_map('intval', $course_selected)),
      ], null, $waiting);

      Util::jump_to('index.php?r=' . $this->link . '/show&amp;id_course=' . $this->model->getIdCourse() . '&res=_import_ok');
    } else {
      $id_cat = Tangerine365\lib\Get::req('id_cat', DOTY_INT, 0);

      if (isset($_GET['load']) && $_GET['load'] == 1) {
        $course_selector->resetSelection([]);
      }

      if (isset($_GET['err']) && $_GET['err'] !== '') {
        UIFeedback::error(Lang::t(strtoupper($_GET['err']), 'subscription'));
      }

      $course_info = $this->model->getCourseInfoForSubscription();
      $course_name = ($course_info['code'] !== '' ? '[' . $course_info['code'] . '] ' : '') . $course_info['name'];

      $this->render('import_course', [
        'model' => $this->model,
        'id_cat' => $id_cat,
        'course_selector' => $course_selector,
        'course_name' => $course_name,
        'id_course' => $this->id_course,
        'id_edition' => $this->id_edition,
        'id_date' => $this->id_date,
      ]);
    }
  }

  public function copy_course()
  {
    $users = Tangerine365\lib\Get::req('users', DOTY_STRING, '');
    $move = Tangerine365\lib\Get::req('move', DOTY_STRING, '');

    if (!$this->permissions['subscribe_course']) {
      $this->render('invalid', [
        'message' => $this->_getErrorMessage('no permission'),
        'back_url' => 'index.php?r=' . $this->link_course . '/show',
      ]);

      return;
    }

    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');

    $course_selector = new Selector_Course();
    $course_selector->parseForState($_POST);

    if (isset($_POST['undo'])) {
      Util::jump_to('index.php?r=' . $this->link . '/show&amp;id_course=' . $this->model->getIdCourse());
    }

    if (isset($_POST['copy'])) {
      $course_selected = $course_selector->getSelection();

      if (count($course_selected) == 0) {
        Util::jump_to('index.php?r=' . $this->link . '/copy_course&amp;load=1&amp;id_course=' . $this->model->getIdCourse() . '&err=_no_course_sel');
      }

      require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');

      $arr_users = array_filter(array_map('sanitizeInt', explode(',', $users)));
      $moved_from = [];

      foreach ($course_selected as $id_course) {
        $formaCourse = new Tangerine365Course($id_course);

        $level_idst = &$formaCourse->getCourseLevel($id_course);
        if (count($level_idst) == 0 || $level_idst[1] == '') {
          $level_idst = Tangerine365Course::createCourseLevel($id_course);
        }

        $query = 'SELECT idUser, MIN(level) AS level'
          . ' FROM %lms_courseuser'
          . ' WHERE idUser IN (' . (implode(',', $arr_users) ?: '0') . ')'
          . ' GROUP BY idUser';

        $result = sql_query($query);

        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
          $limited_subscribe = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserPreference()->getAdminPreference('admin_rules.limit_course_subscribe');
          $max_subscribe = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserPreference()->getAdminPreference('admin_rules.max_course_subscribe');
          $direct_subscribe = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserPreference()->getAdminPreference('admin_rules.direct_course_subscribe');

          if ($limited_subscribe == 'on') {
            $limited_subscribe = true;
          } else {
            $limited_subscribe = false;
          }

          if ($direct_subscribe == 'on') {
            $direct_subscribe = true;
          } else {
            $direct_subscribe = false;
          }
        } else {
          $limited_subscribe = false;
          $max_subscribe = 0;
          $direct_subscribe = true;
        }

        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');

        $formaCourse = new Tangerine365Course($id_course);

        $level_idst = $formaCourse->getCourseLevel($id_course);

        if (count($level_idst) == 0 || $level_idst[1] == '') {
          $level_idst = Tangerine365Course::createCourseLevel($id_course);
        }

        $waiting = 0;

        if (!$direct_subscribe) {
          $waiting = 1;
        }

        $old_id_course = isset($_GET['id_course']) ? sanitizeInt($_GET['id_course']) : null;

        // $this->model is bound to the source course: subscribe through a model bound to the target
        $target_model = new SubscriptionAlms($id_course);
        $outcome = ['success' => [], 'skipped' => [], 'failed' => []];
        while (list($id_user, $level) = sql_fetch_row($result)) {
          if (!$limited_subscribe || $max_subscribe) {
            $already = $target_model->isUserSubscribedToTarget($id_user);
            if ($target_model->subscribeUser($id_user, $level, $waiting)) {
              //$this->acl_man->addToGroup($level_idst[$level], $id_user);
              $this->model->_addToCourseGroup($level_idst[$level], $id_user);
              --$max_subscribe;
              $outcome[$already ? 'skipped' : 'success'][] = (int)$id_user;
            } else {
              $outcome['failed'][] = (int)$id_user;
            }
          } else {
            $outcome['failed'][] = ['idst' => (int)$id_user, 'reason' => 'subscription_limit_reached'];
          }
        }

        $this->auditSubscription('Subscribe Users to a course', 'enrollment.created', $outcome, [
          'Source' => ($move ? 'Moved' : 'Copied') . ' from course #' . (int)$this->id_course,
        ], $id_course, $waiting);

        if ($move && $old_id_course !== null) {
          $db = \Tangerine365\db\DbConn::getInstance();
          if (!empty($arr_users)) {
              $sql = "
                  DELETE FROM learning_courseuser
                  WHERE idUser IN (" . implode(',', $arr_users) . ")
                  AND idCourse = $old_id_course
              ";
              if ($db->query($sql)) {
                $moved_from[$old_id_course][] = (int)$id_course;
              }
          }
        }
      }

      foreach ($moved_from as $source_course => $targets) {
        $this->auditEnrollment('Unsubscribe Users from a course', (count($arr_users) === 1 ? 'User moved to another course' : 'Users moved to another course'), 'enrollment.deleted', $this->auditUsernames($arr_users), [
          'Moved To Course IDs' => implode(', ', $targets),
        ], $source_course);
      }

      Util::jump_to('index.php?r=' . $this->link . '/show&amp;id_course=' . $this->model->getIdCourse() . '&res=_copy_ok');

      ////////////////////////////////
    } else {
      $id_cat = Tangerine365\lib\Get::req('id_cat', DOTY_INT, 0);

      if (isset($_GET['load']) && $_GET['load'] == 1) {
        $course_selector->resetSelection([]);
      }

      if (isset($_GET['err']) && $_GET['err'] !== '') {
        UIFeedback::error(Lang::t(strtoupper($_GET['err']), 'subscription'));
      }

      $course_info = $this->model->getCourseInfoForSubscription();
      $course_name = ($course_info['code'] !== '' ? '[' . $course_info['code'] . '] ' : '') . $course_info['name'];

      $this->render('copy_course', [
        'model' => $this->model,
        'id_cat' => $id_cat,
        'users' => $users,
        'move' => $move,
        'course_selector' => $course_selector,
        'course_name' => $course_name,
        'id_course' => $this->id_course,
        'id_edition' => $this->id_edition,
        'id_date' => $this->id_date,
      ]);
    }
  }

  //--- catalogue subscription -------------------------------------------------
  //----------------------------------------------------------------------------

  protected function _getCatalogueCourses($id_catalogue, $filter = false)
  {
    $output = [];

    $db = \Tangerine365\db\DbConn::getInstance();
    $entries = [];
    $query = 'SELECT idEntry FROM %lms_catalogue_entry '
      . " WHERE idCatalogue = '" . $id_catalogue . "' AND  type_of_entry = 'course'";
    $res = $db->query($query);
    while (list($idEntry) = sql_fetch_row($res)) {
      $entries[] = $idEntry;
    }

    if (is_array($filter)) {
      $entries = array_intersect($entries, $filter);
    }

    if (count($entries) > 0) {
      $query = 'SELECT * FROM %lms_course '
        . ' WHERE idCourse IN (' . implode(',', $entries) . ')';
      $res = $db->query($query);
      while ($cinfo = $db->fetch_obj($res)) {
        $output[$cinfo->idCourse] = $cinfo;
      }
    }

    return $output;
  }

  protected function _getCatalogueName($id_catalogue)
  {
    if ((int)$id_catalogue <= 0) {
      return false;
    }
    $db = \Tangerine365\db\DbConn::getInstance();
    $query = "SELECT name, description FROM %lms_catalogue WHERE idCatalogue='" . (int)$id_catalogue . "'";
    $res = $db->query($query);
    list($name, $description) = $db->fetch_row($res);

    return $name;
  }

  public function cataloguesubscribeusersTask()
  {
    require_once _adm_ . '/lib/lib.directory.php';
    require_once _adm_ . '/class.module/class.directory.php';
    require_once _lms_ . '/lib/lib.course.php';
    require_once _lms_ . '/lib/lib.edition.php';
    require_once _lms_ . '/lib/lib.date.php';

    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    $edition_man = new EditionManager();
    $date_man = new DateManager();

    $id_catalogue = Tangerine365\lib\Get::req('id_catalogue', DOTY_INT, 0);

    $back_url = 'index.php?modname=catalogue&op=catlist&of_platform=lms';
    $jump_url = 'index.php?r=' . $this->link . '/cataloguesubscribeusers';

    //if we are a subadmin, check which courses/catalogues we can see
    $can_see_catalogue = true;
    if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
      require_once _base_ . '/lib/lib.preference.php';
      $adminManager = new AdminPreference();
      $admin_courses = $adminManager->getAdminCourse(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
      $all_courses = false;
      if (isset($admin_courses['course'][0])) {
        $all_courses = true;
      }
      if (isset($admin_courses['course'][-1])) {
        require_once _lms_ . '/lib/lib.catalogue.php';
        $cat_man = new Catalogue_Manager();

        $admin_courses['catalogue'] = $cat_man->getUserAllCatalogueId(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());

        if (count($admin_courses['catalogue']) == 0 && Tangerine365\lib\Get::sett('on_catalogue_empty', 'off') == 'on') {
          $all_courses = true;
        }
      }
      if (!isset($admin_courses['catalogue'][$id_catalogue])) {
        $can_see_catalogue = false;
      }
    }

    //invalid specified catalogue
    if ($id_catalogue <= 0 || !$can_see_catalogue) {
      $this->render('invalid', [
        'message' => Lang::t('_INVALID_CATALOGUE', 'subscribe'),
        'back_url' => $back_url,
      ]);

      return;
    }

    //check if the selected catalogue has any courses
    $courses_list = $this->_getCatalogueCourses($id_catalogue, (isset($admin_courses['course']) ? $admin_courses['course'] : false));
    if (count($courses_list) <= 0) {
      $this->render('invalid', [
        'message' => Lang::t('_NO_COURSES_IN_THE_CATALOGUE', 'subscribe'),
        'back_url' => $back_url,
      ]);

      return;
    }

    $name = $this->_getCatalogueName($id_catalogue);

    if (isset($_POST['cancelselector'])) {
      //--- UNDO: return to catalogue list -------------------------------------
      Util::jump_to($back_url);
    } elseif (isset($_POST['okselector'])) {
      //--- USERS SELECTION IS CONFIRMED: now select editions (if any) ---------
      //check user selection
      $_selector = new UserSelector();
      $json = new Services_JSON();
      $_entity_selected = $_selector->getSelection();
      $user_selected = &$acl_man->getAllUsersFromSelection($_entity_selected);

      //free some memory from garbage variables
      unset($_selector);
      unset($_entity_selected);

      //if no user selected, than give invalid screen
      if (!is_array($user_selected) || count($user_selected) <= 0) {
        $this->render('invalid', [
          'message' => Lang::t('_EMPTY_SELECTION', 'subscribe'),
          'back_url' => $back_url,
        ]);

        return;
      }

      //extract editions info data by courses
      $editions_list = $edition_man->getEditionsInfoByCourses(array_keys($courses_list), true);

      //extract editions info data by courses
      $classrooms_list = $date_man->getDatesInfoByCourses(array_keys($courses_list), true);

      $tables = [
        'editions' => false,
        'classrooms' => false,
      ];

      //check if the catalogue has editions; if any, than set the editions selector
      if (count($editions_list) > 0 || count($classrooms_list) > 0) {
        //set title
        $page_title_arr = getContentHeader($name, [
          ['label' => Lang::t('_SUBSCRIBE', 'subscribe'), 'url' => $back_url],
          ['label' => $name],
          ['label' => Lang::t('_SUBSCRIBE', 'subscribe')]
        ]);

        if (count($editions_list) > 0) {
          //instantiate a new table for editions selection
          require_once _base_ . '/lib/lib.table.php';
          $tb = new Table(
            0,
            Lang::t('_CATALOGUE_SUBSCRIBE_CHOOSE_EDITIONS', 'subscribe'),
            Lang::t('_CATALOGUE_SUBSCRIBE_CHOOSE_EDITIONS', 'subscribe')
          );
          $head_style = ['align_center', '', 'align_center'];
          $head_label = [
            Lang::t('_COURSE_CODE', 'course'),
            Lang::t('_COURSE_NAME', 'course'),
            Lang::t('_CLASSROOM_EDITION', 'course'),
          ];
          $tb->addHead($head_label, $head_style);

          //set table rows
          foreach ($editions_list as $id_course => $editions) {
            $line = [];

            $cinfo = $courses_list[$id_course];

            $line[] = $cinfo->code;
            $line[] = $cinfo->name;

            //create the dropdown with the editions for every course
            $_dropdown = [];
            foreach ($editions as $id_edition => $ed_info) {
              $_line_content = '';

              //print begin and end date
              if ($ed_info->date_begin != '') {
                $_line_content .= '[' . $ed_info->code . '] ' . $ed_info->name . ' '
                  . '(' . Format::date($ed_info->date_begin, 'date')
                  . ' - ' . Format::date($ed_info->date_end, 'date') . ')';
              }

              //check if the string is valid
              if ($_line_content == '') {
                //...
              }

              //add to dropdown list and sort the list alphabetically
              $_dropdown[$id_edition] = $_line_content;
              asort($_dropdown);
            }

            $line[] = Form::getInputDropdown('dropdown', 'sel_editions_' . $id_course, 'sel_editions[' . $id_course . ']', $_dropdown, false, '');

            $tb->addBody($line);
          }

          $tables['editions'] = $tb;
        }

        if (count($classrooms_list) > 0) {
          //instantiate a new table for editions selection
          require_once _base_ . '/lib/lib.table.php';
          $tb = new Table(
            0,
            Lang::t('_COURSE_TYPE_EDITION', 'course'),
            Lang::t('_CLASSROOM', 'standard')
          );
          $head_style = ['align_center', '', 'align_center'];
          $head_label = [
            Lang::t('_COURSE_CODE', 'course'),
            Lang::t('_COURSE_NAME', 'course'),
            Lang::t('_CLASSROOM_EDITION', 'course'),
          ];
          $tb->addHead($head_label, $head_style);

          //set table rows
          foreach ($classrooms_list as $id_course => $classrooms) {
            $line = [];

            $cinfo = $courses_list[$id_course];

            $line[] = $cinfo->code;
            $line[] = $cinfo->name;

            //create the dropdown with the editions for every course
            $_dropdown = [];
            foreach ($classrooms as $id_date => $cl_info) {
              $_line_content = '';

              //print begin and end date
              if ($cl_info->date_begin != '') {
                $_line_content .= '[' . $cl_info->code . '] ' . $cl_info->name . ' '
                  . '(' . Format::date($cl_info->date_begin, 'date')
                  . ' - ' . Format::date($cl_info->date_end, 'date') . ')';
              }

              //check if the string is valid
              if ($_line_content == '') {
                //...
              }

              //add to dropdown list and sort the list alphabetically
              $_dropdown[$id_date] = $_line_content;
              asort($_dropdown);
            }

            $line[] = Form::getInputDropdown('dropdown', 'sel_classrooms_' . $id_course, 'sel_classrooms[' . $id_course . ']', $_dropdown, false, '');

            $tb->addBody($line);
          }

          $tables['classrooms'] = $tb;
        }

        $this->render('catalogue_editions', [
          'id_catalogue' => $id_catalogue,
          'page_title_arr' => $page_title_arr,
          'num_users_selected' => count($user_selected),
          '_sel_users' => $json->encode($user_selected),
          'tables' => $tables,
        ]);
      } else {
        //no editions in the catalogue's courses, call the save operation directly
        $data = [];
        foreach ($user_selected as $user) {
          foreach ($courses_list as $idCourse => $course) {
            $data[] = [$user, $idCourse, false, false];
          }
        }

        $num_subscribed = $this->_subscribeUsersToCatalogue($data);

        Util::jump_to($back_url . '&res=' . $num_subscribed); //_operation_successful
      }
    } else {
      //--- USER SELECTION IS IN PROGRESS: show selector -----------------------
      $user_select = new UserSelector();

      $user_select->show_user_selector = true;
      $user_select->show_group_selector = true;
      $user_select->show_orgchart_selector = true;
      //$user_select->show_orgchart_simple_selector = TRUE;
      //filter selectable user by sub-admin permission
      $user_select->setUserFilter('exclude', [$this->acl_man->getAnonymousId()]);
      if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
        require_once _base_ . '/lib/lib.preference.php';
        $adminManager = new AdminPreference();
        $admin_tree = $adminManager->getAdminTree(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST());
        $admin_users = $this->acl_man->getAllUsersFromIdst($admin_tree);
        $user_select->setUserFilter('user', $admin_users);
        $user_select->setUserFilter('group', $admin_tree);
      }

      if (Tangerine365\lib\Get::req('is_updating', DOTY_INT, false)) {
        //...
      } else {
        $user_select->requested_tab = PEOPLEVIEW_TAB;
        $user_select->resetSelection(/* ... */);
      }

      $page_title_arr = getContentHeader($name, [
        ['label' => Lang::t('_SUBSCRIBE', 'subscribe'), 'url' => $back_url],
        ['label' => $name],
      ]);
      cout($page_title_arr . '<div class="std_block">', 'content');

      $user_select->addFormInfo(
        Form::getHidden('is_updating', 'is_updating', 1) .
        Form::getHidden('id_catalogue', 'id_catalogue', $id_catalogue)
      );
      $user_select->loadSelector(
        Util::str_replace_once('&', '&amp;', $jump_url),
        false,
        false,
        true
      );
    }
  }

  /*
     * insert subscriptions in the DB
     */

  public function cataloguesubscribesaveTask()
  {
    require_once _base_ . '/lib/lib.json.php';

    $back_url = 'index.php?modname=catalogue&op=catlist&of_platform=lms';

    //invalid specified catalog
    $id_catalogue = Tangerine365\lib\Get::req('id_catalogue', DOTY_INT, 0);
    if ($id_catalogue <= 0) {
      $this->render('invalid', [
        'message' => Lang::t('_INVALID_CATALOGUE', 'subscribe'),
        'back_url' => $back_url,
      ]);

      return;
    }

    $courses_list = $this->_getCatalogueCourses($id_catalogue);

    $editions = Tangerine365\lib\Get::req('sel_editions', DOTY_MIXED, []);
    if (count($editions) <= 0) {
      //...
    }

    $classrooms = Tangerine365\lib\Get::req('sel_classrooms', DOTY_MIXED, []);
    if (count($classrooms) <= 0) {
      //...
    }

    //"unzip" user selection from user selector
    $json = new Services_JSON(SERVICES_JSON_LOOSE_TYPE);
    $user_selection = $json->decode(Tangerine365\lib\Get::req('user_selection', DOTY_STRING, '[]'));

    if (!is_array($user_selection) || count($user_selection) <= 0) {
      $this->render('invalid', [
        'message' => Lang::t('_EMPTY_SELECTION', 'subscribe'),
        'back_url' => $back_url,
      ]);

      return;
    }

    $data = [];
    foreach ($user_selection as $user) {
      foreach ($courses_list as $idCourse => $course) {
        $data[] = [
          $user,
          $idCourse,
          array_key_exists($idCourse, $editions) ? (int)$editions[$idCourse] : false,
          array_key_exists($idCourse, $classrooms) ? (int)$classrooms[$idCourse] : false,
        ];
      }
    }

    $num_subscribed = $this->_subscribeUsersToCatalogue($data);

    Util::jump_to($back_url . '&res=_operation_successful');
  }

  protected function _subscribeUsersToCatalogue($data)
  {
    require_once _lms_ . '/lib/lib.course.php';
    require_once _lms_ . '/lib/lib.subscribe.php';
    require_once _lms_ . '/lib/lib.edition.php';
    require_once _lms_ . '/lib/lib.date.php';

    $subscribe_man = new CourseSubscribe_Manager();
    $edition_man = new EditionManager();
    $date_man = new DateManager();

    $user_subscribed = [];
    $user_waiting = [];

    //check users who are already subscribed in any selected course
    $arr_courses = [];
    foreach ($data as $value) {
      list($id_user, $id_course, $id_edition, $id_date) = $value;
      $arr_courses[] = $id_course;
    }

    $arr_editions = $edition_man->getCourseEditions($arr_courses);
    $arr_classrooms = $date_man->getCourseDate($arr_courses);

    //get subscriptions to courses and editions
    $already_courses = $subscribe_man->getCourseSubscribedUserIdst($arr_courses, true);
    $already_editions = $edition_man->getEditionSubscribed($arr_editions, true);
    $already_classrooms = $date_man->getDatesSubscribed(array_keys($arr_classrooms), true);

    //subscribe users
    $count_u = 0;
    $count_e = 0;
    $count_d = 0;
    $lv_user = 3; //only students can be managed for multiple subscriptions
    $waiting = false; //no waiting condition

    reset($data);
    $outcomes = [];
    foreach ($data as $value) {
      list($id_user, $id_course, $id_edition, $id_date) = $value;

      $_u_subscribed = false;
      $_u_already = $id_date ? isset($already_classrooms[$id_date][$id_user]) : ($id_edition ? isset($already_editions[$id_edition][$id_user]) : isset($already_courses[$id_course][$id_user]));
      if ($id_date) {
        if (!isset($already_classrooms[$id_date][$id_user])) {
          //subscribe to classroom
          $res = $date_man->subscribeUserToDate($id_user, $id_course, $id_date, $lv_user, $waiting);
          if ($res) {
            ++$count_d;
          }
          if ($res) {
            $_u_subscribed = true;
          }    // user subscribed
        }
      } elseif ($id_edition) {
        if (!isset($already_editions[$id_edition][$id_user])) {
          //subscribe to edition
          $res = $edition_man->subscribeUserToEdition($id_user, $id_course, $id_edition, $lv_user, $waiting);
          if ($res) {
            ++$count_e;
          }
          if ($res) {
            $_u_subscribed = true;
          }    // user subscribed
        }
      } else {
        if (!isset($already_courses[$id_course][$id_user])) {
          //subscribe to course
          $res = $subscribe_man->subscribeUserToCourse($id_user, $id_course, $lv_user, $waiting);
          if ($res) {
            ++$count_u;
          }
          if ($res) {
            $_u_subscribed = true;
          }    // user subscribed
        }
      }
      $outcomes[$id_course][$_u_already ? 'skipped' : ($_u_subscribed ? 'success' : 'failed')][] = (int)$id_user;
      if ($_u_subscribed) {
        // user subscribed
        $formaCourse = new Tangerine365Course($id_course);
        $level_idst = &$formaCourse->getCourseLevel($id_course);
        if (count($level_idst) == 0 || $level_idst[1] == '') {
          $level_idst = Tangerine365Course::createCourseLevel($id_course);
        }
        $this->model->_addToCourseGroup($level_idst[$lv_user], $id_user);
      }
    }

    /*
          //send alerts
          if(!empty($user_subscribed)) {
          _sendSubscribedAlert($user_subscribed, $course_info);
          }

          if(!empty($user_waiting)) {
          _sendWaitingAlert($user_waiting, $course_info);
          }
         */
    foreach ($outcomes as $id_course => $outcome) {
      $this->auditSubscription('Subscribe Users to a course', 'enrollment.created', $outcome, ['Source' => 'Catalogue subscription'], $id_course);
    }

    return $count_u + $count_e + $count_d;
  }

  //dialog for fast subscribing of an user to courses
  public function fast_subscribe_dialog()
  {
    require_once _lms_ . '/lib/lib.subscribe.php';
    $subscribe_man = new CourseSubscribe_Manager();

    $this->render('fast_subscribe_dialog', [
      'title' => Lang::t('_SUBSCRIBE', 'subscribe'),
      'levels' => $subscribe_man->getUserLevel(),
      'selected_level' => 3, //student level
      'json' => $this->json,
    ]);
  }

  public function fast_subscribe_dialog_action()
  {
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');
    $man_course = new Man_Course();
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, 0);
    $id_course = Tangerine365\lib\Get::Req('id_course', DOTY_INT, 0);
    $level = Tangerine365\lib\Get::Req('level', DOTY_INT, 3); //default: student level

    $userid = Tangerine365\lib\Get::req('userid', DOTY_STRING, '');
    if (isCloudInstance()) {
      $userid = TenantContext::formatUserId($userid);
    }
    $course = Tangerine365\lib\Get::req('course', DOTY_STRING, '');
    if ($course != '') {
      $course = trim(preg_replace('|^\[([^\]]*)\][\s]*|i', '', $course));
    } //eliminates che code from the course name

    $id_user = $acl_man->getUserST($userid);
    $id_course = $man_course->getCourseIdByName($course);

    //check if input is correct
    if ($id_user <= 0 || $id_course <= 0) {
      $output['success'] = false;
      $output['message'] = $id_user <= 0 ? Lang::t('_ERR_INVALID_USER', 'standard') : 'Invalid course.'; //'Invalid input. COURSE: '.$id_course.'; USER: '.$id_user;
      echo $this->json->encode($output);

      return;
    }

    //check if there are any edition/classroom selected
    $edition = Tangerine365\lib\Get::req('edition', DOTY_INT, 0);
    $classroom = Tangerine365\lib\Get::Req('classroom', DOTY_INT, 0);
    $cinfo = $man_course->getCourseInfo($id_course);
    if ($cinfo['course_edition'] > 0) {
      $classroom = 0;
    } else {
      $edition = 0;
    }
    if ($cinfo['course_type'] == 'classroom') {
      $edition = 0;
    }

    if ($cinfo['course_type'] == 'classroom' && $classroom <= 0) {
      $output['success'] = false;
      $output['message'] = Lang::t('_CLASSROOM', 'standard') . ': ' . Lang::t('_EMPTY_SELECTION', 'standard');
      echo $this->json->encode($output);

      return;
    }

    $_model = new SubscriptionAlms($id_course, ($edition > 0 ? $edition : false), ($classroom > 0 ? $classroom : false));
    $this->auditCourses[(int)$id_course] = \Tangerine365\lib\Audit\AuditLog::course($id_course, $cinfo ?: []);
    $audit_context = ['Source' => 'Fast subscription dialog'];
    if ($edition > 0) {
      $audit_context['Edition ID'] = $edition;
    }
    if ($classroom > 0) {
      $audit_context['Classroom Date ID'] = $classroom;
    }

    //check if user is already subscribed
    if ($_model->isUserSubscribed($id_user)) {
      $this->auditSubscription('Subscribe User to a course', 'enrollment.created', ['skipped' => [(int)$id_user]], $audit_context, $id_course);
      $output['success'] = false;
      $output['message'] = Lang::t('_USER_ALREADY_SUBSCRIBED', 'course') . ': ' . $userid;
      echo $this->json->encode($output);
      return;
    }

    //subscribe user
    $res = $_model->subscribeUser($id_user, $level, false);
    $this->auditSubscription('Subscribe User to a course', 'enrollment.created', [($res ? 'success' : 'failed') => [(int)$id_user]], $audit_context + [
      'Level' => $this->model->getUserLevelList()[$level] ?? $level,
    ], $id_course);
    if ($res) {
      $formaCourse = new Tangerine365Course($id_course);
      $level_idst = &$formaCourse->getCourseLevel($id_course);
      if (count($level_idst) == 0 || $level_idst[1] == '') {
        $level_idst = Tangerine365Course::createCourseLevel($id_course);
      }
      //$this->acl_man->addToGroup($level_idst[$level], $id_user);
      $this->model->_addToCourseGroup($level_idst[$level], $id_user);
    }

    $output['success'] = $res ? true : false;
    if (!$res) {
      $output['message'] = Lang::t('_ERROR_WHILE_SAVING', 'standard');
    } else {
      $output['message'] = Lang::t('_GOTO_COURSE_T', 'course');
    }
    echo $this->json->encode($output);
  }

  public function show_inline_editorTask()
  {
    $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);
    $id_edition = Tangerine365\lib\Get::req('id_edition', DOTY_INT, 0);
    $id_path = Tangerine365\lib\Get::req('id_path', DOTY_INT, 0);
    $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, 0);
    $acl_man = new Tangerine365ACLManager();

    require_once _lms_ . '/lib/lib.course.php';
    require_once _lms_ . '/lib/lib.subscribe.php';

    if ($id_user <= 0) {
      echo $this->json->encode(['success' => true]);

      return;
    }

    //Update info
    $new_value = Tangerine365\lib\Get::req('new_value', DOTY_MIXED, '');
    $old_value = Tangerine365\lib\Get::req('old_value', DOTY_MIXED, '');
    $col = Tangerine365\lib\Get::req('col', DOTY_STRING, '');

    // Get courses from path
    if ($id_path > 0) {
      require_once _lms_ . '/lib/lib.coursepath.php';
      $cman = new CoursePath_Manager();
      $courses = $cman->getAllCourses([$id_path]);
    }

    if ($new_value === $old_value) {
      echo $this->json->encode(['success' => true]);
    } else {
      switch ($col) {
        case 'date_begin':
          $_new_date = date('Y-m-d H:i:s', $new_value); //convert the input in ISO format
          //extract date_expire and check if less than date_begin
          $res = false;

          if ($id_path > 0) {
            $query = 'SELECT  MIN(s.date_expire_validity) as date_expire_validity '
              . ' FROM %lms_courseuser as s JOIN %lms_coursepath_user as p '
              . ' ON s.idUser = p.idUser '
              . ' WHERE p.id_path = ' . (int)$id_path . ' AND s.idCourse IN (' . implode(',', array_values($courses)) . ') ';
          } else {
            $query = 'SELECT date_expire_validity FROM %lms_courseuser ' . ' WHERE idCourse=' . (int)$id_course . ' AND idUser=' . (int)$id_user . ' AND edition_id=' . (int)$id_edition;
          }

          list($date_expire) = sql_fetch_row(sql_query($query));
          if ($date_expire == null || $date_expire == '' || $date_expire > $_new_date) {
            if ($id_path > 0) {
              $query = "UPDATE %lms_courseuser SET date_begin_validity = '" . $_new_date . "' " . ' WHERE idCourse IN (' . implode(',', array_values($courses)) . ') AND idUser=' . (int)$id_user;
            } else {
              $query = "UPDATE %lms_courseuser SET date_begin_validity = '" . $_new_date . "' " . ' WHERE idCourse=' . (int)$id_course . ' AND idUser=' . (int)$id_user . ' AND edition_id=' . (int)$id_edition;
            }
            $res = sql_query($query);
          }
          $this->auditInlineDateChange($res, $id_path, $id_course, $id_user, 'Validity', 'enrollment.validity_changed', 'date_begin_validity', 'Validity Start', $old_value, $_new_date);

          $output = ['success' => $res ? true : false];
          if ($res) {
            $output['new_value'] = Format::date($_new_date, 'date');
          }

          echo $this->json->encode($output);

          break;

        case 'date_expire':
          $_new_date = date('Y-m-d H:i:s', $new_value); //convert the input in ISO format
          //extract date_begin and check if ggreater than date_expire
          $res = false;

          if ($id_path > 0) {
            $query = 'SELECT  MIN(s.date_begin_validity) as date_begin_validity '
              . ' FROM %lms_courseuser as s JOIN %lms_coursepath_user as p '
              . ' ON s.idUser = p.idUser '
              . ' WHERE p.id_path = ' . (int)$id_path . ' AND s.idCourse IN (' . implode(',', array_values($courses)) . ') ';
          } else {
            $query = 'SELECT date_begin_validity FROM %lms_courseuser ' . ' WHERE idCourse=' . (int)$id_course . ' AND idUser=' . (int)$id_user . ' AND edition_id=' . (int)$id_edition;
          }

          list($date_begin) = sql_fetch_row(sql_query($query));
          if ($date_begin == null || $date_begin == '' || $date_begin < $_new_date) {
            if ($id_path > 0) {
              $query = "UPDATE %lms_courseuser SET date_expire_validity = '" . $_new_date . "' " . ' WHERE idCourse IN (' . implode(',', array_values($courses)) . ') AND idUser=' . (int)$id_user;
            } else {
              $query = "UPDATE %lms_courseuser SET date_expire_validity = '" . $_new_date . "' " . ' WHERE idCourse=' . (int)$id_course . ' AND idUser=' . (int)$id_user . ' AND edition_id=' . (int)$id_edition;
            }

            $res = sql_query($query);
          }
          $this->auditInlineDateChange($res, $id_path, $id_course, $id_user, 'Validity', 'enrollment.validity_changed', 'date_expire_validity', 'Validity End', $old_value, $_new_date);

          $output = ['success' => $res ? true : false];
          if ($res) {
            $output['new_value'] = Format::date($_new_date, 'date');
          }

          echo $this->json->encode($output);

          break;

        case 'date_complete':
          $_new_date = date('Y-m-d H:i:s', $new_value); //convert the input in ISO format
          //extract date_begin and check if ggreater than date_expire
          $res = false;
          $query = 'SELECT date_complete FROM %lms_courseuser '
            . ' WHERE idCourse=' . (int)$id_course . ' AND idUser=' . (int)$id_user . ' AND edition_id=' . (int)$id_edition;
          list($date_begin) = sql_fetch_row(sql_query($query));
          $query = "UPDATE %lms_courseuser SET date_complete = '" . sql_escape_string($_new_date) . "' "
            . " WHERE idCourse=" . (int)$id_course . " AND idUser=" . (int)$id_user . " AND edition_id=" . (int)$id_edition;
          $res = sql_query($query);
          $this->auditInlineDateChange($res, 0, $id_course, $id_user, 'Completion Date', 'enrollment.completion_date_changed', 'date_complete', 'Completion Date', $old_value, $_new_date);

          $output = ['success' => $res ? true : false];
          if ($res) {
            $output['new_value'] = Format::date($_new_date, 'date');
          }

          echo $this->json->encode($output);

          break;

        default:
          echo $this->json->encode(['success' => false]);

          break;
      }
    }
  }

  /**
   * Audit event for a date edited inline in the enrollments table (course or curriculum).
   * The old value is the value shown in the table (client side), the new one the stored date.
   */
  private function auditInlineDateChange($res, $id_path, $id_course, $id_user, $what, $eventType, $field, $label, $old_value, $new_date)
  {
    if (!$res) {
      return;
    }
    $new_text = Format::date($new_date, 'date');
    if ($id_path > 0) {
      $this->auditCoursepath('Curriculum Enrollment ' . $what . ' Change', 'Curriculum enrollment ' . strtolower($label) . ' updated', 'enrollment.coursepath_' . $field . '_changed', $id_path, [$id_user], true, [$label => $new_text]);

      return;
    }
    $this->auditEnrollment('Enrollment ' . $what . ' Change', 'Enrollment updated', $eventType, [(int)$id_user => ''], [], $id_course, [
      'changes' => [$field => ['label' => $label, 'old' => (string)$old_value, 'new' => $new_text]],
    ]);
  }

  public function reset_validity_datesTask()
  {
    $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);
    $id_edition = Tangerine365\lib\Get::req('id_edition', DOTY_INT, 0);
    $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, 0);
    if ($id_course <= 0 || $id_user <= 0) {
      //...
      return;
    }
    $res = $this->model->resetValidityDates($id_course, $id_edition, $id_user);
    if ($res) {
      $this->auditEnrollment('Enrollment Validity Change', 'Enrollment validity dates reset', 'enrollment.validity_changed', [(int)$id_user => ''], ['Validity Start' => 'Reset', 'Validity End' => 'Reset'], $id_course);
    }
    echo $this->json->encode(['success' => $res ? true : false]);
  }

  /****************************************************************************
   * Coursepaths subscriptions management
   ****************************************************************************/

  public function show_coursepathTask()
  {
    $id_path = Tangerine365\lib\Get::req('id_path', DOTY_INT, 0);
    if ($id_path <= 0) {
      //...
      return;
    }

    Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/lib/lib.elem_selector.js', true, true);

    $res = Tangerine365\lib\Get::req('res', DOTY_STRING, '');
    $message = false;
    switch ($res) {
      case 'ok':
        $message = UIFeedback::info(Lang::t(strtoupper($_GET['res']), 'subscription'));
        break;
      case 'err':
        $message = UIFeedback::error(Lang::t(strtoupper($_GET['err']), 'subscription'));
        break;
    }

    Form::loadDatefieldScript(); //some dialogs use date inputs
    $umodel = new UsermanagementAdm();

    $params = [
      'back_link' => 'index.php?modname=coursepath&op=pathlist&of_platform=lms',
      'id_path' => $id_path,
      'message' => $message,
      'orgchart_list' => $umodel->getOrgChartDropdownList(),
      'is_active_advanced_filter' => false,
      'filter_text' => '',
      'filter_orgchart' => 0,
      'filter_descendants' => false,
      'filter_date_valid' => '',
      'filter_show' => 0,
      'path_name' => $this->model->getCoursepathNameForSubscription($id_path),
    ];

    $this->render('show_coursepath', $params);
  }

  protected function _selectall_coursepath()
  {
    $filter = [
      'text' => Tangerine365\lib\Get::req('filter_text', DOTY_STRING, ''),
      'orgchart' => Tangerine365\lib\Get::req('filter_orgchart', DOTY_INT, 0),
      'descendants' => Tangerine365\lib\Get::req('filter_descendants', DOTY_INT, 0),
      'date_valid' => Tangerine365\lib\Get::req('filter_date_valid', DOTY_STRING, ''),
    ];
    $output = array_values($this->model->getCoursePathSubscriptionsList($filter));
    echo $this->json->encode($output);
  }

  public function getlist_coursepathTask()
  {
    $op = Tangerine365\lib\Get::req('op', DOTY_MIXED, false);
    switch ($op) {
      case 'selectall':
        $this->_selectall_coursepath();

        return;

        break;
    }

    $id_path = Tangerine365\lib\Get::req('id_path', DOTY_INT, 0);
    if ($id_path <= 0) {
      //...
      return;
    }

    $start_index = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
    $results = Tangerine365\lib\Get::req('results', DOTY_MIXED, Tangerine365\lib\Get::sett('visuItem', 25));
    $sort = Tangerine365\lib\Get::req('sort', DOTY_MIXED, 'userid');
    $dir = Tangerine365\lib\Get::req('dir', DOTY_MIXED, 'asc');

    $filter = [
      'text' => Tangerine365\lib\Get::req('filter_text', DOTY_STRING, ''),
      'orgchart' => Tangerine365\lib\Get::req('filter_orgchart', DOTY_INT, 0),
      'descendants' => Tangerine365\lib\Get::req('filter_descendants', DOTY_INT, 0),
      'date_valid' => Tangerine365\lib\Get::req('filter_date_valid', DOTY_STRING, ''),
      'show' => Tangerine365\lib\Get::req('filter_show', DOTY_INT, 0),
    ];

    $total_user = $this->model->getCoursePathUsersTotal($id_path, $filter);
    $array_user = $this->model->getCoursePathUsersList($id_path, $start_index, $results, $sort, $dir, $filter);

    $list = [];
    //Temporary fix for duplicate record in table
    $array_useridst = [];
    foreach ($array_user as $record) {
      if (in_array($record->idst, $array_useridst)) continue;
      $array_useridst[] = $record->idst;
      $list[] = [
        'id' => $record->idst,
        'userid' => Layout::highlight($this->acl_man->relativeId($record->userid), $filter['text']),
        'fullname' => Layout::highlight($record->lastname, $filter['text']) . ' ' . Layout::highlight($record->firstname, $filter['text']),
        'date_begin' => Format::date($record->date_begin_validity, 'date'),
        'date_expire' => Format::date($record->date_expire_validity, 'date'),
        'date_begin_timestamp' => Format::toTimestamp($record->date_begin_validity == null ? date('U') : $record->date_begin_validity),
        'date_expire_timestamp' => Format::toTimestamp($record->date_expire_validity == null ? date('U') : $record->date_expire_validity),
        'del' => 'ajax.adm_server.php?r=' . $this->link . '/del_coursepath&id_user=' . $record->idst . '&id_path=' . $id_path,
      ];
    }

    $result = [
      'totalRecords' => $total_user,
      'startIndex' => $start_index,
      'sort' => $sort,
      'dir' => $dir,
      'rowsPerPage' => $results,
      'results' => count($list),
      'records' => $list,
    ];

    echo $this->json->encode($result);
  }

  public function multimod_dialog_coursepathTask()
  {
    $id_path = Tangerine365\lib\Get::req('id_path', DOTY_INT, 0);
    if ($id_path <= 0) {
      //...
      return;
    }

    $output = [];

    if (Tangerine365\lib\Get::req('count_sel', DOTY_INT, 0) <= 0) {
      $output['success'] = true;
      $output['header'] = Lang::t('_MOD', 'subscribe') . '&nbsp;';
      $output['body'] = '<p>' . Lang::t('_EMPTY_SELECTION', 'admin_directory') . '</p>';
      echo $this->json->encode($output);

      return;
    }

    $sel_date_begin = Form::getInputCheckbox('multimod_date_begin_set', 'multimod_date_begin_set', 1, false, '');
    $sel_date_expire = Form::getInputCheckbox('multimod_date_expire_set', 'multimod_date_expire_set', 1, false, '');

    $body = Form::openForm('multimod_dialog', 'ajax.adm_server.php?r=' . $this->link . '/multimod_coursepath')
      . Form::getDatefield(Lang::t('_DATE_BEGIN_VALIDITY', 'subscribe'), 'multimod_date_begin', 'multimod_date_begin', '', false, false, '', '', $sel_date_begin)
      . Form::getDateField(Lang::t('_DATE_EXPIRE_VALIDITY', 'subscribe'), 'multimod_date_expire', 'multimod_date_expire', '', false, false, '', '', $sel_date_expire)
      . Form::getHidden('mod_dialog_users', 'users', '')
      . Form::getHidden('id_path', 'id_path', $id_path)
      . Form::closeForm();

    $output['success'] = true;
    $output['header'] = Lang::t('_MOD', 'subscribe') . '&nbsp;';
    $output['body'] = $body;

    $output['__date_inputs'] = $GLOBALS['date_inputs'] ?? '';

    echo $this->json->encode($output);
  }

  public function reset_validity_dates_coursepathTask()
  {
    $id_path = Tangerine365\lib\Get::req('id_path', DOTY_INT, 0);
    $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, 0);
    if ($id_path <= 0 || $id_user <= 0) {
      //...
      return;
    }
    $res = $this->model->resetCoursepathValidityDates($id_path, $id_user);
    $this->auditCoursepath('Curriculum Enrollment Validity Change', 'Curriculum enrollment validity dates reset', 'enrollment.coursepath_validity_changed', $id_path, [$id_user], (bool)$res, ['Validity Start' => 'Reset', 'Validity End' => 'Reset']);
    echo $this->json->encode(['success' => $res ? true : false]);
  }

  public function multimod_coursepath()
  {
    $id_path = Tangerine365\lib\Get::req('id_path', DOTY_INT, 0);
    if ($id_path <= 0) {
      //...
      return;
    }

    $output = [];

    $users = Tangerine365\lib\Get::req('users', DOTY_STRING, '');
    if ($users == '') {
      $output['success'] = false;
      $output['message'] = Lang::t('_NO_USER_SELECTED', 'subscribe');
    } else {
      $set_date_begin = Tangerine365\lib\Get::req('multimod_date_begin_set', DOTY_INT, 0);
      $set_date_expire = Tangerine365\lib\Get::req('multimod_date_expire_set', DOTY_INT, 0);

      if ($set_date_begin <= 0 && $set_date_expire <= 0) {
        $output['success'] = false;
        $output['message'] = UIFeedback::info($this->_getMessage('no options selected'), true);
      } else {
        $users_list = explode(',', $users);

        require_once _lms_ . '/lib/lib.coursepath.php';
        $sman = new CoursePath_Manager();

        $res1 = true;
        if ($set_date_begin > 0) {
          $new_date_begin = Tangerine365\lib\Get::req('multimod_date_begin', DOTY_STRING, '');
          $res3 = $sman->updateUserDateBeginValidityInCourse($users_list, $id_path, Format::dateDb($new_date_begin, 'date'));
        }

        $res2 = true;
        if ($set_date_expire > 0) {
          $new_date_expire = Tangerine365\lib\Get::req('multimod_date_expire', DOTY_STRING, '');
          $res4 = $sman->updateUserDateExpireValidityInCourse($users_list, $id_path, Format::dateDb($new_date_expire, 'date'));
        }

        $success = $res1 && $res2;
        $this->auditCoursepath('Bulk Curriculum Enrollment Update', $success ? 'Curriculum enrollments updated in bulk' : 'Curriculum bulk enrollment update', 'enrollment.coursepath_bulk_updated', $id_path, $users_list, $success, array_filter([
          'Validity Start' => $set_date_begin > 0 ? $new_date_begin : '',
          'Validity End' => $set_date_expire > 0 ? $new_date_expire : '',
        ]));
        $output['success'] = $success;
        if (!$success) {
          $message = '';
          if (!$res1) {
            $message .= 'Unable to change date begin;';
          } //TO DO: make translation
          if (!$res2) {
            $message .= 'Unable to change date expire;';
          } //TO DO: make translation
          $output['message'] = $message;
        }
      }
    }

    echo $this->json->encode($output);
  }

  public function multidel_coursepath()
  {
    $id_path = Tangerine365\lib\Get::req('id_path', DOTY_INT, 0);
    if ($id_path <= 0) {
      $output = ['success' => false];
      echo $this->json->encode($output);

      return;
    }

    $users = trim(Tangerine365\lib\Get::req('users', DOTY_STRING, ''));
    $output = [];

    if ($users == '') {
      $output = ['success' => true];
    } else {
      $arr_users = explode(',', $users);
      $res = $this->model->unsubscribeFromCoursepath($id_path, $arr_users);
      $this->auditCoursepath('Unsubscribe Users from a curriculum', 'Users unenrolled from curriculum', 'enrollment.coursepath_deleted', $id_path, $arr_users, (bool)$res);
      $output = ['success' => $res];
    }

    echo $this->json->encode($output);
  }

  public function del_coursepathTask()
  {
    $id_path = Tangerine365\lib\Get::req('id_path', DOTY_INT, 0);
    $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, 0);

    $output = [];
    if ($id_path <= 0 || $id_user <= 0) {
      $output['success'] = false;
      echo $this->json->encode($output);

      return;
    }

    $res = $this->model->unsubscribeFromCoursepath($id_path, $id_user);
    $this->auditCoursepath('Unsubscribe User from a curriculum', 'User unenrolled from curriculum', 'enrollment.coursepath_deleted', $id_path, [$id_user], (bool)$res);
    $output['success'] = $res ? true : false;
    echo $this->json->encode($output);
  }

  public function sel_users_coursepathTask()
  {
    $id_path = Tangerine365\lib\Get::Req('id_path', DOTY_INT, 0);
    if ($id_path <= 0) {
      //...
      return;
    }

    $params = [
      'id_path' => $id_path,
      'user_selection' => $this->model->getCoursePathSubscriptionsList($id_path),
      'path_name' => $this->model->getCoursepathNameForSubscription($id_path),
    ];
    $this->render('sel_users_coursepath', $params);
  }

  public function sel_users_coursepath_actionTask()
  {
    $id_path = Tangerine365\lib\Get::Req('id_path', DOTY_INT, 0);
    if ($id_path <= 0) {
      //...
      return;
    }

    $selection = Tangerine365\lib\Get::req('userselector_input', DOTY_MIXED, true);
    $new_selection = $selection['coursepath_subscriptions'];
    $old_selection = $this->model->getCoursePathSubscriptionsList($id_path);

    $new_selection = explode(',', $new_selection);
    $new_selection = $this->acl_man->getAllUsersFromSelection($new_selection);
    $_common = array_intersect($new_selection, $old_selection);
    $_to_add = array_diff($new_selection, $_common);
    $_to_del = array_diff($old_selection, $_common);

    $res = true;
    if (!$res) {
      $result = 'err_subscribe';
    } else {
      $result = 'ok_subcribe';
    }

    require_once _lms_ . '/lib/lib.coursepath.php';
    $path_man = new CoursePath_Manager();

    //1 - get list of the courses of the coursepath
    $base_url = 'index.php?r=' . $this->link . '/show_coursepath&id_path=' . (int)$id_path;
    $courses = $path_man->getAllCourses([$id_path]);
    if (empty($courses)) {
      Util::jump_to($base_url);
    }

    //2 - check if there are any editions or classrooms
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');
    $course_man = new Man_Course();

    $classroom = $course_man->getAllCourses(false, 'classroom', $courses);
    $edition = $course_man->getAllCourses(false, 'edition', $courses);

    //3 - if yes, then make a second step in order to choose editions and classrooms
    if (!empty($classroom) || !empty($edition)) {
      $classroom_list = [];
      if (!empty($classroom)) {
        require_once _lms_ . '/lib/lib.date.php';
        $date_man = new DateManager();

        foreach ($classroom as $id_course => $info) {
          $classrooms = $date_man->getCourseDate($id_course, true);

          $classrooms_for_dropdown = [];
          $classrooms_for_dropdown[0] = Lang::t('_NO_CLASSROOM_SUBSCRIPTION', 'coursepath');

          foreach ($classrooms as $classroom_info) {
            $classrooms_for_dropdown[$classroom_info['id_date']] = $classroom_info['code'] . ' - ' . $classroom_info['name']
              . ' - ' . Format::date($classroom_info['date_begin'], 'date') . ' - ' . Format::date($classroom_info['date_end'], 'date');
          }

          $classroom_list[] = [
            'id_course' => $id_course,
            'label' => $info['name'],
            'list' => $classrooms_for_dropdown,
          ];
          //cout(Form::getDropdown(Lang::t('_EDITION_SELECTION', 'coursepath').' : '.$info['code'].' - '.$info['name'], 'classroom_'.$id_course, 'classroom_'.$id_course, $edition_for_dropdown));
        }
      }

      $edition_list = [];
      if (!empty($edition)) {
        require_once _lms_ . '/lib/lib.edition.php';
        $edition_man = new EditionManager();

        foreach ($edition as $id_course => $info) {
          $editions = $edition_man->getEditionsInfoByCourses($id_course);

          $editions_for_dropdown = [];
          $editions_for_dropdown[0] = Lang::t('_NONE', 'coursepath');

          foreach ($editions[$id_course] as $edition_info) {
            $editions_for_dropdown[$edition_info['id_edition']] = $edition_info['code'] . ' - ' . $edition_info['name']
              . ' - ' . Format::date($edition_info['date_begin'], 'date') . ' - ' . Format::date($edition_info['date_end'], 'date');
          }

          $edition_list[] = [
            'id_course' => $id_course,
            'label' => $info['name'],
            'list' => $edition_for_dropdown,
          ];
          //cout(Form::getDropdown(Lang::t('_EDITION_SELECTION', 'coursepath').' : '.$info['code'].' - '.$info['name'], 'edition_'.$id_course, 'edition_'.$id_course, $edition_for_dropdown));
        }
      }

      $this->render('choose_editions_coursepath', [
        'id_path' => $id_path,
        'courses_list' => $courses,
        'editions_list' => $edition_list,
        'classrooms_list' => $classroom_list,
        'users_to_add' => $_to_add,
        'users_to_del' => $_to_del,
        'path_name' => $this->model->getCoursepathNameForSubscription($id_path),
      ]);
    } else {
      $path_man->subscribeUserToCoursePath($id_path, $_to_add);
      require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');

      foreach ($courses as $id_course) {
        $formaCourse = new Tangerine365Course($id_course);
        $level_idst = &$formaCourse->getCourseLevel($id_course);
        if (count($level_idst) == 0 || $level_idst[1] == '') {
          $level_idst = Tangerine365Course::createCourseLevel($id_course);
        }
        foreach ($_to_add as $id_user) {
          $level = 3; //student
          $waiting = false;
          //$this->acl_man->addToGroup($level_idst[$level], $id_user);
          $this->model->_addToCourseGroup($level_idst[$level], $id_user);
          $this->model->id_course = $id_course;
          $this->model->subscribeUser($id_user, $level, $waiting);
        }
      }
      $this->auditCoursepath('Subscribe Users to a curriculum', 'Users enrolled in curriculum and its courses', 'enrollment.coursepath_created', $id_path, $_to_add, true, ['Courses' => count($courses)]);
      Util::jump_to('index.php?r=' . $this->link . '/show_coursepath&id_path=' . (int)$id_path . '&res=' . $result);
    }
  }

  public function choose_editions_coursepath_action()
  {
    if (isset($_POST['undo'])) {
      Util::jump_to('index.php?r=' . $this->link . '/show_coursepath&id_path=' . (int)$_POST['id_path']);
    }

    $courses = explode(',', Tangerine365\lib\Get::req('courses_list', DOTY_MIXED, ''));
    $_to_add = explode(',', Tangerine365\lib\Get::req('users_to_add', DOTY_MIXED, ''));
    $_to_del = explode(',', Tangerine365\lib\Get::req('users_to_del', DOTY_MIXED, ''));
    $id_path = Tangerine365\lib\Get::req('id_path', DOTY_INT, 0);
    $classrooms = Tangerine365\lib\Get::req('classrooms', DOTY_MIXED, []);
    $editions = Tangerine365\lib\Get::req('editions', DOTY_MIXED, []);

    require_once _lms_ . '/lib/lib.coursepath.php';
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');
    $path_man = new CoursePath_Manager();

    foreach ($courses as $id_course) {
      $res = true;

      $formaCourse = new Tangerine365Course($id_course);
      $level_idst = &$formaCourse->getCourseLevel($id_course);
      if (count($level_idst) == 0 || $level_idst[1] == '') {
        $level_idst = Tangerine365Course::createCourseLevel($id_course);
      }

      foreach ($_to_add as $id_user) {
        $level = 3; //student
        $waiting = false;
        //$this->acl_man->addToGroup($level_idst[$level], $id_user);
        $this->model->_addToCourseGroup($level_idst[$level], $id_user);
        $this->model->id_course = $id_course;
        if (isset($classrooms[$id_course])) {
          $this->model->id_date = $classrooms[$id_course];
        }
        if (isset($editions[$id_course])) {
          $this->model->id_edition = $editions[$id_course];
        }
        if (!$this->model->subscribeUser($id_user, $level, $waiting)) {
          $res = false;
        }
      }
    }

    if ($res) {
      $res = $path_man->subscribeUserToCoursePath($id_path, $_to_add);
    }
    $this->auditCoursepath('Subscribe Users to a curriculum', 'Users enrolled in curriculum and its courses', 'enrollment.coursepath_created', $id_path, $_to_add, (bool)$res, ['Courses' => count(array_filter($courses))]);

    Util::jump_to('index.php?r=' . $this->link . '/show_coursepath&id_path=' . (int)$_POST['id_path'] . '&res=' . $res);
  }

  /****** End coursepaths ****************************************************/

  public function getDateEnroll($id_user, $id_course)
  {
    $query = 'SELECT date_inscr from learning_courseuser where idUser=' . $id_user . ' AND idCourse=' . $id_course;
    list($date_enroll) = sql_fetch_row(sql_query($query));

    return $date_enroll;
  }

  public function waitinguser()
  {
    if (!$this->permissions['moderate']) {
      accessDenied();
    }

    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');
    require_once _adm_ . '/lib/lib.field.php';
    require_once _base_ . '/lib/lib.form.php';
    require_once _base_ . '/lib/lib.table.php';
    require_once _base_ . '/lib/lib.user_profile.php';

    $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);
    $man_course = new Man_Course();
    $course_info = $man_course->getCourseInfo($id_course);

    $is_classroom = $course_info['course_type'] == 'classroom';

    $edition_id = Tangerine365\lib\Get::req('id_edition', DOTY_INT, 0);
    $ed_url_param = '&id_edition=' . $edition_id;

    $out = $GLOBALS['page'];
    $lang = Tangerine365Language::CreateInstance('course', 'lms');
    $lang = Tangerine365Language::CreateInstance('subscribe', 'lms');
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    $levels = CourseLevel::getTranslatedLevels();

    $waiting_users = $man_course->getWaitingSubscribed($id_course, $edition_id);
    $users_name = $acl_man->getUsers($waiting_users['all_users_id']);

    $arr_status = [ //_CUS_RESERVED		=> $lang->def('_USER_STATUS_RESERVED'),
      _CUS_WAITING_LIST => $lang->def('_WAITING_USERS'),
      _CUS_CONFIRMED => $lang->def('_USER_STATUS_CONFIRMED'),

      _CUS_SUBSCRIBED => $lang->def('_USER_STATUS_SUBS'),
      _CUS_BEGIN => $lang->def('_USER_STATUS_BEGIN'),
      _CUS_END => $lang->def('_USER_STATUS_END'),
      _CUS_SUSPEND => $lang->def('_SUSPENDED'),
    ];

    $GLOBALS['page']->add(
      getContentHeader(Lang::t('_USERWAITING', 'course') . ': ' . $course_info['name'], [
        ['label' => 'E-learning'],
        ['label' => Lang::t('_COURSES', 'course'), 'url' => 'index.php?r=' . $this->link_course . '/show'],
        ['label' => Lang::t('_USERWAITING', 'course') . ': ' . $course_info['name']],
      ])
      . '<div class="std_block">'
      . Form::openForm('approve users', 'index.php?r=' . $this->link . '/approveusers')
      . Form::getHidden('id_course', 'id_course', $id_course)
      . Form::getHidden('edition_id', 'edition_id', $edition_id)
      . Form::getHidden('is_classroom', 'is_classroom', $is_classroom),
      'content'
    );

    // manage min & max enroll
    $class_subManager = new CourseSubscribe_Manager();
    $tot_subscribe_w = $class_subManager->getTotalUserSubscribed($id_course);

    require_once _lms_ . '/admin/models/CourseAlms.php';
    $model_course = new CourseAlms();

    $tot_subscribe = $model_course->getUserInCourse($id_course);
    $tot_overbooking = $model_course->getUserInOverbooking($id_course);
    $tot_waiting = $model_course->getUserInWaiting($id_course);

    //echo $tot_subscribe."<br>".$tot_waiting."<br>".$tot_overbooking."<br>".$tot_subscribe_w;

    $msg_info_course = '';
    if ((int)$course_info['min_num_subscribe'] > 0) {
      $msg_info_course = $lang->def('_MIN_NUM_SUBSCRIBE', 'course') . ': <b>' . (int)$course_info['min_num_subscribe'] . '</b><br>';
    }
    if ((int)$course_info['max_num_subscribe'] > 0) {
      $msg_info_course = $msg_info_course . $lang->def('_MAX_NUM_SUBSCRIBE', 'course') . ': <b>' . (int)$course_info['max_num_subscribe'] . '</b><br>';
    }

    $msg_info_course = $msg_info_course . $lang->def('_COURSE_USERISCR', 'course') . ': <b>' . ($tot_subscribe - $tot_overbooking - $tot_waiting) . '</b>';

    $GLOBALS['page']->add($msg_info_course, 'content');

    $tb = new Table(0, $lang->def('_SELECT_WHO_CONFIRM'), $lang->def('_SUMMARY_SELECT_WHO_CONFIRM'));

    $tb->setTableId('tb_wait');
    $type_h = [];
    $type_h[] = '';
    $type_h[] = '';
    $type_h[] = '';
    if ($is_classroom) {
      $type_h[] = '';
    }
    $type_h[] = '';
    $type_h[] = '';
    $type_h[] = 'image';
    $type_h[] = 'image';
    $type_h[] = 'image';

    $content_h = [];
    $content_h[] = $lang->def('_USERNAME');
    $content_h[] = $lang->def('_FULLNAME');
    $content_h[] = $lang->def('_LEVEL');
    $content_h[] = $lang->def('_DEPARTMENT', 'profile');
    if ($is_classroom) {
      $content_h[] = $lang->def('_CLASSROOM');
    }
    $content_h[] = $lang->def('_SUBSCRIBED_BY');
    $content_h[] = $lang->def('_DATE_INSCR', 'report');
    $content_h[] = $lang->def('_STATUS');
    $content_h[] = $lang->def('_APPROVE');
    $content_h[] = $lang->def('_DENY');
    $content_h[] = $lang->def('_WAIT');
    $tb->addHead($content_h, $type_h);

    // "Apply to all" row: client-side shortcut that only toggles the per-user radios below.
    // The form attribute points to a non-existent form so these inputs are never submitted.
    if (is_array($waiting_users['users_info']) && count($waiting_users['users_info']) > 0) {
      $bulk_actions = [
        '0' => Lang::t('_APPROVE_ALL_USERS', 'subscribe', [], false, 'Approve all users'),
        '1' => Lang::t('_REJECT_ALL_USERS', 'subscribe', [], false, 'Reject all users'),
        '2' => Lang::t('_WAIT_ALL_USERS', 'subscribe', [], false, 'Set all users to do nothing'),
      ];
      $bulk_row = '<tr class="waiting_user_bulk">'
        . '<th scope="row" colspan="' . (count($content_h) - 3) . '" style="text-align:right;">'
        . Lang::t('_APPLY_TO_ALL', 'subscribe', [], false, 'Apply to all') . ':</th>';
      foreach ($bulk_actions as $value => $title) {
        $title = htmlspecialchars($title, ENT_QUOTES);
        $bulk_row .= '<th class="image"><div style="display:flex; justify-content:center;">'
          . Form::getInputRadio(
            'waiting_user_bulk_' . $value,
            'waiting_user_bulk',
            $value,
            false,
            'form="waiting_user_bulk_noform" title="' . $title . '" aria-label="' . $title . '"'
          )
          . '</div></th>';
      }
      $bulk_row .= '</tr>';
      $tb->addHeadCustom($bulk_row);

      Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/admin/views/subscription/waitinguser.js', true, true);
    }

    if (is_array($waiting_users['users_info'])) {
      reset($waiting_users['users_info']);
      foreach ($waiting_users['users_info'] as $id_user => $info) {
        $id_sub_by = $info['subscribed_by'];
        $subscribed = ($users_name[$id_sub_by][ACL_INFO_LASTNAME] . '' . $users_name[$id_sub_by][ACL_INFO_FIRSTNAME] != ''
          ? $users_name[$id_sub_by][ACL_INFO_LASTNAME] . ' ' . $users_name[$id_sub_by][ACL_INFO_FIRSTNAME]
          : $acl_man->relativeId($users_name[$id_sub_by][ACL_INFO_USERID]));
        $more = (isset($_GET['id_user']) && $_GET['id_user'] == $id_user
          ? '<a href="index.php?r=' . $this->link . '/waitinguser&amp;id_course=' . $id_course . $ed_url_param . '"><img src="' . getPathImage() . 'standard/menu_open.png"></a> '
          : '<a href="index.php?r=' . $this->link . '/waitinguser&amp;id_course=' . $id_course . $ed_url_param . '&amp;id_user=' . $id_user . '"><img src="' . getPathImage() . 'standard/menu_closed.png"></a> ');

        $is_overbooking = false;
        if ($is_classroom) {
          $is_overbooking = $info['overbooking'];
        } else {
          $is_overbooking = false; //$info['status'] == _CUS_OVERBOOKING
        }

        $content = [];

        $content[] = $more . $acl_man->relativeId($users_name[$id_user][ACL_INFO_USERID]);
        $content[] = $users_name[$id_user][ACL_INFO_LASTNAME] . ' ' . $users_name[$id_user][ACL_INFO_FIRSTNAME];
        $content[] = $levels[$info['level']];
        $content[] = $info['department'];
        if ($is_classroom) {
          $content[] = ($info['code'] != '' ? '[' . $info['code'] . '] ' : '') . $info['name'];
        }
        $content[] = $subscribed . ' [' . $users_name[$id_sub_by][ACL_INFO_EMAIL] . ']';
        $content[] = $this->getDateEnroll($id_user, $id_course);

        if ($info['status'] == 4) {
          $content[] = $lang->def('_OVERBOOKING');
        } else {
          $content[] = $lang->def('_USERWAITING', 'Course');
        }

        if ($is_overbooking) {
          $content[] = '';
          $content[] = '';
          $content[] = '';
        } else {
          $content[] = '<div style="display:flex; justify-content:center;">' . Form::getInputRadio(
              'waiting_user_0_' . $id_user,
              'waiting_user[' . $id_user . ']',
              '0',
              false,
              ''
            ) . '</div>';// . '<label class="access-only" for="waiting_user_0_' . $id_user . '">' . $users_name[$id_user][ACL_INFO_USERID] . '</label>';

          $content[] = '<div style="display:flex; justify-content:center;">' . Form::getInputRadio(
              'waiting_user_1_' . $id_user,
              'waiting_user[' . $id_user . ']',
              '1',
              false,
              ''
            ) . '</div>';// . '<label class="access-only" for="waiting_user_1_' . $id_user . '">' . $users_name[$id_user][ACL_INFO_USERID] . '</label>';

          $content[] = '<div style="display:flex; justify-content:center;">' . Form::getInputRadio(
              'waiting_user_2_' . $id_user,
              'waiting_user[' . $id_user . ']',
              '2',
              true,
              ''
            ) . '</div>';// . '<label class="access-only" for="waiting_user_1_' . $id_user . '">' . $users_name[$id_user][ACL_INFO_USERID] . '</label>';
        }

        $tb->addBody($content);
        if (isset($_GET['id_user']) && $id_user == $_GET['id_user']) {
          $field = new FieldList();
          $info = $field->playFieldsForUser($id_user, false, true);
          $tb->addBodyExpanded(($info != '' ? $info : $lang->def('_NO_EXTRAINFO_AVAILABLE')), 'user_specific_info');
        }
      }
    }

    $GLOBALS['page']->add(
      $tb->getTable()
      . '<br />'
      . Form::openElementSpace()
      . Form::getTextarea($lang->def('_SUBSCRIBE_ACCEPT'), 'subscribe_accept', 'subscribe_accept', $lang->def('_APPROVED_SUBSCRIBED_TEXT', 'email'))
      . Form::getTextarea($lang->def('_SUBSCRIBE_REFUSE'), 'subscribe_refuse', 'subscribe_refuse', $lang->def('_DENY_SUBSCRIBED_TEXT', 'email'))
      . Form::closeElementSpace()
      . Form::openButtonSpace()
      . '<br />'
      . Form::getButton('subscribe', 'subscribe', $lang->def('_SAVE'))
      . Form::getButton('cancelselector', 'cancelselector', $lang->def('_UNDO'))
      . Form::closeButtonSpace()
      . Form::closeForm(),
      'content'
    );

    $GLOBALS['page']->add('</div>', 'content');
  }

  public function removeSubscription($id_course, $id_user, $lv_group, $edition_id = 0)
  {
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    $acl_man->removeFromGroup($lv_group, $id_user);

    if ($edition_id > 0) {
      $group = '/lms/course_edition/' . $edition_id . '/subscribed';
      $group_idst = $acl_man->getGroupST($group);
      $acl_man->removeFromGroup($group_idst, $id_user);
    }

    $classroom_type = \Tangerine365\lib\Get::req('is_classroom', DOTY_INT);
    if ($classroom_type) {
      require_once _lms_ . '/lib/lib.date.php';
      $date_man = new DateManager();
      $date_array = $date_man->getAvailableDate($id_course);
      foreach ($date_array as $k => $v) {
        sql_query('DELETE FROM %lms_course_date_user WHERE id_user =' . sanitizeInt($id_user) . ' AND id_date=' . sanitizeInt($k));
      }
    }

    return sql_query('
		DELETE FROM ' . $GLOBALS['prefix_lms'] . "_courseuser
		WHERE idUser = '" . sanitizeInt($id_user) . "' AND idCourse = '" . sanitizeInt($id_course) . "'
		AND edition_id='" . (int)$edition_id . "'");
  }

  public function approveusers()
  {
    if (!$this->permissions['moderate']) {
      accessDenied();
    }

    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');
    require_once _base_ . '/lib/lib.preference.php';

    $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);
    $id_course = sanitizeInt($id_course);
    $course_info = Man_Course::getCourseInfo($id_course);

    $edition_id = Tangerine365\lib\Get::req('id_edition', DOTY_INT, 0);

    $re = true;
    $approve_user = [];
    $deny_user = [];
    if (isset($_POST['waiting_user'])) {
      $man_course = new Man_Course();
      $waiting_users = &$man_course->getWaitingSubscribed($id_course);
      $tot_deny = [];

      require_once _lms_ . '/lib/lib.course.php';
      //require_once (_lms_.'/admin/modules/subscribe/subscribe.php');

      $formaCourse = new Tangerine365Course($id_course);

      $group_levels = $formaCourse->getCourseLevel($id_course);
      if (count($group_levels) == 0 || $group_levels[1] == '') {
        $group_levels = Tangerine365Course::createCourseLevel($id_course);
      }
        $waitingUsers = $_POST['waiting_user'] ?? [];

        if (!is_array($waitingUsers)) {
            $waitingUsers = [];
        }

        foreach ($waitingUsers as $id_user => $action) {
            $id_user = (int)$id_user;
            $action = (int)$action;

            if ($id_user <= 0) {
                continue;
            }

            if ($action === 0) {
                // approved -----------------------------------------------
                $params = [
                    'id_course' => (int)$id_course,
                    'id_user' => $id_user,
                    'edition_id' => (int)$edition_id
                ];
                $text_query = getQuery('SubscriptionAlms', 'approveusers', $params);

                $result = sql_query($text_query);
                if ($result) {
                    $approve_user[] = $id_user;
                    // after the approval is saved, like the other lms.course_user.* "-ed" events
                    Events::trigger('lms.course_user.approved', [
                        'id_user' => $id_user,
                        'id_course' => $id_course,
                        'approved_by' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(),
                    ]);
                }
                $re = $re && $result;

            } elseif ($action === 1) {
                // refused --------------------------------------------------
                Events::trigger('lms.course_user.refused', [
                    'id_user' => $id_user,
                    'id_course' => $id_course,
                    'refused_by' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(),
                ]);

                $level = $waiting_users['users_info'][$id_user]['level'] ?? null;
                $sub_by = $waiting_users['users_info'][$id_user]['subscribed_by'] ?? 0;

                $result = $this->removeSubscription(
                    (int)$id_course,
                    $id_user,
                    $group_levels[$level] ?? null,
                    (int)$edition_id
                );

                if ($sub_by && $id_user !== $sub_by) {
                    $tot_deny[$sub_by] = ($tot_deny[$sub_by] ?? 0) + 1;
                }

                if ($result) {
                    $deny_user[] = $id_user;
                }
                $re = $re && $result;
            }
        }
    }
    if (!empty($tot_deny)) {
      foreach ($tot_deny as $id_user => $inc) {
        $pref = new UserPreferences($id_user);
        $max_subscribe = $pref->getAdminPreference('admin_rules.max_course_subscribe');
        $pref->setPreference('admin_rules.max_course_subscribe', ($max_subscribe + $inc));
      }
    }
    require_once _base_ . '/lib/lib.eventmanager.php';
    $array_subst = [
      '[url]' => Tangerine365\lib\Get::site_url(),
      '[course]' => $course_info['name'],
      '[course_start_date]' => $course_info['date_begin'],
      '[course_end_date]' => $course_info['date_end'],
    ];
    if (!empty($approve_user)) {
      $msg_composer = new EventMessageComposer();

      $msg_composer->setSubjectLangText('email', '_APPROVED_SUBSCRIBED_SUBJECT', false);
      $msg_composer->setBodyLangText('email', $_POST['subscribe_accept'], $array_subst);

      $msg_composer->setBodyLangText('sms', '_APPROVED_SUBSCRIBED_TEXT_SMS', $array_subst);

      // send message to the user subscribed
      createNewAlert(
        'UserCourseInserted',
        'subscribe',
        'approve',
        '1',
        'User course approve',
        $approve_user,
        $msg_composer,
        true
      );

      // Approved User Course Subscription
      $this->auditCourses[(int)$id_course] = \Tangerine365\lib\Audit\AuditLog::course($id_course, $course_info ?: []);
      $this->auditEnrollment('Approve User Course Subscription', 'Enrollment requests approved', 'enrollment.approved', $this->auditUsernames($approve_user), [
        'Previous Status' => 'Waiting for approval',
        'New Status' => 'Subscribed',
      ], $id_course);

      if ($course_info['sendCalendar'] && $course_info['course_type'] == 'classroom') {
        $uinfo = \Tangerine365\lib\Tangerine365::getAclManager()->getUser($approve_user, false);
        $calendar = CalendarManager::getCalendarDataContainerForDateDays((int)$this->id_course, (int)$this->id_date, (int)$uinfo[ACL_INFO_IDST]);
        $msg_composer->setAttachments([$calendar->getFile()]);
      }
    }
    if (!empty($deny_user)) {
      $msg_composer = new EventMessageComposer();
      $msg_composer->setSubjectLangText('email', '_DENY_SUBSCRIBED_SUBJECT', false);
      $msg_composer->setBodyLangText('email', "\n\n" . $_POST['subscribe_refuse'], $array_subst);
      $msg_composer->setSubjectLangText('sms', '_DENY_SUBSCRIBED_SUBJECT_SMS', false);
      $msg_composer->setBodyLangText('sms', '_DENY_SUBSCRIBED_TEXT_SMS', $array_subst);

      // send message to the user subscribed
      createNewAlert(
        'UserCourseInserted',
        'subscribe',
        'deny',
        '1',
        'User course deny',
        $deny_user,
        $msg_composer,
        true
      );

      // Denied User Course Subscription
      $this->auditCourses[(int)$id_course] = \Tangerine365\lib\Audit\AuditLog::course($id_course, $course_info ?: []);
      $this->auditEnrollment('Deny User Course Subscription', 'Enrollment requests denied', 'enrollment.denied', $this->auditUsernames($deny_user), [
        'Previous Status' => 'Waiting for approval',
        'New Status' => 'Removed (request denied)',
      ], $id_course);
    }
    Util::jump_to('index.php?r=' . $this->link_course . '/show&res=' . ($re ? 'ok' : 'err'));
  }

  public function unsubscriberequestsTask()
  {
    Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/lib/js_utils.js', true, true);
    Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/admin/views/subscription/unsubscriberequests.js', true, true);

    $this->render('unsubscriberequests', [
      'filter_text' => '',
      'num_subs_selected' => 0,
    ]);
  }

  public function getunsubscribetabledataTask()
  {
    $op = Tangerine365\lib\Get::req('op', DOTY_STRING, '');
    if ($op == 'selectall') {
      $this->_getUnsubscribeSelectAll();

      return;
    }

    $startIndex = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
    $results = Tangerine365\lib\Get::req('results', DOTY_MIXED, Tangerine365\lib\Get::sett('visuItem', 25));
    $sort = Tangerine365\lib\Get::req('sort', DOTY_MIXED, 'userid');
    $dir = Tangerine365\lib\Get::req('dir', DOTY_MIXED, 'asc');

    $filter_text = Tangerine365\lib\Get::req('filter_text', DOTY_STRING, '');
    $filter_course = Tangerine365\lib\Get::req('filter_course', DOTY_INT, 0);

    $filter = [];
    if ($filter_text != '') {
      $filter['text'] = $filter_text;
    }

    $courses_filter = false;

    $ulevel = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
    if ($ulevel != ADMIN_GROUP_GODADMIN) {
      require_once _base_ . '/lib/lib.preference.php';
      $preference = new AdminPreference();
      $view = $preference->getAdminCourse(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
      $all_courses = false;
      if (isset($view['course'][0])) {
        $all_courses = true;
      } elseif (isset($view['course'][-1])) {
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
              $view['course'][$id_course] = $id_course;
            }
          }
        } elseif (Tangerine365\lib\Get::sett('on_catalogue_empty', 'off') == 'on') {
          $all_courses = true;
        }
      } else {
        $array_courses = [];
        $array_courses = array_merge($array_courses, $view['course']);

        if (!empty($view['coursepath'])) {
          require_once _lms_ . '/lib/lib.coursepath.php';
          $path_man = new Catalogue_Manager();
          $coursepath_course = &$path_man->getAllCourses($view['coursepath']);
          $array_courses = array_merge($array_courses, $coursepath_course);
        }
        if (!empty($view['catalogue'])) {
          require_once _lms_ . '/lib/lib.catalogue.php';
          $cat_man = new Catalogue_Manager();
          foreach ($view['catalogue'] as $id_cat) {
            $catalogue_course = &$cat_man->getCatalogueCourse($id_cat, true);
            $array_courses = array_merge($array_courses, $catalogue_course);
          }
        }
        $view['course'] = array_merge($view['course'], $array_courses);
      }

      if (!$all_courses) {
        $courses_filter = $view['course'];
      }
      $filter['user_q'] = $preference->getAdminUsersQuery(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst(), 'user_id');
    }

    if ($filter_course > 0) {
      if ($courses_filter === false) {
        $courses_filter = (int)$filter_course;
      } else {
        if (!in_array($filter_course, $courses_filter)) {
          $courses_filter = [];
        } else {
          $courses_filter = (int)$filter_course;
        }
      }
    }

    if (is_array($courses_filter)) {
      $filter['course'] = $courses_filter;
    }

    $total = $this->model->getUnsubscribeRequestsTotal($filter);
    if ($startIndex >= $total) {
      if ($total < $results) {
        $startIndex = 0;
      } else {
        $startIndex = $total - $results;
      }
    }

    $pagination = [
      'startIndex' => $startIndex,
      'results' => $results,
      'sort' => $sort,
      'dir' => $dir,
    ];

    $list = $this->model->getUnsubscribeRequestsList($pagination, $filter);

    //format models' data
    $records = [];
    if (is_array($list)) {
      foreach ($list as $record) {
        $id_unsub = (int)$record->user_id . '_' . $record->idCourse . '_' . $record->res_id . '_' . $record->r_type;
        $record->id = $id_unsub;
        $record->userid = Layout::highlight($this->acl_man->relativeId($record->userid), $filter_text);
        $record->firstname = Layout::highlight($record->firstname, $filter_text);
        $record->lastname = Layout::highlight($record->lastname, $filter_text);
        $record->request_date = Format::date($record->request_date, 'datetime');
        $record->del = 'ajax.adm_server.php?r=alms/subscription/deny_unsubscribe_request&id=' . $id_unsub;
        $records[] = $record;
      }
    }

    if (is_array($records)) {
      $output = [
        'startIndex' => $startIndex,
        'recordsReturned' => count($records),
        'sort' => $sort,
        'dir' => $dir,
        'totalRecords' => $total, //$this->model->getTotalGroups($filter),
        'pageSize' => $results, //$rowsPerPage,
        'records' => $records,
      ];
    } else {
      $output['success'] = false;
    }

    echo $this->json->encode($output);
  }

  protected function _getUnsubscribeSelectAll()
  {
    $filter_text = Tangerine365\lib\Get::req('filter_text', DOTY_STRING, '');
    $filter_course = Tangerine365\lib\Get::req('filter_course', DOTY_INT, 0);

    $courses_filter = false;

    $ulevel = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
    if ($ulevel != ADMIN_GROUP_GODADMIN) {
      require_once _base_ . '/lib/lib.preference.php';
      $preference = new AdminPreference();
      $view = $preference->getAdminCourse(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
      $all_courses = false;
      if (isset($view['course'][0])) {
        $all_courses = true;
      } elseif (isset($view['course'][-1])) {
        require_once _lms_ . '/lib/lib.catalogue.php';
        $cat_man = new Catalogue_Manager();

        $user_catalogue = $cat_man->getUserAllCatalogueId(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        if (count($user_catalogue) > 0) {
          $courses = [0];

          foreach ($user_catalogue as $id_cat) {
            $catalogue_course = &$cat_man->getCatalogueCourse($id_cat);

            $courses = array_merge($courses, $catalogue_course);
          }

          foreach ($courses as $id_course) {
            if ($id_course != 0) {
              $view['course'][$id_course] = $id_course;
            }
          }
        } elseif (Tangerine365\lib\Get::sett('on_catalogue_empty', 'off') == 'on') {
          $all_courses = true;
        }
      } else {
        $array_courses = [];
        $array_courses = array_merge($array_courses, $view['course']);

        if (!empty($view['coursepath'])) {
          require_once _lms_ . '/lib/lib.coursepath.php';
          $path_man = new Catalogue_Manager();
          $coursepath_course = &$path_man->getAllCourses($view['coursepath']);
          $array_courses = array_merge($array_courses, $coursepath_course);
        }
        if (!empty($view['catalogue'])) {
          require_once _lms_ . '/lib/lib.catalogue.php';
          $cat_man = new Catalogue_Manager();
          foreach ($view['catalogue'] as $id_cat) {
            $catalogue_course = &$cat_man->getCatalogueCourse($id_cat, true);
            $array_courses = array_merge($array_courses, $catalogue_course);
          }
        }
        $view['course'] = array_merge($view['course'], $array_courses);
      }

      if (!$all_courses) {
        $courses_filter = $view['course'];
      }
    }

    if ($filter_course > 0) {
      if ($courses_filter === false) {
        $courses_filter = (int)$filter_course;
      } else {
        if (!in_array($filter_course, $courses_filter)) {
          $courses_filter = [];
        } else {
          $courses_filter = (int)$filter_course;
        }
      }
    }

    $filter = [];
    if ($filter_text != '') {
      $filter['text'] = $filter_text;
    }
    if (is_array($courses_filter)) {
      $filter['course'] = $courses_filter;
    }

    $output = $this->model->getUnsubscribeRequestsAll($filter);
    echo $this->json->encode($output);
  }

  public function accept_unsubscribe_requestTask()
  {
    $_id = Tangerine365\lib\Get::req('id', DOTY_ALPHANUM, '');
    if (!$_id) {
      //...
    }

    list($user_id, $idCourse, $res_id, $r_type) = explode('_', $_id);
    $smodel = new SubscriptionAlms();
    switch ($r_type) {
      case 'course':
        $res = $smodel->unsubscribeUser($user_id, $idCourse);

        break;
      case 'edition':
        $res = $smodel->unsubscribeUser($user_id, $idCourse, $res_id);

        break;
      case 'classroom':
        $res = $smodel->unsubscribeUser($user_id, $idCourse, false, $res_id);

        break;
    }
    if ($res) {
      // Unsubscribe User from a course
      $this->auditUnsubscribeRequests('Accept User Unsubscribe request from ' . $r_type, true, [[(int)$user_id, (int)$idCourse, $res_id, $r_type]]);
    }
    $output = ['success' => $res ? true : false];
    echo $this->json->encode($output);
  }

  public function deny_unsubscribe_requestTask()
  {
    $_id = Tangerine365\lib\Get::req('id', DOTY_ALPHANUM, '');
    if (!$_id) {
      //...
    }
    list($user_id, $idCourse, $res_id, $r_type) = explode('_', $_id);
    $smodel = new SubscriptionAlms();
    switch ($r_type) {
      case 'course':
        $res = $smodel->unsetUnsubscribeRequest($user_id, $idCourse);

        break;
      case 'edition':
        $res = $smodel->unsetUnsubscribeRequest($user_id, $idCourse, $res_id);

        break;
      case 'classroom':
        $res = $smodel->unsetUnsubscribeRequest($user_id, $idCourse, false, $res_id);

        break;
    }

    if ($res) {
      //Deny User Unsubscribe request from a course
      $this->auditUnsubscribeRequests('Deny User Unsubscribe request from ' . $r_type, false, [[(int)$user_id, (int)$idCourse, $res_id, $r_type]]);
    }

    $output = ['success' => $res ? true : false];
    echo $this->json->encode($output);
  }

  public function accept_unsubscribe_request_multiTask()
  {
    $_requests = Tangerine365\lib\Get::req('requests', DOTY_MIXED, false);
    if (!$_requests) {
      //...
    }

    $res = true;
    $smodel = new SubscriptionAlms();
    $list = explode(',', $_requests);
    $processed = [];
    foreach ($list as $request) {
      list($user_id, $idCourse, $res_id, $r_type) = explode('_', $request);
      switch ($r_type) {
        case 'course':
          $res = $smodel->unsubscribeUser($user_id, $idCourse);

          break;
        case 'edition':
          $res = $smodel->unsubscribeUser($user_id, $idCourse, $res_id);

          break;
        case 'classroom':
          $res = $smodel->unsubscribeUser($user_id, $idCourse, false, $res_id);

          break;
      }
      if ($res) {
        $processed[] = [(int)$user_id, (int)$idCourse, $res_id, $r_type];
      }
    }

    //Accept multiple users unsubscribe request
    $this->auditUnsubscribeRequests('Accept multiple users unsubscribe request', true, $processed);

    $output = ['success' => $res ? true : false];
    echo $this->json->encode($output);
  }

  public function deny_unsubscribe_request_multiTask()
  {
    $_requests = Tangerine365\lib\Get::req('requests', DOTY_MIXED, false);
    if (!$_requests) {
      //...
    }

    $res = true;
    $smodel = new SubscriptionAlms();
    $list = explode(',', $_requests);
    $processed = [];
    foreach ($list as $request) {
      list($user_id, $idCourse, $res_id, $r_type) = explode('_', $request);
      switch ($r_type) {
        case 'course':
          $res = $smodel->unsetUnsubscribeRequest($user_id, $idCourse);

          break;
        case 'edition':
          $res = $smodel->unsetUnsubscribeRequest($user_id, $idCourse, $res_id);

          break;
        case 'classroom':
          $res = $smodel->unsetUnsubscribeRequest($user_id, $idCourse, false, $res_id);

          break;
      }
      if ($res) {
        $processed[] = [(int)$user_id, (int)$idCourse, $res_id, $r_type];
      }
    }

    //Deny multiple users unsubscribe request
    $this->auditUnsubscribeRequests('Deny multiple users unsubscribe request', false, $processed);

    $output = ['success' => $res ? true : false];
    echo $this->json->encode($output);
  }

  /**
   * One audit event per course for processed unsubscribe requests.
   *
   * @param array $processed list of [id_user, id_course, id_resource, request_type]
   */
  protected function auditUnsubscribeRequests($action, $accepted, array $processed)
  {
    $byCourse = [];
    foreach ($processed as [$id_user, $id_course, $res_id, $r_type]) {
      $byCourse[$id_course]['users'][] = $id_user;
      $byCourse[$id_course]['types'][$r_type] = $r_type;
    }
    foreach ($byCourse as $id_course => $group) {
      $this->auditEnrollment(
        $action,
        $accepted ? 'Unsubscribe requests accepted: users removed from course' : 'Unsubscribe requests denied: users remain enrolled',
        $accepted ? 'enrollment.unsubscribe_request.accepted' : 'enrollment.unsubscribe_request.denied',
        $this->auditUsernames($group['users']),
        ['Request Type' => implode(', ', $group['types'])],
        $id_course
      );
    }
  }
}
