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

use Tangerine365\lib\Tangerine365User;
use Tangerine365\lib\Helpers\HelperTool;

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

class MarketplaceAlmsController extends AlmsController
{
  public const mod_name = 'marketplace';

  protected $model;
  protected $queryString;
  protected $requestObj;
  protected $json;

  public function init()
  {
    $this->model = new MarketplaceAlms();

    $this->requestObj = $this->request->request->all();

    $this->queryString = $this->request->query->all();

    $this->json = new Services_JSON(SERVICES_JSON_LOOSE_TYPE);
  }


  public function viewPath()
  {
    return _plugins_ . '/Marketplace/Features/appLms/admin/views';
  }

  public function show()
  {
    $response = $this->model->getCategories();

    $params = [
      'categories' => $response['result']->data,
    ];

    is_null($response['error']) ? $this->render('show', $params) : $this->render('error');
  }

  public function showSubCategories()
  {
    $response =  $this->model->getCategories();
    $subs = array_filter($response['result']->data, function ($item) {
      return $item->Path[0] == $this->queryString['path'];
    });
    $subs = array_values($subs)[0];

    $params = [
      'item' => $subs,
    ];
    is_null($response['error']) ? $this->render('subCategories', $params) : $this->render('error');
  }

  public function showCourseList()
  {
    Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/lib/js_utils.js', true, true);
    Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/plugins/Marketplace/Features/appLms/admin/views/marketplace/marketplace-courselist.js', true, true);

    $response =  $this->model->getCourseList($this->queryString['path']);
    $data = $response['result']->data;
    $params = [
      'parentPath' => $this->queryString['parentPath'],
      'parentName' => $this->queryString['parentName'],
      'categoryName' => $data->CategoryName[0],
      'categoryPath' => $data->CategoryPath[0],
      'courseListPath' => $this->queryString['path']
    ];
    is_null($response['error']) ? $this->render('course_list', $params) : $this->render('error');
  }

  public function getCourseList()
  {
    $response = $this->model->getCourseList($this->queryString['path']);
    $result = is_null($response['result']->data->CourseList[0]->Course) ? $response['result']->data->CourseList[1]->Course : $response['result']->data->CourseList[0]->Course;

    $totalCourse = 0;

    $startIndex = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
    $results = Tangerine365\lib\Get::req('results', DOTY_INT, Tangerine365\lib\Get::sett('visuItem', 25));
    $rowsPerPage = Tangerine365\lib\Get::req('rowsPerPage', DOTY_INT, $results);
    $sort = Tangerine365\lib\Get::req('sort', DOTY_STRING, '');
    $dir = Tangerine365\lib\Get::req(
      'dir',
      DOTY_STRING,
      'asc'
    );
    $filter = Tangerine365\lib\Get::req('filter', DOTY_STRING, '');


    $courseList = [];
    foreach ($result as $val) {
      $courseList[] = [
        'courseid' => $val->CourseID,
        'title' => $val->Title,
        'enrolment_duration' => $val->{"Enrolment Duration"},
        'training_time' => $val->{"Training Time"},
      ];
    }
    if (!empty($filter)) {
      $filter = (string)$filter;
      $newCourseList = [];
      foreach ($courseList as $course) {
        if (strpos(strtolower($course['courseid']), strtolower($filter)) !== false || strpos(strtolower($course['title']), strtolower($filter)) !== false || strpos(strtolower($course['enrolment_duration']), strtolower($filter)) !== false || strpos(strtolower($course['training_time']), strtolower($filter)) !== false) {
          $newCourseList[] = $course;
        }
      }
      $courseList = $newCourseList;
    }
    $totalCourse = count($courseList) ?? 0;

    if ($startIndex >= $totalCourse) {
      if (
        $totalCourse < $results
      ) {
        $startIndex = 0;
      } else {
        $startIndex = $totalCourse - $results;
      }
    }


    //Handle pagination
    $records = [];
    if (is_array($courseList)) {
      foreach ($courseList as $indx => $record) {
        if ($indx >= $startIndex && $indx <= $result) {
          $records[] = [
            'courseid' => Layout::highlight($record['courseid'], $filter),
            'title' => Layout::highlight($record['title'], $filter),
            'enrolment_duration' => Layout::highlight($record['enrolment_duration'], $filter),
            'training_time' => Layout::highlight($record['training_time'], $filter),
          ];
        }
      }
    }

    $output = [
      'startIndex' => $startIndex,
      'recordsReturned' => count($records),
      'sort' => $sort,
      'dir' => $dir,
      'totalRecords' => $totalCourse,
      'pageSize' => $rowsPerPage,
      'records' => $records,
    ];

    echo $this->json->encode($output);
    exit;
  }

  public function showCoursePreview()
  {
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    $curUser = $session->get('user');
    $userid = $curUser->getUserId();

    $response =  $this->model->getCourseDetails($this->queryString['courseID']);
    $params = [
      'course' => $response['result']->data,
      'user' => $userid,
      'parentName' => $this->queryString['parentName'],
      'parentPath' => $this->queryString['parentPath'],
      'topParentPath' => $this->queryString['topParentPath'],
      'topParentName' => $this->queryString['topParentName'],
    ];
    is_null($response['error']) ? $this->render('course_preview', $params) : $this->render('error');
  }

  public function showUserRequest()
  {
    $requests = $this->model->getAllCourseRequests();
    $params = [
      'completed' => $requests['completed'],
      'pending' => $requests['pending'],
    ];

    $this->render('user_request', $params);
  }

  private function sendMail($data)
  {
    $mailer = \Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();
    $receipents = ['admin@zercomsystems.com'];
    $subject = 'Content Marketplace Invoice Request';
    $sender = null;

    $mailTemplate = '
      <div>
        <h3>Hello Admin</h3>
        <p>A request for a' . " " . $data->course_name . ' Course has been placed on the Tangerine365 <strong>Content Marketplace</strong> by user: <span>' . $data->users_name . '</span></p>
        
        <table style="border: 1px solid black; border-collapse: collapse">
            <tr style="border: 1px solid black; border-collapse: collapse">
              <th style="border: 1px solid black; border-collapse: collapse; text-align: left">Course ID</th>
              <td>' . $data['course_id'] . '</td>
            </tr>

            <tr style="border: 1px solid black; border-collapse: collapse">
              <th style="border: 1px solid black; border-collapse: collapse; text-align: left">Course Title</th>
              <td>' . $data['course_name'] . '</td>
            </tr>

            <tr style="border: 1px solid black; border-collapse: collapse">
              <th style="border: 1px solid black; border-collapse: collapse; text-align: left">Requested By</th>
              <td>' . $data['users_name'] . '</td>
            </tr>

            <tr style="border: 1px solid black; border-collapse: collapse">
              <th style="border: 1px solid black; border-collapse: collapse; text-align: left">Corporate Name</th>
              <td>WEMA</td>
            </tr>

            <tr style="border: 1px solid black; border-collapse: collapse">
              <th style="border: 1px solid black; border-collapse: collapse; text-align: left">Hours of Training</th>
              <td>' . $data['hours_training'] . '</td>
            </tr>

            <tr style="border: 1px solid black; border-collapse: collapse">
              <th style="border: 1px solid black; border-collapse: collapse; text-align: left">Duration</th>
              <td>' . $data['durations'] . '</td>
            </tr>

            <tr style="border: 1px solid black; border-collapse: collapse">
              <th style="border: 1px solid black; border-collapse: collapse; text-align: left">Price ($)</th>
              <td>' . $data['price_tag'] . '</td>
            </tr>

            <tr style="border: 1px solid black; border-collapse: collapse">
              <th style="border: 1px solid black; border-collapse: collapse; text-align: left">No. of Users</th>
              <td>' . $data['num_of_users'] . '</td>
            </tr>
        </table>

        <p style="margin-top: 20px;">Thank You</p>
        <h5>Tangerine365 Administration Group</h5>
      </div>
    ';

    $mailer->SendMail($receipents, $subject, $mailTemplate, $sender);
  }

  public function handleUserRequest()
  {
    if ($this->model->insertCourseRequest($_POST)) {
      \Tangerine365\lib\Audit\AuditLog::record('Marketplace Course Request', [
        'summary' => 'Course requested from the marketplace',
        'event_type' => 'marketplace.course_requested',
        'category' => 'course',
        'resource' => \Tangerine365\lib\Audit\AuditLog::resource('marketplace_course', $_POST['course_id'] ?? null, $_POST['course_name'] ?? null, ['label' => 'Marketplace Course']),
        'context' => ['Number Of Users' => (string) ($_POST['num_of_users'] ?? ''), 'Total' => (string) ($_POST['total'] ?? '')],
      ]);
      $this->sendMail($_POST);
    }
  }
}