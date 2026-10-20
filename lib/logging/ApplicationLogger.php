<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');

/**
 * ApplicationLogger
 *
 * Writes NDJSON structured logs to filesystem under files/logs/{errors,requests}
 * - daily files: YYYY-MM-DD.log
 * - rotation, compression, retention and periodic cleanup to avoid unbounded growth
 */
class ApplicationLogger
{
    private const BASE_DIR = _base_ . '/files/logs';
    private const RETENTION_DAYS_ENV = 'LOG_RETENTION_DAYS';
    private const DEFAULT_RETENTION_DAYS = 14;

    // Rotation / retention configuration (tune as needed)
    private const MAX_FILE_BYTES = 20 * 1024 * 1024; // 20 MB per daily file before rotate
    private const MAX_DIR_BYTES = 200 * 1024 * 1024; // 200 MB total per subdir
    private const COMPRESS_ROTATED = true;            // gzip rotated files

    // Run cleanup at most once every CLEANUP_INTERVAL_SECONDS per subdir
    private const CLEANUP_INTERVAL_SECONDS = 86400; // 24 hours

    private static function ensureDir(string $path): void
    {
        if (!is_dir($path)) {
            @mkdir($path, 0777, true);
            @chmod($path, 0777);
        }
    }

    private static function retentionDays(): int
    {
        $value = \EnvUtil::getEnv(self::RETENTION_DAYS_ENV);
        if (is_numeric($value)) {
            $days = (int) $value;
            if ($days > 0) {
                return $days;
            }
        }

        return self::DEFAULT_RETENTION_DAYS;
    }

    /**
     * Rotate a file if it is larger than MAX_FILE_BYTES. Renames the file to
     * include a timestamp, and optionally compresses it.
     */
    private static function rotateIfNeeded(string $filename): void
    {
        if (!file_exists($filename)) {
            return;
        }
        clearstatcache(true, $filename);
        $size = @filesize($filename);
        if ($size === false || $size < self::MAX_FILE_BYTES) {
            return;
        }

        $rotated = $filename . '.' . date('Ymd-His') . '.log';
        @rename($filename, $rotated);

        if (self::COMPRESS_ROTATED) {
            self::compressFile($rotated);
        }
    }

    private static function compressFile(string $filePath): void
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return;
        }
        $gzPath = $filePath . '.gz';

        $in = @fopen($filePath, 'rb');
        if ($in === false) {
            return;
        }
        $out = @gzopen($gzPath, 'wb9');
        if ($out === false) {
            @fclose($in);
            return;
        }

        while (!feof($in)) {
            $data = fread($in, 1024 * 512);
            if ($data === false) {
                break;
            }
            gzwrite($out, $data);
        }
        gzclose($out);
        fclose($in);

        // If compression succeeded, remove the original
        if (file_exists($gzPath) && filesize($gzPath) > 0) {
            @unlink($filePath);
        }
    }

    /**
     * Cleanup old/oversized logs in a directory.
     * - Remove files older than the configured retention window.
     * - If total dir size exceeds MAX_DIR_BYTES, delete oldest files until under threshold.
     */
    private static function cleanupDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $now = time();
        $files = glob($dir . '/*.{log,log.gz,log.*,gz}', GLOB_BRACE);
        if ($files === false) {
            return;
        }

        // Remove files older than retention
        $cutoff = $now - (self::retentionDays() * 86400);
        foreach ($files as $f) {
            if (!is_file($f)) {
                continue;
            }
            $mtime = @filemtime($f);
            if ($mtime === false) {
                continue;
            }
            if ($mtime < $cutoff) {
                @unlink($f);
            }
        }

        // Rebuild file list and sizes
        $files = glob($dir . '/*.{log,log.gz,log.*,gz}', GLOB_BRACE);
        if ($files === false) {
            return;
        }

        $fileInfos = [];
        $total = 0;
        foreach ($files as $f) {
            if (!is_file($f)) {
                continue;
            }
            $sz = @filesize($f);
            if ($sz === false) {
                $sz = 0;
            }
            $mtime = @filemtime($f) ?: 0;
            $fileInfos[] = ['path' => $f, 'size' => $sz, 'mtime' => $mtime];
            $total += $sz;
        }

        if ($total <= self::MAX_DIR_BYTES) {
            return;
        }

        usort($fileInfos, function ($a, $b) {
            return $a['mtime'] <=> $b['mtime'];
        });

        // Delete oldest files until under threshold
        foreach ($fileInfos as $info) {
            if ($total <= self::MAX_DIR_BYTES) {
                break;
            }
            @unlink($info['path']);
            $total -= $info['size'];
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

        $query = $data['query'] ?? ($_GET ?? []);
        $path = $data['path'] ?? ($data['uri'] ?? ($_SERVER['REQUEST_URI'] ?? ''));

        $ignoredQueries = [
            'adm/homepage/check_inactivity',
        ];

        $ignoredPaths = [
            // '/some/path/to/ignore',
        ];

        // Ignore specific Forma routes
        if (
            isset($query['r']) &&
            in_array($query['r'], $ignoredQueries, true)
        ) {
            return true;
        }

        // Ignore specific paths
        foreach ($ignoredPaths as $ignoredPath) {
            if (strpos($path, $ignoredPath) !== false) {
                return true;
            }
        }

        $record = [
            'timestamp' => date('c'),
            'type' => 'request',
            'method' => $data['method'] ?? ($_SERVER['REQUEST_METHOD'] ?? 'UNKNOWN'),
            'uri' => $data['uri'] ?? ($_SERVER['REQUEST_URI'] ?? ''),
            'path' => $path,
            'query' => $query,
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
     * Diagnostic (non-error) entry, stored next to errors so one viewer shows the whole story.
     */
    public static function logInfo(string $message, array $context = []): bool
    {
        return self::write('errors', [
            'timestamp' => date('c'),
            'type' => 'info',
            'message' => $message,
            'context' => $context,
        ]);
    }

    /**
     * Newest-first entries of one daily log, for the log viewer.
     * Reads only the last MAX_READ_BYTES of the file; $filter is a case-insensitive substring of the raw entry.
     */
    public static function readLogs(string $subdir, string $date, string $filter = '', int $limit = 200): array
    {
        if (!in_array($subdir, ['errors', 'requests'], true) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return [];
        }

        $file = self::BASE_DIR . '/' . $subdir . '/' . $date . '.log';
        if (!is_file($file)) {
            return [];
        }

        $max = 4 * 1024 * 1024;
        $size = (int) filesize($file);
        $fh = @fopen($file, 'rb');
        if ($fh === false) {
            return [];
        }
        if ($size > $max) {
            fseek($fh, $size - $max);
        }
        $raw = (string) stream_get_contents($fh);
        fclose($fh);

        $entries = [];
        foreach (array_reverse(preg_split('/\n\n+/', trim($raw))) as $chunk) {
            if ($chunk === '' || ($filter !== '' && stripos($chunk, $filter) === false)) {
                continue;
            }
            $entries[] = json_decode($chunk, true) ?: ['raw' => $chunk];
            if (count($entries) >= $limit) {
                break;
            }
        }

        return $entries;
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
                    $files = glob($errDir . '/*');
                    foreach ($files as $f) {
                        @unlink($f);
                    }
                }
            }
            if ($type === 'all' || $type === 'requests') {
                $reqDir = self::BASE_DIR . '/requests';
                if (is_dir($reqDir)) {
                    $files = glob($reqDir . '/*');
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

    /**
     * Perform write with rotation + occasional cleanup.
     */
    private static function write(string $subdir, array $record): bool
    {
        try {
            $dir = self::BASE_DIR . '/' . $subdir;
            self::ensureDir($dir);
            $filename = $dir . '/' . date('Y-m-d') . '.log';

            // rotate before writing if file is already too large
            self::rotateIfNeeded($filename);

            $jsonLine = json_encode(
                $record,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );
            $line = $jsonLine . PHP_EOL . PHP_EOL;

            $ok = (bool) @file_put_contents($filename, $line, FILE_APPEND | LOCK_EX);

            // Run cleanup only occasionally: no more than once every CLEANUP_INTERVAL_SECONDS
            $marker = $dir . '/.last_cleanup';
            $doCleanup = true;
            if (file_exists($marker)) {
                $last = @file_get_contents($marker);
                if ($last !== false && is_numeric($last) && (time() - (int)$last) < self::CLEANUP_INTERVAL_SECONDS) {
                    $doCleanup = false;
                }
            }
            if ($doCleanup) {
                @file_put_contents($marker, (string)time(), LOCK_EX);
                self::cleanupDir($dir);
            }

            return $ok;
        } catch (\Throwable $_) {
            return false;
        }
    }
}
