<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');

/**
 * ApplicationLogger
 *
 * Writes NDJSON structured logs to filesystem under files/logs/{errors,requests}
 * - daily files: YYYY-MM-DD.log
 * - provides helpers to clear logs (used by admin UI)
 */
class ApplicationLogger
{
    private const BASE_DIR = _base_ . '/files/logs';

    private static function ensureDir(string $path): void
    {
        if (!is_dir($path)) {
            @mkdir($path, 0777, true);
            @chmod($path, 0777);
        }
    }

    private static function write(string $subdir, array $record): bool
    {
        try {
            $dir = self::BASE_DIR . '/' . $subdir;
            self::ensureDir($dir);
            $filename = $dir . '/' . date('Y-m-d') . '.log';
            $jsonLine = json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            // If the file already exists and is not empty, prepend a blank line to
            // separate the new entry from the previous one. This makes logs
            // easier to read while keeping each record on its own line.
            if (file_exists($filename) && filesize($filename) > 0) {
                $line = PHP_EOL . $jsonLine . PHP_EOL;
            } else {
                $line = $jsonLine . PHP_EOL;
            }

            return (bool) @file_put_contents($filename, $line, FILE_APPEND | LOCK_EX);
        } catch (\Throwable $_) {
            return false;
        }
    }

    /**
     * Keep request headers small and privacy-safe in logs.
     */
    private static function filterHeaders(array $headers): array
    {
        $allowed = [
            'host',
            'user-agent',
            'accept',
            'accept-language',
            'content-type',
            'content-length',
            'x-request-id',
            'referer',
            'origin',
        ];

        $filtered = [];

        foreach ($headers as $name => $value) {
            if (!is_string($name)) {
                continue;
            }

            $normalizedName = strtolower(trim($name));
            if (strpos($normalizedName, 'http_') === 0) {
                $normalizedName = substr($normalizedName, 5);
            }
            $normalizedName = str_replace('_', '-', $normalizedName);

            if (!in_array($normalizedName, $allowed, true)) {
                continue;
            }

            $normalizedValue = is_array($value) ? implode(', ', $value) : (string) $value;
            $normalizedValue = trim($normalizedValue);

            if (strlen($normalizedValue) > 200) {
                $normalizedValue = substr($normalizedValue, 0, 200) . '...';
            }

            $filtered[$normalizedName] = $normalizedValue;
        }

        return $filtered;
    }

    public static function logRequest(array $data): bool
    {
        $headers = $data['headers'] ?? (function_exists('getallheaders') ? getallheaders() : []);

        $record = [
            'timestamp' => date('c'),
            'type' => 'request',
            'method' => $data['method'] ?? ($_SERVER['REQUEST_METHOD'] ?? 'UNKNOWN'),
            'uri' => $data['uri'] ?? ($_SERVER['REQUEST_URI'] ?? ''),
            'path' => $data['path'] ?? ($data['uri'] ?? ($_SERVER['REQUEST_URI'] ?? '')),
            'query' => $data['query'] ?? ($_GET ?? []),
            'ip' => $data['ip'] ?? ($_SERVER['REMOTE_ADDR'] ?? ''),
            'user_id' => $data['user_id'] ?? null,
            'tenant' => $data['tenant'] ?? null,
            'headers' => self::filterHeaders(is_array($headers) ? $headers : []),
            'content_type' => $data['content_type'] ?? ($_SERVER['CONTENT_TYPE'] ?? ''),
            'content_length' => $data['content_length'] ?? ($_SERVER['CONTENT_LENGTH'] ?? 0),
        ];

        return self::write('requests', $record);
    }

    public static function logError(string $message, array $context = []): bool
    {
        $record = [
            'timestamp' => date('c'),
            'type' => 'error',
            'message' => $message,
            'context' => $context,
            'file' => $context['file'] ?? (isset($context['exception']) && $context['exception'] instanceof \Throwable ? $context['exception']->getFile() : null),
            'line' => $context['line'] ?? (isset($context['exception']) && $context['exception'] instanceof \Throwable ? $context['exception']->getLine() : null),
        ];

        if (isset($context['exception']) && $context['exception'] instanceof \Throwable) {
            $record['exception'] = [
                'message' => $context['exception']->getMessage(),
                'trace' => $context['exception']->getTraceAsString(),
            ];
        }

        return self::write('errors', $record);
    }

    /**
     * Clear filesystem logs.
     * $type: 'errors', 'requests' or 'all'
     */
    public static function clearLogs(string $type = 'all'): bool
    {
        try {
            if ($type === 'all' || $type === 'errors') {
                $errDir = self::BASE_DIR . '/errors';
                if (is_dir($errDir)) {
                    $files = glob($errDir . '/*.log');
                    foreach ($files as $f) {
                        @unlink($f);
                    }
                }
            }
            if ($type === 'all' || $type === 'requests') {
                $reqDir = self::BASE_DIR . '/requests';
                if (is_dir($reqDir)) {
                    $files = glob($reqDir . '/*.log');
                    foreach ($files as $f) {
                        @unlink($f);
                    }
                }
            }
            return true;
        } catch (\Throwable $_) {
            return false;
        }
    }
}

// helper alias for backward compatibility
if (!function_exists('ApplicationLog')) {
    function ApplicationLog(): ApplicationLogger
    {
        return new ApplicationLogger();
    }
}

