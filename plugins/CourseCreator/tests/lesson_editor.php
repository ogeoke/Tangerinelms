<?php
// Usage: php plugins/CourseCreator/tests/lesson_editor.php
// What the lesson editor asks of the server (Service\LessonEditor): opening a draft, saving a lesson or the outline with the rev check, the uploads of
// pictures, videos and files, and the serving of a draft's media. In-memory drafts and real files in a temporary folder; no database, no browser.

define('IN_TANGERINE365', 1);
$stub = sys_get_temp_dir() . '/cc_le_stub_' . getmypid();
@mkdir($stub, 0777, true);
file_put_contents($stub . '/get.php', '<?php namespace Tangerine365\lib; class Get { public static $settings = []; public static function sett($k, $d = null) { return array_key_exists($k, self::$settings) ? self::$settings[$k] : $d; } public static function rel_path($x = "") { return ""; } }');
require_once $stub . '/get.php';
$GLOBALS['audit'] = [];
file_put_contents($stub . '/audit.php', '<?php namespace Tangerine365\lib\Audit; class AuditLog { public static function record($a, $e = []) { $GLOBALS["audit"][] = [$a, $e]; return true; } public static function resource($t, $id, $n, $x = []) { return ["type" => $t, "id" => $id, "name" => $n]; } public static function diff($o, $n) { return ["old" => $o, "new" => $n]; } }');
require_once $stub . '/audit.php';
function getCurrentTenantId() { return null; }
function isCloudInstance() { return false; }
foreach (['Plugin\\CourseCreator\\' => __DIR__ . '/../src/', 'Plugin\\KnowledgeAssistant\\Core\\' => __DIR__ . '/../../KnowledgeAssistant/src/Core/'] as $prefix => $dir) {
    spl_autoload_register(static function (string $class) use ($prefix, $dir): void {
        if (strpos($class, $prefix) === 0) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require_once $file;
            }
        }
    });
}

use Tangerine365\lib\Get;
use Plugin\CourseCreator\Draft\DraftRepository;
use Plugin\CourseCreator\Draft\Editor;
use Plugin\CourseCreator\Image\ImageStore;
use Plugin\CourseCreator\Service\LessonEditor;
use Plugin\CourseCreator\Service\RevisionConflict;

class FakeDrafts extends DraftRepository
{
    public $rows = [];

    public function __construct()
    {
    }

    public function find(int $id): ?array
    {
        return isset($this->rows[$id]) ? $this->rows[$id] : null;
    }

    public function updateContent(int $id, array $content): bool
    {
        $this->rows[$id]['content'] = $content;

        return true;
    }
}

$passed = 0;
$failed = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        ++$passed;
    } else {
        ++$failed;
        echo "FAIL: $name" . ($detail !== '' ? " ($detail)" : '') . "\n";
    }
}
function raises(callable $fn, string $class, string $contains = ''): bool
{
    try {
        $fn();
    } catch (\Throwable $e) {
        return $e instanceof $class && ($contains === '' || stripos($e->getMessage(), $contains) !== false);
    }

    return false;
}

$tmp = sys_get_temp_dir() . '/cc_le_' . getmypid();
@mkdir($tmp, 0777, true);
register_shutdown_function(static function () use ($tmp, $stub) {
    exec('rm -rf ' . escapeshellarg($tmp) . ' ' . escapeshellarg($stub));
});
$mp4 = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom" . str_repeat('V', 3000);
$pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF";
function png(int $w, int $h): string
{
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 30, 120, 60));
    ob_start();
    imagepng($im);

    return (string)ob_get_clean();
}
$upload = static function (string $name, string $bytes, int $error = UPLOAD_ERR_OK) use ($tmp): array {
    $path = $tmp . '/up_' . bin2hex(random_bytes(4));
    file_put_contents($path, $bytes);

    return ['name' => $name, 'tmp_name' => $path, 'size' => strlen($bytes), 'error' => $error];
};

$ME = 7;
$drafts = new FakeDrafts();
$images = new ImageStore($tmp . '/d', $tmp . '/p');
$now = 5000000;
$editor = new LessonEditor($drafts, $images, static function () use (&$now) { return $now; });
$text = "## Exits\n\nUse the **nearest** exit.\n\n- walk\n- do not run\n\nMeet at the point.";
$fresh = static function () use ($drafts, $ME, $text): int {
    $id = count($drafts->rows) + 1;
    $drafts->rows[$id] = ['id' => $id, 'course_id' => 0, 'kind' => 'course', 'status' => 'draft', 'created_by' => $ME, 'created_at' => 'now', 'sources' => ['pasted' => true], 'content' => ['title' => 'Safety', 'description' => 'A course.', 'objectives' => ['a', 'b', 'c'], 'modules' => [
        ['title' => 'Module one', 'lessons' => [['title' => 'Evacuation', 'summary' => '', 'body' => $text], ['title' => 'Alarms', 'summary' => '', 'body' => '']]],
        ['title' => 'Module two', 'lessons' => [['title' => 'Fire', 'summary' => '', 'body' => 'x']]],
    ]]];

    return $id;
};

// --- opening
$id = $fresh();
$o = $editor->open($ME, $id);
check('open: the number, the rev, the outline with lesson ids, the limits', $o['id'] === $id && $o['rev'] === 0 && count($o['outline']['modules']) === 2 && Editor::validLessonId($o['outline']['modules'][0]['lessons'][0]['lid']) && $o['limits']['images'] === 30 && $o['limits']['videos'] === 6 && $o['limits']['files'] === 5);
check('open: the lesson ids are kept in the draft, so they are the same next time', $drafts->rows[$id]['content']['modules'][0]['lessons'][0]['lid'] === $o['outline']['modules'][0]['lessons'][0]['lid'] && $editor->open($ME, $id)['outline'] === $o['outline']);
check('open: another administrator\'s draft is not found', raises(function () use ($editor, $id) { $editor->open(99, $id); }, \RuntimeException::class, 'not found') && raises(function () use ($editor) { $editor->open($GLOBALS['ME'], 12345); }, \RuntimeException::class, 'not found'));
$used = $fresh();
$drafts->rows[$used]['status'] = 'used';
$linked = $fresh();
$drafts->rows[$linked]['course_id'] = 5;
$notCourse = $fresh();
$drafts->rows[$notCourse]['kind'] = 'questions';
check('open: a draft that was used, that has a course, or that is not a course draft cannot be edited', raises(function () use ($editor, $used) { $editor->open($GLOBALS['ME'], $used); }, \InvalidArgumentException::class, 'cannot be changed') && raises(function () use ($editor, $linked) { $editor->open($GLOBALS['ME'], $linked); }, \InvalidArgumentException::class) && raises(function () use ($editor, $notCourse) { $editor->open($GLOBALS['ME'], $notCourse); }, \RuntimeException::class, 'not found'));
$lid0 = $o['outline']['modules'][0]['lessons'][0]['lid'];
$lid1 = $o['outline']['modules'][0]['lessons'][1]['lid'];
$lid2 = $o['outline']['modules'][1]['lessons'][0]['lid'];

// --- reading a lesson
$l = $editor->lesson($ME, $id, $lid0);
check('lesson: a text lesson is read as blocks', array_column($l['blocks'], 'type') === ['heading', 'text', 'list', 'text'] && $l['title'] === 'Evacuation' && $l['rev'] === 0 && $l['media'] === ['image' => [], 'video' => [], 'file' => []]);
check('lesson: an unknown lesson is refused', raises(function () use ($editor, $id) { $editor->lesson($GLOBALS['ME'], $id, 'ffffffff'); }, \InvalidArgumentException::class, 'not in the draft'));

// --- saving a lesson
$blocks = $l['blocks'];
$blocks[] = ['type' => 'text', 'html' => 'Added <b>text</b><script>alert(1)</script>'];
$s = $editor->saveLesson($ME, $id, 0, $lid0, 'Evacuation plan', 'How to leave.', $blocks);
check('save lesson: the rev goes up, the blocks are rebuilt, the title and summary are set', $s['rev'] === 1 && $s['title'] === 'Evacuation plan' && $s['summary'] === 'How to leave.' && strpos(json_encode($s['blocks']), 'script') === false && count($s['blocks']) === 5);
check('save lesson: it is in the draft, with the plain text made from the blocks', $drafts->rows[$id]['content']['rev'] === 1 && strpos($drafts->rows[$id]['content']['modules'][0]['lessons'][0]['body'], 'Added text') !== false);
check('save lesson: a rev that is not the draft\'s is refused and changes nothing', raises(function () use ($editor, $id, $lid0, $blocks) { $editor->saveLesson($GLOBALS['ME'], $id, 0, $lid0, 'Overwritten', null, []); }, RevisionConflict::class, 'another window') && $drafts->rows[$id]['content']['modules'][0]['lessons'][0]['title'] === 'Evacuation plan');
check('save lesson: a later rev than the draft\'s is refused too', raises(function () use ($editor, $id, $lid0) { $editor->saveLesson($GLOBALS['ME'], $id, 9, $lid0, null, null, []); }, RevisionConflict::class));
$s2 = $editor->saveLesson($ME, $id, 1, $lid0, null, null, $s['blocks']);
check('save lesson: a title that is not sent is kept; saving again with the new rev works', $s2['rev'] === 2 && $s2['title'] === 'Evacuation plan');
check('save lesson: an unknown lesson, or blocks that are not a list, are handled', raises(function () use ($editor, $id) { $editor->saveLesson($GLOBALS['ME'], $id, 2, 'ffffffff', null, null, []); }, \InvalidArgumentException::class) && $editor->saveLesson($ME, $id, 2, $lid1, null, null, 'junk')['blocks'] === []);
check('save lesson: someone else\'s draft is not found', raises(function () use ($editor, $id, $lid0) { $editor->saveLesson(99, $id, 3, $lid0, null, null, []); }, \RuntimeException::class, 'not found'));

// --- the outline
$rev = Editor::rev($drafts->rows[$id]['content']);
$out = $editor->saveOutline($ME, $id, $rev, ['title' => 'Safety at work', 'modules' => [['title' => 'Only module', 'lessons' => [['lid' => $lid2, 'title' => 'Fire'], ['lid' => $lid0, 'title' => 'Evacuation plan'], ['lid' => '', 'title' => 'New one']]]]]);
check('save outline: the new order, a new lesson with an id, the rev goes up', $out['rev'] === $rev + 1 && $out['outline']['title'] === 'Safety at work' && array_column($out['outline']['modules'][0]['lessons'], 'title') === ['Fire', 'Evacuation plan', 'New one'] && Editor::validLessonId($out['outline']['modules'][0]['lessons'][2]['lid']));
check('save outline: the lesson that was not sent is gone, the ones that were keep their content', Editor::find($drafts->rows[$id]['content'], $lid1) === null && strpos($drafts->rows[$id]['content']['modules'][0]['lessons'][1]['body'], 'Added text') !== false);
check('save outline: a stale rev is refused', raises(function () use ($editor, $id, $rev) { $editor->saveOutline($GLOBALS['ME'], $id, $rev, ['modules' => []]); }, RevisionConflict::class));

// --- uploads: a picture
$id = $fresh();
$lid = $editor->open($ME, $id)['outline']['modules'][0]['lessons'][0]['lid'];
$img = $editor->upload($ME, $id, $lid, 'image', $upload('Front "door" <b>.PNG', png(400, 300)));
check('upload image: a real picture is made a JPEG, kept, listed in the lesson, and the rev goes up', $img['kind'] === 'image' && $img['ext'] === 'jpg' && $img['rev'] === 1 && $images->has($id, $img['key']) && substr((string)$images->read($id, $img['key']), 0, 3) === "\xFF\xD8\xFF" && $editor->lesson($ME, $id, $lid)['media']['image'][0]['key'] === $img['key']);
check('upload image: the name the author\'s computer gave is made safe', strpos($img['name'], '<') === false && strpos($img['name'], '"') === false);
check('upload image: a text file called .png, a tiny picture and a huge file are refused', raises(function () use ($editor, $id, $lid, $upload) { $editor->upload($GLOBALS['ME'], $id, $lid, 'image', $upload('a.png', 'not a picture at all')); }, \InvalidArgumentException::class, 'Only PNG') && raises(function () use ($editor, $id, $lid, $upload) { $editor->upload($GLOBALS['ME'], $id, $lid, 'image', $upload('a.png', png(10, 10))); }, \InvalidArgumentException::class, 'too small') && raises(function () use ($editor, $id, $lid, $upload) { $editor->upload($GLOBALS['ME'], $id, $lid, 'image', $upload('a.png', str_repeat('x', 8000100))); }, \InvalidArgumentException::class, 'up to 8 MB'));
check('upload image: a refused picture leaves nothing in the draft or the store', count($editor->lesson($ME, $id, $lid)['media']['image']) === 1 && count(glob($tmp . '/d/' . $id . '/*')) === 1);
for ($i = 1; $i < LessonEditor::MAX_IMAGES; ++$i) {
    $editor->upload($ME, $id, $lid, 'image', $upload('p.png', png(64, 64)));
}
check('upload image: a lesson has at most 30 pictures', raises(function () use ($editor, $id, $lid, $upload) { $editor->upload($GLOBALS['ME'], $id, $lid, 'image', $upload('p.png', png(64, 64))); }, \InvalidArgumentException::class, 'up to 30'));

// --- a video
$id = $fresh();
$lid = $editor->open($ME, $id)['outline']['modules'][0]['lessons'][0]['lid'];
$v = $editor->upload($ME, $id, $lid, 'video', $upload('Safety tour.mp4', $mp4));
check('upload video: an MP4 is kept as a copy, listed with its kind and size', $v['kind'] === 'video' && $v['ext'] === 'mp4' && $v['size'] === strlen($mp4) && md5_file($images->videoPath($id, $v['key'], 'mp4')) === md5($mp4) && $editor->lesson($ME, $id, $lid)['media']['video'][0]['name'] === 'Safety tour');
check('upload video: a program, a web page and a wrongly named file are refused', raises(function () use ($editor, $id, $lid, $upload) { $editor->upload($GLOBALS['ME'], $id, $lid, 'video', $upload('a.exe', 'MZ' . str_repeat('x', 100))); }, \InvalidArgumentException::class, 'MP4 and WebM') && raises(function () use ($editor, $id, $lid, $upload) { $editor->upload($GLOBALS['ME'], $id, $lid, 'video', $upload('a.mp4', '<html></html>')); }, \InvalidArgumentException::class, 'not an MP4'));
Get::$settings['coursecreator_max_video_mb'] = '1';
check('upload video: the platform\'s size setting is honoured', raises(function () use ($editor, $id, $lid, $upload, $mp4) { $editor->upload($GLOBALS['ME'], $id, $lid, 'video', $upload('big.mp4', $mp4 . str_repeat('V', 1100000))); }, \InvalidArgumentException::class, 'larger than 1 MB') && LessonEditor::maxVideoBytes() <= 1048576);
Get::$settings = [];
check('upload video: a silly setting is brought back to the hard limit of 500 MB (or the server\'s own)', (function () {
    Get::$settings['coursecreator_max_video_mb'] = '99999';
    $max = LessonEditor::maxVideoBytes();
    Get::$settings = [];

    return $max <= 500 * 1048576;
})());
foreach ([UPLOAD_ERR_INI_SIZE => 'larger than this server accepts', UPLOAD_ERR_PARTIAL => 'interrupted', UPLOAD_ERR_NO_FILE => 'No file was sent'] as $code => $words) {
    check("upload: the PHP upload error $code gives a plain sentence", raises(function () use ($editor, $id, $lid, $code) { $editor->upload($GLOBALS['ME'], $id, $lid, 'video', ['name' => 'a.mp4', 'tmp_name' => '', 'size' => 0, 'error' => $code]); }, \InvalidArgumentException::class, $words));
}
for ($i = 1; $i < LessonEditor::MAX_VIDEOS; ++$i) {
    $editor->upload($ME, $id, $lid, 'video', $upload('v.mp4', $mp4));
}
check('upload video: a lesson has at most 6 videos', raises(function () use ($editor, $id, $lid, $upload, $mp4) { $editor->upload($GLOBALS['ME'], $id, $lid, 'video', $upload('v.mp4', $mp4)); }, \InvalidArgumentException::class, 'up to 6'));

// --- the most one draft may hold
$id = $fresh();
$lid = $editor->open($ME, $id)['outline']['modules'][0]['lessons'][0]['lid'];
$full = $drafts->rows[$id]['content'];
$full['modules'][0]['lessons'][0]['videos'] = [['key' => '9999999999999999', 'name' => 'big', 'ext' => 'mp4', 'size' => LessonEditor::MAX_DRAFT_BYTES - 1000, 'orphan_since' => 0]];
$drafts->rows[$id]['content'] = $full;
check('upload: a draft that holds as much as one may refuses more, in plain words, and keeps nothing', raises(function () use ($editor, $id, $lid, $upload, $pdf) { $editor->upload($GLOBALS['ME'], $id, $lid, 'file', array_merge($upload('over.pdf', str_repeat('x', 100) . $pdf), ['size' => 5000])); }, \InvalidArgumentException::class, 'as many uploaded') && count(glob($tmp . '/d/' . $id . '/*')) === 0);
$small = $editor->upload($ME, $id, $lid, 'file', $upload('fits.pdf', $pdf));
check('upload: a file that still fits is taken', $small['kind'] === 'file');

// --- a file
$id = $fresh();
$lid = $editor->open($ME, $id)['outline']['modules'][0]['lessons'][0]['lid'];
$f = $editor->upload($ME, $id, $lid, 'file', $upload('Handout.PDF', $pdf));
check('upload file: a real PDF is kept and listed', $f['kind'] === 'file' && $f['ext'] === 'pdf' && $images->readFile($id, $f['key']) === $pdf && $editor->lesson($ME, $id, $lid)['media']['file'][0]['ext'] === 'pdf');
check('upload file: a program or a file that is not what its name says is refused', raises(function () use ($editor, $id, $lid, $upload) { $editor->upload($GLOBALS['ME'], $id, $lid, 'file', $upload('setup.exe', 'MZ')); }, \InvalidArgumentException::class) && raises(function () use ($editor, $id, $lid, $upload) { $editor->upload($GLOBALS['ME'], $id, $lid, 'file', $upload('fake.pdf', 'MZ' . str_repeat('x', 50))); }, \InvalidArgumentException::class, 'not a PDF'));
Get::$settings['file_upload_whitelist'] = 'docx,xlsx';
check('upload file: the site\'s own list of accepted upload types is honoured', raises(function () use ($editor, $id, $lid, $upload, $pdf) { $editor->upload($GLOBALS['ME'], $id, $lid, 'file', $upload('again.pdf', $pdf)); }, \InvalidArgumentException::class, 'does not accept'));
Get::$settings = ['coursecreator_max_files' => '1'];
check('upload file: the platform\'s number of files per lesson is honoured', raises(function () use ($editor, $id, $lid, $upload, $pdf) { $editor->upload($GLOBALS['ME'], $id, $lid, 'file', $upload('again.pdf', $pdf)); }, \InvalidArgumentException::class, 'up to 1'));
Get::$settings = [];
check('upload: another kind, an unknown lesson and someone else\'s draft are refused', raises(function () use ($editor, $id, $lid, $upload) { $editor->upload($GLOBALS['ME'], $id, $lid, 'script', $upload('a.php', '<?php')); }, \InvalidArgumentException::class, 'cannot be added') && raises(function () use ($editor, $id, $upload, $pdf) { $editor->upload($GLOBALS['ME'], $id, 'ffffffff', 'file', $upload('a.pdf', $pdf)); }, \InvalidArgumentException::class, 'not in the draft') && raises(function () use ($editor, $id, $lid, $upload, $pdf) { $editor->upload(99, $id, $lid, 'file', $upload('a.pdf', $pdf)); }, \RuntimeException::class, 'not found'));
check('upload: the audit says what and how big, never the name of the file', (function () {
    $events = array_map(static function ($a) { return json_encode($a[1]); }, $GLOBALS['audit']);
    $all = implode("\n", $events);

    return strpos($all, 'course_creator.image_uploaded') !== false && strpos($all, 'course_creator.video_uploaded') !== false && strpos($all, 'course_creator.file_attached') !== false && strpos($all, 'Handout') === false && strpos($all, 'Safety tour') === false && strpos($all, 'door') === false;
})());

// --- serving media to the author
$id = $fresh();
$lid = $editor->open($ME, $id)['outline']['modules'][0]['lessons'][0]['lid'];
$i1 = $editor->upload($ME, $id, $lid, 'image', $upload('a.png', png(200, 100)));
$v1 = $editor->upload($ME, $id, $lid, 'video', $upload('a.webm', "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\x82\x84webm\x42\x87\x81\x04" . str_repeat("\0", 500)));
$f1 = $editor->upload($ME, $id, $lid, 'file', $upload('d.pdf', $pdf));
$m = $editor->media($ME, $id, 'image', $i1['key']);
check('media: a picture of the draft is served as a JPEG', $m['mime'] === 'image/jpeg' && substr($m['bytes'], 0, 3) === "\xFF\xD8\xFF");
$m = $editor->media($ME, $id, 'video', $v1['key']);
check('media: a video is served from its file, with its type', $v1['ext'] === 'webm' && $m['mime'] === 'video/webm' && is_file($m['path']));
$m = $editor->media($ME, $id, 'file', $f1['key']);
check('media: a file is served with its own name', $m['bytes'] === $pdf && $m['name'] === 'd.pdf');
check('media: a key the draft does not list, a key of another kind, a bad key and another administrator get nothing', $editor->media($ME, $id, 'image', 'ffffffffffffffff') === null && $editor->media($ME, $id, 'video', $i1['key']) === null && $editor->media($ME, $id, 'image', '../../etc/passwd') === null && $editor->media($ME, $id, 'script', $i1['key']) === null && raises(function () use ($editor, $id, $i1) { $editor->media(99, $id, 'image', $i1['key']); }, \RuntimeException::class));
$stray = ImageStore::newKey();
$images->put($id, $stray, 'STRAY-PICTURE');
$images->putFile($id, $stray, 'STRAY-FILE');
$images->putVideo($id, $stray, 'mp4', $tmp . '/up_' . bin2hex(random_bytes(1)) === '' ? '' : $upload('s.mp4', $mp4)['tmp_name']);
check('media: a file that is in the draft\'s folder but not listed in any lesson is not served (nothing is served by guessing a key)', $editor->media($ME, $id, 'image', $stray) === null && $editor->media($ME, $id, 'file', $stray) === null && $editor->media($ME, $id, 'video', $stray) === null);
$other = $fresh();
check('media: a key of another draft is not served', $editor->media($ME, $other, 'image', $i1['key']) === null);

// --- the preview, and what the editor's saves do to unused media
$bl = [['id' => 'c0000001', 'type' => 'heading', 'text' => 'Tour'], ['id' => 'c0000002', 'type' => 'image', 'key' => $i1['key'], 'alt' => 'x'], ['id' => 'c0000003', 'type' => 'video', 'source' => 'upload', 'key' => $v1['key']], ['id' => 'c0000004', 'type' => 'text', 'html' => '']];
$saved = $editor->saveLesson($ME, $id, Editor::rev($drafts->rows[$id]['content']), $lid, null, null, $bl);
$html = $editor->preview($ME, $id, $lid, static function (string $kind, string $key): ?string { return '/m/' . $kind . '/' . $key; });
check('preview: the saved blocks as the page, with the addresses the caller gives; an empty block is left out', strpos($html, '<h2 class="cc-h">Tour</h2>') !== false && strpos($html, 'src="/m/image/' . $i1['key'] . '"') !== false && strpos($html, 'src="/m/video/' . $v1['key'] . '"') !== false && substr_count($html, 'class="cc-p"') === 0);
check('save lesson: a picture and a file that a block uses are kept; the file nobody uses is marked, not removed', $images->has($id, $i1['key']) && $images->readFile($id, $f1['key']) !== null);
$now += Editor::ORPHAN_SECONDS + 5;
$saved = $editor->saveLesson($ME, $id, $saved['rev'], $lid, null, null, $bl);
check('save lesson: after fifteen minutes the file nobody uses is removed from the lesson and from the store', $images->readFile($id, $f1['key']) === null && $editor->lesson($ME, $id, $lid)['media']['file'] === [] && $images->has($id, $i1['key']) && $images->videoPath($id, $v1['key'], 'webm') !== null);
$saved = $editor->saveLesson($ME, $id, $saved['rev'], $lid, null, null, [['id' => 'c0000001', 'type' => 'heading', 'text' => 'Tour']]);
$now += Editor::ORPHAN_SECONDS + 5;
$saved = $editor->saveLesson($ME, $id, $saved['rev'], $lid, null, null, [['id' => 'c0000001', 'type' => 'heading', 'text' => 'Tour']]);
check('save lesson: a picture and a video the blocks stopped using are removed after the same time', !$images->has($id, $i1['key']) && $images->videoPath($id, $v1['key'], 'webm') === null);
$gone = $fresh();
$glid = $editor->open($ME, $gone)['outline']['modules'][0]['lessons'][0]['lid'];
$gi = $editor->upload($ME, $gone, $glid, 'image', $upload('a.png', png(100, 100)));
$editor->saveOutline($ME, $gone, Editor::rev($drafts->rows[$gone]['content']), ['modules' => [['title' => 'M', 'lessons' => [['lid' => $editor->open($ME, $gone)['outline']['modules'][1]['lessons'][0]['lid'], 'title' => 'Fire']]]]]);
check('save outline: removing a lesson deletes its pictures from the store', !$images->has($gone, $gi['key']));

echo $failed === 0 ? "all lesson editor checks passed ($passed)\n" : "$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
