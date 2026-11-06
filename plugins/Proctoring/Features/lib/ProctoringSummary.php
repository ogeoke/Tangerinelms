<?php

/*
 * Proctoring
 *
 * One message for a whole test, not one for each violation. When a proctored test is over (no attempt of it is running any more, and the last one ended
 * a few hours ago), the administrators of the client get ONE e-mail, in the LMS e-mail format, with a CSV file for the test: one line for each attempt, with
 * the number of violations of each kind, the risk, whether it was flagged or failed, the consent and whether a recording is kept. 100 learners and 1000
 * violations are still one e-mail. An attempt is in one summary only (proctoring_summary records it); an attempt made later goes in the next one.
 *
 * The file is kept in the closed folder of the recordings for 30 days (the e-mail queue needs it to be there when it sends).
 */

defined('IN_TANGERINE365') or defined('PROCTORING_TEST') or exit('Direct access is forbidden.');

require_once __DIR__ . '/ProctoringRetention.php';
require_once __DIR__ . '/ProctoringNotify.php';
require_once __DIR__ . '/ProctoringEvents.php';
require_once __DIR__ . '/ProctoringReview.php';

final class ProctoringSummary
{
    /** hours after the last attempt of a test ended before its summary is sent (the test is taken as over); the client may change it in the Proctoring settings */
    public const DEFAULT_QUIET_HOURS = 3;
    public const MAX_QUIET_HOURS = 72;
    /** an attempt that was started and not finished within this many hours is taken as still running */
    public const RUNNING_HOURS = 6;
    public const KEEP_DAYS = 30;

    public const TYPES = ['TAB_SWITCHED' => 'Tab switched', 'NO_FACE_DETECTED' => 'No face detected', 'MULTIPLE_FACES' => 'Multiple faces', 'MULTIPLE_MONITORS' => 'Multiple monitors', 'EXITED_FULL_SCREEN' => 'Exited full screen', 'NOISE_DETECTED' => 'Noise'];

    private const FINISHED = ['valid', 'passed', 'not_passed', 'not_checked'];
    private const RUNNING = ['doing', 'not_complete'];

    private static $ready = false;

    public static function ensureTable(): void
    {
        if (self::$ready) {
            return;
        }
        if (function_exists('getDatabaseDriver') && getDatabaseDriver() === 'mssql') {
            sql_query("IF OBJECT_ID('proctoring_summary', 'U') IS NULL CREATE TABLE proctoring_summary (testtrack_id INT NOT NULL PRIMARY KEY, sent_at DATETIME DEFAULT GETDATE())");
        } else {
            sql_query('CREATE TABLE IF NOT EXISTS proctoring_summary (testtrack_id INT NOT NULL PRIMARY KEY, sent_at DATETIME DEFAULT CURRENT_TIMESTAMP) DEFAULT CHARSET=utf8mb4');
        }
        self::$ready = true;
    }

    /** @return array on (bool), quiet (hours): what the client chose in the Proctoring settings */
    public static function settings(?int $tenant): array
    {
        $on = ProctoringRetention::setting('Proctoring_summary_email', $tenant);
        $quiet = ProctoringRetention::setting('Proctoring_summary_quiet_hours', $tenant);

        return ['on' => $on === null || $on === 'on', 'quiet' => self::cleanQuiet($quiet ?? (string) self::DEFAULT_QUIET_HOURS)];
    }

    public static function cleanQuiet($value): int
    {
        $ok = is_int($value) || (is_string($value) && ctype_digit(trim($value)));

        return $ok ? max(0, min(self::MAX_QUIET_HOURS, (int) $value)) : self::DEFAULT_QUIET_HOURS;
    }

    /**
     * The proctored attempts that are in no summary yet, with their violations, grouped by client and test, and only the tests that are over.
     *
     * @return array[] each: tenant, idTest, title, course, attempts (list of rows, see attemptRow), last (time stamp of the last end)
     */
    public static function ready(?int $now = null): array
    {
        self::ensureTable();
        ProctoringReview::ensureTable();
        ProctoringRetention::ensureTables();
        $now = $now ?? time();
        $rows = [];
        $result = sql_query('SELECT tt.idTrack, tt.idTest, tt.date_attempt, tt.date_end_attempt, tt.score, tt.score_status, u.userid, u.firstname, u.lastname, u.tenant_id, t.title AS test_title, c.name AS course_name'
            . ' FROM learning_testtrack tt JOIN learning_test t ON t.idTest = tt.idTest AND t.enable_proctoring = 1 JOIN core_user u ON u.idst = tt.idUser'
            . " LEFT JOIN learning_organization o ON o.objectType = 'test' AND o.idResource = tt.idTest LEFT JOIN learning_course c ON c.idCourse = o.idCourse"
            . ' LEFT JOIN proctoring_summary ps ON ps.testtrack_id = tt.idTrack WHERE ps.testtrack_id IS NULL');
        while ($result && ($row = sql_fetch_assoc($result))) {
            $rows[(int) $row['idTrack']] = $row;
        }
        $groups = [];
        foreach ($rows as $id => $row) {
            $tenant = $row['tenant_id'] === null || (int) $row['tenant_id'] <= 0 ? null : (int) $row['tenant_id'];
            $key = ($tenant ?? 0) . '-' . (int) $row['idTest'];
            $groups[$key] = $groups[$key] ?? ['tenant' => $tenant, 'idTest' => (int) $row['idTest'], 'title' => (string) $row['test_title'], 'course' => (string) ($row['course_name'] ?? ''), 'attempts' => [], 'running' => false, 'last' => 0];
            $started = (int) strtotime((string) $row['date_attempt']);
            $ended = (int) strtotime((string) $row['date_end_attempt']);
            if (in_array($row['score_status'], self::RUNNING, true)) {
                if ($started > $now - self::RUNNING_HOURS * 3600) {
                    $groups[$key]['running'] = true;
                }
                continue;
            }
            if (!in_array($row['score_status'], self::FINISHED, true)) {
                continue;
            }
            $groups[$key]['attempts'][$id] = $row;
            $groups[$key]['last'] = max($groups[$key]['last'], $ended ?: $started);
        }
        $settingsOf = [];
        $ready = [];
        foreach ($groups as $group) {
            $settingsOf[(string) $group['tenant']] = $settingsOf[(string) $group['tenant']] ?? self::settings($group['tenant']);
            $set = $settingsOf[(string) $group['tenant']];
            if (!$set['on'] || $group['running'] || !$group['attempts'] || $group['last'] > $now - $set['quiet'] * 3600) {
                continue;
            }
            $group['attempts'] = self::details($group['attempts']);
            $ready[] = $group;
        }

        return $ready;
    }

    /** the violations by kind, the decision, the consent and the recording of each attempt */
    private static function details(array $attempts): array
    {
        $ids = array_keys($attempts);
        $violations = $review = $consent = $media = [];
        $settings = ProctoringReview::settings();
        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', array_map('intval', $chunk));
            $result = sql_query('SELECT testtrack_id, violation_type, COUNT(*) AS n FROM proctoring_violations WHERE testtrack_id IN (' . $in . ') GROUP BY testtrack_id, violation_type');
            while ($result && ($row = sql_fetch_assoc($result))) {
                $violations[(int) $row['testtrack_id']][(string) $row['violation_type']] = (int) $row['n'];
            }
            $result = sql_query('SELECT testtrack_id, status FROM proctoring_review WHERE testtrack_id IN (' . $in . ')');
            while ($result && ($row = sql_fetch_assoc($result))) {
                $review[(int) $row['testtrack_id']] = (string) $row['status'];
            }
            $result = sql_query('SELECT testtrack_id FROM proctoring_consent WHERE testtrack_id IN (' . $in . ')');
            while ($result && ($row = sql_fetch_assoc($result))) {
                $consent[(int) $row['testtrack_id']] = true;
            }
            $result = sql_query('SELECT testtrack_id, deleted_at FROM proctoring_media WHERE testtrack_id IN (' . $in . ')');
            while ($result && ($row = sql_fetch_assoc($result))) {
                $media[(int) $row['testtrack_id']] = $row['deleted_at'] === null ? 'Kept' : 'Deleted';
            }
        }
        $out = [];
        foreach ($attempts as $id => $row) {
            $byType = $violations[$id] ?? [];
            $total = array_sum($byType);
            $out[] = ['id' => $id, 'name' => trim(($row['lastname'] ?? '') . ' ' . ($row['firstname'] ?? '')), 'user' => ltrim((string) $row['userid'], '/'),
                'started' => (string) $row['date_attempt'], 'ended' => (string) $row['date_end_attempt'], 'status' => (string) $row['score_status'], 'score' => $row['score'],
                'by_type' => $byType, 'total' => $total, 'risk' => ProctoringReview::risk($total, $settings['limit']),
                'decision' => $review[$id] ?? '', 'consent' => !empty($consent[$id]), 'recording' => $media[$id] ?? 'None'];
        }
        usort($out, static function ($a, $b) { return $b['total'] <=> $a['total'] ?: strcmp($a['name'], $b['name']); });

        return $out;
    }

    /** a cell that starts like a formula is made text, so that a spreadsheet does not run it */
    public static function cell($value): string
    {
        $value = str_replace(["\r", "\n"], ' ', (string) $value);

        return $value !== '' && strpos('=+-@', $value[0]) !== false ? "'" . $value : $value;
    }

    /** @return string the CSV (comma separated, UTF-8 with the mark Excel looks for) of one test */
    public static function csv(array $group): string
    {
        $header = ['Test', 'Course', 'Learner', 'User name', 'Attempt started', 'Attempt ended', 'Result', 'Score'];
        foreach (self::TYPES as $label) {
            $header[] = $label;
        }
        array_push($header, 'Violations in all', 'Risk', 'Decision', 'Consent given', 'Recording', 'Attempt number');
        $fp = fopen('php://temp', 'w+');
        fputcsv($fp, $header);
        foreach ($group['attempts'] as $a) {
            $line = [self::cell($group['title']), self::cell($group['course']), self::cell($a['name']), self::cell($a['user']), $a['started'], $a['ended'], self::cell($a['status']), $a['score'] === null ? '' : self::cell($a['score'])];
            foreach (array_keys(self::TYPES) as $type) {
                $line[] = $a['by_type'][$type] ?? 0;
            }
            array_push($line, $a['total'], ucfirst($a['risk'] === 'none' ? 'low' : $a['risk']), $a['decision'] === '' ? 'Not reviewed' : ucfirst($a['decision']), $a['consent'] ? 'Yes' : 'Not recorded', $a['recording'], $a['id']);
            fputcsv($fp, $line);
        }
        rewind($fp);
        $csv = stream_get_contents($fp);
        fclose($fp);

        return "\xEF\xBB\xBF" . $csv;
    }

    private static function folder(): string
    {
        return (defined('_files_lms_') ? _files_lms_ : sys_get_temp_dir()) . '/proctoring/summaries';
    }

    /**
     * Sends the summaries that are due: one e-mail for each client, with one CSV for each of its tests that is over.
     *
     * @return array emails, tests, attempts
     */
    public static function run(?int $now = null): array
    {
        $now = $now ?? time();
        $done = ['emails' => 0, 'tests' => 0, 'attempts' => 0];
        $byTenant = [];
        foreach (self::ready($now) as $group) {
            $byTenant[(string) $group['tenant']][] = $group;
        }
        foreach ($byTenant as $groups) {
            $tenant = $groups[0]['tenant'];
            $to = PluginEventNotifier::adminIds($tenant);
            if (!$to) {
                continue;   // nobody to tell yet: the attempts stay for the next time
            }
            $dir = self::folder();
            ProctoringRetention::protectFolder();
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            $files = [];
            $rows = '';
            $attempts = 0;
            foreach ($groups as $g) {
                $file = $dir . '/summary_' . (int) ($tenant ?? 0) . '_' . $g['idTest'] . '_' . date('Ymd_His', $now) . '.csv';
                if (@file_put_contents($file, self::csv($g)) === false) {
                    continue;
                }
                $files[] = $file;
                $flagged = count(array_filter($g['attempts'], static function ($a) { return $a['decision'] === 'flagged'; }));
                $failed = count(array_filter($g['attempts'], static function ($a) { return $a['decision'] === 'failed'; }));
                $label = $g['title'] . ($g['course'] !== '' ? ' (' . $g['course'] . ')' : '');
                $rows .= '<tr><td style="padding:8px 10px;border-bottom:1px solid #e3e6ea;color:#1f2933;font-weight:600;width:45%;">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</td>'
                    . '<td style="padding:8px 10px;border-bottom:1px solid #e3e6ea;color:#36414c;">' . count($g['attempts']) . ' attempts, ' . array_sum(array_column($g['attempts'], 'total')) . ' violations, ' . $flagged . ' flagged, ' . $failed . ' failed</td></tr>';
                $attempts += count($g['attempts']);
            }
            if (!$files) {
                continue;
            }
            $result = ProctoringNotify::event(ProctoringEvents::SUMMARY, $to, [
                'summary_line' => $attempts . ' attempt' . ($attempts === 1 ? '' : 's') . ' in ' . count($files) . ' test' . (count($files) === 1 ? '' : 's'),
                'tests' => '<table role="presentation" style="width:100%;border-collapse:collapse;margin:6px 0 16px;font-size:14px;">' . $rows . '</table>',
            ], $files);
            if ($result !== PluginEventNotifier::SENT && $result !== PluginEventNotifier::DISABLED) {
                continue;   // not handed over: tried again at the next run
            }
            if ($result === PluginEventNotifier::DISABLED) {
                // the administrator switched the event off in the Event Manager: the attempts count as done, so that no backlog is sent when it is switched on again
                foreach ($files as $file) {
                    @unlink($file);
                }
            }
            foreach ($groups as $g) {
                foreach (array_column($g['attempts'], 'id') as $id) {
                    sql_query('INSERT INTO proctoring_summary (testtrack_id) VALUES (' . (int) $id . ')');
                }
            }
            if ($result === PluginEventNotifier::SENT) {
                ProctoringAudit::record('proctoring.summary_sent', 'The summary of proctored tests was sent to the administrators', 'Proctoring Summary Sent', 0, ['Tests' => count($files), 'Attempts' => $attempts]);
                ++$done['emails'];
                $done['tests'] += count($files);
                $done['attempts'] += $attempts;
            }
        }
        self::tidy($now);

        return $done;
    }

    /** the files of old summaries are deleted */
    public static function tidy(?int $now = null): int
    {
        $now = $now ?? time();
        $n = 0;
        foreach (glob(self::folder() . '/summary_*.csv') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < $now - self::KEEP_DAYS * 86400 && @unlink($file)) {
                ++$n;
            }
        }

        return $n;
    }
}
