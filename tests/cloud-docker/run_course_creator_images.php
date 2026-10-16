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
    ['title' => 'Evacuation', 'summary' => 'How to leave the building.', 'body' => 'SECRET LESSON TEXT: the keypad code is 1234. ' . str_repeat('Leave by the nearest exit. ', 4)],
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
/** the form the browser sends for the draft as it is saved */
function form(int $draftId, DraftRepository $repo, array $extra = []): array
{
    $c = $repo->find($draftId)['content'];
    $lessons = [];
    foreach ($c['modules'][0]['lessons'] as $l) {
        $row = ['title' => $l['title'], 'summary' => $l['summary'], 'body' => $l['body']];
        if (!empty($l['image'])) { $row += ['image_key' => $l['image']['key'], 'image_alt' => $l['image']['alt'], 'image_subject' => $l['image']['subject'], 'image_source' => $l['image']['source']]; }
        $lessons[] = $row;
    }

    return ['token' => 'tok', 'id' => $draftId, 'title' => $c['title'], 'description' => $c['description'], 'objectives' => implode("\n", $c['objectives']), 'modules' => [['title' => 'Module one', 'lessons' => $lessons]]] + $extra;
}
$lessonImage = function (int $n) use ($repo, $draftId) { return $repo->find($draftId)['content']['modules'][0]['lessons'][$n]['image'] ?? null; };
$dir = _files_ . '/appLms/coursecreator/' . $draftId;
$A = 'course creator pictures';

check($A, 'the edit page offers a picture box in each lesson, says what is sent to the picture service, and takes file uploads', function () use ($draftId) {
    $r = hit('/course?id=' . $draftId);
    $b = $r['body'];

    return $r['status'] === 200 && substr_count($b, 'Picture for this lesson') === 2 && substr_count($b, 'name="image_make"') === 2 && substr_count($b, 'type="file"') === 2 && strpos($b, 'enctype="multipart/form-data"') !== false
        && strpos($b, 'not the lesson text') !== false ? true : $r['status'] . ' ' . substr(strip_tags($b), 0, 300);
});
check($A, 'nothing is made with a wrong token (400)', function () use ($repo, $draftId, $lessonImage) {
    $f = form($draftId, $repo, ['image_make' => '0-0']);
    $f['token'] = 'wrong';
    $r = hit('/savecourse', [], $f);

    return $r['status'] === 400 && $lessonImage(0) === null && !file_exists(sys_get_temp_dir() . '/img_upstream.log') ? true : $r['status'];
});
check($A, 'an administrator who may not add courses cannot make a picture (the page refuses)', function () use ($repo, $draftId, $lessonImage) {
    $r = hit('/savecourse', ['perm' => 'no'], form($draftId, $repo, ['image_make' => '0-0']));

    return $lessonImage(0) === null && !file_exists(sys_get_temp_dir() . '/img_upstream.log') && $r['status'] !== 200 || strpos($r['body'], 'denied') !== false ? true : $r['status'];
});
check($A, 'Make a picture: the picture service gets the author\'s words and the lesson title, never the lesson text; the picture is a JPEG kept for the draft', function () use ($repo, $draftId, $lessonImage, $dir) {
    $f = form($draftId, $repo, ['image_make' => '0-0']);
    $f['modules'][0]['lessons'][0]['image_subject'] = 'People leaving through a green exit door';
    $r = hit('/savecourse', [], $f);
    $img = $lessonImage(0);
    $log = (string)@file_get_contents(sys_get_temp_dir() . '/img_upstream.log');
    $file = $img ? $dir . '/' . $img['key'] . '.jpg' : '';

    return $r['status'] === 302 && strpos($r['location'], 'coursecreator/course') !== false && $img && $img['source'] === 'ai' && is_file($file) && getimagesize($file)['mime'] === 'image/jpeg'
        && substr_count($log, "\n") === 1 && strpos($log, 'green exit door') !== false && strpos($log, 'Evacuation') !== false && strpos($log, 'SECRET') === false && strpos($log, '1234') === false && strpos($log, '"size":"1536x1024"') !== false
        && $img['alt'] === 'People leaving through a green exit door' ? true : json_encode([$r['status'], $r['location'], $img, substr($log, 0, 400)]);
});
check($A, 'the picture counts in the monthly usage as the plugin\'s picture tokens, without any text', function () {
    $rows = Seed::all("SELECT plugin, kind, tokens FROM aicore_usage");

    return count($rows) === 1 && $rows[0]['plugin'] === 'coursecreator' && $rows[0]['kind'] === 'image' && (int)$rows[0]['tokens'] === 777 ? true : json_encode($rows);
});
check($A, 'the page shows the picture through the plugin; the owner gets the JPEG, a draft\'s picture is not at a public address', function () use ($draftId, $lessonImage, $dir) {
    $img = $lessonImage(0);
    $page = hit('/course?id=' . $draftId);
    $r = hit('/image?id=' . $draftId . '&k=' . $img['key']);

    return strpos($page['body'], 'alms/coursecreator/image&amp;id=' . $draftId . '&amp;k=' . $img['key']) !== false && strpos($page['body'], 'Made by AI') !== false && $r['status'] === 200 && $r['type'] === 'image/jpeg' && getimagesizefromstring($r['body'])['mime'] === 'image/jpeg' ? true : json_encode([$r['status'], $r['type']]);
});
check($A, 'another administrator, a key the draft does not use, a made-up key and a path trick get 404 and no file', function () use ($draftId, $lessonImage, $dir) {
    $img = $lessonImage(0);
    $stray = bin2hex(random_bytes(8));
    file_put_contents($dir . '/' . $stray . '.jpg', 'LEFTOVER');
    $out = [hit('/image?id=' . $draftId . '&k=' . $img['key'], ['user' => 999999]), hit('/image?id=' . $draftId . '&k=' . $stray), hit('/image?id=' . $draftId . '&k=' . bin2hex(random_bytes(8))), hit('/image?id=' . $draftId . '&k=' . rawurlencode('../../../etc/passwd')), hit('/image?id=999999&k=' . $img['key'])];
    @unlink($dir . '/' . $stray . '.jpg');

    return array_column($out, 'status') === [404, 404, 404, 404, 404] && strpos(implode('', array_column($out, 'body')), 'LEFTOVER') === false && strpos(implode('', array_column($out, 'body')), 'root:') === false ? true : json_encode(array_column($out, 'status'));
});
check($A, 'another administrator cannot make, upload to or remove the picture of this draft', function () use ($repo, $draftId, $lessonImage) {
    $before = $lessonImage(0);
    @unlink(sys_get_temp_dir() . '/img_upstream.log');
    $f = form($draftId, $repo, ['image_remove' => '0-0']);
    hit('/savecourse', ['user' => 999999], $f);
    $f = form($draftId, $repo, ['image_make' => '0-0']);
    hit('/savecourse', ['user' => 999999], $f);

    return $lessonImage(0) === $before && !file_exists(sys_get_temp_dir() . '/img_upstream.log') ? true : 'it changed';
});
check($A, 'Make another picture: the new one replaces the old, and the old file is gone', function () use ($repo, $draftId, $lessonImage, $dir) {
    $old = $lessonImage(0);
    $f = form($draftId, $repo, ['image_make' => '0-0']);
    $f['modules'][0]['lessons'][0]['image_subject'] = 'A calm office';
    $f['modules'][0]['lessons'][0]['image_alt'] = 'An office with an exit sign';
    $r = hit('/savecourse', [], $f);
    $new = $lessonImage(0);

    return $r['status'] === 302 && $new['key'] !== $old['key'] && is_file($dir . '/' . $new['key'] . '.jpg') && !is_file($dir . '/' . $old['key'] . '.jpg') && $new['alt'] === 'An office with an exit sign' && count(glob($dir . '/*.jpg')) === 1 ? true : json_encode([$old, $new]);
});
check($A, 'a refusal by the picture service is shown in plain words and the picture stays', function () use ($repo, $draftId, $lessonImage) {
    $before = $lessonImage(0);
    $f = form($draftId, $repo, ['image_make' => '0-0']);
    $f['modules'][0]['lessons'][0]['image_subject'] = 'REFUSE this';
    $r = hit('/savecourse', [], $f);

    return $lessonImage(0)['key'] === $before['key'] && strpos(flash(), 'Change the description') !== false ? true : json_encode([$r['status'], flash()]);
});
check($A, 'bytes that are not a picture are refused and the picture stays', function () use ($repo, $draftId, $lessonImage, $dir) {
    $before = $lessonImage(0);
    $f = form($draftId, $repo, ['image_make' => '0-0']);
    $f['modules'][0]['lessons'][0]['image_subject'] = 'BROKEN';
    $r = hit('/savecourse', [], $f);

    return $lessonImage(0)['key'] === $before['key'] && count(glob($dir . '/*.jpg')) === 1 && $r['status'] === 302 ? true : json_encode([$r['status'], $lessonImage(0)]);
});
$tmp = sys_get_temp_dir() . '/img_up_' . getmypid();
@mkdir($tmp);
$im = imagecreatetruecolor(900, 500); imagefill($im, 0, 0, imagecolorallocate($im, 200, 60, 60));
imagepng($im, $tmp . '/mine.png');
file_put_contents($tmp . '/evil.png', '<?php system("id"); ?>');
file_put_contents($tmp . '/evil.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
check($A, 'Use my own picture: a real PNG is accepted, drawn again as a JPEG and set on the lesson', function () use ($repo, $draftId, $lessonImage, $dir, $tmp) {
    $f = form($draftId, $repo, ['image_upload' => '1-0'] );
    unset($f['image_upload']);
    $f['image_upload'] = '0-1';
    $f['modules'][0]['lessons'][1]['image_alt'] = 'The alarm panel';
    $r = hit('/savecourse', [], $f, ['image_file[0-1]' => ['path' => $tmp . '/mine.png', 'type' => 'image/png', 'name' => 'mine.png']]);
    $img = $lessonImage(1);

    return $r['status'] === 302 && $img && $img['source'] === 'upload' && $img['alt'] === 'The alarm panel' && is_file($dir . '/' . $img['key'] . '.jpg') && getimagesize($dir . '/' . $img['key'] . '.jpg')['mime'] === 'image/jpeg' && count(glob($dir . '/*.jpg')) === 2 ? true : json_encode([$r['status'], $r['location'], $img]);
});
check($A, 'a file that only has a picture\'s name (a PHP file called .png, an SVG with a script) is refused and nothing is kept', function () use ($repo, $draftId, $lessonImage, $dir, $tmp) {
    $before = $lessonImage(1);
    $out = [];
    foreach ([['evil.png', 'image/png'], ['evil.svg', 'image/svg+xml']] as [$name, $type]) {
        $f = form($draftId, $repo, ['image_upload' => '0-1']);
        $out[] = hit('/savecourse', [], $f, ['image_file[0-1]' => ['path' => $tmp . '/' . $name, 'type' => $type, 'name' => $name]]);
    }
    $all = glob($dir . '/*');
    $bad = array_filter($all, function ($f) { return strpos((string)file_get_contents($f), '<?php') !== false || strpos((string)file_get_contents($f), '<svg') !== false; });

    return $lessonImage(1)['key'] === $before['key'] && !$bad && count($all) === 2 && strpos(flash(), 'PNG, JPEG or WebP') !== false ? true : json_encode([$out[0]['location'], count($all)]);
});
check($A, 'Use this file with no file chosen is a plain message', function () use ($repo, $draftId) {
    $r = hit('/savecourse', [], form($draftId, $repo, ['image_upload' => '0-0']));

    return strpos(flash(), 'Choose a picture file first') !== false ? true : flash();
});
check($A, 'Remove the picture: gone from the lesson and from the disk', function () use ($repo, $draftId, $lessonImage, $dir) {
    $old = $lessonImage(1);
    $r = hit('/savecourse', [], form($draftId, $repo, ['image_remove' => '0-1']));

    return $r['status'] === 302 && $lessonImage(1) === null && !is_file($dir . '/' . $old['key'] . '.jpg') && count(glob($dir . '/*.jpg')) === 1 ? true : json_encode([$r['status'], count(glob($dir . '/*.jpg'))]);
});
check($A, 'saving without the picture\'s hidden fields drops the picture and its file (a lesson that no longer has it)', function () use ($repo, $draftId, $lessonImage, $dir) {
    $f = form($draftId, $repo);
    unset($f['modules'][0]['lessons'][0]['image_key']);
    hit('/savecourse', [], $f);

    return $lessonImage(0) === null && count(glob($dir . '/*.jpg')) === 0 ? true : json_encode([$lessonImage(0), count(glob($dir . '/*.jpg'))]);
});
check($A, 'a form that names a file that is not this draft\'s picture changes nothing', function () use ($repo, $draftId, $lessonImage, $dir) {
    $f = form($draftId, $repo);
    $f['modules'][0]['lessons'][0]['image_key'] = '0123456789abcdef';
    $f['modules'][0]['lessons'][1]['image_key'] = '../../x';
    hit('/savecourse', [], $f);

    return $lessonImage(0) === null && $lessonImage(1) === null ? true : 'a lesson took a key that is not the draft\'s';
});
check($A, 'with pictures switched off, the page offers no AI picture, only the upload, and a request to make one is refused', function () use ($repo, $draftId, $lessonImage) {
    $page = hit('/course?id=' . $draftId, ['images' => 'off']);
    @unlink(sys_get_temp_dir() . '/img_upstream.log');
    $r = hit('/savecourse', ['images' => 'off'], form($draftId, $repo, ['image_make' => '0-0']));

    return substr_count($page['body'], 'name="image_make"') === 0 && substr_count($page['body'], 'type="file"') === 2 && $lessonImage(0) === null && !file_exists(sys_get_temp_dir() . '/img_upstream.log') && strpos(flash(), 'switched off') !== false ? true : json_encode([flash()]);
});
check($A, 'with no picture service set, the page says so and still takes an upload', function () use ($draftId) {
    $page = hit('/course?id=' . $draftId, ['noservice' => '1']);

    return substr_count($page['body'], 'name="image_make"') === 0 && strpos($page['body'], 'AI pictures are not available') !== false && substr_count($page['body'], 'type="file"') === 2 ? true : substr(strip_tags($page['body']), 0, 300);
});

// ---- the course made from the draft carries the picture in the lesson page
$f = form($draftId, $repo, ['image_make' => '0-0']);
$f['modules'][0]['lessons'][0]['image_subject'] = 'The exit';
$f['modules'][0]['lessons'][0]['image_alt'] = "Exit \"door\" <b>& it's here";
hit('/savecourse', [], $f);
$f = form($draftId, $repo, ['image_upload' => '0-1']);
hit('/savecourse', [], $f, ['image_file[0-1]' => ['path' => $tmp . '/mine.png', 'type' => 'image/png', 'name' => 'mine.png']]);
$final = $repo->find($draftId)['content'];
$keys = [$final['modules'][0]['lessons'][0]['image']['key'] ?? null, $final['modules'][0]['lessons'][1]['image']['key'] ?? null];
check($A, 'the lessons of the real course get their picture at the top of the page, with the alt text escaped, and the files are copied for the course', function () use ($final, $course, $god, $draftId, $keys, $mssql) {
    $builder = new CourseBuilder();
    $load = new ReflectionMethod($builder, 'load');
    $load->setAccessible(true);
    $load->invoke($builder);
    $m = new ReflectionMethod($builder, 'lessons');
    $m->setAccessible(true);
    $failed = $m->invoke($builder, $course, $final + ['draft_id' => $draftId], $god);
    $pages = Seed::all("SELECT p.title, p.textof FROM learning_htmlpage p ORDER BY p.idPage");
    if (count($pages) !== 2 || $failed !== []) { return json_encode([$failed, count($pages)]); }
    $one = $pages[0]['textof'];
    $two = $pages[1]['textof'];
    $src1 = "/files/common/users/ai-$course-" . $keys[0] . '.jpg';
    $alt = $mssql ? str_replace('\\\\', '\\', $one) : $one;
    if (strpos($one, '<p><img src="' . $src1 . '" alt="Exit &quot;door&quot; &amp; it&#039;s here" style="max-width:100%;height:auto;"></p><h3>') === false && strpos($one, '<p><img src="' . $src1 . '"') !== 0) { return 'lesson 1: ' . substr($one, 0, 250); }
    if (strpos($two, '<p><img src="/files/common/users/ai-' . $course . '-' . $keys[1] . '.jpg" alt="Alarms"') !== 0) { return 'lesson 2: ' . substr($two, 0, 250); }
    foreach ($keys as $k) {
        $file = _files_ . '/common/users/ai-' . $course . '-' . $k . '.jpg';
        if (!is_file($file) || getimagesize($file)['mime'] !== 'image/jpeg') { return "no file $file"; }
    }
    if (strpos($one, '<script') !== false || strpos($one, '<b>') !== false) { return 'unescaped markup'; }

    return strpos($one, 'SECRET LESSON TEXT') !== false ? true : 'the lesson text is missing';
});
check($A, 'a picture that is gone makes the lesson without it (and the course is still made)', function () use ($final, $course, $god, $draftId, $keys) {
    exec('rm -rf ' . escapeshellarg(_files_ . '/appLms/coursecreator/' . $draftId));
    Seed::exec('DELETE FROM learning_organization');
    Seed::exec('DELETE FROM learning_htmlpage');
    $builder = new CourseBuilder();
    $load = new ReflectionMethod($builder, 'load');
    $load->setAccessible(true);
    $load->invoke($builder);
    $m = new ReflectionMethod($builder, 'lessons');
    $m->setAccessible(true);
    $failed = $m->invoke($builder, $course, $final + ['draft_id' => $draftId], $god);
    $pages = Seed::all('SELECT textof FROM learning_htmlpage ORDER BY idPage');
    $imagesFailed = new ReflectionProperty($builder, 'imagesFailed');
    $imagesFailed->setAccessible(true);

    return $failed === [] && count($pages) === 2 && strpos($pages[0]['textof'], '<img') === false && strpos($pages[0]['textof'], 'SECRET LESSON TEXT') !== false && $imagesFailed->getValue($builder) === 2 ? true : json_encode([$failed, count($pages), $imagesFailed->getValue($builder)]);
});
check($A, 'the audit log has counts and titles, never the words, the alt text or the lesson text', function () {
    $log = (string)@file_get_contents(sys_get_temp_dir() . '/cc_audit.log');
    foreach (['course_creator.image_made', 'course_creator.image_uploaded', 'course_creator.image_removed'] as $e) { if (strpos($log, $e) === false) { return "no $e"; } }
    foreach (['green exit door', 'A calm office', 'The alarm panel', 'SECRET', 'Exit \\"door\\"'] as $leak) { if (strpos($log, $leak) !== false) { return "the log holds '$leak'"; } }

    return true;
});
exec('rm -rf ' . escapeshellarg($tmp));
foreach ($servers as $s) { proc_terminate($s); }
finish(__DIR__ . '/out/cc_images_' . getDatabaseDriver() . '.json');
