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
    $config = getMarketPlaceConfig();

    $this->endpoint = $config['endpoint'] ?? '';
    $this->siteID   = $config['siteID'] ?? '';
    $this->siteKey  = $config['siteKey'] ?? '';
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
        'timeout' => 15,
      )
    );

    $context  = stream_context_create($opts);
    $result = @file_get_contents($auth_url, false, $context);
    $get_data = $result === false ? null : json_decode($result, true);
    $_SESSION["marketplace_token"] = is_array($get_data) ? ($get_data["token"] ?? null) : null;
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
          'timeout' => 15,
        )
      );

      $context  = stream_context_create($opts);
      $url = $this->endpoint . "/catalogue/categories";
      $result = @file_get_contents($url, false, $context);
      if ($result === false) {
        throw new Exception('The partner catalogue did not answer.');
      }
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
          'timeout' => 15,
        )
      );

      $context  = stream_context_create($opts);
      $url = $this->endpoint . "/catalogue/category/" . $path;

      $result = @file_get_contents($url, false, $context);
      if ($result === false) {
        throw new Exception('The partner catalogue did not answer.');
      }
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
          'timeout' => 15,
        )
      );

      $context  = stream_context_create($opts);
      $url = $this->endpoint . "/catalogue/course/" . $courseID;
      $result = @file_get_contents($url, false, $context);
      if ($result === false) {
        throw new Exception('The partner catalogue did not answer.');
      }
      $response['result'] = json_decode($result);
    } catch (Exception $e) {
      $response['error'] = true;
    }
    return $response;
  }

  public function insertCourseRequest($data)
  {
    try {
      $q = static function ($value): string {
        return "'" . sql_escape_string((string) $value) . "'";
      };
      $query = 'INSERT INTO learning_course_request (course_name, hours_training, durations, price_tag, num_of_users, total, course_id, users_name, request_status) VALUES ('
        . $q(mb_substr((string) ($data['course_name'] ?? ''), 0, 255, 'UTF-8')) . ', ' . $q(mb_substr((string) ($data['hours_training'] ?? ''), 0, 25, 'UTF-8')) . ', '
        . $q(mb_substr((string) ($data['durations'] ?? ''), 0, 255, 'UTF-8')) . ', ' . (int) ($data['price_tag'] ?? 0) . ', ' . max(1, (int) ($data['num_of_users'] ?? 1)) . ', '
        . (int) ($data['total'] ?? 0) . ', ' . $q(mb_substr((string) ($data['course_id'] ?? ''), 0, 255, 'UTF-8')) . ', ' . $q(mb_substr((string) ($data['users_name'] ?? ''), 0, 250, 'UTF-8')) . ', 0)';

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
