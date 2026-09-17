<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

defined('IN_FORMA') or exit('Direct access is forbidden.');

/**
 * The real (production) GraphHttpTransport — cURL, same approach
 * ZoomProvider's own HTTP helper already uses. This is the only place that
 * actually talks to the network; MicrosoftGraphClient uses this by default
 * and a test never needs to touch it.
 */
final class CurlGraphHttpTransport implements GraphHttpTransport
{
    public function send(string $method, string $url, array $headers, ?string $body, int $timeoutSeconds): ?array
    {
        $ch = curl_init();
        $responseHeaders = [];

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeoutSeconds);
        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($curlHandle, $headerLine) use (&$responseHeaders) {
            $len = strlen($headerLine);
            $parts = explode(':', $headerLine, 2);
            if (count($parts) === 2) {
                $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
            }

            return $len;
        });

        $resp = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($resp === false && $httpCode === 0) {
            return null;
        }

        return [
            'body' => $resp === false ? null : $resp,
            'code' => $httpCode,
            'headers' => $responseHeaders,
        ];
    }
}
