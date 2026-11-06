<?php
// Usage: php plugins/CourseCreator/tests/blocks_integration.php
// Lessons made of blocks, end to end without the LMS: the addresses the course builder gives their pictures and videos, and a real SCORM package made from
// them (the zip is opened and read). Real files in a temporary folder; no database, no browser.

define('IN_TANGERINE365', 1);
spl_autoload_register(static function (string $class): void {
    $prefix = 'Plugin\\CourseCreator\\';
    if (strpos($class, $prefix) === 0) {
        $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});
if (!class_exists('SqlRepositoryStub')) {
    // CourseBuilder extends the engine's SqlRepository: a stand-in for this test (the builder's own database part is tested elsewhere)
    spl_autoload_register(static function (string $class): void {
        if ($class === 'Plugin\\KnowledgeAssistant\\Core\\Support\\SqlRepository') {
            eval('namespace Plugin\\KnowledgeAssistant\\Core\\Support; abstract class SqlRepository { protected function q($v) { return "\'" . addslashes((string)$v) . "\'"; } protected function row($sql) { return null; } protected function rows($sql) { return []; } }');
        }
    });
}

use Plugin\CourseCreator\Blocks\Blocks;
use Plugin\CourseCreator\Content\CourseBuilder;
use Plugin\CourseCreator\Draft\Editor;
use Plugin\CourseCreator\Export\ScormExport;
use Plugin\CourseCreator\Image\ImageStore;
use Plugin\CourseCreator\Scorm\Service\LessonsPackager;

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

$tmp = sys_get_temp_dir() . '/cc_int_' . getmypid();
@mkdir($tmp, 0777, true);
register_shutdown_function(static function () use ($tmp) {
    exec('rm -rf ' . escapeshellarg($tmp));
});
$K = ['img' => '1111111111111111', 'vid' => '2222222222222222', 'pdf' => '3333333333333333', 'doc' => '4444444444444444', 'gone' => '5555555555555555'];
$mp4 = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom" . str_repeat("V", 3000);
file_put_contents($tmp . '/src.mp4', $mp4);
$store = new ImageStore($tmp . '/d', $tmp . '/p');
$store->put(9, $K['img'], "\xFF\xD8\xFFJPEGDATA");
$store->putVideo(9, $K['vid'], 'mp4', $tmp . '/src.mp4');
$store->putFile(9, $K['pdf'], "%PDF-1.4\nPDFBYTES");
$store->putFile(9, $K['doc'], 'DOCXBYTES');

$lesson = ['lid' => 'a0000001', 'title' => 'Tour', 'summary' => '', 'body' => 'x',
    'images' => [['key' => $K['img'], 'alt' => 'A door', 'subject' => '', 'source' => 'upload', 'after' => 0], ['key' => $K['gone'], 'alt' => 'missing', 'subject' => '', 'source' => 'upload', 'after' => 0]],
    'videos' => [['key' => $K['vid'], 'name' => 'tour', 'ext' => 'mp4', 'size' => strlen($mp4), 'orphan_since' => 0]],
    'files' => [['key' => $K['pdf'], 'name' => 'Guide', 'ext' => 'pdf', 'file' => 'guide.pdf', 'size' => 20], ['key' => $K['doc'], 'name' => 'Sheet', 'ext' => 'docx', 'file' => 'sheet.docx', 'size' => 9]],
    'blocks' => [
        ['id' => 'b0000001', 'type' => 'heading', 'text' => 'Welcome'], ['id' => 'b0000002', 'type' => 'text', 'html' => 'A <b>tour</b> of the site.'],
        ['id' => 'b0000003', 'type' => 'image', 'key' => $K['img'], 'alt' => 'A door'], ['id' => 'b0000004', 'type' => 'image', 'key' => $K['gone'], 'alt' => 'missing'],
        ['id' => 'b0000005', 'type' => 'video', 'source' => 'upload', 'key' => $K['vid'], 'caption' => 'The tour'], ['id' => 'b0000006', 'type' => 'video', 'source' => 'link', 'url' => 'https://youtu.be/dQw4w9WgXcQ'],
        ['id' => 'b0000007', 'type' => 'file', 'key' => $K['pdf'], 'name' => 'Guide'], ['id' => 'b0000008', 'type' => 'file', 'key' => $K['doc'], 'name' => 'Sheet'],
        ['id' => 'b0000009', 'type' => 'accordion', 'items' => [['title' => 'One', 'html' => 'first']]],
    ]];

// --- the course builder: the address of each picture and video, copied into the LMS's folder
$builder = new CourseBuilder($store);
$method = new ReflectionMethod($builder, 'mediaAddress');
$method->setAccessible(true);
$address = $method->invoke($builder, ['draft_id' => 9], $lesson, 44);
$img = $address('image', $K['img']);
$vid = $address('video', $K['vid']);
check('builder: a picture is copied into the LMS folder for page media and its address is given', $img === '/files/common/users/ai-44-' . $K['img'] . '.jpg' && is_file($tmp . '/p/ai-44-' . $K['img'] . '.jpg'), (string)$img);
check('builder: a video is copied there too, byte for byte', $vid === '/files/common/users/ai-44-' . $K['vid'] . '.mp4' && md5_file($tmp . '/p/ai-44-' . $K['vid'] . '.mp4') === md5($mp4), (string)$vid);
check('builder: a file block gets an empty address (the file is a lesson of its own)', $address('file', $K['pdf']) === '');
check('builder: a picture that is not in the draft gets no address and is counted', $address('image', $K['gone']) === null);
check('builder: a video the lesson does not list gets no address', $address('video', $K['pdf']) === null);
check('builder: a draft with no id gets no addresses at all', $method->invoke($builder, [], $lesson, 44)('image', $K['img']) === null);
$page = \Plugin\CourseCreator\Blocks\BlockRenderer::render(Editor::lessonBlocks($lesson), $address, []);
check('builder: the page has the picture and the video from the LMS folder, the YouTube embed, and says where the files are', strpos($page, 'src="/files/common/users/ai-44-' . $K['img'] . '.jpg"') !== false && strpos($page, 'src="/files/common/users/ai-44-' . $K['vid'] . '.mp4"') !== false && strpos($page, 'youtube-nocookie.com/embed/dQw4w9WgXcQ') !== false && substr_count($page, 'cc-file-note') === 2);
check('builder: a picture that is gone leaves no empty frame in the page', substr_count($page, '<figure class="cc-figure cc-size-full">') === 1);

// --- the SCORM export: the course as the converter wants it
$media = [
    'image' => static function (string $key) use ($store): ?string { return $store->read(9, $key); },
    'video' => static function (string $key, string $ext) use ($store): ?string { return $store->videoPath(9, $key, $ext); },
    'file' => static function (string $key) use ($store): ?string { return $store->readFile(9, $key); },
];
$content = ['title' => 'Site tour', 'description' => 'About the site.', 'objectives' => ['a', 'b', 'c'], 'modules' => [['title' => 'Module one', 'lessons' => [$lesson, ['title' => 'Old text lesson', 'body' => "## Heading\n\nSome text."], ['title' => 'Empty blocks', 'blocks' => []]]]]];
$course = ScormExport::course($content, null, $media);
$l0 = $course['modules'][0]['lessons'][0];
check('export: a lesson made of blocks arrives as the page its blocks make, with its files', isset($l0['trusted_html']) && !isset($l0['html']) && array_keys($l0['files']) === ['media/' . $K['img'] . '.jpg', 'media/' . $K['vid'] . '.mp4', 'media/' . $K['pdf'] . '.pdf'], json_encode(array_keys($l0['files'])));
check('export: a file that is not a PDF is left out (a package holds no other documents)', strpos(json_encode($l0['files']), $K['doc']) === false && strpos($l0['trusted_html'], 'Sheet') === false);
check('export: an older text lesson is exported as it always was', isset($course['modules'][0]['lessons'][1]['html']) && !isset($course['modules'][0]['lessons'][1]['trusted_html']));
check('export: temporary files are listed to be removed, and the draft\'s own video is not among them', count($course['cleanup']) === 2 && !in_array($store->videoPath(9, $K['vid'], 'mp4'), $course['cleanup'], true));
check('export: without a way to read media the blocks that need them are left out, the rest stays', strpos(ScormExport::course($content, null, null)['modules'][0]['lessons'][0]['trusted_html'], 'Welcome') !== false && ScormExport::course($content, null, null)['modules'][0]['lessons'][0]['files'] === []);

// --- a real package
$zip = $tmp . '/package.zip';
$packager = new LessonsPackager();
$result = $packager->build($course, '1.2', $zip);
check('package: it is made, with the lesson that has blocks and the older one; the lesson with no blocks is reported', count($result['lessons']) === 3 && in_array('Empty blocks', $result['skipped'], true), json_encode($result));
$z = new ZipArchive();
$z->open($zip);
$names = [];
for ($i = 0; $i < $z->numFiles; ++$i) {
    $names[] = $z->getNameIndex($i);
}
check('package: the picture, the video and the PDF are in the lesson\'s own media folder', in_array('sco2/media/' . $K['img'] . '.jpg', $names, true) && in_array('sco2/media/' . $K['vid'] . '.mp4', $names, true) && in_array('sco2/media/' . $K['pdf'] . '.pdf', $names, true), implode(',', $names));
check('package: the video in the package is the same bytes', md5($z->getFromName('sco2/media/' . $K['vid'] . '.mp4')) === md5($mp4));
$html = (string)$z->getFromName('sco2/index.html');
check('package: the page keeps the blocks\' markup (the converter\'s plain-text filter did not strip it)', strpos($html, 'class="cc-lesson"') !== false && strpos($html, '<details class="cc-item">') !== false && strpos($html, '<video controls') !== false && strpos($html, 'src="media/' . $K['vid'] . '.mp4"') !== false && strpos($html, '<style>') !== false);
check('package: the pages carry no script of the author; the only scripts are the player\'s', substr_count($html, '<script') === 2 && strpos($html, 'alert') === false);
check('package: the lesson is listed in the manifest with its media', strpos((string)$z->getFromName('imsmanifest.xml'), 'sco2/media/' . $K['vid'] . '.mp4') !== false);
check('package: the older lesson is as before (plain text tags only)', strpos((string)$z->getFromName('sco3/index.html'), '<h3>Heading</h3>') !== false || strpos((string)$z->getFromName('sco3/index.html'), 'Some text.') !== false);
$z->close();
check('package: the temporary files were removed', count(array_filter($course['cleanup'], 'is_file')) === 0);

// an author cannot get the bypass by sending trusted_html through the plain-text path: only ScormExport makes it, and a lesson with no files has none
$evil = ['title' => 'C', 'modules' => [['title' => 'M', 'lessons' => [['title' => 'L', 'html' => '<p>ok</p><script>alert(1)</script><img src=x onerror=alert(1)>']]]]];
$zip2 = $tmp . '/evil.zip';
$packager->build($evil, '1.2', $zip2);
$z2 = new ZipArchive();
$z2->open($zip2);
$evilPage = (string)$z2->getFromName('sco1/index.html');
check('package: text sent the ordinary way still goes through the filter (no script, no event attribute)', strpos($evilPage, 'alert(1)') === false && strpos($evilPage, 'onerror') === false);
$z2->close();
$bad = ['title' => 'C', 'modules' => [['title' => 'M', 'lessons' => [['title' => 'L', 'trusted_html' => '<p>fine</p>', 'files' => ['../evil.php' => $tmp . '/src.mp4']]]]]];
$refused = false;
try {
    $packager->build($bad, '1.2', $tmp . '/bad.zip');
} catch (\RuntimeException $e) {
    $refused = true;
}
check('package: a path that the LMS would refuse is refused by the package builder, whatever the page says', $refused);

echo $failed === 0 ? "all block integration checks passed ($passed)\n" : "$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
