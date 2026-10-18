<?php
// The Course Assistant panel in a real browser: the page carries what the plugin's own Event.php writes, the buttons call the real web controller on the real
// databases, the model is a stand-in server. Conversations: new, switch, delete, the limit, and the memory sent to the model. INVENTED data only.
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
// the plugin manager's list of active plugins (the API answers 404 unless the Course Assistant and AiCore are in it)
$plugins = function (bool $courseAssistant) {
    Seed::exec("DELETE FROM core_plugin WHERE name IN ('AiCore', 'CourseAssistant')");
    foreach (['AiCore' => 1, 'CourseAssistant' => $courseAssistant ? 1 : 0] as $name => $active) {
        Seed::insert('core_plugin', ['name' => $name, 'title' => $name, 'category' => 'knowledge', 'version' => '1.0.0', 'author' => 'test', 'link' => '', 'priority' => 100, 'description' => '', 'regroup' => 0, 'active' => $active, 'core' => 0]);
    }
};
$plugins(true);
register_shutdown_function(function () { Seed::exec("DELETE FROM core_plugin WHERE name IN ('AiCore', 'CourseAssistant')"); });
wipe();
foreach (['learning_htmlpage', 'aicore_usage', 'aicore_rate_limits', 'aicore_unanswered', 'courseassistant_chunks', 'courseassistant_index', 'courseassistant_events', 'courseassistant_memory', 'courseassistant_threads'] as $t) { Seed::exec("DELETE FROM $t"); }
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
$A = 'course assistant panel';
$node = trim((string)shell_exec('which node'));
$pw = getenv('PLAYWRIGHT_DIR') ?: '/opt/node22/lib/node_modules/playwright';
$browser = function (string $steps) use ($node, $pw, $learner, $course, $appPort) {
    $script = <<<JS
const { chromium } = require('$pw');
let p;
(async () => {
  const b = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/pw-browsers/chromium' });
  const ctx = await b.newContext({ viewport: { width: 520, height: 900 } });
  await ctx.addCookies([{ name: 'user', value: '$learner', url: 'http://127.0.0.1:$appPort' }, { name: 'course', value: '$course', url: 'http://127.0.0.1:$appPort' }]);
  p = await ctx.newPage();
  const errors = []; p.on('pageerror', e => errors.push(String(e)));
  await p.goto('http://127.0.0.1:$appPort/page');
  const out = {};
  const ask = async (q) => { const n = await p.locator('.ca-assistant').count(); await p.fill('.ca-input', q); await p.click('.ca-send'); await p.waitForFunction(n => document.querySelectorAll('.ca-assistant').length > n && !/Thinking/.test(document.querySelector('.ca-messages').textContent), n, {timeout: 20000}); };
  const texts = async () => p.locator('.ca-message').allTextContents();
  await p.click('.ca-trigger');
  await p.waitForSelector('.ca-note');
  $steps
  out.errors = errors;
  console.log(JSON.stringify(out));
  await b.close();
})().catch(async e => { let t = ''; try { t = (await p.locator('.ca-widget').innerText()).replace(/\\s+/g, ' ').slice(0, 400); } catch (x) {} console.log('ERR ' + e.message.slice(0, 120) + ' PANEL: ' + t); process.exit(1); });
JS;
    $file = sys_get_temp_dir() . '/ca_web_' . md5($steps) . '.js';
    file_put_contents($file, $script);

    $raw = trim((string)shell_exec("$node " . escapeshellarg($file) . ' 2>&1'));

    return json_decode($raw, true) ?: ['error' => 'the browser script failed: ' . substr($raw, -900)];
};
$count = function (string $sql): int { return (int)array_values(Seed::all($sql)[0])[0]; };
$have = $node !== '' && is_dir($pw);
$Q = 'What do I do when the alarm sounds at the assembly point? ';
check($A, 'the page carries the panel with its history, clear and privacy addresses (the real Event.php output)', function () use ($appPort, $learner, $course) {
    $ctx = stream_context_create(['http' => ['header' => "Cookie: user=$learner; course=$course\r\n"]]);
    $html = (string)file_get_contents("http://127.0.0.1:$appPort/page", false, $ctx);

    return strpos($html, 'class="ca-widget"') !== false && strpos($html, 'data-history-url="index.php?r=lms/courseassistant/history"') !== false && strpos($html, 'data-clear-url="index.php?r=lms/courseassistant/clear"') !== false && strpos($html, 'data-privacy-url="https://example.com/privacy"') !== false ? true : substr($html, 0, 900);
});
check($A, 'in a browser: ask, a new conversation, ask again, switch back and forth: each shows its own messages, and the list appears with two', function () use ($have, $browser, $Q) {
    if (!$have) { return ['note' => 'no node/playwright here: the browser test was not run']; }
    Seed::exec('DELETE FROM courseassistant_memory'); Seed::exec('DELETE FROM courseassistant_threads'); Seed::exec('DELETE FROM aicore_rate_limits');
    $r = $browser(str_replace('@Q@', $Q, <<<'STEPS'
  await ask('@Q@alpha');
  out.listHiddenWithOne = await p.locator('.ca-threads').isHidden();
  await p.click('button:text-is("New conversation")');
  out.afterNew = (await texts()).join('|');
  await ask('@Q@beta');
  await p.waitForFunction(() => document.querySelectorAll('.ca-thread-list option').length === 2, null, {timeout: 10000});
  out.listShownWithTwo = await p.locator('.ca-threads').isVisible();
  out.options = await p.locator('.ca-thread-list option').count();
  out.two = (await texts()).join('|');
  const first = await p.locator('.ca-thread-list option').nth(1).getAttribute('value');
  await p.selectOption('.ca-thread-list', first);
  await p.waitForFunction(() => /alpha/.test(document.querySelector('.ca-messages').textContent));
  out.one = (await texts()).join('|');
  await p.screenshot({ path: '/tmp/ca_web_two.png' });
STEPS
    ));
    if (!empty($r['error'])) { return $r['error']; }
    $r['rows'] = Seed::all('SELECT thread_id, role, COUNT(*) n FROM courseassistant_memory GROUP BY thread_id, role');

    return $r['listHiddenWithOne'] === true && $r['afterNew'] === 'A new conversation. Ask your question.' && $r['listShownWithTwo'] === true && $r['options'] === 2 && strpos($r['two'], $Q . 'beta') !== false && strpos($r['two'], $Q . 'alpha') === false
        && strpos($r['one'], $Q . 'alpha') !== false && strpos($r['one'], $Q . 'beta') === false && $r['errors'] === [] ? true : json_encode($r);
});
check($A, 'in a browser: the conversation used last is there when the page is opened again, and the model is sent only that conversation\'s earlier messages', function () use ($have, $browser, $Q) {
    if (!$have) { return ['note' => 'no node/playwright here: the browser test was not run']; }
    @unlink(sys_get_temp_dir() . '/ca_upstream.log');
    $r = $browser(str_replace('@Q@', $Q, <<<'STEPS'
  await p.waitForSelector('.ca-memory:not([hidden])'); await p.waitForFunction(() => document.querySelectorAll('.ca-message').length > 0, null, {timeout: 10000});
  out.restored = (await texts()).join('|');
  await ask('@Q@gamma');
STEPS
    ));
    $log = json_decode(trim((string)strtok((string)file_get_contents(sys_get_temp_dir() . '/ca_upstream.log'), "\n")), true);

    return !empty($r['error']) ? $r['error'] : (strpos($r['restored'], $Q . 'beta') !== false && strpos($r['restored'], $Q . 'alpha') === false && strpos($log['text'], $Q . 'beta') !== false && strpos($log['text'], $Q . 'alpha') === false && $log['roles'] === 'system,user,assistant,user' ? true : json_encode([$r, $log]));
});
check($A, 'in a browser: "Delete this conversation" removes the one being read and the page shows the other', function () use ($have, $browser, $Q, $count) {
    if (!$have) { return ['note' => 'no node/playwright here: the browser test was not run']; }
    $before = $count('SELECT COUNT(*) FROM courseassistant_threads');
    $r = $browser(<<<'STEPS'
  await p.waitForSelector('.ca-memory:not([hidden])'); await p.waitForTimeout(500);
  out.hadDelete = await p.locator('button:text-is("Delete this conversation")').isVisible();
  await p.click('button:text-is("Delete this conversation")');
  await p.waitForFunction(() => /was deleted/.test(document.querySelector('.ca-messages').textContent));
  out.after = (await texts()).join('|');
  out.options = await p.locator('.ca-thread-list option').count();
STEPS
    );

    return !empty($r['error']) ? $r['error'] : ($before === 2 && $r['hadDelete'] === true && $count('SELECT COUNT(*) FROM courseassistant_threads') === 1 && $r['errors'] === [] && strpos($r['after'], 'was deleted') !== false ? true : json_encode([$before, $r]));
});
check($A, 'in a browser: at the limit "New conversation" says so and does not ask the server; the existing ones still work', function () use ($have, $browser, $Q, $count, $learner, $course) {
    if (!$have) { return ['note' => 'no node/playwright here: the browser test was not run']; }
    Seed::exec('DELETE FROM courseassistant_memory'); Seed::exec('DELETE FROM courseassistant_threads');
    foreach ([1, 2] as $i) {
        Seed::insert('courseassistant_threads', ['user_id' => $learner, 'course_id' => $course, 'tenant_id' => null, 'title' => "Conversation $i", 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
        $id = (int)array_values(Seed::all('SELECT MAX(id) FROM courseassistant_threads')[0])[0];
        Seed::insert('courseassistant_memory', ['user_id' => $learner, 'course_id' => $course, 'tenant_id' => null, 'thread_id' => $id, 'role' => 'user', 'content' => "Question $i", 'created_at' => date('Y-m-d H:i:s')]);
    }
    $r = $browser(str_replace('@PORT@', '18091', <<<'STEPS'
  await ctx.addCookies([{ name: 'maxconv', value: '2', url: 'http://127.0.0.1:@PORT@' }]);
  await p.reload();
  await p.click('.ca-trigger');
  await p.waitForSelector('.ca-memory:not([hidden])');
  await p.click('button:text-is("New conversation")');
  out.said = (await texts()).join('|');
  out.threads = await p.locator('.ca-thread-list option').count();
STEPS
    ));

    return !empty($r['error']) ? $r['error'] : (strpos($r['said'], 'already have 2 conversations') !== false && $r['threads'] === 2 && $count('SELECT COUNT(*) FROM courseassistant_threads') === 2 && $r['errors'] === [] ? true : json_encode($r));
});
check($A, 'the web "delete" without a conversation named is refused (422) and deletes nothing; with a conversation of another learner it deletes nothing either', function () use ($appPort, $learner, $course, $count, $W) {
    Seed::exec('DELETE FROM courseassistant_memory'); Seed::exec('DELETE FROM courseassistant_threads');
    foreach ([1, 2] as $i) {
        Seed::insert('courseassistant_threads', ['user_id' => $learner, 'course_id' => $course, 'tenant_id' => null, 'title' => "Conversation $i", 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
        $id = (int)array_values(Seed::all('SELECT MAX(id) FROM courseassistant_threads')[0])[0];
        Seed::insert('courseassistant_memory', ['user_id' => $learner, 'course_id' => $course, 'tenant_id' => null, 'thread_id' => $id, 'role' => 'user', 'content' => "Question $i", 'created_at' => date('Y-m-d H:i:s')]);
    }
    $post = function (string $body, string $user) use ($appPort, $course) {
        $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => "Cookie: user=$user; course=$course\r\nContent-Type: application/x-www-form-urlencoded\r\n", 'content' => $body, 'ignore_errors' => true]]);
        $out = (string)file_get_contents("http://127.0.0.1:$appPort/index.php?r=lms/courseassistant/clear&course_id=$course", false, $ctx);

        return [(int)substr($http_response_header[0] ?? 'HTTP/1.1 0', 9, 3), $out];
    };
    [$none, $m1] = $post('', (string)$learner);
    $id1 = (int)array_values(Seed::all('SELECT MIN(id) FROM courseassistant_threads')[0])[0];
    [$foreign, $m2] = $post('conversation_id=' . $id1, (string)$W['l5']);
    $left = $count('SELECT COUNT(*) FROM courseassistant_threads');

    return $none === 422 && strpos($m1, 'Choose which conversation') !== false && $foreign !== 200 && $left === 2 && $count('SELECT COUNT(*) FROM courseassistant_memory') === 2 ? true : json_encode([$none, $m1, $foreign, $m2, $left]);
});
finish(__DIR__ . '/out/ca_web_' . getDatabaseDriver() . '.json');
