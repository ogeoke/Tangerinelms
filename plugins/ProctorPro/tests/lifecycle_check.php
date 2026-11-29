<?php
/*
 * ProctorPro lifecycle check against the configured database (CLI only; cleans up after itself).
 *   docker exec -i tangerine-web php plugins/ProctorPro/tests/lifecycle_check.php
 */
PHP_SAPI === 'cli' or exit;
const CORE = true;
const IN_TANGERINE365 = true;
const _deeppath_ = '';
chdir(dirname(__DIR__, 3));
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
require dirname(__DIR__, 3) . '/base.php';
require _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);
require_once _plugins_ . '/ProctorPro/Features/lib/lib.proctorpro.php';
use Plugin\ProctorPro\ProctorPro;
function ok($c, $m) { echo ($c ? 'PASS ' : 'FAIL ') . $m . "\n"; if (!$c) $GLOBALS['fail'] = 1; }
// (no $cfg here: this runs at global scope, and the app keeps its configuration in $cfg)
// any existing attempt to hang the session on
[$idTrack, $idUser, $idTest] = sql_fetch_row(sql_query('SELECT idTrack, idUser, idTest FROM %lms_testtrack ORDER BY idTrack DESC LIMIT 1')) ?: [0, 0, 0];
if (!$idTrack) { echo "no testtrack rows to test with\n"; exit; }
$hadConfig = sql_num_rows(sql_query("SELECT 1 FROM proctorpro_test WHERE id_test = $idTest")) > 0;
$hadRow = ProctorPro::testRow($idTest);
ok(ProctorPro::saveTestConfig($idTest, true, true, ['clipboard'], 9), 'save test config (global mode)');
$testCfg = ProctorPro::testConfig($idTest);
ok($testCfg['use_defaults'] && $testCfg['detectors'] === ProctorPro::globalDefaults()['detectors'], 'global mode uses the global defaults, not the stored custom values');
$norm = ProctorPro::normaliseGlobalSettings(['default_detectors' => ['tab', 'evil'], 'face_match_threshold' => '5', 'noise_threshold_db' => 'x', 'ffmpeg_path' => '/usr/bin/ffmpeg; rm -rf /', 'default_auto_submit_after' => '-4']);
ok($norm['ProctorPro_default_detectors'] === 'tab' && $norm['ProctorPro_face_match_threshold'] === '0.9' && $norm['ProctorPro_noise_threshold_db'] === '-35'
    && $norm['ProctorPro_ffmpeg_path'] === '' && $norm['ProctorPro_default_auto_submit_after'] === '0', 'global settings validated and clamped');
$norm = ProctorPro::normaliseGlobalSettings(['retention_days' => '99999', 'max_away_seconds' => '3']);
ok($norm['ProctorPro_retention_days'] === '3650' && $norm['ProctorPro_max_away_seconds'] === '10', 'retention and away limits clamped');
ok(ProctorPro::saveTestConfig($idTest, true, false, ['screen', 'camera', 'bogus', 'noise'], 2), 'save test config (custom mode)');
$norm = ProctorPro::normaliseGlobalSettings(['break_minutes' => '500']);
ok($norm['ProctorPro_break_minutes'] === '120', 'break minutes clamped');
$testCfg = ProctorPro::testConfig($idTest);
ok(!$testCfg['use_defaults'] && $testCfg['detectors'] === ['screen', 'camera', 'noise'] && $testCfg['auto_submit_after'] === 2, 'custom mode: detectors whitelisted, threshold stored');

$emb = array_fill(0, 128, 0.1);
$jpeg = 'data:image/jpeg;base64,' . base64_encode("\xFF\xD8\xFF\xE0" . str_repeat('x', 100));
$s = ProctorPro::startSession($idTrack, $idUser, $idTest, $testCfg['detectors'], $emb, $jpeg);
ok($s && $s['status'] === 'active' && strlen($s['token']) === 64, 'session started');
ok(is_file(ProctorPro::dir($s) . '/reference.jpg'), 'reference photo stored');
ok(ProctorPro::firstEmbedding($idTrack) !== null, 'identity embedding stored for resume');
ok(ProctorPro::authSession((int) $s['id'], $s['token'], $idUser) !== null, 'token authenticates owner');
ok(ProctorPro::authSession((int) $s['id'], str_repeat('a', 64), $idUser) === null, 'wrong token rejected');
ok(ProctorPro::authSession((int) $s['id'], $s['token'], $idUser + 1) === null, 'other user rejected');
ok(ProctorPro::activeSessionForTrack($idTrack, $idUser, $s['token']) !== null, 'play gate passes with token');
ok(ProctorPro::activeSessionForTrack($idTrack, $idUser, '') === null, 'play gate refuses without token');
sql_query("UPDATE proctorpro_session SET last_heartbeat_at = '" . date('Y-m-d H:i:s', time() - ProctorPro::GATE_HEARTBEAT_SEC - 5) . "' WHERE id = " . (int) $s['id']);
ok(ProctorPro::activeSessionForTrack($idTrack, $idUser, $s['token']) === null, 'play gate refuses a room that stopped sending heartbeats');
ProctorPro::heartbeat($s);
ok(ProctorPro::activeSessionForTrack($idTrack, $idUser, $s['token']) !== null, 'play gate passes again after a heartbeat');

// chunks: a webm header so finfo sees video/webm
$webm = hex2bin('1a45dfa3') . str_repeat("\x00", 200);
foreach ([0, 1, 3] as $i) {
    $tmp = tempnam(sys_get_temp_dir(), 'pp'); file_put_contents($tmp, $webm . $i);
    ProctorPro::storeChunk($s, 'screen', 1, $i, 0, $tmp, hash('sha256', $webm . $i));
}
$tmp = tempnam(sys_get_temp_dir(), 'pp'); file_put_contents($tmp, $webm . '1');
try { ProctorPro::storeChunk($s, 'screen', 1, 1, 0, $tmp, hash('sha256', $webm . '1')); ok(true, 'retried chunk is idempotent'); } catch (Throwable $e) { ok(false, 'retried chunk: ' . $e->getMessage()); }
$tmp = tempnam(sys_get_temp_dir(), 'pp'); file_put_contents($tmp, $webm);
try { ProctorPro::storeChunk($s, 'screen', 1, 5, 0, $tmp, str_repeat('0', 64)); ok(false, 'bad checksum accepted'); } catch (Throwable $e) { ok(true, 'bad checksum rejected'); }
try { ProctorPro::storeChunk($s, '../x', 1, 5, 0, $tmp, hash('sha256', $webm)); ok(false, 'bad kind accepted'); } catch (Throwable $e) { ok(true, 'bad kind rejected'); }

$r1 = ProctorPro::recordViolation($s, 'TAB_HIDDEN', "x'); DROP TABLE y;--", 1500, null);
$r2 = ProctorPro::recordViolation($s, 'TAB_HIDDEN', '', 1600, null);
ok($r1['recorded'] && !$r2['recorded'], 'server debounce drops repeat within 3s');
ok(!$r1['auto_submit'], 'below threshold: no auto-submit');
$r3 = ProctorPro::recordViolation($s, 'FACE_MISMATCH', 'similarity 0.21', 4000, $jpeg);
ok($r3['count'] === 2 && $r3['auto_submit'], 'threshold reached -> auto_submit');
$r4 = ProctorPro::recordViolation($s, 'CLIPBOARD', 'paste', 5000, null);
ok($r4['count'] === 2 && $r4['total'] === 3, 'low severity counted in the total but not towards the threshold');
$r5 = ProctorPro::recordViolation($s, 'NOISE', 'peak -25 dBFS', 6000, null);
ok($r5['count'] === 3 && $r5['total'] === 4 && ProctorPro::violations((int) $s['id'])[3]['severity'] == 2, 'noise is medium severity and counts towards the threshold');
try { ProctorPro::recordViolation($s, 'MADE_UP', '', 0, null); ok(false, 'unknown type accepted'); } catch (Throwable $e) { ok(true, 'unknown type rejected'); }
$v = ProctorPro::violations((int) $s['id']);
ok(count($v) === 4 && $v[0]['detail'] === "x'); DROP TABLE y;--", 'violations stored, detail escaped verbatim');
ok(!empty($v[1]['snapshot']) && is_file(ProctorPro::dir($s) . '/' . $v[1]['snapshot']), 'snapshot stored');

ProctorPro::endSession($s, 'submitted');
ProctorPro::endSession($s, 'submitted');
$s = ProctorPro::findSession((int) $s['id']);
ok($s['status'] === 'ended' && $s['end_reason'] === 'submitted', 'session ended (idempotent)');
ok(ProctorPro::activeSessionForTrack($idTrack, $idUser, $s['token']) === null, 'gate closed after end');
$s = ProctorPro::finalize($s);
$media = json_decode($s['media'], true);
ok($s['status'] === 'ready' && count($media) === 1 && $media[0]['gaps'] === [2], 'merged, gap at chunk 2 reported');
ok(filesize(ProctorPro::dir($s) . '/screen-001.webm') === 3 * strlen($webm) + 3, 'merged file has all chunk bytes');
ok(!is_dir(ProctorPro::dir($s) . '/chunks'), 'chunks cleaned up');

// stale session -> abandoned
$s2 = ProctorPro::startSession($idTrack, $idUser, $idTest, $testCfg['detectors'], null, null);
sql_query("UPDATE proctorpro_session SET last_heartbeat_at = '2000-01-01 00:00:00' WHERE id = " . (int) $s2['id']);
$s2 = ProctorPro::closeIfStale(ProctorPro::findSession((int) $s2['id']));
ok($s2['status'] === 'abandoned' && $s2['end_reason'] === 'connection_lost', 'silent session abandoned');
ok(ProctorPro::finalize($s2)['status'] === 'ready', 'empty session finalizes');

// retention: an old finished session and its files are deleted, a recent one is kept
$old = ProctorPro::startSession($idTrack, $idUser, $idTest, $testCfg['detectors'], null, $jpeg);
ProctorPro::endSession($old, 'submitted');
sql_query("UPDATE proctorpro_session SET started_at = '2000-01-01 00:00:00' WHERE id = " . (int) $old['id']);
ProctorPro::recordViolation(ProctorPro::findSession((int) $old['id']), 'NOISE', '', 0, null);
ProctorPro::purgeExpired(30);
ok(ProctorPro::findSession((int) $old['id']) === null && !is_dir(ProctorPro::dir($old)) && !ProctorPro::violations((int) $old['id']), 'retention purges old sessions, files and violations');
ok(ProctorPro::findSession((int) $s2['id']) !== null, 'retention keeps recent sessions');
ok(ProctorPro::purgeExpired(0)['message'] === 'retention off', 'retention 0 keeps everything');

// ID photo and pre-exam checks
$s3 = ProctorPro::startSession($idTrack, $idUser, $idTest, $testCfg['detectors'], $emb, $jpeg, $jpeg, ['id_similarity' => 0.71, 'room_scan' => true]);
ok(is_file(ProctorPro::dir($s3) . '/id.jpg') && (json_decode($s3['checks'], true)['id_similarity'] ?? null) == 0.71, 'ID photo and check results stored');
// breaks: logged for the reviewer, never counted
$b = ProctorPro::recordViolation($s3, 'BREAK', '2:30', 500, null);
ok($b['recorded'] && $b['total'] === 0 && $b['count'] === 0 && (int) ProctorPro::findSession((int) $s3['id'])['risk_score'] === 0, 'a break is logged but not counted');
// the new violation types count (this test's limit is 2)
$last = ProctorPro::recordViolation($s3, 'LOOKING_AWAY', 'head turned 31°', 1000, null);
ok($last['count'] === 1 && !$last['auto_submit'], 'looking away counts');
$last = ProctorPro::recordViolation($s3, 'TALKING', 'voice for about 2 s', 2000, null);
ok($last['count'] === 2 && $last['auto_submit'] && $last['total'] === 2, 'talking counts; limit reached');
try { ProctorPro::recordViolation($s3, 'PHONE_IN_VIEW', '', 3000, null); ok(false, 'removed object type accepted'); } catch (Throwable $e) { ok(true, 'object types are no longer accepted'); }
ok(count(ProctorPro::violations((int) $s3['id'])) === 3 && !in_array('objects', ProctorPro::cleanDetectors(['objects', 'gaze']), true), 'objects check removed');

// the learner's "What is monitored" list follows the test's checks
$list = ProctorPro::monitoredHtml(['detectors' => ['screen', 'talking'], 'auto_submit_after' => 3]);
ok(strpos($list, 'Stopping screen sharing') !== false && strpos($list, 'Talking') !== false && strpos($list, 'Copying') === false, 'monitored list shows only the enabled checks');
ok(strpos($list, 'After 3 medium or high flags') !== false && ProctorPro::monitoredHtml(['detectors' => [], 'auto_submit_after' => 0]) === '', 'monitored list states the auto-submit limit, empty without checks');

// alerts for flagged attempts (no email here: only the in-app channel is exercised)
$flag = ProctorPro::flagSummary(ProctorPro::findSession((int) $s3['id']));
ok($flag['count'] === 2 && $flag['flagged'], 'two medium/high violations: flagged (default minimum 1)');
ok(ProctorPro::notifyIfFlagged(ProctorPro::findSession((int) $s3['id'])) === [], 'no alerts while the test has them switched off');
ok(ProctorPro::saveTestConfig($idTest, true, false, ['screen', 'camera', 'noise'], 2, false, true), 'in-app alerts switched on for the test');
ok(ProctorPro::testConfig($idTest)['notify_app'] && !ProctorPro::testConfig($idTest)['notify_email'], 'per-test alert switches stored');
$staff = ProctorPro::courseStaff($idTest, $idUser);
$sent = ProctorPro::notifyIfFlagged(ProctorPro::findSession((int) $s3['id']));
[$rowsN] = sql_fetch_row(sql_query('SELECT COUNT(*) FROM proctorpro_notification WHERE session_id = ' . (int) $s3['id'])) ?: [0];
ok(count($sent) === count($staff) && (int) $rowsN === count($staff), 'one notification per course teacher/admin (' . count($staff) . ')');
if ($staff) {
    $who = (int) $staff[0]['idst'];
    ok(count(array_filter(ProctorPro::unreadNotifications($who), static fn ($n) => (int) $n['session_id'] === (int) $s3['id'])) === 1, 'shown unread in the bell');
    ProctorPro::markNotificationsRead($who, (int) $s3['id']);
    ok(!array_filter(ProctorPro::unreadNotifications($who), static fn ($n) => (int) $n['session_id'] === (int) $s3['id']), 'marked read when the review is opened');
}
ProctorPro::saveTestConfig($idTest, true, true, ['screen'], 2, false, false);
ok(ProctorPro::testConfig($idTest)['notify_app'] === ProctorPro::globalDefaults()['notify_app'], 'global mode uses the global alert settings');
ProctorPro::saveTestConfig($idTest, true, false, ['screen', 'camera', 'noise'], 2);
$norm = ProctorPro::normaliseGlobalSettings(['notify_email' => '1', 'notify_min_violations' => '0']);
ok($norm['ProctorPro_notify_email'] === '1' && $norm['ProctorPro_notify_app'] === '0' && $norm['ProctorPro_notify_min_violations'] === '1', 'alert settings validated');

// room scan clip
$tmp = tempnam(sys_get_temp_dir(), 'pp'); file_put_contents($tmp, $webm . 'scan');
ProctorPro::storeChunk($s3, 'roomscan', 1, 0, 0, $tmp, hash('sha256', $webm . 'scan'));
ProctorPro::endSession($s3, 'submitted');
$merge = ProctorPro::mergeFinished(1000); // the scheduler task's background merge, not a reviewer opening it
$s3 = ProctorPro::findSession((int) $s3['id']);
ok($s3['status'] === 'ready' && strpos($merge['message'], 'merged') === 0, 'background merge assembles a finished session');
ok(in_array('roomscan-001.webm', array_column(json_decode($s3['media'], true), 'file'), true), 'room scan assembled as its own clip');

// seekable recordings without ffmpeg: a Chrome-style live WebM (unknown sizes, no Duration) gets one
$live = "\x1A\x45\xDF\xA3\x84\x42\x82\x81\x77"                    // EBML header (DocType "w", enough here)
    . "\x18\x53\x80\x67\x01\xFF\xFF\xFF\xFF\xFF\xFF\xFF"            // Segment, unknown size
    . "\x15\x49\xA9\x66\x87\x2A\xD7\xB1\x83\x0F\x42\x40"            // Info: TimecodeScale 1 ms
    . "\x1F\x43\xB6\x75\x01\xFF\xFF\xFF\xFF\xFF\xFF\xFF\xE7\x82\x03\xE8" // Cluster (unknown size) at 1000 ms
    . "\xA3\x85\x81\x01\xF4\x80\x00";                               // SimpleBlock track 1, +500 ms
$tmp = tempnam(sys_get_temp_dir(), 'pp');
file_put_contents($tmp, $live);
$patched = ProctorPro::addDuration($tmp);
$bytes = file_get_contents($tmp);
$at = strpos($bytes, "\x44\x89\x88");
ok($patched && $at !== false && unpack('E', substr($bytes, $at + 3, 8))[1] == 1533.0, 'live WebM gets a Duration (last block + one frame)');
ok(!ProctorPro::addDuration($tmp) && !ProctorPro::addDuration(__FILE__), 'Duration is added once, other files are left alone');
unlink($tmp);

// Safari records fragmented MP4: an ftyp piece, then moof/mdat pieces finfo cannot name
$fakeTrack = 999999990; // never a real attempt: the delete checks below must not touch real data
$s5 = ProctorPro::startSession($fakeTrack, $idUser, $idTest, $testCfg['detectors'], null, null);
$pieces = ["\x00\x00\x00\x18ftypiso5\x00\x00\x02\x00iso5mp41" . str_repeat("\x00", 64), "\x00\x00\x00\x10moof" . str_repeat("\x01", 64)];
foreach ($pieces as $i => $bytes) {
    $tmp = tempnam(sys_get_temp_dir(), 'pp'); file_put_contents($tmp, $bytes);
    ProctorPro::storeChunk($s5, 'camera', 1, $i, 0, $tmp, hash('sha256', $bytes), 'mp4');
}
try { $tmp = tempnam(sys_get_temp_dir(), 'pp'); file_put_contents($tmp, $pieces[1]); ProctorPro::storeChunk($s5, 'camera', 1, 9, 0, $tmp, hash('sha256', $pieces[1]), 'exe'); ok(false, 'unknown format accepted'); } catch (Throwable $e) { ok(true, 'unknown recording format rejected'); }
ProctorPro::endSession($s5, 'submitted');
$s5 = ProctorPro::finalize(ProctorPro::findSession((int) $s5['id']));
ok(array_column(json_decode($s5['media'], true), 'file') === ['camera-001.mp4'] && filesize(ProctorPro::dir($s5) . '/camera-001.mp4') === strlen(implode('', $pieces)), 'MP4 pieces merged into an .mp4 recording');

// a reset attempt (core lms.lo_user.deleted) or a deleted test (lms.test.deleted) removes its proctoring data
ProctorPro::recordViolation($s5, 'TAB_HIDDEN', '', 100, null);
$dir5 = ProctorPro::dir($s5);
Events::trigger('lms.lo_user.deleted', ['ids_reference' => [1], 'environment' => 'course_lo']); // other trackers send no id_track
Events::trigger('lms.lo_user.deleted', ['id_track' => $fakeTrack, 'object_type' => 'scorm', 'environment' => 'course_lo']);
ok(ProctorPro::findSession((int) $s5['id']) !== null, 'other learning objects being reset leave proctoring data alone');
Events::trigger('lms.lo_user.deleted', ['id_track' => $fakeTrack, 'object_type' => 'test', 'environment' => 'course_lo']);
ok(ProctorPro::findSession((int) $s5['id']) === null && !is_dir($dir5) && !sql_num_rows(sql_query('SELECT 1 FROM proctorpro_violation WHERE session_id = ' . (int) $s5['id'])), 'attempt reset deletes its sessions, files and flags');
$s6 = ProctorPro::startSession($fakeTrack, $idUser, $idTest, $testCfg['detectors'], null, $jpeg);
Events::trigger('lms.test.deleted', ['id_test' => 999999991, 'id_tracks' => [$fakeTrack]]);
ok(ProctorPro::findSession((int) $s6['id']) === null && !is_dir(ProctorPro::dir($s6)), 'test deletion deletes its sessions');

// decisions and appeals
try { ProctorPro::submitAppeal($s3, $idUser, 'Please look at this again.'); ok(false, 'appeal before any decision accepted'); } catch (Throwable $e) { ok(true, 'no appeal before a decision'); }
ok(!ProctorPro::decide($s3, 'bogus', '', $idUser), 'unknown decision refused');
ok(ProctorPro::decide($s3, 'warning', 'Looked away a lot', $idUser) && ProctorPro::decide($s3, 'cleared', 'Explained by the learner', $idUser), 'decisions recorded');
ok(ProctorPro::latestDecisions([(int) $s3['id']])[(int) $s3['id']]['decision'] === 'cleared' && count(ProctorPro::decisions((int) $s3['id'])) === 2, 'latest decision wins, history kept');
try { ProctorPro::submitAppeal($s3, $idUser + 1, 'Please look at this again.'); ok(false, 'appeal by someone else accepted'); } catch (DomainException $e) { ok(true, 'only the learner can appeal'); }
try { ProctorPro::submitAppeal($s3, $idUser, 'short'); ok(false, 'too short appeal accepted'); } catch (InvalidArgumentException $e) { ok(true, 'appeal needs at least 10 characters'); }
ProctorPro::submitAppeal($s3, $idUser, "I was reading the question aloud, it's how I concentrate.");
try { ProctorPro::submitAppeal($s3, $idUser, 'A second appeal for the same session.'); ok(false, 'second appeal accepted'); } catch (InvalidArgumentException $e) { ok(true, 'one appeal per session'); }
ok((ProctorPro::openAppeals([(int) $s3['id']])[(int) $s3['id']] ?? 0) === 1, 'appeal open');
$appealId = (int) ProctorPro::appeals((int) $s3['id'])[0]['id'];
ok(ProctorPro::answerAppeal($appealId, 'upheld', 'Accepted, thank you.', $idUser) !== null && ProctorPro::appeals((int) $s3['id'])[0]['status'] === 'upheld'
    && empty(ProctorPro::openAppeals([(int) $s3['id']])), 'appeal answered');

// clean up test data
foreach ([$s, $s2, $s3] as $x) {
    sql_query('DELETE FROM proctorpro_decision WHERE session_id = ' . (int) $x['id']);
    sql_query('DELETE FROM proctorpro_appeal WHERE session_id = ' . (int) $x['id']);
    sql_query('DELETE FROM proctorpro_notification WHERE session_id = ' . (int) $x['id']);
    array_map('unlink', glob(ProctorPro::dir($x) . '/*') ?: []); @rmdir(ProctorPro::dir($x));
    sql_query('DELETE FROM proctorpro_violation WHERE session_id = ' . (int) $x['id']);
    sql_query('DELETE FROM proctorpro_session WHERE id = ' . (int) $x['id']);
}
if (!$hadConfig) {
    sql_query("DELETE FROM proctorpro_test WHERE id_test = $idTest");
} else {
    ProctorPro::saveTestConfig($idTest, (bool) $hadRow['enabled'], (bool) $hadRow['use_defaults'], explode(',', $hadRow['detectors']), (int) $hadRow['auto_submit_after']);
}
echo empty($GLOBALS['fail']) ? "ALL PASSED\n" : "SOME FAILED\n";
