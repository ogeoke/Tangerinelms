<?php
// Course Creator pictures: the AI picture (a stand-in picture service), the author's own upload, replace and remove, who can see a draft's picture, and
// the picture in the lesson page of the real course made from the draft, on real databases and over HTTP with the real controller.
// INVENTED data only. Usage (DB_* set): php run_course_creator_images.php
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
/** the message the page would show after the last request (the rig has no session between requests, so the app writes it down) */
function flash(): string
{
    $f = json_decode((string)@file_get_contents(sys_get_temp_dir() . '/img_flash.json'), true);

    return is_array($f) ? (string)($f['error'] ?? $f['ok'] ?? '') : '';
}
/** the form the browser sends for the draft as it is saved (every picture of every lesson, with its hidden fields) */
function form(int $draftId, DraftRepository $repo, array $extra = []): array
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
$pictures = function (int $lesson = 0) use ($repo, $draftId) { return Plugin\CourseCreator\Draft\CourseDraft::pictures($repo->find($draftId)['content']['modules'][0]['lessons'][$lesson]); };
$dir = _files_ . '/appLms/coursecreator/' . $draftId;
$files = function () use ($dir) { return glob($dir . '/*.jpg') ?: []; };
$A = 'course creator pictures';
$post = function (array $extra, array $files = [], array $cookies = []) use ($repo, $draftId) { return hit('/savecourse', $cookies, form($draftId, $repo, $extra), $files); };

check($A, 'the edit page offers pictures in each lesson, with a place to add more, and says what is sent to the picture service and that they are marked', function () use ($draftId) {
    $r = hit('/course?id=' . $draftId);
    $b = $r['body'];

    return $r['status'] === 200 && substr_count($b, 'Pictures for this lesson') === 2 && substr_count($b, 'name="image_add"') === 2 && substr_count($b, 'name="image_plan"') === 2 && strpos($b, 'enctype="multipart/form-data"') !== false
        && strpos($b, 'not the lesson text') !== false && strpos($b, 'AI Generated') !== false ? true : $r['status'] . ' ' . substr(strip_tags($b), 0, 300);
});
check($A, 'nothing is made with a wrong token (400), or by someone who may not add courses, or by another administrator', function () use ($repo, $draftId, $pictures) {
    $f = form($draftId, $repo, ['image_add' => '0-0']);
    $f['token'] = 'wrong';
    $a = hit('/savecourse', [], $f);
    $b = hit('/savecourse', ['perm' => 'no'], form($draftId, $repo, ['image_add' => '0-0']));
    $c = hit('/savecourse', ['user' => 999999], form($draftId, $repo, ['image_add' => '0-0']));

    return $a['status'] === 400 && $b['status'] === 403 && $pictures() === [] ? true : json_encode([$a['status'], $b['status'], $c['status'], $pictures()]);
});
check($A, 'Add a picture: a place is added for free (no picture service call, no usage), at the end of the lesson', function () use ($post, $pictures) {
    @unlink(sys_get_temp_dir() . '/img_upstream.log');
    $r = $post(['image_add' => '0-0']);
    $p = $pictures();

    return $r['status'] === 302 && count($p) === 1 && $p[0]['key'] === '' && !file_exists(sys_get_temp_dir() . '/img_upstream.log') && (int)Seed::all('SELECT COUNT(*) AS c FROM aicore_usage')[0]['c'] === 0 ? true : json_encode([$r['status'], $p]);
});
check($A, 'Make a picture: the picture service gets the author\'s words and the lesson title, never the lesson text; the picture is a JPEG marked "AI Generated" in the bottom right corner', function () use ($repo, $draftId, $pictures, $files) {
    $f = form($draftId, $repo, ['image_make' => '0-0-0']);
    $f['modules'][0]['lessons'][0]['images'][0]['subject'] = 'People leaving through a green exit door';
    $r = hit('/savecourse', [], $f);
    $p = $pictures()[0];
    $log = (string)@file_get_contents(sys_get_temp_dir() . '/img_upstream.log');
    $file = _files_ . '/appLms/coursecreator/' . $draftId . '/' . $p['key'] . '.jpg';
    if (!is_file($file)) { return 'no file: ' . json_encode([$r['status'], $p]); }
    $im = imagecreatefromstring((string)file_get_contents($file));
    $w = imagesx($im); $h = imagesy($im);
    $corner = 0; $top = 0;
    for ($x = (int)($w * 0.62); $x < $w; $x += 2) { for ($y = (int)($h * 0.86); $y < $h; $y += 2) { if (((imagecolorat($im, $x, $y) >> 8) & 255) > 230) { ++$corner; } } }
    for ($x = (int)($w * 0.2); $x < (int)($w * 0.5); $x += 4) { for ($y = (int)($h * 0.3); $y < (int)($h * 0.6); $y += 4) { if (((imagecolorat($im, $x, $y) >> 8) & 255) > 230) { ++$top; } } }

    return $r['status'] === 302 && $p['source'] === 'ai' && getimagesize($file)['mime'] === 'image/jpeg' && substr_count($log, "\n") === 1 && strpos($log, 'green exit door') !== false && strpos($log, 'Evacuation') !== false && strpos($log, 'SECRET') === false && strpos($log, '1234') === false
        && $corner > 40 && $top === 0 && count($files()) === 1 ? true : json_encode([$r['status'], $p, $corner, $top, count($files())]);
});
check($A, 'the picture counts in the monthly usage as the plugin\'s picture tokens, without any text', function () {
    $rows = Seed::all("SELECT plugin, kind, tokens FROM aicore_usage");

    return count($rows) === 1 && $rows[0]['plugin'] === 'coursecreator' && $rows[0]['kind'] === 'image' && (int)$rows[0]['tokens'] === 777 ? true : json_encode($rows);
});
check($A, 'the owner sees the picture through the plugin; another administrator, a key the draft does not use, a made-up key and a path trick get 404 and no file', function () use ($draftId, $pictures, $dir) {
    $key = $pictures()[0]['key'];
    $page = hit('/course?id=' . $draftId);
    $ok = hit('/image?id=' . $draftId . '&k=' . $key);
    $stray = bin2hex(random_bytes(8));
    file_put_contents($dir . '/' . $stray . '.jpg', 'LEFTOVER');
    $out = [hit('/image?id=' . $draftId . '&k=' . $key, ['user' => 999999]), hit('/image?id=' . $draftId . '&k=' . $stray), hit('/image?id=' . $draftId . '&k=' . bin2hex(random_bytes(8))), hit('/image?id=' . $draftId . '&k=' . rawurlencode('../../../etc/passwd')), hit('/image?id=999999&k=' . $key)];
    @unlink($dir . '/' . $stray . '.jpg');

    return strpos($page['body'], 'k=' . $key) !== false && strpos($page['body'], 'AI Generated') !== false && $ok['status'] === 200 && $ok['type'] === 'image/jpeg' && array_column($out, 'status') === [404, 404, 404, 404, 404] && strpos(implode('', array_column($out, 'body')), 'LEFTOVER') === false ? true : json_encode([$ok['status'], array_column($out, 'status')]);
});
check($A, 'another administrator cannot make, upload to or remove a picture of this draft', function () use ($repo, $draftId, $pictures) {
    $before = $pictures();
    @unlink(sys_get_temp_dir() . '/img_upstream.log');
    hit('/savecourse', ['user' => 999999], form($draftId, $repo, ['image_remove' => '0-0-0']));
    hit('/savecourse', ['user' => 999999], form($draftId, $repo, ['image_make' => '0-0-0']));
    hit('/savecourse', ['user' => 999999], form($draftId, $repo, ['image_add' => '0-0']));

    return $pictures() === $before && !file_exists(sys_get_temp_dir() . '/img_upstream.log') ? true : 'it changed';
});
check($A, 'Make another: the new picture replaces the old, in the same place, and the old file is gone', function () use ($draftId, $repo, $pictures, $files, $dir) {
    $old = $pictures()[0];
    $f = form($draftId, $repo, ['image_make' => '0-0-0']);
    $f['modules'][0]['lessons'][0]['images'][0]['subject'] = 'A calm office';
    $f['modules'][0]['lessons'][0]['images'][0]['alt'] = 'An office with an exit sign';
    $r = hit('/savecourse', [], $f);
    $new = $pictures()[0];

    return $r['status'] === 302 && $new['key'] !== $old['key'] && $new['after'] === $old['after'] && !is_file($dir . '/' . $old['key'] . '.jpg') && $new['alt'] === 'An office with an exit sign' && count($files()) === 1 ? true : json_encode([$old, $new]);
});
check($A, 'a refusal by the picture service is shown in plain words and the picture stays; bytes that are not a picture are refused', function () use ($repo, $draftId, $pictures, $files) {
    $before = $pictures()[0];
    $f = form($draftId, $repo, ['image_make' => '0-0-0']);
    $f['modules'][0]['lessons'][0]['images'][0]['subject'] = 'REFUSE this';
    $r = hit('/savecourse', [], $f);
    $said = flash();
    $f['modules'][0]['lessons'][0]['images'][0]['subject'] = 'BROKEN';
    $r2 = hit('/savecourse', [], $f);

    return $pictures()[0]['key'] === $before['key'] && strpos($said, 'Change the description') !== false && $r2['status'] === 302 && count($files()) === 1 ? true : json_encode([$said, flash()]);
});
$tmp = sys_get_temp_dir() . '/img_up_' . getmypid();
@mkdir($tmp);
$im = imagecreatetruecolor(900, 500); imagefill($im, 0, 0, imagecolorallocate($im, 200, 60, 60));
imagepng($im, $tmp . '/mine.png');
file_put_contents($tmp . '/evil.png', '<?php system("id"); ?>');
file_put_contents($tmp . '/evil.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
check($A, 'a lesson can have several pictures: more places are added, each with its own place in the lesson', function () use ($post, $pictures, $repo, $draftId) {
    $post(['image_add' => '0-0']);
    $post(['image_add' => '0-0']);
    $f = form($draftId, $repo);
    $f['modules'][0]['lessons'][0]['images'][1]['after'] = '3';
    $f['modules'][0]['lessons'][0]['images'][2]['after'] = '0';
    hit('/savecourse', [], $f);
    $p = $pictures();

    return count($p) === 3 && array_column($p, 'after') === [(int)$p[0]['after'], 3, 0] ? true : json_encode($p);
});
check($A, 'Use my own picture: a real PNG is accepted into its place, drawn again as a JPEG, and not marked; the AI one stays', function () use ($post, $pictures, $files, $tmp, $dir) {
    $before = $pictures();
    $r = $post(['image_upload' => '0-0-1'], ['image_file[0-0-1]' => ['path' => $tmp . '/mine.png', 'type' => 'image/png', 'name' => 'mine.png']]);
    $p = $pictures();
    $file = $dir . '/' . $p[1]['key'] . '.jpg';
    $im = is_file($file) ? imagecreatefromstring((string)file_get_contents($file)) : null;
    $dark = 0;
    if ($im) { for ($x = (int)(imagesx($im) * 0.62); $x < imagesx($im); $x += 2) { for ($y = (int)(imagesy($im) * 0.86); $y < imagesy($im); $y += 2) { if (((imagecolorat($im, $x, $y) >> 8) & 255) < 40) { ++$dark; } } } }

    return $r['status'] === 302 && $p[1]['source'] === 'upload' && $p[1]['after'] === 3 && $p[0]['key'] === $before[0]['key'] && $im && getimagesize($file)['mime'] === 'image/jpeg' && $dark < 20 && count($files()) === 2 ? true : json_encode([$r['status'], $p, $dark]);
});
check($A, 'a file that only has a picture\'s name (a PHP file called .png, an SVG with a script) is refused and nothing is kept', function () use ($post, $pictures, $files, $tmp, $dir) {
    $before = $pictures();
    $out = [];
    foreach ([['evil.png', 'image/png'], ['evil.svg', 'image/svg+xml']] as [$name, $type]) {
        $out[] = $post(['image_upload' => '0-0-2'], ['image_file[0-0-2]' => ['path' => $tmp . '/' . $name, 'type' => $type, 'name' => $name]]);
    }
    $said = flash();
    $bad = array_filter(glob($dir . '/*'), function ($f) { return strpos((string)file_get_contents($f), '<?php') !== false || strpos((string)file_get_contents($f), '<svg') !== false; });

    return $pictures() === $before && !$bad && count($files()) === 2 && strpos($said, 'PNG, JPEG or WebP') !== false ? true : json_encode([$said, count($files())]);
});
check($A, 'Add a picture for each section: places named after the headings, in order, for free; asking again adds nothing', function () use ($repo, $draftId, $post, $pictures) {
    $f = form($draftId, $repo);
    hit('/savecourse', [], $f + ['image_remove' => '0-0-2']);
    $r = $post(['image_plan' => '0-1']);   // the second lesson has no text: one place at the top
    $p1 = $pictures(1);
    $again = $post(['image_plan' => '0-1']);

    return $r['status'] === 302 && count($p1) === 1 && $p1[0]['after'] === 0 && $p1[0]['key'] === '' && count($pictures(1)) === 1 && strpos(flash(), 'already') !== false ? true : json_encode([$p1, flash()]);
});
check($A, 'Make the empty pictures: all the empty places of the lesson are made (a few at a time), and what is already there is left alone', function () use ($post, $pictures, $files) {
    $post(['image_plan' => '0-0']);
    $empties = count(array_filter($pictures(), function ($p) { return $p['key'] === ''; }));
    @unlink(sys_get_temp_dir() . '/img_upstream.log');
    $keep = array_column(array_filter($pictures(), function ($p) { return $p['key'] !== ''; }), 'key');
    $r = $post(['image_make_empty' => '0-0']);
    $log = substr_count((string)@file_get_contents(sys_get_temp_dir() . '/img_upstream.log'), "\n");
    $now = $pictures();
    $left = count(array_filter($now, function ($p) { return $p['key'] === ''; }));
    foreach ($keep as $k) { if (!in_array($k, array_column($now, 'key'), true)) { return 'a picture that was there was replaced'; } }

    return $r['status'] === 302 && $empties >= 1 && $log === min($empties, 4) && $left === max(0, $empties - 4) && count($files()) === count(array_filter($now, function ($p) { return $p['key'] !== ''; })) + 0 ? true : json_encode([$empties, $log, $left, count($files())]);
});
check($A, 'Remove: the picture and its place are gone from the lesson and from the disk', function () use ($post, $pictures, $files, $dir) {
    $p = $pictures();
    $last = count($p) - 1;
    $key = $p[$last]['key'];
    $r = $post(['image_remove' => '0-0-' . $last]);

    return $r['status'] === 302 && count($pictures()) === $last && ($key === '' || !is_file($dir . '/' . $key . '.jpg')) ? true : json_encode([$p, $pictures()]);
});
check($A, 'saving without a picture\'s hidden fields drops the picture and its file; a key that is not this draft\'s makes an empty place and never points at another file', function () use ($repo, $draftId, $pictures, $files) {
    $f = form($draftId, $repo);
    foreach ($f['modules'][0]['lessons'][0]['images'] as $i => $row) { $f['modules'][0]['lessons'][0]['images'][$i]['key'] = $i % 2 ? '../../x' : '0123456789abcdef'; }
    hit('/savecourse', [], $f);
    $p = $pictures();

    return $p && array_filter(array_column($p, 'key')) === [] && count($files()) === count(array_filter(array_column($pictures(1), 'key'))) ? true : json_encode([$p, count($files())]);
});
check($A, 'with pictures switched off, the page offers no AI picture, only the upload, and a request to make one is refused', function () use ($repo, $draftId, $post) {
    $post(['image_add' => '0-1']);
    $page = hit('/course?id=' . $draftId, ['images' => 'off']);
    @unlink(sys_get_temp_dir() . '/img_upstream.log');
    $r = hit('/savecourse', ['images' => 'off'], form($draftId, $repo, ['image_make' => '0-1-1']));

    return substr_count($page['body'], 'name="image_make"') === 0 && substr_count($page['body'], 'type="file"') >= 1 && !file_exists(sys_get_temp_dir() . '/img_upstream.log') && strpos(flash(), 'switched off') !== false ? true : json_encode([flash()]);
});
check($A, 'with no picture service set, the page says so and still takes an upload', function () use ($draftId) {
    $page = hit('/course?id=' . $draftId, ['noservice' => '1']);

    return substr_count($page['body'], 'name="image_make"') === 0 && strpos($page['body'], 'AI pictures are not available') !== false && substr_count($page['body'], 'type="file"') >= 1 ? true : substr(strip_tags($page['body']), 0, 300);
});

// ---- the course made from the draft carries the pictures in the lesson pages, where they were put
foreach ([1, 0] as $lesson) { while ($pictures($lesson)) { $post(['image_remove' => '0-' . $lesson . '-0']); } }
$post(['image_add' => '0-0']);
$f = form($draftId, $repo);
$f['modules'][0]['lessons'][0]['images'][0] += [];
$f['modules'][0]['lessons'][0]['images'][0]['after'] = '0';
$f['modules'][0]['lessons'][0]['images'][0]['subject'] = 'The exit';
$f['modules'][0]['lessons'][0]['images'][0]['alt'] = "Exit \"door\" <b>& it's here";
hit('/savecourse', [], $f + ['image_make' => '0-0-0']);
$post(['image_add' => '0-0']);
$f = form($draftId, $repo);
$f['modules'][0]['lessons'][0]['images'][1]['after'] = '3';
hit('/savecourse', [], $f);
$post(['image_upload' => '0-0-1'], ['image_file[0-0-1]' => ['path' => $tmp . '/mine.png', 'type' => 'image/png', 'name' => 'mine.png']]);
$post(['image_add' => '0-1']);
$post(['image_upload' => '0-1-0'], ['image_file[0-1-0]' => ['path' => $tmp . '/mine.png', 'type' => 'image/png', 'name' => 'mine.png']]);
$post(['image_add' => '0-0']);     // a place that is never filled: it must not make a hole in the page
$final = $repo->find($draftId)['content'];
$keys = array_column(Plugin\CourseCreator\Draft\CourseDraft::pictures($final['modules'][0]['lessons'][0]), 'key');
$key2 = Plugin\CourseCreator\Draft\CourseDraft::pictures($final['modules'][0]['lessons'][1])[0]['key'];
check($A, 'the lessons of the real course get their pictures at their places, with the alt text escaped, the files copied for the course, and an empty place makes no hole', function () use ($final, $course, $god, $draftId, $keys, $key2, $mssql) {
    $builder = new CourseBuilder();
    $load = new ReflectionMethod($builder, 'load');
    $load->setAccessible(true);
    $load->invoke($builder);
    $m = new ReflectionMethod($builder, 'lessons');
    $m->setAccessible(true);
    $failed = $m->invoke($builder, $course, $final + ['draft_id' => $draftId], $god);
    $imagesFailed = new ReflectionProperty($builder, 'imagesFailed');
    $imagesFailed->setAccessible(true);
    $pages = Seed::all("SELECT p.title, p.textof FROM learning_htmlpage p ORDER BY p.idPage");
    if (count($pages) !== 2 || $failed !== []) { return json_encode([$failed, count($pages)]); }
    $one = $pages[0]['textof'];
    $two = $pages[1]['textof'];
    $src1 = "/files/common/users/ai-$course-" . $keys[0] . '.jpg';
    $src2 = "/files/common/users/ai-$course-" . $keys[1] . '.jpg';
    if (strpos($one, '<p><img src="' . $src1 . '" alt="Exit &quot;door&quot; &amp; it&#039;s here" style="max-width:100%;height:auto;"></p>') !== 0) { return 'lesson 1 does not start with its picture: ' . substr($one, 0, 250); }
    $at = strpos($one, $src2);
    if ($at === false || $at < strpos($one, 'Second paragraph') || $at > strpos($one, '<h3>Meeting') || strpos($one, '<img') === false) { return 'the second picture is not after the third block: ' . $one; }
    if (substr_count($one, '<img') !== 2 || strpos($one, '<script') !== false || strpos($one, '<b>') !== false) { return 'unexpected markup: ' . $one; }
    if (strpos($two, '<p><img src="/files/common/users/ai-' . $course . '-' . $key2 . '.jpg" alt="Alarms"') !== 0) { return 'lesson 2: ' . substr($two, 0, 250); }
    foreach ([$keys[0], $keys[1], $key2] as $k) {
        $file = _files_ . '/common/users/ai-' . $course . '-' . $k . '.jpg';
        if (!is_file($file) || getimagesize($file)['mime'] !== 'image/jpeg') { return "no file $file"; }
    }

    return strpos($one, 'SECRET LESSON TEXT') !== false && $imagesFailed->getValue($builder) === 0 ? true : 'the lesson text is missing, or the empty place was counted as a failure: ' . $imagesFailed->getValue($builder);
});
check($A, 'a picture that is gone makes the lesson without it, counts it, and the course is still made', function () use ($final, $course, $god, $draftId) {
    exec('rm -rf ' . escapeshellarg(_files_ . '/appLms/coursecreator/' . $draftId));
    Seed::exec('DELETE FROM learning_organization');
    Seed::exec('DELETE FROM learning_htmlpage');
    $builder = new CourseBuilder();
    $m = new ReflectionMethod($builder, 'lessons');
    $m->setAccessible(true);
    $failed = $m->invoke($builder, $course, $final + ['draft_id' => $draftId], $god);
    $pages = Seed::all('SELECT textof FROM learning_htmlpage ORDER BY idPage');
    $imagesFailed = new ReflectionProperty($builder, 'imagesFailed');
    $imagesFailed->setAccessible(true);

    return $failed === [] && count($pages) === 2 && strpos($pages[0]['textof'], '<img') === false && strpos($pages[0]['textof'], 'SECRET LESSON TEXT') !== false && $imagesFailed->getValue($builder) === 3 ? true : json_encode([$failed, count($pages), $imagesFailed->getValue($builder)]);
});
check($A, 'the audit log has counts and titles, never the words, the alt text or the lesson text', function () {
    $log = (string)@file_get_contents(sys_get_temp_dir() . '/cc_audit.log');
    foreach (['course_creator.image_made', 'course_creator.image_uploaded', 'course_creator.image_removed'] as $e) { if (strpos($log, $e) === false) { return "no $e"; } }
    foreach (['green exit door', 'A calm office', 'The exit', 'SECRET', 'Exit \\"door\\"'] as $leak) { if (strpos($log, $leak) !== false) { return "the log holds '$leak'"; } }

    return true;
});
exec('rm -rf ' . escapeshellarg($tmp));
foreach ($servers as $s) { proc_terminate($s); }
finish(__DIR__ . '/out/cc_images_' . getDatabaseDriver() . '.json');
