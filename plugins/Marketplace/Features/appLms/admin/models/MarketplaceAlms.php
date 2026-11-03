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

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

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
    $config = getMarketPlaceConfig();

    $this->endpoint = $config['endpoint'] ?? '';
    $this->siteID   = $config['siteID'] ?? '';
    $this->siteKey  = $config['siteKey'] ?? '';
    $this->db = \Tangerine365\db\DbConn::getInstance();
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
      return sql_query($query);
    } catch (\Throwable $e) {
      return false;
    }
  }

  public function getAllCourseRequests()
  {
    $query = "SELECT * FROM learning_course_request";
    $request = sql_query($query);

    $result = [
      "completed" => [],
      "pending" => []
    ];

    if ($request && $this->db->num_rows($request) > 0) {
      while ($row = $this->db->fetch_assoc($request)) {
        if ($row['request_status'] == 1) {
          $result["completed"][] = $row;
        } else {
          $result["pending"][] = $row;
        }
      }
    }
    return $result;
  }
}
