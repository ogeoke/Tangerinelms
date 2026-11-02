<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2022 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

use FormaLms\lib\FormaUser;
use FormaLms\lib\Helpers\HelperTool;

defined('IN_FORMA') or exit('Direct access is forbidden');

class MarketplaceAlmsController extends AlmsController
{
  public const mod_name = 'marketplace';

  protected $model;
  protected $queryString;
  protected $requestObj;
  protected $json;

  public function init()
  {
    // the marketplace is for the super administrator (it is the only one who has the menu); a link typed by someone else leads nowhere
    if (FormaUser::getCurrentUser()->getUserLevelId() !== ADMIN_GROUP_GODADMIN) {
      http_response_code(403);
      exit('Access denied.');
    }
    require_once dirname(__DIR__, 4) . '/lib/autoload.php';
    Util::get_css(FormaLms\lib\Get::rel_path('base') . '/plugins/Marketplace/Features/appLms/admin/views/marketplace/marketplace.css?v=' . @filemtime(dirname(__DIR__) . '/views/marketplace/marketplace.css'), true, true);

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
    if (!is_null($response['error']) || !isset($response['result']->data)) {
      $this->render('error');
      return;
    }

    $params = [
      'categories' => $response['result']->data,
    ];

    $this->render('show', $params);
  }

  public function showSubCategories()
  {
    $response =  $this->model->getCategories();
    if (!is_null($response['error']) || !isset($response['result']->data) || !is_array($response['result']->data)) {
      $this->render('error');
      return;
    }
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
    Util::get_js(FormaLms\lib\Get::rel_path('base') . '/lib/js_utils.js', true, true);
    Util::get_js(FormaLms\lib\Get::rel_path('base') . '/plugins/Marketplace/Features/appLms/admin/views/marketplace/marketplace-courselist.js', true, true);

    $response =  $this->model->getCourseList($this->queryString['path']);
    if (!is_null($response['error']) || !isset($response['result']->data->CategoryName[0])) {
      $this->render('error');
      return;
    }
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
    if (!is_null($response['error']) || !isset($response['result']->data->CourseList)) {
      echo $this->json->encode(['startIndex' => 0, 'recordsReturned' => 0, 'sort' => '', 'dir' => 'asc', 'totalRecords' => 0, 'pageSize' => 25, 'records' => [], 'error' => true]);
      exit;
    }
    $result = is_null($response['result']->data->CourseList[0]->Course) ? $response['result']->data->CourseList[1]->Course : $response['result']->data->CourseList[0]->Course;

    $totalCourse = 0;

    $startIndex = FormaLms\lib\Get::req('startIndex', DOTY_INT, 0);
    $results = FormaLms\lib\Get::req('results', DOTY_INT, FormaLms\lib\Get::sett('visuItem', 25));
    $rowsPerPage = FormaLms\lib\Get::req('rowsPerPage', DOTY_INT, $results);
    $sort = FormaLms\lib\Get::req('sort', DOTY_STRING, '');
    $dir = FormaLms\lib\Get::req(
      'dir',
      DOTY_STRING,
      'asc'
    );
    $filter = FormaLms\lib\Get::req('filter', DOTY_STRING, '');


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
    $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();
    $curUser = $session->get('user');
    $userid = $curUser->getUserId();

    $response =  $this->model->getCourseDetails($this->queryString['courseID']);
    if (!is_null($response['error']) || !isset($response['result']->data)) {
      $this->render('error');
      return;
    }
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

  // ===================================================================================================
  // The free course library (client side: browse, add to this LMS, follow the requests)
  // ===================================================================================================

  private function isGodAdmin(): bool
  {
    return FormaUser::getCurrentUser()->getUserLevelId() === ADMIN_GROUP_GODADMIN;
  }

  private function userId(): int
  {
    return (int) FormaUser::getCurrentUser()->getIdSt();
  }

  private function flash(bool $ok, string $message): void
  {
    $_SESSION['marketplace_flash'] = ['ok' => $ok, 'message' => $message];
  }

  private function takeFlash(): ?array
  {
    $flash = $_SESSION['marketplace_flash'] ?? null;
    unset($_SESSION['marketplace_flash']);

    return is_array($flash) ? $flash : null;
  }

  /** The path of an uploaded file of the form, or null when there is none (or it did not arrive whole). */
  private function uploaded(string $field): ?string
  {
    $file = $_FILES[$field] ?? null;
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
      return null;
    }

    return (string) $file['tmp_name'];
  }

  /** Why an upload did not arrive, for the administrator. */
  private function uploadProblem(string $field): string
  {
    $error = $_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE;

    return in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'The file is bigger than this server accepts.' : 'No file was received.';
  }

  /** Free courses of the library: search, categories, one page of cards. */
  public function free()
  {
    $client = new \Plugin\Marketplace\Client\LibraryClient();
    $q = trim((string) FormaLms\lib\Get::req('q', DOTY_STRING, ''));
    $category = trim((string) FormaLms\lib\Get::req('category', DOTY_STRING, ''));
    $page = max(1, (int) FormaLms\lib\Get::req('page', DOTY_INT, 1));

    $params = [
      'configured' => $client->configured(),
      'q' => $q,
      'category' => $category,
      'page' => $page,
      'courses' => [],
      'total' => 0,
      'perPage' => 12,
      'categories' => [],
      'error' => null,
      'added' => [],
      'flash' => $this->takeFlash(),
    ];
    if ($params['configured']) {
      $list = $client->courses($q, $category, $page);
      if ($list['ok']) {
        $params['courses'] = $list['data']['courses'] ?? [];
        $params['total'] = (int) ($list['data']['total'] ?? 0);
        $params['perPage'] = (int) ($list['data']['per_page'] ?? 12);
        $cats = $client->categories();
        $params['categories'] = $cats['ok'] && is_array($cats['data']) ? $cats['data'] : [];
      } else {
        $params['error'] = $list['error'];
      }
      foreach ((new \Plugin\Marketplace\Client\OrderRepository())->all('free') as $order) {
        if (in_array($order['status'], \Plugin\Marketplace\Client\OrderRepository::OPEN, true)) {
          $params['added'][(int) $order['remote_id']] = $order['status'];
        }
      }
    }
    $this->render('free', $params);
  }

  /** One free course: what it is, and the button that puts it in this LMS. */
  public function freeCourse()
  {
    $id = (int) ($this->queryString['id'] ?? 0);
    $client = new \Plugin\Marketplace\Client\LibraryClient();
    $answer = $client->course($id);
    if (!$answer['ok']) {
      $this->flash(false, (string) $answer['error']);
      Util::jump_to('index.php?r=alms/marketplace/free');
    }
    $orders = new \Plugin\Marketplace\Client\OrderRepository();
    $this->render('free_course', [
      'course' => $answer['data'],
      'order' => $orders->openFor('free', (string) $id),
      'flash' => $this->takeFlash(),
    ]);
  }

  /** The picture of a free course, fetched with this site's key and passed on (the key never reaches the browser). */
  public function freeImage()
  {
    $answer = (new \Plugin\Marketplace\Client\LibraryClient())->image((int) ($this->queryString['id'] ?? 0));
    if (!$answer['ok']) {
      http_response_code(404);
      exit;
    }
    while (ob_get_level() > 0) {
      ob_end_clean();
    }
    header('Content-Type: ' . $answer['data']['type']);
    header('Content-Length: ' . strlen($answer['data']['bytes']));
    header('Cache-Control: private, max-age=3600');
    header('X-Content-Type-Options: nosniff');
    echo $answer['data']['bytes'];
    exit;
  }

  /** "Add to my LMS": the whole path, in one go (see Delivery). */
  public function freeAdd()
  {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      Util::jump_to('index.php?r=alms/marketplace/free');
    }
    @set_time_limit(0);
    $result = (new \Plugin\Marketplace\Client\Delivery())->addFree((int) ($this->requestObj['id'] ?? 0), $this->userId());
    $this->flash((bool) $result['ok'], (string) $result['message']);
    Util::jump_to('index.php?r=alms/marketplace/orders');
  }

  public function orderRetry()
  {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      Util::jump_to('index.php?r=alms/marketplace/orders');
    }
    @set_time_limit(0);
    $result = (new \Plugin\Marketplace\Client\Delivery())->retry((int) ($this->requestObj['id'] ?? 0), $this->userId());
    $this->flash((bool) $result['ok'], (string) $result['message']);
    Util::jump_to('index.php?r=alms/marketplace/orders');
  }

  public function orderCancel()
  {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $ok = (new \Plugin\Marketplace\Client\Delivery())->cancel((int) ($this->requestObj['id'] ?? 0));
      $this->flash($ok, $ok ? 'The request was cancelled.' : 'That request cannot be cancelled now.');
    }
    Util::jump_to('index.php?r=alms/marketplace/orders');
  }

  /** The package of a partner course, given by an administrator once it is paid and delivered. */
  public function orderPackage()
  {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      Util::jump_to('index.php?r=alms/marketplace/orders');
    }
    $zip = $this->uploaded('package');
    if ($zip === null) {
      $this->flash(false, $this->uploadProblem('package'));
    } else {
      @set_time_limit(0);
      $result = (new \Plugin\Marketplace\Client\Delivery())->attachPackage((int) ($this->requestObj['id'] ?? 0), $zip, $this->userId());
      $this->flash((bool) $result['ok'], (string) $result['message']);
    }
    Util::jump_to('index.php?r=alms/marketplace/orders');
  }

  /** What was asked for, and how far each request is. */
  public function orders()
  {
    $this->render('orders', [
      'orders' => (new \Plugin\Marketplace\Client\OrderRepository())->all(),
      'flash' => $this->takeFlash(),
    ]);
  }

  // ===================================================================================================
  // The free course library (Zercom side: publish the courses, register the client sites)
  // ===================================================================================================

  /** The publisher screens exist only on the site that publishes the library (setting marketplace_publisher = on). */
  private function needPublisher(): void
  {
    if (!\Plugin\Marketplace\Support\Settings::canPublish()) {
      $this->flash(false, 'This site does not publish the free course library.');
      Util::jump_to('index.php?r=alms/marketplace/orders');
    }
  }

  public function library()
  {
    $this->needPublisher();
    $repo = new \Plugin\Marketplace\Library\LibraryRepository();
    $this->render('library', [
      'courses' => $repo->courses(null, '', '', 0, 100),
      'counts' => $repo->downloadCounts(),
      'flash' => $this->takeFlash(),
    ]);
  }

  public function libraryForm()
  {
    $this->needPublisher();
    $id = (int) ($this->queryString['id'] ?? 0);
    $course = $id > 0 ? (new \Plugin\Marketplace\Library\LibraryRepository())->course($id) : null;
    if ($id > 0 && $course === null) {
      Util::jump_to('index.php?r=alms/marketplace/library');
    }
    $this->render('library_form', ['course' => $course, 'flash' => $this->takeFlash()]);
  }

  public function librarySave()
  {
    $this->needPublisher();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      Util::jump_to('index.php?r=alms/marketplace/library');
    }
    $meta = [];
    foreach (['title', 'summary', 'description', 'category', 'hours', 'language', 'terms'] as $field) {
      $meta[$field] = (string) ($this->requestObj[$field] ?? '');
    }
    $service = new \Plugin\Marketplace\Library\LibraryService();
    $id = (int) ($this->requestObj['id'] ?? 0);
    $image = $this->uploaded('image');
    $package = $this->uploaded('package');
    if ($id > 0) {
      $result = $service->updateMeta($id, $meta, $image);
      if (!isset($result['error']) && $package !== null) {
        $result = $service->replacePackage($id, $package);
      }
    } elseif ($package === null) {
      $result = ['error' => $this->uploadProblem('package')];
    } else {
      $result = $service->create($meta, $package, $image, $this->userId());
    }
    if (isset($result['error'])) {
      $this->flash(false, $result['error']);
      Util::jump_to('index.php?r=alms/marketplace/libraryForm' . ($id > 0 ? '&id=' . $id : ''));
    }
    $this->flash(true, $id > 0 ? 'The course was saved.' : 'The course was added as a draft. Publish it when it is ready.');
    Util::jump_to('index.php?r=alms/marketplace/library');
  }

  public function libraryStatus()
  {
    $this->needPublisher();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $ok = (new \Plugin\Marketplace\Library\LibraryService())->setStatus((int) ($this->requestObj['id'] ?? 0), (string) ($this->requestObj['status'] ?? ''));
      $this->flash($ok, $ok ? 'The status was changed.' : 'The status could not be changed.');
    }
    Util::jump_to('index.php?r=alms/marketplace/library');
  }

  public function sites()
  {
    $this->needPublisher();
    $newKey = $_SESSION['marketplace_new_key'] ?? null;
    unset($_SESSION['marketplace_new_key']);
    $this->render('sites', [
      'sites' => (new \Plugin\Marketplace\Library\LibraryRepository())->sites(),
      'newKey' => is_array($newKey) ? $newKey : null,
      'flash' => $this->takeFlash(),
    ]);
  }

  /** A client site is registered: its key is shown once, here, and only its hash is kept. */
  public function siteSave()
  {
    $this->needPublisher();
    $name = trim((string) ($this->requestObj['name'] ?? ''));
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $name === '' || mb_strlen($name, 'UTF-8') > 150) {
      $this->flash(false, 'Give the site a name (at most 150 characters).');
      Util::jump_to('index.php?r=alms/marketplace/sites');
    }
    $repo = new \Plugin\Marketplace\Library\LibraryRepository();
    $key = \Plugin\Marketplace\Library\SiteAuth::newKey();
    $id = $repo->insertSite($name, \Plugin\Marketplace\Library\SiteAuth::hash($key), $this->userId());
    if ($id <= 0) {
      $this->flash(false, 'The site could not be saved.');
    } else {
      $_SESSION['marketplace_new_key'] = ['id' => $id, 'name' => $name, 'key' => $key];
      \Plugin\Marketplace\Support\Audit::record('Marketplace Site Created', 'A client site was registered for the free course library', 'marketplace.site_created', 'marketplace_library_site', (string) $id);
    }
    Util::jump_to('index.php?r=alms/marketplace/sites');
  }

  public function siteStatus()
  {
    $this->needPublisher();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $id = (int) ($this->requestObj['id'] ?? 0);
      $status = ($this->requestObj['status'] ?? '') === 'active' ? 'active' : 'blocked';
      $repo = new \Plugin\Marketplace\Library\LibraryRepository();
      if ($repo->site($id) !== null && $repo->setSiteStatus($id, $status)) {
        \Plugin\Marketplace\Support\Audit::record('Marketplace Site Status', 'A client site was ' . ($status === 'active' ? 'allowed to read' : 'blocked from reading') . ' the free course library', 'marketplace.site_status', 'marketplace_library_site', (string) $id, ['Status' => $status]);
        $this->flash(true, $status === 'active' ? 'The site can read the library again.' : 'The site is blocked.');
      }
    }
    Util::jump_to('index.php?r=alms/marketplace/sites');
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
    $e = static function ($value): string {
      return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    };
    $mailer = \FormaLms\lib\Mailer\FormaMailer::getInstance();
    // who gets the invoice requests: the setting marketplace_request_email, else Zercom's address as before
    $recipient = trim((string) FormaLms\lib\Get::sett('marketplace_request_email', 'admin@zercomsystems.com'));
    $receipents = [filter_var($recipient, FILTER_VALIDATE_EMAIL) ? $recipient : 'admin@zercomsystems.com'];
    $subject = 'Content Marketplace Invoice Request';
    $sender = null;
    $corporate = (string) FormaLms\lib\Get::sett('page_title', '');

    $rows = [
      'Course ID' => $data['course_id'] ?? '',
      'Course Title' => $data['course_name'] ?? '',
      'Requested By' => $data['users_name'] ?? '',
      'Corporate Name' => $corporate,
      'Hours of Training' => $data['hours_training'] ?? '',
      'Duration' => $data['durations'] ?? '',
      'Price ($)' => $data['price_tag'] ?? '',
      'No. of Users' => $data['num_of_users'] ?? '',
    ];
    $table = '';
    foreach ($rows as $label => $value) {
      $table .= '<tr style="border: 1px solid black; border-collapse: collapse"><th style="border: 1px solid black; border-collapse: collapse; text-align: left">' . $e($label) . '</th><td>' . $e($value) . '</td></tr>';
    }
    $mailTemplate = '
      <div>
        <h3>Hello Admin</h3>
        <p>A request for the course <strong>' . $e($data['course_name'] ?? '') . '</strong> has been placed on the Tangerine365 <strong>Content Marketplace</strong> by user: <span>' . $e($data['users_name'] ?? '') . '</span>.</p>
        <table style="border: 1px solid black; border-collapse: collapse">' . $table . '</table>
        <p style="margin-top: 20px;">Thank You</p>
        <h5>Tangerine365 Administration Group</h5>
      </div>
    ';

    $mailer->SendMail($receipents, $subject, $mailTemplate, $sender);
  }

  public function handleUserRequest()
  {
    $post = $_POST;
    if ($this->model->insertCourseRequest($post)) {
      // the request is also followed as an order: the (hidden) course is made now, and goes live when it is paid and delivered
      try {
        $delivery = (new \Plugin\Marketplace\Client\Delivery())->requestPartner((string) ($post['course_id'] ?? ''), (string) ($post['course_name'] ?? ''), (int) ($post['num_of_users'] ?? 1), (float) ($post['total'] ?? 0), $this->userId());
        $this->flash((bool) $delivery['ok'], (string) $delivery['message']);
      } catch (\Throwable $e) {
        // the request itself was kept and sent; only the follow-up could not be started
      }
      \FormaLms\lib\Audit\AuditLog::record('Marketplace Course Request', [
        'summary' => 'Course requested from the marketplace',
        'event_type' => 'marketplace.course_requested',
        'category' => 'course',
        'resource' => \FormaLms\lib\Audit\AuditLog::resource('marketplace_course', $_POST['course_id'] ?? null, $_POST['course_name'] ?? null, ['label' => 'Marketplace Course']),
        'context' => ['Number Of Users' => (string) ($_POST['num_of_users'] ?? ''), 'Total' => (string) ($_POST['total'] ?? '')],
      ]);
      $this->sendMail($_POST);
    }
  }
}