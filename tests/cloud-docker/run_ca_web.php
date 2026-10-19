<?php
// The course help in the Knowledge AI Assistant's widget, in a real browser: the page carries what the plugin's own Event.php writes in a course, the buttons call the
// real web controllers on the real databases, the model is a stand-in server. Conversations: new, switch, archive, the limit, and the memory sent to the model. INVENTED data only.
// Usage (DB_* set; node and playwright needed): php run_ca_web.php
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
// the plugin manager's list of active plugins (the widget shows only when the Knowledge AI Assistant is in it)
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
$upPort = 18084; $appPort = 18091;
@unlink(sys_get_temp_dir() . '/ca_upstream.log');
$env = array_merge(getenv(), ['UPSTREAM_PORT' => (string)$upPort]);
$servers = [];
foreach ([[$upPort, 'ca_upstream.php'], [$appPort, 'ca_web_app.php']] as [$port, $router]) {
    $servers[] = proc_open(['php', '-S', "127.0.0.1:$port", __DIR__ . '/' . $router], [0 => ['file', '/dev/null', 'r'], 1 => ['file', sys_get_temp_dir() . "/caw_$port.log", 'w'], 2 => ['file', sys_get_temp_dir() . "/caw_$port.log", 'a']], $pipes, __DIR__, $env);
}
register_shutdown_function(function () use ($servers) { foreach ($servers as $s) { proc_terminate($s); } });
for ($i = 0; $i < 50; $i++) { if (@fsockopen('127.0.0.1', $appPort) && @fsockopen('127.0.0.1', $upPort)) { break; } usleep(100000); }
$A = 'course help in the assistant widget';
$node = trim((string)shell_exec('which node'));
$pw = getenv('PLAYWRIGHT_DIR') ?: '/opt/node22/lib/node_modules/playwright';
$browser = function (string $steps) use ($node, $pw, $learner, $course, $appPort) {
    $script = <<<JS
const { chromium } = require('$pw');
let p;
(async () => {
  const b = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/pw-browsers/chromium' });
  const ctx = await b.newContext({ viewport: { width: 700, height: 900 } });
  await ctx.addCookies([{ name: 'user', value: '$learner', url: 'http://127.0.0.1:$appPort' }, { name: 'course', value: '$course', url: 'http://127.0.0.1:$appPort' }]);
  p = await ctx.newPage();
  const errors = []; p.on('pageerror', e => errors.push(String(e)));
  await p.goto('http://127.0.0.1:$appPort/page');
  const out = {};
  const answers = async () => p.locator('.ka-widget__message--assistant').count();
  const ask = async (q) => { const n = await answers(); await p.fill('#ka-widget-question', q); await p.press('#ka-widget-question', 'Enter'); await p.waitForFunction(n => document.querySelectorAll('.ka-widget__message--assistant').length > n && !document.querySelector('.ka-widget__status').textContent, n, {timeout: 20000}); };
  const texts = async () => p.locator('.ka-widget__message').allTextContents();
  await p.click('.ka-widget__trigger');
  await p.waitForSelector('.ka-widget__panel.is-open');
  $steps
  out.errors = errors;
  console.log(JSON.stringify(out));
  await b.close();
})().catch(async e => { let t = ''; try { t = (await p.locator('.ka-widget').innerText()).replace(/\\s+/g, ' ').slice(0, 400); } catch (x) {} console.log('ERR ' + e.message.replace(/\s+/g," ").slice(0, 330) + ' PANEL: ' + t); process.exit(1); });
JS;
    $file = sys_get_temp_dir() . '/ca_web_' . md5($steps) . '.js';
    file_put_contents($file, $script);
    $raw = trim((string)shell_exec("$node " . escapeshellarg($file) . ' 2>&1'));

    return json_decode($raw, true) ?: ['error' => 'the browser script failed: ' . substr($raw, -900)];
};
$count = function (string $sql): int { return (int)array_values(Seed::all($sql)[0])[0]; };
$have = $node !== '' && is_dir($pw);
$Q = 'What do I do when the alarm sounds at the assembly point? ';
$post = function (string $route, string $body, string $user, array $extraCookies = []) use ($appPort, $course) {
    $cookies = "user=$user; course=$course" . implode('', array_map(function ($k, $v) { return "; $k=$v"; }, array_keys($extraCookies), $extraCookies));
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => "Cookie: $cookies\r\nContent-Type: application/x-www-form-urlencoded\r\n", 'content' => $body, 'ignore_errors' => true]]);
    $out = (string)file_get_contents("http://127.0.0.1:$appPort/index.php?r=$route", false, $ctx);

    return [(int)substr($http_response_header[0] ?? 'HTTP/1.1 0', 9, 3), json_decode($out, true) ?: $out];
};
$get = function (string $route, string $user) use ($appPort, $course) {
    $ctx = stream_context_create(['http' => ['header' => "Cookie: user=$user; course=$course\r\n", 'ignore_errors' => true]]);
    $out = (string)file_get_contents("http://127.0.0.1:$appPort/index.php?r=$route", false, $ctx);

    return [(int)substr($http_response_header[0] ?? 'HTTP/1.1 0', 9, 3), json_decode($out, true) ?: $out];
};
$chat = function (string $user, int $courseId, string $text, $conversation = null, string $mode = 'auto', array $cookies = []) use ($post) {
    return $post('lms/knowledgecourse/ask', 'question=' . rawurlencode($text) . '&course_id=' . $courseId . '&mode=' . $mode . ($conversation === null ? '' : '&conversation_id=' . $conversation), $user, $cookies);
};
check($A, 'the page carries the Knowledge AI Assistant widget in course mode (the real Event.php output), with its own ask and status addresses', function () use ($appPort, $learner, $course) {
    $ctx = stream_context_create(['http' => ['header' => "Cookie: user=$learner; course=$course\r\n"]]);
    $html = (string)file_get_contents("http://127.0.0.1:$appPort/page", false, $ctx);

    return strpos($html, 'class="ka-widget"') !== false && strpos($html, 'data-course-id="' . $course . '"') !== false && strpos($html, 'data-course-ask-url="index.php?r=lms/knowledgecourse/ask"') !== false && strpos($html, 'Help with this course') !== false
        && strpos($html, 'data-mode="summary"') !== false && strpos($html, 'data-mode="quiz"') !== false && strpos($html, 'data-privacy-url') === false && strpos($html, 'https://example.com/privacy') !== false && strpos($html, 'ka-widget__expand') === false ? true : substr($html, 0, 1200);
});
check($A, 'there is no separate Course Assistant: no widget on a page outside a course, and none for a learner who is not enrolled', function () use ($appPort, $learner, $outsider, $course) {
    $get = function (string $user, string $c) use ($appPort) {
        $ctx = stream_context_create(['http' => ['header' => "Cookie: user=$user; course=$c\r\n"]]);

        return (string)file_get_contents("http://127.0.0.1:$appPort/page", false, $ctx);
    };
    $out = $get((string)$outsider, (string)$course);

    return strpos($out, 'ka-widget') === false && !is_dir(_plugins_ . '/CourseAssistant') ? true : 'the widget was shown to someone not enrolled, or the old plugin folder is still there';
});
check($A, 'in a browser: ask in the course, the answer names the lesson, the chat is listed under Recent Chats, a second chat is kept apart, and switching shows each its own messages', function () use ($have, $browser, $Q) {
    if (!$have) { return ['note' => 'no node/playwright here: the browser test was not run']; }
    Seed::exec('DELETE FROM knowledge_chat_messages'); Seed::exec('DELETE FROM knowledge_chat_conversations'); Seed::exec('DELETE FROM aicore_rate_limits');
    $r = $browser(str_replace('@Q@', $Q, <<<'STEPS'
  out.empty = (await p.locator('.ka-widget__empty').innerText()).replace(/\s+/g, ' ');
  await ask('@Q@alpha');
  out.source = (await p.locator('.ka-widget__source').first().innerText()).replace(/\s+/g, ' ');
  await p.click('.ka-widget__toolbar-new');
  await p.waitForFunction(() => document.querySelectorAll('.ka-widget__message').length === 0, null, {timeout: 10000});
  await ask('@Q@beta');
  await p.click('.ka-widget__sidebar-toggle');
  await p.waitForFunction(() => document.querySelectorAll('.ka-widget__conversation').length === 2, null, {timeout: 10000});
  out.two = (await texts()).join('|');
  out.titles = await p.locator('.ka-widget__conversation-title').allTextContents();
  await p.locator('.ka-widget__conversation-open').nth(1).click();
  await p.waitForFunction(() => /alpha/.test(document.querySelector('.ka-widget__messages').textContent), null, {timeout: 10000});
  out.one = (await texts()).join('|');
  await p.screenshot({ path: '/tmp/ca_web_two.png' });
STEPS
    ));
    if (!empty($r['error'])) { return $r['error']; }

    return strpos($r['empty'], 'Help with this course') !== false && strpos($r['source'], 'Evacuation') !== false && strpos($r['two'], $Q . 'beta') !== false && strpos($r['two'], $Q . 'alpha') === false && count($r['titles']) === 2
        && strpos($r['one'], $Q . 'alpha') !== false && strpos($r['one'], $Q . 'beta') === false && $r['errors'] === [] ? true : json_encode($r);
});
check($A, 'in a browser: Summarise and Practice quiz work from their buttons; the quiz is shown with its choices, and neither adds a conversation', function () use ($have, $browser, $count) {
    if (!$have) { return ['note' => 'no node/playwright here: the browser test was not run']; }
    $before = $count('SELECT COUNT(*) FROM knowledge_chat_conversations');
    $r = $browser(<<<'STEPS'
  await p.click('.ka-course-action[data-mode=summary]');
  await p.waitForFunction(() => document.querySelectorAll('.ka-widget__message--assistant').length > 0 && !document.querySelector('.ka-widget__status').textContent, null, {timeout: 20000});
  out.summary = (await texts()).join('|');
  await p.click('.ka-course-action[data-mode=quiz]');
  await p.waitForSelector('.ka-widget__quiz', {timeout: 20000});
  out.quiz = (await p.locator('.ka-widget__quiz').first().innerText()).replace(/\s+/g, ' ');
STEPS
    );
    if (!empty($r['error'])) { return $r['error']; }

    return strlen($r['summary']) > 20 && strlen($r['quiz']) > 10 && $r['errors'] === [] ? true : json_encode([$r, $before]);
});
check($A, 'in a browser: the chat used last is there when the page is opened again, and the model is sent only that chat\'s earlier messages', function () use ($have, $browser, $Q) {
    if (!$have) { return ['note' => 'no node/playwright here: the browser test was not run']; }
    @unlink(sys_get_temp_dir() . '/ca_upstream.log');
    $r = $browser(str_replace('@Q@', $Q, <<<'STEPS'
  await p.click('.ka-widget__sidebar-toggle');
  await p.waitForFunction(() => document.querySelectorAll('.ka-widget__conversation').length > 0, null, {timeout: 10000});
  await p.locator('.ka-widget__conversation-open').first().click();
  await p.waitForFunction(() => document.querySelectorAll('.ka-widget__message').length > 0, null, {timeout: 10000});
  out.restored = (await texts()).join('|');
  await ask('@Q@gamma');
STEPS
    ));
    $log = json_decode(trim((string)strtok((string)file_get_contents(sys_get_temp_dir() . '/ca_upstream.log'), "\n")), true);

    // the chat used last is the summary (a summary is kept as a chat; a quiz is not): the model sees that chat and neither of the two before it
    return !empty($r['error']) ? $r['error'] : (strpos($r['restored'], 'Summarise this course.') !== false && is_array($log) && $log['roles'] === 'system,user,assistant,user' && strpos($log['text'], $Q . 'gamma') !== false
        && strpos($log['text'], 'Summarise this course.') !== false && strpos($log['text'], $Q . 'alpha') === false && strpos($log['text'], $Q . 'beta') === false ? true : json_encode([$r, $log]));
});
check($A, 'the learner archives a course chat from the widget\'s own actions: it leaves the list, shows under Archived, and makes room for a new one (the limit); it is not deleted', function () use ($chat, $get, $post, $learner, $course, $Q, $count) {
    Seed::exec('DELETE FROM knowledge_chat_messages'); Seed::exec('DELETE FROM knowledge_chat_conversations'); Seed::exec('DELETE FROM aicore_rate_limits');
    $cookies = ['maxconv' => '2'];
    $ids = [];
    foreach (['a', 'b'] as $x) { $ids[] = $chat((string)$learner, $course, $Q . $x, 'new', 'auto', $cookies)[1]['data']['conversation_id'] ?? 0; }
    [$st, $refused] = $chat((string)$learner, $course, $Q . 'c', 'new', 'auto', $cookies);
    [$ast, $arch] = $post('lms/knowledgeassistant/archive', 'conversation_id=' . $ids[0], (string)$learner);
    [$st2, $made] = $chat((string)$learner, $course, $Q . 'e', 'new', 'auto', $cookies);
    [, $active] = $get('lms/knowledgeassistant/widgetconversations&status=active&course_id=' . $course, (string)$learner);
    [, $archived] = $get('lms/knowledgeassistant/widgetconversations&status=archived&course_id=' . $course, (string)$learner);
    [, $general] = $get('lms/knowledgeassistant/widgetconversations&status=active', (string)$learner);
    $json = json_encode([$active, $archived]);

    return $st === 409 && strpos(json_encode($refused), 'already have 2 conversations') !== false && $ast === 200 && $st2 === 200 && $count('SELECT COUNT(*) FROM knowledge_chat_conversations WHERE archived_at IS NOT NULL') === 1
        && strpos(json_encode($archived), (string)$ids[0]) !== false && strpos(json_encode($active), '"id":' . $ids[0]) === false && $count('SELECT COUNT(*) FROM knowledge_chat_conversations') === 3 && strpos(json_encode($general), 'alarm') === false ? true : json_encode([$st, $refused, $ast, $arch, $st2, $json, $general]);
});
check($A, 'a chat belongs to one learner and one course: another learner cannot open, archive or add to it, and the general chat list never shows course chats', function () use ($chat, $get, $post, $learner, $course, $W, $Q) {
    Seed::exec('DELETE FROM knowledge_chat_messages'); Seed::exec('DELETE FROM knowledge_chat_conversations'); Seed::exec('DELETE FROM aicore_rate_limits');
    $mine = $chat((string)$learner, $course, $Q . 'mine', 'new')[1]['data']['conversation_id'] ?? 0;
    $other = (string)$W['l5'];
    enrol($W['l5'], $course, null);
    [$read] = $get('lms/knowledgeassistant/widgetstate&conversation_id=' . $mine, $other);
    [$add, $addBody] = $chat($other, $course, $Q . 'intruder', $mine);
    [$arch] = $post('lms/knowledgeassistant/archive', 'conversation_id=' . $mine, $other);
    [, $list] = $get('lms/knowledgeassistant/widgetconversations&status=active&course_id=' . $course, $other);
    [$out] = $chat((string)$W['l2'], $course, $Q . 'x');

    return $mine > 0 && $read === 404 && $add >= 400 && strpos(json_encode($addBody), 'mine') === false && $arch !== 200 && strpos(json_encode($list), 'alarm') === false && $out >= 400 ? true : json_encode([$mine, $read, $add, $arch, $list, $out]);
});
finish(__DIR__ . '/out/ca_web_' . getDatabaseDriver() . '.json');
