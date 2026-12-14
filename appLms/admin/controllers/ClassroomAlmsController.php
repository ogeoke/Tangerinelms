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

require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.upload.php');

class ClassroomAlmsController extends AlmsController
{
  protected $json;
  protected $acl_man;

  /** @var int */
  protected $idCourse;

  /** @var int */
  protected $idDate;

  /** @var ClassroomAlms */
  protected $model;

  protected $data;
  protected $permissions;

  /** @var string */
  protected $baseLinkCourse = 'alms/course';

  /** @var string */
  protected $baseLinkClassroom = 'alms/classroom';

  public function init()
  {
    checkPerm('view', false, 'course', 'lms');
    require_once _base_ . '/lib/lib.json.php';
    $this->json = new Services_JSON();
    $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    $this->idCourse = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);
    $this->idDate = Tangerine365\lib\Get::req('id_date', DOTY_INT, 0);

    $this->model = new ClassroomAlms($this->idCourse, $this->idDate);

    $this->permissions = [
      'view' => checkPerm('view', true, 'course', 'lms'),
      'add' => checkPerm('add', true, 'course', 'lms'),
      'mod' => checkPerm('mod', true, 'course', 'lms'),
      'del' => checkPerm('del', true, 'course', 'lms'),
      'moderate' => checkPerm('moderate', true, 'course', 'lms'),
      'subscribe' => checkPerm('subscribe', true, 'course', 'lms'),
    ];
  }

  protected function _getMessage($code)
  {
    $message = '';
    switch ($code) {
      case 'no permission':
        $message = '';
        break;
    }

    return $message;
  }

  protected function classroom()
  {
    $cmodel = new CourseAlms();
    $course_info = $cmodel->getInfo($this->idCourse);
    $course_name = ($course_info['code'] !== '' ? '[' . $course_info['code'] . '] ' : '') . $course_info['name'];

    $result_message = Tangerine365\lib\Get::req('result', DOTY_MIXED, false);
    switch ($result_message) {
      case 'ok_mod':
      case 'ok_ins':
        UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
        break;
      case 'err_mod':
      case 'err_ins':
        UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard'));
        break;
    }

    $this->render('edition', [
      'model' => $this->model,
      'permissions' => $this->permissions,
      'base_link_course' => $this->baseLinkCourse,
      'base_link_classroom' => $this->baseLinkClassroom,
      'course_name' => $course_name,
    ]);
  }

  protected function getclassroomedition()
  {
    //Datatable info
    $start_index = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
    $results = Tangerine365\lib\Get::req('results', DOTY_MIXED, Tangerine365\lib\Get::sett('visuItem', 25));
    $sort = Tangerine365\lib\Get::req('sort', DOTY_MIXED, 'userid');
    $dir = Tangerine365\lib\Get::req('dir', DOTY_MIXED, 'asc');

    $total_course = $this->model->getCourseEditionNumber();
    $array_edition = $this->model->loadCourseEdition($start_index, $results, $sort, $dir);

    $evendData = Events::trigger('core.course.edition.data.listing', [
      'idCourse' => $this->idCourse,
      'editions' => $array_edition,
    ]);

    $array_edition = $evendData['editions'];

    $result = [
      'totalRecords' => $total_course,
      'startIndex' => $start_index,
      'sort' => $sort,
      'dir' => $dir,
      'rowsPerPage' => $results,
      'results' => count($array_edition),
      'records' => $array_edition,
    ];

    $this->data = $this->json->encode($result);

    echo $this->data;
  }

  protected function _getSessionTreeData($index, $default = false)
  {
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    if (!$index || !is_string($index)) {
      return false;
    }
    if (!$session->has('course_category') || !isset($session->get('course_category')['filter_status'][$index])) {
      $session->set('course_category', ['filter_status' => [$index => $default]]);
    }

    return $session->get('course_category')['filter_status'][$index];
  }

  protected function _setSessionTreeData($index, $value)
  {
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $session->set('course_category', ['filter_status' => [$index => $value]]);
    $session->save();
  }

  protected function _getNodeActions($id_category, $is_leaf)
  {
    $node_options = [];

    $node_options[] = [
      'id' => 'mod_' . $id_category,
      'command' => 'modify',
      //'content' => '<img src="'.Tangerine365\lib\Get::tmpl_path().'images/standard/edit.png" alt="'.$lang->def('_MOD').'" title="'.$lang->def('_MOD').'" />'
      'icon' => ' fa-edit',
      'alt' => Lang::t('_MOD'),
    ];

    if ($is_leaf) {
      $node_options[] = [
        'id' => 'del_' . $id_category,
        'command' => 'delete',
        //'content' => '<img src="'.Tangerine365\lib\Get::tmpl_path().'images/standard/delete.png" alt="'.$lang->def('_DEL').'" title="'.$lang->def('_DEL').'" />'
        'icon' => ' fa-trash',
        'alt' => Lang::t('_DEL'),
      ];
    } else {
      $node_options[] = [
        'id' => 'del_' . $id_category,
        'command' => false,
        //'content' => '<img src="'.Tangerine365\lib\Get::tmpl_path().'images/blank.png" />'
        'icon' => '',
      ];
    }

    return $node_options;
  }

  public function gettreedata()
  {
    require_once _lms_ . '/lib/category/class.categorytree.php';
    $treecat = new Categorytree();

    $command = Tangerine365\lib\Get::req('command', DOTY_ALPHANUM, '');
    switch ($command) {
      case 'expand':
        $node_id = Tangerine365\lib\Get::req('node_id', DOTY_INT, 0);
        $initial = Tangerine365\lib\Get::req('initial', DOTY_INT, 0);

        $db = \Tangerine365\db\DbConn::getInstance();
        $result = [];
        if ($initial == 1) {
          $treestatus = $this->_getSessionTreeData('c_category', 0);
          $folders = $treecat->getOpenedFolders($treestatus);
          $result = [];

          $ref = $result;
          foreach ($folders as $folder) {
            $countRef = count($ref);
            if ($folder > 0) {
              for ($i = 0; $i < $countRef; ++$i) {
                if ($ref[$i]['node']['id'] == $folder) {
                  $ref[$i]['children'] = [];
                  $ref = $ref[$i]['children'];
                  break;
                }
              }
            }

            $childrens = $treecat->getChildrensById($folder);
            while (list($id_category, $idParent, $path, $lev, $left, $right) = $db->fetch_row($childrens)) {
              $is_leaf = ($right - $left) == 1;
              $node_options = $this->_getNodeActions($id_category, $is_leaf);

              $pathArray = explode('/', $path);
              $ref[] = [
                'node' => [
                  'id' => $id_category,
                  'label' => end($pathArray),
                  'is_leaf' => $is_leaf,
                  'count_content' => (int)(($right - $left - 1) / 2),
                  'options' => $node_options,
                ],
              ];
            }
          }
        } else { //not initial selection, just an opened folder
          $re = $treecat->getChildrensById($node_id);
          while (list($id_category, $idParent, $path, $lev, $left, $right) = $db->fetch_row($re)) {
            $is_leaf = ($right - $left) == 1;

            $node_options = $this->_getNodeActions($id_category, $is_leaf);

            $pathArray = explode('/', $path);
            $result[] = [
              'id' => $id_category,
              'label' => end($pathArray),
              'is_leaf' => $is_leaf,
              'count_content' => (int)(($right - $left - 1) / 2),
              'options' => $node_options,
            ]; //change this
          }
        }

        $output = ['success' => true, 'nodes' => $result, 'initial' => ($initial == 1)];
        echo $this->json->encode($output);

        break;

      case 'set_selected_node':
        $id_node = Tangerine365\lib\Get::req('node_id', DOTY_INT, -1);
        if ($id_node >= 0) {
          $this->_setSessionTreeData('c_category', $id_node);
        }

        break;

      case 'modify':
        $node_id = Tangerine365\lib\Get::req('node_id', DOTY_INT, 0);
        $new_name = Tangerine365\lib\Get::req('name', DOTY_STRING, false);

        $result = ['success' => false];
        if ($new_name !== false) {
          $result['success'] = $treecat->renameFolderById($node_id, $new_name);
        }
        if ($result['success']) {
          $result['new_name'] = stripslashes($new_name);
        }

        echo $this->json->encode($result);

        break;

      case 'create':
        $node_id = Tangerine365\lib\Get::req('node_id', DOTY_INT, false);
        $node_name = Tangerine365\lib\Get::req('name', DOTY_STRING, false); //no multilang required for categories

        $result = [];
        if ($node_id === false) {
          $result['success'] = false;
        } else {
          $success = false;
          $new_node_id = $treecat->addFolderById($node_id, $node_name);
          if ($new_node_id != false && $new_node_id > 0) {
            $success = true;
          }

          $result['success'] = $success;
          if ($success) {
            $result['node'] = [
              'id' => $new_node_id,
              'label' => $node_name,
              'is_leaf' => true,
              'count_content' => 0,
              'options' => $this->_getNodeActions($new_node_id, true),
            ];
          }
        }
        echo $this->json->encode($result);

        break;

      case 'delete':
        $node_id = Tangerine365\lib\Get::req('node_id', DOTY_INT, 0);
        $result = ['success' => $treecat->deleteTreeById($node_id)];
        echo $this->json->encode($result);

        break;

      case 'move':
        $node_id = Tangerine365\lib\Get::req('node_id', DOTY_INT, 0);
        $node_dest = Tangerine365\lib\Get::req('node_dest', DOTY_INT, 0);

        $result = ['success' => $treecat->move($node_id, $node_dest)];
        echo $this->json->encode($result);

        break;

      case 'options':
        $node_id = Tangerine365\lib\Get::req('node_id', DOTY_INT, 0);

        //get properties from DB
        $count = $treecat->getChildrenCount($node_id);
        $is_leaf = true;
        if ($count > 0) {
          $is_leaf = false;
        }
        $node_options = $this->_getNodeActions($node_id, $is_leaf);

        $result = ['success' => true, 'options' => $node_options, '_debug' => $count];
        echo $this->json->encode($result);

        break;

      //invalid command
      default:
    }
  }

  public function addClassroom()
  {
    require_once \Tangerine365\lib\Tangerine365::include(_adm_ . '/lib/', 'lib.customfield.php');
    $customFields = [];
    if (isset($_POST['back']) || isset($_POST['undo'])) {
      Util::jump_to('index.php?r=' . $this->baseLinkClassroom . '/classroom&id_course=' . $this->model->getIdCourse());
    }
    if (isset($_POST['save'])) {
      $idDate = $this->model->saveNewDate();
      $this->auditClassroomDate('Classroom Date Creation', 'Classroom date created', 'classroom_date.created', $idDate, Tangerine365\lib\Get::req('code', DOTY_MIXED, ''), Tangerine365\lib\Get::req('name', DOTY_MIXED, ''), (bool)$idDate);
      if ($idDate) {
        Util::jump_to('index.php?r=' . $this->baseLinkClassroom . '/classroomDateDays&id_course=' . $this->model->getIdCourse() . '&id_date=' . $idDate);
      }
    }
    $course_info = $this->model->getCourseInfo();

    // Visualizzazione CustomFields

    $fman = new CustomFieldList();
    $fman->setFieldArea('COURSE_CLASSROOM');

    if ($fman->getNumberFieldbyArea() > 0) {
      $customFields = $fman->playFieldsFlat($course_info['idCourse']);
      foreach ($customFields as $key => $customField) {
        if ($customField['type_field'] === 'dropdown') {
          $customFields[$key]['elems'] = $fman->getDropdownElems($customField['id']);
        }
      }
    }

    $this->render('classroom', [
      'action' => sprintf('index.php?r=%s/addclassroom&id_course=%s', $this->baseLinkClassroom, $this->idCourse),
      'edit' => false,
      'idCourse' => $this->idCourse,
      'idDate' => $this->idDate,
      'courseInfo' => $course_info,
      'courseBaseLink' => $this->baseLinkCourse,
      'classroomBaseLink' => $this->baseLinkClassroom,
      'postData' => [
        'name' => Tangerine365\lib\Get::req('name', DOTY_STRING, $course_info['name']),
        'code' => Tangerine365\lib\Get::req('code', DOTY_STRING, $course_info['code']),
        'description' => Tangerine365\lib\Get::req('description', DOTY_STRING, $course_info['description']),
        'mediumTime' => Tangerine365\lib\Get::req('mediumTime', DOTY_STRING, $course_info['mediumTime']),
        'maxNumSubscribes' => Tangerine365\lib\Get::req('maxNumSubscribes', DOTY_STRING, ''),
        'price' => Tangerine365\lib\Get::req('price', DOTY_STRING, ''),
        'status' => Tangerine365\lib\Get::req('status', DOTY_STRING, ''),
        'test' => Tangerine365\lib\Get::req('test', DOTY_STRING, ''),
        'overbooking' => Tangerine365\lib\Get::req('overbooking', DOTY_BOOL, false),
        'sub_start_date' => Tangerine365\lib\Get::req('sub_start_date', DOTY_STRING, ''),
        'sub_end_date' => Tangerine365\lib\Get::req('sub_end_date', DOTY_STRING, ''),
        'unsubscribe_date_limit' => Tangerine365\lib\Get::req('unsubscribe_date_limit', DOTY_STRING, ''),
      ],
      'customFields' => $customFields,
      'availableStatuses' => $this->model->getStatusForDropdown(),
      'availableTestTypes' => $this->model->getTestTypeForDropdown(),
    ]);
  }

  public function updateClassroom()
  {
    require_once \Tangerine365\lib\Tangerine365::include(_adm_ . '/lib/', 'lib.customfield.php');
    $customFields = [];

    if (isset($_POST['back']) || isset($_POST['undo'])) {
      Util::jump_to('index.php?r=' . $this->baseLinkClassroom . '/classroom&id_course=' . $this->model->getIdCourse());
    }
    if (isset($_POST['save'])) {
      $ok = (bool)$this->model->updateDate();
      $this->auditClassroomDate('Classroom Date Edit', 'Classroom date updated', 'classroom_date.updated', $this->idDate, Tangerine365\lib\Get::req('code', DOTY_MIXED, ''), Tangerine365\lib\Get::req('name', DOTY_MIXED, ''), $ok);
      if ($ok) {
        Util::jump_to('index.php?r=' . $this->baseLinkClassroom . '/classroom&id_course=' . $this->model->getIdCourse() . '&result=ok_ins');
      }
    }
    $dateInfo = $this->model->getDateInfo();

    // Visualizzazione CustomFields

    $fman = new CustomFieldList();
    $fman->setFieldArea('COURSE_CLASSROOM');

    if ($fman->getNumberFieldbyArea() > 0) {
      $customFields = $fman->playFieldsFlat($dateInfo['id_course']);
      foreach ($customFields as $key => $customField) {
        if ($customField['type_field'] === 'dropdown') {
          $customFields[$key]['elems'] = $fman->getDropdownElems($customField['id']);
        }

        $customFields[$key]['entry'] = $this->model->getCustomFieldsValue($this->idDate, $customField['id']);
      }
    }

    $this->render(
      'classroom',
      [
        'action' => sprintf('index.php?r=%s/updateClassroom&id_course=%s', $this->baseLinkClassroom, $this->idCourse),
        'edit' => true,
        'idCourse' => $this->idCourse,
        'idDate' => $this->idDate,
        'dateInfo' => $dateInfo,
        'courseBaseLink' => $this->baseLinkCourse,
        'classroomBaseLink' => $this->baseLinkClassroom,
        'postData' => [
          'name' => Tangerine365\lib\Get::req('name', DOTY_STRING, $dateInfo['name']),
          'code' => Tangerine365\lib\Get::req('code', DOTY_STRING, $dateInfo['code']),
          'description' => Tangerine365\lib\Get::req('description', DOTY_STRING, $dateInfo['description']),
          'mediumTime' => Tangerine365\lib\Get::req('mediumTime', DOTY_STRING, $dateInfo['medium_time']),
          'maxNumSubscribes' => Tangerine365\lib\Get::req('maxNumSubscribes', DOTY_STRING, $dateInfo['max_par']),
          'price' => Tangerine365\lib\Get::req('price', DOTY_STRING, $dateInfo['price']),
          'status' => Tangerine365\lib\Get::req('status', DOTY_STRING, $dateInfo['status']),
          'test' => Tangerine365\lib\Get::req('test', DOTY_STRING, $dateInfo['test_type']),
          'overbooking' => Tangerine365\lib\Get::req('overbooking', DOTY_BOOL, $dateInfo['overbooking']),
          'sub_start_date' => Tangerine365\lib\Get::req('sub_start_date', DOTY_STRING, Format::dbToPicker($dateInfo['sub_start_date'], 'date')),
          'sub_end_date' => Tangerine365\lib\Get::req('sub_end_date', DOTY_STRING, Format::dbToPicker($dateInfo['sub_end_date'], 'date')),
          'dateBegin' => Format::dbToPicker($dateInfo['date_begin'], 'date'),
          'unsubscribe_date_limit' => Tangerine365\lib\Get::req('unsubscribe_date_limit', DOTY_STRING, Format::dbToPicker($dateInfo['unsubscribe_date_limit'], 'date')),
        ],
        'customFields' => $customFields,
        'availableStatuses' => $this->model->getStatusForDropdown(),
        'availableTestTypes' => $this->model->getTestTypeForDropdown(),
      ]
    );
  }

  public function classroomDateDays()
  {

    $postData = Tangerine365\lib\Get::pReq('data', DOTY_MIXED, []);
    $removedDays = Tangerine365\lib\Get::pReq('removedDays', DOTY_MIXED, []);
    $sendCalendar = (bool)Tangerine365\lib\Get::pReq('sendCalendar', DOTY_BOOL, false);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $postData = is_array($postData) ? $postData : [];
      $removedDays = is_array($removedDays) ? $removedDays : [];
      $result = $this->model->removeDateDay($removedDays) && $this->model->updateDateDays($postData);
      $dateInfo = $this->model->getDateInfo();
      $this->auditClassroomDate('Classroom Date Schedule Edit', 'Classroom date days updated', 'classroom_date.schedule_updated', $this->idDate, $dateInfo['code'] ?? '', $dateInfo['name'] ?? '', (bool)$result, [
        'Days Removed' => count($removedDays),
        'Days Submitted' => count($postData),
      ]);

      $response = [
        'success' => (bool)$result,
        'days' => array_values($this->model->getDateDay()),
      ];

      if ($result && $sendCalendar) {
        $response['invites'] = $invites = $this->model->sendCalendarToAllSubscribers();
        if ($invites['sent'] + $invites['failed'] > 0) {
          $this->auditClassroomDate('Classroom Calendar Sent', 'Calendar sent to the subscribers of the classroom date', 'classroom_date.calendar_sent', $this->idDate, $dateInfo['code'] ?? '', $dateInfo['name'] ?? '', $invites['failed'] === 0, [
            'Invites Sent' => $invites['sent'],
            'Invites Failed' => $invites['failed'],
          ]);
        }
      }
      echo json_encode($response);

      return;
    }


    $this->render(
      'classroom-dates',
      [
        'actions' => [
          'save' => sprintf('ajax.adm_server.php?r=%s/classroomDateDays&id_course=%s&id_date=%s', $this->baseLinkClassroom, $this->idCourse, $this->idDate),
          'back' => sprintf('index.php?r=%s/classroom&id_course=%s', $this->baseLinkClassroom, $this->idCourse),
        ],
        'idCourse' => $this->idCourse,
        'idDate' => $this->idDate,
        'courseInfo' => $this->model->getCourseInfo(),
        'dateInfo' => $this->model->getDateInfo(),
        'courseBaseLink' => $this->baseLinkCourse,
        'classroomBaseLink' => $this->baseLinkClassroom,
        'days' => array_values($this->model->getDateDay()),
        'recipientCount' => count($this->model->getCalendarRecipients()),
        'availableStatuses' => $this->model->getStatusForDropdown(),
        'availableTestTypes' => $this->model->getTestTypeForDropdown(),
        'availableClassrooms' => $this->model->getClassroomForDropdown(),
      ]
    );
  }

  protected function delPopUp()
  {
    //Course info

    $date_info = $this->model->getDateInfo();

    $res = [
      'message' => Lang::t('_AREYOUSURE', 'course', ['[name]' => $date_info['name'], '[code]' => $date_info['code']]),
      'title' => Lang::t('_DEL_COURSE_EDITION', 'course'),
      'action' => 'ajax.adm_server.php?r=' . $this->baseLinkClassroom . '/delclassroom&id_course=' . $this->model->getIdCourse() . '&id_date=' . $this->model->getIdDate(),
      'success' => true,
    ];

    $this->data = $this->json->encode($res);

    echo $this->data;
  }

  protected function delclassroom()
  {
    require_once \Tangerine365\lib\Tangerine365::include(_adm_ . '/lib/', 'lib.customfield.php');
    $customFields = [];

    if (Tangerine365\lib\Get::cfg('demo_mode')) {
      exit('Cannot del course during demo mode.');
    }
    //Course info

    $fman = new CustomFieldList();
    $fman->setFieldArea('COURSE_CLASSROOM');

    if ($fman->getNumberFieldbyArea() > 0) {
      $customFields = $fman->playFieldsFlat($this->model->getIdCourse());
      foreach ($customFields as $key => $customField) {
        if ($customField['type_field'] === 'dropdown') {
          $customFields[$key]['elems'] = $fman->getDropdownElems($customField['id']);
        }

        $customFields[$key]['entry'] = $this->model->getCustomFieldsValue($this->idDate, $customField['id']);
      }
    }

    $dateInfo = $this->model->getDateInfo(); // read before it is deleted
    $res = ['success' => $this->model->delClassroom($customFields)];
    $this->auditClassroomDate('Classroom Date Deletion', 'Classroom date deleted', 'classroom_date.deleted', $this->idDate, $dateInfo['code'] ?? '', $dateInfo['name'] ?? '', (bool)$res['success']);

    $this->data = $this->json->encode($res);

    echo $this->data;
  }

  protected function delcourse()
  {
    if (Tangerine365\lib\Get::cfg('demo_mode')) {
      exit('Cannot del course during demo mode.');
    }
    //Course info

    $res = ['success' => $this->model->delCourse()];

    $this->data = $this->json->encode($res);

    echo $this->data;
  }

  protected function export()
  {
    $today = getdate();
    $mday = $today['mday'];
    if ($mday < 10) {
      $mday = '0' . $mday;
    }
    $month = $today['mon'];
    if ($month < 10) {
      $month = '0' . $month;
    }
    $year = $today['year'];
    $ore = $today['hours'];
    if ($ore < 10) {
      $ore = '0' . $ore;
    }
    $min = $today['minutes'];
    if ($min < 10) {
      $min = '0' . $min;
    }
    $sec = $today['seconds'];
    if ($sec < 10) {
      $sec = '0' . $sec;
    }
    $file_parameters = $mday . '-' . $month . '-' . $year . '_h' . $ore . '_' . $min . '_' . $sec;
    //Course info

    $query = 'SELECT code, name FROM learning_course_date WHERE id_course=' . $this->idCourse . ' AND id_date=' . $this->idDate;
    $res = sql_query($query);
    $row = sql_fetch_array($res);
    $course_code = $row[0];
    $edition_name = $row[1];
    $this->auditClassroomDate('Classroom Attendance Export', 'Classroom attendance exported to Excel', 'classroom_date.attendance_exported', $this->idDate, $course_code, $edition_name, true, ['Format' => 'XLS']);

    header('Content-type: application/x-msdownload');
    header('Content-Disposition: attachment; filename=export_presenze_[' . $course_code . ']_' . $file_parameters . '.xls');
    header('Pragma: no-cache');
    header('Expires: 0');

    ob_end_clean();

    $array_date = [];
    $day = $this->model->getDateDay($this->idDate);
    $test_type = $this->model->getTestType($this->idDate);
    echo '<html><head><meta http-equiv="content-type" content="text/html; charset=utf-8"></head><body>';
    echo $edition_name;
    echo '<table border=1><tr><td><b>Username</b></td><td><b>' . Lang::t('_FULLNAME', 'standard') . '</b></td>';
    //$query = "SELECT DISTINCT day FROM learning_course_date_presence WHERE day IS NOT NULL AND id_date=" . $this->idDate . ' ORDER BY day';
    //$res = sql_query($query);
    foreach ($day as $id_day => $day_info) {
      $formattedDate = date('Y-m-d', strtotime($day_info['date_begin']));
      echo '<td><b>' . $formattedDate . '</b></td>';
      array_push($array_date, $formattedDate);
    }
    //while ($row = sql_fetch_array($res)) {
    //echo '<td><b>' . substr($row[0], 8, 2) . '-' . substr($row[0], 5, 2) . '-' . substr($row[0], 0, 4) . '</b></td>';
    //array_push($array_date, $row[0]);
    //}
    if ($test_type == _DATE_TEST_TYPE_PAPER) {
      echo "<td><b>Score</b></td>";
    }
    echo '<td><b>' . Lang::t('_NOTES', 'standard') . '</b></td></tr>';

    $query = 'SELECT U.userid, U.firstname, U.lastname, U.idst FROM learning_course_date_user L, core_user U WHERE L.id_user=U.idst AND L.id_date=' . $this->idDate . ' ORDER BY id_user';

    $res = sql_query($query);
    while ($row = sql_fetch_array($res)) {
      echo '<tr><td>' . substr($row[0], 1, strlen($row[0])) . '</td><td>' . $row[2] . ' ' . $row[1] . '</td>';

      for ($i = 0; $i < count($array_date); ++$i) {
        $query = "SELECT presence FROM learning_course_date_presence WHERE id_date=" . $this->idDate . " AND id_user=" . $row[3] . " AND day='" . $array_date[$i] . "'";
        $res2 = sql_query($query);
        $row2 = sql_fetch_array($res2);
        if ($row2[0] == 0) {
          echo '<td>&nbsp;</td>';
        } else {
          echo '<td>Y</td>';
        }
      }
      $query = 'SELECT score,note FROM learning_course_date_presence WHERE id_date=' . $this->idDate . ' AND id_user=' . $row[3] . ' AND day IS NULL';
      $res3 = sql_query($query);
      $row3 = sql_fetch_array($res3);
      if ($test_type == _DATE_TEST_TYPE_PAPER) {
        echo "<td>{$row3[0]}</td>";
      }
      echo '<td>' . $row3[1] . '</td></tr>';
    }

    echo '</table></body>';
    exit(0);
  }

  protected function presence()
  {
    if (isset($_POST['save'])) {
      $presence_ok = (bool)$this->model->savePresence();
      $dateInfo = $this->model->getDateInfo();
      $this->auditClassroomDate('Classroom Attendance Edit', 'Classroom attendance saved', 'classroom_date.attendance_updated', $this->idDate, $dateInfo['code'] ?? '', $dateInfo['name'] ?? '', $presence_ok);
      if ($presence_ok) {
        Util::jump_to('index.php?r=' . $this->baseLinkClassroom . '/classroom&id_course=' . $this->model->getIdCourse() . '&result=ok');
      } else {
        Util::jump_to('index.php?r=' . $this->baseLinkClassroom . '/classroom&id_course=' . $this->model->getIdCourse() . '&result=err_pres');
      }
    } elseif (isset($_POST['undo'])) {
      Util::jump_to('index.php?r=' . $this->baseLinkClassroom . '/classroom&id_course=' . $this->model->getIdCourse());
    }

   if (isset($_GET['res']) && $_GET['res'] !== '') {
      UIFeedback::info(Lang::t(strtoupper($_GET['res']), 'subscription'));
    }

    if (isset($_GET['err']) && $_GET['err'] !== '') {
      UIFeedback::error(Lang::t(strtoupper($_GET['err']), 'subscription'));
    }

    if (\Tangerine365\lib\Tangerine365::errorsExists()) {
      UIFeedback::error(\Tangerine365\lib\Tangerine365::getFormattedErrors(true));
    }

    $result_message = Tangerine365\lib\Get::req('result', DOTY_MIXED, false);
    switch ($result_message) {
      case 'ok_mod':
      case 'ok_ins':
        UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
        break;
      case 'err_mod':
      case 'err_ins':
      case 'err_pres':
        UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard'));
        break;
    }

    $cmodel = new CourseAlms();
    $course_info = $cmodel->getInfo($this->idCourse, false, $this->idDate);
    $course_name = ($course_info['code'] !== '' ? '[' . $course_info['code'] . '] ' : '') . $course_info['name'];

    $this->render('presence', [
      'model' => $this->model,
      'base_link_course' => $this->baseLinkCourse,
      'base_link_classroom' => $this->baseLinkClassroom,
      'course_name' => $course_name,
    ]);
  }

  public function saveData()
  {
    require_once _base_ . '/lib/lib.json.php';

    $json = new Services_JSON();

    $field = Tangerine365\lib\Get::req('col', DOTY_MIXED, false);
    $old_value = Tangerine365\lib\Get::req('old_value', DOTY_MIXED, false);
    $new_value = Tangerine365\lib\Get::req('new_value', DOTY_MIXED, false);

    switch ($field) {
      case 'name':
        $res = false;

        if ($new_value !== '') {
          $query = "UPDATE %lms_course"
            . ' SET name = "' . $new_value . '"'
            . " WHERE idCourse = " . (int)$this->idCourse;

          $res = sql_query($query);
          $this->auditCourseField('Name', $old_value, $new_value, (bool)$res);
        }

        echo $json->encode(['success' => $res, 'new_value' => $new_value, 'old_value' => $old_value]);
        break;

      case 'code':
        $res = false;

        if ($new_value !== '') {
          $query = "UPDATE %lms_course"
            . ' SET code = "' . $new_value . '"'
            . " WHERE idCourse = " . (int)$this->idCourse;

          $res = sql_query($query);
          $this->auditCourseField('Code', $old_value, $new_value, (bool)$res);
        }

        echo $json->encode(['success' => $res, 'new_value' => stripslashes($new_value), 'old_value' => stripslashes($old_value)]);
        break;
    }
  }

  /**
   * Audit event for a course name/code edited inline from the classroom list.
   */
  private function auditCourseField($label, $old, $new, $ok)
  {
    require_once _lms_ . '/lib/lib.course.php';
    \Tangerine365\lib\Audit\AuditLog::record('Course Info Edit', [
      'summary' => $ok ? 'Course ' . strtolower($label) . ' updated' : 'Course ' . strtolower($label) . ' updated (operation failed)',
      'event_type' => 'course.updated',
      'category' => 'course',
      'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
      'resource' => \Tangerine365\lib\Audit\AuditLog::course($this->idCourse, Man_Course::getCourseInfo($this->idCourse) ?: []),
      'changes' => ['field' => ['label' => $label, 'old' => stripslashes((string)$old), 'new' => stripslashes((string)$new)]],
    ]);
  }

  // EXPORT EXCEL IN PDF
  public function registro()
  {
    $this->auditClassroomDate('Classroom Attendance Register Export', 'Classroom attendance register exported to PDF', 'classroom_date.register_exported', $this->idDate, '', '', true, ['Format' => 'PDF']);

    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/pdf/lib.pdf.php');

    $query = 'SELECT name FROM learning_course WHERE idCourse=' . $this->idCourse;
    $res = sql_query($query);
    $row = sql_fetch_array($res);
    $course_name = $row[0];

    $query = 'SELECT code, name FROM learning_course_date WHERE id_course=' . $this->idCourse . ' AND id_date=' . $this->idDate;
    $res = sql_query($query);
    $row = sql_fetch_array($res);
    $course_code = $row[0];
    $edition_name = $row[1];

    // giornata info
    $query = 'SELECT date_begin, pause_begin , pause_end, date_end from learning_course_date_day where id_date=' . $this->idDate;
    $res = sql_query($query);

    list($date_begin, $pause_begin, $pause_end, $date_end) = sql_fetch_row($res);
    $day = date_format(date_create($date_begin), 'd-m-Y');
    $date_begin = date_format(date_create($date_begin), 'G:i');
    $pause_begin = date_format(date_create($pause_begin), 'G:i');
    $pause_end = date_format(date_create($pause_end), 'G:i');
    $date_end = date_format(date_create($date_end), 'G:i');

    $html = '

    <div><br></div>

    <table cellspacing="0" cellpadding="1" border="1" >

    </table>
    <div><br></div>
    <br><font color="navy" size="15"><b>' . Lang::t('_CLASSROOM_COURSE', 'cart') . ':</b> &nbsp;' . $course_name . '</font><br>
    <br><font color="navy" size="15"><b>' . Lang::t('_EDITION', 'standard') . ':</b> &nbsp;' . $edition_name . '</font><br>
    <h3>' . Lang::t('_DAY', 'standard') . ': ' . $day . ' - ' . Lang::t('_START', 'standard') . ': ' . $date_begin . ' - ' . Lang::t('_PAUSE_BEGIN', 'course') . ': ' . $pause_begin . ' - ' . Lang::t('_PAUSE_END', 'course') . ': ' . $pause_end . ' - fine: ' . $date_end . '</h3>';

    $html = $html . '<div><table  cellpadding="12" border="1"  align="center"  width="100%">
                <tr  >
                    <td align=center width="10%" colspan=1 ><b>N.</b></td>
                    <td align=center width="25%"><b>' . Lang::t('_NAME', 'standard') . '</b></td>
                    <td align=center width="25%"><b>' . Lang::t('_LASTNAME', 'standard') . '</b></td>
                    <td align=center width="20%"><b>' . Lang::t('_SIGNATURE', 'standard') . '</b></td>
                    <td align=center width="20%"><b>' . Lang::t('_SIGNATURE', 'standard') . '</b></td>
                </tr>';

    //ONLY STUDENT
    $query = "SELECT U.userid, U.firstname, U.lastname, U.idst
      FROM learning_course_date_user L, core_user U, learning_courseuser
      WHERE L.id_user=U.idst
      AND L.id_date=' . $this->idDate . '
      AND learning_courseuser.idUser = U.idst
      AND learning_courseuser.idCourse=' . $this->idCourse . '
      AND  learning_courseuser.level=3 ORDER BY lastname";

    $res = sql_query($query);

    $cont = 1;

    while ($row = sql_fetch_array($res)) {
      $str_formazione = '';
      $str_aggiornamento = '';

      $html = $html . "<tr height='40'>";
      $html = $html . '<td align=center>' . $cont . '</td>';
      $html = $html . '<td align=center>' . $row[1] . '</td>';
      $html = $html . '<td align=center>' . $row[2] . '</td>';

      $html = $html . '<td align=center>' . '' . '</td>';
      $html = $html . '<td align=center>' . '' . '</td>';

      $html = $html . '</tr>';
      ++$cont;
    }

    $html = $html . '</table></div>';

    $html = $html . '<br><br>';
    $html = $html . '<table border="1" width="75%" cellspacing="0" cellpadding="12" border="1"  align="center">
                        <tr>
                             <td><b>' . Lang::t('_LEVEL_6', 'levels') . '</b></td>
                             <td><b>' . Lang::t('_DATE', 'course') . '</b></td>
                             <td><b>' . Lang::t('_SIGNATURE', 'standard') . '</b></td>
                        </tr>';

    $query = "SELECT  U.firstname, U.lastname, U.idst
      FROM
      learning_course_date_user L,
      core_user U,
      learning_courseuser
      WHERE L.id_user=U.idst
      AND L.id_date=' . $this->idDate . '
       AND
      learning_courseuser.idUser = U.idst
      and learning_courseuser.idCourse=' . $this->idCourse . '
      and  learning_courseuser.level=6

      ORDER BY lastname";

    $res = sql_query($query);
    while ($row = sql_fetch_array($res)) {
      $html = $html . '<tr >
                                <td >' . $row[0] . '. ' . $row[1] . '</td>
                                <td></td>
                                <td></td>
                            </tr>
              ';
    }
    $html = $html . '</table>';

    $name = 'registro_' . $this->idCourse . '-' . $this->idDate;
    $bgimage = '';
    $orientation = 'L';

    $this->getPdf($html, $name, $bgimage, $orientation, false, false);
  }

  // estrai PDF
  public function getPdf($html, $name, $img = false, $orientation = 'L', $download = true, $facs_simile = false, $for_saving = false)
  {
    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/pdf/lib.pdf.php');

    $pdf = new PDF($orientation);

    $pdf->SetFont('dejavusans', '', 10);
    $pdf->SetMargins(5, 10, 5);

    $pdf->SetAutoPageBreak(true, 12);

    $pdf->setPrintFooter(true);

    $pdf->getPdf($html, $name, $img, $download, $facs_simile, $for_saving);
  }

  public function import_attendance()
  {
    if (isset($_POST['import'])) {
      require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.upload.php');
      require_once _adm_ . '/lib/lib.import.php';

      $separator = Tangerine365\lib\Get::req('import_separator', DOTY_MIXED, ',');
      $first_row_header = Tangerine365\lib\Get::req('import_first_row_header', DOTY_BOOL, false);
      $import_charset = Tangerine365\lib\Get::req('import_charset', DOTY_MIXED, 'UTF-8');
      $score_min = Tangerine365\lib\Get::req('score_min', DOTY_INT, 0);

      $back_url = 'index.php?r=' . $this->baseLinkClassroom . '/import_attendance&id_course=' . $this->model->getIdCourse() . '&id_date=' . $this->model->getIdDate();

      // ----------- file upload -----------------------------------------
      if ($_FILES['file_import']['name'] == '') {
        $this->session->getFlashBag()->add('error', Lang::t('_FILEUNSPECIFIED'));
        jumpTo($back_url . '&err=_file_unspecified');
      } else {
        $path = '/appCore/';
        $savefile = mt_rand(0, 100) . '_' . time() . '_' . sanitize_filename($_FILES['file_import']['name']);

        if (!file_exists(_files_ . $path . $savefile)) {
          sl_open_fileoperations();

          if (!sl_upload($_FILES['file_import']['tmp_name'], $path . $savefile)) {
            sl_close_fileoperations();
            $this->session->getFlashBag()->add('error', Lang::t('_ERROR_UPLOAD', 'subscribe'));
            jumpTo($back_url . '&err=_err_upload');
          }

          sl_close_fileoperations();
        } else {
          $this->session->getFlashBag()->add('error', Lang::t('_ERROR_UPLOAD', 'subscribe'));
          jumpTo($back_url . '&err=_err_upload');
        }
      }

      $src = new DeceboImport_SourceCSV([
        'filename' => _files_ . $path . $savefile,
        'separator' => $separator,
        'first_row_header' => $first_row_header,
        'import_charset' => $import_charset,
      ]);

      $src->connect();

      $user_added = 0;
      $user_error = 0;
      $user_not_needed = 0;

      $id_user_added = [];

      $counter = 0;

      $all_courseusers = $user = $this->model->classroom_man->getUserForPresence($this->model->getIdDate());
      $days = $this->model->getDateDay($this->model->getIdDate());
      $test_type = $this->model->classroom_man->getTestType($this->model->getIdDate());

      $head_cols = $src->get_cols_descripor();

      $excel_headers = [];
      foreach ($head_cols as $indx => $col) {
        $excel_headers[$indx] = $col[TANGERINE365IMPORT_COLNAME];
      }

      //Process first record
      if (is_array($row = $src->get_first_row()) && !empty($row)) {
        $col_indx = 0;
        $user_info = $this->acl_man->getUser(false, $row[$col_indx]);
        if ($user_info) {
          $id_user = $user_info[ACL_INFO_IDST];
          $user[$id_user]['day_presence'] = [];
          $user[$id_user]['score'] = 0;
          $user[$id_user]['note'] = '';

          foreach ($days as $index => $day) {
            ++$col_indx;
            $present = strtolower($row[$col_indx]) === 'y' ? 1 : 0;
            $user[$id_user]['day_presence'][$day['id']] = $present;
          }
          if ($test_type == _DATE_TEST_TYPE_PAPER) {
            ++$col_indx;
            $user[$id_user]['score'] = $row[$col_indx] ?? 0;
          }
          ++$col_indx;
          $user[$id_user]['note'] = $row[$col_indx] ?? '';
        } else {
          ++$user_error;
          $id_user_added[$counter]['id_user'] = $row[0];
          $id_user_added[$counter]['message'] = 'User not found';
        }

        ++$counter;
      }

      //process other records
      while (is_array($row = $src->get_next_row()) && !empty($row)) {
        $col_indx = 0;
        $user_info = $this->acl_man->getUser(false, $row[$col_indx]);
        if ($user_info) {
          $id_user = $user_info[ACL_INFO_IDST];
          $user[$id_user]['day_presence'] = [];
          $user[$id_user]['score'] = 0;
          $user[$id_user]['note'] = '';

          foreach ($days as $index => $day) {
            ++$col_indx;
            $present = strtolower($row[$col_indx]) === 'y' ? 1 : 0;
            $user[$id_user]['day_presence'][$day['id']] = $present;
          }
          if ($test_type == _DATE_TEST_TYPE_PAPER) {
            ++$col_indx;
            $user[$id_user]['score'] = $row[$col_indx] ?? 0;
          }
          ++$col_indx;
          $user[$id_user]['note'] = $row[$col_indx] ?? '';
        } else {
          ++$user_error;
          $id_user_added[$counter]['id_user'] = $row[0];
          $id_user_added[$counter]['message'] = 'User not found';
        }
        ++$counter;
      }
      $src->close();
      unset($row);

      // Find users in the imported data but not in the course user list
      $imported_user_ids = array_keys($user);
      $existing_user_ids = array_keys($all_courseusers);
      $users_to_subscribe = array_diff($imported_user_ids, $existing_user_ids);

      // Handle subscription for these users before inserting attendance
      $SubscriptionModel = new SubscriptionAlms($this->model->getIdCourse(), 0, $this->model->getIdDate());
      foreach ($users_to_subscribe as $id_user) {
        $subscription_success = $SubscriptionModel->subscribeUser($id_user, '3', 0);

        if (!$subscription_success) {
          unset($user[$id_user]);
        }
      }

      $res = $this->model->classroom_man->insDatePresence($this->model->getIdCourse(), $this->model->getIdDate(), $user, $days, $score_min);
      $import_ok = $res && sql_affected_rows() > 0;
      $dateInfo = $this->model->getDateInfo();
      $this->auditClassroomDate('Classroom Attendance Import', 'Classroom attendance imported from CSV', 'classroom_date.attendance_imported', $this->idDate, $dateInfo['code'] ?? '', $dateInfo['name'] ?? '', $import_ok, [
        'Rows Processed' => $counter,
        'Users Not Found' => $user_error,
        'Users Enrolled By Import' => count($users_to_subscribe),
      ]);
      if ($import_ok) {
        Util::jump_to('index.php?r=' . $this->baseLinkClassroom . '/presence&id_course=' . $this->model->getIdCourse() . '&id_date=' . $this->model->getIdDate() . '&result=ok');
      } else {
        Util::jump_to('index.php?r=' . $this->baseLinkClassroom . '/presence&id_course=' . $this->model->getIdCourse() . '&id_date=' . $this->model->getIdDate() . '&result=err_pres');
      }
    }

    if (isset($_POST['back']) || isset($_POST['undo'])) {
      Util::jump_to('index.php?r=' . $this->baseLinkClassroom . '/presence&id_course=' . $this->model->getIdCourse() . '&id_date=' . $this->model->getIdDate());
    }

    require_once _base_ . '/lib/lib.form.php';

    $cmodel = new CourseAlms();
    $course_info = $cmodel->getInfo($this->idCourse, false, $this->idDate);
    $course_name = ($course_info['code'] !== '' ? '[' . $course_info['code'] . '] ' : '') . $course_info['name'];

    $this->render('import_presence', [
      'model' => $this->model,
      'base_link_course' => $this->baseLinkCourse,
      'base_link_classroom' => $this->baseLinkClassroom,
      'course_name' => $course_name,
    ]);

  }

  protected function export_attendance()
  {
    // Fetch course info
    $cmodel = new CourseAlms();
    $course_info = $cmodel->getInfo($this->idCourse, false, $this->idDate);
    $course_name = ($course_info['code'] !== '' ? '[' . $course_info['code'] . '] ' : '') . $course_info['name'];
    $filename = 'attendance_[' . $course_info['code'] . ']_' . date('Y_m_d_H_i_s') . '.csv';
    $dateInfo = $this->model->getDateInfo();
    $this->auditClassroomDate('Classroom Attendance Export', 'Classroom attendance exported to CSV', 'classroom_date.attendance_exported', $this->idDate, $dateInfo['code'] ?? '', $dateInfo['name'] ?? '', true, ['Format' => 'CSV']);

    // Set CSV headers
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    ob_end_clean();

    $output = fopen('php://output', 'w');

    $array_date = [];
    $day = $this->model->getDateDay($this->idDate);
    $test_type = $this->model->getTestType($this->idDate);

    $header = ['Username'];
    foreach ($day as $id_day => $day_info) {
      $formattedDate = date('Y-m-d', strtotime($day_info['date_begin']));
      $header[] = $formattedDate;
      $array_date[] = $formattedDate;
    }
    if ($test_type == _DATE_TEST_TYPE_PAPER) {
      $header[] = 'Score';
    }
    $header[] = Lang::t('_NOTES', 'standard');

    fputcsv($output, $header);

    $query = 'SELECT U.userid, U.firstname, U.lastname, U.idst FROM learning_course_date_user L
              JOIN core_user U ON L.id_user = U.idst
              WHERE L.id_date = ' . $this->idDate . '
              ORDER BY id_user';

    $res = sql_query($query);
    while ($row = sql_fetch_array($res)) {
      $data = [substr($row[0], 1)]; // Username

      foreach ($array_date as $date) {
        $query = "SELECT presence FROM learning_course_date_presence
                      WHERE id_date = " . $this->idDate . "
                      AND id_user = " . $row[3] . "
                      AND day = '" . $date . "'";
        $res2 = sql_query($query);
        $row2 = sql_fetch_array($res2);
        $data[] = ($row2[0] == 0) ? '' : 'Y';
      }

      $query = 'SELECT score, note FROM learning_course_date_presence
                  WHERE id_date = ' . $this->idDate . '
                  AND id_user = ' . $row[3] . '
                  AND day IS NULL';
      $res3 = sql_query($query);
      $row3 = sql_fetch_array($res3);

      if ($test_type == _DATE_TEST_TYPE_PAPER) {
        $data[] = $row3[0];
      }
      $data[] = $row3[1];

      fputcsv($output, $data);
    }

    fclose($output);
    exit;
  }

  /**
   * Audit event for a classroom date change, with the course as resource.
   */
  private function auditClassroomDate($action, $summary, $eventType, $idDate, $code, $name, $ok, array $context = [])
  {
    require_once _lms_ . '/lib/lib.course.php';
    \Tangerine365\lib\Audit\AuditLog::record($action, [
      'summary' => $ok ? $summary : $summary . ' (operation failed)',
      'event_type' => $eventType,
      'category' => 'course',
      'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
      'resource' => \Tangerine365\lib\Audit\AuditLog::course($this->idCourse, Man_Course::getCourseInfo($this->idCourse) ?: []),
      'context' => array_filter(['Classroom Date ID' => (int)$idDate ?: '', 'Date Code' => $code, 'Date Name' => $name] + $context),
    ]);
  }
}
