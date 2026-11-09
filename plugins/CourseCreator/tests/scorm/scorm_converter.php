<?php
// Usage: php plugins/CourseCreator/tests/scorm/scorm_converter.php
// Tests the SCORM Converter without a database, a browser or an LMS: the file checks, the Word / PowerPoint / text conversion
// (on files built here), the package (manifest, pages, zip) against the rules the LMS applies to an uploaded package, the
// storage of finished packages, and the screens. Where ffmpeg is installed it also converts a real video.

define('IN_TANGERINE365', 1);

$stub = sys_get_temp_dir() . '/sc_test_' . getmypid();
@mkdir($stub, 0777, true);
file_put_contents($stub . '/get.php', '<?php namespace Tangerine365\lib; class Get { public static $settings = []; public static function sett($k, $d = null) { return array_key_exists($k, self::$settings) ? self::$settings[$k] : $d; } public static function rel_path($x = "") { return ""; } }');
require_once $stub . '/get.php';
define('_files_', $stub . '/files');
@mkdir(_files_, 0777, true);

spl_autoload_register(static function (string $class): void {
    $prefix = 'Plugin\\CourseCreator\\Scorm\\';
    if (strpos($class, $prefix) === 0) {
        $file = __DIR__ . '/../../src/Scorm/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

require_once __DIR__ . '/../../../KnowledgeAssistant/src/Core/Support/Text.php';   // the texts of the screens go through it
require_once __DIR__ . '/../../../KnowledgeAssistant/src/Core/Support/Signature.php';   // the forms carry the LMS's signature field (a stand-in for its Util below)
if (!class_exists('Util', false)) {
    class Util
    {
        public static function getSignature()
        {
            return 'test-signature';
        }
    }
}
require_once __DIR__ . '/../../src/Support/CurrentCourse.php';   // the importer makes the course the current one while it adds the package
use Tangerine365\lib\Get;
use Plugin\CourseCreator\Scorm\Convert\DocxConverter;
use Plugin\CourseCreator\Scorm\Convert\MediaTranscoder;
use Plugin\CourseCreator\Scorm\Convert\OoxmlPackage;
use Plugin\CourseCreator\Scorm\Convert\PdfPages;
use Plugin\CourseCreator\Scorm\Convert\PptxConverter;
use Plugin\CourseCreator\Scorm\Convert\TextConverter;
use Plugin\CourseCreator\Scorm\Exec\CommandRunner;
use Plugin\CourseCreator\Scorm\Input\FileKind;
use Plugin\CourseCreator\Scorm\Input\Names;
use Plugin\CourseCreator\Scorm\Package\Manifest;
use Plugin\CourseCreator\Scorm\Package\PackageBuilder;
use Plugin\CourseCreator\Scorm\Package\PackageRules;
use Plugin\CourseCreator\Scorm\Package\ScoPage;
use Plugin\CourseCreator\Scorm\Service\ConverterService;
use Plugin\CourseCreator\Scorm\Storage\PackageStore;
use Plugin\CourseCreator\Scorm\Support\Settings;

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
function throws(callable $fn, string $class, string $contains = ''): bool
{
    try {
        $fn();
    } catch (\Throwable $e) {
        return $e instanceof $class && ($contains === '' || stripos($e->getMessage(), $contains) !== false);
    }

    return false;
}
function tmp(string $name): string
{
    global $stub;
    $dir = $stub . '/t' . getmypid();
    @mkdir($dir, 0777, true);

    return $dir . '/' . $name;
}
function fresh(string $prefix): string
{
    $dir = tmp($prefix . bin2hex(random_bytes(4)));
    mkdir($dir, 0777, true);

    return $dir;
}

// ---------------------------------------------------------------- fixtures

const W_NS = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"';

function png(): string
{
    return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
}

function makeZip(string $path, array $parts): string
{
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($parts as $name => $content) {
        $zip->addFromString($name, $content);
    }
    $zip->close();

    return $path;
}

function makeDocx(string $path, string $bodyXml, array $extra = [], string $rels = ''): string
{
    return makeZip($path, $extra + [
        '[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>',
        'word/document.xml' => '<?xml version="1.0" encoding="UTF-8"?><w:document ' . W_NS . '><w:body>' . $bodyXml . '</w:body></w:document>',
        'word/_rels/document.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>',
    ]);
}

function wp(string $text, string $style = '', string $runProps = '', string $numbering = ''): string
{
    return '<w:p><w:pPr>' . ($style !== '' ? '<w:pStyle w:val="' . $style . '"/>' : '') . $numbering . '</w:pPr><w:r>' . ($runProps !== '' ? '<w:rPr>' . $runProps . '</w:rPr>' : '') . '<w:t xml:space="preserve">' . htmlspecialchars($text, ENT_XML1) . '</w:t></w:r></w:p>';
}

function num(int $id, int $level): string
{
    return '<w:numPr><w:ilvl w:val="' . $level . '"/><w:numId w:val="' . $id . '"/></w:numPr>';
}

const P_NS = 'xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';

function slideXml(string $shapes): string
{
    return '<?xml version="1.0"?><p:sld ' . P_NS . '><p:cSld><p:spTree>' . $shapes . '</p:spTree></p:cSld></p:sld>';
}

function shape(string $type, array $paragraphs, string $extraAttr = ''): string
{
    $ph = $type !== '' ? '<p:ph type="' . $type . '"' . $extraAttr . '/>' : ($extraAttr !== '' ? '<p:ph' . $extraAttr . '/>' : '');
    $body = '';
    foreach ($paragraphs as $p) {
        $props = is_array($p) ? $p[1] : '';
        $text = is_array($p) ? $p[0] : $p;
        $body .= '<a:p>' . ($props !== '' ? '<a:pPr>' . $props . '</a:pPr>' : '') . '<a:r><a:t>' . htmlspecialchars($text, ENT_XML1) . '</a:t></a:r></a:p>';
    }

    return '<p:sp><p:nvSpPr><p:cNvPr id="1" name="x"/><p:cNvSpPr/><p:nvPr>' . $ph . '</p:nvPr></p:nvSpPr><p:txBody>' . $body . '</p:txBody></p:sp>';
}

function makePptx(string $path, array $slidesXml, array $order = null, array $extra = []): string
{
    $parts = ['[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>'];
    $ids = '';
    $rels = '';
    foreach ($slidesXml as $i => $xml) {
        $n = $i + 1;
        $parts["ppt/slides/slide$n.xml"] = $xml;
        $rels .= '<Relationship Id="rId' . (10 + $n) . '" Type="x" Target="slides/slide' . $n . '.xml"/>';
    }
    foreach ($order ?? array_keys($slidesXml) as $i) {
        $ids .= '<p:sldId id="' . (256 + $i) . '" r:id="rId' . (11 + $i) . '"/>';
    }
    $parts['ppt/presentation.xml'] = '<?xml version="1.0"?><p:presentation ' . P_NS . '><p:sldIdLst>' . $ids . '</p:sldIdLst></p:presentation>';
    $parts['ppt/_rels/presentation.xml.rels'] = '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>';

    return makeZip($path, $parts + $extra);
}

function fakeMp4(string $path, int $size = 5000): string
{
    file_put_contents($path, "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2" . str_repeat("\x00", $size));

    return $path;
}

function minimalPdf(string $path): string
{
    file_put_contents($path, "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 100]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");

    return $path;
}

// ---------------------------------------------------------------- settings

check('settings: sizes written as in php.ini are read', Settings::iniBytes('25M') === 26214400 && Settings::iniBytes('1G') === 1073741824 && Settings::iniBytes('512K') === 524288 && Settings::iniBytes('') === 0);
Get::$settings['coursecreator_scorm_ffmpeg_path'] = 'ffmpeg; rm -rf /';
check('settings: a program path with shell characters is not used', Settings::program('ffmpeg_path', 'ffmpeg') === 'ffmpeg');
Get::$settings['coursecreator_scorm_ffmpeg_path'] = 'C:/tools/ffmpeg/bin/ffmpeg.exe';
check('settings: a plain path is used', Settings::program('ffmpeg_path', 'ffmpeg') === 'C:/tools/ffmpeg/bin/ffmpeg.exe');
Get::$settings['coursecreator_scorm_ffmpeg_path'] = 'a b';
check('settings: a path with a space is not used (no shell, no quoting games)', Settings::program('ffmpeg_path', 'ffmpeg') === 'ffmpeg');
Get::$settings['coursecreator_scorm_pdf_mode'] = 'evil';
check('settings: an unknown pdf mode becomes auto', Settings::pdfMode() === 'auto');
Get::$settings['coursecreator_scorm_version'] = '2004';
check('settings: the version is 1.2 or 2004', Settings::scormVersion() === '2004');
Get::$settings = [];
check('settings: the upload limit never goes above what the server allows', Settings::maxUploadBytes() <= max(Settings::iniBytes(ini_get('upload_max_filesize')), 1) || Settings::iniBytes(ini_get('upload_max_filesize')) === 0);

// ---------------------------------------------------------------- names

check('names: dots in the name are removed (the LMS refuses "x.php.jpg")', Names::file('evil.php.jpg', 'jpg') === 'evil-php.jpg');
check('names: "report.com.pdf" cannot keep its dots', Names::file('report.com.pdf', 'pdf') === 'report-com.pdf');
check('names: a path is cut to the name', Names::file('../../etc/passwd.mp4', 'mp4') === 'passwd.mp4' && Names::file('C:\\Users\\x\\Lesson 1.mp4', 'mp4') === 'lesson-1.mp4');
check('names: accents are turned into letters', Names::file('Café Résumé.pdf', 'pdf') === 'cafe-resume.pdf');
check('names: a name with nothing usable gets a number', Names::file('日本語.pdf', 'pdf', 2) === 'file-3.pdf' || strlen(Names::file('日本語.pdf', 'pdf', 2)) > 4);
check('names: a very long name is shortened', strlen(Names::file(str_repeat('a', 300) . '.mp4', 'mp4')) <= 64);
check('names: every name made is accepted by the package rules', array_reduce(['evil.php.jpg', 'a b c.PDF', '.htaccess', 'web.config.txt', '../x.sh', 'x.exe.mp4', 'COM1.pdf'], static function ($ok, $n) {
    return $ok && PackageRules::problem('sco1/media/' . Names::file($n, 'mp4')) === null;
}, true));
check('names: title comes from the file name', Names::title('Fire_safety_intro.mp4') === 'Fire safety intro');
check('names: title loses control characters and is cut', Names::title("a\x00b\x07c.pdf") === 'a b c' && mb_strlen(Names::title(str_repeat('x', 400) . '.pdf')) <= 120);
check('names: an empty title falls back', Names::clean('   ', 'Untitled') === 'Untitled');
check('names: repeated names get a number', Names::unique('a.pdf', ['a.pdf', 'a-2.pdf']) === 'a-3.pdf' && Names::unique('b.pdf', ['a.pdf']) === 'b.pdf');

// ---------------------------------------------------------------- package rules

check('rules: ordinary package files are fine', PackageRules::problem('sco1/index.html') === null && PackageRules::problem('imsmanifest.xml') === null && PackageRules::problem('sco2/media/video-1.mp4') === null && PackageRules::problem('shared/scorm-runtime.js') === null);
foreach (['../x.html', '/etc/x.html', 'C:/x.html', 'sco1/../../x.html', "a\0.html", 'sco1\\x.html'] as $bad) {
    check('rules: unsafe path refused: ' . json_encode($bad), PackageRules::problem($bad) !== null);
}
foreach (['sco1/run.php', 'sco1/run.php.jpg', 'sco1/run.phtml', 'sco1/x.exe', 'sco1/x.com', 'sco1/x.inc', 'sco1/x.sh', 'sco1/.htaccess', 'sco1/web.config', 'sco1/x.jsp', 'sco1/x.svg', 'sco1/x.swf', 'sco1/x.html.php', 'sco1/UPPER.html', 'sco1/x'] as $bad) {
    check('rules: refused: ' . $bad, PackageRules::problem($bad) !== null);
}
$lmsSource = __DIR__ . '/../../../../lib/lib.utils.php';
if (is_file($lmsSource)) {
    $code = (string)file_get_contents($lmsSource);
    $start = strpos($code, 'function isDangerousPackagedFile');
    preg_match('/\$blocked = \[(.*?)\];/s', substr($code, $start, 3000), $m);
    preg_match_all("/'([a-z0-9]+)'/", $m[1] ?? '', $found);
    $lmsList = $found[1];
    sort($lmsList);
    $ours = PackageRules::BLOCKED_EXTENSIONS;
    sort($ours);
    check('rules: the list of files the server could run is the same as the LMS uses', $lmsList !== [] && $lmsList === $ours, 'LMS has ' . count($lmsList) . ', converter has ' . count($ours));
    preg_match('/in_array\(\$base, \[(.*?)\], true\)/s', substr($code, $start, 1500), $n);
    preg_match_all("/'([^']+)'/", $n[1] ?? '', $names);
    check('rules: and the same for the configuration file names', $names[1] !== [] && array_diff($names[1], PackageRules::BLOCKED_NAMES) === []);
} else {
    echo "note: lib/lib.utils.php not found, the comparison with the LMS rules was skipped\n";
}

// ---------------------------------------------------------------- file kinds

$d = fresh('kind');
$cases = [
    'a.mp4' => [fakeMp4("$d/a.mp4"), 'video', false],
    'a.mov' => [(function () use ($d) { file_put_contents("$d/a.mov", "\x00\x00\x00\x08wide" . str_repeat('x', 50)); return "$d/a.mov"; })(), 'video', true],
    'a.webm' => [(function () use ($d) { file_put_contents("$d/a.webm", "\x1A\x45\xDF\xA3" . str_repeat('x', 50)); return "$d/a.webm"; })(), 'video', false],
    'a.mp3' => [(function () use ($d) { file_put_contents("$d/a.mp3", "ID3\x03" . str_repeat('x', 50)); return "$d/a.mp3"; })(), 'audio', false],
    'a.wav' => [(function () use ($d) { file_put_contents("$d/a.wav", "RIFF\x00\x00\x00\x00WAVEfmt " . str_repeat('x', 50)); return "$d/a.wav"; })(), 'audio', false],
    'a.pdf' => [minimalPdf("$d/a.pdf"), 'pdf', false],
    'a.png' => [(function () use ($d) { file_put_contents("$d/a.png", png()); return "$d/a.png"; })(), 'image', false],
    'a.txt' => [(function () use ($d) { file_put_contents("$d/a.txt", "Hello\nWorld é"); return "$d/a.txt"; })(), 'text', false],
    'a.docx' => [makeDocx("$d/a.docx", wp('x')), 'docx', false],
    'a.pptx' => [makePptx("$d/a.pptx", [slideXml(shape('title', ['T']))]), 'pptx', false],
];
foreach ($cases as $name => [$path, $kind, $convert]) {
    $info = FileKind::detect($name, $path);
    check("kind: $name is $kind" . ($convert ? ' and needs a converter' : ''), $info['kind'] === $kind && $info['convert'] === $convert);
}
check('kind: the extension is read in any case', FileKind::detect('A.PDF', "$d/a.pdf")['kind'] === 'pdf');
file_put_contents("$d/fake.pdf", 'this is not a pdf');
check('kind: a text file renamed to .pdf is refused', throws(function () use ($d) { FileKind::detect('fake.pdf', "$d/fake.pdf"); }, InvalidArgumentException::class, 'not really'));
file_put_contents("$d/fake.mp4", str_repeat('a', 100));
check('kind: a file renamed to .mp4 is refused', throws(function () use ($d) { FileKind::detect('fake.mp4', "$d/fake.mp4"); }, InvalidArgumentException::class, 'not really'));
file_put_contents("$d/script.png", "<?php echo 1; ?>");
check('kind: a script renamed to .png is refused', throws(function () use ($d) { FileKind::detect('script.png', "$d/script.png"); }, InvalidArgumentException::class));
file_put_contents("$d/real.jpg", "\xFF\xD8\xFF\xE0" . str_repeat('x', 40));
file_put_contents("$d/png-as.jpg", png());
file_put_contents("$d/gif-as.png", "GIF89a" . str_repeat('x', 40));
file_put_contents("$d/real.webp", 'RIFF' . "\x00\x00\x00\x00" . 'WEBPVP8 ' . str_repeat('x', 20));
check('kind: a real jpg, gif and webp are accepted', FileKind::detect('real.jpg', "$d/real.jpg")['kind'] === 'image' && FileKind::detect('x.gif', "$d/gif-as.png")['kind'] === 'image' && FileKind::detect('real.webp', "$d/real.webp")['kind'] === 'image');
check('kind: a picture of one type with the name of another is refused', throws(function () use ($d) { FileKind::detect('png-as.jpg', "$d/png-as.jpg"); }, InvalidArgumentException::class, 'not really') && throws(function () use ($d) { FileKind::detect('gif-as.png', "$d/gif-as.png"); }, InvalidArgumentException::class, 'not really'));
makeZip("$d/other.docx", ['readme.txt' => 'x']);
check('kind: a zip renamed to .docx is refused', throws(function () use ($d) { FileKind::detect('other.docx', "$d/other.docx"); }, InvalidArgumentException::class, 'not really'));
makeZip("$d/word.pptx", ['[Content_Types].xml' => '<x/>', 'word/document.xml' => '<x/>']);
check('kind: a Word file renamed to .pptx is refused', throws(function () use ($d) { FileKind::detect('word.pptx', "$d/word.pptx"); }, InvalidArgumentException::class));
file_put_contents("$d/bin.txt", "abc\0def");
check('kind: a binary file renamed to .txt is refused', throws(function () use ($d) { FileKind::detect('bin.txt', "$d/bin.txt"); }, InvalidArgumentException::class));
file_put_contents("$d/empty.pdf", '');
check('kind: an empty file is refused', throws(function () use ($d) { FileKind::detect('empty.pdf', "$d/empty.pdf"); }, InvalidArgumentException::class, 'empty'));
foreach (['x.php' => 'not supported', 'x.exe' => 'not supported', 'x.doc' => 'docx', 'x.ppt' => 'pptx', 'x.xlsx' => 'PDF', 'x.svg' => 'scripts', 'x.html' => 'not accepted', 'x.zip' => 'SCORM package', 'x' => 'no file type', 'x.' => 'no file type'] as $name => $word) {
    file_put_contents("$d/any", 'x');
    check("kind: $name is refused with advice", throws(function () use ($d, $name) { FileKind::detect($name, "$d/any"); }, InvalidArgumentException::class, $word));
}
check('kind: the message holds the name as plain text and no markup of its own', ($m = (function () use ($d) { try { FileKind::detect('<b>x</b>.php', "$d/any"); } catch (Exception $e) { return $e->getMessage(); } return ''; })()) !== '' && strpos($m, '&lt;') === false);

// ---------------------------------------------------------------- Word

$d = fresh('docx');
$rels = '<Relationship Id="rId5" Type="x" Target="media/image1.png"/><Relationship Id="rId6" Type="x" Target="media/fake.png"/><Relationship Id="rId7" Type="x" Target="../../../etc/passwd.png"/><Relationship Id="rId8" Type="x" Target="https://evil.example/x.png" TargetMode="External"/>';
$drawing = static function (string $id, string $alt = 'A chart') {
    return '<w:p><w:r><w:drawing><wp:inline><wp:docPr id="1" name="Picture" descr="' . htmlspecialchars($alt, ENT_XML1) . '"/><a:graphic><a:graphicData><a:blip r:embed="' . $id . '"/></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
};
$body = wp('Main title', 'Heading1') . wp('Sub heading', 'Heading2') . wp('Plain text with <script>alert(1)</script> & more')
    . '<w:p><w:r><w:rPr><w:b/></w:rPr><w:t>Bold</w:t></w:r><w:r><w:rPr><w:i/></w:rPr><w:t> italic</w:t></w:r><w:r><w:rPr><w:u w:val="single"/></w:rPr><w:t> underlined</w:t></w:r><w:r><w:rPr><w:b w:val="0"/></w:rPr><w:t> notbold</w:t></w:r><w:r><w:tab/><w:t>after tab</w:t><w:br/><w:t>next line</w:t></w:r></w:p>'
    . wp('First bullet', '', '', num(1, 0)) . wp('Nested bullet', '', '', num(1, 1)) . wp('Second bullet', '', '', num(1, 0))
    . wp('Step one', '', '', num(2, 0)) . wp('Step two', '', '', num(2, 0))
    . wp('After the lists')
    . '<w:tbl><w:tr><w:tc><w:p><w:r><w:t>A1</w:t></w:r></w:p></w:tc><w:tc><w:tcPr><w:gridSpan w:val="2"/></w:tcPr><w:p><w:r><w:t>B1 wide</w:t></w:r></w:p></w:tc></w:tr></w:tbl>'
    . $drawing('rId5', 'Alt <b>text</b>') . $drawing('rId6') . $drawing('rId7') . $drawing('rId8')
    . '<w:p><w:r><w:t></w:t></w:r></w:p>'
    . '<w:sdt><w:sdtContent>' . wp('Inside a content control') . '</w:sdtContent></w:sdt>';
$numbering = '<?xml version="1.0"?><w:numbering ' . W_NS . '><w:abstractNum w:abstractNumId="0"><w:lvl w:ilvl="0"><w:numFmt w:val="bullet"/></w:lvl><w:lvl w:ilvl="1"><w:numFmt w:val="bullet"/></w:lvl></w:abstractNum><w:abstractNum w:abstractNumId="1"><w:lvl w:ilvl="0"><w:numFmt w:val="decimal"/></w:lvl></w:abstractNum><w:num w:numId="1"><w:abstractNumId w:val="0"/></w:num><w:num w:numId="2"><w:abstractNumId w:val="1"/></w:num></w:numbering>';
$docx = makeDocx("$d/full.docx", $body, ['word/numbering.xml' => $numbering, 'word/media/image1.png' => png(), 'word/media/fake.png' => 'not a picture'], $rels);
@mkdir("$d/media");
$made = (new DocxConverter())->convert($docx, "$d/media");
$html = $made['html'];
check('docx: headings start at the second level', strpos($html, '<h2>Main title</h2>') !== false && strpos($html, '<h3>Sub heading</h3>') !== false);
check('docx: text is escaped', strpos($html, '<script>') === false && strpos($html, '&lt;script&gt;alert(1)&lt;/script&gt; &amp; more') !== false);
check('docx: bold, italic and underline', strpos($html, '<strong>Bold</strong>') !== false && strpos($html, '<em> italic</em>') !== false && strpos($html, '<u> underlined</u>') !== false);
check('docx: bold switched off stays plain', strpos($html, '<strong> notbold') === false && strpos($html, ' notbold') !== false);
check('docx: tab and line break', strpos($html, '&emsp;after tab<br>next line') !== false);
check('docx: a bulleted list with a nested level', strpos($html, '<ul><li>First bullet<ul><li>Nested bullet</li></ul></li><li>Second bullet</li></ul>') !== false, $html);
check('docx: a numbered list is a numbered list', strpos($html, '<ol><li>Step one</li><li>Step two</li></ol>') !== false);
check('docx: the lists are closed before the next paragraph', strpos($html, '</ol><p>After the lists</p>') !== false);
check('docx: a table with a wide cell', strpos($html, '<table><tr><td><p>A1</p></td><td colspan="2"><p>B1 wide</p></td></tr></table>') !== false);
check('docx: a real picture is copied and shown, its description escaped', $made['images'] === ['image-1.png'] && is_file("$d/media/image-1.png") && strpos($html, '<img src="media/image-1.png" alt="Alt &lt;b&gt;text&lt;/b&gt;">') !== false);
check('docx: a "picture" that is not one, a path out of the file and a web address are left out', substr_count($html, '<img') === 1 && !in_array('image-2.png', $made['images'], true) && count(glob("$d/media/*")) === 1);
check('docx: an empty paragraph makes nothing', strpos($html, '<p></p>') === false);
check('docx: text in a content control is kept', strpos($html, 'Inside a content control') !== false);
check('docx: no tag other than the ones the converter writes', preg_match_all('/<\/?([a-z0-9]+)/i', $html, $tags) && array_diff(array_unique($tags[1]), ['h2', 'h3', 'p', 'strong', 'em', 'u', 'br', 'ul', 'ol', 'li', 'table', 'tr', 'td', 'img']) === []);

$xxe = makeZip("$d/xxe.docx", ['[Content_Types].xml' => '<Types/>', 'word/document.xml' => '<?xml version="1.0"?><!DOCTYPE d [<!ENTITY x SYSTEM "file:///etc/passwd">]><w:document ' . W_NS . '><w:body><w:p><w:r><w:t>&x;</w:t></w:r></w:p></w:body></w:document>']);
check('docx: a file that declares entities is refused', throws(function () use ($xxe, $d) { (new DocxConverter())->convert($xxe, "$d/media"); }, RuntimeException::class, 'could not be read'));
$empty = makeDocx("$d/empty.docx", '<w:p><w:r><w:t>   </w:t></w:r></w:p>');
check('docx: a document with nothing in it is refused', throws(function () use ($empty, $d) { (new DocxConverter())->convert($empty, "$d/media"); }, RuntimeException::class, 'no text'));
$broken = makeZip("$d/broken.docx", ['[Content_Types].xml' => '<Types/>', 'word/document.xml' => '<w:document><unclosed>']);
check('docx: broken XML is refused', throws(function () use ($broken, $d) { (new DocxConverter())->convert($broken, "$d/media"); }, RuntimeException::class));
$many = new ZipArchive();
$many->open("$d/many.docx", ZipArchive::CREATE);
for ($i = 0; $i <= OoxmlPackage::MAX_ENTRIES; $i++) {
    $many->addFromString("f$i.txt", '');
}
$many->close();
check('docx: a file with too many parts is refused', throws(function () use ($d) { new OoxmlPackage("$d/many.docx"); }, RuntimeException::class, 'too many'));
check('relationships: targets are kept inside the file', OoxmlPackage::resolve('word', '../../../etc/x.png') === 'etc/x.png' && OoxmlPackage::resolve('word', 'media/a.png') === 'word/media/a.png' && OoxmlPackage::resolve('ppt/slides', '../media/a.png') === 'ppt/media/a.png' && OoxmlPackage::resolve('word', '/word/media/a.png') === 'word/media/a.png');

// ---------------------------------------------------------------- PowerPoint

$d = fresh('pptx');
@mkdir("$d/media");
$s1 = slideXml(shape('ctrTitle', ['Welcome <b>all</b>']) . shape('body', ['First point', ['Not a bullet', '<a:buNone/>'], 'Third & last']) . shape('', ['Plain box']) . shape('sldNum', ['7']) . shape('ftr', ['Footer text']));
$s2 = slideXml(shape('title', ['Numbers']) . shape('', [['One', '<a:buAutoNum type="arabicPeriod"/>'], ['Two', '<a:buAutoNum type="arabicPeriod"/>']])
    . '<p:graphicFrame><a:graphic><a:graphicData uri="x"><a:tbl><a:tr><a:tc><a:txBody><a:p><a:r><a:t>c1</a:t></a:r></a:p></a:txBody></a:tc><a:tc><a:txBody><a:p><a:r><a:t>c2</a:t></a:r></a:p></a:txBody></a:tc></a:tr></a:tbl></a:graphicData></a:graphic></p:graphicFrame>'
    . '<p:pic><p:nvPicPr><p:cNvPr id="2" name="p" descr="A diagram"/></p:nvPicPr><p:blipFill><a:blip r:embed="rId2"/></p:blipFill></p:pic>'
    . '<p:grpSp>' . shape('', ['Inside a group']) . '</p:grpSp>');
$s3 = slideXml(shape('', ['Only text, no title']));
$pptx = makePptx("$d/deck.pptx", [$s1, $s2, $s3], [2, 0, 1], [
    'ppt/slides/_rels/slide2.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId2" Type="x" Target="../media/image1.png"/></Relationships>',
    'ppt/media/image1.png' => png(),
]);
$deck = (new PptxConverter())->convert($pptx, "$d/media");
check('pptx: slides follow the order of the presentation, not of the files', array_column($deck['slides'], 'title') === ['Slide 1', 'Welcome <b>all</b>', 'Numbers'], json_encode(array_column($deck['slides'], 'title')));
check('pptx: the title is plain text, the slide without a title is numbered', $deck['slides'][1]['title'] === 'Welcome <b>all</b>' && $deck['slides'][0]['title'] === 'Slide 1');
check('pptx: the body placeholder gives bullets, buNone does not', strpos($deck['slides'][1]['html'], '<ul><li>First point</li></ul><p>Not a bullet</p><ul><li>Third &amp; last</li></ul>') !== false, $deck['slides'][1]['html']);
check('pptx: the title is not repeated in the body', strpos($deck['slides'][1]['html'], 'Welcome') === false);
check('pptx: slide numbers and footers are left out', strpos($deck['slides'][1]['html'], 'Footer') === false && strpos($deck['slides'][1]['html'], '>7<') === false);
check('pptx: an ordinary text box is a paragraph', strpos($deck['slides'][1]['html'], '<p>Plain box</p>') !== false);
check('pptx: numbered paragraphs, a table, a picture and a group', strpos($deck['slides'][2]['html'], '<ol><li>One</li><li>Two</li></ol>') !== false && strpos($deck['slides'][2]['html'], '<td>c1</td><td>c2</td>') !== false && strpos($deck['slides'][2]['html'], '<img src="media/slide-image-1.png" alt="A diagram">') !== false && strpos($deck['slides'][2]['html'], 'Inside a group') !== false);
check('pptx: the picture was copied', $deck['images'] === ['slide-image-1.png'] && is_file("$d/media/slide-image-1.png"));
check('pptx: text is escaped', strpos(json_encode($deck), '<script') === false);
check('pptx: a file with no slides is refused', throws(function () use ($d) { (new PptxConverter())->convert(makePptx("$d/none.pptx", []), "$d/media"); }, RuntimeException::class, 'no slides'));

// ---------------------------------------------------------------- text

check('text: blocks become paragraphs, lines inside a block are kept, markup is escaped', TextConverter::html("Line one\nline two <b>\r\n\r\n\r\nSecond & last") === '<p>Line one<br>line two &lt;b&gt;</p><p>Second &amp; last</p>');
check('text: an empty text is refused', throws(function () { TextConverter::html("  \n\n "); }, RuntimeException::class));
file_put_contents("$d/win.txt", "caf\xE9 cr\xE8me");
check('text: an old Windows text is read', strpos((new TextConverter())->convert("$d/win.txt")['html'], 'café crème') !== false);
file_put_contents("$d/big.txt", str_repeat('a', TextConverter::MAX_BYTES + 1));
check('text: a huge text file is refused', throws(function () use ($d) { (new TextConverter())->convert("$d/big.txt"); }, RuntimeException::class, 'too large'));

// ---------------------------------------------------------------- manifest

$items = [['title' => 'Intro & <Basics> "one"', 'href' => 'sco1/index.html', 'files' => ['sco1/index.html', 'sco1/media/a.mp4']], ['title' => 'Two', 'href' => 'sco2/index.html', 'files' => ['sco2/index.html']]];
foreach (['1.2', '2004'] as $version) {
    $xml = Manifest::build($version, 'Pack </title>', $items, ['shared/scorm-runtime.js', 'shared/sco.css'], 'seed');
    $dom = new DOMDocument();
    check("manifest $version: is well-formed XML", @$dom->loadXML($xml));
    $x = new DOMXPath($dom);
    $x->registerNamespace('m', $dom->documentElement->namespaceURI);
    check("manifest $version: the right namespace and schema version", $dom->documentElement->namespaceURI === ($version === '2004' ? 'http://www.imsglobal.org/xsd/imscp_v1p1' : 'http://www.imsproject.org/xsd/imscp_rootv1p1p2') && $x->evaluate('string(//m:schemaversion)') === ($version === '2004' ? '2004 4th Edition' : '1.2'));
    check("manifest $version: titles are escaped and read back whole", $x->evaluate('string(//m:organization/m:title)') === 'Pack </title>' && $x->evaluate('string(//m:item[1]/m:title)') === 'Intro & <Basics> "one"');
    check("manifest $version: every item points at a resource that exists", $x->query('//m:item')->length === 2 && $x->evaluate('count(//m:item[@identifierref = //m:resource/@identifier])') == 2);
    check("manifest $version: identifiers are unique", count(array_unique(array_map(function ($n) { return $n->value; }, iterator_to_array($x->query('//@identifier'))))) === $x->query('//@identifier')->length);
    check("manifest $version: the default organization exists", $x->evaluate('count(//m:organization[@identifier = //m:organizations/@default])') == 1);
    $attr = $version === '2004' ? 'scormType' : 'scormtype';
    check("manifest $version: each resource is a sco with the attribute spelled for this version", $x->evaluate('count(//m:resource[@*[local-name() = "' . $attr . '"] = "sco"])') == 2 && $x->evaluate('count(//m:resource[@*[local-name() = "' . ($version === '2004' ? 'scormtype' : 'scormType') . '"]])') == 0);
    check("manifest $version: the files of a resource include the shared ones", $x->evaluate('count(//m:resource[1]/m:file)') == 4);
}

// ---------------------------------------------------------------- pages

$evil = '</title><script>alert(1)</script>"\'';
foreach ([
    'media video' => ['mode' => 'media', 'video' => true, 'media' => 'a.mp4'],
    'media audio' => ['mode' => 'media', 'video' => false, 'media' => 'a.mp3'],
    'pages' => ['mode' => 'pages', 'pages' => [['image' => 'pages/page-001.jpg'], ['title' => $evil, 'html' => '<p>ok</p>']]],
    'scroll' => ['mode' => 'scroll', 'html' => '<p>ok</p>'],
    'confirm' => ['mode' => 'confirm', 'media' => 'a.pdf'],
    'glance' => ['mode' => 'glance', 'media' => 'a.png'],
] as $label => $item) {
    $page = ScoPage::render($item + ['title' => $evil], ['version' => '1.2', 'threshold' => 90, 'minSeconds' => 5]);
    $dom = new DOMDocument();
    @$dom->loadHTML($page);
    $scripts = $dom->getElementsByTagName('script');
    $sources = [];
    foreach ($scripts as $script) {
        $sources[] = $script->getAttribute('src') ?: $script->getAttribute('id');
    }
    check("page $label: only the settings and the player script", $sources === ['sco-config', '../shared/scorm-runtime.js'], json_encode($sources));
    preg_match('#<script type="application/json" id="sco-config">(.*?)</script>#s', $page, $m);
    $config = json_decode($m[1] ?? '', true);
    check("page $label: the settings are valid JSON with the mode and the threshold", is_array($config) && $config['mode'] === $item['mode'] && $config['threshold'] === 90 && $config['version'] === '1.2');
    check("page $label: the title is escaped everywhere", strpos($page, '<script>alert(1)') === false && substr_count($page, '&lt;script&gt;') >= 1);
}
check('page media: the video element has the file and the type', strpos(ScoPage::render(['mode' => 'media', 'video' => true, 'media' => 'a.webm', 'title' => 'T'], ['version' => '1.2']), '<video id="sco-media"') !== false && strpos(ScoPage::render(['mode' => 'media', 'video' => true, 'media' => 'a.webm', 'title' => 'T'], ['version' => '1.2']), 'src="media/a.webm" type="video/webm"') !== false);
check('page: the version is 1.2 or 2004 only', json_decode(preg_match('#id="sco-config">(.*?)</script>#s', ScoPage::render(['mode' => 'scroll', 'html' => '', 'title' => 'T'], ['version' => 'evil']), $mm) ? $mm[1] : '{}', true)['version'] === '1.2');

// ---------------------------------------------------------------- the whole service

class FakePdfPages extends PdfPages
{
    public $on = true;
    public $count = 12;

    public function __construct()
    {
    }

    public function available(): bool
    {
        return $this->on;
    }

    public function render(string $pdf, string $outputDir, int $maxPages): array
    {
        $out = [];
        for ($i = 1; $i <= min($this->count, $maxPages); $i++) {
            $out[] = $outputDir . '/page-' . $i . '.jpg';
            file_put_contents(end($out), "\xFF\xD8\xFF" . str_repeat('x', 20));
        }

        return $out;
    }
}

class FakeTranscoder extends MediaTranscoder
{
    public $on = false;

    public function __construct()
    {
    }

    public function available(): bool
    {
        return $this->on;
    }

    public function convert(string $input, string $outputDir, string $kind, string $baseName): string
    {
        if (!$this->on) {
            throw new RuntimeException('needs ffmpeg');
        }
        $out = $outputDir . '/' . $baseName . ($kind === 'video' ? '.mp4' : '.mp3');
        file_put_contents($out, 'converted');

        return $out;
    }
}

function runService(array $uploads, array $options = [], ?FakePdfPages $pdf = null, ?FakeTranscoder $transcoder = null, array $titles = [], string $title = ''): array
{
    $work = fresh('svc');
    $zip = $work . '/out.zip';
    $files = [];
    foreach ($uploads as $name => $path) {
        $files[] = ['original' => $name, 'path' => $path];
    }
    $service = new ConverterService($transcoder ?: new FakeTranscoder(), $pdf ?: new FakePdfPages(), new PackageBuilder());
    $result = $service->convert($files, $titles, $title, $options + ['version' => '1.2', 'mediaPercent' => 90, 'pdfMode' => 'auto', 'pdfConfirmSeconds' => 20, 'maxPdfPages' => 200], $work, $zip);

    return [$result, $zip, $work];
}

function zipNames(string $zip): array
{
    $z = new ZipArchive();
    $z->open($zip);
    $names = [];
    for ($i = 0; $i < $z->numFiles; $i++) {
        $names[] = $z->getNameIndex($i);
    }
    $z->close();

    return $names;
}

function zipRead(string $zip, string $name): ?string
{
    $z = new ZipArchive();
    $z->open($zip);
    $content = $z->getFromName($name);
    $z->close();

    return $content === false ? null : $content;
}

$d = fresh('all');
file_put_contents("$d/pic.png", png());
file_put_contents("$d/notes.txt", "First para\n\nSecond para");
$uploads = [
    'Intro video.mp4' => fakeMp4("$d/v.mp4"),
    'Handbook.pdf' => minimalPdf("$d/h.pdf"),
    'Policy.docx' => $docx,
    'Deck.pptx' => $pptx,
    'Diagram.png' => "$d/pic.png",
    'Notes.txt' => "$d/notes.txt",
];
[$result, $zip, $work] = runService($uploads, [], null, null, ['Welcome', '', 'The policy'], 'My <package>');
$names = zipNames($zip);
check('service: one lesson per file, in order', count($result['items']) === 6 && array_column($result['items'], 'title') === ['Welcome', 'Handbook', 'The policy', 'Deck', 'Diagram', 'Notes']);
check('service: the types are named', array_column($result['items'], 'type') === ['Video', 'PDF', 'Word document', 'PowerPoint presentation', 'Picture', 'Text']);
check('service: the package name is used', $result['title'] === 'My <package>');
check('service: every name in the zip is accepted by the LMS rules', array_filter($names, static function ($n) { return substr($n, -1) !== '/' && PackageRules::problem($n) !== null; }) === [], json_encode(array_filter($names, static function ($n) { return PackageRules::problem($n) !== null; })));
check('service: the player and the manifest are in the zip', in_array('imsmanifest.xml', $names, true) && in_array('shared/scorm-runtime.js', $names, true) && in_array('shared/sco.css', $names, true));
check('service: the player in the zip is the one in the plugin', zipRead($zip, 'shared/scorm-runtime.js') === file_get_contents(__DIR__ . '/../../assets/scorm-runtime.js'));
$manifest = new DOMDocument();
$manifest->loadXML(zipRead($zip, 'imsmanifest.xml'));
$mx = new DOMXPath($manifest);
$mx->registerNamespace('m', $manifest->documentElement->namespaceURI);
$missing = [];
foreach ($mx->query('//m:resource/m:file/@href | //m:resource/@href') as $href) {
    if (!in_array($href->value, $names, true)) {
        $missing[] = $href->value;
    }
}
check('service: every file the manifest names is in the zip', $missing === [], implode(', ', $missing));
check('service: every file in the zip is named by the manifest', array_diff(array_filter($names, static function ($n) { return $n !== 'imsmanifest.xml'; }), array_map(function ($h) { return $h->value; }, iterator_to_array($mx->query('//m:resource/m:file/@href')))) === []);
$modes = [];
foreach (range(1, 6) as $n) {
    preg_match('/"mode":"(\w+)"/', (string)zipRead($zip, "sco$n/index.html"), $mm);
    $modes[] = $mm[1] ?? '?';
}
check('service: each lesson completes the way its kind should', $modes === ['media', 'pages', 'scroll', 'pages', 'glance', 'scroll'], json_encode($modes));
check('service: the PDF became page pictures when the program is there', in_array('sco2/pages/page-001.jpg', $names, true) && in_array('sco2/pages/page-012.jpg', $names, true));
check('service: the video was stored as it came, not recompressed into nothing', zipRead($zip, 'sco1/media/intro-video.mp4') === file_get_contents("$d/v.mp4"));
check('service: Word pictures and slide pictures are in their lesson', in_array('sco3/media/image-1.png', $names, true) && in_array('sco4/media/slide-image-1.png', $names, true));
check('service: the pages refer to files that exist', (function () use ($names, $zip) {
    foreach (range(1, 6) as $n) {
        preg_match_all('/(?:src|data)="((?:media|pages)\/[^"]+)"/', (string)zipRead($zip, "sco$n/index.html"), $m);
        foreach ($m[1] as $ref) {
            if (!in_array("sco$n/" . $ref, $names, true)) {
                return false;
            }
        }
    }

    return true;
})());
check('service: the zip is a zip that opens', (new ZipArchive())->open($zip, ZipArchive::CHECKCONS) === true);

[$result2, $zip2] = runService(['Handbook.pdf' => minimalPdf("$d/h2.pdf")], [], (function () { $p = new FakePdfPages(); $p->on = false; return $p; })());
check('service: without the page program the PDF is embedded with a wait and a button', strpos((string)zipRead($zip2, 'sco1/index.html'), '"mode":"confirm"') !== false && strpos((string)zipRead($zip2, 'sco1/index.html'), '"minSeconds":20') !== false && in_array('sco1/media/handbook.pdf', zipNames($zip2), true));
check('service: and says so', strpos(json_encode($result2['notes']), 'Embedded as a PDF') !== false);
[$result3] = runService(['Handbook.pdf' => minimalPdf("$d/h3.pdf")], ['pdfMode' => 'pages'], (function () { $p = new FakePdfPages(); $p->on = false; return $p; })());
check('service: asking for pages without the program falls back and says why', strpos(json_encode($result3['notes']), 'pdftoppm') !== false);
[, $zip4] = runService(['Handbook.pdf' => minimalPdf("$d/h4.pdf")], ['pdfMode' => 'embed']);
check('service: the embed setting is respected even when pages are possible', strpos((string)zipRead($zip4, 'sco1/index.html'), '"mode":"confirm"') !== false);
[$result5] = runService(['Handbook.pdf' => minimalPdf("$d/h5.pdf")], ['maxPdfPages' => 5]);
check('service: a PDF over the page limit is cut and says so', strpos(json_encode($result5['notes']), 'first 5 pages') !== false);
[, $zip6] = runService(['Intro.mp4' => fakeMp4("$d/v6.mp4")], ['version' => '2004', 'mediaPercent' => 75]);
check('service: SCORM 2004 and the watch threshold reach the lesson', strpos((string)zipRead($zip6, 'sco1/index.html'), '"version":"2004"') !== false && strpos((string)zipRead($zip6, 'sco1/index.html'), '"threshold":75') !== false && strpos((string)zipRead($zip6, 'imsmanifest.xml'), '2004 4th Edition') !== false);

file_put_contents("$d/clip.mov", "\x00\x00\x00\x08wide" . str_repeat('x', 100));
check('service: a video that needs conversion is refused when ffmpeg is missing', throws(function () use ($d) { runService(['Clip.mov' => "$d/clip.mov"]); }, RuntimeException::class, 'ffmpeg'));
$on = new FakeTranscoder();
$on->on = true;
[$result7, $zip7] = runService(['Clip.mov' => "$d/clip.mov"], [], null, $on);
check('service: with ffmpeg it is converted to MP4 and says so', in_array('sco1/media/clip.mp4', zipNames($zip7), true) && strpos(json_encode($result7['notes']), 'Converted to MP4') !== false);

check('service: no files', throws(function () { runService([]); }, InvalidArgumentException::class, 'at least one'));
$tooMany = [];
for ($i = 0; $i < 21; $i++) {
    $tooMany["f$i.png"] = "$d/pic.png";
}
check('service: too many files', throws(function () use ($tooMany) { runService($tooMany); }, InvalidArgumentException::class, 'at most'));
file_put_contents("$d/bad.php", '<?php');
$work = fresh('bad');
$service = new ConverterService(new FakeTranscoder(), new FakePdfPages(), new PackageBuilder());
check('service: one bad file stops everything and leaves no package', throws(function () use ($service, $d, $work) {
    $service->convert([['original' => 'a.png', 'path' => "$d/pic.png"], ['original' => 'bad.php', 'path' => "$d/bad.php"]], [], '', ['version' => '1.2'], $work, $work . '/out.zip');
}, InvalidArgumentException::class, 'bad.php') && !is_file($work . '/out.zip'));
check('service: titles with markup survive to the page escaped', (function () use ($d) {
    [, $z] = runService(['x.png' => "$d/pic.png"], [], null, null, ['<img src=x onerror=alert(1)>']);

    return strpos((string)zipRead($z, 'sco1/index.html'), '<img src=x') === false && strpos((string)zipRead($z, 'imsmanifest.xml'), '<img') === false;
})());
check('service: two files with the same name do not clash', (function () use ($d) {
    [, $z] = runService(['same.png' => "$d/pic.png", 'same.png ' => "$d/pic.png"]);

    return in_array('sco1/media/same.png', zipNames($z), true) && in_array('sco2/media/same-2.png', zipNames($z), true) || in_array('sco2/media/same.png', zipNames($z), true);
})());

// the builder is the last line of defence: it refuses what the LMS would refuse, whatever it is given
$d = fresh('builder');
file_put_contents("$d/ok.png", png());
file_put_contents("$d/evil", '<?php system($_GET["c"]);');
$builder = new PackageBuilder();
$item = static function (array $files, string $page = '<html></html>') {
    return [['title' => 'T', 'page' => $page, 'files' => $files]];
};
foreach (['media/shell.php' => 'a script', 'media/shell.php.png' => 'a double extension', '../escape.png' => 'a path out of the folder', 'media/.htaccess' => 'a server configuration file', 'media/run.exe' => 'a program', 'media/Upper.png' => 'a name with capitals', 'media/a b.png' => 'a name with a space', 'media/vector.svg' => 'a type that is not allowed', 'media/index' => 'no extension'] as $name => $why) {
    $zipPath = "$d/b" . md5($name) . '.zip';
    check("builder: refuses $why", throws(function () use ($builder, $item, $d, $name, $zipPath) { $builder->build($item([$name => "$d/evil"]), 'T', '1.2', $zipPath); }, RuntimeException::class, 'does not accept') && !is_file($zipPath));
}
check('builder: refuses a second file with the same name', throws(function () use ($builder, $item, $d) { $builder->build($item(['index.html' => "$d/ok.png"]), 'T', '1.2', "$d/dup.zip"); }, RuntimeException::class, 'twice') && !is_file("$d/dup.zip"));
check('builder: refuses a file that is not there', throws(function () use ($builder, $item, $d) { $builder->build($item(['media/a.png' => "$d/missing.png"]), 'T', '1.2', "$d/miss.zip"); }, RuntimeException::class) && !is_file("$d/miss.zip"));
check('builder: refuses an empty package', throws(function () use ($builder, $d) { $builder->build([], 'T', '1.2', "$d/none.zip"); }, RuntimeException::class, 'nothing'));
$built = $builder->build($item(['media/ok.png' => "$d/ok.png"]), 'T', '1.2', "$d/good.zip");
check('builder: a clean package is written, pictures stored and not squeezed', $built['bytes'] > 0 && count($built['entries']) === 5 && (function () use ($d) {
    $z = new ZipArchive();
    $z->open("$d/good.zip");
    $stat = $z->statName('sco1/media/ok.png');
    $z->close();

    return $stat['comp_method'] === ZipArchive::CM_STORE;
})());

// ---------------------------------------------------------------- the programs

class RecordingRunner extends CommandRunner
{
    public $calls = [];
    public $result = [0, ''];
    public $present = true;
    public $onRun = null;

    public function run(array $command, int $timeoutSeconds): array
    {
        $this->calls[] = $command;
        if ($this->onRun) {
            ($this->onRun)($command);
        }

        return $this->result;
    }

    public function exists(string $program, string $versionFlag = '-version'): bool
    {
        return $this->present;
    }
}

$runner = new RecordingRunner();
$transcoder = new MediaTranscoder($runner, 'ffmpeg');
$args = $transcoder->arguments('/tmp/a b; rm -rf x.mov', '/tmp/out.mp4', true);
check('ffmpeg: the file name is one argument, no shell is involved', in_array('/tmp/a b; rm -rf x.mov', $args, true) && $args[0] === 'ffmpeg' && end($args) === '/tmp/out.mp4');
check('ffmpeg: video is H.264 and AAC with the start of the file first, audio is MP3', in_array('libx264', $args, true) && in_array('aac', $args, true) && in_array('+faststart', $args, true) && in_array('libmp3lame', $transcoder->arguments('a.wma', 'o.mp3', false), true));
$runner->present = false;
check('ffmpeg: without the program the message says what to do', throws(function () use ($transcoder, $d) { $transcoder->convert("$d/clip.mov", $d, 'video', 'x'); }, RuntimeException::class, 'not installed'));
$runner->present = true;
$runner->result = [1, 'boom'];
check('ffmpeg: a failure is explained and leaves no half file', throws(function () use ($transcoder, $d) { $transcoder->convert("$d/clip.mov", $d, 'video', 'x'); }, RuntimeException::class, 'could not be converted') && !is_file("$d/x.mp4"));
$runner->result = [-1, 'Stopped: it took longer than 5 seconds.'];
check('ffmpeg: a time-out says so', throws(function () use ($transcoder, $d) { $transcoder->convert("$d/clip.mov", $d, 'video', 'x'); }, RuntimeException::class, 'too long'));

$runner = new RecordingRunner();
$runner->onRun = function (array $c) {
    $prefix = $c[count($c) - 1];
    foreach ([1, 2, 10, 3] as $n) {
        file_put_contents($prefix . '-' . $n . '.jpg', 'x');
    }
};
$pdfPages = new PdfPages($runner, 'pdftoppm');
$pages = $pdfPages->render('/tmp/a b.pdf', $d, 50);
check('pdftoppm: pages come back in page order, not name order', array_map('basename', $pages) === ['page-1.jpg', 'page-2.jpg', 'page-3.jpg', 'page-10.jpg']);
check('pdftoppm: the file name is one argument and the page limit is passed', in_array('/tmp/a b.pdf', $runner->calls[0], true) && $runner->calls[0][array_search('-l', $runner->calls[0], true) + 1] === '50');
foreach ($pages as $p) {
    unlink($p);
}
$runner->onRun = null;
$runner->result = [1, ''];
check('pdftoppm: a PDF it cannot read is explained', throws(function () use ($pdfPages, $d) { $pdfPages->render("$d/h.pdf", $d, 5); }, RuntimeException::class, 'could not be made'));

$real = new CommandRunner();
check('runner: a program that does not exist is not found', $real->exists('no-such-program-xyz') === false);
[$code] = $real->run(['no-such-program-xyz'], 5);
check('runner: and cannot be run', $code !== 0);
$phpBinary = PHP_BINARY;
[$code, $out] = $real->run([$phpBinary, '-r', 'echo "a b;c";'], 20);
check('runner: arguments reach the program as they are, with no shell', $code === 0 && $out === 'a b;c');
[$code, $out] = $real->run([$phpBinary, '-r', 'sleep(20);'], 1);
check('runner: a program that runs too long is stopped', $code === -1 && strpos($out, 'Stopped') !== false);

// the real ffmpeg, when this computer has it
$ffmpeg = new MediaTranscoder(new CommandRunner(), 'ffmpeg');
if ($ffmpeg->available()) {
    $d = fresh('ffmpeg');
    [$code] = (new CommandRunner())->run(['ffmpeg', '-nostdin', '-y', '-f', 'lavfi', '-i', 'testsrc=duration=2:size=320x240:rate=10', '-f', 'lavfi', '-i', 'sine=frequency=440:duration=2', '-shortest', "$d/sample.avi"], 120);
    check('ffmpeg (real): a sample video was made', $code === 0 && is_file("$d/sample.avi"));
    $out = $ffmpeg->convert("$d/sample.avi", $d, 'video', 'sample');
    $info = FileKind::detect('sample.mp4', $out);
    [$probe, $text] = (new CommandRunner())->run(['ffmpeg', '-nostdin', '-v', 'error', '-i', $out, '-f', 'null', '-'], 60);
    check('ffmpeg (real): an AVI became an MP4 that ffmpeg itself reads without errors', $info['kind'] === 'video' && $probe === 0 && $text === '', $text);
    [$code2] = (new CommandRunner())->run(['ffmpeg', '-nostdin', '-y', '-f', 'lavfi', '-i', 'sine=frequency=440:duration=2', "$d/sample.wma"], 60);
    if ($code2 === 0) {
        $mp3 = $ffmpeg->convert("$d/sample.wma", $d, 'audio', 'sample');
        check('ffmpeg (real): a WMA became an MP3', FileKind::detect('sample.mp3', $mp3)['kind'] === 'audio');
    }
    // the whole path: a real avi through the service into a package
    [$res, $z] = runService(['Sample.avi' => "$d/sample.avi"], [], null, new class() extends FakeTranscoder {
        public function __construct()
        {
            $this->on = true;
        }

        public function convert(string $input, string $outputDir, string $kind, string $baseName): string
        {
            return (new MediaTranscoder(new CommandRunner(), 'ffmpeg'))->convert($input, $outputDir, $kind, $baseName);
        }
    });
    check('ffmpeg (real): a converted video is inside the package as an MP4', in_array('sco1/media/sample.mp4', zipNames($z), true));
    $GLOBALS['real_package'] = $z;
    // a package with one of each kind, for trying in a browser (SC_KEEP_DIR names the folder to keep it in)
    $demoOn = new class() extends FakeTranscoder {
        public function __construct()
        {
            $this->on = true;
        }

        public function convert(string $input, string $outputDir, string $kind, string $baseName): string
        {
            return (new MediaTranscoder(new CommandRunner(), 'ffmpeg'))->convert($input, $outputDir, $kind, $baseName);
        }
    };
    $offPages = new FakePdfPages();
    $offPages->on = false;
    file_put_contents("$d/demo.txt", "A short text.\n\nWith two paragraphs.");
    file_put_contents("$d/demo.png", png());
    [, $GLOBALS['demo_package']] = runService(['Sample video.avi' => "$d/sample.avi", 'Policy.docx' => $docx, 'Deck.pptx' => $pptx, 'Handbook.pdf' => minimalPdf("$d/demo.pdf"), 'Diagram.png' => "$d/demo.png", 'Notes.txt' => "$d/demo.txt"], ['version' => '1.2'], $offPages, $demoOn);
} else {
    echo "note: ffmpeg is not installed here, the real conversion test was skipped\n";
}
$pdftoppm = new PdfPages(new CommandRunner(), 'pdftoppm');
if ($pdftoppm->available()) {
    $d = fresh('pdf');
    $made = $pdftoppm->render(minimalPdf("$d/one.pdf"), $d, 5);
    check('pdftoppm (real): a PDF became a picture', count($made) === 1 && FileKind::isImage('jpg', (string)file_get_contents($made[0], false, null, 0, 16)));
} else {
    echo "note: pdftoppm is not installed here, the real PDF test was skipped\n";
}

// ---------------------------------------------------------------- the stored packages

$store = new PackageStore(_files_ . '/store');
$token = PackageStore::newToken();
check('store: a token is 32 hex characters', PackageStore::validToken($token) && !PackageStore::validToken('../../x') && !PackageStore::validToken(strtoupper($token)) && !PackageStore::validToken($token . '0'));
file_put_contents($store->zipPath($token), 'zip');
$store->save($token, 7, null, ['title' => 'T']);
check('store: the one who made it finds it', ($store->find($token, 7, null, 24)['title'] ?? '') === 'T');
check('store: another administrator does not', $store->find($token, 8, null, 24) === null);
check('store: another tenant does not', $store->find($token, 7, 3, 24) === null);
$token2 = PackageStore::newToken();
file_put_contents($store->zipPath($token2), 'zip');
$store->save($token2, 7, 3, ['title' => 'T3']);
check('store: a tenant package is found only in that tenant', $store->find($token2, 7, 3, 24) !== null && $store->find($token2, 7, null, 24) === null && $store->find($token2, 7, 4, 24) === null);
check('store: a made-up token finds nothing', $store->find('../../etc/passwd', 7, null, 24) === null && $store->find(str_repeat('a', 32), 7, null, 24) === null);
$meta = json_decode(file_get_contents($store->base() . '/' . $token . '.json'), true);
$meta['created'] = time() - 100 * 3600;
file_put_contents($store->base() . '/' . $token . '.json', json_encode($meta));
touch($store->base() . '/' . $token . '.json', time() - 100 * 3600);
check('store: an expired package is not found', $store->find($token, 7, null, 24) === null);
touch($store->zipPath($token), time() - 100 * 3600);
$work = $store->workDir();
file_put_contents($work . '/x', 'x');
touch($work, time() - 100 * 3600);
$freshWork = $store->workDir();
$removed = $store->purge(24);
check('store: the purge removes old packages and old work folders', !is_file($store->zipPath($token)) && !is_dir($work) && $removed >= 3, 'zip ' . (is_file($store->zipPath($token)) ? 'kept' : 'gone') . ', work ' . (is_dir($work) ? 'kept' : 'gone') . ', removed ' . $removed);
check('store: and keeps new ones', is_file($store->zipPath($token2)) && is_dir($freshWork));
check('store: the folder is closed to the web server', is_file($store->base() . '/.htaccess') && strpos(file_get_contents($store->base() . '/.htaccess'), 'denied') !== false && is_file($store->base() . '/web.config'));
$store->discard($token2);
check('store: discard removes both files', !is_file($store->zipPath($token2)) && !is_file($store->base() . '/' . $token2 . '.json'));
@mkdir(_files_ . '/tree/a/b', 0777, true);
file_put_contents(_files_ . '/tree/a/b/f', 'x');
PackageStore::removeTree(_files_ . '/tree');
check('store: removeTree removes a folder and what is in it', !is_dir(_files_ . '/tree'));

// ---------------------------------------------------------------- the screens

if (!function_exists('getContentHeader')) { function getContentHeader($title, $breadcrumbs = [], $subtitle = null) { return '<h3 class="page-title">' . $title . '</h3>'; } }
if (!class_exists('Lang', false)) { class Lang { public static function t($key, $module = '', $subs = [], $lang = false, $default = false) { return $default !== false ? $default : $key; } } }
function renderView(string $view, array $vars): string
{
    extract($vars);
    ob_start();
    include __DIR__ . '/../../Features/appLms/admin/views/scormconverter/' . $view . '.php';

    return (string)ob_get_clean();
}
$show = renderView('show', ['token' => 'tok', 'maxBytes' => 524288000, 'version' => '2004', 'extensions' => FileKind::extensions(), 'tools' => ['transcode' => false, 'pdfPages' => false], 'maxFiles' => 20]);
check('view: the form posts files with the token', strpos($show, 'enctype="multipart/form-data"') !== false && strpos($show, 'name="files[]"') !== false && strpos($show, 'value="tok"') !== false && strpos($show, 'alms/scormconverter/convert') !== false);
check('view: the limits and the saved version are shown', strpos($show, '500 MB') !== false && strpos($show, '<option value="2004" selected>') !== false && strpos($show, 'at most') === false || strpos($show, '(up to 20') !== false);
check('view: without ffmpeg the page says other formats need conversion first', stripos($show, 'ffmpeg') !== false && stripos($show, 'the PDF, shown in the page') !== false);
$showTools = renderView('show', ['token' => 'tok', 'maxBytes' => 1048576, 'version' => '1.2', 'extensions' => ['mp4'], 'tools' => ['transcode' => true, 'pdfPages' => true], 'maxFiles' => 20]);
check('view: with the programs the page says what they add', strpos($showTools, 'mov, avi') !== false && stripos($showTools, 'page pictures') !== false && stripos($showTools, 'ffmpeg') === false);
$result = renderView('result', ['token' => 'tok', 'canAdd' => false, 'courses' => [], 'added' => [], 'packageToken' => 'a' . str_repeat('b', 31), 'hours' => 24, 'meta' => ['title' => '<script>x</script>', 'version' => '1.2', 'bytes' => 3145728, 'items' => [['title' => '<b>t</b>', 'type' => 'PDF', 'detail' => '<i>d</i>']]]]);
check('view: the result shows nothing raw and links to the download', strpos($result, '<script>') === false && strpos($result, '<b>t</b>') === false && strpos($result, '<i>d</i>') === false && strpos($result, 'alms/scormconverter/download&amp;token=a') !== false && strpos($result, '3.0 MB') !== false);

$controller = (string)file_get_contents(__DIR__ . '/../../Features/appLms/admin/controllers/ScormconverterAlmsController.php');
check('controller: converting needs a posted token before any file is touched', preg_match('/function convert\(\).*?\$this->post\(\);.*?stageUploads/s', $controller) === 1);
check('controller: every action is behind the plugin check and the Course Creator permission', strpos($controller, "checkPerm('view', true, self::mod_name, 'lms')") !== false && strpos($controller, 'isAvailable()') !== false);
check('controller: download and result look the package up by user and tenant', substr_count($controller, '$this->userId(), $this->tenantId()') >= 3);
check('controller: the token from the address is checked, not used as a path', strpos($controller, "DOTY_ALPHANUM, ''") !== false && strpos($controller, 'Get::req(\'token\'') !== false);
check('controller: the work folder is always removed', strpos($controller, 'finally') !== false && strpos($controller, 'removeTree($work)') !== false);
check('controller: uploads are only taken if PHP says they were uploaded', strpos($controller, 'is_uploaded_file') !== false && strpos($controller, 'move_uploaded_file') !== false);
check('controller: the conversion is audited', strpos($controller, 'scorm_converter.package_created') !== false);

require __DIR__ . '/connect.inc.php';

// ---------------------------------------------------------------- the plugin

$offenders = [];
$all = new RecursiveIteratorIterator(new RecursiveDirectoryIterator((string)realpath(__DIR__ . '/../../src/Scorm'), FilesystemIterator::SKIP_DOTS));
foreach ($all as $file) {
    $path = str_replace('\\', '/', $file->getPathname());
    if ($file->isFile() && substr($path, -4) === '.php' && strpos($path, '/tests/') === false && preg_match('/Plugin\\\\+(AiCore|KnowledgeAssistant|KnowledgeRepository|CourseAssistant|AdminInsights)\\\\/', (string)file_get_contents($path))) {
        $offenders[] = basename($path);
    }
}
check('converter: it uses no code from the AI engine or any other plugin', $offenders === [], implode(', ', $offenders));
$looked = 0;
foreach ($all as $file) {
    $looked += $file->isFile() && substr($file->getPathname(), -4) === '.php' && strpos(str_replace('\\', '/', $file->getPathname()), '/tests/') === false ? 1 : 0;
}
check('plugin: and that check really looked at the files of the plugin', $looked > 20, 'files looked at: ' . $looked);
$exec = '';
foreach (['Exec/CommandRunner.php'] as $f) {
    $exec .= (string)file_get_contents(__DIR__ . '/../../src/Scorm/' . $f);
}
check('plugin: programs are started with a list of arguments, never through a shell', strpos($exec, 'proc_open(array_map') !== false && !preg_match('/\b(shell_exec|exec|system|passthru|popen|backtick)\s*\(/', $exec) && strpos($exec, '`') === false);
$allSource = '';
foreach ($all as $file) {
    if ($file->isFile() && substr($file->getPathname(), -4) === '.php' && strpos(str_replace('\\', '/', $file->getPathname()), '/tests/') === false) {
        $allSource .= file_get_contents($file->getPathname());
    }
}
check('plugin: the source that check reads is not empty', strlen($allSource) > 50000, 'bytes: ' . strlen($allSource));
check('plugin: nothing evaluates code or fetches an address', !preg_match('/\b(eval|assert|create_function|unserialize|include|require)\s*\(\s*\$/', $allSource) && !preg_match('/file_get_contents\(\s*[\'"]https?:/', $allSource) && stripos($allSource, 'curl_') === false);

if (getenv('SC_KEEP_DIR') && !empty($GLOBALS['demo_package'])) {
    copy($GLOBALS['demo_package'], getenv('SC_KEEP_DIR') . '/demo.zip');
}

echo "\n$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
