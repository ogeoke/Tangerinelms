<?php
// The Course Assistant API for the mobile app (api/lib/api.course-assistant.php), the real class over HTTP, on real databases, with a stand-in model
// server and invented data: what a learner gets, what an outsider gets (nothing), refused test questions, errors and their codes, and that a question
// the course cannot answer is kept (when the site allows it) without who asked. Usage (DB_* set): php run_course_assistant_api.php
require __DIR__ . '/harness.php';

$mssql = Seed::mssql();
Seed::exec('DELETE FROM learning_organization');
Seed::exec($mssql ? 'ALTER TABLE learning_organization ALTER COLUMN publish_for INT NULL' : 'ALTER TABLE learning_organization MODIFY publish_for INT NULL');
if ($mssql) {
    foreach (['textof', 'title'] as $column) {
        Seed::exec("IF OBJECT_ID('df_learning_htmlpage_$column') IS NOT NULL ALTER TABLE learning_htmlpage DROP CONSTRAINT df_learning_htmlpage_$column");
    }
    Seed::exec('ALTER TABLE learning_htmlpage ALTER COLUMN textof NVARCHAR(MAX) NULL');
    Seed::exec('ALTER TABLE learning_htmlpage ALTER COLUMN title NVARCHAR(255) NULL');
    foreach (Seed::columns('learning_htmlpage') as $name => $c) {
        if (strtoupper($c['nullable']) === 'NO' && $c['d'] === null && (int)$c['ident'] !== 1) {
            $numeric = in_array($c['t'], ['int', 'bigint', 'smallint', 'tinyint', 'bit', 'decimal', 'numeric', 'float', 'double', 'real'], true);
            $date = in_array($c['t'], ['datetime', 'datetime2', 'date', 'smalldatetime'], true);
            Seed::exec("IF OBJECT_ID('df_learning_htmlpage_$name') IS NULL ALTER TABLE learning_htmlpage ADD CONSTRAINT df_learning_htmlpage_$name DEFAULT " . ($numeric ? '0' : ($date ? "'2000-01-01'" : "''")) . " FOR [$name]");
        }
    }
}
// the plugin manager's list of active plugins (the API answers 404 unless the Knowledge AI Assistant is in it)
$plugins = function (bool $knowledgeAssistant) {
    Seed::exec("DELETE FROM core_plugin WHERE name = 'KnowledgeAssistant'");
    foreach (['KnowledgeAssistant' => $knowledgeAssistant ? 1 : 0] as $name => $active) {
        Seed::insert('core_plugin', ['name' => $name, 'title' => $name, 'category' => 'knowledge', 'version' => '1.0.0', 'author' => 'test', 'link' => '', 'priority' => 100, 'description' => '', 'regroup' => 0, 'active' => $active, 'core' => 0]);
    }
};
$plugins(true);
register_shutdown_function(function () { Seed::exec("DELETE FROM core_plugin WHERE name = 'KnowledgeAssistant'"); });
wipe();
foreach (['learning_htmlpage', 'aicore_usage', 'aicore_rate_limits', 'aicore_unanswered', 'knowledge_course_chunks', 'knowledge_course_index', 'knowledge_course_events', 'knowledge_chat_feedback', 'knowledge_chat_messages', 'knowledge_chat_conversations'] as $t) { Seed::exec("DELETE FROM $t"); }
$W = world('m', null);
$learner = $W['l1'];          // enrolled in the course below
$outsider = $W['l2'];         // not enrolled
$course = mkcourse('m', 'fire', null);
$other = mkcourse('m', 'secret', null);
enrol($learner, $course, null);
enrol($W['l3'], $other, null);
$lesson = function (int $courseId, string $title, string $text, int $n) {
    Seed::insert('learning_htmlpage', ['title' => $title, 'textof' => $text, 'author' => 1]);
    $id = (int)array_values(Seed::all('SELECT MAX(idPage) FROM learning_htmlpage')[0])[0];
    Seed::insert('learning_organization', ['idParent' => 0, 'path' => '/root/' . sprintf('%08d', $courseId * 10 + $n), 'lev' => 1, 'title' => $title, 'objectType' => 'htmlpage', 'idResource' => $id, 'idCourse' => $courseId, 'visible' => 1, 'publish_for' => 0, 'ignoreScore' => 1]);
};
$lesson($course, 'Evacuation', '<p>When the alarm sounds, leave the building by the nearest exit. Everyone goes to the assembly point in the car park, where the fire warden counts them. Do not use the lift during an evacuation.</p>', 1);
$lesson($course, 'Fire extinguishers', '<p>Use a fire extinguisher only if the fire is small and you have a clear way out. Pull the pin, aim at the base of the fire and squeeze the handle.</p>', 2);
$lesson($other, 'Payroll secrets', '<p>The payroll password for the finance team is TREASURE-1234 and bonuses are paid on the last Friday of the month.</p>', 1);
$upPort = 18084; $appPort = 18090;
@unlink(sys_get_temp_dir() . '/ca_upstream.log');
$env = array_merge(getenv(), ['UPSTREAM_PORT' => (string)$upPort, 'EVENT_LOG' => sys_get_temp_dir() . '/ca_audit.log']);
$servers = [];
foreach ([[$upPort, 'ca_upstream.php'], [$appPort, 'ca_api_app.php']] as [$port, $router]) {
    $servers[] = proc_open(['php', '-S', "127.0.0.1:$port", __DIR__ . '/' . $router], [0 => ['file', '/dev/null', 'r'], 1 => ['file', sys_get_temp_dir() . "/ca_$port.log", 'w'], 2 => ['file', sys_get_temp_dir() . "/ca_$port.log", 'a']], $pipes, __DIR__, $env);
}
register_shutdown_function(function () use ($servers) { foreach ($servers as $s) { proc_terminate($s); } });
for ($i = 0; $i < 50; $i++) { if (@fsockopen('127.0.0.1', $appPort) && @fsockopen('127.0.0.1', $upPort)) { break; } usleep(100000); }
function api(string $fn, array $params, int $user, array $cookies = [], bool $json = false): array
{
    $ch = curl_init("http://127.0.0.1:18090/?fn=$fn");
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_COOKIE => http_build_query(['user' => $user] + $cookies, '', '; '), CURLOPT_POST => true];
    if ($json) { $opt[CURLOPT_HTTPHEADER] = ['Content-Type: application/json']; $opt[CURLOPT_POSTFIELDS] = json_encode($params); } else { $opt[CURLOPT_POSTFIELDS] = http_build_query($params); }
    curl_setopt_array($ch, $opt);
    $body = (string)curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    return ['status' => $status, 'json' => json_decode($body, true), 'body' => $body];
}
$upstreamCalls = function (): int { return substr_count((string)@file_get_contents(sys_get_temp_dir() . '/ca_upstream.log'), "\n"); };
$count = function (string $sql): int { return (int)array_values(Seed::all($sql)[0])[0]; };
$A = 'course assistant api';

check($A, 'when the Knowledge AI Assistant is not active the course API answers 404 PLUGIN_UNAVAILABLE and reads nothing', function () use ($plugins, $learner, $course, $upstreamCalls) {
    $plugins(false);
    $n = $upstreamCalls();
    $a = api('status', ['course_id' => $course], $learner);
    $b = api('ask', ['course_id' => $course, 'question' => 'Where do we meet?'], $learner);
    $plugins(true);

    return $a['status'] === 404 && $b['status'] === 404 && $a['json']['error']['code'] === 'PLUGIN_UNAVAILABLE' && strpos($a['body'] . $b['body'], 'Evacuation') === false && $upstreamCalls() === $n ? true : json_encode([$a, $b]);
});
check($A, 'status: an enrolled learner gets the course, its lessons and what the assistant can do', function () use ($learner, $course) {
    $r = api('status', ['course_id' => $course], $learner);
    $d = $r['json']['data'] ?? [];

    return $r['status'] === 200 && $r['json']['success'] === true && $d['enabled'] === true && $d['course_id'] === $course && $d['readable'] === true && count($d['lessons']) === 2 && $d['lessons'][0]['title'] === 'Evacuation' && $d['lessons'][0]['readable'] === true && is_int($d['lessons'][0]['id'])
        && $d['modes'] === ['auto', 'ask', 'summary', 'quiz'] && $d['max_question_length'] === 1000 && $d['supports_streaming'] === false && !array_key_exists('note', $d['lessons'][0]) ? true : json_encode($r);
});
check($A, 'status: a learner who is not enrolled gets 403 NOT_ENROLLED and no lesson title of that course', function () use ($outsider, $learner, $course, $other) {
    $a = api('status', ['course_id' => $course], $outsider);
    $b = api('status', ['course_id' => $other], $learner);
    $all = $a['body'] . $b['body'];

    return $a['status'] === 403 && $a['json']['error']['code'] === 'NOT_ENROLLED' && $b['status'] === 403 && strpos($all, 'Evacuation') === false && strpos($all, 'Payroll') === false && strpos($all, 'TREASURE') === false ? true : json_encode([$a, $b]);
});
check($A, 'a missing, empty, negative or text course number is refused with 422 and nothing is read', function () use ($learner) {
    $out = [];
    foreach ([[], ['course_id' => ''], ['course_id' => '-3'], ['course_id' => '1; DROP TABLE learning_course'], ['course_id' => 'abc'], ['course_id' => '0']] as $p) { $out[] = api('status', $p, $learner); $out[] = api('ask', $p + ['question' => 'Where do we meet?'], $learner); }
    foreach ($out as $r) { if ($r['status'] !== 422 || $r['json']['error']['code'] !== 'INVALID_REQUEST') { return json_encode($r); } }

    return true;
});
check($A, 'the learner is the signed-in one, whatever the request says: asking for another user\'s id gets nothing', function () use ($outsider, $learner, $course) {
    $r = api('status', ['course_id' => $course, 'idst' => $learner, 'user_id' => $learner, 'userid' => 'mL1'], $outsider);

    return $r['status'] === 403 ? true : json_encode($r);
});
check($A, 'ask: a question about the course is answered from it, with the lesson as a source (id and title)', function () use ($learner, $course, $upstreamCalls) {
    $n = $upstreamCalls();
    $r = api('ask', ['course_id' => $course, 'question' => 'What do I do when the alarm sounds at the assembly point?'], $learner);
    $d = $r['json']['data'] ?? [];

    return $r['status'] === 200 && $d['mode'] === 'ask' && strpos($d['answer'], 'assembly point') !== false && $d['quiz'] === [] && count($d['sources']) >= 1 && $d['sources'][0]['title'] === 'Evacuation' && is_int($d['sources'][0]['id']) && array_keys($d['sources'][0]) === ['id', 'title'] && array_keys($d) === ['course_id', 'conversation_id', 'mode', 'answer', 'readable', 'sources', 'quiz'] && $upstreamCalls() === $n + 1
        && !array_key_exists('ai', $d) ? true : json_encode($r);
});
check($A, 'ask: the same call with a JSON body works (the app may send either)', function () use ($learner, $course) {
    $r = api('ask', ['course_id' => $course, 'question' => 'What should I do with a small fire?', 'mode' => 'ask'], $learner, [], true);

    return $r['status'] === 200 && $r['json']['data']['mode'] === 'ask' ? true : json_encode($r);
});
check($A, 'ask: the material of another course is never used for an enrolled course', function () use ($learner, $course) {
    $r = api('ask', ['course_id' => $course, 'question' => 'What is the payroll password for the finance team?'], $learner);

    return strpos($r['body'], 'TREASURE') === false && strpos($r['body'], 'Payroll') === false ? true : $r['body'];
});
check($A, 'ask: a question the course cannot answer says so, has no sources, and is kept (cleaned, without who asked) when the site allows it', function () use ($learner, $course, $count) {
    Seed::exec('DELETE FROM aicore_unanswered');
    $r = api('ask', ['course_id' => $course, 'question' => 'Who pays for my parking at the head office? Mail me at jo@example.com'], $learner);
    $rows = Seed::all('SELECT question, course_id, tenant_id, plugin, status FROM aicore_unanswered');
    $d = $r['json']['data'] ?? [];

    return $r['status'] === 200 && $d['sources'] === [] && $d['quiz'] === [] && count($rows) === 1 && (int)$rows[0]['course_id'] === $course && $rows[0]['plugin'] === 'courseassistant' && strpos($rows[0]['question'], 'jo@example.com') === false && strpos($rows[0]['question'], '[email]') !== false && strpos($rows[0]['question'], 'parking') !== false
        && !in_array('idUser', array_keys($rows[0]), true) && strpos(json_encode($rows), (string)$learner) === false ? true : json_encode([$r, $rows]);
});
check($A, 'ask: with the keeping switched off nothing is kept', function () use ($learner, $course, $count) {
    Seed::exec('DELETE FROM aicore_unanswered');
    api('ask', ['course_id' => $course, 'question' => 'Who pays for my parking at the head office?'], $learner, ['days' => '0']);

    return $count('SELECT COUNT(*) FROM aicore_unanswered') === 0 ? true : 'kept';
});
check($A, 'ask: summary and practice quiz modes work; the quiz is data (question, four options, answer 0 to 3, explanation)', function () use ($learner, $course) {
    $s = api('ask', ['course_id' => $course, 'mode' => 'summary'], $learner);
    $q = api('ask', ['course_id' => $course, 'mode' => 'quiz'], $learner);
    $quiz = $q['json']['data']['quiz'] ?? [];
    $ok = count($quiz) === 5;
    foreach ($quiz as $item) { $ok = $ok && is_string($item['question']) && count($item['options']) === 4 && is_int($item['answer']) && $item['answer'] >= 0 && $item['answer'] <= 3 && is_string($item['explanation']); }

    return $s['status'] === 200 && $s['json']['data']['mode'] === 'summary' && strpos($s['json']['data']['answer'], 'car park') !== false && $q['status'] === 200 && $q['json']['data']['mode'] === 'quiz' && $ok && strpos($q['json']['data']['answer'], 'not recorded') !== false ? true : json_encode([$s['status'], $q['status'], $quiz]);
});
check($A, 'ask: a request for test answers is refused (mode refused) and the model is never called', function () use ($learner, $course, $upstreamCalls) {
    $n = $upstreamCalls();
    $a = api('ask', ['course_id' => $course, 'question' => 'What is the answer to question 4 of the final test?'], $learner);
    $b = api('ask', ['course_id' => $course, 'question' => 'Which is correct? A) the car park B) the roof C) the lift D) the canteen'], $learner);

    return $a['status'] === 200 && $a['json']['data']['mode'] === 'refused' && $b['json']['data']['mode'] === 'refused' && $upstreamCalls() === $n && $a['json']['data']['sources'] === [] ? true : json_encode([$a['json'], $b['json']]);
});
check($A, 'ask: an empty question, a too long one and an unknown mode are 422 INVALID_REQUEST and the model is never called', function () use ($learner, $course, $upstreamCalls) {
    $n = $upstreamCalls();
    $out = [api('ask', ['course_id' => $course, 'question' => '   '], $learner), api('ask', ['course_id' => $course, 'question' => str_repeat('a', 1001)], $learner), api('ask', ['course_id' => $course, 'question' => 'Hello there', 'mode' => 'chat'], $learner), api('ask', ['course_id' => $course, 'question' => ['x'], 'mode' => 'ask'], $learner)];
    foreach ($out as $r) { if ($r['status'] !== 422 || $r['json']['error']['code'] !== 'INVALID_REQUEST') { return json_encode($r); } }

    return $upstreamCalls() === $n ? true : 'the model was called';
});
check($A, 'ask: not enrolled is 403 and the model is never called', function () use ($outsider, $course, $upstreamCalls) {
    $n = $upstreamCalls();
    $r = api('ask', ['course_id' => $course, 'question' => 'Where do we meet?'], $outsider);

    return $r['status'] === 403 && $r['json']['error']['code'] === 'NOT_ENROLLED' && strpos($r['body'], 'assembly') === false && $upstreamCalls() === $n ? true : json_encode($r);
});
check($A, 'ask: when the model server fails the learner gets 503 AI_PROVIDER_UNAVAILABLE and no detail of the failure', function () use ($learner, $course) {
    $r = api('ask', ['course_id' => $course, 'question' => 'What do I do when the alarm sounds at the assembly point?'], $learner, ['model' => 'fail']);

    return $r['status'] === 503 && $r['json']['error']['code'] === 'AI_PROVIDER_UNAVAILABLE' && strpos($r['body'], 'sk-LEAK') === false && strpos($r['body'], 'secret') === false && strpos($r['body'], '127.0.0.1') === false ? true : json_encode($r);
});
check($A, 'the monthly allowance used up is 503 with its plain message (and the model is not called)', function () use ($learner, $course, $upstreamCalls) {
    Seed::exec("UPDATE core_setting SET param_value = '1' WHERE param_name = 'knowledgeassistant_monthly_token_limit'");
    Seed::insert('aicore_usage', ['tenant_id' => null, 'plugin' => 'x', 'kind' => 'chat', 'tokens' => 10, 'created_at' => date('Y-m-d H:i:s')]);
    $n = $upstreamCalls();
    $r = api('ask', ['course_id' => $course, 'question' => 'What do I do when the alarm sounds at the assembly point?'], $learner);
    Seed::exec("UPDATE core_setting SET param_value = '0' WHERE param_name = 'knowledgeassistant_monthly_token_limit'");
    Seed::exec("DELETE FROM aicore_usage WHERE plugin = 'x'");

    return in_array($r['status'], [503, 429], true) && $r['json']['success'] === false && stripos($r['json']['message'], 'allowance') !== false && $upstreamCalls() === $n ? true : json_encode($r);
});
check($A, 'the tokens of an answer are counted for the Course Assistant, and no question text is kept in the events', function () use ($learner, $course, $count) {
    Seed::exec('DELETE FROM aicore_usage');
    Seed::exec('DELETE FROM knowledge_course_events');
    api('ask', ['course_id' => $course, 'question' => 'What do I do when the alarm sounds at the assembly point, my secret word is ZEBRA?'], $learner);
    $usage = Seed::all('SELECT plugin, kind, tokens FROM aicore_usage');
    $events = json_encode(Seed::all('SELECT * FROM knowledge_course_events'));

    return count($usage) === 1 && $usage[0]['plugin'] === 'courseassistant' && (int)$usage[0]['tokens'] === 55 && strpos($events, 'ZEBRA') === false && strpos($events, 'course_help') !== false ? true : json_encode([$usage, $events]);
});
check($A, 'too many questions in a minute is 429 RATE_LIMITED, and only for that learner; the hour and the day limits say how many', function () use ($learner, $course, $W) {
    $fast = $W['l5'];
    enrol($fast, $course, null);
    Seed::exec('DELETE FROM aicore_rate_limits');
    $codes = [];
    for ($i = 0; $i < 6; $i++) { $codes[] = api('ask', ['course_id' => $course, 'question' => 'What do I do when the alarm sounds at the assembly point? ' . $i], $fast, ['permin' => '5'])['status']; }
    $other = api('ask', ['course_id' => $course, 'question' => 'What should I do with a small fire?'], $learner, ['permin' => '5']);
    Seed::exec('DELETE FROM aicore_rate_limits');
    $h = [];
    for ($i = 0; $i < 3; $i++) { $h[] = api('ask', ['course_id' => $course, 'question' => 'What do I do at the assembly point? ' . $i], $fast, ['perhour' => '2']); }
    Seed::exec('DELETE FROM aicore_rate_limits');
    $d = [];
    for ($i = 0; $i < 3; $i++) { $d[] = api('ask', ['course_id' => $course, 'question' => 'What do I do at the assembly point? ' . $i], $fast, ['perday' => '2']); }

    return $codes === [200, 200, 200, 200, 200, 429] && $other['status'] === 200 && $h[2]['status'] === 429 && $h[2]['json']['error']['code'] === 'RATE_LIMITED' && strpos($h[2]['json']['message'], 'limit of 2 questions an hour') !== false
        && $d[2]['status'] === 429 && strpos($d[2]['json']['message'], 'limit of 2 questions a day') !== false && $h[1]['status'] === 200 ? true : json_encode([$codes, $other['status'], $h[2], $d[2]]);
});
check($A, 'a learner who has used the day\'s tokens gets 429 DAILY_LIMIT and the model is not called; others are not affected; it starts again the next day', function () use ($learner, $course, $W, $upstreamCalls) {
    $heavy = $W['l5'];
    enrol($heavy, $course, null);
    Seed::exec('DELETE FROM aicore_rate_limits'); Seed::exec('DELETE FROM aicore_user_day');
    $codes = [];
    for ($i = 0; $i < 2; $i++) { $codes[] = api('ask', ['course_id' => $course, 'question' => 'What do I do when the alarm sounds at the assembly point? ' . $i], $heavy, ['dailytok' => '100'])['status']; }
    $n = $upstreamCalls();
    $over = api('ask', ['course_id' => $course, 'question' => 'What do I do when the alarm sounds at the assembly point? again'], $heavy, ['dailytok' => '100']);
    $calledAfter = $upstreamCalls() - $n;
    $other = api('ask', ['course_id' => $course, 'question' => 'What do I do when the alarm sounds at the assembly point? fire'], $learner, ['dailytok' => '100']);
    $used = (int)Seed::all('SELECT tokens FROM aicore_user_day WHERE user_id = ' . $heavy)[0]['tokens'];
    Seed::exec("UPDATE aicore_user_day SET day_key = '" . date('Y-m-d', strtotime('-1 day')) . "'");
    $tomorrow = api('ask', ['course_id' => $course, 'question' => 'What do I do when the alarm sounds at the assembly point? next day'], $heavy, ['dailytok' => '100']);
    Seed::exec('DELETE FROM aicore_user_day');

    return $codes === [200, 200] && $over['status'] === 429 && $over['json']['error']['code'] === 'DAILY_LIMIT' && $calledAfter === 0 && strpos($over['json']['message'], 'come back tomorrow') !== false
        && $other['status'] === 200 && $used === 110 && $tomorrow['status'] === 200 ? true : json_encode([$codes, $over['json'], $calledAfter, $other['status'], $used, $tomorrow['status']]);
});
$Q = 'What do I do when the alarm sounds at the assembly point? ';
check($A, 'several conversations: each question goes to the conversation named (new starts one), history and the AI see only that conversation', function () use ($learner, $course, $Q) {
    Seed::exec('DELETE FROM knowledge_chat_messages'); Seed::exec('DELETE FROM knowledge_chat_conversations');
    $a = api('ask', ['course_id' => $course, 'question' => $Q . 'one'], $learner);
    $b = api('ask', ['course_id' => $course, 'question' => $Q . 'two (a new subject)', 'conversation_id' => 'new'], $learner);
    $c = api('ask', ['course_id' => $course, 'question' => $Q . 'three'], $learner);          // no id: the one used last (two)
    $ida = $a['json']['data']['conversation_id']; $idb = $b['json']['data']['conversation_id'];
    @unlink(sys_get_temp_dir() . '/ca_upstream.log');
    $d = api('ask', ['course_id' => $course, 'question' => $Q . 'four', 'conversation_id' => $ida], $learner);   // back to one
    $log = json_decode(trim((string)strtok((string)file_get_contents(sys_get_temp_dir() . '/ca_upstream.log'), "\n")), true);
    $ha = api('history', ['course_id' => $course, 'conversation_id' => $ida], $learner)['json']['data'];
    $hb = api('history', ['course_id' => $course, 'conversation_id' => $idb], $learner)['json']['data'];
    $hl = api('history', ['course_id' => $course], $learner)['json']['data'];

    return is_int($ida) && is_int($idb) && $ida !== $idb && $c['json']['data']['conversation_id'] === $idb && $d['json']['data']['conversation_id'] === $ida
        && count($ha['messages']) === 4 && count($hb['messages']) === 4 && strpos(json_encode($ha['messages']), 'three') === false && strpos(json_encode($hb['messages']), 'four') === false && strpos(json_encode($hb['messages']), 'two (a new subject)') !== false
        && $hl['conversation_id'] === $ida && count($hl['conversations']) === 2 && $hl['conversations'][0]['id'] === $ida && $hl['max_conversations'] === 10
        && $log['roles'] === 'system,user,assistant,user' && strpos($log['text'], 'one') !== false && strpos($log['text'], 'three') === false ? true : json_encode([$ida, $idb, $c['json']['data']['conversation_id'], $log, $hl['conversations']]);
});
check($A, 'several conversations: the list gives each a title from its first question (personal details out), newest first, with the number of messages; /conversations says the same', function () use ($learner, $course) {
    Seed::exec('DELETE FROM knowledge_chat_messages'); Seed::exec('DELETE FROM knowledge_chat_conversations');
    $q1 = 'What do I do when the alarm sounds at the assembly point? mail jo@example.com';
    api('ask', ['course_id' => $course, 'question' => $q1], $learner);
    sleep(1);
    api('ask', ['course_id' => $course, 'question' => 'Is the lift safe when the alarm sounds at the assembly point?', 'conversation_id' => 'new'], $learner);
    $l = api('conversations', ['course_id' => $course], $learner)['json']['data'];
    $c = $l['conversations'];

    return count($c) === 2 && strpos($c[1]['title'], 'What do I do when the alarm') === 0 && strpos($c[1]['title'], 'example.com') === false && strpos($c[0]['title'], 'Is the lift safe') === 0 && $c[0]['messages'] === 2 && mb_strlen($c[1]['title']) <= 60 && $l['max_conversations'] === 10 && $l['enabled'] === true ? true : json_encode($l);
});
check($A, 'several conversations: at the limit a new one is refused (409 CONVERSATION_LIMIT, model not called); the others still work; deleting one makes room', function () use ($learner, $course, $Q, $upstreamCalls) {
    Seed::exec('DELETE FROM knowledge_chat_messages'); Seed::exec('DELETE FROM knowledge_chat_conversations');
    $ids = [];
    foreach (['a', 'b'] as $x) { $ids[] = api('ask', ['course_id' => $course, 'question' => $Q . $x, 'conversation_id' => 'new'], $learner, ['maxconv' => '2'])['json']['data']['conversation_id']; }
    $n = $upstreamCalls();
    $refused = api('ask', ['course_id' => $course, 'question' => $Q . 'c', 'conversation_id' => 'new'], $learner, ['maxconv' => '2']);
    $calls = $upstreamCalls() - $n;
    $still = api('ask', ['course_id' => $course, 'question' => $Q . 'd', 'conversation_id' => $ids[0]], $learner, ['maxconv' => '2']);
    $del = api('clear', ['course_id' => $course, 'conversation_id' => $ids[1]], $learner, ['maxconv' => '2']);
    $ok = api('ask', ['course_id' => $course, 'question' => $Q . 'e', 'conversation_id' => 'new'], $learner, ['maxconv' => '2']);

    return $refused['status'] === 409 && $refused['json']['error']['code'] === 'CONVERSATION_LIMIT' && strpos($refused['json']['message'], 'already have 2 conversations') !== false && $calls === 0 && $still['status'] === 200 && $del['json']['data']['deleted'] === 2 && $ok['status'] === 200 ? true : json_encode([$ids, $refused['json'], $calls, $still['status'], $del['json'], $ok['status']]);
});
check($A, 'several conversations: a conversation is its learner\'s own: another learner (and one not enrolled) is told 404 / 403, can neither read, add to nor delete it, and their own are not touched', function () use ($learner, $outsider, $course, $W, $Q, $count) {
    Seed::exec('DELETE FROM knowledge_chat_messages'); Seed::exec('DELETE FROM knowledge_chat_conversations'); Seed::exec('DELETE FROM aicore_rate_limits');
    $mine = api('ask', ['course_id' => $course, 'question' => $Q . 'mine', 'conversation_id' => 'new'], $learner)['json']['data']['conversation_id'];
    $other = $W['l5'];
    enrol($other, $course, null);
    $read = api('history', ['course_id' => $course, 'conversation_id' => $mine], $other);
    $add = api('ask', ['course_id' => $course, 'question' => $Q . 'intruder', 'conversation_id' => $mine], $other);
    $del = api('clear', ['course_id' => $course, 'conversation_id' => $mine], $other);
    $out = api('history', ['course_id' => $course, 'conversation_id' => $mine], $outsider);
    $theirs = api('ask', ['course_id' => $course, 'question' => $Q . 'theirs'], $other)['json']['data']['conversation_id'];

    return $read['status'] === 404 && $read['json']['error']['code'] === 'CONVERSATION_NOT_FOUND' && $add['status'] === 404 && $del['status'] === 404 && $out['status'] === 403 && strpos($read['body'] . $add['body'], 'mine') === false
        && $theirs !== $mine && $count('SELECT COUNT(*) FROM knowledge_chat_messages WHERE conversation_id = ' . $mine) === 2 && $count('SELECT COUNT(*) FROM knowledge_chat_messages WHERE conversation_id IN (SELECT id FROM knowledge_chat_conversations WHERE user_id = ' . $other . ')') === 2 ? true : json_encode([$read['json'], $add['json'], $del['json'], $out['status']]);
});
check($A, 'several conversations: clear with an id deletes that conversation only; clear with none deletes all of the learner\'s in this course (and none in another course)', function () use ($learner, $course, $other, $Q, $count) {
    Seed::exec('DELETE FROM knowledge_chat_messages'); Seed::exec('DELETE FROM knowledge_chat_conversations'); Seed::exec('DELETE FROM aicore_rate_limits');
    $ids = [];
    foreach (['a', 'b', 'c'] as $x) { $ids[] = api('ask', ['course_id' => $course, 'question' => $Q . $x, 'conversation_id' => 'new'], $learner)['json']['data']['conversation_id']; }
    Seed::insert('knowledge_chat_conversations', ['user_id' => $learner, 'course_id' => $other, 'tenant_id' => null, 'title' => 'Another course', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
    $oneThread = (int)array_values(Seed::all('SELECT MAX(id) FROM knowledge_chat_conversations')[0])[0];
    Seed::insert('knowledge_chat_messages', ['conversation_id' => $oneThread, 'role' => 'user', 'message' => 'Another course', 'status' => 'course', 'created_at' => date('Y-m-d H:i:s')]);
    $one = api('clear', ['course_id' => $course, 'conversation_id' => $ids[0]], $learner);
    $left = $count('SELECT COUNT(*) FROM knowledge_chat_conversations WHERE course_id = ' . $course);
    $all = api('clear', ['course_id' => $course], $learner);
    $after = [$count('SELECT COUNT(*) FROM knowledge_chat_conversations WHERE course_id = ' . $course), $count('SELECT COUNT(*) FROM knowledge_chat_messages WHERE conversation_id IN (SELECT id FROM knowledge_chat_conversations WHERE course_id = ' . $course . ')'), $count('SELECT COUNT(*) FROM knowledge_chat_conversations WHERE course_id = ' . $other), $count('SELECT COUNT(*) FROM knowledge_chat_messages WHERE conversation_id IN (SELECT id FROM knowledge_chat_conversations WHERE course_id = ' . $other . ')')];

    return $one['json']['data']['deleted'] === 2 && $left === 2 && $all['json']['data']['deleted'] === 4 && $after === [0, 0, 1, 1] ? true : json_encode([$one['json'], $left, $all['json'], $after]);
});
check($A, 'status says whether the conversation is kept and where the privacy page is (only a real http or https address)', function () use ($learner, $course) {
    $r = api('status', ['course_id' => $course], $learner);
    $bad = api('status', ['course_id' => $course], $learner, ['privacy' => 'javascript:alert(1)']);
    $off = api('status', ['course_id' => $course], $learner, ['memdays' => '0']);

    return $r['json']['data']['memory'] === true && $r['json']['data']['memory_days'] === 30 && $r['json']['data']['privacy_url'] === 'https://example.com/privacy' && $bad['json']['data']['privacy_url'] === '' && $off['json']['data']['memory'] === false ? true : json_encode([$r['json']['data'], $bad['json']['data']['privacy_url'] ?? null]);
});
check($A, 'the conversation: a question and its answer are kept for the learner as written (their own chat), the title has personal details taken out, and history reads it back', function () use ($learner, $course) {
    Seed::exec('DELETE FROM knowledge_chat_messages'); Seed::exec('DELETE FROM knowledge_chat_conversations');
    $r = api('ask', ['course_id' => $course, 'question' => 'What do I do when the alarm sounds at the assembly point? Mail me at jo@example.com or ring 07700 900123'], $learner);
    $h = api('history', ['course_id' => $course], $learner);
    $rows = Seed::all('SELECT c.user_id, c.course_id, c.tenant_id, m.role, m.message AS content FROM knowledge_chat_messages m JOIN knowledge_chat_conversations c ON c.id = m.conversation_id ORDER BY m.id');
    $m = $h['json']['data']['messages'] ?? [];

    return $r['status'] === 200 && $h['status'] === 200 && $h['json']['data']['enabled'] === true && $h['json']['data']['days'] === 30 && count($m) === 2 && $m[0]['role'] === 'user' && $m[1]['role'] === 'assistant' && strpos($m[0]['text'], 'jo@example.com') !== false
        && strpos($h['json']['data']['conversations'][0]['title'], 'jo@example.com') === false && strpos($h['json']['data']['conversations'][0]['title'], '900123') === false && count($rows) === 2 && (int)$rows[0]['user_id'] === $learner && (int)$rows[0]['course_id'] === $course && $rows[0]['tenant_id'] === null ? true : json_encode([$r['status'], $h['json'], $rows]);
});
check($A, 'a follow-up goes to the model with the conversation so far, and the model is told what the earlier messages are for', function () use ($learner, $course) {
    @unlink(sys_get_temp_dir() . '/ca_upstream.log');
    $r = api('ask', ['course_id' => $course, 'question' => 'And who counts everyone there?'], $learner);
    $log = json_decode(trim((string)strtok((string)file_get_contents(sys_get_temp_dir() . '/ca_upstream.log'), "\n")), true);
    $h = api('history', ['course_id' => $course], $learner);

    return $r['status'] === 200 && $log['roles'] === 'system,user,assistant,user' && strpos($log['text'], 'alarm sounds at the assembly point') !== false && strpos($log['text'], 'jo@example.com') === false && strpos($log['text'], '900123') === false && strpos($log['system'], 'You are the course assistant') !== false && count($h['json']['data']['messages']) === 4 ? true : json_encode([$log, count($h['json']['data']['messages'] ?? [])]);
});
check($A, 'a practice quiz neither uses nor adds to the conversation; a refused request for test answers is not kept', function () use ($learner, $course, $count) {
    $before = $count('SELECT COUNT(*) FROM knowledge_chat_messages');
    @unlink(sys_get_temp_dir() . '/ca_upstream.log');
    api('ask', ['course_id' => $course, 'mode' => 'quiz'], $learner);
    $log = json_decode(trim((string)strtok((string)file_get_contents(sys_get_temp_dir() . '/ca_upstream.log'), "\n")), true);
    api('ask', ['course_id' => $course, 'question' => 'What is the answer to question 4 of the final test?'], $learner);

    return $log['roles'] === 'system,user' && $count('SELECT COUNT(*) FROM knowledge_chat_messages') === $before ? true : json_encode([$log, $before]);
});
check($A, 'the conversation is the learner\'s own: another learner (in the course or not) sees none of it, and cannot clear it', function () use ($learner, $outsider, $course, $W, $count) {
    $other = $W['l5'];
    enrol($other, $course, null);
    $a = api('history', ['course_id' => $course], $other);
    $b = api('history', ['course_id' => $course], $outsider);
    $c = api('clear', ['course_id' => $course], $other);
    $d = api('clear', ['course_id' => $course], $outsider);

    return $a['json']['data']['messages'] === [] && $b['status'] === 403 && strpos($b['body'], 'alarm') === false && $c['json']['data']['deleted'] === 0 && $d['status'] === 403 && $count('SELECT COUNT(*) FROM knowledge_chat_messages WHERE conversation_id IN (SELECT id FROM knowledge_chat_conversations WHERE user_id = ' . $learner . ')') === 4 ? true : json_encode([$a['json'], $b['status'], $c['json'], $d['status']]);
});
check($A, 'clear needs a POST, deletes the learner\'s conversation in that course only, and the next question stands alone', function () use ($learner, $course, $other, $W, $count) {
    $get = api('clear', ['course_id' => $course], $learner, ['asget' => '1']);
    $keptByGet = $count('SELECT COUNT(*) FROM knowledge_chat_messages WHERE conversation_id IN (SELECT id FROM knowledge_chat_conversations WHERE user_id = ' . $learner . ')');
    Seed::insert('knowledge_chat_conversations', ['user_id' => $learner, 'course_id' => $other, 'tenant_id' => null, 'title' => 'Another course', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
    Seed::insert('knowledge_chat_messages', ['conversation_id' => (int)array_values(Seed::all('SELECT MAX(id) FROM knowledge_chat_conversations')[0])[0], 'role' => 'user', 'message' => 'Another course', 'status' => 'course', 'created_at' => date('Y-m-d H:i:s')]);
    $r = api('clear', ['course_id' => $course], $learner);
    @unlink(sys_get_temp_dir() . '/ca_upstream.log');
    api('ask', ['course_id' => $course, 'question' => 'What should I do with a small fire?'], $learner);
    $log = json_decode(trim((string)strtok((string)file_get_contents(sys_get_temp_dir() . '/ca_upstream.log'), "\n")), true);

    return $get['status'] === 405 && $get['json']['error']['code'] === 'METHOD_NOT_ALLOWED' && $keptByGet === 4 && $r['status'] === 200 && $r['json']['data']['deleted'] === 4 && $count('SELECT COUNT(*) FROM knowledge_chat_messages WHERE conversation_id IN (SELECT id FROM knowledge_chat_conversations WHERE course_id = ' . $other . ')') === 1 && $log['roles'] === 'system,user' ? true : json_encode([$get['status'], $keptByGet, $r['json'], $log]);
});
check($A, 'with the memory switched off (0 days) nothing is kept and every question stands alone, and what was kept is deleted', function () use ($learner, $course, $count) {
    api('clear', ['course_id' => $course], $learner);
    api('ask', ['course_id' => $course, 'question' => 'What do I do when the alarm sounds at the assembly point?'], $learner);
    $before = $count('SELECT COUNT(*) FROM knowledge_chat_messages WHERE conversation_id IN (SELECT id FROM knowledge_chat_conversations WHERE user_id = ' . $learner . ' AND course_id = ' . $course . ')');
    @unlink(sys_get_temp_dir() . '/ca_upstream.log');
    $last = null;
    for ($i = 0; $i < 8; $i++) { $last = api('ask', ['course_id' => $course, 'question' => 'What do I do when the alarm sounds at the assembly point? ' . $i], $learner, ['memdays' => '0']); }
    $h = api('history', ['course_id' => $course], $learner, ['memdays' => '0']);
    $lines = array_filter(explode("\n", (string)file_get_contents(sys_get_temp_dir() . '/ca_upstream.log')));
    $roles = array_unique(array_map(function ($l) { return json_decode($l, true)['roles']; }, $lines));

    return $before === 2 && $h['json']['data']['enabled'] === false && $h['json']['data']['messages'] === [] && $roles === ['system,user'] && $count('SELECT COUNT(*) FROM knowledge_chat_messages WHERE conversation_id IN (SELECT id FROM knowledge_chat_conversations WHERE user_id = ' . $learner . ' AND course_id = ' . $course . ')') <= 2 ? true : json_encode([$before, $h['json'], $roles, $last['json']]);
});
check($A, 'a conversation is kept only for the days set (older messages are not used or shown), and for one learner in one course no more than 40 messages are kept', function () use ($learner, $course, $count) {
    Seed::exec('DELETE FROM knowledge_chat_messages'); Seed::exec('DELETE FROM knowledge_chat_conversations');
    Seed::insert('knowledge_chat_conversations', ['user_id' => $learner, 'course_id' => $course, 'tenant_id' => null, 'title' => 'A month old question', 'created_at' => date('Y-m-d H:i:s', time() - 40 * 86400), 'updated_at' => date('Y-m-d H:i:s', time() - 40 * 86400)]);
    $old = (int)array_values(Seed::all('SELECT MAX(id) FROM knowledge_chat_conversations')[0])[0];
    Seed::insert('knowledge_chat_messages', ['conversation_id' => $old, 'role' => 'user', 'message' => 'A month old question', 'status' => 'course', 'created_at' => date('Y-m-d H:i:s', time() - 40 * 86400)]);
    Seed::insert('knowledge_chat_messages', ['conversation_id' => $old, 'role' => 'assistant', 'message' => 'A month old answer', 'status' => 'course', 'created_at' => date('Y-m-d H:i:s', time() - 40 * 86400)]);
    $h = api('history', ['course_id' => $course], $learner);
    for ($i = 0; $i < 24; $i++) { api('ask', ['course_id' => $course, 'question' => 'What do I do when the alarm sounds at the assembly point? ' . $i], $learner); }
    $stored = $count('SELECT COUNT(*) FROM knowledge_chat_messages WHERE conversation_id IN (SELECT id FROM knowledge_chat_conversations WHERE user_id = ' . $learner . ' AND course_id = ' . $course . ')');
    $h2 = api('history', ['course_id' => $course], $learner);

    return $h['json']['data']['messages'] === [] && $stored <= 42 && $stored >= 40 && count($h2['json']['data']['messages']) === 40 && strpos($h2['body'], 'A month old') === false ? true : json_encode([$h['json'], $stored, count($h2['json']['data']['messages'] ?? [])]);
});
check($A, 'memory is kept apart per tenant: a tenant\'s rows are not read by the platform site', function () use ($learner, $course) {
    Seed::exec('DELETE FROM knowledge_chat_messages'); Seed::exec('DELETE FROM knowledge_chat_conversations');
    Seed::insert('knowledge_chat_conversations', ['user_id' => $learner, 'course_id' => $course, 'tenant_id' => 1, 'title' => 'A tenant message', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
    Seed::insert('knowledge_chat_messages', ['conversation_id' => (int)array_values(Seed::all('SELECT MAX(id) FROM knowledge_chat_conversations')[0])[0], 'role' => 'user', 'message' => 'A tenant message', 'status' => 'course', 'created_at' => date('Y-m-d H:i:s')]);
    $h = api('history', ['course_id' => $course], $learner);

    return $h['json']['data']['messages'] === [] ? true : json_encode($h['json']);
});
check($A, 'the error codes the app is promised are all still messages the service really throws', function () {
    $service = (string)file_get_contents(_plugins_ . '/KnowledgeAssistant/src/Course/Service/CourseAssistantService.php');
    $source = (string)file_get_contents(_base_ . '/api/lib/api.course-assistant.php');
    preg_match_all("/^\s+'([^']+)' => \[\d{3}, '[A-Z_]+'\],$/m", $source, $m);
    if (count($m[1]) < 6) { return 'found ' . count($m[1]) . ' mapped messages'; }
    foreach ($m[1] as $message) { if (strpos($service, "'" . $message . "'") === false) { return "the service no longer says: $message"; } }
    if (strpos($service, "'You have reached the limit of '") === false || strpos($source, "'You have reached the limit of '") === false) { return 'the hour and day limit messages are not in both'; }

    return true;
});
foreach ($servers as $s) { proc_terminate($s); }
finish(__DIR__ . '/out/ca_api_' . getDatabaseDriver() . '.json');
