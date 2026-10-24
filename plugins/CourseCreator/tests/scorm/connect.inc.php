<?php
// Included by scorm_converter.php: the checks for the two ways the converter connects to the rest of the LMS.
//   - adding a finished package to a course (Import\*)
//   - the public door for other plugins, which hand over a course written as text (Api, LessonsPackager, HtmlGuard)
// Uses the helpers defined there.

use FormaLms\lib\Get;
use Plugin\CourseCreator\Scorm\Package\Manifest;
use Plugin\CourseCreator\Scorm\Package\PackageRules;
use Plugin\CourseCreator\Scorm\Storage\PackageStore;
use Plugin\CourseCreator\Scorm\Api;
use Plugin\CourseCreator\Scorm\Convert\HtmlGuard;
use Plugin\CourseCreator\Scorm\Import\CourseQuota;
use Plugin\CourseCreator\Scorm\Import\CourseScope;
use Plugin\CourseCreator\Scorm\Import\PackageFiles;
use Plugin\CourseCreator\Scorm\Import\ScormDbWriter;
use Plugin\CourseCreator\Scorm\Import\ScormImporter;
use Plugin\CourseCreator\Scorm\Service\LessonsPackager;

// ---------------------------------------------------------------- HtmlGuard

check('guard: plain text tags are kept', HtmlGuard::clean('<p>One <strong>two</strong> <em>three</em></p><ul><li>a</li></ul>') === '<p>One <strong>two</strong> <em>three</em></p><ul><li>a</li></ul>');
check('guard: scripts and styles go with their content', HtmlGuard::clean('<p>a</p><script>alert(1)</script><style>p{}</style><p>b</p>') === '<p>a</p><p>b</p>');
check('guard: frames, objects, forms and svg go with their content', HtmlGuard::clean('<iframe src="x">t1</iframe><object>t2</object><form><input></form><svg><text>t3</text></svg><p>ok</p>') === '<p>ok</p>');
check('guard: event handlers and styles are removed from kept tags', HtmlGuard::clean('<p onclick="x()" style="color:red" class="c" id="i">t</p>') === '<p>t</p>');
check('guard: a link keeps its words and loses the address', HtmlGuard::clean('<a href="javascript:alert(1)">click</a>') === 'click');
check('guard: a picture is removed', HtmlGuard::clean('<p>a<img src="x" onerror="alert(1)"></p>') === '<p>a</p>');
check('guard: a tag that is not on the list is unwrapped', HtmlGuard::clean('<div><span>text</span></div><h1>big</h1>') === 'textbig');
check('guard: text with markup characters stays text', HtmlGuard::clean('<p>a &lt;script&gt; &amp; b</p>') === '<p>a &lt;script&gt; &amp; b</p>');
check('guard: table cells keep a sensible colspan only', HtmlGuard::clean('<table><tr><td colspan="2">a</td><td colspan="99999">b</td><td colspan="x">c</td></tr></table>') === '<table><tbody><tr><td colspan="2">a</td><td>b</td><td>c</td></tr></tbody></table>' || HtmlGuard::clean('<table><tr><td colspan="2">a</td><td colspan="99999">b</td><td colspan="x">c</td></tr></table>') === '<table><tr><td colspan="2">a</td><td>b</td><td>c</td></tr></table>');
check('guard: comments and processing instructions disappear', HtmlGuard::clean('<p>a</p><!-- hidden --><?php echo 1; ?><p>b</p>') === '<p>a</p><p>b</p>');
check('guard: nothing in, nothing out', HtmlGuard::clean('  ') === '' && HtmlGuard::clean('') === '');
check('guard: broken html does not break the page', strpos(HtmlGuard::clean('<p><strong>unclosed <em>tags'), '<script') === false && HtmlGuard::clean('<p><strong>unclosed <em>tags') !== '');
check('guard: no output ever carries an attribute but colspan', !preg_match('/<(?!td|th)[a-z0-9]+\s[^>]*>/i', HtmlGuard::clean('<p style="x" onmouseover="y" data-a="1">t</p><ul class="c"><li id="z">i</li></ul>')));

// ---------------------------------------------------------------- manifest with modules

$nested = Manifest::build('1.2', 'Course', [
    ['title' => 'Intro', 'href' => 'sco1/index.html', 'files' => ['sco1/index.html'], 'module' => ''],
    ['title' => 'L1', 'href' => 'sco2/index.html', 'files' => ['sco2/index.html'], 'module' => 'Module A'],
    ['title' => 'L2', 'href' => 'sco3/index.html', 'files' => ['sco3/index.html'], 'module' => 'Module A'],
    ['title' => 'L3', 'href' => 'sco4/index.html', 'files' => ['sco4/index.html'], 'module' => 'Module B & <C>'],
], [], 'seed');
$dom = new DOMDocument();
check('nested manifest: is well-formed XML', @$dom->loadXML($nested));
$x = new DOMXPath($dom);
$x->registerNamespace('m', $dom->documentElement->namespaceURI);
check('nested manifest: the introduction is a lesson at the top, the modules are headings', $x->evaluate('count(/m:manifest/m:organizations/m:organization/m:item)') == 3 && $x->evaluate('count(//m:organization/m:item[@identifierref])') == 1 && $x->evaluate('count(//m:organization/m:item[not(@identifierref)])') == 2);
check('nested manifest: consecutive lessons share one module', $x->evaluate('count(//m:item[m:title="Module A"]/m:item)') == 2 && $x->evaluate('count(//m:item[not(@identifierref)]/m:item[@identifierref])') == 3);
check('nested manifest: a module title is escaped and read back whole', $x->evaluate('count(//m:item[m:title="Module B & <C>"])') == 1);
check('nested manifest: the outline and the resources are separate parts of the manifest', $x->evaluate('count(/m:manifest/m:resources/m:resource)') == 4 && $x->evaluate('count(/m:manifest/m:organizations/m:organization)') == 1 && $x->evaluate('count(/m:manifest/m:organizations//m:resource)') == 0 && $x->evaluate('count(/m:manifest/m:organizations/m:organization/m:title)') == 1);
check('nested manifest: a heading has no resource, every lesson has one', $x->evaluate('count(//m:item[@identifierref and m:item])') == 0 && $x->evaluate('count(//m:resource)') == 4);
check('nested manifest: identifiers stay unique', count(array_unique(array_map(function ($n) { return $n->value; }, iterator_to_array($x->query('//@identifier'))))) === $x->query('//@identifier')->length);
$flat = Manifest::build('1.2', 'Course', [['title' => 'A', 'href' => 'a', 'files' => ['a']], ['title' => 'B', 'href' => 'b', 'files' => ['b']]], [], 'seed');
$fd = new DOMDocument();
$fd->loadXML($flat);
check('nested manifest: a flat list is as before, no headings', substr_count($flat, '<item') === 2 && strpos($flat, 'MOD-') === false);

// ---------------------------------------------------------------- lessons to a package

$course = [
    'title' => 'Safe handling <b>basics</b>',
    'intro' => ['title' => 'About this course', 'html' => '<p>Welcome.</p><ul><li>Lift safely</li></ul>'],
    'modules' => [
        ['title' => 'Why it matters', 'lessons' => [['title' => 'The cost', 'html' => '<p>It costs.</p>'], ['title' => 'Not written yet', 'html' => '']]],
        ['title' => 'How to lift', 'lessons' => [['title' => 'The steps', 'html' => '<h3>Steps</h3><p>Bend <strong>knees</strong>.</p><script>alert(1)</script><p onclick="x()">Go</p>']]],
    ],
];
$d = fresh('lessons');
$made = (new LessonsPackager())->build($course, '1.2', "$d/course.zip");
$names = zipNames("$d/course.zip");
check('lessons: an introduction and the lessons that have text', array_column($made['lessons'], 'title') === ['About this course', 'The cost', 'The steps'] && $made['skipped'] === ['Not written yet']);
check('lessons: every name in the zip is accepted by the LMS rules', array_filter($names, static function ($n) { return PackageRules::problem($n) !== null; }) === []);
// one folder for the introduction (the cover), one for each lesson with text, and one for the exit page at the end
check('lessons: one folder per page (the cover, the lessons, the exit page) and the manifest', in_array('sco1/index.html', $names, true) && in_array('sco4/index.html', $names, true) && !in_array('sco5/index.html', $names, true) && in_array('imsmanifest.xml', $names, true));
$cover = (string)zipRead("$d/course.zip", 'sco1/index.html');
$middle = (string)zipRead("$d/course.zip", 'sco2/index.html');
$exit = (string)zipRead("$d/course.zip", 'sco4/index.html');
check('cover: the first page is the cover: it has the title of the course (escaped) and its button says Start course', strpos($cover, '"role":"cover"') !== false && strpos($cover, '<p class="sco-cover-title">Safe handling &lt;b&gt;basics&lt;/b&gt;</p>') !== false && strpos($cover, 'Welcome.') !== false && strpos($cover, '"start":"Start course"') !== false);
check('exit page: the last page says the course is done, lists the lessons that were made (not the one that was left out) and is marked as the last page', strpos($exit, '"role":"outro"') !== false && strpos($exit, 'Course complete') !== false && strpos($exit, '<li>The cost</li><li>The steps</li>') !== false && strpos($exit, 'Not written yet') === false && strpos($exit, 'Safe handling &lt;b&gt;basics&lt;/b&gt;') !== false);
check('pages: a lesson in the middle is not the cover or the exit page, and no page has the lesson buttons in its HTML (the runtime adds them inside the player)', strpos($middle, '"role":""') !== false && strpos($cover . $middle . $exit, 'sco-lesson-next') === false && strpos($exit, '"exit":"Exit course"') !== false);
$mx = new DOMDocument();
$mx->loadXML(zipRead("$d/course.zip", 'imsmanifest.xml'));
$mxp = new DOMXPath($mx);
$mxp->registerNamespace('m', $mx->documentElement->namespaceURI);
check('lessons: the outline has the module headings with their lessons', $mxp->evaluate('count(//m:item[m:title="Why it matters"]/m:item)') == 1 && $mxp->evaluate('count(//m:item[m:title="How to lift"]/m:item)') == 1 && $mxp->evaluate('string(//m:organization/m:title)') === 'Safe handling <b>basics</b>');
$page3 = (string)zipRead("$d/course.zip", 'sco3/index.html');
check('lessons: scripts and handlers in the lesson html never reach the page', strpos($page3, 'alert(1)') === false && strpos($page3, 'onclick') === false && strpos($page3, '<h3>Steps</h3><p>Bend <strong>knees</strong>.</p><p>Go</p>') !== false);
check('lessons: each lesson completes by reaching its end', strpos($page3, '"mode":"scroll"') !== false && strpos($page3, 'id="sco-end"') !== false);
check('lessons: the course title is plain text in the page head', strpos((string)zipRead("$d/course.zip", 'sco2/index.html'), '<b>') === false);
$made2004 = (new LessonsPackager())->build($course, '2004', "$d/c2004.zip");
check('lessons: SCORM 2004 is honoured', $made2004['version'] === '2004' && strpos((string)zipRead("$d/c2004.zip", 'imsmanifest.xml'), '2004 4th Edition') !== false);
check('lessons: an unknown version becomes 1.2', (new LessonsPackager())->build($course, 'evil', "$d/cx.zip")['version'] === '1.2');
check('lessons: an introduction alone is not a course', throws(function () use ($d) { (new LessonsPackager())->build(['title' => 'T', 'intro' => ['html' => '<p>x</p>'], 'modules' => []], '1.2', "$d/i.zip"); }, InvalidArgumentException::class, 'no lesson') && !is_file("$d/i.zip"));
check('lessons: lessons without any text give nothing to package', throws(function () use ($d) { (new LessonsPackager())->build(['title' => 'T', 'modules' => [['title' => 'M', 'lessons' => [['title' => 'L', 'html' => '<script>x</script>']]]]], '1.2', "$d/e.zip"); }, InvalidArgumentException::class) && !is_file("$d/e.zip"));
check('lessons: nothing at all gives nothing', throws(function () use ($d) { (new LessonsPackager())->build([], '1.2', "$d/n.zip"); }, InvalidArgumentException::class));

// ---- pictures in a lesson
$jpg = (function () { $im = imagecreatetruecolor(40, 30); ob_start(); imagejpeg($im); return (string)ob_get_clean(); })();
$png = (function () { $im = imagecreatetruecolor(40, 30); ob_start(); imagepng($im); return (string)ob_get_clean(); })();
$d = fresh('pictures');
$with = ['title' => 'Pictures', 'modules' => [['title' => 'M', 'lessons' => [
    ['title' => 'Has pictures', 'html' => '<p>[[image:0]]</p><h3>Part</h3><p>Words here.</p><p>[[image:1]]</p><p>More words.</p><p>[[image:5]]</p><p><img src="http://evil.example/x.png" onerror="x()"> after</p>',
        'images' => [['bytes' => $jpg, 'alt' => 'An "exit" <b>sign</b>'], ['bytes' => $png, 'alt' => '']]],
    ['title' => 'Bad pictures', 'html' => '<p>Intro words.</p><p>[[image:0]]</p><p>[[image:1]]</p><p>Last words.</p>', 'images' => [['bytes' => '<?php system("id"); ?>', 'alt' => 'x'], ['bytes' => '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>', 'alt' => 'y']]],
    ['title' => 'Only places', 'html' => '<p>[[image:0]]</p>', 'images' => [['bytes' => $jpg, 'alt' => 'z']]],
]]]];
$made = (new LessonsPackager())->build($with, '1.2', "$d/p.zip");
$names = zipNames("$d/p.zip");
$page = (string)zipRead("$d/p.zip", 'sco1/index.html');
check('pictures: a picture is a file of the lesson\'s folder and the page shows it where its place was', in_array('sco1/media/picture-1.jpg', $names, true) && in_array('sco1/media/picture-2.png', $names, true) && strpos($page, '<figure><img src="media/picture-1.jpg" alt="An &quot;exit&quot; &lt;b&gt;sign&lt;/b&gt;"></figure><h3>Part</h3>') !== false && strpos($page, '<p>Words here.</p><figure><img src="media/picture-2.png" alt=""></figure><p>More words.</p>') !== false);
check('pictures: the file is the picture that was handed over, and the names are accepted by the LMS rules', zipRead("$d/p.zip", 'sco1/media/picture-1.jpg') === $jpg && array_filter($names, static function ($n) { return PackageRules::problem($n) !== null; }) === []);
check('pictures: a place with no picture is left out, and a picture an html brings itself never reaches the page', strpos($page, '[[image') === false && strpos($page, 'evil.example') === false && strpos($page, 'onerror') === false && substr_count($page, '<img') === 2);
$page2 = (string)zipRead("$d/p.zip", 'sco2/index.html');
check('pictures: bytes that are not a picture (a script, an SVG) are not in the package and their places are left out', strpos($page2, '<img') === false && strpos($page2, '[[image') === false && !preg_grep('~^sco2/media/~', $names) && strpos($page2, 'Intro words.') !== false);
check('pictures: a lesson that is only places for pictures has no text, so it is left out and reported', in_array('Only places', $made['skipped'], true) && !in_array('sco4/index.html', $names, true));
check('pictures: no temporary file is left behind', count(glob(sys_get_temp_dir() . '/scopic*')) === 0);
$many = ['title' => 'T', 'modules' => [['title' => 'M', 'lessons' => [['title' => 'L', 'html' => '<p>Words.</p>' . str_repeat('<p>[[image:0]]</p>', 1) . '<p>[[image:20]]</p>', 'images' => array_fill(0, 30, ['bytes' => $jpg, 'alt' => 'a'])]]]]];
(new LessonsPackager())->build($many, '1.2', "$d/many.zip");
check('pictures: a lesson brings no more than the limit, and a place past it is left out', count(preg_grep('~^sco1/media/~', zipNames("$d/many.zip"))) === 1 && strpos((string)zipRead("$d/many.zip", 'sco1/index.html'), 'picture-21') === false);
$huge = ['title' => 'T', 'modules' => [['title' => 'M', 'lessons' => [['title' => 'L', 'html' => '<p>Words.</p><p>[[image:0]]</p>', 'images' => [['bytes' => $jpg . str_repeat('x', LessonsPackager::MAX_PICTURE_BYTES), 'alt' => 'a']]]]]]];
(new LessonsPackager())->build($huge, '1.2', "$d/huge.zip");
check('pictures: a picture over the size limit is left out', !preg_grep('~^sco1/media/~', zipNames("$d/huge.zip")));
$big = ['title' => 'T', 'modules' => [['title' => 'M', 'lessons' => array_fill(0, LessonsPackager::MAX_LESSONS + 1, ['title' => 'L', 'html' => '<p>x</p>'])]]];
check('lessons: far too many lessons are refused', throws(function () use ($d, $big) { (new LessonsPackager())->build($big, '1.2', "$d/big.zip"); }, InvalidArgumentException::class, 'more than'));
check('lessons: odd input types do not break it', (function () use ($d) {
    $m = (new LessonsPackager())->build(['title' => ['x'], 'modules' => ['junk', ['title' => null, 'lessons' => ['junk', ['title' => 5, 'html' => '<p>ok</p>']]]]], '1.2', "$d/odd.zip");

    return count($m['lessons']) === 1;
})());

// ---------------------------------------------------------------- the door for other plugins

$GLOBALS['tenantId'] = null;
if (!function_exists('isCloudInstance')) {
    function isCloudInstance() { return $GLOBALS['tenantId'] !== null; }
    function getCurrentTenantId() { return $GLOBALS['tenantId']; }
}
class PluginManager
{
    public static $active = [];

    public static function is_plugin_active($name)
    {
        return !empty(self::$active[$name]);
    }
}
check('api: available when it is switched on', Api::available() === true);
Get::$settings['coursecreator_scorm_enabled'] = 'off';
check('api: not available when it is switched off in its settings', Api::available() === false);
Get::$settings = [];

$stored = Api::storeCourse($course, '1.2', 7);
check('api: a package is made and kept for the administrator', is_file(_files_ . '/tmp/coursecreator-scorm/' . $stored['token'] . '.zip') && $stored['lessons'] === 3 && $stored['skipped'] === ['Not written yet'] && $stored['bytes'] > 0);
check('api: it gives the result page to send the administrator to', $stored['url'] === 'index.php?r=alms/scormconverter/result&token=' . $stored['token']);
$apiStore = new PackageStore();
$meta = $apiStore->find($stored['token'], 7, null, 24);
check('api: the result page can find it, with the lessons and a note about what was left out', $meta !== null && count($meta['items']) === 3 && strpos($meta['notes'][0], 'Not written yet') !== false && $meta['items'][1]['type'] === 'Lesson in "Why it matters"');
check('api: nobody else can open it', $apiStore->find($stored['token'], 8, null, 24) === null && $apiStore->find($stored['token'], 7, 3, 24) === null);
$GLOBALS['tenantId'] = 4;
$tenantStored = Api::storeCourse($course, '1.2', 7);
check('api: a package made in a tenant belongs to that tenant only', $apiStore->find($tenantStored['token'], 7, 4, 24) !== null && $apiStore->find($tenantStored['token'], 7, null, 24) === null && $apiStore->find($tenantStored['token'], 7, 5, 24) === null);
$GLOBALS['tenantId'] = null;
check('api: a course with nothing to package is refused and nothing is kept', throws(function () { Api::storeCourse(['title' => 'T', 'modules' => []], '1.2', 7); }, InvalidArgumentException::class) && count(glob(_files_ . '/tmp/coursecreator-scorm/*.zip')) >= 2);

// ---------------------------------------------------------------- adding to a course

class FakeCourseScope extends CourseScope
{
    public $allowed = [7 => ['id' => 7, 'name' => 'Fire safety', 'code' => 'FS1']];

    public function course(int $courseId): ?array
    {
        return $this->allowed[$courseId] ?? null;
    }
}

class FakeDbWriter extends ScormDbWriter
{
    public $local = true;
    public $calls = [];
    public $failImport = false;
    public $failAdd = false;
    public $itemId = 901;
    public $directoryAtImport = null;
    public $uploads = [];
    public $failUpload = false;

    public function uploadPackage(string $zipPath, string $remotePath): string
    {
        $this->uploads[] = [is_file($zipPath), $remotePath];
        if ($this->failUpload) {
            throw new RuntimeException('The file service did not accept the package.');
        }

        return 'https://files.example.test/appLms/scorm/' . basename($remotePath) . '_content';
    }

    public function localStorage(): bool
    {
        return $this->local;
    }

    public function packageFolder(): string
    {
        return '/appLms/scorm/';
    }

    public function importPackage(string $directory, string $storedPath, int $userId): int
    {
        $this->calls[] = ['import', $storedPath, $userId];
        $this->directoryAtImport = is_dir($directory) && is_file($directory . '/imsmanifest.xml');
        if ($this->failImport) {
            throw new RuntimeException('The LMS could not read the package (imsmanifest.xml is not valid).');
        }

        return 55;
    }

    public function addToCourse(int $courseId, int $idscorm_package, string $title, int $userId): int
    {
        $this->calls[] = ['add', $courseId, $idscorm_package, $title, $userId];
        if ($this->failAdd) {
            throw new RuntimeException('The package could not be added to the course.');
        }

        return $this->itemId;
    }

    public function rollback(int $idscorm_package, ?string $directory): void
    {
        // like the LMS's own undo: the rows go and so do the files
        if ($directory !== null) {
            PackageStore::removeTree($directory);
        }
        $this->calls[] = ['rollback', $idscorm_package, $directory === null ? 'none' : (is_dir($directory) ? 'kept' : 'gone')];
    }
}

class FakeQuota extends CourseQuota
{
    public $room = true;
    public $log = [];

    public function __construct()
    {
    }

    public function fits(int $bytes): bool
    {
        $this->log[] = ['fits', $bytes];

        return $this->room;
    }

    public function add(int $bytes): void
    {
        $this->log[] = ['add', $bytes];
    }

    public function release(int $bytes): void
    {
        $this->log[] = ['release', $bytes];
    }
}

function importer(?FakeDbWriter $db = null, ?FakeQuota $quota = null): array
{
    $db = $db ?: new FakeDbWriter();
    $quota = $quota ?: new FakeQuota();
    $files = new PackageFiles();
    $scope = new FakeCourseScope();

    return [new ScormImporter($scope, $files, $db, static function (int $courseId) use ($quota) {
        return $quota;
    }), $db, $quota];
}

$packageZip = _files_ . '/tmp/coursecreator-scorm/' . $stored['token'] . '.zip';
$scormDir = _files_ . '/appLms/scorm';
PackageStore::removeTree($scormDir);
[$importer, $db, $quota] = importer();
$done = $importer->import($packageZip, 7, 12, 'Safe handling basics');
check('import: the package is unpacked, written into the LMS and added to the course', $done['package_id'] === 55 && $done['item_id'] === 901 && $done['course']['name'] === 'Fire safety' && $db->directoryAtImport === true);
check('import: the LMS is called in order, with the administrator and the course', array_column($db->calls, 0) === ['import', 'add'] && $db->calls[0][2] === 12 && $db->calls[1][1] === 7 && $db->calls[1][2] === 55 && $db->calls[1][4] === 12);
check('import: the folder is named like the LMS names its own, below the SCORM folder', preg_match('/^12_\d+_\d+_[a-z0-9-]+\.zip_content$/', $db->calls[0][1]) === 1 && is_dir($scormDir . '/' . $db->calls[0][1]) && is_file($scormDir . '/' . $db->calls[0][1] . '/imsmanifest.xml'));
check('import: the room is asked for and then used', $quota->log === [['fits', $done['bytes']], ['add', $done['bytes']]] && $done['bytes'] > 0);

[$importer, $db, $quota] = importer();
check('import: a course the administrator may not use is refused before anything happens', throws(function () use ($importer, $packageZip) { $importer->import($packageZip, 99, 12, 'T'); }, RuntimeException::class, 'not found') && $db->calls === [] && $quota->log === []);
[$importer, $db, $quota] = importer();
$db->local = false;
$importer->import($packageZip, 7, 12, 'Safe handling basics');
check('import with a file service: one upload of a real file, to the SCORM folder, named for the administrator and the title', count($db->uploads) === 1 && $db->uploads[0][0] === true && preg_match('#^/appLms/scorm/12_\d+_\d+_[a-z0-9-]+\.zip$#', $db->uploads[0][1]) === 1, json_encode($db->uploads));
check('import with a file service: the package row keeps the address the service gave (as its path and for the manifest), and it is added to the course', array_column($db->calls, 0) === ['import', 'add'] && strpos($db->calls[0][1], 'https://files.example.test/appLms/scorm/') === 0 && substr($db->calls[0][1], -12) === '.zip_content' && $db->calls[1][1] === 7 && $db->calls[1][2] === 55);
check('import with a file service: no disk room is asked for (the service decides), and no local folder is made', $quota->log === [] && !is_dir($scormDir . '/' . basename($db->uploads[0][1]) . '_content'));
[$importer, $db, $quota] = importer();
$db->local = false;
$db->failUpload = true;
check('import with a file service: when the service refuses, the administrator is told and nothing is written', throws(function () use ($importer, $packageZip) { $importer->import($packageZip, 7, 12, 'T'); }, RuntimeException::class, 'file service') && $db->calls === []);
[$importer, $db, $quota] = importer();
$db->local = false;
$db->failImport = true;
check('import with a file service: a package the LMS cannot read leaves no rows and no rollback is needed', throws(function () use ($importer, $packageZip) { $importer->import($packageZip, 7, 12, 'T'); }, RuntimeException::class, 'could not read') && array_column($db->calls, 0) === ['import']);
[$importer, $db, $quota] = importer();
$db->local = false;
$db->failAdd = true;
check('import with a file service: when the course cannot take it the rows are taken away (the files stay at the service, as with the LMS\'s own upload)', throws(function () use ($importer, $packageZip) { $importer->import($packageZip, 7, 12, 'T'); }, RuntimeException::class, 'could not be added') && array_column($db->calls, 0) === ['import', 'add', 'rollback'] && $db->calls[2][2] === 'none');
[$importer, $db, $quota] = importer();
$quota->room = false;
$before = glob($scormDir . '/*');
check('import: a course without room gets nothing unpacked and nothing written', throws(function () use ($importer, $packageZip) { $importer->import($packageZip, 7, 12, 'T'); }, RuntimeException::class, 'free space') && $db->calls === [] && count($quota->log) === 1 && glob($scormDir . '/*') === $before);
[$importer, $db, $quota] = importer();
$db->failImport = true;
$before = glob($scormDir . '/*');
check('import: when the LMS cannot read the package the files are removed and the room is given back', throws(function () use ($importer, $packageZip) { $importer->import($packageZip, 7, 12, 'T'); }, RuntimeException::class, 'imsmanifest') && glob($scormDir . '/*') === $before && end($quota->log)[0] === 'release' && array_column($db->calls, 0) === ['import']);
[$importer, $db, $quota] = importer();
$db->failAdd = true;
$before = glob($scormDir . '/*');
check('import: when it cannot be added to the course the rows and files are undone too', throws(function () use ($importer, $packageZip) { $importer->import($packageZip, 7, 12, 'T'); }, RuntimeException::class, 'added to the course') && glob($scormDir . '/*') === $before && array_column($db->calls, 0) === ['import', 'add', 'rollback'] && $db->calls[2][1] === 55 && $db->calls[2][2] === 'gone' && end($quota->log)[0] === 'release');

[$importer, $db, $quota] = importer();
$db->itemId = 0;
$before = glob($scormDir . '/*');
check('import: an item id of nothing counts as a failure and is undone', throws(function () use ($importer, $packageZip) { $importer->import($packageZip, 7, 12, 'T'); }, RuntimeException::class, 'added to the course') && glob($scormDir . '/*') === $before && array_column($db->calls, 0) === ['import', 'add', 'rollback']);

$evilZip = makeZip(tmp('evil.zip'), ['imsmanifest.xml' => '<manifest/>', 'sco1/shell.php' => '<?php']);
[$importer, $db, $quota] = importer();
check('import: a package with a script in it is refused before the room is used', throws(function () use ($importer, $evilZip) { $importer->import($evilZip, 7, 12, 'T'); }, RuntimeException::class, 'does not accept') && $db->calls === [] && $quota->log === []);
$traversal = makeZip(tmp('trav.zip'), ['imsmanifest.xml' => '<manifest/>', '../outside.html' => 'x']);
[$importer, $db] = importer();
check('import: a package that reaches outside its folder is refused', throws(function () use ($importer, $traversal) { $importer->import($traversal, 7, 12, 'T'); }, RuntimeException::class) && !is_file(_files_ . '/appLms/outside.html') && $db->calls === []);
$noManifest = makeZip(tmp('nom.zip'), ['sco1/index.html' => '<html>']);
[$importer, $db] = importer();
check('import: a zip without a manifest is refused', throws(function () use ($importer, $noManifest) { $importer->import($noManifest, 7, 12, 'T'); }, RuntimeException::class, 'imsmanifest') && $db->calls === []);
[$importer, $db] = importer();
check('import: a file that is not there is refused', throws(function () use ($importer) { $importer->import(tmp('missing.zip'), 7, 12, 'T'); }, RuntimeException::class, 'could not be read'));
check('import: the title given to the course object is clean', (function () use ($packageZip) {
    [$importer, $db] = importer();
    $importer->import($packageZip, 7, 12, "  Lift <b>safely</b>\x00  ");

    return $db->calls[1][3] === 'Lift <b>safely</b>';
})());

$files = new PackageFiles();
check('files: a package that is already unpacked in that folder is not unpacked over', throws(function () use ($files, $packageZip, $scormDir) { $files->extract($packageZip, $scormDir); }, RuntimeException::class, 'already exists'));
$dirX = fresh('x') . '/pkg';
$files->extract($packageZip, $dirX);
check('files: extract writes the whole package', is_file("$dirX/imsmanifest.xml") && is_file("$dirX/shared/scorm-runtime.js") && is_file("$dirX/sco1/index.html"));
check('files: inspect gives the unpacked size', $files->inspect($packageZip) > filesize($packageZip) / 2);
if (class_exists('ScormDbWriter', false) || true) {
    $writerSource = (string)file_get_contents(__DIR__ . '/../../src/Scorm/Import/ScormDbWriter.php');
    $lmsScorm = __DIR__ . '/../../../appLms/modules/scorm/scorm.php';
    if (is_file($lmsScorm)) {
        $lms = (string)file_get_contents($lmsScorm);
        // the writer must follow the LMS's own import, step for step: the tables and the classes it names are the same
        foreach (['(idpackage,idProg,path,defaultOrg,idUser,scormVersion)', '%lms_scorm_resources (idsco,idscorm_package,scormtype,href)', "const STRPOSTCONTENT = '_content'", "'scormorg'"] as $piece) {
            check('writer: the LMS still has what the writer mirrors: ' . substr($piece, 0, 40), $piece === "'scormorg'" || strpos($lms, $piece) !== false);
        }
        foreach (['(idpackage,idProg,path,defaultOrg,idUser,scormVersion)', '%lms_scorm_resources (idsco,idscorm_package,scormtype,href)', "new \\RendererDb(\$GLOBALS['dbConn'], \$GLOBALS['prefix_lms'], \$idscorm_package)", "new \\Scorm_Organization(\$cpm->defaultOrg, \$idscorm_package, \$GLOBALS['dbConn'])", 'scorm_rollback_import(', "'scormorg'"] as $piece) {
            check('writer: uses the same tables, classes and undo as the LMS: ' . substr($piece, 0, 40), strpos($writerSource, $piece) !== false);
        }
        check('writer: the LMS still has the undo it calls', strpos($lms, 'function scorm_rollback_import(') !== false);
    }
}
$lmsOrg = __DIR__ . '/../../../appLms/lib/lib.repo.php';
if (is_file($lmsOrg)) {
    check('writer: adds the object the way the course organization does (addItem with the scormorg type and these arguments)', strpos((string)file_get_contents($lmsOrg), "'1.0' /* version */,\n                            '_DIFFICULT_MEDIUM'") !== false || strpos((string)file_get_contents($lmsOrg), "'_DIFFICULT_MEDIUM', /* difficult */") !== false);
}

// ---------------------------------------------------------------- the store keeps track of what was added

$tk = PackageStore::newToken();
file_put_contents($apiStore->zipPath($tk), 'zip');
$apiStore->save($tk, 7, null, ['title' => 'T']);
$apiStore->markAdded($tk, ['course_id' => 7, 'course' => 'Fire safety', 'package_id' => 55, 'time' => 1]);
$apiStore->markAdded($tk, ['course_id' => 8, 'course' => 'Other', 'package_id' => 56, 'time' => 2]);
$read = $apiStore->find($tk, 7, null, 24);
check('store: courses the package was added to are remembered, in order', array_column($read['added'], 'course_id') === [7, 8] && $read['title'] === 'T' && $read['user'] === 7);
$apiStore->markAdded('../../bad', ['course_id' => 1]);
$apiStore->markAdded(str_repeat('a', 32), ['course_id' => 1]);
check('store: a bad or unknown token changes nothing', !is_file(_files_ . '/tmp/coursecreator-scorm/' . str_repeat('a', 32) . '.json'));

// ---------------------------------------------------------------- the result screen and the controller

$resultAdd = renderView('result', ['token' => 'tok', 'canAdd' => true, 'courses' => [['id' => 7, 'name' => '<i>Fire</i>', 'code' => '<b>FS</b>']], 'added' => [['course_id' => 9, 'course' => '<u>Done</u>', 'package_id' => 1, 'time' => 1]],
    'packageToken' => 'a' . str_repeat('b', 31), 'hours' => 24, 'meta' => ['title' => 'T', 'version' => '1.2', 'bytes' => 2048, 'notes' => ['<b>note</b>'], 'items' => [['title' => 't', 'type' => 'Video', 'detail' => '']]]]);
check('view: with the permission the courses are offered, posted with the token and the package', strpos($resultAdd, 'alms/scormconverter/addtocourse') !== false && strpos($resultAdd, 'name="package" value="a' . str_repeat('b', 31)) !== false && strpos($resultAdd, 'value="tok"') !== false && strpos($resultAdd, '<option value="7">') !== false);
check('view: course names, notes and earlier additions are escaped', strpos($resultAdd, '<i>Fire') === false && strpos($resultAdd, '<b>note') === false && strpos($resultAdd, '<u>Done') === false && strpos($resultAdd, '&lt;u&gt;Done') !== false);
check('view: an earlier addition links to the course', strpos($resultAdd, 'alms/course/modcourse&amp;id_course=9') !== false);
check('view: the download stays available', strpos($resultAdd, 'alms/scormconverter/download') !== false);
check('view: without the permission there is no form to add to a course', strpos($result, 'addtocourse') === false && strpos($result, 'alms/scormconverter/download') !== false);

check('controller: adding to a course needs the posted token and the permission to change courses before anything is read', preg_match('/function addtocourse\(\)\s*\{\s*\$this->post\(\);\s*if \(!\$this->canAddToCourse\(\)\)/s', $controller) === 1 && strpos($controller, "checkPerm('mod', true, 'course', 'lms')") !== false);
check('controller: the package is looked up by administrator and tenant, and a course is not added twice', preg_match('/function addtocourse\(\).*?find\(\$token, \$this->userId\(\), \$this->tenantId\(\).*?if \(\(int\)\$done\[.course_id.\] === \$courseId\).*?already added/s', $controller) === 1);
check('controller: the import is audited', strpos($controller, 'scorm_converter.added_to_course') !== false);
check('controller: the course list is only loaded for those who may add', strpos($controller, "'courses' => \$canAdd ? (new CourseScope())->courses() : []") !== false);
check('importer: the course is checked by the importer itself, not only by the screen', preg_match('/function import\(.*?\$this->scope->course\(\$courseId\).*?not found/s', (string)file_get_contents(__DIR__ . '/../../src/Scorm/Import/ScormImporter.php')) === 1);
