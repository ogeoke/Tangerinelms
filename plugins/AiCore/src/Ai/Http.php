<?php

namespace Plugin\AiCore\Ai;

/**
 * The one place the new providers talk to the network: a JSON POST. Tests replace $transport, so no test ever makes a real call.
 */
final class Http
{
    /** @var callable|null fn(string $url, string[] $headers, string $body, int $connectTimeout, int $timeout): array{status:int, body:string|false, errno:int, error:string} */
    public static $transport = null;

    /**
     * @param string[] $headers "Name: value" lines
     *
     * @return array{status:int, body:string|false, errno:int, error:string}
     */
    public static function postJson(string $url, array $headers, array $payload, int $connectTimeout, int $timeout): array
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($body === false) {
            return ['status' => 0, 'body' => false, 'errno' => -2, 'error' => 'The request could not be encoded.'];
        }
        if (self::$transport !== null) {
            return (self::$transport)($url, $headers, $body, $connectTimeout, $timeout);
        }
        if (!function_exists('curl_init')) {
            return ['status' => 0, 'body' => false, 'errno' => -1, 'error' => 'PHP cURL extension is unavailable.'];
        }
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => $connectTimeout, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => array_merge($headers, ['Content-Type: application/json']), CURLOPT_POSTFIELDS => $body,
            // the key goes in a header, and a redirect must never carry it to another host
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        $response = curl_exec($curl);
        $result = ['status' => (int)curl_getinfo($curl, CURLINFO_HTTP_CODE), 'body' => $response, 'errno' => curl_errno($curl), 'error' => curl_error($curl)];
        curl_close($curl);

        return $result;
    }
}
