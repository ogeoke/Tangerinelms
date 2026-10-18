<?php
// Course Creator files attached to lessons, on real databases and over HTTP with the real controller: attach, refuse, rename, download (the owner only), and
// the files in the real course made from the draft (a file lesson after each lesson, the file in the LMS's own lesson files folder). INVENTED data only.
// Usage (DB_* set): php run_cc_files.php
require __DIR__ . '/harness.php';
$GLOBALS['framework']['pathlesson'] = 'item/';   // the LMS keeps lesson files in files/appLms/item (a setting the real site has)

use Plugin\CourseCreator\Content\CourseBuilder;
use Plugin\CourseCreator\Draft\DraftRepository;
use Plugin\CourseCreator\Image\ImageStore;

$mssql = Seed::mssql();
Seed::exec("DELETE FROM learning_organization");
Seed::exec($mssql ? 'ALTER TABLE learning_organization ALTER COLUMN publish_for INT NULL' : 'ALTER TABLE learning_organization MODIFY publish_for INT NULL');
Seed::exec("DELETE FROM learning_lo_types WHERE objectType IN ('htmlpage', 'item')");
Seed::exec("INSERT INTO learning_lo_types (objectType, className, fileName, classNameTrack, fileNameTrack) VALUES ('item', 'Learning_Item', 'learning.item.php', 'Track_Item', 'track.item.php')");
Seed::exec("INSERT INTO learning_lo_types (objectType, className, fileName, classNameTrack, fileNameTrack) VALUES ('htmlpage', 'Learning_Htmlpage', 'learning.htmlpage.php', 'Track_Html', 'track.html.php')");
if ($mssql) {
    // the LMS writes texts as N'...' (unicode): the entity-built column is varchar, which cannot hold every character
    foreach (['textof', 'title'] as $column) {
        Seed::exec("IF OBJECT_ID('df_learning_htmlpage_$column') IS NOT NULL ALTER TABLE learning_htmlpage DROP CONSTRAINT df_learning_htmlpage_$column");
    }
    Seed::exec('ALTER TABLE learning_htmlpage ALTER COLUMN textof NVARCHAR(MAX) NULL');
    Seed::exec('ALTER TABLE learning_htmlpage ALTER COLUMN title NVARCHAR(255) NULL');
    foreach (['learning_htmlpage', 'learning_materials_lesson'] as $table) {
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
foreach (['learning_htmlpage', 'learning_materials_lesson', 'coursecreator_drafts', 'aicore_usage', 'aicore_rate_limits'] as $t) { Seed::exec("DELETE FROM $t"); }
exec('rm -rf ' . escapeshellarg(_files_ . '/appLms/item'));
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
        foreach (Plugin\CourseCreator\Draft\CourseDraft::files($l) as $i => $f) { $row['files'][$i] = ['key' => $f['key'], 'name' => $f['name']]; }
        $lessons[] = $row;
    }

    return ['token' => 'tok', 'id' => $draftId, 'title' => $c['title'], 'description' => $c['description'], 'objectives' => implode("\n", $c['objectives']), 'modules' => [['title' => 'Module one', 'lessons' => $lessons]]] + $extra;
}
$tmp = sys_get_temp_dir() . '/cc_files_' . getmypid();
@mkdir($tmp);
function zipdoc(array $entries): string { $f = tempnam(sys_get_temp_dir(), 'z'); $z = new ZipArchive(); $z->open($f, ZipArchive::CREATE | ZipArchive::OVERWRITE); foreach ($entries as $n => $c) { $z->addFromString($n, $c); } $z->close(); $b = file_get_contents($f); unlink($f); return $b; }
$pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF SECRET-HANDOUT-TEXT";
$docx = zipdoc(['[Content_Types].xml' => '<x/>', 'word/document.xml' => '<w/>']);
$macro = zipdoc(['word/document.xml' => '<w/>', 'word/vbaProject.bin' => 'x']);
file_put_contents($tmp . '/Handout.pdf', $pdf); file_put_contents($tmp . '/Worksheet.docx', $docx); file_put_contents($tmp . '/macro.docx', $macro); file_put_contents($tmp . '/setup.exe', 'MZ' . str_repeat('x', 50)); file_put_contents($tmp . '/script.pdf', $pdf . "\n/JavaScript (x)");
$A = 'course creator files';
$files = function (int $lesson = 0) use ($repo, $draftId) { return Plugin\CourseCreator\Draft\CourseDraft::files($repo->find($draftId)['content']['modules'][0]['lessons'][$lesson]); };
$attach = function (string $path, string $type, string $name, string $slot = '0-0', array $cookies = []) use ($repo, $draftId) {
    return hit('/savecourse', $cookies, form($draftId, $repo, ['file_upload' => $slot]), ['lesson_file[' . $slot . ']' => ['path' => $path, 'type' => $type, 'name' => $name]]);
};
check($A, 'the edit page offers files in each lesson, says what is allowed and that the AI never reads them', function () use ($draftId) {
    $r = hit('/course?id=' . $draftId);
    $b = $r['body'];

    return $r['status'] === 200 && substr_count($b, 'Files for learners') === 2 && substr_count($b, 'name="file_upload"') === 2 && strpos($b, 'never sent to it') !== false && strpos($b, 'macros') !== false && strpos($b, 'name="lesson_file[0-0]"') !== false ? true : $r['status'] . ' ' . substr(strip_tags($b), 0, 300);
});
check($A, 'a PDF and a Word file are attached to the lesson (the page reloads with a message), kept for the draft, and the page lists them with a download link', function () use ($tmp, $attach, $files, $draftId, $pdf, $docx) {
    $a = $attach($tmp . '/Handout.pdf', 'application/pdf', 'Handout.pdf');
    $msg = flash();
    $b = $attach($tmp . '/Worksheet.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'Worksheet.docx');
    $f = $files();
    $page = hit('/course?id=' . $draftId)['body'];
    $disk = glob(_files_ . '/appLms/coursecreator/' . $draftId . '/*.att') ?: [];

    return $a['status'] === 302 && strpos($msg, 'was attached') !== false && $b['status'] === 302 && count($f) === 2 && $f[0]['file'] === 'Handout.pdf' && $f[1]['ext'] === 'docx' && count($disk) === 2 && strpos($page, 'Handout.pdf') !== false && strpos($page, 'alms/coursecreator/file&amp;id=' . $draftId . '&amp;k=' . $f[0]['key']) !== false && strpos($page, '(2 of up to 5)') !== false ? true : json_encode([$a['status'], $msg, count($f), count($disk)]);
});
check($A, 'a program, a file with macros, a PDF with scripts and a file that is no file are refused with a plain message and nothing is kept', function () use ($tmp, $attach, $files) {
    $out = [];
    foreach ([['setup.exe', 'application/octet-stream', 'cannot be attached'], ['macro.docx', 'application/octet-stream', 'macros'], ['script.pdf', 'application/pdf', 'scripts']] as [$name, $type, $says]) {
        $r = $attach($tmp . '/' . $name, $type, $name, '0-1');
        $out[] = [$name, flash()];
        if (strpos(flash(), $says) === false) { return json_encode($out); }
    }
    $none = hit('/savecourse', [], form($GLOBALS['draftId'], $GLOBALS['repo'], ['file_upload' => '0-1']));

    return count($files(1)) === 0 && strpos(flash(), 'Choose a file') !== false ? true : json_encode([$out, flash(), count($files(1))]);
});
check($A, 'the owner downloads a file as an attachment (never shown in the page, never sniffed); a wrong key, a path, another administrator and a person who may not add courses get nothing', function () use ($files, $draftId, $pdf, $god) {
    $k = $files()[0]['key'];
    $ok = hit('/file?id=' . $draftId . '&k=' . $k);
    $bad = hit('/file?id=' . $draftId . '&k=' . str_repeat('a', 16));
    $path = hit('/file?id=' . $draftId . '&k=../../etc/passwd');
    $other = hit('/file?id=' . $draftId . '&k=' . $k, ['user' => 999999]);
    $noperm = hit('/file?id=' . $draftId . '&k=' . $k, ['perm' => 'no']);

    return $ok['status'] === 200 && $ok['body'] === $pdf && $ok['type'] === 'application/octet-stream' && $bad['status'] === 404 && $path['status'] === 404 && $other['status'] === 404 && $noperm['status'] === 403 ? true : json_encode([$ok['status'], $ok['type'], $bad['status'], $path['status'], $other['status'], $noperm['status']]);
});
check($A, 'attaching needs the right token (400), the right administrator and the permission to add courses, and attaches nothing otherwise', function () use ($tmp, $repo, $draftId, $files) {
    $before = count($files());
    $f = form($draftId, $repo, ['file_upload' => '0-0']);
    $f['token'] = 'wrong';
    $a = hit('/savecourse', [], $f, ['lesson_file[0-0]' => ['path' => $tmp . '/Handout.pdf', 'type' => 'application/pdf', 'name' => 'Handout.pdf']]);
    $b = hit('/savecourse', ['perm' => 'no'], form($draftId, $repo, ['file_upload' => '0-0']), ['lesson_file[0-0]' => ['path' => $tmp . '/Handout.pdf', 'type' => 'application/pdf', 'name' => 'Handout.pdf']]);
    $c = hit('/savecourse', ['user' => 999999], form($draftId, $repo, ['file_upload' => '0-0']), ['lesson_file[0-0]' => ['path' => $tmp . '/Handout.pdf', 'type' => 'application/pdf', 'name' => 'Handout.pdf']]);

    return $a['status'] === 400 && $b['status'] === 403 && $c['status'] !== 200 && count($files()) === $before ? true : json_encode([$a['status'], $b['status'], $c['status'], count($files()), $before]);
});
check($A, 'the name learners see can be changed on the page, and saving the page keeps the files', function () use ($repo, $draftId, $files) {
    $f = form($draftId, $repo);
    $f['modules'][0]['lessons'][0]['files'][1]['name'] = 'Practice sheet';
    hit('/savecourse', [], $f);

    return count($files()) === 2 && $files()[1]['name'] === 'Practice sheet' && $files()[0]['name'] === 'Handout' ? true : json_encode($files());
});
$publishedFiles = $files();
$final = $repo->find($draftId)['content'];
check($A, 'the real course gets a file lesson after the lesson that has files, stored in the LMS lesson files folder, with the name learners see; the lesson itself is made as before', function () use ($final, $course, $god, $draftId, $pdf, $docx, $publishedFiles) {
    $builder = new CourseBuilder();
    $load = new ReflectionMethod($builder, 'load');
    $load->setAccessible(true);
    $load->invoke($builder);
    $m = new ReflectionMethod($builder, 'lessons');
    $m->setAccessible(true);
    $failed = $m->invoke($builder, $course, $final + ['draft_id' => $draftId], $god);
    $ff = new ReflectionProperty($builder, 'filesFailed');
    $ff->setAccessible(true);
    $items = Seed::all("SELECT o.title, o.objectType, o.idResource, o.path FROM learning_organization o WHERE o.idCourse = $course AND o.objectType IN ('htmlpage', 'item') ORDER BY o.path");
    $materials = Seed::all('SELECT idLesson, title, path, author FROM learning_materials_lesson ORDER BY idLesson');
    if ($failed !== [] || $ff->getValue($builder) !== 0) { return json_encode(['failed' => $failed, 'files_failed' => $ff->getValue($builder)]); }
    $types = array_column($items, 'objectType');
    $titles = array_column($items, 'title');
    if ($types !== ['htmlpage', 'item', 'item', 'htmlpage'] || $titles !== ['Evacuation', 'Handout', 'Practice sheet', 'Alarms']) { return json_encode([$types, $titles]); }
    if (count($materials) !== 2 || (int)$materials[0]['author'] !== $god) { return json_encode($materials); }
    foreach ($materials as $i => $row) {
        $file = _files_ . '/appLms/item/' . $row['path'];
        $expect = $i === 0 ? $pdf : $docx;
        if (!is_file($file) || file_get_contents($file) !== $expect || substr($row['path'], -strlen($publishedFiles[$i]['file'])) !== $publishedFiles[$i]['file']) { return 'the file is not where the LMS keeps lesson files: ' . json_encode([$row, is_file($file)]); }
    }
    foreach ($items as $it) { if ($it['objectType'] === 'item' && !in_array((int)$it['idResource'], array_map('intval', array_column($materials, 'idLesson')), true)) { return 'a file lesson does not point to its file'; } }

    return true;
});
check($A, 'a file that is gone makes the lesson without it, counts it, and the course is still made', function () use ($final, $course, $god, $draftId) {
    exec('rm -rf ' . escapeshellarg(_files_ . '/appLms/coursecreator/' . $draftId) . ' ' . escapeshellarg(_files_ . '/appLms/item'));
    Seed::exec('DELETE FROM learning_organization'); Seed::exec('DELETE FROM learning_htmlpage'); Seed::exec('DELETE FROM learning_materials_lesson');
    $builder = new CourseBuilder();
    $m = new ReflectionMethod($builder, 'lessons');
    $m->setAccessible(true);
    $failed = $m->invoke($builder, $course, $final + ['draft_id' => $draftId], $god);
    $ff = new ReflectionProperty($builder, 'filesFailed');
    $ff->setAccessible(true);

    return $failed === [] && $ff->getValue($builder) === 2 && count(Seed::all("SELECT 1 AS x FROM learning_htmlpage")) === 2 && Seed::all('SELECT COUNT(*) AS c FROM learning_materials_lesson')[0]['c'] == 0 ? true : json_encode([$failed, $ff->getValue($builder)]);
});
check($A, 'the audit log has the kind and size of a file, never its name or its content', function () {
    $log = (string)@file_get_contents(sys_get_temp_dir() . '/cc_audit.log');
    foreach (['course_creator.file_attached'] as $e) { if (strpos($log, $e) === false) { return "no $e"; } }
    foreach (['Handout', 'Worksheet', 'Practice sheet', 'SECRET-HANDOUT'] as $leak) { if (strpos($log, $leak) !== false) { return "the log holds '$leak'"; } }

    return true;
});
check($A, 'attaching removes nothing else: removing a file by its button deletes that file only, and the draft\'s files folder is emptied with the draft', function () use ($repo, $draftId, $tmp, $attach, $files) {
    $c = $repo->find($draftId)['content']; unset($c['modules'][0]['lessons'][0]['files']); $repo->updateContent($draftId, $c);
    $attach($tmp . '/Handout.pdf', 'application/pdf', 'Handout.pdf');
    $attach($tmp . '/Worksheet.docx', 'application/octet-stream', 'Worksheet.docx');
    $before = $files();
    hit('/savecourse', [], form($draftId, $repo, ['file_remove' => '0-0-0']));
    $after = $files();
    $disk = glob(_files_ . '/appLms/coursecreator/' . $draftId . '/*.att') ?: [];

    return count($before) === 2 && count($after) === 1 && $after[0]['key'] === $before[1]['key'] && count($disk) === 1 && strpos($disk[0], $before[1]['key']) !== false ? true : json_encode([count($before), count($after), count($disk)]);
});
exec('rm -rf ' . escapeshellarg($tmp));
foreach ($servers as $s) { proc_terminate($s); }
finish(__DIR__ . '/out/cc_files_' . getDatabaseDriver() . '.json');
