<?php

namespace Plugin\Marketplace\Support;

/**
 * One HTTP GET with a time limit, so a provider that does not answer can never hang a page. Returns ['status' => int, 'body' => string, 'error' => ?string];
 * a package is written to a file as it arrives (and refused when it is bigger than $maxBytes), never held in memory.
 */
final class Http
{
    /** @var callable|null fn(string $url, array $headers, ?string $saveTo): array, for tests; replaces the network */
    public static $transport = null;

    public static function get(string $url, array $headers = [], int $timeout = 15, ?string $saveTo = null, int $maxBytes = 0, bool $verify = true): array
    {
        if (self::$transport !== null) {
            return (self::$transport)($url, $headers, $saveTo);
        }
        if (!function_exists('curl_init')) {
            return ['status' => 0, 'body' => '', 'error' => 'The server cannot make web requests (curl is missing).'];
        }
        $ch = curl_init($url);
        $out = null;
        $written = 0;
        $tooBig = false;
        if ($saveTo !== null) {
            $out = @fopen($saveTo, 'wb');
            if ($out === false) {
                return ['status' => 0, 'body' => '', 'error' => 'The package could not be saved.'];
            }
        }
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => $verify,
            CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        ]);
        if ($out !== null) {
            curl_setopt($ch, CURLOPT_WRITEFUNCTION, static function ($c, $data) use ($out, &$written, $maxBytes, &$tooBig) {
                $written += strlen($data);
                if ($maxBytes > 0 && $written > $maxBytes) {
                    $tooBig = true;

                    return 0;   // stop the transfer
                }

                return fwrite($out, $data);
            });
        } else {
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        }
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = $tooBig ? 'The package is bigger than this site accepts.' : (curl_errno($ch) ? 'The library could not be reached (' . curl_error($ch) . ').' : null);
        curl_close($ch);
        if ($out !== null) {
            fclose($out);
            if ($error !== null || $status !== 200) {
                @unlink($saveTo);
            }
        }

        return ['status' => $status, 'body' => $out === null && is_string($body) ? $body : '', 'error' => $error];
    }
}
