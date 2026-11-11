<?php

namespace Plugin\Ebooks\Integration;

use Plugin\Ebooks\Repository\BookRepository;
use Plugin\Ebooks\Repository\FavouriteRepository;
use Plugin\Ebooks\Repository\ProgressRepository;
use Plugin\Ebooks\Service\EpubReader;
use Plugin\Ebooks\Service\Library;
use Plugin\Ebooks\Support\Audit;
use Plugin\Ebooks\Support\Files;

/**
 * What the mobile app (and integrations) get from the Ebooks library: the same books, in the same order and under the same rules as the learner screens of
 * the LMS. A learner sees only the books that are visible to all users, of their own company; a book that is hidden, or of another company, is "not found".
 * Files (the PDF, the cover, an EPUB picture, a download) are sent by the route file (api/lib/api.ebooks.php) after fileOf() has checked the person's right.
 */
class MobileApi
{
    /** @var Library */
    private $library;

    public function __construct(?Library $library = null)
    {
        $this->library = $library ?: new Library();
    }

    /** the library as the person sees it: recent, all (or the result of a search or a category), favourites, categories */
    public function library(int $userId, string $search = '', int $categoryId = 0): array
    {
        $lib = $this->library->forUser($userId, mb_substr(trim($search), 0, 100), $categoryId);

        return [
            'recent' => array_map([$this, 'shape'], $lib['continue']),
            'books' => array_map([$this, 'shape'], $lib['books']),
            'favourites' => array_map([$this, 'shape'], $lib['favourites']),
            'categories' => array_map(static function (array $c): array {
                return ['id' => (int)$c['id'], 'name' => (string)$c['name']];
            }, $lib['categories']),
            'search' => $lib['search'],
            'category' => $lib['category'],
        ];
    }

    public function book(int $userId, int $bookId): array
    {
        $book = $this->library->bookFor($userId, $bookId);
        if ($book === null) {
            throw new ApiException('That book was not found.', 404);
        }

        return $this->shape($book, true);
    }

    /** where the person is: the page of a PDF or the chapter of an EPUB */
    public function saveProgress(int $userId, int $bookId, int $position, int $total): array
    {
        $book = $this->openable($userId, $bookId);
        $row = (new ProgressRepository())->save($userId, (int)$book['id'], $position, $total);

        return ['position' => $row['position'], 'total' => $row['total'], 'percent' => $row['percent'], 'finished' => $row['finished_at'] !== ''];
    }

    /** the favourite mark, switched: returns the new state */
    public function toggleFavourite(int $userId, int $bookId): array
    {
        $book = $this->openable($userId, $bookId, false);

        return ['favourite' => (new FavouriteRepository())->toggle($userId, (int)$book['id'])];
    }

    /** one chapter of an EPUB as safe HTML; the pictures in it are asked from the asset route of the API */
    public function chapter(int $userId, int $bookId, int $index): array
    {
        $book = $this->openable($userId, $bookId);
        $epub = $book['format'] === 'epub' ? EpubReader::open(Files::path($book['file_key'])) : null;
        if ($epub === null) {
            throw new ApiException('That book is not an EPUB.', 404);
        }
        $id = (int)$book['id'];
        $html = $epub->chapter($index, static function (string $path) use ($id): string {
            return 'ebooks/asset?id=' . $id . '&p=' . rawurlencode($path);
        });
        $total = $epub->chapters();
        $epub->close();
        if ($html === null) {
            throw new ApiException('That chapter was not found.', 404);
        }

        return ['index' => $index, 'total' => $total, 'html' => $html];
    }

    /** a picture of an EPUB: ['mime' => , 'data' => ] */
    public function asset(int $userId, int $bookId, string $path): array
    {
        $book = $this->openable($userId, $bookId);
        $epub = $book['format'] === 'epub' ? EpubReader::open(Files::path($book['file_key'])) : null;
        $asset = $epub !== null ? $epub->asset($path) : null;
        if ($epub !== null) {
            $epub->close();
        }
        if ($asset === null) {
            throw new ApiException('Not found.', 404);
        }

        return $asset;
    }

    /**
     * What a file route needs: the book row, checked. $what is 'file' (the PDF, for reading), 'download' (the file to keep: only when the book allows it, and
     * written to the audit log) or 'cover'.
     */
    public function fileOf(int $userId, int $bookId, string $what): array
    {
        $book = $this->openable($userId, $bookId, $what !== 'cover');
        if ($what === 'file' && $book['format'] !== 'pdf') {
            throw new ApiException('Not found.', 404);
        }
        if ($what === 'download') {
            if (!$book['allow_download']) {
                throw new ApiException('Downloading this book is not allowed.', 403);
            }
            Audit::record('Ebook Downloaded', 'A learner downloaded a book', 'ebooks.book_downloaded', 'ebook', (int)$book['id'], ['Book id' => (string)$book['id'], 'Format' => $book['format']]);
        }
        if ($what === 'cover' && ($book['cover_key'] === null || !Files::validKey($book['cover_key']))) {
            throw new ApiException('Not found.', 404);
        }

        return $book;
    }

    /** a visible book of the person's company, with its file there (or without, for a cover); 404 otherwise */
    private function openable(int $userId, int $bookId, bool $needFile = true): array
    {
        $book = $this->library->bookFor($userId, $bookId) !== null ? (new BookRepository())->findPublished($bookId) : null;
        if ($book === null || ($needFile && (!Files::validKey($book['file_key']) || !is_file(Files::path($book['file_key']))))) {
            throw new ApiException('That book was not found.', 404);
        }

        return $book;
    }

    private function shape(array $b, bool $detail = false): array
    {
        $p = $b['progress'];
        $out = [
            'id' => (int)$b['id'],
            'title' => (string)$b['title'],
            'author' => (string)$b['author'],
            'category' => ['id' => (int)$b['category_id'], 'name' => (string)$b['category_name']],
            'format' => (string)$b['format'],
            'pages' => isset($b['pages']) ? (int)$b['pages'] : 0,
            'size' => (int)$b['size_bytes'],
            'hasCover' => $b['cover_key'] !== null,
            'required' => (bool)$b['assigned'],
            'favourite' => (bool)$b['favourite'],
            'canDownload' => (bool)$b['allow_download'],
            'progress' => $p === null ? null : ['position' => (int)$p['position'], 'total' => (int)$p['total'], 'percent' => (int)$p['percent'], 'finished' => (bool)$p['finished'], 'lastReadAt' => (string)$p['lastReadAt']],
        ];
        if ($detail) {
            $out['description'] = (string)($b['description'] ?? '');
        }

        return $out;
    }
}
