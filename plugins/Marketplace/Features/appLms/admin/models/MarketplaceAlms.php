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

defined('IN_FORMA') or exit('Direct access is forbidden.');

class MarketplaceAlms extends Model
{
  protected $token;
  private $endpoint;
  private $siteID;
  private $siteKey;
  private $db;


  public function __construct()
  {
    parent::__construct();
    $this->endpoint = "https://rest.course-source.net";
    $this->siteID = "zercom";
    $this->siteKey = "83cd5fefb8e71f0edd8f7fa86589";
    $this->db = \FormaLms\db\DbConn::getInstance();
  }

  private function generateToken()
  {
    $auth_url = $this->endpoint . "/auth";
    $payload = array(
      "SiteID" => $this->siteID,
      "SiteKey" => $this->siteKey
    );

    $payload = json_encode($payload);
    $opts = array(
      'http' =>
      array(
        'method'  => 'POST',
        'header'  => "Content-Type: application/json\r\n",
        'content' => $payload,
      )
    );

    $context  = stream_context_create($opts);
    $result = file_get_contents($auth_url, false, $context);
    $get_data = json_decode($result, true);
    $_SESSION["marketplace_token"] = $get_data["token"];
    $_SESSION["marketplace_start"] = time();
  }

  private function tokenCheck()
  {
    if (!isset($_SESSION["marketplace_token"]) || $_SESSION["marketplace_token"] === null) {
      $this->generateToken();
    }

    if (isset($_SESSION["marketplace_start"]) && ((time() - $_SESSION["marketplace_start"]) > (8 * 60))) {
      $this->generateToken();
    }
  }

  public function getCategories()
  {
    $response = ['result' => null, 'error' => null];

    try {
      $this->tokenCheck();

      $opts = array(
        'http' =>
        array(
          'method'  => 'GET',
          'header'  => "Content-Type: application/json\r\n" .
            "Authorization: Bearer " . $_SESSION['marketplace_token'] . "\r\n",
        )
      );

      $context  = stream_context_create($opts);
      $url = $this->endpoint . "/catalogue/categories";
      $result = file_get_contents($url, false, $context);
      $response['result'] = json_decode($result);
    } catch (Exception $e) {
      $response['error'] = true;
    }
    return $response;
  }

  public function getCourseList($path)
  {
    $response = ['result' => null, 'error' => null];

    try {
      $this->tokenCheck();

      $opts = array(
        'http' =>
        array(
          'method'  => 'GET',
          'header'  => "Content-Type: application/json\r\n" .
            "Authorization: Bearer " . $_SESSION['marketplace_token'] . "\r\n",
        )
      );

      $context  = stream_context_create($opts);
      $url = $this->endpoint . "/catalogue/category/" . $path;

      $result = file_get_contents($url, false, $context);
      $response['result'] = json_decode($result);
    } catch (Exception $e) {
      $response['error'] = true;
    }

    return $response;
  }

  public function getCourseDetails($courseID)
  {
    $response = ['result' => null, 'error' => null];

    try {
      $this->tokenCheck();

      $opts = array(
        'http' =>
        array(
          'method'  => 'GET',
          'header'  => "Content-Type: application/json\r\n" .
            "Authorization: Bearer " . $_SESSION['marketplace_token'] . "\r\n",
        )
      );

      $context  = stream_context_create($opts);
      $url = $this->endpoint . "/catalogue/course/" . $courseID;
      $result = file_get_contents($url, false, $context);
      $response['result'] = json_decode($result);
    } catch (Exception $e) {
      $response['error'] = true;
    }
    return $response;
  }

  public function insertCourseRequest($data)
  {
    try {
      $query = "INSERT INTO learning_course_request (course_name, hours_training, durations, price_tag, num_of_users, total, course_id, users_name, request_status) VALUES ('" . $data['course_name'] . "', '" . $data['hours_training'] . "', '" . $data['durations'] . "', " . $data['price_tag'] . ", " . $data['num_of_users'] . ", " . $data['total'] . ", '" . $data['course_id'] . "', '" . $data['users_name'] . "', 0)";
      return $this->db->query($query);
    } catch (\Throwable $e) {
      return false;
    }
  }

  public function getAllCourseRequests()
  {
    $c_query = "SELECT * FROM learning_course_request WHERE request_status = 1";
    $p_query = "SELECT * FROM learning_course_request WHERE request_status !=1";
    $c_requests = $this->db->query($c_query);
    $p_requests = $this->db->query($p_query);

    $result = [
      "completed" => [],
      "pending" => []
    ];
    if ($c_requests && $this->db->num_rows($c_requests) > 0) {
      while ($row = $this->db->fetch_assoc($c_requests)) {
        $result["completed"][] = $row;
      }
    }
    if ($p_requests && $this->db->num_rows($p_requests) > 0) {
      while ($row = $this->db->fetch_assoc($p_requests)) {
        $result["pending"][] = $row;
      }
    }
    return $result;
  }


  // public function totalRequest($courseID)
  // {
  //   $data = eF_countTableData("user_course_request", "course_id", "course_id=$courseID");
  //   return $data[0]['count'];
  // }

  // public function addCourse($data)
  // { {
  //     $data = array_merge($data, array('timezone' => '(GMT+1:00) West Central Africa'));

  //     $start_datetime  = $data['start_datetime'];

  //     $createCourseArray = array();
  //     if (!empty($data['alternative_host_ids'])) {
  //       if (count($data['alternative_host_ids']) > 1) {


  //         $alternative_host_ids = implode(",", $data['alternative_host_ids']);
  //       } else {
  //         $alternative_host_ids = $data['alternative_host_ids'][0];
  //       }
  //     }

  //     $createCourseArray['topic']      = $data['host_message'];
  //     //$createCourseArray['lesson']      =$lesson;
  //     //var_dump( $data['timezone']);exit();
  //     $createCourseArray['agenda']     = !empty($data['agenda']) ? $data['agenda'] : "";
  //     $createCourseArray['type']       = !empty($data['type']) ? $data['type'] : 2; //Scheduled
  //     $createCourseArray['start_time'] = $data['start_datetime'];
  //     $createCourseArray['timezone']   = $data['timezone'];
  //     $createCourseArray['password']   = !empty($data['password']) ? $data['password'] : "";
  //     $createCourseArray['duration']   = !empty($data['duration']) ? $data['duration'] : 60;
  //     $createCourseArray['settings']   = array(

  //       'lesson'            => !empty($data['lesson']) ? true : false,
  //       'join_before_host'  => !empty($data['join_before_host']) ? true : false,
  //       'host_video'        => !empty($data['option_host_video']) ? true : false,
  //       'participant_video' => !empty($data['option_participants_video']) ? true : false,
  //       'mute_upon_entry'   => !empty($data['option_mute_participants']) ? true : false,
  //       'enforce_login'     => !empty($data['option_enforce_login']) ? true : false,
  //       'auto_recording'    => !empty($data['option_auto_recording']) ? $data['option_auto_recording'] : "none",
  //       'alternative_hosts' => isset($alternative_host_ids) ? $alternative_host_ids : ""
  //     );

  //     $merge_moreData = array_merge($createCourseArray, $data);
  //     $instance = new VIRTUALCLASSROOM;
  //     return $instance->sendRequest($merge_moreData);
  //   }
  // }

  // public function getAllRequest()
  // {
  //   $result = eF_getTableData("course_request", "*");
  //   return $result;
  // }

  // public function getSingleRequest($val)
  // {
  //   $result = eF_getTableData("course_request", "*", "id=$val");
  //   return $result;
  // }

  // public function getAllUsersRequest()
  // {
  //   $result = eF_getTableData("user_course_request", "*", "", "", "course_id");
  //   $data = [];
  //   for ($i = 0; $i < count($result); $i++) {
  //     $result[$i]['total_requests'] = self::totalRequest($result[$i]['course_id']);
  //   }
  //   return $result;
  // }
}
