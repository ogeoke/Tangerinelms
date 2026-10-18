<?php
// Course Creator pictures in a real browser: the pictures of a lesson are made one after the other, each appears as soon as it is ready with a count, a stop
// button keeps what was made, a refusal stops the rest and says why, and a single picture is made in place. INVENTED data only.
// Usage (DB_* set; node and playwright needed): php run_cc_pictures_browser.php
require __DIR__ . '/harness.php';

use Plugin\CourseCreator\Content\CourseBuilder;
use Plugin\CourseCreator\Draft\DraftRepository;
use Plugin\CourseCreator\Image\ImageStore;

$mssql = Seed::mssql();
Seed::exec("DELETE FROM learning_organization");
Seed::exec($mssql ? 'ALTER TABLE learning_organization ALTER COLUMN publish_for INT NULL' : 'ALTER TABLE learning_organization MODIFY publish_for INT NULL');
Seed::exec("DELETE FROM learning_lo_types WHERE objectType = 'htmlpage'");
Seed::exec("INSERT INTO learning_lo_types (objectType, className, fileName, classNameTrack, fileNameTrack) VALUES ('htmlpage', 'Learning_Htmlpage', 'learning.htmlpage.php', 'Track_Html', 'track.html.php')");
if ($mssql) {
    // the LMS writes texts as N'...' (unicode): the entity-built column is varchar, which cannot hold every character
    foreach (['textof', 'title'] as $column) {
        Seed::exec("IF OBJECT_ID('df_learning_htmlpage_$column') IS NOT NULL ALTER TABLE learning_htmlpage DROP CONSTRAINT df_learning_htmlpage_$column");
    }
    Seed::exec('ALTER TABLE learning_htmlpage ALTER COLUMN textof NVARCHAR(MAX) NULL');
    Seed::exec('ALTER TABLE learning_htmlpage ALTER COLUMN title NVARCHAR(255) NULL');
    foreach (['learning_htmlpage'] as $table) {
        foreach (Seed::columns($table) as $name => $c) {
            if (strtoupper($c['nullable']) === 'NO' && $c['d'] === null && (int)$c['ident'] !== 1) {
                $numeric = in_array($c['t'], ['int', 'bigint', 'smallint', 'tinyint', 'bit', 'decimal', 'numeric', 'float', 'double', 'real'], true);
                $date = in_array($c['t'], ['datetime', 'datetime2', 'date', 'smalldatetime'], true);
                Seed::exec("IF OBJECT_ID('df_{$table}_$name') IS NULL ALTER TABLE $table ADD CONSTRAINT df_{$table}_$name DEFAULT " . ($numeric ? '0' : ($date ? "'2000-01-01'" : "''")) . " FOR [$name]");
            }
        }
    }
}
wipe();
foreach (['learning_htmlpage', 'coursecreator_drafts', 'aicore_usage', 'aicore_rate_limits'] as $t) { Seed::exec("DELETE FROM $t"); }
exec('rm -rf ' . escapeshellarg(_files_ . '/appLms/coursecreator') . ' ' . escapeshellarg(_files_ . '/common/users'));
$W = world('m', null);
$god = $W['god'];
$course = $W['c1'];
set_tenant(null);
set_user($god, ADMIN_GROUP_GODADMIN);
$repo = new DraftRepository();
$content = ['title' => 'Safety course', 'description' => str_repeat('A description of the course. ', 4), 'objectives' => ['a', 'b', 'c'], 'material' => '', 'modules' => [['title' => 'Module one', 'lessons' => [
    ['title' => 'Evacuation', 'summary' => 'How to leave the building.', 'body' => "## Leaving\nSECRET LESSON TEXT: the keypad code is 1234. " . str_repeat('Leave by the nearest exit. ', 4) . "\n\nSecond paragraph.\n\n## Meeting\nGo to the car park.\n\nThird paragraph."],
    ['title' => 'Alarms', 'summary' => '', 'body' => '']]]]];
$content['modules'][0]['lessons'][0]['images'] = [
    ['key' => '', 'alt' => '', 'subject' => 'SLOW a green door', 'source' => 'ai', 'after' => 0], ['key' => '', 'alt' => '', 'subject' => 'SLOW a car park', 'source' => 'ai', 'after' => 1], ['key' => '', 'alt' => '', 'subject' => 'SLOW a fire warden', 'source' => 'ai', 'after' => 2]];
$draftId = $repo->save(0, 'course', $god, $content, ['pasted' => false, 'lessons' => []]);
$upPort = 18083; $appPort = 18089;
@unlink(sys_get_temp_dir() . '/img_upstream.log');
@unlink(sys_get_temp_dir() . '/cc_audit.log');
$env = array_merge(getenv(), ['TEST_USER' => (string)$god, 'EVENT_LOG' => sys_get_temp_dir() . '/cc_audit.log', 'UPSTREAM_PORT' => (string)$upPort]);
$servers = [];
foreach ([[$upPort, 'img_upstream.php'], [$appPort, 'img_app.php']] as [$port, $router]) {
    $servers[] = proc_open(['php', '-S', "127.0.0.1:$port", __DIR__ . '/' . $router], [0 => ['file', '/dev/null', 'r'], 1 => ['file', sys_get_temp_dir() . "/img_$port.log", 'w'], 2 => ['file', sys_get_temp_dir() . "/img_$port.log", 'a']], $pipes, __DIR__, $env);
}
register_shutdown_function(function () use ($servers) { foreach ($servers as $s) { proc_terminate($s); } });
for ($i = 0; $i < 50; $i++) { if (@fsockopen('127.0.0.1', $appPort) && @fsockopen('127.0.0.1', $upPort)) { break; } usleep(100000); }
function flat(array $a, string $prefix = ''): array
{
    $out = [];
    foreach ($a as $k => $v) { $name = $prefix === '' ? (string)$k : $prefix . '[' . $k . ']'; if (is_array($v)) { $out += flat($v, $name); } else { $out[$name] = $v; } }

    return $out;
}
function hit(string $path, array $cookies = [], ?array $post = null, array $files = []): array
{
    $ch = curl_init("http://127.0.0.1:18089$path");
    $headers = [];
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_COOKIE => http_build_query($cookies, '', '; '), CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$headers) { $headers[] = trim($h); return strlen($h); }]);
    if ($post !== null) {
        $fields = flat($post);
        foreach ($files as $name => $path2) { $fields[$name] = new CURLFile($path2['path'], $path2['type'], $path2['name']); }
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $fields]);
    }
    $body = (string)curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $type = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);
    $loc = '';
    foreach ($headers as $h) { if (stripos($h, 'location:') === 0) { $loc = trim(substr($h, 9)); } }

    return ['status' => $status, 'body' => $body, 'location' => $loc, 'type' => $type];
}
$A = 'course creator pictures (browser)';
$node = trim((string)shell_exec('which node'));
$pw = getenv('PLAYWRIGHT_DIR') ?: '/opt/node22/lib/node_modules/playwright';
$have = $node !== '' && is_dir($pw);
$browser = function (string $steps) use ($node, $pw, $appPort, $draftId, $god) {
    $script = <<<JS
const { chromium } = require('$pw');
let p;
(async () => {
  const b = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/pw-browsers/chromium' });
  const ctx = await b.newContext({ viewport: { width: 1100, height: 900 } });
  await ctx.addCookies([{ name: 'user', value: '$god', url: 'http://127.0.0.1:$appPort' }]);
  p = await ctx.newPage();
  const errors = []; p.on('pageerror', e => errors.push(String(e)));
  let navigations = 0; p.on('framenavigated', f => { if (f === p.mainFrame()) navigations++; });
  await p.goto('http://127.0.0.1:$appPort/course?id=$draftId');
  navigations = 0;
  const out = {};
  $steps
  out.errors = errors; out.navigations = navigations;
  console.log(JSON.stringify(out));
  await b.close();
})().catch(async e => { let t = ''; try { t = (await p.locator('.cc-picture-status').allTextContents()).join(' | '); } catch (x) {} console.log('ERR ' + e.message.slice(0, 160) + ' STATUS: ' + t); process.exit(1); });
JS;
    $file = sys_get_temp_dir() . '/cc_pic_' . md5($steps) . '.js';
    file_put_contents($file, $script);
    $raw = trim((string)shell_exec("$node " . escapeshellarg($file) . ' 2>&1'));

    return json_decode($raw, true) ?: ['error' => 'the browser script failed: ' . substr($raw, -700)];
};
$keys = function () use ($repo, $draftId) { return array_map(function ($p) { return $p['key']; }, Plugin\CourseCreator\Draft\CourseDraft::pictures($repo->find($draftId)['content']['modules'][0]['lessons'][0])); };
$reset = function () use ($repo, $draftId, $god) {
    $d = $repo->find($draftId);
    $c = $d['content'];
    foreach ($c['modules'][0]['lessons'][0]['images'] as $i => $p) { $c['modules'][0]['lessons'][0]['images'][$i]['key'] = ''; }
    $repo->updateContent($draftId, $c);
    exec('rm -f ' . escapeshellarg(_files_ . '/appLms/coursecreator/' . $draftId) . '/*.jpg');
    Seed::exec('DELETE FROM aicore_rate_limits');
};
check($A, 'the lesson\'s empty pictures are made one after the other: the page is not reloaded, each picture appears as it is ready with a count, and all three are in the draft', function () use ($have, $browser, $keys, $reset) {
    if (!$have) { return ['note' => 'no node/playwright here: the browser test was not run']; }
    $reset();
    $r = $browser(<<<'STEPS'
  await p.click('button[name="image_make_empty"]');
  await p.waitForFunction(() => /Making picture 1 of 3/.test(document.body.innerText), null, {timeout: 20000});
  out.stopLabel = await p.locator('button[name="image_make_empty"]').textContent();
  await p.waitForFunction(() => document.querySelectorAll('.cc-picture img').length === 1 && /Making picture 2 of 3/.test(document.body.innerText), null, {timeout: 20000});
  out.firstShownWhileSecondMaking = true;
  await p.waitForFunction(() => document.querySelectorAll('.cc-picture img').length === 3 && /3 pictures were made/.test(document.body.innerText), null, {timeout: 30000});
  out.imgs = await p.locator('.cc-picture img').count();
  await p.waitForFunction(() => Array.from(document.querySelectorAll('.cc-picture img')).every(i => i.complete && i.naturalWidth > 0), null, {timeout: 10000}).catch(() => {});
  out.loaded = await p.evaluate(() => Array.from(document.querySelectorAll('.cc-picture img')).every(i => i.complete && i.naturalWidth > 0));
  out.notMadeLeft = await p.locator('text=Not made yet').count();
  out.makeLabels = await p.locator('button[name="image_make"]').allTextContents();
  out.batchHidden = await p.locator('button[name="image_make_empty"]').isHidden();
  await p.screenshot({ path: '/tmp/cc_pictures_done.png' });
STEPS
    );
    if (!empty($r['error'])) { return $r['error']; }
    $k = $keys();

    return $r['stopLabel'] === 'Stop after this picture' && $r['firstShownWhileSecondMaking'] === true && $r['imgs'] === 3 && $r['loaded'] === true && $r['notMadeLeft'] === 0 && $r['navigations'] === 0 && $r['errors'] === [] && $r['batchHidden'] === true
        && count($k) === 3 && count(array_filter($k)) === 3 && count(array_unique($k)) === 3 && count(array_filter($r['makeLabels'], function ($l) { return strpos($l, 'Make another') === 0; })) === 3 ? true : json_encode([$r, $k]);
});
check($A, 'Stop keeps what was made: the picture being made finishes, the rest are not started, and the button offers the rest again', function () use ($have, $browser, $keys, $reset) {
    if (!$have) { return ['note' => 'no node/playwright here: the browser test was not run']; }
    $reset();
    $r = $browser(<<<'STEPS'
  await p.click('button[name="image_make_empty"]');
  await p.waitForFunction(() => /Making picture 1 of 3/.test(document.body.innerText), null, {timeout: 20000});
  await p.click('button[name="image_make_empty"]');
  await p.waitForFunction(() => /Stopped: 2 left/.test(document.body.innerText), null, {timeout: 20000});
  out.imgs = await p.locator('.cc-picture img').count();
  out.said = await p.locator('.cc-picture-status').first().textContent();
  out.label = await p.locator('button[name="image_make_empty"]').textContent();
  out.enabled = await p.locator('button[name="image_make_empty"]').isEnabled();
  out.submitOthers = await p.locator('button[name="image_add"]').first().isEnabled();
STEPS
    );
    if (!empty($r['error'])) { return $r['error']; }
    $k = $keys();

    return $r['imgs'] === 1 && strpos($r['said'], '1 made. Stopped: 2 left') !== false && strpos($r['label'], 'Make the empty pictures') === 0 && $r['enabled'] === true && $r['submitOthers'] === true && count(array_filter($k)) === 1 && $r['errors'] === [] ? true : json_encode([$r, $k]);
});
check($A, 'a refusal by the picture service stops the rest, says why, keeps the picture made before it, and nothing else is lost', function () use ($have, $browser, $keys, $reset, $repo, $draftId) {
    if (!$have) { return ['note' => 'no node/playwright here: the browser test was not run']; }
    $reset();
    $d = $repo->find($draftId); $c = $d['content'];
    $c['modules'][0]['lessons'][0]['images'][1]['subject'] = 'REFUSE this one';
    $repo->updateContent($draftId, $c);
    $r = $browser(<<<'STEPS'
  await p.click('button[name="image_make_empty"]');
  await p.waitForFunction(() => /1 made\./.test(document.body.innerText) && /safety/i.test(document.body.innerText), null, {timeout: 30000});
  out.imgs = await p.locator('.cc-picture img').count();
  out.said = await p.locator('.cc-picture-status').first().textContent();
  out.enabled = await p.locator('button[name="image_make_empty"]').isEnabled();
STEPS
    );
    $d = $repo->find($draftId); $c = $d['content'];
    $c['modules'][0]['lessons'][0]['images'][1]['subject'] = 'SLOW a car park';
    $repo->updateContent($draftId, $c);
    if (!empty($r['error'])) { return $r['error']; }
    $k = $keys();

    return $r['imgs'] === 1 && strpos($r['said'], '1 made.') === 0 && strpos($r['said'], '1 more were not tried') !== false && $r['enabled'] === true && count(array_filter($k)) === 1 && $k[0] !== '' && $r['errors'] === [] ? true : json_encode([$r, $k]);
});
check($A, 'one picture is made in place (no reload), shows at once, and the button then offers to make another', function () use ($have, $browser, $keys, $reset) {
    if (!$have) { return ['note' => 'no node/playwright here: the browser test was not run']; }
    $reset();
    $r = $browser(<<<'STEPS'
  await p.click('button[name="image_make"][value="0-0-1"]');
  await p.waitForFunction(() => /The picture was made/.test(document.body.innerText), null, {timeout: 20000});
  out.imgs = await p.locator('.cc-picture img').count();
  out.where = await p.locator('.cc-picture[data-slot="0-0-1"] img').count();
  out.label = await p.locator('button[name="image_make"][value="0-0-1"]').textContent();
  out.alt = await p.locator('.cc-picture[data-slot="0-0-1"] input[name$="[alt]"]').inputValue();
  out.otherLabel = await p.locator('button[name="image_make"][value="0-0-0"]').textContent();
STEPS
    );
    if (!empty($r['error'])) { return $r['error']; }
    $k = $keys();

    return $r['imgs'] === 1 && $r['where'] === 1 && strpos($r['label'], 'Make another') === 0 && $r['alt'] !== '' && strpos($r['otherLabel'], 'Make this picture') === 0 && $r['navigations'] === 0 && $k[0] === '' && $k[1] !== '' && $k[2] === '' ? true : json_encode([$r, $k]);
});
function pictureForm(int $draftId, DraftRepository $repo, array $extra = []): array
{
    $c = $repo->find($draftId)['content'];
    $lessons = [];
    foreach ($c['modules'][0]['lessons'] as $l) {
        $row = ['title' => $l['title'], 'summary' => $l['summary'], 'body' => $l['body']];
        foreach (Plugin\CourseCreator\Draft\CourseDraft::pictures($l) as $i => $p) { $row['images'][$i] = ['key' => $p['key'], 'alt' => $p['alt'], 'subject' => $p['subject'], 'source' => $p['source'], 'after' => $p['after']]; }
        $lessons[] = $row;
    }

    return ['token' => 'tok', 'id' => $draftId, 'title' => $c['title'], 'description' => $c['description'], 'objectives' => implode("\n", $c['objectives']), 'modules' => [['title' => 'Module one', 'lessons' => $lessons]]] + $extra;
}
check($A, 'the makepicture action refuses a wrong token (400), a person who may not add courses, a slot that is not in the draft and a request without the course, and makes nothing (the draft stays whole)', function () use ($keys, $reset, $repo, $draftId) {
    $reset();
    $shape = function () use ($repo, $draftId) { $c = $repo->find($draftId)['content']; return json_encode([$c['title'], array_map(function ($l) { return [$l['title'], $l['body'], count(Plugin\CourseCreator\Draft\CourseDraft::pictures($l))]; }, $c['modules'][0]['lessons'])]); };
    $before = $shape();
    $post = function (array $f, array $cookies = []) use ($draftId) { return hit('/makepicture?id=' . $draftId, $cookies, $f); };
    $a = $post(['token' => 'wrong'] + pictureForm($draftId, $repo, ['slot' => '0-0-0']));
    $b = $post(pictureForm($draftId, $repo, ['slot' => '0-0-0']), ['perm' => 'no']);
    $c = $post(pictureForm($draftId, $repo, ['slot' => '0-0-9']));
    $d = $post(pictureForm($draftId, $repo, ['slot' => 'x']));
    $e = $post(['token' => 'tok', 'id' => $draftId, 'slot' => '0-0-0']);
    $after = $shape();

    return $a['status'] === 400 && $b['status'] === 403 && $c['status'] === 422 && $d['status'] === 422 && $e['status'] === 422 && strpos($e['body'], 'did not send the course') !== false && count(array_filter($keys())) === 0 && $after === $before ? true : json_encode([$a['status'], $b['status'], $c['status'], $d['status'], $e['status'], $e['body']]);
});
finish(__DIR__ . '/out/cc_pictures_browser_' . getDatabaseDriver() . '.json');
