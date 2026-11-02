<?php

/**
 * Developer test of the free course library and the orders, against a scratch MySQL database (its tables are dropped and made again from
 * db/mysqli/update.sql). The LMS is not needed: the few LMS functions the plugin calls are stood in for, the network, the course administration and the
 * SCORM importer are replaced by the test hooks of the classes.
 *
 *   MP_DB_HOST=127.0.0.1 MP_DB_PORT=3306 MP_DB_USER=root MP_DB_PASS= MP_DB_NAME=mp_test php plugins/Marketplace/tests/library.php
 */

mb_internal_encoding('UTF-8');
define('IN_FORMA', true);
$root = dirname(__DIR__);
require_once $root . '/lib/autoload.php';

$db = new mysqli(getenv('MP_DB_HOST') ?: '127.0.0.1', getenv('MP_DB_USER') ?: 'root', getenv('MP_DB_PASS') ?: '', '', (int)(getenv('MP_DB_PORT') ?: 3306));
mysqli_report(MYSQLI_REPORT_OFF);
$name = getenv('MP_DB_NAME') ?: 'mp_test';
$db->query('DROP DATABASE IF EXISTS `' . $name . '`');
$db->query('CREATE DATABASE `' . $name . '` CHARACTER SET utf8mb4');
$db->select_db($name);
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
function sql_escape_string($s) { global $db; return $db->real_escape_string((string)$s); }
function sql_insert_id() { global $db; return $db->insert_id; }
function sql_get_limit($count, $offset = 0, $pagination = false) { return ' LIMIT ' . (int)$count . ' OFFSET ' . (int)$offset . ' '; }
function getTenantQuery($table) { return ''; }

// the tables, made by the real update script of the plugin (the statements are split as the Plugin manager splits them)
$sqlText = preg_replace('/--(.*)[^$]/', '', (string)file_get_contents($root . '/db/mysqli/update.sql'));
foreach (preg_split("/;([\s]*)[\n\r]/", $sqlText) as $statement) {
    if (trim($statement) !== '') {
        sql_query(trim($statement));
    }
}

use Plugin\Marketplace\Client\CourseMaker;
use Plugin\Marketplace\Client\Delivery;
use Plugin\Marketplace\Client\LibraryClient;
use Plugin\Marketplace\Client\OrderRepository;
use Plugin\Marketplace\Client\PackageImporter;
use Plugin\Marketplace\Library\LibraryRepository;
use Plugin\Marketplace\Library\LibraryService;
use Plugin\Marketplace\Library\SiteAuth;
use Plugin\Marketplace\Support\Audit;
use Plugin\Marketplace\Support\Http;
use Plugin\Marketplace\Support\Settings;

$failed = 0;
$check = static function (bool $ok, string $what) use (&$failed): void {
    echo ($ok ? 'ok   ' : 'FAIL ') . $what . PHP_EOL;
    if (!$ok) {
        $failed++;
    }
};

$tmp = sys_get_temp_dir() . '/mp_test_' . bin2hex(random_bytes(4));
mkdir($tmp);
LibraryService::$storageDir = $tmp . '/library';
Delivery::$tempDir = $tmp;

/** a small SCORM package */
function mp_zip(string $path, array $files): string
{
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $name => $body) {
        $zip->addFromString($name, $body);
    }
    $zip->close();

    return $path;
}
$good = mp_zip($tmp . '/good.zip', ['imsmanifest.xml' => '<manifest/>', 'index.html' => '<html>hi</html>']);

$events = [];
Audit::$sink = static function (string $action, string $type, array $context, string $result) use (&$events): void {
    $events[] = [$type, $result, $context];
};

// ---- the package checks --------------------------------------------------------------------------------
$check(LibraryService::packageProblem($good) === null, 'package: a zip with imsmanifest.xml at its top is accepted');
$check(LibraryService::packageProblem(mp_zip($tmp . '/nomanifest.zip', ['index.html' => 'x'])) !== null, 'package: a zip without imsmanifest.xml is refused');
$check(LibraryService::packageProblem(mp_zip($tmp . '/slip.zip', ['imsmanifest.xml' => 'x', '../evil.php' => '<?php'])) !== null, 'package: a file that tries to leave its folder is refused');
$check(LibraryService::packageProblem(mp_zip($tmp . '/abs.zip', ['imsmanifest.xml' => 'x', '/etc/passwd' => 'x'])) !== null, 'package: an absolute path is refused');
file_put_contents($tmp . '/notzip.zip', 'this is not a zip');
$check(LibraryService::packageProblem($tmp . '/notzip.zip') !== null, 'package: a file that is not a zip is refused');
$check(LibraryService::packageProblem($tmp . '/missing.zip') !== null, 'package: no file is refused');
$check(LibraryService::metaProblem(['title' => '  ']) !== null && LibraryService::metaProblem(['title' => 'A', 'hours' => 'x']) !== null && LibraryService::metaProblem(['title' => 'A', 'hours' => 2]) === null, 'meta: a title is needed and the hours are a number');

// ---- the library (Zercom side) -------------------------------------------------------------------------
$svc = new LibraryService();
$repo = new LibraryRepository();
$made = $svc->create(['title' => 'Information Security Awareness', 'summary' => 'Stay safe online.', 'description' => "Para one.\n\nPara two.", 'category' => 'Compliance', 'hours' => 1.5, 'language' => 'en', 'terms' => 'Free to use.'], $good, null, 1);
$id = (int)($made['id'] ?? 0);
$check($id > 0, 'library: a course is added as a draft');
$check($repo->course($id)['status'] === 'draft' && (int)$repo->course($id)['version'] === 1, 'library: it starts as a draft, version 1');
$check($repo->countCourses('published') === 0, 'library: a draft is not in the published list');
$check(isset($svc->create(['title' => ''], $good, null, 1)['error']) && isset($svc->create(['title' => 'X'], $tmp . '/notzip.zip', null, 1)['error']), 'library: a course without a title, or with a bad package, is refused');
$check($svc->setStatus($id, 'published') && $repo->countCourses('published') === 1, 'library: published, it is in the list');
$check($repo->categories() === ['Compliance'], 'library: the categories are those of the published courses');
$check(count($repo->courses('published', 'security')) === 1 && count($repo->courses('published', 'nothing like it')) === 0 && count($repo->courses('published', '', 'Compliance')) === 1, 'library: search by words and by category');
$check(count($repo->courses('published', "100%' OR '1'='1")) === 0, 'library: a search with quotes and a percent sign is only text');
$view = LibraryService::publicView($repo->course($id));
$check(!isset($view['package_file']) && !isset($view['image_file']) && $view['package_sha256'] === hash_file('sha256', $good) && $view['version'] === 1, 'library: a client site sees the words, the size and the checksum, never the file names');
$replaced = $svc->replacePackage($id, mp_zip($tmp . '/v2.zip', ['imsmanifest.xml' => '<manifest v="2"/>']));
$check(($replaced['version'] ?? 0) === 2 && $repo->course($id)['package_sha256'] === hash_file('sha256', $tmp . '/v2.zip'), 'library: a new package raises the version and the checksum');
$check($svc->setStatus($id, 'withdrawn') && $repo->countCourses('published') === 0, 'library: a withdrawn course is no longer listed');
$svc->setStatus($id, 'published');

// ---- the client sites ---------------------------------------------------------------------------------
$key = SiteAuth::newKey();
$siteId = $repo->insertSite('Bank A', SiteAuth::hash($key), 1);
$auth = new SiteAuth($repo);
$check(strlen($key) === 48 && $repo->site($siteId)['key_hash'] === SiteAuth::hash($key) && strpos(json_encode($repo->site($siteId)), $key) === false, 'sites: only the hash of the key is kept');
$check($auth->authenticate((string)$siteId, $key) !== null, 'sites: the right id and key are accepted');
$check($auth->authenticate((string)$siteId, 'wrong') === null && $auth->authenticate('999', $key) === null && $auth->authenticate('', '') === null && $auth->authenticate("1 OR 1=1", $key) === null, 'sites: a wrong key, an unknown site, an empty or odd id are refused');
$repo->setSiteStatus($siteId, 'blocked');
$check($auth->authenticate((string)$siteId, $key) === null, 'sites: a blocked site is refused');
$repo->setSiteStatus($siteId, 'active');
$repo->recordDownload($siteId, $id, 1);
$check($repo->downloadCounts()[$id] === ['downloads' => 1, 'sites' => 1], 'sites: downloads are counted for each course');

// ---- the client: a free course -------------------------------------------------------------------------
$info = LibraryService::publicView($repo->course($id));
$GLOBALS['mp_package'] = $tmp . '/v2.zip';
$GLOBALS['mp_calls'] = [];
$GLOBALS['mp_bad_checksum'] = false;
Http::$transport = static function (string $url, array $headers, ?string $saveTo) use (&$info): array {
    $GLOBALS['mp_calls'][] = $url;
    $json = static function ($data): array { return ['status' => 200, 'body' => json_encode(['success' => true, 'data' => $data]), 'error' => null]; };
    if (strpos($url, '/course?') !== false) {
        $d = $info;
        if ($GLOBALS['mp_bad_checksum']) {
            $d['package_sha256'] = str_repeat('a', 64);
        }

        return $json($d);
    }
    if (strpos($url, '/package?') !== false) {
        copy($GLOBALS['mp_package'], $saveTo);

        return ['status' => 200, 'body' => '', 'error' => null];
    }
    if (strpos($url, '/image?') !== false) {
        return ['status' => 404, 'body' => '', 'error' => null];
    }

    return ['status' => 404, 'body' => '', 'error' => null];
};
$created = [];
CourseMaker::$creator = static function (array $params) use (&$created): int {
    $created[] = $params;

    return 100 + count($created);
};
$imported = [];
PackageImporter::$import = static function (string $zip, int $courseId, int $userId, string $title) use (&$imported): array {
    $imported[] = [$courseId, $userId, $title, ZipArchive::class && is_file($zip)];

    return ['package_id' => 5, 'item_id' => 6];
};
$library = ['endpoint' => 'https://zercom.example/api/marketplace', 'siteID' => (string)$siteId, 'siteKey' => $key, 'verify' => true];
$orders = new OrderRepository();
$delivery = new Delivery(new LibraryClient($library), $orders);
Settings::$override = ['marketplace_auto_publish' => 'on'];

$r = $delivery->addFree($id, 9);
$order = $orders->find((int)$r['order_id']);
$check($r['ok'] && $r['status'] === 'live' && $order['status'] === 'live' && (int)$order['local_course_id'] === 101, 'free: the course is made, filled and live in one step');
$check($created[0]['course_status'] === 0 && $created[0]['course_subs'] === 0 && strpos($created[0]['course_descr'], '<p>Para one.</p>') !== false && $created[0]['course_medium_time'] === '90', 'free: the course is made closed, with its description as paragraphs and the hours as minutes');
$check($imported === [[101, 9, 'Information Security Awareness', true]], 'free: the package went into that course with the file in hand');
$check((int)$order['remote_version'] === 2, 'free: the version that was taken is kept');
$check(!glob($tmp . '/marketplace_*.zip'), 'free: the downloaded file is removed afterwards');
$headersSeen = true;
$check(count(array_filter($GLOBALS['mp_calls'], static function ($u) { return strpos($u, 'https://zercom.example/api/marketplace/') === 0; })) === count($GLOBALS['mp_calls']), 'free: only the library address was called');
$again = $delivery->addFree($id, 9);
$check(!$again['ok'] && (int)$again['order_id'] === (int)$order['id'] && count($created) === 1, 'free: the same course is not added twice');

// not set up, library down, refused key, gone
$none = new Delivery(new LibraryClient(['endpoint' => '', 'siteID' => '', 'siteKey' => '', 'verify' => true]), $orders);
$r = $none->addFree(5, 9);
$check(!$r['ok'] && strpos($r['message'], 'not set up') !== false, 'free: a site without library settings gets a plain message');
$check(count($orders->all()) === 1, 'free: a failed lookup leaves no request behind');
Http::$transport = static function (): array { return ['status' => 0, 'body' => '', 'error' => 'The library could not be reached (timeout).']; };
$r = (new Delivery(new LibraryClient($library), $orders))->addFree(6, 9);
$check(!$r['ok'] && strpos($r['message'], 'could not be reached') !== false, 'free: a library that does not answer gives a plain message');
Http::$transport = static function (): array { return ['status' => 401, 'body' => '{"success":false}', 'error' => null]; };
$r = (new Delivery(new LibraryClient($library), $orders))->addFree(6, 9);
$check(!$r['ok'] && strpos($r['message'], 'did not accept this site') !== false, 'free: a refused key says so');
Http::$transport = static function (): array { return ['status' => 200, 'body' => '<html>not json</html>', 'error' => null]; };
$r = (new Delivery(new LibraryClient($library), $orders))->addFree(6, 9);
$check(!$r['ok'] && strpos($r['message'], 'does not understand') !== false, 'free: an answer that is not the library\'s is not trusted');

// a damaged package, then a retry that works
$id2 = (int)$svc->create(['title' => 'Second course', 'hours' => 1], $good, null, 1)['id'];
$svc->setStatus($id2, 'published');
$info = LibraryService::publicView($repo->course($id2));
$GLOBALS['mp_package'] = $good;
$GLOBALS['mp_bad_checksum'] = true;
Http::$transport = static function (string $url, array $headers, ?string $saveTo) use (&$info): array {
    $json = static function ($data): array { return ['status' => 200, 'body' => json_encode(['success' => true, 'data' => $data]), 'error' => null]; };
    if (strpos($url, '/course?') !== false) {
        $d = $info;
        if ($GLOBALS['mp_bad_checksum']) {
            $d['package_sha256'] = str_repeat('a', 64);
        }

        return $json($d);
    }
    if (strpos($url, '/package?') !== false) {
        copy($GLOBALS['mp_package'], $saveTo);

        return ['status' => 200, 'body' => '', 'error' => null];
    }

    return ['status' => 404, 'body' => '', 'error' => null];
};
$delivery = new Delivery(new LibraryClient($library), $orders);
$before = count($created);
$r = $delivery->addFree($id2, 9);
$check(!$r['ok'] && $r['status'] === 'failed' && strpos($r['message'], 'damaged') !== false, 'free: a package that does not match its checksum is refused');
$failedOrder = $orders->find((int)$r['order_id']);
$check($failedOrder['status'] === 'failed' && strpos((string)$failedOrder['failure'], 'damaged') !== false && (int)$failedOrder['local_course_id'] === 102, 'free: the order keeps the reason and its hidden course');
$check($orders->openFor('free', (string)$id2) === null, 'free: a failed order is not a wanted one, so it can be tried again');
$GLOBALS['mp_bad_checksum'] = false;
$r = $delivery->retry((int)$failedOrder['id'], 9);
$check($r['ok'] && $r['status'] === 'live' && count($created) === $before + 1 && (int)$orders->find((int)$failedOrder['id'])['local_course_id'] === 102, 'free: trying again uses the same hidden course and goes through');
$check($orders->find((int)$failedOrder['id'])['failure'] === null, 'free: a good retry clears the reason');
$check(!$delivery->retry((int)$failedOrder['id'], 9)['ok'], 'free: an order that is not failed cannot be tried again');

// the importer refuses (for example the room of the course)
$id3 = (int)$svc->create(['title' => 'Third course'], $good, null, 1)['id'];
$svc->setStatus($id3, 'published');
$info = LibraryService::publicView($repo->course($id3));
PackageImporter::$import = static function (): array { throw new RuntimeException('The course does not have enough free space for this package.'); };
$r = $delivery->addFree($id3, 9);
$check(!$r['ok'] && $r['status'] === 'failed' && strpos($r['message'], 'free space') !== false, 'free: when the course cannot take the package the reason is shown');
PackageImporter::$import = static function () use (&$imported): array { $imported[] = ['again']; return []; };

// the site keeps added courses closed
Settings::$override = ['marketplace_auto_publish' => 'off'];
$id4 = (int)$svc->create(['title' => 'Fourth course'], $good, null, 1)['id'];
$svc->setStatus($id4, 'published');
$info = LibraryService::publicView($repo->course($id4));
$r = $delivery->addFree($id4, 9);
$check($r['ok'] && $r['status'] === 'delivered' && strpos($r['message'], 'closed to learners') !== false, 'free: a site that keeps new courses closed stops at "delivered"');
Settings::$override = [];

// ---- a partner course ---------------------------------------------------------------------------------
$r = $delivery->requestPartner('CS-77', 'Credit Risk Basics', 25, 1250.0, 9, 'A partner course.');
$p = $orders->find((int)$r['order_id']);
$check($r['ok'] && $r['status'] === 'approved' && $p['source'] === 'partner' && (int)$p['num_users'] === 25 && (float)$p['price'] === 1250.0 && $p['local_course_id'] !== null, 'partner: the request is kept and its hidden course is made');
$check(!$delivery->requestPartner('CS-77', 'Credit Risk Basics', 25, 1250.0, 9)['ok'], 'partner: the same request is not made twice');
$check(!$delivery->attachPackage((int)$p['id'], $tmp . '/nomanifest.zip', 9)['ok'], 'partner: a package that is not SCORM is refused');
PackageImporter::$import = static function (string $zip, int $courseId) use (&$imported): array { $imported[] = ['partner', $courseId]; return []; };
$r = $delivery->attachPackage((int)$p['id'], $good, 9);
$check($r['ok'] && $r['status'] === 'live' && $orders->find((int)$p['id'])['status'] === 'live' && end($imported) === ['partner', (int)$p['local_course_id']], 'partner: the package given by an administrator goes into the prepared course and opens it');
$check(!$delivery->attachPackage((int)$p['id'], $good, 9)['ok'], 'partner: a package cannot be given twice');
$r2 = $delivery->requestPartner('CS-88', 'Another', 1, 10.0, 9);
$check($delivery->cancel((int)$r2['order_id']) && $orders->find((int)$r2['order_id'])['status'] === 'cancelled' && !$delivery->cancel((int)$p['id']), 'partner: a request can be cancelled until it is live');
$check(!isset($orders->find((int)$p['id'])['password']) && count($orders->all('partner')) === 2 && count($orders->all('free')) === 4, 'orders: the list can be taken by source');
$check($orders->insert('free', "x'; DROP TABLE marketplace_order; --", "T'itle", 1) > 0 && count($orders->all()) === 7, 'orders: quotes in a value are only text');

// ---- the audit log -------------------------------------------------------------------------------------
$types = array_unique(array_column($events, 0));
$check(in_array('marketplace.free_course_added', $types, true) && in_array('marketplace.library_published', $types, true) && in_array('marketplace.library_created', $types, true) && in_array('marketplace.order_cancelled', $types, true), 'audit: the steps write their events');
$failedEvents = array_filter($events, static function ($e) { return $e[1] === 'failed'; });
$check(count($failedEvents) >= 2 && strpos(json_encode($events), 'Para one') === false && strpos(json_encode($events), $key) === false, 'audit: failures are recorded with a reason, never the words of a course or a key');
$doc = (string)file_get_contents($root . '/AUDIT.md');
preg_match_all('/^\| `(marketplace\.[a-z_]+)` \|/m', $doc, $m);
$documented = array_unique($m[1]);
$inCode = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
    $path = str_replace('\\', '/', (string)$file);
    if (substr($path, -4) !== '.php' || strpos($path, '/tests/') !== false) {
        continue;
    }
    preg_match_all("/'(marketplace\.[a-z_]+)'/", (string)file_get_contents($path), $found);
    $inCode = array_merge($inCode, $found[1]);
}
$inCode = array_unique($inCode);
sort($documented);
sort($inCode);
$check($documented === $inCode && $inCode !== [], 'audit: AUDIT.md lists exactly the event types in the code (' . json_encode(array_merge(array_diff($inCode, $documented), array_diff($documented, $inCode))) . ')');

// clean up
array_map('unlink', glob($tmp . '/library/*') ?: []);
@rmdir($tmp . '/library');
array_map('unlink', glob($tmp . '/*') ?: []);
@rmdir($tmp);
$db->query('DROP DATABASE `' . $name . '`');

echo PHP_EOL . ($failed === 0 ? 'all checks passed' : $failed . ' check(s) failed') . PHP_EOL;
exit($failed === 0 ? 0 : 1);
