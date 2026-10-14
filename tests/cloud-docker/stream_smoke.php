<?php
// The streaming path end to end with real HTTP: a real web server runs the real controller, which calls the real service and provider,
// which streams from a stand-in model server. Measures when each piece arrives, and what is left in the database.
// Usage (DB_* set): php stream_smoke.php
require __DIR__ . '/harness.php';

wipe();
foreach (['knowledge_chat_messages', 'knowledge_chat_conversations', 'knowledge_chat_chunks', 'knowledge_items', 'aicore_usage', 'knowledge_chat_rate_limits', 'knowledge_chat_events'] as $t) {
    Seed::exec("DELETE FROM $t");
}
$W = world('m', null);
$user = $W['R'];
$item = Seed::insert('knowledge_items', ['slug' => 'refund-' . mt_rand(), 'title' => 'Refund policy', 'type' => 'article', 'status' => 'published', 'is_featured' => 0]);
(new Plugin\KnowledgeAssistant\Repository\KnowledgeChatChunkRepository())->replaceItem($item, [['chunk_type' => 'body', 'title' => 'Refund policy', 'content' => 'The refund policy: you get your money back as a refund within 14 days of purchase.', 'sort_order' => 0],
    ['chunk_type' => 'faq', 'title' => 'How do I get a refund?', 'content' => 'Ask for a refund within 14 days and the money is returned.', 'sort_order' => 1]]);

$upPort = 18081;
$appPort = 18082;
$dir = __DIR__;
@unlink(sys_get_temp_dir() . '/stream_upstream.log');
$env = array_merge(getenv(), ['TEST_USER' => (string)$user, 'UPSTREAM_PORT' => (string)$upPort]);
$servers = [];
foreach ([[$upPort, 'stream_upstream.php'], [$appPort, 'stream_app.php']] as [$port, $router]) {
    $servers[] = proc_open(['php', '-S', "127.0.0.1:$port", "$dir/$router"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', sys_get_temp_dir() . "/stream_$port.log", 'w'], 2 => ['file', sys_get_temp_dir() . "/stream_$port.log", 'a']], $pipes, $dir, $env);
}
register_shutdown_function(function () use ($servers) { foreach ($servers as $s) { proc_terminate($s); } });
for ($i = 0; $i < 50; $i++) { if (@fsockopen('127.0.0.1', $appPort) && @fsockopen('127.0.0.1', $upPort)) { break; } usleep(100000); }

/** POSTs the form like the browser does and records when each piece of the reply arrives */
function ask(string $query, array $post, ?callable $stopWhen = null): array
{
    $pieces = [];
    $headers = [];
    $start = microtime(true);
    $ch = curl_init('http://127.0.0.1:18082/?' . $query);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post, CURLOPT_TIMEOUT => 30, CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$headers) { $headers[] = trim($h); return strlen($h); },
        CURLOPT_WRITEFUNCTION => function ($c, $data) use (&$pieces, $start, $stopWhen) {
            $pieces[] = ['t' => microtime(true) - $start, 'data' => $data];
            if ($stopWhen && $stopWhen($pieces)) { return 0; }

            return strlen($data);
        }]);
    curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $body = implode('', array_column($pieces, 'data'));
    $type = '';
    foreach ($headers as $h) { if (stripos($h, 'content-type:') === 0) { $type = strtolower(trim(substr($h, 13))); } }
    $events = [];
    if (strpos($type, 'text/event-stream') !== false) {
        $parser = new Plugin\AiCore\Ai\SseParser();
        foreach (array_merge($parser->feed($body), $parser->finish()) as $e) { $e['at'] = null; $events[] = $e; }
        // the time of each event = the arrival of the piece that completed it (approximate, enough to show it is incremental)
        $seen = '';
        $p2 = new Plugin\AiCore\Ai\SseParser();
        $k = 0;
        foreach ($pieces as $piece) { foreach ($p2->feed($piece['data']) as $_) { $events[$k++]['at'] = $piece['t']; } }
    }

    return ['status' => $status, 'type' => $type, 'body' => $body, 'events' => $events, 'time' => microtime(true) - $start, 'pieces' => $pieces];
}
$form = function (string $q) { return ['question' => $q, 'authentic_request' => 'x', 'stream' => '1']; };
$rows = function (string $sql) { return Seed::all($sql); };
$deltaText = function (array $events) { $t = ''; foreach ($events as $e) { if ($e['event'] === 'delta') { $t .= json_decode($e['data'], true)['text']; } } return $t; };
$last = function (array $events, string $name) { $found = null; foreach ($events as $e) { if ($e['event'] === $name) { $found = json_decode($e['data'], true); } } return $found; };

check('streaming over real http', 'the answer arrives piece by piece, then the finished answer', function () use ($form, $deltaText, $last, $rows, $user) {
    $r = ask('model=fast', $form('Tell me about the refund policy'));
    $deltas = array_values(array_filter($r['events'], function ($e) { return $e['event'] === 'delta'; }));
    $done = $last($r['events'], 'done');
    if ($r['status'] !== 200 || strpos($r['type'], 'text/event-stream') === false) { return 'status ' . $r['status'] . ' type ' . $r['type'] . ' body ' . substr($r['body'], 0, 300); }
    if (count($deltas) < 3) { return 'only ' . count($deltas) . ' pieces'; }
    $gap = $deltas[count($deltas) - 1]['at'] - $deltas[0]['at'];
    if ($gap < 0.4) { return sprintf('the pieces did not arrive over time (first to last: %.2fs); they were buffered', $gap); }
    if (!$done || empty($done['success'])) { return 'no done event: ' . substr($r['body'], -300); }
    $assistant = $rows("SELECT message, status FROM knowledge_chat_messages WHERE role = 'assistant'");
    $same = trim($deltaText($r['events'])) === trim($done['data']['answer']) && $done['data']['answer'] === $assistant[0]['message'];

    return $same && $assistant[0]['status'] === 'answered' && count($assistant) === 1 ? true : json_encode([$deltaText($r['events']), $done['data']['answer'], $assistant]);
});
check('streaming over real http', 'the ordinary request (no stream) still gets the whole answer as JSON', function () {
    $r = ask('model=fast', ['question' => 'Tell me about the refund policy', 'authentic_request' => 'x']);
    $j = json_decode($r['body'], true);

    return $r['status'] === 200 && strpos($r['type'], 'application/json') !== false && !empty($j['success']) && strlen($j['data']['answer']) > 10 ? true : $r['status'] . ' ' . $r['type'] . ' ' . substr($r['body'], 0, 200);
});
check('streaming over real http', 'with streaming switched off, a stream request gets the whole answer as JSON', function () use ($form) {
    $r = ask('model=fast&streaming=off', $form('Tell me about the refund policy'));
    $j = json_decode($r['body'], true);

    return $r['status'] === 200 && strpos($r['type'], 'application/json') !== false && !empty($j['success']) ? true : $r['status'] . ' ' . $r['type'] . ' ' . substr($r['body'], 0, 200);
});
check('streaming over real http', 'an invalid request is an ordinary error with its status code, not a stream', function () use ($form) {
    $r = ask('model=fast', $form('   '));
    $j = json_decode($r['body'], true);

    return $r['status'] === 422 && strpos($r['type'], 'application/json') !== false && $j['success'] === false ? true : $r['status'] . ' ' . $r['type'];
});
check('streaming over real http', 'a question that is not about the knowledge base is answered whole (no pieces), still as a stream with a done event', function () use ($form, $last) {
    $r = ask('model=fast', $form('hello'));
    $done = $last($r['events'], 'done');

    return $r['status'] === 200 && $done && !empty($done['success']) && $done['data']['answer'] !== '' ? true : substr($r['body'], 0, 300);
});
check('streaming over real http', 'the reader going away mid-answer: generation stops, what was written is kept as "stopped"', function () use ($form, $rows) {
    Seed::exec("DELETE FROM knowledge_chat_messages WHERE role = 'assistant'");
    @unlink(sys_get_temp_dir() . '/stream_upstream.log');
    $n = 0;
    ask('model=slow', $form('Tell me about the refund policy'), function (array $pieces) use (&$n) { return count($pieces) >= 4; });
    sleep(3);
    $m = $rows("SELECT message, status FROM knowledge_chat_messages WHERE role = 'assistant'");
    $log = @file_get_contents(sys_get_temp_dir() . '/stream_upstream.log');
    if (count($m) !== 1) { return 'assistant messages: ' . count($m); }
    $words = substr_count($m[0]['message'], 'word');

    return $m[0]['status'] === 'stopped' && $words >= 1 && $words < 30 && preg_match('/slow aborted after (\d+)/', (string)$log, $mm) && (int)$mm[1] < 35 ? true : json_encode([$m[0]['status'], $words, $log]);
});
check('streaming over real http', 'the model failing mid-answer: an error event, no half answer saved, the question is kept', function () use ($form, $rows, $last) {
    Seed::exec("DELETE FROM knowledge_chat_messages");
    $r = ask('model=breaks', $form('Tell me about the refund policy'));
    $err = $last($r['events'], 'error');
    $assistant = $rows("SELECT message FROM knowledge_chat_messages WHERE role = 'assistant'");
    $user = $rows("SELECT message FROM knowledge_chat_messages WHERE role = 'user'");

    return $err && $err['success'] === false && count($assistant) === 0 && count($user) === 1 && strpos(json_encode($err), 'overloaded') === false ? true : json_encode([$err, count($assistant), count($user), substr($r['body'], -200)]);
});
check('streaming over real http', 'tokens are counted once per answer', function () use ($rows) {
    $u = $rows("SELECT kind, COUNT(*) AS n FROM aicore_usage GROUP BY kind");

    return count($u) === 1 && $u[0]['kind'] === 'chat' && (int)$u[0]['n'] >= 3 ? true : json_encode($u);
});
check('streaming over real http', 'the browser reader (the real readAnswer from the page scripts) reads the real stream', function () use ($user) {
    $src = file_get_contents(_plugins_ . '/CourseAssistant/assets/courseassistant.js');
    foreach (['courseassistant.js' => _plugins_ . '/CourseAssistant/assets/courseassistant.js', 'knowledgeassistant.js' => _plugins_ . '/KnowledgeAssistant/assets/knowledgeassistant.js', 'knowledge-assistant-widget.js' => _plugins_ . '/KnowledgeAssistant/assets/knowledge-assistant-widget.js'] as $name => $file) {
        $js = file_get_contents($file);
        $start = strpos($js, 'async function readAnswer(response, onDelta) {');
        if ($start === false) { return "readAnswer not found in $name"; }
        $depth = 0;
        $end = $start;
        for ($i = strpos($js, '{', $start); $i < strlen($js); $i++) {
            if ($js[$i] === '{') { $depth++; } elseif ($js[$i] === '}' && --$depth === 0) { $end = $i + 1; break; }
        }
        $fn = substr($js, $start, $end - $start);
        $script = $fn . "\n(async () => { const fd = new FormData(); fd.append('question', 'Tell me about the refund policy'); fd.append('authentic_request', 'x'); fd.append('stream', '1');\n"
            . "const response = await fetch('http://127.0.0.1:18082/?model=fast', {method: 'POST', body: fd}); const parts = []; const json = await readAnswer(response, t => parts.push(t));\n"
            . "const plain = await readAnswer(await fetch('http://127.0.0.1:18082/?model=fast&streaming=off', {method: 'POST', body: fd}), t => parts.push('UNEXPECTED'));\n"
            . "console.log(JSON.stringify({pieces: parts.length, joined: parts.join(''), answer: json.data.answer, plain: plain.success}));})().catch(e => { console.log('ERR ' + e.message); });";
        $file2 = sys_get_temp_dir() . '/reader_' . $name;
        file_put_contents($file2, $script);
        $out = trim((string)shell_exec('node ' . escapeshellarg($file2) . ' 2>&1'));
        $j = json_decode($out, true);
        if (!$j || $j['pieces'] < 3 || trim($j['joined']) !== trim($j['answer']) || $j['plain'] !== true) { return "$name: " . substr($out, 0, 300); }
    }

    return true;
});
foreach ($servers as $s) { proc_terminate($s); }
finish(__DIR__ . '/out/stream_smoke_' . getDatabaseDriver() . '.json');
