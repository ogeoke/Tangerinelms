<?php

/**
 * Developer test of the Ebooks mobile API (plugins/Ebooks/src/Integration/MobileApi.php) against a scratch MySQL database, with the same stand-ins as
 * ebooks_mysql.php. The routes (api/lib/api.ebooks.php) are thin: they check the person and send the answer.
 *
 *   EBK_DB_NAME=ebk_api_test php plugins/Ebooks/tests/api_mysql.php
 */

mb_internal_encoding('UTF-8');
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Plugin\\Ebooks\\';
    if (strpos($class, $prefix) === 0) {
        $file = $root . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

mysqli_report(MYSQLI_REPORT_OFF);
$host = getenv('EBK_DB_HOST') ?: '127.0.0.1';
$user = getenv('EBK_DB_USER') ?: 'root';
$pass = getenv('EBK_DB_PASS') ?: '';
$port = (int)(getenv('EBK_DB_PORT') ?: 3306);
$name = getenv('EBK_DB_NAME') ?: 'ebk_test';
$admin = new mysqli($host, $user, $pass, '', $port);
$admin->query('CREATE DATABASE IF NOT EXISTS `' . $name . '` CHARACTER SET utf8mb4');
$db = new mysqli($host, $user, $pass, $name, $port);
$db->set_charset('utf8mb4');

function sql_query($sql)
{
    global $db;
    $r = $db->query($sql);
    if ($r === false) {
        throw new RuntimeException('SQL error: ' . $db->error . ' in: ' . $sql);
    }

    return $r;
}
function sql_fetch_assoc($r) { return $r instanceof mysqli_result ? $r->fetch_assoc() : null; }
function sql_fetch_row($r) { return $r instanceof mysqli_result ? $r->fetch_row() : null; }
function sql_escape_string($s) { global $db; return $db->real_escape_string((string)$s); }
function sql_insert_id() { global $db; return $db->insert_id; }
function sql_affected_rows($l = null) { global $db; return $db->affected_rows; }
function sql_get_current_date() { return 'NOW()'; }
function sql_get_limit($count, $offset = 0) { return ' LIMIT ' . (int)$count . ' OFFSET ' . (int)$offset . ' '; }
function sql_column_exists($table, $column): bool
{
    global $db;
    $r = $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $db->real_escape_string($table) . "' AND COLUMN_NAME = '" . $db->real_escape_string($column) . "'");

    return $r && (int)$r->fetch_row()[0] > 0;
}

use Plugin\Ebooks\Repository\AssignmentRepository;
use Plugin\Ebooks\Repository\BookRepository;
use Plugin\Ebooks\Repository\CategoryRepository;
use Plugin\Ebooks\Repository\FavouriteRepository;
use Plugin\Ebooks\Repository\ProgressRepository;
use Plugin\Ebooks\Service\Assignments;
use Plugin\Ebooks\Service\BookService;
use Plugin\Ebooks\Service\EpubReader;
use Plugin\Ebooks\Service\Library;
use Plugin\Ebooks\Support\Audit;
use Plugin\Ebooks\Support\Files;
use Plugin\Ebooks\Support\Settings;
use Plugin\Ebooks\Support\TenantScope;

$failures = 0;
function check(string $what, bool $ok, $detail = ''): void
{
    global $failures;
    if (!$ok) {
        ++$failures;
        echo 'FAIL: ' . $what . ($detail !== '' ? ' (' . (is_string($detail) ? $detail : json_encode($detail)) . ')' : '') . "\n";
    } else {
        echo 'ok: ' . $what . "\n";
    }
}

// ---- tables ------------------------------------------------------------------------------------------
sql_query('DROP TABLE IF EXISTS ebk_assignment, ebk_favourite, ebk_progress, ebk_book, ebk_category, core_user, core_group');
sql_query('CREATE TABLE core_user (idst INT PRIMARY KEY, userid VARCHAR(255), firstname VARCHAR(255), lastname VARCHAR(255), tenant_id INT NULL)');
sql_query('CREATE TABLE core_group (idst INT PRIMARY KEY, groupid VARCHAR(255))');
foreach (array_filter(array_map('trim', explode(';', file_get_contents($root . '/db/mysqli/install.sql')))) as $statement) {
    $statement = trim(preg_replace('/^--.*$/m', '', $statement));
    if ($statement !== '') {
        sql_query($statement);
    }
}
check('the tables are made by the install script', true);
sql_query("INSERT INTO core_user (idst, userid, firstname, lastname, tenant_id) VALUES (1, '/ada', 'Ada', 'Obi', NULL), (2, '/bola', 'Bola', 'Eze', NULL), (3, '/chidi', 'Chidi', 'Nwosu', NULL), (50, '/hauwa', 'Hauwa', 'Musa', 7)");
sql_query("INSERT INTO core_group (idst, groupid) VALUES (700, '/fncroles/analyst'), (701, '/oc_10')");

// ---- stand-ins -----------------------------------------------------------------------------------------
$tmp = sys_get_temp_dir() . '/ebk_test_' . getmypid();
@mkdir($tmp . '/in', 0777, true);
Files::$base = $tmp . '/files';
Files::$mover = static function (string $from, string $to): bool { return copy($from, $to); };
TenantScope::$override = 0;
TenantScope::$userTenant = static function (int $userId): int { return $userId === 50 ? 7 : 0; };
Settings::$override = ['ebooks_max_mb' => '5', 'ebooks_storage_mb' => '0'];
$audit = [];
Audit::$sink = static function (string $action, string $summary, array $context) use (&$audit): void { $audit[] = ['action' => $action, 'context' => $context]; };
Assignments::$groupsOf = static function (int $userId): array { return $userId === 2 ? [700, 701] : []; };

$makePdf = static function (string $path, int $pages = 3): void {
    $body = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Count " . $pages . " /Kids [] >>\nendobj\n";
    for ($i = 0; $i < $pages; $i++) {
        $body .= (3 + $i) . " 0 obj\n<< /Type /Page /Parent 2 0 R >>\nendobj\n";
    }
    file_put_contents($path, $body . "%%EOF\n");
};
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$makeEpub = static function (string $path) use ($png): void {
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('mimetype', 'application/epub+zip');
    $zip->addFromString('META-INF/container.xml', '<?xml version="1.0"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="OEBPS/content.opf" media-type="application/oebps-package+xml"/></rootfiles></container>');
    $zip->addFromString('OEBPS/content.opf', '<?xml version="1.0"?><package xmlns="http://www.idpf.org/2007/opf" version="3.0"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>The Test Book</dc:title><dc:creator>Test Author</dc:creator><meta name="cover" content="cover-img"/></metadata>'
        . '<manifest><item id="nav" href="nav.xhtml" media-type="application/xhtml+xml" properties="nav"/><item id="c1" href="text/one.xhtml" media-type="application/xhtml+xml"/><item id="c2" href="text/two.xhtml" media-type="application/xhtml+xml"/>'
        . '<item id="cover-img" href="images/cover.png" media-type="image/png"/><item id="pic" href="images/pic.png" media-type="image/png"/><item id="vec" href="images/v.svg" media-type="image/svg+xml"/></manifest><spine><itemref idref="c1"/><itemref idref="c2"/></spine></package>');
    $zip->addFromString('OEBPS/nav.xhtml', '<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops"><body><nav epub:type="toc"><ol><li><a href="text/one.xhtml">First chapter</a></li><li><a href="text/two.xhtml#x">Second chapter</a></li></ol></nav></body></html>');
    $zip->addFromString('OEBPS/text/one.xhtml', '<?xml version="1.0"?><html xmlns="http://www.w3.org/1999/xhtml"><head><title>x</title><style>body{display:none}</style><script>alert(1)</script></head><body onload="alert(2)"><h1 onclick="alert(3)">One</h1>'
        . '<p style="color:red" class="x">Hello <b>world</b> <a href="two.xhtml">inside</a> <a href="https://example.com/a" onclick="x()">outside</a> <a href="javascript:alert(4)">js</a></p>'
        . '<img src="../images/pic.png" alt="a pic" onerror="alert(5)"/><img src="https://evil.example/x.png"/><img src="../images/v.svg"/><iframe src="https://evil.example"></iframe><form action="x"><input name="a"/></form><svg><script>alert(6)</script></svg></body></html>');
    $zip->addFromString('OEBPS/text/two.xhtml', '<html xmlns="http://www.w3.org/1999/xhtml"><body><h2>Two</h2><p>Second chapter text.</p></body></html>');
    $zip->addFromString('OEBPS/images/cover.png', $png);
    $zip->addFromString('OEBPS/images/pic.png', $png);
    $zip->addFromString('OEBPS/images/v.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(7)</script></svg>');
    $zip->close();
};
$upload = static function (string $path, string $name, int $error = UPLOAD_ERR_OK): array {
    return ['name' => $name, 'tmp_name' => $path, 'error' => $error, 'size' => is_file($path) ? filesize($path) : 0];
};
$input = static function (array $more = []): array {
    return $more + ['title' => 'A book', 'author' => 'Someone', 'description' => 'Text', 'category_id' => 0, 'status' => 'draft'];
};

$service = new BookService();
$books = new BookRepository();

use Plugin\Ebooks\Integration\ApiException;
use Plugin\Ebooks\Integration\MobileApi;

$api = new MobileApi();
$refused = static function (callable $f): int {
    try {
        $f();
    } catch (ApiException $e) {
        return $e->status();
    }

    return 0;
};

// the books: a draft PDF, a published EPUB (no download), a published PDF with download allowed and a cover
$pdf = $tmp . '/in/real.pdf';
$makePdf($pdf, 3);
$r = $service->create($input(['title' => 'Draft PDF']), $upload($pdf, 'a.pdf'), null, 1);
$draftId = $r['id'];
$epubFile = $tmp . '/in/real.epub';
$makeEpub($epubFile);
$r = $service->create($input(['title' => 'The EPUB book', 'status' => 'published']), $upload($epubFile, 'b.epub'), null, 1);
$epubId = $r['id'];
$coverPng = $tmp . '/in/cover.png';
file_put_contents($coverPng, $png);
$r = $service->create($input(['title' => 'Open PDF', 'status' => 'published', 'allow_download' => 1]), $upload($pdf, 'c.pdf'), $upload($coverPng, 'cover.png'), 1);
$openId = $r['id'];
$r = $service->create($input(['title' => 'Plain PDF', 'status' => 'published']), $upload($pdf, 'd.pdf'), null, 1);
$plainId = $r['id'];

$lib = $api->library(1);
$ids = array_column($lib['books'], 'id');
check('api library: the visible books are listed, the hidden one is not', in_array($epubId, $ids, true) && in_array($openId, $ids, true) && !in_array($draftId, $ids, true), $ids);
check('api library: nothing is recent before anything is read', $lib['recent'] === [] && $lib['favourites'] === []);
$one = array_values(array_filter($lib['books'], static function ($b) use ($openId) { return $b['id'] === $openId; }))[0];
check('api library: a book has the fields the app needs', $one['title'] === 'Open PDF' && $one['format'] === 'pdf' && $one['hasCover'] === true && $one['canDownload'] === true && $one['progress'] === null && $one['favourite'] === false && array_key_exists('category', $one) && !array_key_exists('file_key', $one) && !array_key_exists('cover_key', $one), $one);
check('api library: a search finds by title', array_column($api->library(1, 'epub')['books'], 'id') === [$epubId]);
check('api book: a visible book comes with its description', $api->book(1, $openId)['description'] === 'Text');
check('api book: a hidden book and an unknown one are "not found"', $refused(function () use ($api, $draftId) { $api->book(1, $draftId); }) === 404 && $refused(function () use ($api) { $api->book(1, 99999); }) === 404);
TenantScope::$override = 7;
check('api library: a person of another company sees no book of this one, and cannot open one', $api->library(50)['books'] === [] && $refused(function () use ($api, $openId) { $api->book(50, $openId); }) === 404);
TenantScope::$override = 0;

$p = $api->saveProgress(1, $openId, 2, 3);
check('api progress: the page is saved and the percent is returned', $p['position'] === 2 && $p['total'] === 3 && $p['finished'] === false && $p['percent'] > 0, $p);
check('api library: a book that is being read is in recent, with its progress', array_column($api->library(1)['recent'], 'id') === [$openId] && $api->book(1, $openId)['progress']['position'] === 2);
check('api progress: a hidden book cannot be written to', $refused(function () use ($api, $draftId) { $api->saveProgress(1, $draftId, 1, 3); }) === 404);
check('api favourite: the mark is switched on and off', $api->toggleFavourite(1, $openId)['favourite'] === true && count($api->library(1)['favourites']) === 1 && $api->toggleFavourite(1, $openId)['favourite'] === false);

$ch = $api->chapter(1, $epubId, 1);
check('api chapter: an EPUB chapter comes as safe HTML with its total', $ch['index'] === 1 && $ch['total'] === 2 && strpos($ch['html'], 'Hello') !== false && stripos($ch['html'], '<script') === false && stripos($ch['html'], 'onerror') === false, substr($ch['html'], 0, 200));
check('api chapter: its pictures are asked from the API', strpos($ch['html'], 'ebooks/asset?id=' . $epubId . '&') !== false, $ch['html']);
check('api chapter: a PDF has no chapters, a missing chapter is not found', $refused(function () use ($api, $openId) { $api->chapter(1, $openId, 1); }) === 404 && $refused(function () use ($api, $epubId) { $api->chapter(1, $epubId, 9); }) === 404);
preg_match('/asset\?id=\d+&(?:amp;)?p=([^"&]+)/', $ch['html'], $pm);
$asset = $api->asset(1, $epubId, rawurldecode($pm[1] ?? ''));
check('api asset: a picture of the EPUB comes with its type, an unknown path is not found', $asset['mime'] === 'image/png' && $refused(function () use ($api, $epubId) { $api->asset(1, $epubId, '../../../etc/passwd'); }) === 404);

check('api file: the PDF of a visible book is allowed, an EPUB is not sent as a file, a hidden book is not found', $api->fileOf(1, $openId, 'file')['id'] === $openId && $refused(function () use ($api, $epubId) { $api->fileOf(1, $epubId, 'file'); }) === 404 && $refused(function () use ($api, $draftId) { $api->fileOf(1, $draftId, 'file'); }) === 404);
TenantScope::$override = 7;
check('api file: a person of another company is told not found', $refused(function () use ($api, $openId) { $api->fileOf(50, $openId, 'file'); }) === 404);
TenantScope::$override = 0;
check('api cover: a book with a cover is allowed, a book without one is not found', $api->fileOf(1, $openId, 'cover')['id'] === $openId && $refused(function () use ($api, $plainId) { $api->fileOf(1, $plainId, 'cover'); }) === 404);
$audit = [];
Audit::$channel = 'API';
check('api download: a book that does not allow it is refused and nothing is written to the log', $refused(function () use ($api, $epubId) { $api->fileOf(1, $epubId, 'download'); }) === 403 && $audit === []);
$api->fileOf(1, $openId, 'download');
check('api download: an allowed download is written to the audit log with Via: API', count($audit) === 1 && $audit[0]['context']['Via'] === 'API' && $audit[0]['action'] === 'Ebook Downloaded', $audit);
Audit::$channel = '';

echo $failures === 0 ? "\nAll checks passed.\n" : "\n" . $failures . " check(s) failed.\n";
exit($failures === 0 ? 0 : 1);
