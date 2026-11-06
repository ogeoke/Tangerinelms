<?php
// Usage: php plugins/Proctoring/tests/proctoring_notify.php
// Tests the messages of the Proctoring plugin: ONE summary e-mail with a CSV for a test that is over (never one message for each violation), the
// learner told once, the platform told once a day, and that everything is wired. No database and no mail: queries are answered with prepared rows and the
// messages are caught; the CSV files are real files in a temporary folder.

namespace {
define('PROCTORING_TEST', 1);
$tmp = sys_get_temp_dir() . '/proctoring_notify_test_' . getmypid();
@mkdir($tmp . '/files/appLms/proctoring', 0777, true);
define('_files_lms_', $tmp . '/files/appLms');
define('_base_', $tmp);

$GLOBALS['queries'] = [];
$GLOBALS['answers'] = [];
$GLOBALS['cursor'] = [];
function sql_query($sql)
{
    $GLOBALS['queries'][] = $sql;
    foreach ($GLOBALS['answers'] as $pattern => $rows) {
        if (preg_match($pattern, $sql)) {
            $GLOBALS['cursor'][$sql] = $rows;

            return $sql;
        }
    }
    $GLOBALS['cursor'][$sql] = [];

    return $sql;
}
function sql_fetch_assoc($result)
{
    return array_shift($GLOBALS['cursor'][$result]) ?: false;
}
function sql_escape_string($text)
{
    return addslashes((string) $text);
}
function isCloudInstance()
{
    return $GLOBALS['cloud'];
}
$GLOBALS['cloud'] = true;

$failed = 0;
$check = static function (string $name, bool $ok) use (&$failed): void {
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n";
    if (!$ok) {
        ++$failed;
    }
};
$given = static function (array $a): void {
    $GLOBALS['answers'] = $a;
    $GLOBALS['queries'] = [];
    $GLOBALS['events'] = [];
    $GLOBALS['mails'] = [];
};
$sent = static function (string $needle): int {
    return count(array_filter($GLOBALS['queries'], static function ($q) use ($needle) { return strpos($q, $needle) !== false; }));
};

require __DIR__ . '/../Features/lib/ProctoringSummary.php';
ProctoringAudit::$sink = static function (string $action, array $event): void { $GLOBALS['events'][] = $event + ['action' => $action]; };
$GLOBALS['dispatch'] = PluginEventNotifier::SENT;
PluginEventNotifier::$dispatcher = static function (array $def, array $recipients, string $subject, string $html, array $attachments): string { if ($GLOBALS['dispatch'] === PluginEventNotifier::SENT) { $GLOBALS['mails'][] = compact('def', 'recipients', 'subject', 'html', 'attachments'); } return $GLOBALS['dispatch']; };
PluginEventNotifier::$adminIdsHook = static function (?int $tenant): array { return $tenant === 7 ? [] : [101, 102]; };
ProctoringNotify::$platformIds = static function (): array { return [1]; };

$now = strtotime('2026-10-26 12:00:00');
$ago = static function (float $hours) use ($now) { return date('Y-m-d H:i:s', (int) ($now - $hours * 3600)); };
$attempt = static function (int $id, int $test, string $title, string $status, string $start, string $end, ?int $tenant, string $first = 'Ada', string $last = 'Obi') {
    return ['idTrack' => (string) $id, 'idTest' => (string) $test, 'date_attempt' => $start, 'date_end_attempt' => $end, 'score' => '40', 'score_status' => $status, 'userid' => '/' . strtolower($first), 'firstname' => $first, 'lastname' => $last,
        'tenant_id' => $tenant === null ? null : (string) $tenant, 'test_title' => $title, 'course_name' => 'Safety'];
};
$readyQuery = '/FROM learning_testtrack tt JOIN learning_test t ON t\.idTest = tt\.idTest AND t\.enable_proctoring = 1/';

// which tests are over
$given([$readyQuery => [
    $attempt(1, 10, 'Over test', 'valid', $ago(7), $ago(6.5), null),
    $attempt(2, 10, 'Over test', 'not_passed', $ago(6), $ago(5), null, 'Ben', 'Eze'),
    $attempt(3, 10, 'Over test', 'not_complete', $ago(30), $ago(30), null, 'Cy', 'Ali'),          // abandoned long ago: left out
    $attempt(4, 11, 'Running test', 'valid', $ago(8), $ago(7), null),
    $attempt(5, 11, 'Running test', 'doing', $ago(1), $ago(1), null, 'Dan', 'Uko'),               // someone is taking it now
    $attempt(6, 12, 'Too recent test', 'valid', $ago(2), $ago(1), null),                          // ended 1 hour ago, the quiet time is 3
    $attempt(7, 13, 'Switched off test', 'valid', $ago(9), $ago(8), 5),
], "/param_name = 'Proctoring_summary_email' AND tenant_id = 5/" => [['param_value' => 'off']]]);
$ready = ProctoringSummary::ready($now);
$check('ready: only the test that is over, with its finished attempts (an abandoned attempt is left out)', count($ready) === 1 && $ready[0]['title'] === 'Over test' && count($ready[0]['attempts']) === 2);
$check('ready: a test with an attempt still running, one that ended too recently, and a client that switched it off are not sent', !in_array('Running test', array_column($ready, 'title'), true) && !in_array('Too recent test', array_column($ready, 'title'), true) && !in_array('Switched off test', array_column($ready, 'title'), true));
$given([$readyQuery => [$attempt(6, 12, 'Quiet test', 'valid', $ago(2), $ago(1), null)], "/param_name = 'Proctoring_summary_quiet_hours' AND tenant_id IS NULL/" => [['param_value' => '0']]]);
$check('ready: with 0 quiet hours the test is sent at once when nobody is running it', count(ProctoringSummary::ready($now)) === 1);
$check('settings: the hours are a whole number from 0 to 72, anything else is 3', ProctoringSummary::cleanQuiet('5') === 5 && ProctoringSummary::cleanQuiet('900') === 72 && ProctoringSummary::cleanQuiet('x') === 3 && ProctoringSummary::cleanQuiet('-2') === 3);

// the file: the violations of each kind, most first, safe for a spreadsheet
$violations = ['/FROM proctoring_violations WHERE testtrack_id IN/' => [
    ['testtrack_id' => '1', 'violation_type' => 'TAB_SWITCHED', 'n' => '12'], ['testtrack_id' => '1', 'violation_type' => 'NO_FACE_DETECTED', 'n' => '3'], ['testtrack_id' => '2', 'violation_type' => 'TAB_SWITCHED', 'n' => '1'],
], '/FROM proctoring_review WHERE testtrack_id IN/' => [['testtrack_id' => '1', 'status' => 'flagged']], '/FROM proctoring_consent WHERE testtrack_id IN/' => [['testtrack_id' => '1']],
    '/FROM proctoring_media WHERE testtrack_id IN/' => [['testtrack_id' => '1', 'deleted_at' => null]]];
$given([$readyQuery => [
    $attempt(1, 10, '=HYPERLINK("x")', 'valid', $ago(7), $ago(6.5), null, '=evil', 'Obi'),
    $attempt(2, 10, '=HYPERLINK("x")', 'not_passed', $ago(6), $ago(5), null, 'Ben', 'Eze'),
] ] + $violations);
$g = ProctoringSummary::ready($now)[0];
$csv = ProctoringSummary::csv($g);
$lines = array_values(array_filter(preg_split('/\r?\n/', ltrim($csv, "\xEF\xBB\xBF"))));
$check('csv: it starts with the mark Excel looks for, a heading line and one line for each attempt', substr($csv, 0, 3) === "\xEF\xBB\xBF" && count($lines) === 3 && strpos($lines[0], 'Tab switched') !== false && strpos($lines[0], 'Violations in all') !== false);
$check('csv: the attempt with the most violations comes first, with its figures, its flag, consent and recording', strpos($lines[1], ',12,3,0,0,0,0,15,') !== false && strpos($lines[1], 'Flagged') !== false && strpos($lines[1], 'Yes') !== false && strpos($lines[1], 'Kept') !== false);
$check('csv: a cell that starts like a formula is made text', strpos($csv, "'=HYPERLINK") !== false && strpos($csv, "'=evil") !== false && strpos($csv, ',=HYPERLINK') === false);
$check('csv: an attempt with no violation is there too, not reviewed', strpos($lines[2], 'Not reviewed') !== false && strpos($lines[2], 'None') !== false);

// one e-mail for the whole test
$given([$readyQuery => [
    $attempt(1, 10, 'Over test', 'valid', $ago(7), $ago(6.5), null),
    $attempt(2, 10, 'Over test', 'not_passed', $ago(6), $ago(5), null, 'Ben', 'Eze'),
    $attempt(8, 14, 'Second test', 'valid', $ago(9), $ago(8), null, 'Eve', 'Ola'),
] ] + $violations);
$r = ProctoringSummary::run($now);
$check('run: ONE e-mail for the client, with a CSV file for each test that is over', $r['emails'] === 1 && $r['tests'] === 2 && $r['attempts'] === 3 && count($GLOBALS['mails']) === 1 && count($GLOBALS['mails'][0]['attachments']) === 2);
$check('run: the files exist, in the closed folder of the recordings', is_file($GLOBALS['mails'][0]['attachments'][0]) && strpos(str_replace('\\', '/', $GLOBALS['mails'][0]['attachments'][0]), '/proctoring/summaries/') !== false);
$mail = $GLOBALS['mails'][0];
$check('run: the message says how many attempts and violations, with a button to the Attempts list, and no learner is named in it', strpos($mail['html'], 'Over test') !== false && strpos($mail['html'], '3 attempts') === false && strpos($mail['html'], '2 attempts, 16 violations, 1 flagged, 0 failed') !== false && strpos($mail['html'], 'Open the Attempts list') !== false && strpos($mail['html'], 'Obi') === false && strpos($mail['html'], 'Ben') === false);
$check('run: the subject says how many attempts and tests; the audit log records the counts only', strpos($mail['subject'], '3 attempts in 2 tests') !== false && count($GLOBALS['events']) === 1 && $GLOBALS['events'][0]['event_type'] === 'proctoring.summary_sent' && $GLOBALS['events'][0]['context'] === ['Tests' => 2, 'Attempts' => 3]);
$check('run: each attempt is marked as sent, so that it is in one summary only', $sent('INSERT INTO proctoring_summary (testtrack_id) VALUES (1)') === 1 && $sent('VALUES (2)') === 1 && $sent('VALUES (8)') === 1);
$given([$readyQuery => [$attempt(9, 20, 'No admin test', 'valid', $ago(9), $ago(8), 7)] ]);
$r = ProctoringSummary::run($now);
$check('run: with nobody to tell, nothing is sent or marked (the attempts wait)', $r['emails'] === 0 && $GLOBALS['mails'] === [] && $sent('INSERT INTO proctoring_summary') === 0);
$GLOBALS['dispatch'] = PluginEventNotifier::FAILED;
$given([$readyQuery => [$attempt(9, 20, 'Mail down test', 'valid', $ago(9), $ago(8), null)] ]);
$r = ProctoringSummary::run($now);
$check('run: when the mail cannot be sent, nothing is marked (it is tried again at the next run)', $r['emails'] === 0 && $sent('INSERT INTO proctoring_summary') === 0);
$GLOBALS['dispatch'] = PluginEventNotifier::SENT;

// the old files go
$old = $tmp . '/files/appLms/proctoring/summaries/summary_0_1_old.csv';
file_put_contents($old, 'x');
touch($old, $now - 31 * 86400);
$fresh = $tmp . '/files/appLms/proctoring/summaries/summary_0_1_fresh.csv';
file_put_contents($fresh, 'x');
$check('tidy: a summary file older than 30 days is deleted, a newer one is kept', ProctoringSummary::tidy($now) >= 1 && !is_file($old) && is_file($fresh));

// the learner
$given(['/^SELECT tt\.idUser, t\.title FROM learning_testtrack tt JOIN learning_test t ON t\.idTest = tt\.idTest WHERE tt\.idTrack = 30$/' => [['idUser' => '55', 'title' => 'Fire safety']]]);
$check('learner: told once, by e-mail, that the attempt was ended and failed; the audit log records it without the text', ProctoringNotify::attemptFailed(30) === true && count($GLOBALS['mails']) === 1 && $GLOBALS['mails'][0]['recipients'] === [55] && $GLOBALS['mails'][0]['def']['class'] === 'ProctoringAttemptFailed' && strpos($GLOBALS['mails'][0]['html'], 'Fire safety') !== false && strpos($GLOBALS['mails'][0]['html'], 'counts as failed') !== false && $GLOBALS['events'][0]['event_type'] === 'proctoring.learner_notified');
$given(['/FROM proctoring_notices WHERE tenant_id = 0 AND kind = \'learner\' AND ref = \'30\'/' => [['ref' => '30']]]);
$check('learner: a second call for the same attempt sends nothing', ProctoringNotify::attemptFailed(30) === false && $GLOBALS['mails'] === []);
$given([]);
$check('learner: no attempt, no e-mail', ProctoringNotify::attemptFailed(0) === false && ProctoringNotify::attemptFailed(31) === false && $GLOBALS['mails'] === []);

// the platform
$given([]);
$check('platform: a problem is told to the platform addresses, in the LMS e-mail format', ProctoringNotify::platform('merge_failed', 'Recordings could not be put together', ['3 failed']) === true && $GLOBALS['mails'][0]['recipients'] === [1] && $GLOBALS['mails'][0]['def']['class'] === 'ProctoringPlatformAlert' && strpos($GLOBALS['mails'][0]['html'], '<h2') !== false && $GLOBALS['events'][0]['event_type'] === 'proctoring.platform_alert');
$given(['/FROM proctoring_notices WHERE tenant_id = 0 AND kind = \'alert\' AND ref = \'merge_failed-' . date('Y-m-d') . '\'/' => [['ref' => 'x']]]);
$check('platform: the same problem is told once a day', ProctoringNotify::platform('merge_failed', 'Recordings could not be put together', ['3 failed']) === false && $GLOBALS['mails'] === []);
ProctoringNotify::$platformIds = null;
PluginEventNotifier::$godIdsHook = static function (): array { return [1]; };
$GLOBALS['cloud'] = false;
$given([]);
$check('platform: on an installation of one client nobody is told (the client is told already)', ProctoringNotify::platform('space_full', 'x', ['y']) === false && $GLOBALS['mails'] === []);
$GLOBALS['cloud'] = true;

// the wiring
$review = file_get_contents(__DIR__ . '/../Features/lib/ProctoringReview.php');
$check('review: the learner is told when the decision to fail is written', preg_match('/if \(\$status === self::FAILED\) \{.*?ProctoringNotify::attemptFailed\(\$idTrack\)/s', $review) === 1);
$check('retention: a full space of a client is told to the platform', strpos(file_get_contents(__DIR__ . '/../Features/lib/ProctoringRetention.php'), "ProctoringNotify::platform('space_full'") !== false);
$check('merge job: recordings that could not be put together are told to the platform', strpos(file_get_contents(__DIR__ . '/../cron/cron.proctoring.php'), "ProctoringNotify::platform('merge_failed'") !== false);
$check('scheduler: the summary runs every hour, and a failing retention or summary job tells the platform', strpos(file_get_contents(__DIR__ . '/../../../scheduler/Kernel.php'), 'new ProctoringSummaryTask()') !== false && strpos(file_get_contents(__DIR__ . '/../../../scheduler/Tasks/ProctoringRetentionTask.php'), "ProctoringNotify::platform('retention_failed'") !== false && strpos(file_get_contents(__DIR__ . '/../../../scheduler/Tasks/ProctoringSummaryTask.php'), "ProctoringNotify::platform('summary_failed'") !== false);
$check('bell: the line for flagged attempts is in the notification list of the top bar, for administrators only', strpos(file_get_contents(__DIR__ . '/../../../lib/layout/lib.layout.php'), 'ProctoringNotify::bellItem()') !== false && strpos(file_get_contents(__DIR__ . '/../Features/lib/ProctoringNotify.php'), 'ADMIN_GROUP_GODADMIN, ADMIN_GROUP_ADMIN') !== false);
$check('settings: the two settings are in the plugin and in the settings page', substr_count(file_get_contents(__DIR__ . '/../Plugin.php'), "'Proctoring_summary_email'") === 2 && strpos(file_get_contents(__DIR__ . '/../Features/appLms/admin/views/proctoring/show.php'), 'Proctoring_summary_quiet_hours') !== false);

// the Event Manager
$given([$readyQuery => [$attempt(40, 30, 'Switched off in the Event Manager', 'valid', $ago(9), $ago(8), null)]]);
$GLOBALS['dispatch'] = PluginEventNotifier::DISABLED;
$r = ProctoringSummary::run($now);
$check('event manager: when the administrator switches the summary off there, nothing is sent, but the attempts count as done (no backlog when it is switched on again) and the file is removed', $r['emails'] === 0 && $GLOBALS['mails'] === [] && $sent('INSERT INTO proctoring_summary (testtrack_id) VALUES (40)') === 1 && $GLOBALS['events'] === []);
$GLOBALS['dispatch'] = PluginEventNotifier::SENT;
$defs = ProctoringEvents::all();
$check('event manager: the five notifications are described (name, who receives, template code, subject and body)', array_keys($defs) === ['ProctoringSummary', 'ProctoringAttemptFailed', 'ProctoringRetentionWarning', 'ProctoringStorageWarning', 'ProctoringPlatformAlert'] && count(array_filter($defs, static function ($d) { return $d['name'] !== '' && $d['recipients'] !== '' && strpos($d['code'], '_PROCTORING_') === 0 && $d['subject'] !== '' && $d['body'] !== '' && strlen($d['class']) <= 50; })) === 5);
$sql = implode("\n", PluginEventNotifier::registrationSql($defs['ProctoringSummary'], false));
$check('event manager: the registration puts the name in the Language management, the class, its line, the consumer and the mail template, and changes nothing that exists', strpos($sql, "'_EVENT_CLASS_ProctoringSummary', 'event_manager'") !== false && strpos($sql, 'INSERT INTO core_event_class') !== false && strpos($sql, 'INSERT INTO core_event_manager') !== false && strpos($sql, 'INSERT INTO core_event_consumer_class') !== false && strpos($sql, 'INSERT INTO core_mail_templates') !== false && substr_count($sql, 'WHERE NOT EXISTS') >= 6 && strpos($sql, "'mandatory', 'email', '_EVENT_RECIPIENTS_ADMINS'") !== false);
$check('event manager: the same for SQL Server', strpos(implode("\n", PluginEventNotifier::registrationSql($defs['ProctoringSummary'], true)), 'GETDATE()') !== false && strpos(implode("\n", PluginEventNotifier::registrationSql($defs['ProctoringSummary'], true)), 'FROM DUAL') === false);
$check('event manager: a quote in a name cannot break the statement', strpos(implode("\n", PluginEventNotifier::registrationSql(['class' => 'X', 'name' => "It's", 'platform' => 'lms-a', 'recipients' => 'R', 'show_level' => 'godadmin', 'code' => 'C', 'title' => 'T', 'subject' => "S'", 'body' => "B'"], false)), "'It''s'") !== false);
$given(['/FROM core_mail_templates WHERE emailCode = \'_PROCTORING_ATTEMPT_FAILED_TEXT\'/' => [['subject' => 'Hello, your test [test] was stopped', 'body' => '<p>Custom text for [test]</p>', 'tenant_id' => null]]]);
$GLOBALS['captured'] = null;
$prev = PluginEventNotifier::$dispatcher;
PluginEventNotifier::$dispatcher = static function (array $def, array $recipients, string $subject, string $html, array $attachments): string { $GLOBALS['captured'] = compact('subject', 'html'); return PluginEventNotifier::SENT; };
PluginEventNotifier::fire($defs['ProctoringAttemptFailed'], [5], ['test' => 'Fire safety']);
$check('event manager: the wording an administrator saved in the e-mail template is the one sent, with the words in brackets filled in', $GLOBALS['captured']['subject'] === 'Hello, your test Fire safety was stopped' && $GLOBALS['captured']['html'] === '<p>Custom text for Fire safety</p>');
$GLOBALS['captured'] = null;
$given([]);
PluginEventNotifier::fire($defs['ProctoringAttemptFailed'], [5], ['test' => 'Fire safety']);
$check('event manager: until a template exists the wording written in the plugin is used', strpos($GLOBALS['captured']['subject'], 'Your test attempt was ended: Fire safety') === 0);
$check('event manager: no recipient, nothing sent', PluginEventNotifier::fire($defs['ProctoringSummary'], [], []) === PluginEventNotifier::NOBODY && PluginEventNotifier::fire($defs['ProctoringSummary'], [0, -3], []) === PluginEventNotifier::NOBODY);
PluginEventNotifier::$dispatcher = $prev;
$check('event manager: the plugin registers them when it is installed and activated, and a migration registers them on existing sites', substr_count(file_get_contents(__DIR__ . '/../Plugin.php'), 'ProctoringEvents::registerAll()') === 2 && strpos(file_get_contents(__DIR__ . '/../../../Migrations/Version20261026000300.php'), 'registrationSql') !== false);
$check('event manager: no message of the plugin is sent straight by the mailer any more', strpos(file_get_contents(__DIR__ . '/../Features/lib/ProctoringNotify.php'), 'Tangerine365Mailer') === false && strpos(file_get_contents(__DIR__ . '/../Features/lib/ProctoringRetention.php'), 'Tangerine365Mailer') === false && strpos(file_get_contents(__DIR__ . '/../Features/lib/ProctoringSummary.php'), 'Tangerine365Mailer') === false);
$check('event manager: the warnings of deletion and of space go through their events', strpos(file_get_contents(__DIR__ . '/../Features/lib/ProctoringRetention.php'), 'ProctoringEvents::RETENTION') !== false && strpos(file_get_contents(__DIR__ . '/../Features/lib/ProctoringRetention.php'), 'ProctoringEvents::STORAGE') !== false);
// tidy
foreach (glob($tmp . '/files/appLms/proctoring/summaries/*') ?: [] as $f) { @unlink($f); }
@rmdir($tmp . '/files/appLms/proctoring/summaries'); @rmdir($tmp . '/files/appLms/proctoring'); @rmdir($tmp . '/files/appLms'); @rmdir($tmp . '/files'); @rmdir($tmp);

echo $failed === 0 ? "all proctoring notification checks passed\n" : "$failed failed\n";
exit($failed === 0 ? 0 : 1);
}
