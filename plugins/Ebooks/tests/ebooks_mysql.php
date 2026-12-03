<?php

/**
 * Developer test of the Ebooks plugin against a real MySQL scratch database, with stand-ins for the LMS (the database functions, the tenant, the groups of a
 * person). The books, an EPUB and a PDF are made here; nothing of the LMS is needed.
 *
 *   EBK_DB_HOST=127.0.0.1 EBK_DB_PORT=3306 EBK_DB_USER=root EBK_DB_PASS= EBK_DB_NAME=ebk_test php plugins/Ebooks/tests/ebooks_mysql.php
 *
 * It checks the uploads (what is accepted and what is refused), that every company sees only its own books, the library (published only, progress, favourites,
 * required reading and its due date), the progress rules, the safe reading of an EPUB, the removal of a book with its files, and that the audit document
 * lists exactly the events the code writes.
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

// ---- what is typed -----------------------------------------------------------------------------------
check('validate: a title is needed', $service->validate($input(['title' => '  ']))['ok'] === false);
check('validate: a category of another company or missing is refused', $service->validate($input(['category_id' => 999]))['ok'] === false);
check('validate: a due date that is not a date is refused', $service->validate($input(['due_date' => '2026-02-30']))['ok'] === false);
check('validate: a title is cut to 255 characters and a status outside the list becomes draft', strlen($service->validate($input(['title' => str_repeat('a', 400), 'status' => 'evil']))['data']['title']) === 255 && $service->validate($input(['status' => 'evil']))['data']['status'] === 'draft');

// ---- uploads: refused ----------------------------------------------------------------------------------
$txt = $tmp . '/in/fake.pdf';
file_put_contents($txt, 'just words');
$r = $service->create($input(), $upload($txt, 'fake.pdf'), null, 1);
check('upload: a text file called .pdf is not accepted', $r['ok'] === false && strpos($r['error'], 'not a PDF') !== false, $r);
$exe = $tmp . '/in/run.exe';
file_put_contents($exe, 'MZ....');
check('upload: other kinds of file are refused', $service->create($input(), $upload($exe, 'run.exe'), null, 1)['ok'] === false);
$badzip = $tmp . '/in/bad.epub';
file_put_contents($badzip, 'PK' . str_repeat("\0", 40));
check('upload: an EPUB that cannot be read is refused', $service->create($input(), $upload($badzip, 'bad.epub'), null, 1)['ok'] === false);
check('upload: no file is refused', $service->create($input(), null, null, 1)['ok'] === false && $service->create($input(), $upload('', 'x.pdf', UPLOAD_ERR_NO_FILE), null, 1)['ok'] === false);
check('upload: a failed upload is refused', $service->create($input(), $upload($txt, 'x.pdf', UPLOAD_ERR_PARTIAL), null, 1)['ok'] === false);
$big = $tmp . '/in/big.pdf';
file_put_contents($big, "%PDF-1.4\n" . str_repeat('x', 6 * 1048576));
check('upload: a file over the size limit (5 MB here) is refused', $service->create($input(), $upload($big, 'big.pdf'), null, 1)['ok'] === false);
check('upload: nothing refused left a book behind', count($books->listForAdmin()) === 0);

// ---- uploads: accepted ---------------------------------------------------------------------------------
$pdf = $tmp . '/in/real.pdf';
$makePdf($pdf, 3);
$r = $service->create($input(['title' => 'The PDF book', 'author' => 'P. Author', 'allow_download' => 1]), $upload($pdf, 'My Report.pdf'), null, 1);
check('upload: a PDF is accepted', $r['ok'] === true && $r['id'] > 0, $r);
$pdfId = $r['id'];
$pdfBook = $books->find($pdfId);
check('upload: the PDF is a draft, with its format, size and 3 pages', $pdfBook['status'] === 'draft' && $pdfBook['format'] === 'pdf' && $pdfBook['size_bytes'] === filesize($pdf) && $pdfBook['pages'] === 3 && $pdfBook['allow_download'] === 1, $pdfBook);
check('upload: the file is kept under a random name, not its own', Files::validKey($pdfBook['file_key']) && strpos($pdfBook['file_key'], 'Report') === false && is_file(Files::path($pdfBook['file_key'])) && $pdfBook['original_name'] === 'My Report.pdf');
check('upload: the folder is closed to the web server', is_file(Files::dir() . '/.htaccess') && strpos(file_get_contents(Files::dir() . '/.htaccess'), 'denied') !== false);
$epubFile = $tmp . '/in/real.epub';
$makeEpub($epubFile);
$r = $service->create($input(['title' => 'The EPUB book', 'status' => 'published', 'due_date' => '2026-12-01']), $upload($epubFile, 'book.epub'), null, 1);
check('upload: an EPUB is accepted', $r['ok'] === true, $r);
$epubId = $r['id'];
$epubBook = $books->find($epubId);
check('upload: the EPUB has its 2 chapters and brought its cover', $epubBook['format'] === 'epub' && $epubBook['pages'] === 2 && $epubBook['cover_key'] !== null && is_file(Files::path($epubBook['cover_key'])), $epubBook);
check('upload: a published book has its published date', $epubBook['status'] === 'published' && $epubBook['published_at'] !== null && $epubBook['due_date'] === '2026-12-01');
$coverPng = $tmp . '/in/cover.png';
file_put_contents($coverPng, $png);
$r = $service->create($input(['title' => 'With a cover', 'status' => 'published']), $upload($pdf, 'c.pdf'), $upload($coverPng, 'cover.png'), 1);
check('upload: a cover picture is kept', $r['ok'] && $books->find($r['id'])['cover_key'] !== null && BookService::coverMime($books->find($r['id'])['cover_key']) === 'image/png');
$coverBookId = $r['id'];
$notImage = $tmp . '/in/notimage.png';
file_put_contents($notImage, 'GIF89a but not really');
$r = $service->create($input(['title' => 'Bad cover']), $upload($pdf, 'd.pdf'), $upload($notImage, 'x.png'), 1);
check('upload: a cover that is not a picture is ignored (the book is still added)', $r['ok'] && $books->find($r['id'])['cover_key'] === null);
$books->delete($r['id']);
Settings::$override = ['ebooks_max_mb' => '5', 'ebooks_storage_mb' => '1'];
check('upload: when the space of the company is full no new book is accepted', $service->create($input(['title' => 'Too much']), $upload($big, 'big2.pdf'), null, 1)['ok'] === false);
$small = $tmp . '/in/small.pdf';
$makePdf($small, 1);
Settings::$override = ['ebooks_max_mb' => '5', 'ebooks_storage_mb' => '0'];

// ---- changing a book ---------------------------------------------------------------------------------
$oldKey = $pdfBook['file_key'];
$r = $service->update($pdfId, $input(['title' => 'The PDF book, 2nd', 'status' => 'draft']), $upload($small, 'second.pdf'), null);
$after = $books->find($pdfId);
check('update: a new file replaces the old one and the old file is deleted', $r['ok'] && $after['file_key'] !== $oldKey && !is_file(Files::path($oldKey)) && is_file(Files::path($after['file_key'])) && $after['pages'] === 1 && $after['title'] === 'The PDF book, 2nd');
$r = $service->update($pdfId, $input(['title' => 'The PDF book']), null, null);
check('update: the details can change without a new file', $r['ok'] && $books->find($pdfId)['file_key'] === $after['file_key'] && $books->find($pdfId)['title'] === 'The PDF book');
check('update: a book that does not exist', $service->update(99999, $input(), null, null)['ok'] === false);

// ---- every company sees only its own -------------------------------------------------------------------
TenantScope::$override = 7;
check('company: another company does not find the book by its id', $books->find($pdfId) === null && $books->find($epubId) === null);
check('company: another company has no books in its lists', $books->listForAdmin() === [] && $books->listPublished() === []);
$r = $service->create($input(['title' => 'Seven\'s book', 'status' => 'published']), $upload($small, 's.pdf'), null, 50);
$sevenId = $r['id'];
check('company: the other company can add its own book', $r['ok'] && $books->find($sevenId) !== null);
check('company: its files are in its own folder', strpos(Files::dir(), '/7') !== false && is_file(Files::path($books->find($sevenId)['file_key'])));
check('company: it cannot change or remove the first company\'s book', $service->update($pdfId, $input(['title' => 'Hacked']), null, null)['ok'] === false && $service->delete($pdfId) === false);
check('company: its library shows only its own book', count((new Library())->forUser(50, '', 0)['books']) === 1);
TenantScope::$override = 0;
check('company: the first company does not see the other one\'s book', array_column($books->listPublished(), 'id') !== [] && !in_array($sevenId, array_column($books->listPublished(), 'id'), true));
check('company: the first company\'s book is intact', $books->find($pdfId)['title'] === 'The PDF book');

// ---- categories ----------------------------------------------------------------------------------------
$cats = new CategoryRepository();
$cat = $cats->add('Leadership');
check('category: added; the same name is refused; an empty name is refused', $cat > 0 && $cats->add('Leadership') === 0 && $cats->add('  ') === 0);
check('category: renamed; a name that is already used is refused', $cats->rename($cat, 'Management') && $cats->add('Safety') > 0 && !$cats->rename($cat, 'Safety'));
$books->updateDetails($epubId, ['title' => 'The EPUB book', 'author' => '', 'description' => '', 'category_id' => $cat, 'allow_download' => 0, 'watermark' => 1, 'due_date' => '2026-12-01']);
check('category: a book can be put in it and the list counts it', $cats->all()[0]['books'] === 1 && $books->find($epubId)['category_name'] === 'Management');
$cats->delete($cat);
check('category: removing it keeps the book, without a category', $books->find($epubId) !== null && $books->find($epubId)['category_id'] === null);

// ---- the library ---------------------------------------------------------------------------------------
$books->setStatus($pdfId, 'published');
$lib = new Library();
$view = $lib->forUser(3, '', 0, '2026-11-11');
$ids = array_column($view['books'], 'id');
check('library: everybody sees every published book of the company, and no draft', in_array($pdfId, $ids, true) && in_array($epubId, $ids, true) && in_array($coverBookId, $ids, true));
$books->setStatus($pdfId, 'draft');
check('library: a draft is not shown to learners', !in_array($pdfId, array_column($lib->forUser(3)['books'], 'id'), true) && $books->findPublished($pdfId) === null);
$books->setStatus($pdfId, 'published');
check('library: search by title or author, and by category', count($lib->forUser(3, 'epub book')['books']) === 1 && count($lib->forUser(3, 'pdf book')['books']) === 1 && count($lib->forUser(3, 'nothing like this')['books']) === 0);
check('library: nothing is assigned or read yet', $view['assigned'] === [] && $view['continue'] === [] && $view['favourites'] === []);

// favourites
$fav = new FavouriteRepository();
check('favourite: marked, then unmarked', $fav->toggle(3, $epubId) === true && $fav->has(3, $epubId) && $lib->forUser(3)['favourites'][0]['id'] === $epubId && $fav->toggle(3, $epubId) === false && !$fav->has(3, $epubId));
check('favourite: one person\'s mark is not another\'s', $fav->toggle(3, $epubId) && !$fav->has(2, $epubId));

// progress
$progress = new ProgressRepository();
$row = $progress->save(3, $epubId, 1, 2);
check('progress: the first save starts the book at 0%', $row['position'] === 1 && $row['percent'] === 0 && $row['finished_at'] === '');
$row = $progress->save(3, $pdfId, 5, 10);
check('progress: the percent is worked out here (page 5 of 10 = 44%)', $row['percent'] === 44 && $row['finished_at'] === '', $row);
check('progress: the book now shows under "continue reading"', array_column($lib->forUser(3)['continue'], 'id') === [$pdfId, $epubId] || array_column($lib->forUser(3)['continue'], 'id') === [$epubId, $pdfId]);
$row = $progress->save(3, $pdfId, 99, 10);
check('progress: a page past the end is the last page, and reaching it finishes the book', $row['position'] === 10 && $row['percent'] === 100 && $row['finished_at'] !== '', $row);
$finishedAt = $row['finished_at'];
$row = $progress->save(3, $pdfId, 2, 10);
check('progress: going back does not undo "finished" or the date', $row['finished_at'] === $finishedAt && $row['percent'] === 100 && $row['position'] === 2, $row);
check('progress: a page before the first is the first', $progress->save(3, $epubId, -4, 2)['position'] === 1);
check('progress: a finished book is not under "continue reading"', !in_array($pdfId, array_column($lib->forUser(3)['continue'], 'id'), true));
check('progress: one row for each person and book', (int)sql_fetch_row(sql_query('SELECT COUNT(*) FROM ebk_progress WHERE user_id = 3'))[0] === 2);
check('progress: another person has their own', $progress->of(2, $pdfId) === null);

// required reading
$assign = new Assignments();
$before = count($audit);
$r = $assign->save(1, $epubId, [700, 701]);
check('assign: a group and a node are chosen', $r['ok'] && $r['added'] === 2 && $r['removed'] === 0 && $assign->selection($epubId) === [700, 701], $r);
check('assign: the change is audited with counts, never names', count($audit) === $before + 1 && $audit[count($audit) - 1]['action'] === 'Ebook Assignment Changed' && $audit[count($audit) - 1]['context']['Added'] === '2');
$r = $assign->save(1, $epubId, [700, 701]);
check('assign: a save that changes nothing writes nothing to the audit log', $r['added'] === 0 && $r['removed'] === 0 && count($audit) === $before + 1);
check('assign: the person in the group gets the book, the person outside does not', $assign->bookIdsFor(2) === [$epubId] && $assign->bookIdsFor(3) === []);
$view2 = $lib->forUser(2, '', 0, '2026-11-11');
check('assign: it shows as required, with its due date, in "assigned to you"', $view2['assigned'][0]['id'] === $epubId && $view2['assigned'][0]['due_date'] === '2026-12-01' && $view2['assigned'][0]['overdue'] === false);
$late = $lib->forUser(2, '', 0, '2026-12-15');
check('assign: past the due date and not finished it is overdue', $late['assigned'][0]['overdue'] === true);
$progress->save(2, $epubId, 2, 2);
$done = $lib->forUser(2, '', 0, '2026-12-15');
check('assign: once finished it is no longer required reading, and not overdue', $done['assigned'] === [] && $done['books'][array_search($epubId, array_column($done['books'], 'id'), true)]['overdue'] === false);
check('assign: everybody still sees the book', in_array($epubId, array_column($lib->forUser(3)['books'], 'id'), true));
$r = $assign->save(1, $epubId, [700, 50]);
check('assign: a person of another company is refused and nothing changes', $r['ok'] === false && $assign->selection($epubId) === [700, 701]);
$r = $assign->save(1, $epubId, [2, 3], [2]);
check('assign: a limited administrator cannot choose a person outside their part', $r['ok'] === false);
$r = $assign->save(1, $epubId, [2], [2, 3]);
check('assign: the groups are replaced by the people chosen', $r['ok'] && $r['added'] === 1 && $r['removed'] === 2 && $assign->selection($epubId) === [2]);
check('assign: an unknown book', $assign->save(1, 99999, [2])['ok'] === false);
TenantScope::$override = 7;
check('assign: another company does not see this book\'s choices', $assign->selection($epubId) === [] && (new AssignmentRepository())->bookIdsFor([2]) === []);
TenantScope::$override = 0;

// readers
$readers = $progress->readersOf($epubId);
check('readers: the administrator sees who read, how far and when', count($readers) === 2 && $readers[0]['name'] !== '' && isset($readers[0]['percent']) && !array_key_exists('email', $readers[0]));
$tmp2 = $books->listForAdmin();
$row = null;
foreach ($tmp2 as $b) { if ($b['id'] === $epubId) { $row = $b; } }
check('readers: the book list counts readers and finished', $row['readers'] === 2 && $row['finished'] === 1, $row);

// ---- the EPUB, read safely -----------------------------------------------------------------------------
$epub = EpubReader::open(Files::path($epubBook['file_key']));
check('epub: opened, with its chapters, title and author', $epub !== null && $epub->chapters() === 2 && $epub->title() === 'The Test Book' && $epub->author() === 'Test Author');
$tocItems = $epub->toc();
check('epub: the table of contents has a title for each chapter', array_column($tocItems, 'title') === ['First chapter', 'Second chapter'] && array_column($tocItems, 'index') === [1, 2], $tocItems);
$html = (string)$epub->chapter(1, static function (string $path): string { return 'ASSET:' . $path; });
check('epub: scripts, styles, frames, forms, SVG and handlers are gone', stripos($html, 'script') === false && stripos($html, 'alert') === false && stripos($html, 'iframe') === false && stripos($html, '<form') === false && stripos($html, 'onclick') === false && stripos($html, 'onerror') === false && stripos($html, 'style') === false && stripos($html, '<svg') === false, $html);
check('epub: the text and plain formatting stay', strpos($html, '<h1>One</h1>') !== false && strpos($html, '<b>world</b>') !== false);
check('epub: a picture of the book is given by its path inside the book', strpos($html, 'src="ASSET:OEBPS/images/pic.png"') !== false && strpos($html, 'alt="a pic"') !== false);
check('epub: pictures from other places and SVG pictures are dropped', strpos($html, 'evil.example') === false && strpos($html, 'v.svg') === false);
check('epub: an outside link opens safely; a link inside the book and a javascript link keep their words only', strpos($html, 'href="https://example.com/a"') !== false && strpos($html, 'rel="noopener noreferrer"') !== false && strpos($html, 'two.xhtml') === false && strpos($html, 'javascript') === false && strpos($html, 'inside') !== false);
check('epub: a chapter that does not exist', $epub->chapter(0, static function ($p) { return $p; }) === null && $epub->chapter(3, static function ($p) { return $p; }) === null);
check('epub: a picture is served only from inside the book and only as an image', $epub->asset('OEBPS/images/pic.png')['mime'] === 'image/png' && $epub->asset('OEBPS/images/v.svg') === null && $epub->asset('../../etc/passwd') === null && $epub->asset('OEBPS/../../x.png') === null && $epub->asset('OEBPS/text/one.xhtml') === null && $epub->asset("OEBPS/images/pic.png\0.txt") === null);
check('epub: the path of a picture cannot leave the book', EpubReader::normalize('a/../../b') === '' && EpubReader::normalize('/a//b/./c') === 'a/b/c');
$epub->close();

// ---- keys of files cannot reach other files ------------------------------------------------------------
check('files: only a key made by the plugin names a file', Files::validKey(Files::newKey('pdf')) && !Files::validKey('../x.pdf') && !Files::validKey('a.php') && !Files::validKey('0123456789abcdef0123456789abcdef.php.pdf') && !Files::validKey(''));

// ---- removing ------------------------------------------------------------------------------------------
$files = [$epubBook['file_key'], $epubBook['cover_key']];
check('delete: the book, its readers\' progress, favourites and choices are removed with its files', $service->delete($epubId) === true && $books->find($epubId) === null && !is_file(Files::path($files[0])) && !is_file(Files::path($files[1]))
    && (int)sql_fetch_row(sql_query("SELECT COUNT(*) FROM ebk_progress WHERE book_id = $epubId"))[0] === 0 && (int)sql_fetch_row(sql_query("SELECT COUNT(*) FROM ebk_favourite WHERE book_id = $epubId"))[0] === 0 && (int)sql_fetch_row(sql_query("SELECT COUNT(*) FROM ebk_assignment WHERE book_id = $epubId"))[0] === 0);
check('delete: a book that does not exist', $service->delete($epubId) === false);
check('storage: the bytes the company uses', $books->usedBytes() > 0);

// ---- many books at once ----------------------------------------------------------------------------------
$makePdfInfo = static function (string $path, string $info): void {
    file_put_contents($path, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Count 1 /Kids [] >>\nendobj\n3 0 obj\n<< /Type /Page /Parent 2 0 R >>\nendobj\n4 0 obj\n<< " . $info . " >>\nendobj\ntrailer\n<< /Root 1 0 R /Info 4 0 R >>\n%%EOF\n");
};
$defaults = ['category_id' => 0, 'status' => 'draft', 'allow_download' => false, 'watermark' => true];
$beforeCount = count($books->listForAdmin());

check('bulk: a title is made from a file name', BookService::titleFromName('Safety_Handbook-2026.pdf') === 'Safety Handbook 2026' && BookService::titleFromName('  my.book.v2.EPUB ') === 'my book v2' && BookService::titleFromName('.pdf') === 'Untitled book');

$p1 = $tmp . '/in/info.pdf';
$makePdfInfo($p1, '/Title (The \(Real\) Title) /Author (Jane Doe)');
$r = $service->createFromFile($upload($p1, 'scan0001.pdf'), $defaults, 1);
$b = $books->find($r['id'] ?? 0);
check('bulk: a PDF takes its title and author from its own information, not from its file name', $r['ok'] && $b['title'] === 'The (Real) Title' && $b['author'] === 'Jane Doe' && $r['title'] === 'The (Real) Title', $r);
check('bulk: the book is a draft with the options of the batch', $b['status'] === 'draft' && $b['allow_download'] === 0 && $b['watermark'] === 1 && $b['original_name'] === 'scan0001.pdf');

$p2 = $tmp . '/in/hex.pdf';
$makePdfInfo($p2, '/Title <FEFF00480065006C006C006F> /Author <466F6F>');
$r = $service->createFromFile($upload($p2, 'x.pdf'), $defaults, 1);
check('bulk: a title kept as UTF-16 hex text is read', $r['ok'] && $books->find($r['id'])['title'] === 'Hello' && $books->find($r['id'])['author'] === 'Foo', $r);

$p3 = $tmp . '/in/word.pdf';
$makePdfInfo($p3, '/Title (Microsoft Word - report final.docx) /Author (Someone)');
$r = $service->createFromFile($upload($p3, 'Annual_Report-2025.pdf'), $defaults, 1);
check('bulk: a title that is a file name is ignored (the name of the uploaded file is used)', $r['ok'] && $books->find($r['id'])['title'] === 'Annual Report 2025' && $books->find($r['id'])['author'] === 'Someone', $r);

$p5 = $tmp . '/in/quote.pdf';
$makePdfInfo($p5, '/Title (A Student\220s Writing Guide) /Author (J\366rg M\374ller)');
$r = $service->createFromFile($upload($p5, 'q.pdf'), $defaults, 1);
check('bulk: a typographic apostrophe in PDFDocEncoding is read as an apostrophe, not as a broken sign', $r['ok'] && $books->find($r['id'])['title'] === "A Student\u{2019}s Writing Guide" && $books->find($r['id'])['author'] === "J\u{00F6}rg M\u{00FC}ller", $books->find($r['id'] ?? 0));
$p6 = $tmp . '/in/ctrl.pdf';
$makePdfInfo($p6, '/Title (Clean\002 title\000 here)');
$r = $service->createFromFile($upload($p6, 'c.pdf'), $defaults, 1);
check('bulk: control characters never stay in a title', $r['ok'] && $books->find($r['id'])['title'] === 'Clean title here', $books->find($r['id'] ?? 0));

$p4 = $tmp . '/in/noinfo.pdf';
$makePdf($p4, 2);
$r = $service->createFromFile($upload($p4, 'quality_manual.pdf'), $defaults, 1);
check('bulk: a PDF with no information gets its title from the file name', $r['ok'] && $books->find($r['id'])['title'] === 'quality manual');

$e1 = $tmp . '/in/bulk.epub';
$makeEpub($e1);
$r = $service->createFromFile($upload($e1, 'whatever-name.epub'), ['category_id' => $cats->add('Bulk cat'), 'status' => 'published', 'allow_download' => true, 'watermark' => false], 1);
$b = $books->find($r['id'] ?? 0);
check('bulk: an EPUB takes its title, author and cover from the book', $r['ok'] && $b['title'] === 'The Test Book' && $b['author'] === 'Test Author' && $b['cover_key'] !== null, $b);
check('bulk: the options of the batch are used (category, published, download on, name off)', $b['status'] === 'published' && $b['allow_download'] === 1 && $b['watermark'] === 0 && $b['category_name'] === 'Bulk cat');

$r = $service->createFromFile($upload($e1, 'whatever-name.epub'), $defaults, 1);
check('bulk: the same file (same name and size) is not added twice', $r['ok'] === false && strpos($r['error'], 'already in the library') !== false, $r);
$r = $service->createFromFile($upload($txt, 'notes.pdf'), $defaults, 1);
check('bulk: a file that is not what it says is refused and nothing is left behind', $r['ok'] === false && $books->findDuplicate('notes.pdf', filesize($txt)) === null);
check('bulk: a failed upload is refused', $service->createFromFile($upload('', 'z.pdf', UPLOAD_ERR_PARTIAL), $defaults, 1)['ok'] === false);
check('bulk: seven books were added in this batch (the refused ones added nothing)', count($books->listForAdmin()) === $beforeCount + 7, count($books->listForAdmin()) - $beforeCount);

// another company's batch is its own
TenantScope::$override = 7;
$r = $service->createFromFile($upload($e1, 'whatever-name.epub'), $defaults, 50);
check('bulk: the same file in another company is a new book there (duplicates are checked per company)', $r['ok'] === true && $books->find($r['id'])['title'] === 'The Test Book');
$sevenBatchId = $r['id'];
TenantScope::$override = 0;

// batch actions
$ids = array_column($books->listForAdmin(), 'id');
$draftIds = [];
foreach ($books->listForAdmin('', 'draft') as $d) { $draftIds[] = $d['id']; }
$r = $service->batch('publish', $draftIds);
check('batch: publish the ticked books (the ones already published are skipped)', count($r['done']) === count($draftIds) && $books->listForAdmin('', 'draft') === [], $r);
$r = $service->batch('publish', $draftIds);
check('batch: publishing again changes nothing', $r['done'] === [] && $r['skipped'] === count($draftIds));
$r = $service->batch('unpublish', [$draftIds[0], 999999]);
check('batch: unpublish one; a book that does not exist is skipped', $r['done'] === [$draftIds[0]] && $r['skipped'] === 1 && $books->find($draftIds[0])['status'] === 'draft');
$newCat = $cats->add('Batch category');
$r = $service->batch('category', [$draftIds[0], $draftIds[1]], $newCat);
check('batch: put the ticked books in a category', count($r['done']) === 2 && $books->find($draftIds[0])['category_name'] === 'Batch category' && $books->find($draftIds[1])['category_id'] === $newCat);
check('batch: a category that does not exist changes nothing', $service->batch('category', [$draftIds[0]], 987654)['done'] === []);
$r = $service->batch('category', [$draftIds[0]], 0);
check('batch: "no category" takes a book out of its category', $r['done'] === [$draftIds[0]] && $books->find($draftIds[0])['category_id'] === null);
check('batch: an unknown action does nothing', $service->batch('explode', [$draftIds[0]])['done'] === []);
TenantScope::$override = 7;
$r = $service->batch('delete', [$draftIds[0], $draftIds[1]]);
check('batch: another company cannot change or remove this company\'s books', $r['done'] === [] && $r['skipped'] === 2);
TenantScope::$override = 0;
$gone = $books->find($draftIds[1]);
$r = $service->batch('delete', [$draftIds[1]]);
check('batch: remove deletes the book and its files', $r['done'] === [$draftIds[1]] && $books->find($draftIds[1]) === null && !is_file(Files::path($gone['file_key'])));
check('batch: the other company\'s bulk book is intact', (function () use ($books, $sevenBatchId) { TenantScope::$override = 7; $b = $books->find($sevenBatchId); TenantScope::$override = 0; return $b !== null; })());

// ---- the limit of a bulk upload ------------------------------------------------------------------------------
use Plugin\Ebooks\Service\BulkLimit;
use Plugin\Ebooks\Support\Text;

$store = [];
$ok = 0;
for ($i = 0; $i < 12; $i++) {
    if (BulkLimit::take($store, 'batchone')) { ++$ok; }
}
check('bulk limit: a batch takes 10 books and refuses the 11th and 12th', $ok === 10 && BulkLimit::MAX === 10 && BulkLimit::take($store, 'batchone') === false);
check('bulk limit: another batch has its own 10', BulkLimit::take($store, 'batchtwo') === true);
BulkLimit::release($store, 'batchone');
check('bulk limit: a refused file gives its place back', BulkLimit::take($store, 'batchone') === true && BulkLimit::take($store, 'batchone') === false);
check('bulk limit: a missing or odd batch code is refused', BulkLimit::take($store, '') === false && BulkLimit::take($store, str_repeat('a', 80)) === false && BulkLimit::take($store, '!!!') === false);
for ($i = 0; $i < 40; $i++) { BulkLimit::take($store, 'old' . $i); }
check('bulk limit: only the last 20 batches are remembered (the session stays small)', count($store) <= 20);

// ---- the texts and the Language management ---------------------------------------------------------------------
check('texts: the key of a text is made from it and is stable', Text::key('Bulk upload') === '_EBK_BULK_UPLOAD_109ABA' && Text::key('Bulk upload') === Text::key('Bulk upload') && Text::key('Bulk upload') !== Text::key('Bulk uploads'));
check('texts: without a translation the English text is shown, with its changing parts filled in', Text::t('Showing {from} - {to}.', ['{from}' => 1, '{to}' => 10]) === 'Showing 1 - 10.');
Text::$translator = static function (string $key, string $english): ?string { return $key === Text::key('Bulk upload') ? 'Envoi en masse' : null; };
check('texts: a translation of the Language management is used, other texts stay English', Text::t('Bulk upload') === 'Envoi en masse' && Text::t('Add a book') === 'Add a book');
Text::$translator = null;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/tests/texts.php'), $textsOut, $textsCode);
check('texts: every text of the plugin is in translations/lang[english].xml and no screen has a text outside a translation call', $textsCode === 0, implode(' | ', array_slice($textsOut, -4)));
$xmlText = (string)file_get_contents($root . '/translations/lang[english].xml');
check('texts: the file lists the menu entry, the permissions, the settings and every generated text', strpos($xmlText, 'ebooks&amp;_EBOOKS"') !== false && strpos($xmlText, 'ebooks&amp;_MANAGE"') !== false && strpos($xmlText, 'ebooks&amp;_EBOOKS_MAX_MB"') !== false && substr_count($xmlText, '_EBK_') >= 150);

// ---- the audit document lists exactly what the code writes -----------------------------------------------
$code = '';
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    if ($file->getExtension() === 'php' && strpos($file->getPathname(), DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR) === false) {
        $code .= file_get_contents($file->getPathname());
    }
}
preg_match_all("/'(ebooks\.[a-z_]+)'/", $code, $m);
$inCode = array_values(array_unique($m[1]));
sort($inCode);
$doc = (string)file_get_contents($root . '/AUDIT.md');
preg_match_all('/`(ebooks\.[a-z_]+)`/', $doc, $d);
$inDoc = array_values(array_unique($d[1]));
sort($inDoc);
check('audit: AUDIT.md lists exactly the event types the code writes', $inCode === $inDoc && count($inCode) >= 10, ['only in code' => array_values(array_diff($inCode, $inDoc)), 'only in the document' => array_values(array_diff($inDoc, $inCode))]);
check('audit: every visible text goes through Text::t (no message written as a raw string)', preg_match("/'message' => '/", $code) === 0);

// ---- tidy up -------------------------------------------------------------------------------------------
$rm = static function (string $dir) use (&$rm): void {
    foreach (glob($dir . '/{,.}*', GLOB_BRACE) ?: [] as $f) {
        if (in_array(basename($f), ['.', '..'], true)) { continue; }
        is_dir($f) ? $rm($f) : @unlink($f);
    }
    @rmdir($dir);
};
$rm($tmp);

echo $failures ? "\n$failures failure(s)\n" : "\nAll checks passed.\n";
exit($failures ? 1 : 0);
