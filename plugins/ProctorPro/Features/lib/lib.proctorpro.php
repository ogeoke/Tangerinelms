<?php

/*
 * ProctorPro
 *
 * Copyright (c) 2026 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\ProctorPro;

use Tangerine365\lib\Get;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Session lifecycle, storage, violations and review access for proctored test attempts.
 *
 *   active ──end()──────────────────────▶ ended ──┐
 *     │                                           ├─finalize()─▶ ready | failed
 *     └─no heartbeat for 10 min (closeIfStale())─▶ abandoned ─┘
 *
 * The "ProctorPro Retention Task" runs both in the background; opening an attempt runs them too.
 *
 * Events emitted for other plugins (payloads are plain arrays):
 *   proctorpro.session.started       session
 *   proctorpro.session.decided       session, decision, notes, decided_by
 *   proctorpro.appeal.submitted      session, appeal
 *   proctorpro.appeal.answered       session, appeal
 *   proctorpro.violation.recorded    session, violation, count
 *   proctorpro.violation.threshold_reached  session, count, threshold
 *   proctorpro.session.ended         session, reason
 *   proctorpro.recording.ready       session, media
 *   proctorpro.recording.failed      session, error
 */
final class ProctorPro
{
    public const DETECTORS = ['screen', 'camera', 'identity', 'face', 'noise', 'tab', 'fullscreen', 'monitors', 'clipboard',
        'idcheck', 'roomscan', 'gaze', 'talking'];

    /** type => severity (1 low, 2 medium, 3 high); severity >= 2 counts towards auto-submit */
    public const VIOLATIONS = [
        'TAB_HIDDEN' => 2,
        'FOCUS_LOST' => 2,
        'FULLSCREEN_EXIT' => 2,
        'MULTIPLE_MONITORS' => 3,
        'CLIPBOARD' => 1,
        'NO_FACE' => 2,
        'MULTIPLE_FACES' => 3,
        'FACE_MISMATCH' => 3,
        'FACE_SPOOF' => 3,
        'NOISE' => 2, // talking is not allowed, so it counts towards auto-submit
        'SCREEN_SHARE_STOPPED' => 3,
        'CAMERA_LOST' => 3,
        'LOOKING_AWAY' => 2,
        'TALKING' => 2,
        'BREAK' => 0, // a break the learner took: shown on the timeline, never counted as a violation
    ];

    /** end_reason => [label, Bootstrap tone] for the review pages */
    public const OUTCOMES = [
        'submitted' => ['Submitted', 'success'],
        'auto_submitted' => ['Auto submitted', 'danger'],
        'saved_for_later' => ['Saved for later', 'secondary'],
        'left_exam' => ['Left the exam', 'warning'],
        'restarted' => ['Restarted', 'secondary'],
        'connection_lost' => ['Connection lost', 'warning'],
        'error' => ['Error', 'danger'],
    ];

    public const MEDIA_KINDS = ['screen', 'camera', 'roomscan'];

    /** decision => [label, Bootstrap tone] */
    public const DECISIONS = [
        'cleared' => ['Cleared', 'success'],
        'warning' => ['Warning', 'warning'],
        'invalidated' => ['Invalidated', 'danger'],
    ];
    public const MAX_CHUNK_BYTES = 30 * 1024 * 1024;
    public const MAX_JPEG_BYTES = 600 * 1024;
    public const HEARTBEAT_TIMEOUT_MIN = 10;
    /** Test pages are refused when the exam room has been silent this long (heartbeats come every 20 s). */
    public const GATE_HEARTBEAT_SEC = 90;
    public const DEFAULT_PRIVACY_NOTICE = '<p><strong>What is recorded:</strong> your camera and microphone, your screen, a photo of your face taken at the start, and camera snapshots when a rule may have been broken.</p>
<p><strong>Who can see it:</strong> the tutors and teachers of this course and the platform administrators.</p>
<p><strong>Why:</strong> to confirm the test was taken fairly. Flagged moments are reviewed by a person.</p>';
    public const SERVER_DEBOUNCE_SEC = 3;
    public const MAX_MERGE_ATTEMPTS = 3;

    // ------------------------------------------------------------------ config

    public static function setting(string $name, $default = '')
    {
        $value = Get::sett('ProctorPro_' . $name, $default);

        return $value === '' || $value === null ? $default : $value;
    }

    /** Global defaults (Admin > E-Learning > ProctorPro), used by tests set to "use the global settings". */
    public static function globalDefaults(): array
    {
        return [
            'detectors' => self::cleanDetectors(explode(',', (string) self::setting('default_detectors', implode(',', self::DETECTORS)))),
            'auto_submit_after' => max(0, (int) self::setting('default_auto_submit_after', 0)),
            'notify_email' => (bool) (int) self::setting('notify_email', 0),
            'notify_app' => (bool) (int) self::setting('notify_app', 0),
        ];
    }

    /** The stored row of a test (custom values are kept even while the test uses the global defaults). */
    public static function testRow(int $idTest): ?array
    {
        $row = $idTest > 0 ? sql_fetch_assoc(sql_query('SELECT enabled, use_defaults, detectors, auto_submit_after, notify_email, notify_app FROM proctorpro_test WHERE id_test = ' . $idTest)) : null;

        return $row ?: null;
    }

    /** Effective configuration of a test, or null when the test is not proctored by this plugin. */
    public static function testConfig(int $idTest): ?array
    {
        $row = self::testRow($idTest);
        if (!$row || !(int) $row['enabled']) {
            return null;
        }
        if ((int) $row['use_defaults']) {
            return ['use_defaults' => true] + self::globalDefaults();
        }

        return [
            'use_defaults' => false,
            'detectors' => self::cleanDetectors(explode(',', (string) $row['detectors'])),
            'auto_submit_after' => max(0, (int) $row['auto_submit_after']),
            'notify_email' => (bool) (int) $row['notify_email'],
            'notify_app' => (bool) (int) $row['notify_app'],
        ];
    }

    public static function saveTestConfig(int $idTest, bool $enabled, bool $useDefaults, array $detectors, int $autoSubmitAfter, bool $notifyEmail = false, bool $notifyApp = false): bool
    {
        if ($idTest <= 0) {
            return false;
        }
        $enabled = (int) $enabled;
        $useDefaults = (int) $useDefaults;
        $csv = implode(',', self::cleanDetectors($detectors));
        $auto = max(0, min(999, $autoSubmitAfter));
        $email = (int) $notifyEmail;
        $app = (int) $notifyApp;
        $sql = self::testRow($idTest)
            ? "UPDATE proctorpro_test SET enabled = $enabled, use_defaults = $useDefaults, detectors = '$csv', auto_submit_after = $auto, notify_email = $email, notify_app = $app WHERE id_test = $idTest"
            : "INSERT INTO proctorpro_test (id_test, enabled, use_defaults, detectors, auto_submit_after, notify_email, notify_app) VALUES ($idTest, $enabled, $useDefaults, '$csv', $auto, $email, $app)";

        return (bool) sql_query($sql);
    }

    /**
     * Validated values for every ProctorPro setting, keyed by setting name, from the admin form.
     * Out-of-range numbers fall back to safe bounds instead of failing the whole save.
     */
    public static function normaliseGlobalSettings(array $in): array
    {
        $threshold = is_numeric($in['face_match_threshold'] ?? null) ? (float) $in['face_match_threshold'] : 0.5;
        $noise = is_numeric($in['noise_threshold_db'] ?? null) ? (int) $in['noise_threshold_db'] : -35;
        $ffmpeg = trim((string) ($in['ffmpeg_path'] ?? ''));

        return [
            'ProctorPro_rules' => (string) ($in['rules'] ?? ''),
            'ProctorPro_default_detectors' => implode(',', self::cleanDetectors((array) ($in['default_detectors'] ?? []))),
            'ProctorPro_default_auto_submit_after' => (string) max(0, min(999, (int) ($in['default_auto_submit_after'] ?? 0))),
            'ProctorPro_face_match_threshold' => (string) round(max(0.3, min(0.9, $threshold)), 2),
            'ProctorPro_noise_threshold_db' => (string) max(-60, min(-10, $noise)),
            // a path to an executable only: it is run by the server
            'ProctorPro_ffmpeg_path' => preg_match('#^/[A-Za-z0-9._/-]+$#', $ffmpeg) ? $ffmpeg : '',
            'ProctorPro_privacy_notice' => (string) ($in['privacy_notice'] ?? ''),
            'ProctorPro_retention_days' => (string) max(0, min(3650, (int) ($in['retention_days'] ?? 0))),
            // 0 = never; otherwise at least 10 s so a brief glance away cannot end an exam
            'ProctorPro_max_away_seconds' => (string) (($away = (int) ($in['max_away_seconds'] ?? 0)) > 0 ? max(10, min(600, $away)) : 0),
            'ProctorPro_break_minutes' => (string) max(0, min(120, (int) ($in['break_minutes'] ?? 0))),
            'ProctorPro_notify_email' => empty($in['notify_email']) ? '0' : '1',
            'ProctorPro_notify_app' => empty($in['notify_app']) ? '0' : '1',
            'ProctorPro_notify_min_violations' => (string) max(1, min(999, (int) ($in['notify_min_violations'] ?? 1))),
        ];
    }

    public static function cleanDetectors(array $detectors): array
    {
        return array_values(array_intersect(self::DETECTORS, array_map('trim', $detectors)));
    }

    // ---------------------------------------------------------------- sessions

    public static function findSession(int $id): ?array
    {
        return $id > 0 ? (sql_fetch_assoc(sql_query('SELECT * FROM proctorpro_session WHERE id = ' . $id)) ?: null) : null;
    }

    /** The caller's active session, proven by its token. */
    public static function authSession(int $id, string $token, int $idUser): ?array
    {
        $session = self::findSession($id);
        if (!$session || $session['status'] !== 'active' || (int) $session['id_user'] !== $idUser
            || !preg_match('/^[a-f0-9]{64}$/', $token) || !hash_equals((string) $session['token'], $token)) {
            return null;
        }

        return $session;
    }

    /** Active session of a test attempt holding this token (gate for test pages). */
    public static function activeSessionForTrack(int $idTrack, int $idUser, string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        // a room that stopped sending heartbeats is no longer proctoring: its test pages are refused
        $since = date('Y-m-d H:i:s', time() - self::GATE_HEARTBEAT_SEC);
        $session = sql_fetch_assoc(sql_query("SELECT * FROM proctorpro_session WHERE id_track = $idTrack AND id_user = $idUser AND status = 'active' AND token = '$token' AND last_heartbeat_at >= '$since'"));

        return $session ?: null;
    }

    /** Why activeSessionForTrack() found no session, for the error log (the learner sees one generic message). */
    public static function gateRefusalReason(int $idTrack, int $idUser, string $token): string
    {
        if ($token === '') {
            return 'no pp_token in the request';
        }
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return 'malformed pp_token';
        }
        $s = sql_fetch_assoc(sql_query("SELECT id, id_track, id_user, status, end_reason, last_heartbeat_at FROM proctorpro_session WHERE token = '$token'"));
        if (!$s) {
            return 'no session has this token';
        }
        if ((int) $s['id_track'] !== $idTrack || (int) $s['id_user'] !== $idUser) {
            return "session {$s['id']} is for track {$s['id_track']} / user {$s['id_user']}, the page for track $idTrack / user $idUser";
        }
        if ($s['status'] !== 'active') {
            return "session {$s['id']} is {$s['status']} ({$s['end_reason']})";
        }

        return "session {$s['id']} last heartbeat {$s['last_heartbeat_at']}, now " . self::now() . ' (' . date_default_timezone_get() . '), limit ' . self::GATE_HEARTBEAT_SEC . ' s';
    }

    /** Identity enrolled by the first session of this attempt, so a resumed attempt is locked to the same face. */
    public static function firstEmbedding(int $idTrack): ?array
    {
        $res = sql_query("SELECT reference_embedding FROM proctorpro_session WHERE id_track = $idTrack AND reference_embedding IS NOT NULL ORDER BY id ASC LIMIT 1");
        [$json] = sql_fetch_row($res) ?: [null];
        $embedding = $json ? json_decode($json, true) : null;

        return is_array($embedding) ? $embedding : null;
    }

    public static function startSession(int $idTrack, int $idUser, int $idTest, array $detectors, ?array $embedding, ?string $referenceJpeg, ?string $idJpeg = null, array $checks = []): array
    {
        $now = self::now();
        // one live session per attempt: a restart supersedes any previous one
        foreach (self::rows("SELECT * FROM proctorpro_session WHERE id_track = $idTrack AND status = 'active'") as $old) {
            self::endSession($old, 'restarted', 'ended');
        }

        $token = bin2hex(random_bytes(32));
        $dir = bin2hex(random_bytes(16));
        $csv = implode(',', self::cleanDetectors($detectors));
        $embeddingSql = $embedding ? "'" . json_encode(array_map('floatval', $embedding)) . "'" : 'NULL';
        $checksSql = $checks ? "'" . sql_escape_string(json_encode($checks)) . "'" : 'NULL';

        sql_query("INSERT INTO proctorpro_session (id_track, id_user, id_test, token, storage_dir, status, detectors, reference_embedding, started_at, last_heartbeat_at, violation_count, risk_score, merge_attempts, checks)
            VALUES ($idTrack, $idUser, $idTest, '$token', '$dir', 'active', '$csv', $embeddingSql, '$now', '$now', 0, 0, 0, $checksSql)");
        // by its unique token, not sql_insert_id(): on SQL Server that is @@IDENTITY, the last identity made on the
        // connection in any table, which can name another session (whose token the test pages would then be refused with)
        $session = sql_fetch_assoc(sql_query("SELECT * FROM proctorpro_session WHERE token = '$token'")) ?: null;
        if (!$session) {
            throw new \RuntimeException('Could not create the proctoring session');
        }

        self::ensureDir(self::dir($session) . '/chunks');
        if ($referenceJpeg !== null) {
            self::saveJpeg($referenceJpeg, self::dir($session) . '/reference.jpg');
        }
        if ($idJpeg !== null) {
            self::saveJpeg($idJpeg, self::dir($session) . '/id.jpg');
        }

        \Events::trigger('proctorpro.session.started', ['session' => self::publicSession($session)]);

        return $session;
    }

    public static function heartbeat(array $session): void
    {
        sql_query("UPDATE proctorpro_session SET last_heartbeat_at = '" . self::now() . "' WHERE id = " . (int) $session['id']);
    }

    public static function endSession(array $session, string $reason, string $status = 'ended'): void
    {
        $reason = preg_replace('/[^a-z_]/', '', strtolower($reason)) ?: 'unknown';
        $reason = substr($reason, 0, 30);
        $done = sql_query("UPDATE proctorpro_session SET status = '$status', end_reason = '$reason', ended_at = '" . self::now() . "' WHERE id = " . (int) $session['id'] . " AND status = 'active'");
        if ($done && sql_affected_rows() > 0) {
            \Events::trigger('proctorpro.session.ended', ['session' => self::publicSession($session), 'reason' => $reason]);
            try {
                self::notifyIfFlagged(self::findSession((int) $session['id']));
            } catch (\Throwable $e) {
                error_log('ProctorPro: flag notification failed: ' . $e->getMessage()); // never blocks ending the exam
            }
        }
    }

    // ------------------------------------------------------------------ alerts

    /**
     * Medium/high violation count of a session and whether it counts as flagged: auto-submitted, or at
     * least ProctorPro_notify_min_violations medium/high violations.
     */
    public static function flagSummary(array $session): array
    {
        $id = (int) $session['id'];
        [$count] = sql_fetch_row(sql_query("SELECT COUNT(*) FROM proctorpro_violation WHERE session_id = $id AND severity >= 2")) ?: [0];
        $count = (int) $count;
        $min = max(1, (int) self::setting('notify_min_violations', 1));

        return ['count' => $count, 'flagged' => $session['end_reason'] === 'auto_submitted' || $count >= $min];
    }

    /** Course teachers and course administrators of every course containing the test (not the learner). */
    public static function courseStaff(int $idTest, int $exceptUser = 0): array
    {
        return self::rows("SELECT DISTINCT u.idst, u.email, u.firstname, u.lastname, u.userid FROM %lms_courseuser cu JOIN %adm_user u ON u.idst = cu.idUser
            WHERE cu.idCourse IN (SELECT idCourse FROM %lms_organization WHERE objectType = 'test' AND idResource = $idTest)
              AND cu.level >= 6 AND u.idst <> $exceptUser");
    }

    /** Email and/or bell notification to the course staff when a finished session is flagged. Returns the recipients. */
    public static function notifyIfFlagged(?array $session): array
    {
        if (!$session) {
            return [];
        }
        $config = self::testConfig((int) $session['id_test']);
        $summary = self::flagSummary($session);
        if (!$config || !$summary['flagged'] || (empty($config['notify_email']) && empty($config['notify_app']))) {
            return [];
        }
        $staff = self::courseStaff((int) $session['id_test'], (int) $session['id_user']);
        if (!$staff) {
            return [];
        }

        $learnerRow = sql_fetch_assoc(sql_query('SELECT firstname, lastname, userid FROM %adm_user WHERE idst = ' . (int) $session['id_user'])) ?: [];
        $learner = self::personName($learnerRow);
        [$test] = sql_fetch_row(sql_query('SELECT title FROM %lms_test WHERE idTest = ' . (int) $session['id_test'])) ?: [''];
        [$outcome] = self::outcome($session);
        // absolute: emails are opened outside the app, and the scheduler raises some alerts with no request
        $url = rtrim(Get::site_url(), '/') . '/' . trim(_folder_lms_, '/') . '/index.php?r=lms/proctorpro/review&id_track=' . (int) $session['id_track'] . '&id_session=' . (int) $session['id'];
        $title = "$learner · $test: {$summary['count']} violations"; // shown under 'Flagged proctored attempts' in the bell

        if (!empty($config['notify_app'])) {
            $titleSql = sql_escape_string(mb_substr($title, 0, 255));
            $now = self::now();
            foreach ($staff as $person) {
                sql_query('INSERT INTO proctorpro_notification (id_user, session_id, title, created_at) VALUES (' . (int) $person['idst'] . ', ' . (int) $session['id'] . ", '$titleSql', '$now')");
            }
        }

        if (!empty($config['notify_email'])) {
            $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
            $rows = '';
            foreach (self::rows('SELECT type, COUNT(*) AS n FROM proctorpro_violation WHERE session_id = ' . (int) $session['id'] . ' AND severity > 0 GROUP BY type ORDER BY n DESC') as $v) {
                $rows .= '<tr><td style="padding:4px 12px 4px 0;">' . $e(ucfirst(strtolower(str_replace('_', ' ', $v['type'])))) . '</td><td style="padding:4px 0;"><strong>' . (int) $v['n'] . '</strong></td></tr>';
            }
            $body = '<p>A proctored test attempt needs your review.</p>'
                . '<table style="border-collapse:collapse;margin:0 0 12px;">'
                . '<tr><td style="padding:4px 12px 4px 0;color:#6b7280;">Learner</td><td>' . $e($learner) . '</td></tr>'
                . '<tr><td style="padding:4px 12px 4px 0;color:#6b7280;">Test</td><td>' . $e($test) . '</td></tr>'
                . '<tr><td style="padding:4px 12px 4px 0;color:#6b7280;">Outcome</td><td>' . $e($outcome) . '</td></tr>'
                . '<tr><td style="padding:4px 12px 4px 0;color:#6b7280;">Risk score</td><td>' . (int) $session['risk_score'] . '</td></tr></table>'
                . ($rows ? '<p style="margin:0 0 4px;"><strong>Violations</strong></p><table style="border-collapse:collapse;margin:0 0 16px;">' . $rows . '</table>' : '')
                . '<p><a href="' . $e($url) . '" style="display:inline-block;padding:10px 16px;border-radius:6px;background:#15803d;color:#ffffff;font-weight:600;text-decoration:none;">Review the session</a></p>';
            $emails = array_values(array_filter(array_column($staff, 'email'), static fn ($m) => filter_var($m, FILTER_VALIDATE_EMAIL)));
            if ($emails) {
                // one message per person: staff do not see each other's addresses
                foreach ($emails as $email) {
                    \Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance()->SendMail([$email], 'Proctoring alert: ' . $learner . ' · ' . $test, $body);
                }
            }
        }
        \Events::trigger('proctorpro.session.flagged', ['session' => self::publicSession($session), 'count' => $summary['count'], 'recipients' => array_column($staff, 'idst')]);

        return $staff;
    }

    /**
     * Bell row and/or email (the test's alert settings, like the flag alerts) to some people about a session.
     * $people: rows with idst and email.
     */
    private static function sendNotice(array $session, array $people, string $title, string $subject, string $bodyHtml): void
    {
        $config = self::testConfig((int) $session['id_test']);
        if (!$config || !$people) {
            return;
        }
        if (!empty($config['notify_app'])) {
            $titleSql = sql_escape_string(mb_substr($title, 0, 255));
            $now = self::now();
            foreach ($people as $person) {
                sql_query('INSERT INTO proctorpro_notification (id_user, session_id, title, created_at) VALUES (' . (int) $person['idst'] . ', ' . (int) $session['id'] . ", '$titleSql', '$now')");
            }
        }
        if (!empty($config['notify_email'])) {
            foreach ($people as $person) {
                if (filter_var($person['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
                    \Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance()->SendMail([$person['email']], $subject, $bodyHtml);
                }
            }
        }
    }

    private static function testTitle(array $session): string
    {
        [$test] = sql_fetch_row(sql_query('SELECT title FROM %lms_test WHERE idTest = ' . (int) $session['id_test'])) ?: [''];
        $test = (string) $test;

        return mb_strtoupper(mb_substr($test, 0, 1)) . mb_substr($test, 1);
    }

    /**
     * Where the learner sees the review: the test's introduction page (its learning object in the course). The link
     * enters the course first, otherwise the page opens without the course header and menu.
     */
    public static function learnerUrl(int $idTrack): string
    {
        [$idOrg, $idCourse] = sql_fetch_row(sql_query('SELECT t.idReference, cu.idCourse FROM %lms_testtrack t
            LEFT JOIN %lms_organization o ON o.idOrg = t.idReference
            LEFT JOIN %lms_courseuser cu ON cu.idCourse = o.idCourse AND cu.idUser = t.idUser WHERE t.idTrack = ' . $idTrack)) ?: [0, 0];

        return rtrim(Get::site_url(), '/') . '/' . trim(_folder_lms_, '/') . '/index.php?modname=organization&op=custom_playitem&id_item=' . (int) $idOrg
            . ((int) $idCourse > 0 ? '&sop=setcourse&sop_idc=' . (int) $idCourse : '');
    }

    /** Courses of the user that contain the test of an attempt, the course of the attempt itself first. */
    public static function reviewCourses(int $idTrack, int $idUser): array
    {
        $rows = self::rows("SELECT o.idCourse, MAX(CASE WHEN o.idOrg = t.idReference THEN 1 ELSE 0 END) AS own FROM %lms_testtrack t
            JOIN %lms_organization o ON o.objectType = 'test' AND o.idResource = t.idTest
            JOIN %lms_courseuser cu ON cu.idCourse = o.idCourse AND cu.idUser = $idUser
            WHERE t.idTrack = $idTrack GROUP BY o.idCourse ORDER BY own DESC, o.idCourse");

        return array_map('intval', array_column($rows, 'idCourse'));
    }

    private static function reviewUrl(array $session): string
    {
        return rtrim(Get::site_url(), '/') . '/' . trim(_folder_lms_, '/') . '/index.php?r=lms/proctorpro/review&id_track=' . (int) $session['id_track'] . '&id_session=' . (int) $session['id'];
    }

    private static function noticeEmail(string $intro, string $quoteLabel, string $quote, string $button, string $url): string
    {
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

        return '<p>' . $intro . '</p>'
            . (trim($quote) !== '' ? '<p style="margin:0 0 4px;color:#6b7280;">' . $e($quoteLabel) . '</p><blockquote style="margin:0 0 16px;padding:8px 12px;border-left:3px solid #d1d5db;color:#374151;">' . nl2br($e(trim($quote))) . '</blockquote>' : '')
            . '<p><a href="' . $e($url) . '" style="display:inline-block;padding:10px 16px;border-radius:6px;background:#15803d;color:#ffffff;font-weight:600;text-decoration:none;">' . $e($button) . '</a></p>';
    }

    /** The learner of a session: a reviewer decided, or answered their appeal. */
    private static function notifyLearner(array $session, string $headline, string $introHtml, string $note): void
    {
        $learner = sql_fetch_assoc(sql_query('SELECT idst, email FROM %adm_user WHERE idst = ' . (int) $session['id_user']));
        if (!$learner) {
            return;
        }
        $test = self::testTitle($session);
        self::sendNotice($session, [$learner], "$test: $headline", "$headline · $test",
            self::noticeEmail($introHtml . ' Test: <strong>' . htmlspecialchars($test, ENT_QUOTES, 'UTF-8') . '</strong>.', "Reviewer's note", $note, 'See the review', self::learnerUrl((int) $session['id_track'])));
    }

    /** Course teachers and administrators, and whoever decided the session, when its learner files an appeal. */
    private static function notifyReviewersOfAppeal(array $session, string $message): void
    {
        $people = [];
        foreach (self::courseStaff((int) $session['id_test'], (int) $session['id_user']) as $person) {
            $people[(int) $person['idst']] = $person;
        }
        foreach (self::decisions((int) $session['id']) as $decision) {
            $by = (int) $decision['decided_by'];
            if ($by && $by !== (int) $session['id_user'] && !isset($people[$by])) {
                $row = sql_fetch_assoc(sql_query('SELECT idst, email FROM %adm_user WHERE idst = ' . $by));
                if ($row) {
                    $people[$by] = $row;
                }
            }
        }
        $learner = self::personName(sql_fetch_assoc(sql_query('SELECT firstname, lastname, userid FROM %adm_user WHERE idst = ' . (int) $session['id_user'])) ?: []);
        $test = self::testTitle($session);
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        self::sendNotice($session, array_values($people), "$learner · $test: appeal filed", "Proctoring appeal: $learner · $test",
            self::noticeEmail($e($learner) . ' appealed the review decision on their proctored test <strong>' . $e($test) . '</strong>.', 'Their appeal', $message, 'Answer the appeal', self::reviewUrl($session)));
    }

    /** Unread flag notifications of a user, newest first, for the header bell. */
    public static function unreadNotifications(int $idUser): array
    {
        return self::rows("SELECT n.*, s.id_track, s.id_user AS learner_id FROM proctorpro_notification n JOIN proctorpro_session s ON s.id = n.session_id
            WHERE n.id_user = $idUser AND n.read_at IS NULL ORDER BY n.id DESC LIMIT 10");
    }

    /** How many unread notifications a user has; unreadNotifications() returns only the newest ten. */
    public static function countUnreadNotifications(int $idUser): int
    {
        [$count] = sql_fetch_row(sql_query("SELECT COUNT(*) FROM proctorpro_notification n JOIN proctorpro_session s ON s.id = n.session_id
            WHERE n.id_user = $idUser AND n.read_at IS NULL")) ?: [0];

        return (int) $count;
    }

    public static function markNotificationsRead(int $idUser, int $sessionId): void
    {
        sql_query("UPDATE proctorpro_notification SET read_at = '" . self::now() . "' WHERE id_user = $idUser AND session_id = $sessionId AND read_at IS NULL");
    }

    // ----------------------------------------------------------------- uploads

    /** Store one recorder chunk. Idempotent: a retried upload of the same bytes succeeds. */
    public static function storeChunk(array $session, string $kind, int $segment, int $index, int $segmentOffsetMs, string $tmpFile, string $sha256, string $format = 'webm'): void
    {
        // WebM from Chrome, Edge and Firefox; fragmented MP4 from Safari
        if (!in_array($format, ['webm', 'mp4'], true) || !in_array($kind, self::MEDIA_KINDS, true) || $segment < 1 || $segment > 999 || $index < 0 || $index > 999999) {
            throw new \InvalidArgumentException('Invalid chunk coordinates');
        }
        $size = filesize($tmpFile);
        if ($size === false || $size <= 0 || $size > self::MAX_CHUNK_BYTES) {
            throw new \InvalidArgumentException('Invalid chunk size');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmpFile);
        if (!in_array($mime, ['video/webm', 'audio/webm', 'video/x-matroska', 'video/mp4', 'audio/mp4', 'video/quicktime', 'application/octet-stream'], true)) {
            throw new \InvalidArgumentException('Invalid chunk type');
        }
        if (!hash_equals(hash_file('sha256', $tmpFile), strtolower($sha256))) {
            throw new \InvalidArgumentException('Checksum mismatch');
        }

        $chunks = self::dir($session) . '/chunks';
        self::ensureDir($chunks);
        $base = sprintf('%s/%s-%03d', $chunks, $kind, $segment);
        $target = sprintf('%s-%06d.%s', $base, $index, $format);
        if (is_file($target)) {
            if (hash_equals(hash_file('sha256', $target), strtolower($sha256))) {
                return;
            }
            throw new \RuntimeException('A different chunk with this index already exists');
        }
        if (!is_file($base . '.json')) {
            file_put_contents($base . '.json', json_encode(['offset_ms' => max(0, $segmentOffsetMs)]));
        }
        if (!move_uploaded_file($tmpFile, $target) && !rename($tmpFile, $target)) {
            throw new \RuntimeException('Could not store the chunk');
        }
        @chmod($target, 0640);
    }

    // -------------------------------------------------------------- violations

    /** @return array{recorded: bool, count: int, auto_submit: bool} */
    public static function recordViolation(array $session, string $type, string $detail, int $offsetMs, ?string $jpeg): array
    {
        $types = self::VIOLATIONS;
        if (!isset($types[$type])) {
            throw new \InvalidArgumentException('Unknown violation type');
        }
        $id = (int) $session['id'];
        $now = self::now();
        $since = date('Y-m-d H:i:s', time() - self::SERVER_DEBOUNCE_SEC);
        $recent = sql_query("SELECT 1 FROM proctorpro_violation WHERE session_id = $id AND type = '$type' AND occurred_at >= '$since'");
        $recorded = !($recent && sql_num_rows($recent) > 0);

        if ($recorded) {
            $severity = $types[$type];
            $detailSql = sql_escape_string(mb_substr(trim($detail), 0, 255));
            sql_query("INSERT INTO proctorpro_violation (session_id, type, severity, occurred_at, offset_ms, detail)
                VALUES ($id, '$type', $severity, '$now', " . max(0, min($offsetMs, 86400000)) . ", '$detailSql')");
            $violationId = (int) sql_insert_id();
            if ($jpeg !== null && $violationId > 0 && self::saveJpeg($jpeg, self::dir($session) . "/snap-$violationId.jpg")) {
                sql_query("UPDATE proctorpro_violation SET snapshot = 'snap-$violationId.jpg' WHERE id = $violationId");
            }
            if ($severity > 0) {
                sql_query("UPDATE proctorpro_session SET violation_count = violation_count + 1, risk_score = risk_score + $severity WHERE id = $id");
            }
        }

        [$count] = sql_fetch_row(sql_query("SELECT COUNT(*) FROM proctorpro_violation WHERE session_id = $id AND severity >= 2")) ?: [0];
        $count = (int) $count;
        $threshold = (int) (self::testConfig((int) $session['id_test'])['auto_submit_after'] ?? 0);
        $autoSubmit = $threshold > 0 && $count >= $threshold;

        if ($recorded) {
            \Events::trigger('proctorpro.violation.recorded', [
                'session' => self::publicSession($session),
                'violation' => ['type' => $type, 'severity' => $types[$type], 'detail' => $detail, 'offset_ms' => $offsetMs, 'occurred_at' => $now],
                'count' => $count,
            ]);
            if ($autoSubmit && $count === $threshold) {
                \Events::trigger('proctorpro.violation.threshold_reached', ['session' => self::publicSession($session), 'count' => $count, 'threshold' => $threshold]);
            }
        }

        [$total] = sql_fetch_row(sql_query("SELECT violation_count FROM proctorpro_session WHERE id = $id")) ?: [0];

        // count: medium/high only, what auto-submit uses; total: every violation, what the learner and reviewer see
        return ['recorded' => $recorded, 'count' => $count, 'total' => (int) $total, 'auto_submit' => $autoSubmit];
    }

    public static function violations(int $sessionId): array
    {
        return self::rows("SELECT id, type, severity, occurred_at, offset_ms, detail, snapshot FROM proctorpro_violation WHERE session_id = $sessionId ORDER BY offset_ms ASC, id ASC");
    }

    // ------------------------------------------------------------ finalisation

    /**
     * Join each recorder segment's chunks into one playable file.
     * Safe to call repeatedly; runs when the review page is opened.
     */
    public static function finalize(array $session): array
    {
        if (!in_array($session['status'], ['ended', 'abandoned'], true)) {
            return $session;
        }
        $id = (int) $session['id'];
        $dir = self::dir($session);
        try {
            $groups = $formats = [];
            foreach (glob($dir . '/chunks/*-*-*.*') ?: [] as $file) {
                if (preg_match('/\/(screen|camera|roomscan)-(\d{3})-(\d{6})\.(webm|mp4)$/', $file, $m)) {
                    $groups[$m[1] . '-' . $m[2]][(int) $m[3]] = $file;
                    $formats[$m[1] . '-' . $m[2]] = $m[4];
                }
            }
            ksort($groups);

            $media = [];
            foreach ($groups as $name => $files) {
                ksort($files);
                $out = "$dir/$name." . $formats[$name];
                $fh = fopen($out, 'wb');
                if (!$fh) {
                    throw new \RuntimeException("Cannot write $out");
                }
                foreach ($files as $file) {
                    $in = fopen($file, 'rb');
                    stream_copy_to_stream($in, $fh);
                    fclose($in);
                }
                fclose($fh);
                self::addDuration($out);
                self::remux($out);

                $meta = json_decode((string) @file_get_contents("$dir/chunks/$name.json"), true) ?: [];
                [$kind, $segment] = explode('-', $name);
                $media[] = [
                    'kind' => $kind,
                    'segment' => (int) $segment,
                    'file' => basename($out),
                    'size' => filesize($out),
                    'offset_ms' => (int) ($meta['offset_ms'] ?? 0),
                    // a missing index means a chunk never arrived: playback may stop or jump there
                    'gaps' => array_values(array_diff(range(0, max(array_keys($files))), array_keys($files))),
                ];
            }

            foreach (glob($dir . '/chunks/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($dir . '/chunks');

            $json = sql_escape_string(json_encode($media));
            sql_query("UPDATE proctorpro_session SET status = 'ready', media = '$json', merge_error = NULL WHERE id = $id");
            $session = self::findSession($id);
            \Events::trigger('proctorpro.recording.ready', ['session' => self::publicSession($session), 'media' => $media]);
        } catch (\Throwable $e) {
            $attempts = (int) $session['merge_attempts'] + 1;
            $status = $attempts >= self::MAX_MERGE_ATTEMPTS ? 'failed' : $session['status'];
            $error = sql_escape_string(mb_substr($e->getMessage(), 0, 255));
            sql_query("UPDATE proctorpro_session SET merge_attempts = $attempts, merge_error = '$error', status = '$status' WHERE id = $id");
            $session = self::findSession($id);
            if ($status === 'failed') {
                \Events::trigger('proctorpro.recording.failed', ['session' => self::publicSession($session), 'error' => $e->getMessage()]);
            }
        }

        return $session;
    }

    /**
     * MediaRecorder output has no duration/cues, so browsers cannot seek in it.
     * A stream copy through ffmpeg (no re-encode) fixes that when an ffmpeg path is configured.
     */
    /**
     * Browser recordings are written as a live stream with no Duration, so players show an unknown
     * length and cannot seek. Reads the last block time and writes it into the Segment Info, the same
     * fix as the fix-webm-duration library. Any layout it does not expect is left untouched.
     * ponytail: no Cues index, so a seek in a very long file is slower than after the ffmpeg pass.
     */
    public static function addDuration(string $file): bool
    {
        $in = @fopen($file, 'rb');
        if (!$in) {
            return false;
        }
        $done = false;
        try {
            if (self::ebmlId($in) !== 0x1A45DFA3 || ($headerSize = self::ebmlSize($in)) < 0) {
                return false;
            }
            fseek($in, $headerSize, SEEK_CUR);
            if (self::ebmlId($in) !== 0x18538067) {
                return false;
            }
            $segSizePos = ftell($in);
            [$segSize, $segSizeLen] = self::ebmlSize($in, true);
            $info = null;
            $scale = 1000000;
            $last = -1;
            while (($pos = ftell($in)) !== false && ($id = self::ebmlId($in)) !== null) {
                [$size, $sizeLen] = self::ebmlSize($in, true);
                $start = ftell($in);
                if ($id === 0x1549A966) { // Info
                    $info = ['pos' => $pos, 'sizeLen' => $sizeLen, 'size' => $size, 'start' => $start];
                    while (ftell($in) < $start + $size && ($child = self::ebmlId($in)) !== null) {
                        $childSize = self::ebmlSize($in);
                        if ($childSize < 0) {
                            return false;
                        }
                        if ($child === 0x4489) {
                            return false; // already has a Duration
                        }
                        $child === 0x2AD7B1 ? $scale = self::ebmlUint($in, $childSize) : fseek($in, $childSize, SEEK_CUR);
                    }
                } elseif ($id === 0x1F43B675) { // Cluster, usually of unknown size: ends at the next Cluster
                    $clusterTime = 0;
                    while (($childPos = ftell($in)) !== false && ($child = self::ebmlId($in)) !== null) {
                        if ($child === 0x1F43B675 || $child === 0x1C53BB6B || $child === 0x1254C367) {
                            fseek($in, $childPos);
                            break;
                        }
                        $childSize = self::ebmlSize($in);
                        if ($childSize < 0) {
                            return false;
                        }
                        if ($child === 0xE7) {
                            $clusterTime = self::ebmlUint($in, $childSize);
                        } elseif ($child === 0xA3 && $childSize >= 4) { // SimpleBlock: track, int16 time, ...
                            $blockStart = ftell($in);
                            self::ebmlSize($in);
                            $rel = unpack('n', fread($in, 2))[1];
                            $last = max($last, $clusterTime + ($rel >= 0x8000 ? $rel - 0x10000 : $rel));
                            fseek($in, $blockStart + $childSize);
                        } else {
                            fseek($in, $childSize, SEEK_CUR);
                        }
                        if ($size >= 0 && ftell($in) >= $start + $size) {
                            break;
                        }
                    }
                } elseif ($id === 0x114D9B74 || $id === 0x1C53BB6B || $size < 0) {
                    return false; // a SeekHead or Cues would point past the bytes inserted below
                } else {
                    fseek($in, $start + $size);
                }
            }
            if (!$info || $last <= 0) {
                return false;
            }

            // Info is rewritten with an 8-byte size and a Duration (float, in TimecodeScale units) appended
            $grow = 8 - $info['sizeLen'] + 11;
            $tmp = $file . '.duration.webm';
            $out = fopen($tmp, 'wb');
            rewind($in);
            stream_copy_to_stream($in, $out, $segSizePos);
            if ($segSize >= 0) { // a known Segment size grows too; Chrome and Firefox write it as unknown
                if ($segSize + $grow >= (1 << (7 * $segSizeLen)) - 1) {
                    fclose($out); @unlink($tmp);

                    return false;
                }
                fwrite($out, self::ebmlSizeBytes($segSize + $grow, $segSizeLen));
            } else {
                fwrite($out, fread($in, $segSizeLen));
            }
            fseek($in, $segSizePos + $segSizeLen);
            stream_copy_to_stream($in, $out, $info['pos'] - $segSizePos - $segSizeLen);
            fwrite($out, "\x15\x49\xA9\x66" . self::ebmlSizeBytes($info['size'] + 11, 8));
            fseek($in, $info['start']);
            stream_copy_to_stream($in, $out, $info['size']);
            fwrite($out, "\x44\x89\x88" . pack('E', (float) ($last + 33000000 / $scale))); // + one frame (33 ms)
            stream_copy_to_stream($in, $out);
            fclose($out);
            $done = true;
        } finally {
            fclose($in);
        }
        $done = $done && rename($tmp, $file);

        return $done;
    }

    /** An EBML element ID (marker bits kept), or null at the end of the file. */
    private static function ebmlId($fh): ?int
    {
        $b = fread($fh, 1);
        if ($b === '' || $b === false) {
            return null;
        }
        $id = ord($b);
        for ($len = 1; $len <= 4 && !($id & (0x80 >> ($len - 1))); ++$len);

        return $len > 4 ? null : ($id << (8 * ($len - 1))) | self::ebmlUint($fh, $len - 1);
    }

    /** An EBML size (-1 = unknown), or [size, encoded length] when $withLength. */
    private static function ebmlSize($fh, bool $withLength = false)
    {
        $first = ord((string) fread($fh, 1));
        for ($len = 1; $len <= 8 && !($first & (0x80 >> ($len - 1))); ++$len);
        $value = (($first & (0xFF >> $len)) << (8 * ($len - 1))) | self::ebmlUint($fh, $len - 1);
        if ($value === (1 << (7 * $len)) - 1) {
            $value = -1;
        }

        return $withLength ? [$value, $len] : $value;
    }

    private static function ebmlUint($fh, int $size): int
    {
        return $size <= 0 ? 0 : array_reduce(str_split((string) fread($fh, $size)), fn ($v, $c) => ($v << 8) | ord($c), 0);
    }

    private static function ebmlSizeBytes(int $value, int $len): string
    {
        $bytes = '';
        for ($i = 0; $i < $len; ++$i, $value >>= 8) {
            $bytes = chr($value & 0xFF) . $bytes;
        }

        return chr(ord($bytes[0]) | (0x80 >> ($len - 1))) . substr($bytes, 1);
    }

    private static function remux(string $file): void
    {
        $ffmpeg = (string) self::setting('ffmpeg_path', '');
        if ($ffmpeg === '' || !is_executable($ffmpeg) || !function_exists('exec')) {
            return;
        }
        $tmp = $file . '.fixed.' . pathinfo($file, PATHINFO_EXTENSION); // ffmpeg picks the container from it
        exec(escapeshellarg($ffmpeg) . ' -y -v error -i ' . escapeshellarg($file) . ' -c copy ' . escapeshellarg($tmp) . ' 2>&1', $output, $code);
        if ($code === 0 && is_file($tmp) && filesize($tmp) > 0) {
            rename($tmp, $file);
        } else {
            @unlink($tmp);
        }
    }

    /** A session whose browser went silent is closed, so what was uploaded can still be reviewed. */
    public static function closeIfStale(array $session): array
    {
        $stale = time() - self::HEARTBEAT_TIMEOUT_MIN * 60;
        if ($session['status'] === 'active' && strtotime((string) $session['last_heartbeat_at']) < $stale) {
            self::endSession($session, 'connection_lost', 'abandoned');
            $session = self::findSession((int) $session['id']);
        }

        return $session;
    }

    /**
     * Closes silent sessions and assembles the recordings of finished ones, oldest first, so videos
     * are ready before a reviewer opens them. Run by the scheduler task "ProctorPro Retention Task".
     */
    public static function mergeFinished(int $limit = 20): array
    {
        $stale = date('Y-m-d H:i:s', time() - self::HEARTBEAT_TIMEOUT_MIN * 60);
        foreach (self::rows("SELECT * FROM proctorpro_session WHERE status = 'active' AND last_heartbeat_at < '$stale'") as $session) {
            self::closeIfStale($session);
        }
        $ready = $failed = 0;
        // ponytail: $limit sessions per run keeps one run short; raise it if a backlog builds up
        foreach (array_slice(self::rows("SELECT * FROM proctorpro_session WHERE status IN ('ended', 'abandoned') ORDER BY id"), 0, $limit) as $session) {
            self::finalize($session)['status'] === 'ready' ? ++$ready : ++$failed;
        }

        return ['success' => true, 'message' => "merged $ready recording(s)" . ($failed ? ", $failed failed" : '')];
    }

    /**
     * Deletes the recordings, photos, snapshots and violations of finished sessions older than the
     * retention period (0 = keep). Run by the scheduler task "ProctorPro Retention Task".
     */
    public static function purgeExpired(?int $days = null): array
    {
        $days = $days ?? (int) self::setting('retention_days', 0);
        if ($days <= 0) {
            return ['success' => true, 'message' => 'retention off'];
        }
        $before = date('Y-m-d H:i:s', time() - $days * 86400);
        $purged = 0;
        foreach (self::rows("SELECT * FROM proctorpro_session WHERE status <> 'active' AND started_at < '$before'") as $session) {
            self::deleteSession($session);
            ++$purged;
        }

        return ['success' => true, 'message' => "purged $purged session(s) older than $days days"];
    }

    /** Removes a session's files and every row that belongs to it. */
    public static function deleteSession(array $session): void
    {
        $dir = self::dir($session);
        foreach (array_merge(glob($dir . '/chunks/*') ?: [], glob($dir . '/*') ?: []) as $file) {
            is_file($file) && unlink($file);
        }
        @rmdir($dir . '/chunks');
        @rmdir($dir);
        foreach (['proctorpro_violation', 'proctorpro_decision', 'proctorpro_appeal', 'proctorpro_notification'] as $table) {
            sql_query("DELETE FROM $table WHERE session_id = " . (int) $session['id']);
        }
        sql_query('DELETE FROM proctorpro_session WHERE id = ' . (int) $session['id']);
    }

    /** A learner's attempt was reset or its test deleted: its proctoring evidence goes with it. */
    public static function deleteForTracks(array $idTracks): int
    {
        $ids = implode(',', array_map('intval', $idTracks) ?: [0]);
        $sessions = self::rows("SELECT * FROM proctorpro_session WHERE id_track IN ($ids)");
        array_map([self::class, 'deleteSession'], $sessions);

        return count($sessions);
    }

    /** The admin's privacy notice, followed by the retention period actually configured. */
    public static function privacyHtml(): string
    {
        $days = (int) self::setting('retention_days', 0);

        return self::setting('privacy_notice', self::DEFAULT_PRIVACY_NOTICE)
            . '<p><strong>How long it is kept:</strong> '
            . ($days > 0 ? "recordings, photos and snapshots are deleted $days days after the session." : 'until an administrator deletes it.')
            . '</p>';
    }

    // ------------------------------------------------------------------ people

    public static function personName(array $row): string
    {
        return trim(($row['firstname'] ?? '') . ' ' . ($row['lastname'] ?? '')) ?: ltrim((string) ($row['userid'] ?? ''), '/');
    }

    // --------------------------------------------------- decisions and appeals

    /** Every decision is kept: the latest one is the session's current outcome. */
    public static function decide(array $session, string $decision, string $notes, int $byUser): bool
    {
        if (!isset(self::DECISIONS[$decision])) {
            return false;
        }
        $id = (int) $session['id'];
        $notesSql = sql_escape_string(mb_substr(trim($notes), 0, 5000));
        $ok = (bool) sql_query("INSERT INTO proctorpro_decision (session_id, decision, notes, decided_by, decided_at) VALUES ($id, '$decision', '$notesSql', $byUser, '" . self::now() . "')");
        if ($ok) {
            self::notifyLearner($session, 'Your proctoring review: ' . self::DECISIONS[$decision][0],
                'A reviewer checked the recording of your proctored test and marked it <strong>' . self::DECISIONS[$decision][0] . '</strong>.', $notes);
            \Events::trigger('proctorpro.session.decided', ['session' => self::publicSession($session), 'decision' => $decision, 'notes' => $notes, 'decided_by' => $byUser]);
        }

        return $ok;
    }

    /** Newest first, with the reviewer's name. */
    public static function decisions(int $sessionId): array
    {
        return self::rows("SELECT d.*, u.firstname, u.lastname, u.userid FROM proctorpro_decision d LEFT JOIN %adm_user u ON u.idst = d.decided_by WHERE d.session_id = $sessionId ORDER BY d.id DESC");
    }

    /** session id => its latest decision row, for a list of sessions */
    public static function latestDecisions(array $sessionIds): array
    {
        $ids = implode(',', array_map('intval', $sessionIds)) ?: '0';
        $latest = [];
        foreach (self::rows("SELECT * FROM proctorpro_decision WHERE session_id IN ($ids) ORDER BY id ASC") as $row) {
            $latest[(int) $row['session_id']] = $row;
        }

        return $latest;
    }

    public static function appeals(int $sessionId): array
    {
        return self::rows("SELECT a.*, u.firstname, u.lastname, u.userid FROM proctorpro_appeal a LEFT JOIN %adm_user u ON u.idst = a.responded_by WHERE a.session_id = $sessionId ORDER BY a.id DESC");
    }

    /** session id => number of open appeals */
    public static function openAppeals(array $sessionIds): array
    {
        $ids = implode(',', array_map('intval', $sessionIds)) ?: '0';
        $open = [];
        foreach (self::rows("SELECT session_id, COUNT(*) AS n FROM proctorpro_appeal WHERE status = 'open' AND session_id IN ($ids) GROUP BY session_id") as $row) {
            $open[(int) $row['session_id']] = (int) $row['n'];
        }

        return $open;
    }

    /** One appeal per session, by the learner it is about, once a decision exists. */
    public static function submitAppeal(array $session, int $idUser, string $message): void
    {
        $id = (int) $session['id'];
        $message = trim($message);
        if ((int) $session['id_user'] !== $idUser) {
            throw new \DomainException('Not your session');
        }
        if (!self::decisions($id)) {
            throw new \InvalidArgumentException('This session has not been reviewed yet');
        }
        if (self::appeals($id)) {
            throw new \InvalidArgumentException('An appeal was already submitted for this session');
        }
        if (mb_strlen($message) < 10 || mb_strlen($message) > 2000) {
            throw new \InvalidArgumentException('Explain your appeal in 10 to 2000 characters');
        }
        $msg = sql_escape_string($message);
        sql_query("INSERT INTO proctorpro_appeal (session_id, id_user, message, status, created_at) VALUES ($id, $idUser, '$msg', 'open', '" . self::now() . "')");
        self::notifyReviewersOfAppeal($session, $message);
        \Events::trigger('proctorpro.appeal.submitted', ['session' => self::publicSession($session), 'appeal' => ['message' => $message]]);
    }

    public static function answerAppeal(int $appealId, string $status, string $response, int $byUser): ?array
    {
        $appeal = sql_fetch_assoc(sql_query("SELECT * FROM proctorpro_appeal WHERE id = $appealId"));
        if (!$appeal || !in_array($status, ['upheld', 'rejected'], true)) {
            return null;
        }
        $resp = sql_escape_string(mb_substr(trim($response), 0, 5000));
        sql_query("UPDATE proctorpro_appeal SET status = '$status', response = '$resp', responded_by = $byUser, responded_at = '" . self::now() . "' WHERE id = $appealId");
        $session = self::findSession((int) $appeal['session_id']);
        if ($session) {
            self::notifyLearner($session, 'Your appeal was ' . $status,
                'A reviewer answered your appeal about your proctored test: it was <strong>' . $status . '</strong>' . ($status === 'upheld' ? '. If the decision changes as a result, the new decision is shown with the review' : ', so the review decision stands') . '.', $response);
        }
        \Events::trigger('proctorpro.appeal.answered', ['session' => self::publicSession($session), 'appeal' => ['status' => $status, 'response' => $response]]);

        return $session;
    }

    // ------------------------------------------------------------------ review

    public static function sessionsForTrack(int $idTrack): array
    {
        return self::rows("SELECT * FROM proctorpro_session WHERE id_track = $idTrack ORDER BY id DESC");
    }

    /** high (9+), medium (4-8) or low: the risk score bands of the review page */
    public static function riskLevel(int $riskScore): string
    {
        return $riskScore >= 9 ? 'high' : ($riskScore >= 4 ? 'medium' : 'low');
    }

    /**
     * Per attempt of a test, for the grade book: sessions, flags (all violations), the highest risk score, and the
     * flagged sessions still without a reviewer's decision. One query for the whole test, cached per request.
     */
    public static function trackSummaries(int $idTest): array
    {
        static $cache = [];
        if (isset($cache[$idTest])) {
            return $cache[$idTest];
        }
        $sessions = self::rows("SELECT id, id_track, violation_count, risk_score, end_reason FROM proctorpro_session WHERE id_test = $idTest");
        $decided = self::latestDecisions(array_column($sessions, 'id'));
        $out = [];
        foreach ($sessions as $s) {
            $t = (int) $s['id_track'];
            $out[$t] = $out[$t] ?? ['sessions' => 0, 'flags' => 0, 'max_risk' => 0, 'to_review' => 0, 'auto_submitted' => false];
            $out[$t]['sessions']++;
            $out[$t]['flags'] += (int) $s['violation_count'];
            $out[$t]['max_risk'] = max($out[$t]['max_risk'], (int) $s['risk_score']);
            $out[$t]['auto_submitted'] = $out[$t]['auto_submitted'] || $s['end_reason'] === 'auto_submitted';
            if (((int) $s['violation_count'] > 0 || $s['end_reason'] === 'auto_submitted') && empty($decided[(int) $s['id']])) {
                $out[$t]['to_review']++;
            }
        }

        return $cache[$idTest] = $out;
    }

    /** Attempts of a test that have at least one proctoring session, cached per request. */
    public static function trackIdsWithSessions(int $idTest): array
    {
        static $cache = [];
        if (!isset($cache[$idTest])) {
            $cache[$idTest] = [];
            foreach (self::rows("SELECT DISTINCT id_track FROM proctorpro_session WHERE id_test = $idTest") as $row) {
                $cache[$idTest][(int) $row['id_track']] = true;
            }
        }

        return $cache[$idTest];
    }

    /** Admins, or a tutor/teacher of the current course that contains this test. */
    public static function canReview(int $idTest): bool
    {
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if (in_array($user->getUserLevelId(), [ADMIN_GROUP_GODADMIN, ADMIN_GROUP_ADMIN], true)) {
            return true;
        }
        // tutor level or above in a course that contains the test (from the database, so links in
        // emails and notifications work without entering the course first)
        $idUser = (int) $user->getIdSt();

        return sql_num_rows(sql_query("SELECT 1 FROM %lms_courseuser cu JOIN %lms_organization o ON o.idCourse = cu.idCourse
            WHERE cu.idUser = $idUser AND cu.level >= 4 AND o.objectType = 'test' AND o.idResource = $idTest")) > 0;
    }

    // -------------------------------------------------------------------- html

    public const DETECTOR_LABELS = [
        'screen' => 'Record the screen',
        'camera' => 'Record camera and microphone',
        'identity' => 'Identity lock (the enrolled face must stay the same)',
        'face' => 'Face presence (no face, several faces, spoof)',
        'noise' => 'Noise and voice detection',
        'tab' => 'Tab, window and application switching',
        'fullscreen' => 'Fullscreen enforcement',
        'monitors' => 'Extra monitor detection',
        'clipboard' => 'Block copy, paste and right click',
        'idcheck' => 'Photo ID check (the ID photo must match the learner)',
        'roomscan' => 'Room and desk scan (20 s recording before the exam)',
        'gaze' => 'Looking away from the screen',
        'talking' => 'Talking (voice detection, quieter than noise)',
    ];

    public static function assetUrl(string $file): string
    {
        $url = Get::rel_path('base') . '/plugins/ProctorPro/assets/' . $file;
        $path = _plugins_ . '/ProctorPro/assets/' . $file;

        // version by modification time so browsers pick up a new release
        return $file !== '' && is_file($path) ? $url . '?v=' . filemtime($path) : $url;
    }

    /** Checkbox list of the checks, shared by the admin page and the test options. */
    public static function detectorChecklist(string $name, array $selected, string $idPrefix): string
    {
        $html = '';
        foreach (self::DETECTOR_LABELS as $key => $label) {
            $id = $idPrefix . $key;
            $html .= '<div class="form-check"><input class="form-check-input" type="checkbox" name="' . $name . '[]" id="' . $id . '" value="' . $key . '"'
                . (in_array($key, $selected, true) ? ' checked' : '') . '><label class="form-check-label" for="' . $id . '">' . $label . '</label></div>';
        }

        return $html;
    }

    /** [label, tone] of a session's outcome */
    public static function outcome(array $session): array
    {
        if ($session['status'] === 'active') {
            return ['In progress', 'primary'];
        }

        return self::OUTCOMES[$session['end_reason']] ?? [ucfirst(str_replace('_', ' ', (string) $session['end_reason'])), 'secondary'];
    }

    public static function describe(array $config): string
    {
        $auto = (int) $config['auto_submit_after'];

        $alerts = array_filter(['email' => !empty($config['notify_email']), 'in-app' => !empty($config['notify_app'])]);

        return count($config['detectors']) . ' of ' . count(self::DETECTORS) . ' checks, '
            . ($auto > 0 ? "auto-submit after $auto violations" : 'no auto-submit')
            . ($alerts ? ', ' . implode(' and ', array_keys($alerts)) . ' alerts' : '');
    }

    /** Proctoring section of the test options form. */
    public static function optionsHtml(int $idTest): string
    {
        $row = self::testRow($idTest);
        $global = self::globalDefaults();
        $enabled = $row && (int) $row['enabled'];
        $useDefaults = !$row || (int) $row['use_defaults'];
        // custom values start from the global ones until the test has its own
        $detectors = $row && !(int) $row['use_defaults'] ? self::cleanDetectors(explode(',', (string) $row['detectors'])) : $global['detectors'];
        $auto = $row && !(int) $row['use_defaults'] ? (int) $row['auto_submit_after'] : $global['auto_submit_after'];
        $notifyEmail = $row && !(int) $row['use_defaults'] ? (int) $row['notify_email'] : (int) $global['notify_email'];
        $notifyApp = $row && !(int) $row['use_defaults'] ? (int) $row['notify_app'] : (int) $global['notify_app'];

        return '<hr class="my-4 border-light-subtle"><div class="form-section-header mb-3"><h4 class="form-section-title mb-1">Proctoring (ProctorPro)</h4></div>'
            . '<input type="hidden" name="proctorpro_form" value="1">'
            . '<div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="proctorpro_enabled" id="proctorpro_enabled" value="1"' . ($enabled ? ' checked' : '') . '>'
            . '<label class="form-check-label fw-semibold" for="proctorpro_enabled">Proctor this test</label></div>'
            . '<fieldset class="mb-3 ms-4" id="proctorpro-settings"><legend class="fs-6">Settings</legend>'
            . '<div class="form-check"><input class="form-check-input" type="radio" name="proctorpro_mode" id="proctorpro_mode_global" value="global"' . ($useDefaults ? ' checked' : '') . '>'
            . '<label class="form-check-label" for="proctorpro_mode_global">Use the global ProctorPro settings <span class="text-muted">(' . self::describe($global) . ')</span></label></div>'
            . '<div class="form-check"><input class="form-check-input" type="radio" name="proctorpro_mode" id="proctorpro_mode_custom" value="custom"' . ($useDefaults ? '' : ' checked') . '>'
            . '<label class="form-check-label" for="proctorpro_mode_custom">Use custom settings for this test</label></div>'
            . '<fieldset class="mt-2 ms-4" id="proctorpro-custom"' . ($useDefaults ? ' hidden' : '') . '><legend class="fs-6">Checks for this test</legend>'
            . self::detectorChecklist('proctorpro_detectors', $detectors, 'proctorpro_d_')
            . '<div class="mt-2"><label class="form-label" for="proctorpro_auto_submit_after">Submit the test automatically after this many medium or high violations (0 = never)</label>'
            . '<input class="form-control" style="max-width:10rem" type="number" min="0" max="999" name="proctorpro_auto_submit_after" id="proctorpro_auto_submit_after" value="' . $auto . '"></div>'
            . '<fieldset class="mt-2"><legend class="fs-6">When an attempt is flagged, alert the course teachers and administrators</legend>'
            . '<div class="form-check"><input class="form-check-input" type="checkbox" name="proctorpro_notify_email" id="proctorpro_notify_email" value="1"' . ($notifyEmail ? ' checked' : '') . '>'
            . '<label class="form-check-label" for="proctorpro_notify_email">By email</label></div>'
            . '<div class="form-check"><input class="form-check-input" type="checkbox" name="proctorpro_notify_app" id="proctorpro_notify_app" value="1"' . ($notifyApp ? ' checked' : '') . '>'
            . '<label class="form-check-label" for="proctorpro_notify_app">In the notification bell</label></div></fieldset>'
            . '</fieldset></fieldset>'
            . '<script>document.querySelectorAll(\'input[name="proctorpro_mode"]\').forEach(function (r) { r.addEventListener(\'change\', function () {'
            . ' document.getElementById(\'proctorpro-custom\').hidden = document.getElementById(\'proctorpro_mode_global\').checked; }); });</script>';
    }

    /** check => [what the learner is told, violation type whose severity is shown] */
    public const MONITORED = [
        'idcheck' => ['Before you start, you show a photo ID to the camera', null],
        'roomscan' => ['Before you start, you film your room and desk with the camera', null],
        'face' => ['Another person in camera view', 'MULTIPLE_FACES'],
        'camera' => ['Your camera stops or is blocked', 'CAMERA_LOST'],
        'identity' => ['A different person taking the test', 'FACE_MISMATCH'],
        'screen' => ['Stopping screen sharing', 'SCREEN_SHARE_STOPPED'],
        'monitors' => ['Using a second monitor', 'MULTIPLE_MONITORS'],
        'tab' => ['Switching to another tab, window or application', 'TAB_HIDDEN'],
        'fullscreen' => ['Leaving fullscreen', 'FULLSCREEN_EXIT'],
        'gaze' => ['Looking away from the screen for several seconds', 'LOOKING_AWAY'],
        'talking' => ['Talking', 'TALKING'],
        'noise' => ['Loud noise in the room', 'NOISE'],
        'clipboard' => ['Copying or pasting', 'CLIPBOARD'],
    ];

    /** What this test watches for and how serious each flag is, built from its enabled checks. */
    public static function monitoredHtml(array $testConfig): string
    {
        $level = [0 => 'Logged only', 1 => 'Logged only', 2 => 'Medium', 3 => 'High'];
        $items = '';
        foreach (self::MONITORED as $check => [$text, $type]) {
            if (!in_array($check, $testConfig['detectors'], true)) {
                continue;
            }
            $items .= '<li>' . $text . ($type ? ' <span class="proctorpro-level proctorpro-level--' . self::VIOLATIONS[$type] . '">' . $level[self::VIOLATIONS[$type]] . '</span>' : '') . '</li>';
            if ($check === 'face') { // the face check also covers leaving the view
                $items .= '<li>Leaving the camera view <span class="proctorpro-level proctorpro-level--2">Medium</span></li>';
            }
        }
        if ($items === '') {
            return '';
        }
        $auto = (int) ($testConfig['auto_submit_after'] ?? 0);
        $away = (int) self::setting('max_away_seconds', 0);
        $breaks = (int) self::setting('break_minutes', 0) > 0 ? '<li>Breaks taken with the <em>Take a break</em> button <span class="proctorpro-level proctorpro-level--0">Logged only</span></li>' : '';

        return '<details class="proctorpro-privacy proctorpro-monitored"><summary>What is monitored during this test</summary><ul>' . $items . $breaks . '</ul>'
            . '<p>' . ($auto > 0 ? "After $auto medium or high flags your test is submitted automatically." : 'Your test is never submitted automatically; a reviewer looks at every flag.')
            . ($away > 0 && in_array('face', $testConfig['detectors'], true) ? " Being out of camera view for $away seconds also submits it." : '')
            . ' A flag is not a decision: a reviewer checks the recording first, and you can appeal the result.</p></details>';
    }

    /** Rules, consent and the browser runtime on the test intro page. */
    public static function introHtml(int $idTest, int $idTrack, array $testConfig): string
    {
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $config = [
            'idTrack' => $idTrack,
            'detectors' => $testConfig['detectors'],
            'endpoint' => 'ajax.server.php?r=lms/proctorpro/',
            'signature' => \Util::getSignature(),
            'assets' => self::assetUrl(''),
            'faceMatchThreshold' => (float) self::setting('face_match_threshold', 0.5),
            'noiseThresholdDb' => (int) self::setting('noise_threshold_db', -35),
            'priorEmbedding' => self::firstEmbedding($idTrack),
            'maxAwaySeconds' => (int) self::setting('max_away_seconds', 0),
            'breakMinutes' => (int) self::setting('break_minutes', 0),
            'userName' => trim($user->getFirstName() . ' ' . $user->getLastName()),
        ];

        return '<link rel="stylesheet" href="' . self::assetUrl('proctorpro.css') . '">'
            . '<section id="proctorpro-intro" class="proctorpro-intro" aria-labelledby="proctorpro-intro-title">'
            . '<h3 id="proctorpro-intro-title">This test is proctored</h3>'
            . '<div class="proctorpro-rules">' . self::setting('rules', '') . '</div>'
            . '<div class="form-check"><input class="form-check-input" type="checkbox" id="proctorpro-consent">'
            . '<label class="form-check-label" for="proctorpro-consent">I have read the rules and agree that my camera, microphone and screen are recorded and reviewed for this test.</label></div>'
            . self::monitoredHtml($testConfig)
            . '<details class="proctorpro-privacy"><summary>How your data is handled</summary>' . self::privacyHtml() . '</details>'
            . ((int) self::setting('break_minutes', 0) > 0 ? '<p class="proctorpro-note"><strong>Breaks:</strong> you may take breaks of up to ' . (int) self::setting('break_minutes', 0) . ((int) self::setting('break_minutes', 0) === 1 ? ' minute' : ' minutes') . ' in total with the <em>Take a break</em> button. Your test time keeps running during a break.</p>' : '')
            . '<p class="proctorpro-note"><strong>You need:</strong> a computer with one monitor, a webcam, a microphone, a stable internet connection and a recent Chrome, Edge, Firefox or Safari, in a quiet, well-lit room. Your browser asks for camera, microphone and screen access when you start.</p>'
            . '<div class="proctorpro-check"><button type="button" class="forma-button forma-button--light" id="proctorpro-check">Test my setup</button>'
            . '<span id="proctorpro-check-result" role="status"></span></div>'
            . self::learnerOutcomesHtml($idTrack)
            . '</section>'
            // JSON_HEX_* keeps names and settings from closing the script element
            . '<script>window.ProctorProConfig = ' . json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>'
            . '<script src="' . self::assetUrl('proctorpro.js') . '"></script>';
    }

    /** The learner's reviewed sessions of this attempt: decision, notes, and an appeal box. */
    public static function learnerOutcomesHtml(int $idTrack): string
    {
        $sessions = self::sessionsForTrack($idTrack);
        $latest = self::latestDecisions(array_column($sessions, 'id'));
        if (!$latest) {
            return '';
        }
        // the learner is looking at their results: the bell's review notices for them are read
        $me = (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        foreach ($sessions as $session) {
            if ((int) $session['id_user'] === $me) {
                self::markNotificationsRead($me, (int) $session['id']);
            }
        }
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $html = '<div class="proctorpro-outcomes"><h4>Proctoring review results</h4><ul>';
        foreach ($sessions as $index => $session) {
            $decision = $latest[(int) $session['id']] ?? null;
            if (!$decision) {
                continue;
            }
            [$label, $tone] = self::DECISIONS[$decision['decision']];
            $appeal = self::appeals((int) $session['id'])[0] ?? null;
            $html .= '<li><p><strong>Session ' . (count($sessions) - $index) . '</strong> · ' . $e($session['started_at'])
                . ' · <span class="badge text-bg-' . $tone . '">' . $label . '</span></p>'
                . ($decision['notes'] !== '' && $decision['notes'] !== null ? '<p class="proctorpro-outcomes__notes">' . nl2br($e($decision['notes'])) . '</p>' : '');
            if ($appeal) {
                $html .= '<p class="proctorpro-outcomes__appeal">Your appeal: <em>' . ($appeal['status'] === 'open' ? 'waiting for a reviewer' : $e($appeal['status'])) . '</em>'
                    . ($appeal['response'] ? '<br>Reviewer\'s answer: ' . nl2br($e($appeal['response'])) : '') . '</p>';
            } else {
                // no <form>: this sits inside the test's own form
                $id = (int) $session['id'];
                $html .= '<details class="proctorpro-appeal"><summary>Appeal this decision</summary>'
                    . '<label class="form-label" for="pp-appeal-' . $id . '">Explain why the decision should be reviewed again</label>'
                    . '<textarea class="form-control" id="pp-appeal-' . $id . '" rows="3" maxlength="2000"></textarea>'
                    . '<button type="button" class="forma-button mt-2" data-appeal="' . $id . '">Send appeal</button>'
                    . '<span class="proctorpro-appeal__status" role="status"></span></details>';
            }
            $html .= '</li>';
        }

        return $html . '</ul></div>';
    }

    // ----------------------------------------------------------------- helpers

    public static function dir(array $session): string
    {
        return _files_lms_ . '/proctorpro/' . preg_replace('/[^a-f0-9]/', '', (string) $session['storage_dir']);
    }

    /** Session fields that are safe to hand to other plugins (no token). */
    public static function publicSession(array $session): array
    {
        return array_intersect_key($session, array_flip(['id', 'id_track', 'id_user', 'id_test', 'status', 'end_reason', 'started_at', 'ended_at', 'violation_count', 'risk_score']));
    }

    public static function saveJpeg(string $dataUrl, string $path): bool
    {
        if (!preg_match('#^data:image/jpeg;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            return false;
        }
        $bytes = base64_decode($m[1], true);
        if ($bytes === false || strlen($bytes) > self::MAX_JPEG_BYTES || strncmp($bytes, "\xFF\xD8\xFF", 3) !== 0) {
            return false;
        }
        self::ensureDir(dirname($path));

        return file_put_contents($path, $bytes) !== false;
    }

    /** Fetch every row first: the MSSQL driver cannot run other queries while a result set is open. */
    public static function rows(string $sql): array
    {
        $rows = [];
        $res = sql_query($sql);
        while ($res && ($row = sql_fetch_assoc($res))) {
            $rows[] = $row;
        }

        return $rows;
    }

    public static function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    private static function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create storage directory');
        }
    }

}
