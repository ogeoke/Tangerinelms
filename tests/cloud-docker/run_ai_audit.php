<?php
// The audit log of the AI plugins, end to end: the real controllers over HTTP on real databases, with the real AuditLog (what it would hand to the log is
// read from EVENT_LOG), a stand-in picture service and a stand-in model server. What must be there (who is refused, what fails and why, what is deleted),
// and what must never be there (the words). INVENTED data only. Usage (DB_* set): php run_ai_audit.php
require __DIR__ . '/harness.php';

$plugins = function () {
    Seed::exec("DELETE FROM core_plugin WHERE name IN ('KnowledgeAssistant', 'CourseCreator', 'AdminInsights')");
    foreach (['KnowledgeAssistant', 'CourseCreator', 'AdminInsights'] as $name) {
        Seed::insert('core_plugin', ['name' => $name, 'title' => $name, 'category' => 'knowledge', 'version' => '1.0.0', 'author' => 'test', 'link' => '', 'priority' => 100, 'description' => '', 'regroup' => 0, 'active' => 1, 'core' => 0]);
    }
};
$plugins();
register_shutdown_function(function () { Seed::exec("DELETE FROM core_plugin WHERE name IN ('KnowledgeAssistant', 'CourseCreator', 'AdminInsights')"); });
wipe();
foreach (['coursecreator_drafts', 'aicore_usage', 'aicore_rate_limits', 'aicore_unanswered'] as $t) { Seed::exec("DELETE FROM $t"); }
$W = world('m', null);
$god = $W['god'];
$repo = new Plugin\CourseCreator\Draft\DraftRepository();
$draftId = $repo->save(0, 'course', $god, ['title' => 'Safety course', 'description' => str_repeat('d', 60), 'objectives' => ['a', 'b', 'c'], 'material' => '', 'modules' => [['title' => 'Module one', 'lessons' => [
    ['title' => 'Evacuation', 'summary' => 'How to leave the building.', 'body' => 'SECRET LESSON TEXT about the keypad code 1234.'], ['title' => 'Alarms', 'summary' => '', 'body' => '']]]]], ['pasted' => false, 'lessons' => []]);
$log = sys_get_temp_dir() . '/ai_audit.log';
(new Plugin\CourseCreator\Service\CourseCreatorService())->addImageSlot($god, $draftId, 0, 0, 0, 'A calm office');
@unlink($log);
@unlink(sys_get_temp_dir() . '/ca_upstream.log');
$env = array_merge(getenv(), ['TEST_USER' => (string)$god, 'EVENT_LOG' => $log, 'CHAT_PORT' => '18084', 'IMAGE_PORT' => '18083']);
$servers = [];
foreach ([[18083, 'img_upstream.php'], [18084, 'ca_upstream.php'], [18091, 'audit_app.php']] as [$port, $router]) {
    $servers[] = proc_open(['php', '-S', "127.0.0.1:$port", __DIR__ . '/' . $router], [0 => ['file', '/dev/null', 'r'], 1 => ['file', sys_get_temp_dir() . "/audit_$port.log", 'w'], 2 => ['file', sys_get_temp_dir() . "/audit_$port.log", 'a']], $pipes, __DIR__, $env);
}
register_shutdown_function(function () use ($servers) { foreach ($servers as $s) { proc_terminate($s); } });
for ($i = 0; $i < 50; $i++) { if (@fsockopen('127.0.0.1', 18091) && @fsockopen('127.0.0.1', 18083) && @fsockopen('127.0.0.1', 18084)) { break; } usleep(100000); }
function call(string $path, array $post = [], array $cookies = []): array
{
    $ch = curl_init('http://127.0.0.1:18091/' . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_COOKIE => http_build_query($cookies, '', '; '), CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]);
    $body = (string)curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    return ['status' => $status, 'body' => $body];
}
/** the events the audit log received since the last call of this function */
function events(): array
{
    global $log;
    $lines = array_values(array_filter(explode("\n", (string)@file_get_contents($log))));
    @unlink($log);
    $GLOBALS['allEvents'] = array_merge($GLOBALS['allEvents'] ?? [], $lines);

    return array_map(function ($l) { return json_decode($l, true); }, $lines);
}
function meta(array $event): array
{
    $m = $event['metadata'] ?? null;

    return is_array($m) ? $m : (is_string($m) ? (json_decode($m, true) ?: []) : []);
}
function form(int $draftId, array $extra = []): array
{
    global $repo;
    $c = $repo->find($draftId)['content'];
    $lessons = [];
    foreach ($c['modules'][0]['lessons'] as $l) { $row = ['title' => $l['title'], 'summary' => $l['summary'], 'body' => $l['body']]; foreach (Plugin\CourseCreator\Draft\CourseDraft::pictures($l) as $i => $p) { $row['images'][$i] = $p; } $lessons[] = $row; }

    return ['token' => 'tok', 'id' => $draftId, 'title' => $c['title'], 'description' => $c['description'], 'objectives' => implode("\n", $c['objectives']), 'modules' => [['title' => 'Module one', 'lessons' => $lessons]]] + $extra;
}
$A = 'ai audit log';
$seen = null;
check($A, 'an event has the shape of the other events of the LMS (action, type, category, result), so the Activity Logs screen lists it', function () use (&$seen) {
    call('cc/savecourse', form($GLOBALS['draftId'], ['image_make' => '0-0-0']) + [], ['perm' => 'no']);
    $e = events();
    $seen = $e[0] ?? null;
    $m = $seen ? meta($seen) : [];

    return $seen && ($seen['action'] ?? '') === 'Course Creator Denied' && ($seen['event_type'] ?? ($m['event_type'] ?? '')) !== '' ? true : json_encode($seen);
});
check($A, 'a request without the permission is recorded as denied, in the security category, with the feature and a reason code', function () use ($draftId) {
    call('cc/savecourse', form($draftId, ['image_make' => '0-0-0']), ['perm' => 'no']);
    $e = events();
    $x = $e[0] ?? [];
    $text = json_encode($x);

    return count($e) === 1 && strpos($text, 'course_creator.access_denied') !== false && strpos($text, 'no_permission') !== false && strpos($text, 'security') !== false && strpos($text, 'denied') !== false && strpos($text, 'create') !== false ? true : $text;
});
check($A, 'a picture the service refuses is recorded as a failed request: feature "image", reason "refused by provider", and not a word of the description', function () use ($draftId) {
    $f = form($draftId, ['image_make' => '0-0-0']);
    $f['modules'][0]['lessons'][0]['images'][0]['subject'] = 'REFUSE this green door SECRETWORD';
    call('cc/savecourse', $f);
    $e = events();
    $text = json_encode($e);

    return count($e) === 1 && strpos($text, 'course_creator.request_failed') !== false && strpos($text, 'refused_by_provider') !== false && strpos($text, 'image') !== false && strpos($text, 'failed') !== false && strpos($text, 'SECRETWORD') === false && strpos($text, 'Change the description') === false && strpos($text, 'green door') === false && strpos($text, 'SECRET LESSON') === false ? true : $text;
});
check($A, 'the monthly allowance used up is recorded as a refusal (denied) with the reason "allowance used"', function () use ($draftId) {
    Seed::insert('aicore_usage', ['tenant_id' => null, 'plugin' => 'x', 'kind' => 'chat', 'tokens' => 50, 'created_at' => date('Y-m-d H:i:s')]);
    $f = form($draftId, ['image_make' => '0-0-0']);
    call('cc/savecourse', $f, ['allowance' => '10']);
    $e = events();
    Seed::exec("DELETE FROM aicore_usage WHERE plugin = 'x'");
    $text = json_encode($e);

    return count($e) === 1 && strpos($text, 'allowance_used') !== false && strpos($text, 'denied') !== false && strpos($text, 'course_creator.request_failed') !== false ? true : $text;
});
check($A, 'the hourly limit for pictures is recorded as a refusal for rate', function () use ($draftId) {
    Seed::exec('DELETE FROM aicore_rate_limits');
    $f = form($draftId, ['image_make' => '0-0-0']);
    call('cc/savecourse', $f, ['imagelimit' => '1']);
    events();
    call('cc/savecourse', $f, ['imagelimit' => '1']);
    $e = events();
    $text = json_encode($e);

    return count($e) === 1 && strpos($text, 'rate_limited') !== false && strpos($text, 'denied') !== false ? true : $text;
});
check($A, 'a picture that worked is recorded as success without the words, and a mistake of the author (nothing chosen to upload) is not an event', function () use ($draftId) {
    Seed::exec('DELETE FROM aicore_rate_limits');
    $f = form($draftId, ['image_make' => '0-0-0']);
    $f['modules'][0]['lessons'][0]['images'][0]['subject'] = 'A calm office PLAINWORDS';
    call('cc/savecourse', $f);
    $made = events();
    call('cc/savecourse', form($draftId, ['image_upload' => '0-0-0']));
    $mistake = events();

    return count($made) === 1 && strpos(json_encode($made), 'course_creator.image_made') !== false && strpos(json_encode($made), 'PLAINWORDS') === false && $mistake === [] ? true : json_encode([$made, $mistake]);
});
check($A, 'the AI usage screen: a plain administrator is refused and it is recorded (security, denied); the super administrator is not', function () {
    call('usage/usage', [], ['level' => 'admin']);
    $denied = events();
    call('usage/usage', [], ['level' => 'god']);
    $fine = events();
    $text = json_encode($denied);

    return count($denied) === 1 && strpos($text, 'aicore.access_denied') !== false && strpos($text, 'not_super_admin') !== false && strpos($text, 'security') !== false && $fine === [] ? true : json_encode([$denied, $fine]);
});
check($A, 'stopping the keeping of unanswered questions records the change and the deletion with how many, and not the questions', function () {
    Seed::exec("DELETE FROM core_setting WHERE param_name = 'knowledgeassistant_unanswered_days'");
    Seed::insert('core_setting', ['param_name' => 'knowledgeassistant_unanswered_days', 'param_value' => '30', 'value_type' => 'int', 'max_size' => 3, 'pack' => 'KnowledgeAssistant', 'regroup' => 99, 'sequence' => 111]);
    Seed::exec('DELETE FROM aicore_unanswered');
    foreach (['KEPTWORDS one about parking', 'KEPTWORDS two about badges', 'KEPTWORDS three about leave'] as $i => $q) {
        Seed::insert('aicore_unanswered', ['tenant_id' => null, 'plugin' => 'courseassistant', 'course_id' => 1, 'question_key' => sha1("k$i"), 'question' => $q, 'times' => 1, 'status' => 'open', 'first_seen' => date('Y-m-d H:i:s'), 'last_seen' => date('Y-m-d H:i:s')]);
    }
    call('usage/savekeep', ['token' => 'tok', 'days' => '0']);
    $e = events();
    $text = json_encode($e);

    return count($e) === 2 && strpos($text, 'aicore.unanswered_days_changed') !== false && strpos($text, 'aicore.unanswered_deleted') !== false && strpos($text, 'Questions deleted: 3') !== false && strpos($text, 'KEPTWORDS') === false ? true : $text;
});
check($A, 'saving 0 again, with nothing kept, records nothing', function () {
    call('usage/savekeep', ['token' => 'tok', 'days' => '0']);

    return events() === [] ? true : 'an event was recorded';
});
check($A, 'Admin Insights: a failing AI is recorded as a failed request (feature "ask", reason "provider error"), without the question', function () {
    call('insights/ask', ['token' => 'tok', 'question' => 'Who is overdue in INSIGHTWORDS compliance?'], ['model' => 'fail']);
    $e = events();
    $text = json_encode($e);

    return count($e) === 1 && strpos($text, 'admin_insights.request_failed') !== false && strpos($text, 'provider_error') !== false && strpos($text, 'Feature: ask') !== false && strpos($text, 'returned an error') === false && strpos($text, 'INSIGHTWORDS') === false ? true : $text;
});
check($A, 'Admin Insights: the hourly limit is a refusal for rate; a person without the permission is recorded as denied', function () {
    Seed::exec('DELETE FROM aicore_rate_limits');
    call('insights/ask', ['token' => 'tok', 'question' => 'Who is overdue?'], ['insightslimit' => '1']);
    events();
    call('insights/ask', ['token' => 'tok', 'question' => 'Who is overdue?'], ['insightslimit' => '1']);
    $limited = json_encode(events());
    call('insights/ask', ['token' => 'tok', 'question' => 'Who is overdue?'], ['perm' => 'no']);
    $denied = json_encode(events());

    return strpos($limited, 'rate_limited') !== false && strpos($limited, 'admin_insights.request_failed') !== false && strpos($denied, 'admin_insights.access_denied') !== false && strpos($denied, 'no_permission') !== false ? true : json_encode([$limited, $denied]);
});
check($A, 'the Knowledge AI Assistant settings: saving them records the changed values, a new key only as "replaced" (never the key), and Test connection is recorded with the provider and the result', function () {
    events();
    call('ka/savesettings', ['provider' => 'ollama', 'model' => 'audit-model-x', 'api_key' => 'sk-THIS-KEY-MUST-NOT-BE-LOGGED', 'streaming' => 'off']);
    $saved = events();
    $text = json_encode($saved);
    $a = strpos($text, 'settings.updated') !== false && strpos($text, 'audit-model-x') !== false && strpos($text, 'THIS-KEY-MUST-NOT') === false && strpos($text, 'redacted') !== false;
    call('ka/testconnection', []);
    $tested = events();
    $t = json_encode($tested);

    return $a && strpos($t, 'settings.connection_tested') !== false && strpos($t, 'ollama') !== false && strpos($t, 'THIS-KEY-MUST-NOT') === false ? true : json_encode([$saved, $tested]);
});
check($A, 'across all of this, no word of the lessons, the descriptions, the questions or the keys ever reached the audit log', function () {
    $all = implode("\n", $GLOBALS['allEvents'] ?? []);
    foreach (['SECRETWORD', 'PLAINWORDS', 'KEPTWORDS', 'INSIGHTWORDS', 'SECRET LESSON', 'keypad', 'green door', 'calm office', 'sk-LEAK'] as $word) {
        if (stripos($all, $word) !== false) { return "the audit log holds '$word'"; }
    }

    return strlen($all) > 500 ? true : 'nothing was recorded, so nothing was checked';
});
foreach ($servers as $s) { proc_terminate($s); }
finish(__DIR__ . '/out/ai_audit_' . getDatabaseDriver() . '.json');
