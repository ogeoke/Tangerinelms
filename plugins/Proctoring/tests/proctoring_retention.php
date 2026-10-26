<?php
// Usage: php plugins/Proctoring/tests/proctoring_retention.php
// Tests how long the recordings of proctored attempts are kept, who is warned before they are deleted, the space of a client, the learner's consent,
// and that a recording can only be reached through the controller. No database and no mail: queries are recorded and answered with prepared rows,
// the recordings are real files in a temporary folder.

namespace {
define('PROCTORING_TEST', 1);
$tmp = sys_get_temp_dir() . '/proctoring_retention_test_' . getmypid();
@mkdir($tmp . '/files/appLms/proctoring/active', 0777, true);
define('_base_', $tmp);
define('_files_lms_', $tmp . '/files/appLms');

$GLOBALS['queries'] = [];
$GLOBALS['answers'] = [];
$GLOBALS['cursor'] = [];
$GLOBALS['affected'] = 1;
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
function sql_affected_rows()
{
    return $GLOBALS['affected'];
}

$failed = 0;
$GLOBALS['cloud'] = false;
function isCloudInstance() { return $GLOBALS['cloud']; }
function getCurrentTenantId() { return null; }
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
$kinds = static function (): array {
    return array_column($GLOBALS['events'], 'event_type');
};
$video = static function (string $name, int $size) use ($tmp): string {
    $path = $tmp . '/files/appLms/proctoring/active/' . $name;
    file_put_contents($path, str_repeat('x', $size));

    return 'files/appLms/proctoring/active/' . $name;
};

require __DIR__ . '/../Features/lib/ProctoringRetention.php';
ProctoringAudit::$sink = static function (string $action, array $event): void { $GLOBALS['events'][] = $event + ['action' => $action]; };
PluginEventNotifier::$dispatcher = static function (array $def, array $recipients, string $subject, string $body, array $attachments): string { $GLOBALS['mails'][] = compact('def', 'recipients', 'subject', 'body', 'attachments'); return PluginEventNotifier::SENT; };
PluginEventNotifier::$adminIdsHook = static function (?int $tenant): array { return [101]; };

// what is cleaned
$check('days: 90 for every client, and the warning is 14 days before, whatever a client wrote in its own settings', ProctoringRetention::settings(null) === ['days' => 90, 'warn' => 14] && ProctoringRetention::settings(5) === ['days' => 90, 'warn' => 14]);
$check('space: a whole number of megabytes, anything else is no limit', ProctoringRetention::cleanMb('250') === 250 && ProctoringRetention::cleanMb('-1') === 0 && ProctoringRetention::cleanMb('1; DROP') === 0 && ProctoringRetention::cleanMb(null) === 0);
$check('expiry: the end of the attempt plus the days', ProctoringRetention::expiresAt('2026-01-01 00:00:00', 90) === strtotime('2026-04-01 00:00:00'));

// the file of a recording is only reached inside the folder of the recordings
$ok = $video('inside.webm', 10);
file_put_contents($tmp . '/outside.txt', 'secret');
$check('path: a recording inside the folder is found', ProctoringRetention::safePath($ok) === realpath($tmp . '/files/appLms/proctoring/active/inside.webm'));
$check('path: ../ out of the folder is refused', ProctoringRetention::safePath('files/appLms/proctoring/../../../outside.txt') === null);
$check('path: an absolute path outside the folder is refused', ProctoringRetention::safePath($tmp . '/outside.txt') === null && ProctoringRetention::safePath('/etc/passwd') === null);
$check('path: nothing, a missing file and a null byte are refused', ProctoringRetention::safePath('') === null && ProctoringRetention::safePath(null) === null && ProctoringRetention::safePath('files/appLms/proctoring/active/none.webm') === null && ProctoringRetention::safePath("files/x\0.webm") === null);

// the daily job
$now = strtotime('2026-10-25 12:00:00');
$old = $video('old.webm', 100);
$soon = $video('soon.webm', 100);
$fresh = $video('fresh.webm', 100);
$day = static function (int $ago) use ($now) { return date('Y-m-d H:i:s', $now - $ago * 86400); };
$given([
    '/FROM proctoring_media m JOIN learning_testtrack tt ON tt\.idTrack = m\.testtrack_id WHERE m\.deleted_at IS NULL AND m\.held = 0$/' => [
        ['testtrack_id' => '1', 'tenant_id' => null, 'warned_at' => null, 'created_at' => $day(1), 'ended' => $day(100)],
        ['testtrack_id' => '2', 'tenant_id' => null, 'warned_at' => null, 'created_at' => $day(1), 'ended' => $day(80)],
        ['testtrack_id' => '3', 'tenant_id' => null, 'warned_at' => null, 'created_at' => $day(1), 'ended' => $day(10)],
    ],
    '/^SELECT bytes, held, deleted_at FROM proctoring_media WHERE testtrack_id = 1$/' => [['bytes' => '100', 'held' => '0', 'deleted_at' => null]],
    '/^SELECT proctoring_video_path FROM learning_testtrack WHERE idTrack = 1$/' => [['proctoring_video_path' => $old]],
]);
$r = ProctoringRetention::run($now);
$check('job: a recording past its 90 days is deleted: the file, the address, and the record', $r['deleted'] === 1 && !is_file($tmp . '/' . $old) && $sent('UPDATE learning_testtrack SET proctoring_video_path = NULL WHERE idTrack = 1') === 1 && $sent("deleted_reason = 'retention'") === 1);
$check('job: the recordings that are not past their days stay', is_file($tmp . '/' . $soon) && is_file($tmp . '/' . $fresh) && $sent('idTrack = 2') === 0 && $sent('idTrack = 3') === 0);
$check('job: a recording within the 14 warning days is warned about once (marked), a fresh one is not', $r['warned'] === 1 && $sent('SET warned_at') === 1 && $sent('SET warned_at = NOW() WHERE testtrack_id = 2') + $sent('SET warned_at = GETDATE() WHERE testtrack_id = 2') === 1);
$check('job: the administrators get one e-mail that says how many and when, and where to download', count($GLOBALS['mails']) === 1 && $GLOBALS['mails'][0]['recipients'] === [101] && $GLOBALS['mails'][0]['def']['class'] === 'ProctoringRetentionWarning' && strpos($GLOBALS['mails'][0]['body'], '1 proctoring recording will be deleted') !== false && strpos($GLOBALS['mails'][0]['body'], 'Proctoring &gt; Attempts') !== false);
$check('job: the audit log gets the deletion (attempt, reason, size) and the warning (how many), never the video', $kinds() === ['proctoring.video_deleted', 'proctoring.retention_warning'] && $GLOBALS['events'][0]['context']['Reason'] === 'retention' && $GLOBALS['events'][0]['context']['Size in bytes'] === 100 && $GLOBALS['events'][1]['context']['Recordings'] === 1);

// a held recording is not deleted by the job; a person may still delete it
$held = $video('held.webm', 50);
$given([
    '/^SELECT bytes, held, deleted_at FROM proctoring_media WHERE testtrack_id = 7$/' => [['bytes' => '50', 'held' => '1', 'deleted_at' => null]],
    '/^SELECT proctoring_video_path FROM learning_testtrack WHERE idTrack = 7$/' => [['proctoring_video_path' => $held]],
]);
$check('held: the job (reason retention) does not delete it', ProctoringRetention::delete(7, 'retention', null) === false && is_file($tmp . '/' . $held) && $sent('UPDATE learning_testtrack') === 0);
$check('held: a person deleting it by hand does, and the reason is manual', ProctoringRetention::delete(7, 'manual', 3) === true && !is_file($tmp . '/' . $held) && $kinds() === ['proctoring.video_deleted'] && $GLOBALS['events'][0]['context']['Reason'] === 'manual');
$given([]);
$check('delete: a recording that is not registered, or an attempt that is not a number, is not touched', ProctoringRetention::delete(8, 'manual', 3) === false && ProctoringRetention::delete(0, 'manual', 3) === false && $kinds() === []);
$given(['/^SELECT bytes, held, deleted_at FROM proctoring_media WHERE testtrack_id = 9$/' => [['bytes' => '5', 'held' => '0', 'deleted_at' => '2026-01-01 00:00:00']]]);
$check('delete: one that is deleted already is not deleted twice', ProctoringRetention::delete(9, 'manual', 3) === false && $kinds() === []);
$given(['/^SELECT bytes, held, deleted_at FROM proctoring_media WHERE testtrack_id = 10$/' => [['bytes' => '5', 'held' => '0', 'deleted_at' => null]], '/^SELECT proctoring_video_path FROM learning_testtrack WHERE idTrack = 10$/' => [['proctoring_video_path' => '../../../../outside.txt']]]);
$check('delete: an address in the database that points outside the recordings folder deletes nothing', ProctoringRetention::delete(10, 'manual', 3) === true && is_file($tmp . '/outside.txt'));

// keep / release
$given([]);
$GLOBALS['affected'] = 1;
$check('hold: keeping a recording is recorded', ProctoringRetention::hold(4, true, 3) === true && $kinds() === ['proctoring.video_held'] && $sent('held = 1 WHERE testtrack_id = 4 AND deleted_at IS NULL AND held = 0') === 1);
$given([]);
$check('hold: releasing it is recorded', ProctoringRetention::hold(4, false, 3) === true && $kinds() === ['proctoring.video_released']);
$given([]);
$GLOBALS['affected'] = 0;
$check('hold: nothing changed (deleted already, or the same state) is not recorded', ProctoringRetention::hold(4, true, 3) === false && $kinds() === []);
$GLOBALS['affected'] = 1;
$check('hold: nobody and no attempt do nothing', ProctoringRetention::hold(0, true, 3) === false && ProctoringRetention::hold(4, true, 0) === false);

// the space of a client
$given(['/FROM proctoring_limits WHERE tenant_id = 5$/' => [['limit_mb' => '200']], '/FROM proctoring_limits WHERE tenant_id = 0$/' => [['limit_mb' => '50']]]);
$check('space: what the platform set for the client wins', ProctoringRetention::limitBytes(5) === 200 * 1048576);
$given(['/FROM proctoring_limits WHERE tenant_id = 0$/' => [['limit_mb' => '50']], "/param_name = 'Proctoring_storage_limit_mb' AND tenant_id = 6/" => [['param_value' => '99999']]]);
$check('space: else the default of the platform, and what a client writes in its own settings no longer counts', ProctoringRetention::limitBytes(6) === 50 * 1048576);
$given(["/param_name = 'Proctoring_storage_limit_mb' AND tenant_id = 6/" => [['param_value' => '30']]]);
$check('space: with nothing set by the platform, the own setting of the client', ProctoringRetention::limitBytes(6) === 30 * 1048576);
$given(["/param_name = 'Proctoring_storage_limit_mb' AND tenant_id IS NULL/" => [['param_value' => '10']]]);
$check('space: a site of one client (or the platform) uses its own setting; none means no limit', ProctoringRetention::limitBytes(null) === 10 * 1048576);
$given([]);
$check('space: nothing set anywhere is no limit', ProctoringRetention::limitBytes(null) === 0);

// a recording that does not fit is not kept
$big = $video('big.webm', 2 * 1048576);
$given([
    '/^SELECT proctoring_video_path FROM learning_testtrack WHERE idTrack = 11$/' => [['proctoring_video_path' => $big]],
    '/FROM learning_testtrack tt JOIN core_user u ON u\.idst = tt\.idUser WHERE tt\.idTrack = 11$/' => [['tenant_id' => '5']],
    '/FROM proctoring_limits WHERE tenant_id = 5$/' => [['limit_mb' => '1']],
    '/^SELECT SUM\(bytes\) AS b FROM proctoring_media WHERE deleted_at IS NULL AND tenant_id = 5$/' => [['b' => (string) (2 * 1048576)]],
    '/^SELECT bytes, held, deleted_at FROM proctoring_media WHERE testtrack_id = 11$/' => [['bytes' => (string) (2 * 1048576), 'held' => '0', 'deleted_at' => null]],
]);
$kept = ProctoringRetention::afterMerge(11);
$check('merge: a recording that does not fit in the space of the client is not kept (file gone, violations stay)', $kept === false && !is_file($tmp . '/' . $big) && $kinds()[0] === 'proctoring.video_not_kept' && $sent('proctoring_violations') === 0);
$check('merge: the administrators are told the space is full, once', count($GLOBALS['mails']) === 3 && $GLOBALS['mails'][2]['def']['class'] === 'ProctoringStorageWarning' && in_array('proctoring.storage_warning', $kinds(), true) && strpos($GLOBALS['mails'][2]['subject'], 'full') !== false);
$small = $video('small.webm', 1000);
$given([
    '/^SELECT proctoring_video_path FROM learning_testtrack WHERE idTrack = 12$/' => [['proctoring_video_path' => $small]],
    '/FROM learning_testtrack tt JOIN core_user u ON u\.idst = tt\.idUser WHERE tt\.idTrack = 12$/' => [['tenant_id' => '5']],
    '/FROM proctoring_limits WHERE tenant_id = 5$/' => [['limit_mb' => '1000']],
    '/^SELECT SUM\(bytes\) AS b FROM proctoring_media WHERE deleted_at IS NULL AND tenant_id = 5$/' => [['b' => '1000']],
]);
$check('merge: a recording that fits is registered and kept, without a notice', ProctoringRetention::afterMerge(12) === true && is_file($tmp . '/' . $small) && $sent('INSERT INTO proctoring_media (testtrack_id, tenant_id, bytes) VALUES (12, 5, 1000)') === 1 && $GLOBALS['mails'] === []);

// keeping a recording longer than the 90 days needs space of the client's own
$given([]);
$GLOBALS['cloud'] = false;
$check('keep: an installation of one client may keep recordings (it pays its own storage)', ProctoringRetention::canKeep(null) === true);
$GLOBALS['cloud'] = true;
$check('keep: the platform\'s own site may', ProctoringRetention::canKeep(null) === true);
$given([]);
$check('keep: a client of the cloud with no space of its own may not', ProctoringRetention::canKeep(5) === false);
$given(['/FROM proctoring_limits WHERE tenant_id = 5$/' => [['limit_mb' => '100']]]);
$check('keep: a client of the cloud that has space may', ProctoringRetention::canKeep(5) === true);
$given(['/FROM learning_testtrack tt JOIN core_user u ON u\.idst = tt\.idUser WHERE tt\.idTrack = 30$/' => [['tenant_id' => '5']]]);
$GLOBALS['affected'] = 1;
$check('keep: holding a recording of a client with no space is refused, nothing is written or recorded', ProctoringRetention::hold(30, true, 3) === false && $sent('UPDATE proctoring_media') === 0 && $kinds() === []);
$check('keep: releasing a hold is always allowed', ProctoringRetention::hold(30, false, 3) === true && $kinds() === ['proctoring.video_released']);
$GLOBALS['cloud'] = false;

// the platform sets the space
$given([]);
$check('limit: setting the space of a client is recorded with the old and the new figure', ProctoringRetention::setLimit(5, 300, 1) === true && $kinds() === ['proctoring.storage_limit_changed'] && $GLOBALS['events'][0]['context']['New megabytes'] === '300' && $sent('INSERT INTO proctoring_limits (tenant_id, limit_mb) VALUES (5, 300)') === 1);
$given([]);
$check('limit: null takes the figure away, junk is made a whole number, nobody and a negative client do nothing', ProctoringRetention::setLimit(5, null, 1) === true && $sent('INSERT INTO proctoring_limits') === 0 && ProctoringRetention::setLimit(-1, 5, 1) === false && ProctoringRetention::setLimit(5, 5, 0) === false);

// consent
$given([]);
$check('consent: the attempt, the learner and a fingerprint of the rules are kept', ProctoringRetention::recordConsent(20, 3, 'the rules') === true && $sent("VALUES (20, 3, '" . sha1('the rules') . "')") === 1);
$given(['/^SELECT testtrack_id FROM proctoring_consent WHERE testtrack_id = 20$/' => [['testtrack_id' => '20']]]);
$check('consent: kept once per attempt', ProctoringRetention::recordConsent(20, 3, 'the rules') === true && $sent('INSERT INTO proctoring_consent') === 0);
$check('consent: nobody and no attempt do nothing', ProctoringRetention::recordConsent(0, 3, 'x') === false && ProctoringRetention::recordConsent(20, 0, 'x') === false);

// the wiring
$ctl = file_get_contents(__DIR__ . '/../Features/appLms/controllers/ProctoringController.php');
preg_match('/function video\(\)\s*\{(.*?)\n    \/\*\* the violations of an attempt as a file/s', $ctl, $m);
$video = $m[1] ?? '';
$check('controller: the recording is served only after the reviewer check, through the safe path, and the audit event is written', strpos($video, 'reviewTrack()') !== false && strpos($video, 'ProctoringRetention::safePath') !== false && strpos($video, 'proctoring.video_viewed') !== false && strpos($video, 'proctoring.video_downloaded') !== false);
$check('controller: a learner may not read the recording of an attempt (reviewers only)', preg_match('/function reviewTrack\(\)[^{]*\{(.*?)\n    \}/s', $ctl, $mm) === 1 && strpos($mm[1], 'canReview') !== false && strpos($mm[1], 'canRead') === false);
$check('controller: the consent is saved for the learner\'s own attempt only', preg_match('/function saveconsent\(\)\s*\{(.*?)\n    \}/s', $ctl, $mm) === 1 && strpos($mm[1], 'ownTrack') !== false);
$check('controller: a spreadsheet formula in a cell of the report is made text', strpos($ctl, "strpos('=+-@'") !== false);
$adm = file_get_contents(__DIR__ . '/../Features/appLms/admin/controllers/ProctoringAlmsController.php');
foreach (['hold', 'deletevideo', 'setlimit'] as $action) {
    preg_match('/function ' . $action . '\(\)\s*\{(.*?)\n    \}/s', $adm, $mm);
    $check("admin: $action needs a POST", isset($mm[1]) && strpos($mm[1], "REQUEST_METHOD'] === 'POST'") !== false);
}
preg_match('/function setlimit\(\)\s*\{(.*?)\n    \}/s', $adm, $mm);
$check('admin: only the platform\'s god administrator sets a space', strpos($mm[1] ?? '', 'ADMIN_GROUP_GODADMIN') !== false && strpos($mm[1] ?? '', 'currentTenant() === null') !== false && strpos($mm[1] ?? '', 'isCloudInstance()') !== false);
foreach (['hold', 'deletevideo'] as $action) {
    preg_match('/function ' . $action . '\(\)\s*\{(.*?)\n    \}/s', $adm, $mm);
    $check("admin: $action needs the right to review the attempt", isset($mm[1]) && strpos($mm[1], 'mayReview') !== false);
}
preg_match('/function hold\(\)\s*\{(.*?)
    \}/s', $adm, $mm);
$check('admin: keeping a recording asks canKeep (the message says more space is needed)', strpos($mm[1] ?? '', 'canKeep') !== false && strpos($adm, "'nospace'") !== false);
$cron = file_get_contents(__DIR__ . '/../cron/cron.proctoring.php');
$check('merge job: a merged recording goes through afterMerge (registered, space checked)', strpos($cron, 'ProctoringRetention::afterMerge($idTrack)') !== false);
$kernel = file_get_contents(__DIR__ . '/../../../scheduler/Kernel.php');
$check('scheduler: the retention task runs', strpos($kernel, 'new ProctoringRetentionTask()') !== false && is_file(__DIR__ . '/../../../scheduler/Tasks/ProctoringRetentionTask.php'));
$check('coursereport: the teacher is sent to the controller, not to the file', strpos(file_get_contents(__DIR__ . '/../../../appLms/controllers/CoursereportLmsController.php'), 'lms/proctoring/video&idTrack=') !== false);

// tidy
foreach (glob($tmp . '/files/appLms/proctoring/active/*') as $f) { @unlink($f); }
@unlink($tmp . '/outside.txt');
@rmdir($tmp . '/files/appLms/proctoring/active'); @rmdir($tmp . '/files/appLms/proctoring'); @rmdir($tmp . '/files/appLms'); @rmdir($tmp . '/files'); @rmdir($tmp);

echo $failed === 0 ? "all proctoring retention checks passed\n" : "$failed failed\n";
exit($failed === 0 ? 0 : 1);
}
