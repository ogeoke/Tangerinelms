<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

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
            \Tangerine365\lib\Helpers\SafeFile::delete($filePath);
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
                \Tangerine365\lib\Helpers\SafeFile::delete($f);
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
            \Tangerine365\lib\Helpers\SafeFile::delete($info['path']);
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

        // Ignore specific Tangerine365 routes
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

    private const MAX_READ_BYTES = 4 * 1024 * 1024; // tail read per file
    private const MAX_RANGE_DAYS = 31;
    private const EXPORT_MAX_ENTRIES = 5000;
    private const EXPORT_MAX_BYTES = 25 * 1024 * 1024;
    private const MAX_STRING_CHARS = 20000;
    private const SENSITIVE_KEY = '/pass(word|wd)?|secret|token|authorization|cookie|api[_-]?key|signature|credential/i';

    /**
     * Daily file plus its rotated siblings (plain or gzip), newest first.
     */
    private static function dayFiles(string $subdir, string $date): array
    {
        $base = self::BASE_DIR . '/' . $subdir . '/' . $date . '.log';
        $files = [];
        if (is_file($base)) {
            $files[] = $base;
        }
        $rotated = glob($base . '.*') ?: [];
        rsort($rotated);

        return array_merge($files, array_filter($rotated, 'is_file'));
    }

    /**
     * Last MAX_READ_BYTES of a log file, streamed so a large file is never fully loaded. Handles .gz.
     */
    private static function tailFile(string $path): string
    {
        $gz = substr($path, -3) === '.gz';
        $fh = $gz ? @gzopen($path, 'rb') : @fopen($path, 'rb');
        if ($fh === false) {
            return '';
        }

        if (!$gz) {
            $size = (int) filesize($path);
            if ($size > self::MAX_READ_BYTES) {
                fseek($fh, $size - self::MAX_READ_BYTES);
            }
            $raw = (string) stream_get_contents($fh);
            fclose($fh);

            return $raw;
        }

        $raw = '';
        while (!gzeof($fh)) {
            $raw .= (string) gzread($fh, 262144);
            if (strlen($raw) > 2 * self::MAX_READ_BYTES) {
                $raw = substr($raw, -self::MAX_READ_BYTES);
            }
        }
        gzclose($fh);

        return substr($raw, -self::MAX_READ_BYTES);
    }

    /**
     * Mask secrets and bound string sizes before an entry leaves the server.
     */
    private static function sanitize($value, string $key = '')
    {
        if ($key !== '' && preg_match(self::SENSITIVE_KEY, $key)) {
            return '[redacted]';
        }
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                $value[$k] = self::sanitize($v, (string) $k);
            }

            return $value;
        }
        if (is_string($value) && mb_strlen($value) > self::MAX_STRING_CHARS) {
            return mb_substr($value, 0, self::MAX_STRING_CHARS) . '... [truncated]';
        }

        return $value;
    }

    /**
     * Newest-first entries of one daily log (and its rotated files), for the log viewer.
     * $filter is a case-insensitive substring of the raw entry.
     */
    public static function readLogs(string $subdir, string $date, string $filter = '', int $limit = 200): array
    {
        if (!in_array($subdir, ['errors', 'requests'], true) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return [];
        }

        $entries = [];
        foreach (self::dayFiles($subdir, $date) as $file) {
            $raw = trim(self::tailFile($file));
            if ($raw === '') {
                continue;
            }
            foreach (array_reverse(preg_split('/\n\n+/', $raw)) as $chunk) {
                if ($chunk === '' || ($filter !== '' && stripos($chunk, $filter) === false)) {
                    continue;
                }
                $entries[] = self::parseEntry($chunk);
                if (count($entries) >= $limit) {
                    return $entries;
                }
            }
        }

        return $entries;
    }

    private static function parseEntry(string $chunk): array
    {
        $decoded = json_decode($chunk, true);

        return self::sanitize(is_array($decoded) ? $decoded : ['type' => 'raw', 'message' => 'Unparseable log entry', 'raw' => $chunk]);
    }

    private static function clampRange(string $from, string $to): ?array
    {
        $start = \DateTime::createFromFormat('!Y-m-d', $from);
        $end = \DateTime::createFromFormat('!Y-m-d', $to);
        if (!$start || !$end || $start > $end) {
            return null;
        }
        if ($start->diff($end)->days >= self::MAX_RANGE_DAYS) {
            $start = (clone $end)->modify('-' . (self::MAX_RANGE_DAYS - 1) . ' days');
        }

        return [$start, $end];
    }

    /**
     * Entries of one file, oldest first, read line by line so memory stays at one entry (plain and .gz).
     */
    private static function streamFile(string $path, string $filter): \Generator
    {
        $gz = substr($path, -3) === '.gz';
        $fh = $gz ? @gzopen($path, 'rb') : @fopen($path, 'rb');
        if ($fh === false) {
            return;
        }

        $chunk = '';
        while (($line = $gz ? gzgets($fh) : fgets($fh)) !== false) {
            if (trim($line) === '') {
                if ($chunk !== '' && ($filter === '' || stripos($chunk, $filter) !== false)) {
                    yield self::parseEntry(trim($chunk));
                }
                $chunk = '';
                continue;
            }
            $chunk .= $line;
        }
        if ($chunk !== '' && ($filter === '' || stripos($chunk, $filter) !== false)) {
            yield self::parseEntry(trim($chunk));
        }

        $gz ? gzclose($fh) : fclose($fh);
    }

    /**
     * Every entry matching the filter across a date range, for downloads. Unlike readLogRange() it reads whole files
     * (streamed) rather than a tail window, and it fails instead of truncating: when the result passes
     * EXPORT_MAX_ENTRIES or EXPORT_MAX_BYTES it returns 'exceeded' and no entries.
     *
     * @return array{entries: array, exceeded: bool, limit: int}
     */
    public static function exportLogRange(string $subdir, string $from, string $to, string $filter = ''): array
    {
        $result = ['entries' => [], 'exceeded' => false, 'limit' => self::EXPORT_MAX_ENTRIES];
        $range = self::clampRange($from, $to);
        if (!in_array($subdir, ['all', 'errors', 'requests'], true) || $range === null) {
            return $result;
        }

        // the entry and byte caps are shared by both sources in 'all' mode
        $bytes = 0;
        $entries = [];
        foreach ($subdir === 'all' ? ['errors', 'requests'] : [$subdir] as $source) {
            for ($day = clone $range[0]; $day <= $range[1]; $day->modify('+1 day')) {
                foreach (array_reverse(self::dayFiles($source, $day->format('Y-m-d'))) as $file) {
                    foreach (self::streamFile($file, $filter) as $entry) {
                        $bytes += strlen((string) json_encode($entry, JSON_PARTIAL_OUTPUT_ON_ERROR));
                        if (count($entries) >= self::EXPORT_MAX_ENTRIES || $bytes > self::EXPORT_MAX_BYTES) {
                            $result['exceeded'] = true;

                            return $result;
                        }
                        $entries[] = $entry;
                    }
                }
            }
        }

        $entries = array_reverse($entries); // newest first, like the viewer
        if ($subdir === 'all') {
            usort($entries, static fn (array $a, array $b): int => self::entryTime($b) <=> self::entryTime($a));
        }
        $result['entries'] = $entries;

        return $result;
    }

    /**
     * Newest-first entries across an inclusive date range (at most MAX_RANGE_DAYS days).
     */
    public static function readLogRange(string $subdir, string $from, string $to, string $filter = '', int $limit = 200): array
    {
        $range = self::clampRange($from, $to);
        if ($range === null) {
            return [];
        }
        [$start, $end] = $range;

        $entries = [];
        for ($day = clone $end; $day >= $start && count($entries) < $limit; $day->modify('-1 day')) {
            $entries = array_merge($entries, self::readLogs($subdir, $day->format('Y-m-d'), $filter, $limit - count($entries)));
        }

        return $entries;
    }

    private static function entryTime(array $entry): int
    {
        return (int) strtotime((string) ($entry['timestamp'] ?? '')) ?: 0;
    }

    /**
     * Errors/diagnostics and requests merged into one newest-first timeline. Each source is read once, bounded by
     * $limit, which is then applied to the merged list (the top $limit of the union always lies within the top
     * $limit of its parts). Entries are ordered by their real time, not by file.
     */
    public static function readCombinedRange(string $from, string $to, string $filter = '', int $limit = 200): array
    {
        $merged = array_merge(
            self::readLogRange('errors', $from, $to, $filter, $limit),
            self::readLogRange('requests', $from, $to, $filter, $limit)
        );
        usort($merged, static fn (array $a, array $b): int => self::entryTime($b) <=> self::entryTime($a));

        return array_slice($merged, 0, $limit);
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
                        \Tangerine365\lib\Helpers\SafeFile::delete($f);
                    }
                }
            }
            if ($type === 'all' || $type === 'requests') {
                $reqDir = self::BASE_DIR . '/requests';
                if (is_dir($reqDir)) {
                    $files = glob($reqDir . '/*');
                    foreach ($files as $f) {
                        \Tangerine365\lib\Helpers\SafeFile::delete($f);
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
