<?php
// Course Creator: a lesson written with streaming, over real HTTP: a real web server runs the real controller (streamlesson), which calls the real
// service and provider, which streams from a stand-in model server. Then the real edit page and its script are driven in a browser.
// Usage (DB_* set): php stream_cc_smoke.php
require __DIR__ . '/harness.php';

wipe();
foreach (['aicore_usage', 'aicore_rate_limits', 'coursecreator_drafts'] as $t) { Seed::exec("DELETE FROM $t"); }
$W = world('m', null);
$user = $W['R'];
$repo = new Plugin\CourseCreator\Draft\DraftRepository();
$OLD = 'The old text of the lesson, written by the author a while ago and long enough to count as a lesson of its own.';
$mk = function () use ($repo, $user, $OLD): int {
    return $repo->save(0, 'course', $user, ['title' => 'Safe handling', 'description' => str_repeat('A long enough description. ', 3), 'objectives' => ['a', 'b', 'c'], 'brief' => 'x', 'audience' => '', 'level' => 'beginner', 'material' => '',
        'modules' => [['title' => 'Lifting', 'lessons' => [['title' => 'Lift well', 'summary' => 'How to lift', 'body' => $OLD], ['title' => 'Carry well', 'summary' => '', 'body' => '']]]]], ['pasted' => false]);
};
$lesson = function (int $id) use ($repo): array { return $repo->find($id)['content']['modules'][0]['lessons'][0]; };

$upPort = 18081;
$appPort = 18084;
$dir = __DIR__;
@unlink(sys_get_temp_dir() . '/stream_upstream.log');
$env = array_merge(getenv(), ['TEST_USER' => (string)$user, 'UPSTREAM_PORT' => (string)$upPort]);
$servers = [];
foreach ([[$upPort, 'stream_upstream.php'], [$appPort, 'stream_cc_app.php']] as [$port, $router]) {
    $servers[] = proc_open(['php', '-S', "127.0.0.1:$port", "$dir/$router"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', sys_get_temp_dir() . "/stream_$port.log", 'w'], 2 => ['file', sys_get_temp_dir() . "/stream_$port.log", 'a']], $pipes, $dir, $env);
}
register_shutdown_function(function () use ($servers) { foreach ($servers as $s) { proc_terminate($s); } });
for ($i = 0; $i < 50; $i++) { if (@fsockopen('127.0.0.1', $appPort) && @fsockopen('127.0.0.1', $upPort)) { break; } usleep(100000); }

/** POSTs the form like the browser does and records when each piece of the reply arrives */
function ask(string $query, array $post, ?callable $stopWhen = null, string $cookie = ''): array
{
    $pieces = [];
    $headers = [];
    $start = microtime(true);
    $ch = curl_init('http://127.0.0.1:18084/?' . $query);
    curl_setopt_array($ch, [CURLOPT_COOKIE => $cookie, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post), CURLOPT_TIMEOUT => 30, CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$headers) { $headers[] = trim($h); return strlen($h); },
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
        $parser = new Plugin\KnowledgeAssistant\Core\Ai\SseParser();
        foreach (array_merge($parser->feed($body), $parser->finish()) as $e) { $e['at'] = null; $events[] = $e; }
        // the time of each event = the arrival of the piece that completed it (approximate, enough to show it is incremental)
        $seen = '';
        $p2 = new Plugin\KnowledgeAssistant\Core\Ai\SseParser();
        $k = 0;
        foreach ($pieces as $piece) { foreach ($p2->feed($piece['data']) as $_) { $events[$k++]['at'] = $piece['t']; } }
    }

    return ['status' => $status, 'type' => $type, 'body' => $body, 'events' => $events, 'time' => microtime(true) - $start, 'pieces' => $pieces];
}
$form = function (int $id, string $title = 'Safe handling') { return ['token' => 'tok', 'id' => $id, 'write' => '0-0', 'stream' => '1', 'title' => $title, 'description' => str_repeat('A long enough description. ', 3), 'objectives' => "a\nb\nc",
    'modules' => [['title' => 'Lifting', 'lessons' => [['title' => 'Lift well', 'summary' => 'How to lift', 'body' => 'The old text of the lesson, written by the author a while ago and long enough to count as a lesson of its own.'], ['title' => 'Carry well', 'summary' => '', 'body' => '']]]]]; };
$deltaText = function (array $events) { $t = ''; foreach ($events as $e) { if ($e['event'] === 'delta') { $t .= json_decode($e['data'], true)['text']; } } return $t; };
$last = function (array $events, string $name) { $found = null; foreach ($events as $e) { if ($e['event'] === $name) { $found = json_decode($e['data'], true); } } return $found; };
$A = 'course creator streaming over real http';

check($A, 'the lesson arrives piece by piece, then the finished lesson; the edits on the page were saved first', function () use ($mk, $lesson, $repo, $form, $deltaText, $last) {
    $id = $mk();
    $r = ask('model=slow', $form($id, 'Edited title'));
    $deltas = array_values(array_filter($r['events'], function ($e) { return $e['event'] === 'delta'; }));
    $done = $last($r['events'], 'done');
    if ($r['status'] !== 200 || strpos($r['type'], 'text/event-stream') === false) { return 'status ' . $r['status'] . ' type ' . $r['type'] . ' body ' . substr($r['body'], 0, 300); }
    if (count($deltas) < 5) { return 'only ' . count($deltas) . ' pieces'; }
    $gap = $deltas[count($deltas) - 1]['at'] - $deltas[0]['at'];
    if ($gap < 1.0) { return sprintf('the pieces did not arrive over time (%.2fs): buffered', $gap); }
    if (!$done || empty($done['success']) || !empty($done['stopped'])) { return 'no done: ' . substr($r['body'], -300); }
    $saved = $lesson($id)['body'];

    return $saved === $done['body'] && trim($deltaText($r['events'])) === trim($saved) && $repo->find($id)['content']['title'] === 'Edited title' && strpos($saved, 'word40') !== false ? true : json_encode([$saved, $done['body'], $repo->find($id)['content']['title']]);
});
check($A, 'the reader going away: generation stops, the old lesson text is kept (what was half written is not saved), the page edits were saved', function () use ($mk, $lesson, $repo, $form, $OLD) {
    $id = $mk();
    @unlink(sys_get_temp_dir() . '/stream_upstream.log');
    ask('model=slow', $form($id, 'Title before leaving'), function (array $pieces) { return count($pieces) >= 4; });
    sleep(3);
    $log = (string)@file_get_contents(sys_get_temp_dir() . '/stream_upstream.log');

    return $lesson($id)['body'] === $OLD && $repo->find($id)['content']['title'] === 'Title before leaving' && preg_match('/slow aborted after (\d+)/', $log, $mm) && (int)$mm[1] < 35 ? true : json_encode([$lesson($id)['body'], $log]);
});
check($A, 'the model failing mid-lesson: an error event, the old text is kept', function () use ($mk, $lesson, $form, $last, $OLD) {
    $id = $mk();
    $r = ask('model=breaks', $form($id));
    $err = $last($r['events'], 'error');

    return $err && $err['success'] === false && $lesson($id)['body'] === $OLD ? true : substr($r['body'], 0, 400);
});
check($A, 'with streaming switched off the same request gets the whole lesson as JSON', function () use ($mk, $lesson, $form) {
    $id = $mk();
    $r = ask('model=slow&streaming=off', $form($id));
    $j = json_decode($r['body'], true);

    return $r['status'] === 200 && strpos($r['type'], 'application/json') !== false && !empty($j['success']) && $j['body'] === $lesson($id)['body'] && $j['body'] !== '' ? true : $r['status'] . ' ' . $r['type'] . ' ' . substr($r['body'], 0, 200);
});
check($A, 'a wrong token is refused (400) and nothing is written', function () use ($mk, $lesson, $form, $OLD) {
    $id = $mk();
    $f = $form($id); $f['token'] = 'wrong';
    $r = ask('model=fast', $f);

    return $r['status'] === 400 && $lesson($id)['body'] === $OLD ? true : $r['status'] . ' ' . substr($r['body'], 0, 100);
});
check($A, 'an administrator without the permission to add courses is refused (403) and nothing is written', function () use ($mk, $lesson, $form, $OLD) {
    $id = $mk();
    $r = ask('model=fast', $form($id), null, 'perm=no');

    return $r['status'] === 403 && $lesson($id)['body'] === $OLD ? true : $r['status'] . ' ' . substr($r['body'], 0, 100);
});
check($A, 'a lesson that is not in the draft is an ordinary 422 error, not a stream', function () use ($mk, $form) {
    $id = $mk();
    $f = $form($id); $f['write'] = '9-9';
    $r = ask('model=fast', $f);
    $j = json_decode($r['body'], true);

    return $r['status'] === 422 && strpos($r['type'], 'application/json') !== false && $j['success'] === false ? true : $r['status'] . ' ' . $r['type'] . ' ' . substr($r['body'], 0, 200);
});
check($A, 'the usage of a streamed lesson is counted once, for this site', function () use ($mk, $form) {
    Seed::exec('DELETE FROM aicore_usage');
    $id = $mk();
    ask('model=fast', $form($id));
    $rows = Seed::all('SELECT plugin, tokens FROM aicore_usage');
    $tokens = array_sum(array_column($rows, 'tokens'));

    return count($rows) >= 1 && $tokens > 0 && $tokens < 200 ? true : json_encode($rows);
});

// ---- the real edit page and its script, in a browser
$node = trim((string)shell_exec('which node'));
$pw = getenv('PLAYWRIGHT_DIR') ?: '/opt/node22/lib/node_modules/playwright';
check($A, 'in a browser: the real page shows the lesson as it is written, Stop keeps the draft, and the finished lesson replaces the box', function () use ($mk, $lesson, $OLD, $pw, $node) {
    if ($node === '' || !is_dir($pw)) { return ['note' => 'no node/playwright here: the browser test was not run']; }
    $id = $mk();
    $script = <<<JS
const { chromium } = require('$pw');
(async () => {
  const b = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/pw-browsers/chromium' });
  const p = await b.newPage();
  const errors = []; p.on('pageerror', e => errors.push(String(e)));
  await p.context().addCookies([{ name: 'model', value: 'slow', url: 'http://127.0.0.1:18084' }]);
  await p.goto('http://127.0.0.1:18084/course?id=$id');
  const box = p.locator('textarea[name="modules[0][lessons][0][body]"]');
  const btn = p.locator('button[name="write"][value="0-0"]');
  const out = {};
  out.before = await box.inputValue();
  await btn.click();
  await p.waitForTimeout(900);  out.mid1 = await box.inputValue(); out.label = await btn.textContent();
  await p.waitForTimeout(900);  out.mid2 = await box.inputValue();
  out.growing = out.mid2.length > out.mid1.length && out.mid1.length > 0 && out.mid1 !== out.before;
  out.reloaded = (await p.evaluate(() => performance.getEntriesByType('navigation').length)) === 1 && p.url().indexOf('savecourse') === -1;
  await btn.click(); // Stop
  await p.waitForTimeout(500);
  out.status = await p.locator('.cc-stream-status').textContent();
  out.labelAfterStop = await btn.textContent();
  out.stoppedKeeps = (await box.inputValue()).length > 0;
  out.errors = errors;
  console.log(JSON.stringify(out));
  await b.close();
})().catch(e => { console.log('ERR ' + e.message); process.exit(1); });
JS;
    $file = sys_get_temp_dir() . '/cc_browser.js';
    file_put_contents($file, $script);
    $o = trim((string)shell_exec("$node " . escapeshellarg($file) . ' 2>&1'));
    $j = json_decode($o, true);
    if (!$j) { return substr($o, 0, 400); }
    $dbOld = $lesson($id)['body'] === $OLD;

    return $j['growing'] && $j['label'] === 'Stop' && strpos($j['status'], 'Stopped') === 0 && $j['labelAfterStop'] !== 'Stop' && $j['stoppedKeeps'] && $dbOld && !$j['errors'] ? true : json_encode($j + ['dbOld' => $dbOld]);
});
check($A, 'in a browser: left to finish, the lesson is saved and the box shows the saved text, with the button back to "write again"', function () use ($mk, $lesson, $pw, $node) {
    if ($node === '' || !is_dir($pw)) { return ['note' => 'no node/playwright here: the browser test was not run']; }
    $id = $mk();
    $script = <<<JS
const { chromium } = require('$pw');
(async () => {
  const b = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/pw-browsers/chromium' });
  const p = await b.newPage();
  await p.context().addCookies([{ name: 'model', value: 'slow', url: 'http://127.0.0.1:18084' }]);
  await p.goto('http://127.0.0.1:18084/course?id=$id');
  const box = p.locator('textarea[name="modules[0][lessons][0][body]"]');
  const btn = p.locator('button[name="write"][value="0-0"]');
  await btn.click();
  await p.waitForFunction(() => /was written/.test(document.querySelector('.cc-stream-status').textContent), null, {timeout: 20000});
  console.log(JSON.stringify({box: await box.inputValue(), label: await btn.textContent(), type: await btn.getAttribute('type'), status: await p.locator('.cc-stream-status').textContent()}));
  await b.close();
})().catch(e => { console.log('ERR ' + e.message); process.exit(1); });
JS;
    $file = sys_get_temp_dir() . '/cc_browser2.js';
    file_put_contents($file, $script);
    $j = json_decode(trim((string)shell_exec("$node " . escapeshellarg($file) . ' 2>&1')), true);
    if (!$j) { return 'no result'; }
    $saved = $lesson($id)['body'];

    return $j['box'] === $saved && strpos($saved, 'word40') !== false && strpos($j['label'], 'again') !== false && $j['type'] === 'submit' ? true : json_encode([$j, $saved]);
});
foreach ($servers as $s) { proc_terminate($s); }
finish(__DIR__ . '/out/stream_cc_smoke_' . getDatabaseDriver() . '.json');
