<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\Ebooks\Repository\BookRepository;
use Plugin\Ebooks\Repository\FavouriteRepository;
use Plugin\Ebooks\Repository\ProgressRepository;
use Plugin\Ebooks\Service\BookService;
use Plugin\Ebooks\Service\EpubReader;
use Plugin\Ebooks\Service\Library;
use Plugin\Ebooks\Support\Audit;
use Plugin\Ebooks\Support\Csrf;
use Plugin\Ebooks\Support\Files;
use Plugin\Ebooks\Support\Settings;
use Plugin\Ebooks\Support\Text;

/**
 * The learner's side (the library in the learner area): every published book of the person's own company, reading in the browser, where the person stopped,
 * favourites, and the books assigned as required reading. A book is given out only after the checks here (signed in, plugin on, book published, same company).
 */
class EbooksLmsController extends LmsController
{
    public $name = 'ebooks';

    public function init()
    {
        \Plugin\Ebooks\Plugin::bootstrap();
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if (!$user->isLoggedIn() || $user->isAnonymous()) {
            http_response_code(403);
            exit(Text::t('Access denied.'));
        }
        if (!\Plugin\Ebooks\Plugin::isAvailable()) {
            http_response_code(404);
            exit(Text::t('The library is not available.'));
        }
        \Util::get_css(\Tangerine365\lib\Get::rel_path('base') . '/plugins/Ebooks/assets/ebooks.css?v=' . (int)filemtime(_plugins_ . '/Ebooks/assets/ebooks.css'), true, true);
        \Util::get_js(\Tangerine365\lib\Get::rel_path('base') . '/plugins/Ebooks/assets/ebooks.js?v=' . (int)filemtime(_plugins_ . '/Ebooks/assets/ebooks.js'), true, true);
    }

    public function viewPath()
    {
        return _plugins_ . '/Ebooks/Features/appLms/views';
    }

    private function userId(): int
    {
        return (int)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
    }

    // ---- the pages -------------------------------------------------------------------------------

    /** the library */
    public function show()
    {
        $search = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);
        $category = (int)($_GET['category'] ?? 0);
        $this->render('show', ['lib' => (new Library())->forUser($this->userId(), $search, $category), 'token' => Csrf::token(), 'signature' => $this->signature()]);
    }

    /** one book */
    public function book()
    {
        $book = (new Library())->bookFor($this->userId(), (int)($_GET['id'] ?? 0));
        if ($book === null) {
            $this->notFound();
        }
        $this->render('book', ['book' => $book, 'token' => Csrf::token(), 'signature' => $this->signature()]);
    }

    /** the reader */
    public function read()
    {
        $book = (new Library())->bookFor($this->userId(), (int)($_GET['id'] ?? 0));
        if ($book === null) {
            $this->notFound();
        }
        $toc = [];
        $total = (int)($book['pages'] ?? 0);
        if ($book['format'] === 'epub') {
            $epub = Files::validKey($book['file_key']) ? EpubReader::open(Files::path($book['file_key'])) : null;
            if ($epub === null) {
                $this->notFound();
            }
            $toc = $epub->toc();
            $total = $epub->chapters();
            $epub->close();
        }
        $position = $book['progress'] !== null ? max(1, (int)$book['progress']['position']) : 1;
        if ($total > 0) {
            $position = min($position, $total);
        }
        $this->render('read', [
            'book' => $book,
            'toc' => $toc,
            'total' => $total,
            'position' => $position,
            'watermark' => $book['watermark'] && Settings::watermarkAllowed() ? $this->personName() : '',
            'token' => Csrf::token(),
            'signature' => $this->signature(),
        ]);
    }

    // ---- what the reader asks for ----------------------------------------------------------------

    /** the PDF, for the reader (never the EPUB: that is read through chapter()) */
    public function file()
    {
        $book = $this->openable((int)($_GET['id'] ?? 0));
        if ($book['format'] !== 'pdf') {
            http_response_code(404);
            exit(Text::t('Not found.'));
        }
        Files::send(Files::path($book['file_key']), 'application/pdf', 'book.pdf', false);
    }

    /** the file, saved by the learner: only when the book allows it */
    public function download()
    {
        $book = $this->openable((int)($_GET['id'] ?? 0));
        if (!$book['allow_download']) {
            http_response_code(403);
            exit(Text::t('Downloading this book is not allowed.'));
        }
        Audit::record('Ebook Downloaded', 'A learner downloaded a book', 'ebooks.book_downloaded', 'ebook', $book['id'], ['Book id' => (string)$book['id'], 'Format' => $book['format']]);
        $name = preg_replace('/[^A-Za-z0-9 _.-]+/', '', $book['title']) ?: 'book';
        Files::send(Files::path($book['file_key']), $book['format'] === 'pdf' ? 'application/pdf' : 'application/epub+zip', $name . '.' . $book['format'], true);
    }

    public function cover()
    {
        $book = $this->openable((int)($_GET['id'] ?? 0), false);
        if ($book['cover_key'] === null || !Files::validKey($book['cover_key'])) {
            http_response_code(404);
            exit(Text::t('Not found.'));
        }
        header('Cache-Control: private, max-age=3600');
        Files::send(Files::path($book['cover_key']), BookService::coverMime($book['cover_key']), 'cover', false);
    }

    /** one chapter of an EPUB as safe HTML, in JSON */
    public function chapter()
    {
        $book = $this->openable((int)($_GET['id'] ?? 0));
        $epub = $book['format'] === 'epub' ? EpubReader::open(Files::path($book['file_key'])) : null;
        if ($epub === null) {
            $this->json(['ok' => false], 404);
        }
        $id = (int)$book['id'];
        $index = (int)($_GET['i'] ?? 1);
        $html = $epub->chapter($index, static function (string $path) use ($id): string {
            return 'index.php?r=lms/ebooks/asset&id=' . $id . '&p=' . rawurlencode($path);
        });
        $total = $epub->chapters();
        $epub->close();
        if ($html === null) {
            $this->json(['ok' => false], 404);
        }
        $this->json(['ok' => true, 'index' => $index, 'total' => $total, 'html' => $html]);
    }

    /** a picture of an EPUB */
    public function asset()
    {
        $book = $this->openable((int)($_GET['id'] ?? 0));
        $epub = $book['format'] === 'epub' ? EpubReader::open(Files::path($book['file_key'])) : null;
        $asset = $epub !== null ? $epub->asset((string)($_GET['p'] ?? '')) : null;
        if ($epub !== null) {
            $epub->close();
        }
        if ($asset === null) {
            http_response_code(404);
            exit(Text::t('Not found.'));
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . $asset['mime']);
        header('Content-Length: ' . strlen($asset['data']));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=3600');
        echo $asset['data'];
        exit;
    }

    /** POST: where the learner is (the page of a PDF, the chapter of an EPUB) */
    public function progress()
    {
        $this->mustPost();
        $book = $this->openable((int)($_POST['id'] ?? 0));
        $row = (new ProgressRepository())->save($this->userId(), (int)$book['id'], (int)($_POST['position'] ?? 1), (int)($_POST['total'] ?? 0));
        $this->json(['ok' => true, 'position' => $row['position'], 'total' => $row['total'], 'percent' => $row['percent'], 'finished' => $row['finished_at'] !== '']);
    }

    /** POST: the learner marks the book as favourite, or takes the mark away */
    public function favourite()
    {
        $this->mustPost();
        $book = $this->openable((int)($_POST['id'] ?? 0), false);
        $this->json(['ok' => true, 'favourite' => (new FavouriteRepository())->toggle($this->userId(), (int)$book['id'])]);
    }

    // ---- helpers ---------------------------------------------------------------------------------

    /**
     * A published book of the person's company with a file that is there, or the request ends.
     *
     * @param bool $needFile false for the cover (a book without a readable file still shows in lists)
     */
    private function openable(int $id, bool $needFile = true): array
    {
        $book = (new BookRepository())->findPublished($id);
        if ($book === null || ($needFile && (!Files::validKey($book['file_key']) || !is_file(Files::path($book['file_key']))))) {
            http_response_code(404);
            exit(Text::t('Not found.'));
        }

        return $book;
    }

    private function mustPost(): void
    {
        if (!Csrf::valid()) {
            $this->json(['ok' => false, 'error' => 'Invalid request'], 400);
        }
    }

    private function json(array $data, int $status = 200): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function notFound(): void
    {
        \Util::jump_to('index.php?r=lms/ebooks/show&msg=notfound');
    }

    private function personName(): string
    {
        $r = sql_query('SELECT userid, firstname, lastname FROM core_user WHERE idst = ' . $this->userId());
        $row = $r ? sql_fetch_assoc($r) : null;
        if (!$row) {
            return '';
        }
        $name = trim($row['firstname'] . ' ' . $row['lastname']);

        return $name !== '' ? $name : ltrim((string)$row['userid'], '/');
    }

    /** the value of the LMS request signature, for the requests the reader sends */
    private function signature(): string
    {
        return class_exists('\Util') && method_exists('\Util', 'getSignature') ? (string)\Util::getSignature() : '';
    }
}
