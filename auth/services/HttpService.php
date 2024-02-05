<?php

declare(strict_types=1);

namespace Auth\Service;


error_reporting(E_ALL);
ini_set('display_errors', 1);

defined('IN_FORMA') or exit('Direct access is forbidden.');

/**
 * @author Semeton Balogun <email: semeton@zercomsystems.com>
 */

class HttpService
{
  /**
   * Example usage
   * $url = '{{$baseurl}}/api/user/checkUsername';
   * $data = array('userid' => 'admin');
   * $responseGet = HttpService::post($url, $data);
   * var_dump($responseGet);
   */
  public static function get(string $url): array
  {
    return self::makeRequest($url, 'GET');
  }

  /**
   * Example usage
   * $url = '{{$baseurl}}/api/user/checkUsername';
   * $data = array('userid' => 'admin');
   * $responseGet = HttpService::post($url, $data);
   * var_dump($responseGet);
   */
  public static function post(string $url, array $data): array
  {
    return self::makeRequest($url, 'POST', $data);
  }

  private static function makeRequest(string $url, string $method, array $data = []): array
  {
    $result = [];
    $options = array(
      'http' => array(
        'header' => "Content-type: application/x-www-form-urlencoded\r\n"
          . "Accept: application/json\r\n",
        'method' => $method,
        'content' => ($data !== null) ? http_build_query($data) : null,
      ),
    );

    $context = stream_context_create($options);
    $response = file_get_contents($url, false, $context);

    if ($response !== false) {
        $result = json_decode($response, true);
        // Check if $result is null and return an empty array instead
        return ($result !== null) ? $result : [];
    } else {
        return [];
    }

    return $result;
  }
}
