<?php

/*
 * Proctoring
 *
 * What happens when an attempt has many violations. The client chooses, in the Proctoring settings, to only FLAG the attempt (a teacher looks at it and may clear it)
 * or to FAIL it (the test ends and the attempt counts as failed), and after how many violations. 0 violations means nothing happens by itself.
 * The decision is written once, in the table proctoring_review, by the server: the browser only learns the outcome.
 */

defined('IN_TANGERINE365') or defined('PROCTORING_TEST') or exit('Direct access is forbidden.');

final class ProctoringReview
{
    public const FLAGGED = 'flagged';
    public const FAILED = 'failed';
    public const CLEARED = 'cleared';

    public const ACTION_FLAG = 'flag';
    public const ACTION_FAIL = 'fail';

    /** the most violations a limit may be set to */
    public const MAX_LIMIT = 1000;

    private static $ready = false;

    public static function ensureTable(): void
    {
        if (self::$ready) {
            return;
        }
        $mssql = function_exists('getDatabaseDriver') && getDatabaseDriver() === 'mssql';
        if ($mssql) {
            sql_query("IF OBJECT_ID('proctoring_review', 'U') IS NULL CREATE TABLE proctoring_review ("
                . ' testtrack_id INT NOT NULL PRIMARY KEY, status VARCHAR(16) NOT NULL, violations INT NOT NULL DEFAULT 0, reason VARCHAR(255) NULL,'
                . ' decided_by INT NULL, decided_at DATETIME NULL, created_at DATETIME DEFAULT GETDATE())');
        } else {
            sql_query('CREATE TABLE IF NOT EXISTS proctoring_review ('
                . ' testtrack_id INT NOT NULL PRIMARY KEY, status VARCHAR(16) NOT NULL, violations INT NOT NULL DEFAULT 0, reason VARCHAR(255) NULL,'
                . ' decided_by INT NULL, decided_at DATETIME NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP) DEFAULT CHARSET=utf8mb4');
        }
        self::$ready = true;
    }

    /** @return string flag or fail (anything else is flag: the gentler of the two) */
    public static function cleanAction($value): string
    {
        return $value === self::ACTION_FAIL ? self::ACTION_FAIL : self::ACTION_FLAG;
    }

    /** @return int a whole number from 0 to MAX_LIMIT */
    public static function cleanLimit($value): int
    {
        return (is_int($value) || (is_string($value) && ctype_digit(trim($value)))) ? max(0, min(self::MAX_LIMIT, (int) $value)) : 0;
    }

    /** @return array action, limit: what the client chose in the Proctoring settings */
    public static function settings(): array
    {
        $get = static function (string $name, string $default): string {
            return class_exists('\\Tangerine365\\lib\\Get') ? (string) \Tangerine365\lib\Get::sett($name, $default) : $default;
        };

        return ['action' => self::cleanAction($get('Proctoring_violation_action', 'flag')), 'limit' => self::cleanLimit($get('Proctoring_violation_limit', '10'))];
    }

    /** @return string none | medium | high: how far an attempt is from the limit (half of it is medium) */
    public static function risk(int $violations, int $limit): string
    {
        if ($violations <= 0) {
            return 'none';
        }
        if ($limit <= 0) {
            return $violations >= 10 ? 'high' : ($violations >= 5 ? 'medium' : 'none');
        }

        return $violations >= $limit ? 'high' : ($violations * 2 >= $limit ? 'medium' : 'none');
    }

    /**
     * Counts the violations of an attempt and, when the limit is reached, records the decision (once).
     *
     * @return array count, status (null while there is no decision), terminate (true when the learner's test has to end now: the action is "fail" and the limit is reached)
     */
    public static function evaluate(int $idTrack, string $action, int $limit): array
    {
        $none = ['count' => 0, 'status' => null, 'terminate' => false];
        if ($idTrack <= 0) {
            return $none;
        }
        self::ensureTable();
        $row = self::first('SELECT COUNT(*) AS n FROM proctoring_violations WHERE testtrack_id = ' . $idTrack);
        $count = (int) ($row['n'] ?? 0);
        $existing = self::first('SELECT status FROM proctoring_review WHERE testtrack_id = ' . $idTrack);
        $status = $existing['status'] ?? null;
        if ($limit <= 0 || $count < $limit) {
            return ['count' => $count, 'status' => $status, 'terminate' => $status === self::FAILED];
        }
        if ($status === null) {
            $status = self::cleanAction($action) === self::ACTION_FAIL ? self::FAILED : self::FLAGGED;
            sql_query('INSERT INTO proctoring_review (testtrack_id, status, violations, reason) VALUES (' . $idTrack . ", '" . $status . "', " . $count . ", 'Violation limit of " . $limit . " reached')");
            self::audit($status === self::FAILED ? 'proctoring.failed' : 'proctoring.flagged', $status === self::FAILED ? 'Proctored attempt failed for violations' : 'Proctored attempt flagged for violations', $idTrack, null,
                ['Violations' => $count, 'Limit' => $limit], 'Proctoring Violation Limit');
            if ($status === self::FAILED) {
                // the learner is told once, when the decision is written (the administrators get the summary of the whole test)
                try {
                    require_once __DIR__ . '/ProctoringNotify.php';
                    ProctoringNotify::attemptFailed($idTrack);
                } catch (\Throwable $e) {
                    // a message that cannot be sent must never stop the decision
                }
            }
        } elseif ($status !== self::CLEARED) {
            sql_query('UPDATE proctoring_review SET violations = ' . $count . ' WHERE testtrack_id = ' . $idTrack);
        }

        return ['count' => $count, 'status' => $status, 'terminate' => $status === self::FAILED];
    }

    /** @return bool true when the attempt was failed because of its violations (the result of the test is then a fail whatever the answers) */
    public static function isFailed(int $idTrack): bool
    {
        if ($idTrack <= 0) {
            return false;
        }
        self::ensureTable();
        $row = self::first('SELECT status FROM proctoring_review WHERE testtrack_id = ' . $idTrack);

        return ($row['status'] ?? '') === self::FAILED;
    }

    /** a teacher looked at a flagged attempt and found nothing wrong: only a flag is cleared, never a failure */
    public static function clear(int $idTrack, int $by): bool
    {
        if ($idTrack <= 0 || $by <= 0) {
            return false;
        }
        self::ensureTable();
        $now = (function_exists('getDatabaseDriver') && getDatabaseDriver() === 'mssql') ? 'GETDATE()' : 'NOW()';
        sql_query("UPDATE proctoring_review SET status = '" . self::CLEARED . "', decided_by = " . $by . ', decided_at = ' . $now . ' WHERE testtrack_id = ' . $idTrack . " AND status = '" . self::FLAGGED . "'");
        $done = function_exists('sql_affected_rows') ? (int) sql_affected_rows() === 1 : true;
        if ($done) {
            self::audit('proctoring.cleared', 'Flag on a proctored attempt cleared', $idTrack, $by, [], 'Proctoring Flag Cleared');
        }

        return $done;
    }

    /** the audit log: which attempt, how many violations; never the video or what was seen in it */
    private static function audit(string $type, string $summary, int $idTrack, ?int $by, array $context, string $action): void
    {
        if (!class_exists('\\Tangerine365\\lib\\Audit\\AuditLog')) {
            return;
        }
        \Tangerine365\lib\Audit\AuditLog::record($action, [
            'summary' => $summary, 'event_type' => $type, 'category' => 'proctoring',
            'result' => \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS,
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('test_attempt', $idTrack, 'Attempt ' . $idTrack),
            'context' => $context,
        ]);
    }

    private static function first(string $sql): ?array
    {
        $result = sql_query($sql);
        $row = $result ? sql_fetch_assoc($result) : false;

        return is_array($row) ? $row : null;
    }
}
