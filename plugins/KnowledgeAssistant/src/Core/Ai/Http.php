<?php

namespace Plugin\KnowledgeAssistant\Core\Ai;

/**
 * The one place the new providers talk to the network: a JSON POST. Tests replace $transport, so no test ever makes a real call.
 */
final class Http
{
    /** @var callable|null fn(string $url, string[] $headers, string $body, int $connectTimeout, int $timeout, array $options): array{status:int, body:string|false, errno:int, error:string} */
    public static $transport = null;

    /** @var callable|null for tests, like $transport, for a streamed answer: fn(url, headers, body, connectTimeout, timeout, options, onChunk): array{status, errno, error, body, aborted} */
    public static $streamTransport = null;

    /**
     * Writes one line to the PHP error log when a call to an AI service did not connect, so an administrator can see WHY: "could not be reached" alone does not say whether
     * it was the name lookup, the connection, the certificate or the time. Only the host name, the HTTP status, the cURL number and the cURL message are written: never the
     * path or query of the address, a key, a header or any text of a conversation. Silent while a test has replaced the transport.
     */
    public static function logFailure(string $where, string $url, int $status, int $errno, string $error): void
    {
        if (self::$transport !== null || self::$streamTransport !== null) {
            return;
        }
        $host = (string)(parse_url($url, PHP_URL_HOST) ?: 'unknown');
        $error = (string)preg_replace('/([?&](?:key|api[-_]?key|token)=)[^&\s]+/i', '$1[hidden]', $error);
        $error = (string)preg_replace('/(sk-|Bearer\s+)[A-Za-z0-9_\-]{8,}/', '$1[hidden]', $error);
        error_log(sprintf('[KnowledgeAssistant] AI request did not connect (%s): host=%s http=%d curl_errno=%d curl_error=%s', $where, $host, $status, $errno, mb_substr(trim($error), 0, 200)));
    }

    /**
     * @param string[] $headers "Name: value" lines
     * @param array    $options  'resolve' => ["host:port:ip"] pins the call to an address already checked, 'allow_http' => true lets it use plain http
     *
     * @return array{status:int, body:string|false, errno:int, error:string}
     */
    public static function postJson(string $url, array $headers, array $payload, int $connectTimeout, int $timeout, array $options = []): array
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($body === false) {
            return ['status' => 0, 'body' => false, 'errno' => -2, 'error' => 'The request could not be encoded.'];
        }
        if (self::$transport !== null) {
            return (self::$transport)($url, $headers, $body, $connectTimeout, $timeout, $options);
        }
        if (!function_exists('curl_init')) {
            return ['status' => 0, 'body' => false, 'errno' => -1, 'error' => 'PHP cURL extension is unavailable.'];
        }
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => $connectTimeout, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => array_merge($headers, ['Content-Type: application/json']), CURLOPT_POSTFIELDS => $body,
            // the key goes in a header, and a redirect must never carry it to another host
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => !empty($options['allow_http']) ? CURLPROTO_HTTP | CURLPROTO_HTTPS : CURLPROTO_HTTPS,
        ]);
        if (!empty($options['resolve'])) {
            curl_setopt($curl, CURLOPT_RESOLVE, array_values($options['resolve']));
        }
        $response = curl_exec($curl);
        $result = ['status' => (int)curl_getinfo($curl, CURLINFO_HTTP_CODE), 'body' => $response, 'errno' => curl_errno($curl), 'error' => curl_error($curl)];
        curl_close($curl);

        return $result;
    }

    /**
     * A JSON POST whose answer is read as it arrives. $onChunk gets each piece of a successful answer (HTTP 2xx) and returns false to
     * stop; the body of any other answer is kept and returned, to be explained.
     *
     * @return array{status:int, errno:int, error:string, body:string, aborted:bool}
     */
    public static function postStream(string $url, array $headers, array $payload, int $connectTimeout, int $timeout, array $options, callable $onChunk): array
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($body === false) {
            return ['status' => 0, 'errno' => -2, 'error' => 'The request could not be encoded.', 'body' => '', 'aborted' => false];
        }
        if (self::$streamTransport !== null) {
            return (self::$streamTransport)($url, $headers, $body, $connectTimeout, $timeout, $options, $onChunk);
        }
        if (!function_exists('curl_init')) {
            return ['status' => 0, 'errno' => -1, 'error' => 'PHP cURL extension is unavailable.', 'body' => '', 'aborted' => false];
        }
        $errorBody = '';
        $aborted = false;
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => false, CURLOPT_CONNECTTIMEOUT => $connectTimeout, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => array_merge($headers, ['Content-Type: application/json', 'Accept: text/event-stream']), CURLOPT_POSTFIELDS => $body,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => !empty($options['allow_http']) ? CURLPROTO_HTTP | CURLPROTO_HTTPS : CURLPROTO_HTTPS,
            // a stream that goes quiet for a minute has stalled
            CURLOPT_LOW_SPEED_LIMIT => 1, CURLOPT_LOW_SPEED_TIME => 60,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $piece) use ($onChunk, &$errorBody, &$aborted): int {
                $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
                if ($status >= 200 && $status < 300) {
                    if ($onChunk($piece) === false) {
                        $aborted = true;

                        return 0; // tells curl to stop
                    }
                } elseif (strlen($errorBody) < 65536) {
                    $errorBody .= $piece;
                }

                return strlen($piece);
            },
        ]);
        if (!empty($options['resolve'])) {
            curl_setopt($curl, CURLOPT_RESOLVE, array_values($options['resolve']));
        }
        curl_exec($curl);
        $result = ['status' => (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'errno' => $aborted ? 0 : curl_errno($curl), 'error' => $aborted ? '' : curl_error($curl), 'body' => $errorBody, 'aborted' => $aborted];
        curl_close($curl);

        return $result;
    }
}
