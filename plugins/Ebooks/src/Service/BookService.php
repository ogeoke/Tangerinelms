<?php

namespace Plugin\Ebooks\Service;

use Plugin\Ebooks\Repository\BookRepository;
use Plugin\Ebooks\Repository\CategoryRepository;
use Plugin\Ebooks\Support\Files;
use Plugin\Ebooks\Support\Settings;
use Plugin\Ebooks\Support\Text;

/**
 * Adding, changing and removing books: checks what is uploaded (the kind of file by what it IS, not by its name; the size; the space of the company),
 * keeps it under a random name, and reads the number of pages (PDF) or chapters (EPUB) and, for an EPUB, the cover the book brings.
 */
final class BookService
{
    public const COVER_MAX_BYTES = 2097152;
    private const COVER_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    private $books;
    private $categories;

    public function __construct(?BookRepository $books = null, ?CategoryRepository $categories = null)
    {
        $this->books = $books ?: new BookRepository();
        $this->categories = $categories ?: new CategoryRepository();
    }

    /**
     * What the administrator typed, checked and tidied.
     *
     * @return array ['ok' => bool, 'errors' => string[], 'data' => array]
     */
    public function validate(array $input): array
    {
        $errors = [];
        $title = trim(mb_substr((string)($input['title'] ?? ''), 0, 255));
        if ($title === '') {
            $errors[] = Text::t('The book needs a title.');
        }
        $categoryId = (int)($input['category_id'] ?? 0);
        if ($categoryId > 0 && !$this->categories->exists($categoryId)) {
            $errors[] = Text::t('That category does not exist.');
            $categoryId = 0;
        }
        $due = trim((string)($input['due_date'] ?? ''));
        if ($due !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $due, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]))) {
            $errors[] = Text::t('The due date is not a date.');
            $due = '';
        }
        $status = (string)($input['status'] ?? 'draft');

        return ['ok' => !$errors, 'errors' => $errors, 'data' => [
            'title' => $title,
            'author' => trim(mb_substr((string)($input['author'] ?? ''), 0, 255)),
            'description' => trim(mb_substr((string)($input['description'] ?? ''), 0, 5000)),
            'category_id' => $categoryId > 0 ? $categoryId : null,
            'allow_download' => !empty($input['allow_download']),
            'watermark' => !empty($input['watermark']),
            'due_date' => $due,
            'status' => in_array($status, BookRepository::STATUSES, true) ? $status : 'draft',
        ]];
    }

    /**
     * Looks at an uploaded file: what kind it is, how long, and the cover an EPUB brings.
     *
     * @return array ['ok' => bool, 'error' => string, 'format' => 'pdf'|'epub', 'pages' => int|null, 'cover' => array|null ['ext', 'data']]
     */
    public function inspect(string $path, string $originalName): array
    {
        $fail = static function (string $message): array {
            return ['ok' => false, 'error' => $message, 'format' => '', 'pages' => null, 'cover' => null];
        };
        if (!is_file($path)) {
            return $fail(Text::t('The file was not received.'));
        }
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $head = (string)@file_get_contents($path, false, null, 0, 1024);
        if ($ext === 'pdf') {
            if (strpos($head, '%PDF-') === false) {
                return $fail(Text::t('That file is not a PDF.'));
            }

            return ['ok' => true, 'error' => '', 'format' => 'pdf', 'pages' => $this->countPdfPages($path), 'cover' => null];
        }
        if ($ext === 'epub') {
            if (substr($head, 0, 2) !== 'PK') {
                return $fail(Text::t('That file is not an EPUB.'));
            }
            $epub = EpubReader::open($path);
            if ($epub === null) {
                return $fail(Text::t('That EPUB cannot be read.'));
            }
            $result = ['ok' => true, 'error' => '', 'format' => 'epub', 'pages' => $epub->chapters(), 'cover' => $epub->cover()];
            $epub->close();

            return $result;
        }

        return $fail(Text::t('Only PDF and EPUB files can be added.'));
    }

    /**
     * Adds a book.
     *
     * @param array|null $file the entry of $_FILES for the book file
     * @param array|null $cover the entry of $_FILES for a cover picture (optional)
     * @return array ['ok' => bool, 'error' => string, 'id' => int]
     */
    public function create(array $input, ?array $file, ?array $cover, int $by): array
    {
        $v = $this->validate($input);
        if (!$v['ok']) {
            return $this->fail(implode(' ', $v['errors']));
        }
        $stored = $this->acceptFile($file, true);
        if (!$stored['ok']) {
            return $this->fail($stored['error']);
        }
        $coverKey = $this->acceptCover($cover, $stored['cover'] ?? null);
        $id = $this->books->add($v['data'] + [
            'format' => $stored['format'], 'file_key' => $stored['key'], 'original_name' => $stored['name'], 'size_bytes' => $stored['size'], 'pages' => $stored['pages'], 'cover_key' => $coverKey,
        ], $by);
        if ($id < 1) {
            Files::delete($stored['key']);
            Files::delete($coverKey);

            return $this->fail(Text::t('The book could not be saved.'));
        }

        return ['ok' => true, 'error' => '', 'id' => $id];
    }

    /**
     * Changes a book: its details, and optionally a new file and a new cover.
     *
     * @return array ['ok' => bool, 'error' => string, 'id' => int]
     */
    public function update(int $id, array $input, ?array $file, ?array $cover): array
    {
        $book = $this->books->find($id);
        if ($book === null) {
            return $this->fail(Text::t('That book was not found.'));
        }
        $v = $this->validate($input);
        if (!$v['ok']) {
            return $this->fail(implode(' ', $v['errors']));
        }
        $oldFile = null;
        $oldCover = null;
        if ($file !== null && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $stored = $this->acceptFile($file, false, (int)$book['size_bytes']);
            if (!$stored['ok']) {
                return $this->fail($stored['error']);
            }
            $this->books->replaceFile($id, ['format' => $stored['format'], 'file_key' => $stored['key'], 'original_name' => $stored['name'], 'size_bytes' => $stored['size'], 'pages' => $stored['pages']]);
            $oldFile = $book['file_key'];
            if ($book['cover_key'] === null && !empty($stored['cover'])) {
                $this->books->setCover($id, $this->acceptCover(null, $stored['cover']));
            }
        }
        if ($cover !== null && ($cover['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $key = $this->acceptCover($cover, null);
            if ($key !== null) {
                $this->books->setCover($id, $key);
                $oldCover = $book['cover_key'];
            }
        }
        $this->books->updateDetails($id, $v['data']);
        Files::delete($oldFile);
        Files::delete($oldCover);

        return ['ok' => true, 'error' => '', 'id' => $id];
    }

    public function removeCover(int $id): void
    {
        $book = $this->books->find($id);
        if ($book !== null && $book['cover_key'] !== null) {
            $this->books->setCover($id, null);
            Files::delete($book['cover_key']);
        }
    }

    /** removes the book, its readers' progress, its favourites and assignments, and its files */
    public function delete(int $id): bool
    {
        $book = $this->books->find($id);
        if ($book === null) {
            return false;
        }
        $this->books->delete($id);
        Files::delete($book['file_key']);
        Files::delete($book['cover_key']);

        return true;
    }

    // ---- many books at once ---------------------------------------------------------------------------

    /**
     * Adds one book of a batch: the title and author come from the file itself (an EPUB's own details, the information inside a PDF), else the title is made from
     * the file's name. The file goes through the same checks as a single upload. The same file (same name and size) is not added twice.
     *
     * @param array $file the entry of $_FILES
     * @param array $defaults category_id, status, allow_download, watermark for the whole batch
     * @return array ['ok' => bool, 'error' => string, 'id' => int, 'title' => string]
     */
    public function createFromFile(array $file, array $defaults, int $by): array
    {
        $name = mb_substr(preg_replace('/[\x00-\x1f\/\\\\]+/', ' ', (string)($file['name'] ?? 'book')), 0, 255);
        $meta = ['title' => '', 'author' => ''];
        $size = (int)($file['size'] ?? 0);
        $readable = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_file((string)($file['tmp_name'] ?? ''));
        if ($readable) {
            $dup = $this->books->findDuplicate($name, $size);
            if ($dup !== null) {
                return ['ok' => false, 'error' => Text::t('This file is already in the library as "{title}".', ['{title}' => $dup['title']]), 'id' => 0, 'title' => $dup['title']];
            }
            $meta = $this->metadataOf((string)$file['tmp_name'], $name);
        }
        $title = $meta['title'] !== '' ? $meta['title'] : self::titleFromName($name);
        $result = $this->create($defaults + ['title' => $title, 'author' => $meta['author'], 'description' => ''], $file, null, $by);
        $result['title'] = $title;

        return $result;
    }

    /** a readable title from a file name: "Safety_Handbook-2026.pdf" becomes "Safety Handbook 2026" */
    public static function titleFromName(string $name): string
    {
        $title = preg_replace('/\.(pdf|epub)$/i', '', trim($name));
        $title = trim(preg_replace('/\s+/', ' ', str_replace(['_', '+'], ' ', preg_replace('/(?<=\w)[-.](?=\w)/', ' ', $title))));

        return $title !== '' ? mb_substr($title, 0, 255) : Text::t('Untitled book');
    }

    /** @return array ['title' => string, 'author' => string] what the file says about itself ('' when it says nothing useful) */
    private function metadataOf(string $path, string $name): array
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($ext === 'epub') {
            $epub = EpubReader::open($path);
            if ($epub === null) {
                return ['title' => '', 'author' => ''];
            }
            $meta = ['title' => self::cleanMeta($epub->title()), 'author' => self::cleanMeta($epub->author())];
            $epub->close();

            return $meta;
        }
        $info = $this->pdfInfo($path);
        $title = $info['title'];
        // a title that is a file name ("Microsoft Word - report.docx", "draft.indd") says nothing about the book
        $title = preg_replace('/^Microsoft (Word|Excel|PowerPoint) - /i', '', $title);
        if (preg_match('/\.(docx?|xlsx?|pptx?|indd|odt|rtf|tmp|txt)$/i', $title) || preg_match('/^(untitled|document\d*|slide\d*)$/i', $title)) {
            $title = '';
        }

        return ['title' => self::cleanMeta($title), 'author' => $info['author']];
    }

    private static function cleanMeta(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', mb_substr(preg_replace('/[\x{0000}-\x{001F}\x{007F}-\x{009F}]+/u', ' ', $value), 0, 255)));
    }

    /** the title and author in the information of a PDF (read from the start and the end of the file, where it is kept) */
    private function pdfInfo(string $path): array
    {
        $out = ['title' => '', 'author' => ''];
        $size = (int)@filesize($path);
        if ($size < 1) {
            return $out;
        }
        $data = (string)@file_get_contents($path, false, null, 0, 65536);
        if ($size > 65536) {
            $data .= "\n" . (string)@file_get_contents($path, false, null, max(0, $size - 65536), 65536);
        }
        foreach (['Title' => 'title', 'Author' => 'author'] as $key => $field) {
            if (preg_match('/\/' . $key . '\s*(\((?:\\\\.|[^\\\\)])*\)|<[0-9A-Fa-f\s]+>)/s', $data, $m)) {
                $out[$field] = self::cleanMeta(self::pdfString($m[1]));
            }
        }

        return $out;
    }

    /** the text of a PDF string: (literal, with escapes) or <hex>, in UTF-16 (with the FEFF mark) or plain */
    private static function pdfString(string $raw): string
    {
        if ($raw[0] === '<') {
            $hex = preg_replace('/[^0-9A-Fa-f]/', '', $raw);
            $bytes = strlen($hex) % 2 ? '' : (string)hex2bin($hex);
        } else {
            $inner = substr($raw, 1, -1);
            $bytes = preg_replace_callback('/\\\\([nrtbf()\\\\]|[0-7]{1,3}|\r?\n)/', static function (array $m): string {
                $map = ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\x0c", '(' => '(', ')' => ')', '\\' => '\\'];
                if (isset($map[$m[1]])) {
                    return $map[$m[1]];
                }

                return ctype_digit($m[1][0] ?? '') ? chr(octdec($m[1]) & 255) : '';
            }, $inner);
        }
        if (substr($bytes, 0, 2) === "\xFE\xFF") {
            return (string)mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16BE');
        }

        return mb_check_encoding($bytes, 'UTF-8') ? $bytes : self::fromPdfDoc($bytes);
    }

    /** the text of a string in PDFDocEncoding (Latin-1 with its own signs in 0x18-0x1F and 0x80-0x9E: quotes, dashes, the euro...) */
    private static function fromPdfDoc(string $bytes): string
    {
        static $map = [
            0x18 => "\u{02D8}", 0x19 => "\u{02C7}", 0x1A => "\u{02C6}", 0x1B => "\u{02D9}", 0x1C => "\u{02DD}", 0x1D => "\u{02DB}", 0x1E => "\u{02DA}", 0x1F => "\u{02DC}",
            0x80 => "\u{2022}", 0x81 => "\u{2020}", 0x82 => "\u{2021}", 0x83 => "\u{2026}", 0x84 => "\u{2014}", 0x85 => "\u{2013}", 0x86 => "\u{0192}", 0x87 => "\u{2044}",
            0x88 => "\u{2039}", 0x89 => "\u{203A}", 0x8A => "\u{2212}", 0x8B => "\u{2030}", 0x8C => "\u{201E}", 0x8D => "\u{201C}", 0x8E => "\u{201D}", 0x8F => "\u{2018}",
            0x90 => "\u{2019}", 0x91 => "\u{201A}", 0x92 => "\u{2122}", 0x93 => "\u{FB01}", 0x94 => "\u{FB02}", 0x95 => "\u{0141}", 0x96 => "\u{0152}", 0x97 => "\u{0160}",
            0x98 => "\u{0178}", 0x99 => "\u{017D}", 0x9A => "\u{0131}", 0x9B => "\u{0142}", 0x9C => "\u{0153}", 0x9D => "\u{0161}", 0x9E => "\u{017E}", 0xA0 => "\u{20AC}",
        ];
        $out = '';
        for ($i = 0, $n = strlen($bytes); $i < $n; $i++) {
            $c = ord($bytes[$i]);
            if (isset($map[$c])) {
                $out .= $map[$c];
            } elseif ($c >= 0x20 && $c <= 0x7E) {
                $out .= $bytes[$i];
            } elseif ($c >= 0xA1) {
                $out .= mb_chr($c, 'UTF-8');   // Latin-1 from here on
            } else {
                $out .= ' ';
            }
        }

        return $out;
    }

    /**
     * An action on several books of this company at once: publish, unpublish, delete, or category (to $categoryId, 0 = no category). A book that is not
     * found, or already in the state asked for, is skipped.
     *
     * @param int[] $ids
     * @return array ['done' => int[] the books changed, 'skipped' => int]
     */
    public function batch(string $action, array $ids, int $categoryId = 0): array
    {
        $done = [];
        $skipped = 0;
        if ($action === 'category' && $categoryId > 0 && !$this->categories->exists($categoryId)) {
            return ['done' => [], 'skipped' => count($ids)];
        }
        foreach (array_values(array_unique(array_filter(array_map('intval', $ids), static function (int $v): bool {
            return $v > 0;
        }))) as $id) {
            $book = $this->books->find($id);
            if ($book === null) {
                ++$skipped;
                continue;
            }
            if ($action === 'publish' || $action === 'unpublish') {
                $to = $action === 'publish' ? 'published' : 'draft';
                if ($book['status'] === $to) {
                    ++$skipped;
                    continue;
                }
                $this->books->setStatus($id, $to);
            } elseif ($action === 'delete') {
                $this->delete($id);
            } elseif ($action === 'category') {
                if ((int)($book['category_id'] ?? 0) === $categoryId) {
                    ++$skipped;
                    continue;
                }
                $this->books->setCategory($id, $categoryId > 0 ? $categoryId : null);
            } else {
                ++$skipped;
                continue;
            }
            $done[] = $id;
        }

        return ['done' => $done, 'skipped' => $skipped];
    }

    // ---- uploads ---------------------------------------------------------------------------------------

    /**
     * Checks an uploaded book and keeps it. $replacing is the size of the file it replaces (it frees that space).
     *
     * @return array ['ok', 'error', 'key', 'format', 'name', 'size', 'pages', 'cover']
     */
    private function acceptFile(?array $file, bool $required, int $replacing = 0): array
    {
        $bad = static function (string $message): array {
            return ['ok' => false, 'error' => $message];
        };
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return $bad(Text::t('Choose the book file (PDF or EPUB).'));
        }
        $error = (int)($file['error'] ?? 0);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            return $bad(Text::t('The file is bigger than the server accepts.'));
        }
        if ($error !== UPLOAD_ERR_OK) {
            return $bad(Text::t('The file could not be uploaded. Try again.'));
        }
        $size = (int)($file['size'] ?? 0);
        $maxBytes = Settings::maxMb() * 1048576;
        if ($size < 1 || $size > $maxBytes) {
            return $bad(Text::t('The file must be smaller than {mb} MB.', ['{mb}' => Settings::maxMb()]));
        }
        $quota = Settings::storageMb() * 1048576;
        if ($quota > 0 && $this->books->usedBytes() - $replacing + $size > $quota) {
            return $bad(Text::t('There is not enough space left for this file. Remove a book or ask for more space.'));
        }
        $name = mb_substr(preg_replace('/[\x00-\x1f\/\\\\]+/', ' ', (string)($file['name'] ?? 'book')), 0, 255);
        $info = $this->inspect((string)($file['tmp_name'] ?? ''), $name);
        if (!$info['ok']) {
            return $bad($info['error']);
        }
        $key = Files::newKey($info['format']);
        if (!Files::store((string)$file['tmp_name'], $key)) {
            return $bad(Text::t('The file could not be kept. Try again.'));
        }

        return ['ok' => true, 'error' => '', 'key' => $key, 'format' => $info['format'], 'name' => $name, 'size' => $size, 'pages' => $info['pages'], 'cover' => $info['cover']];
    }

    /** the key of the stored cover, or null: an uploaded picture wins over the cover of the EPUB */
    private function acceptCover(?array $upload, ?array $fromBook): ?string
    {
        if ($upload !== null && (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_file((string)($upload['tmp_name'] ?? ''))) {
            $size = (int)($upload['size'] ?? 0);
            $info = $size > 0 && $size <= self::COVER_MAX_BYTES ? @getimagesize((string)$upload['tmp_name']) : false;
            $mime = $info ? (string)$info['mime'] : '';
            if (isset(self::COVER_TYPES[$mime])) {
                $key = Files::newKey(self::COVER_TYPES[$mime]);
                if (Files::store((string)$upload['tmp_name'], $key)) {
                    return $key;
                }
            }
        }
        if ($fromBook !== null && in_array($fromBook['ext'], ['jpg', 'jpeg', 'png', 'webp'], true) && strlen($fromBook['data']) <= self::COVER_MAX_BYTES * 2) {
            $key = Files::newKey($fromBook['ext'] === 'jpeg' ? 'jpg' : $fromBook['ext']);
            if (Files::put($key, $fromBook['data'])) {
                return $key;
            }
        }

        return null;
    }

    /** the mime type to give a stored cover out as, from its extension */
    public static function coverMime(string $key): string
    {
        $ext = strtolower(pathinfo($key, PATHINFO_EXTENSION));

        return $ext === 'png' ? 'image/png' : ($ext === 'webp' ? 'image/webp' : 'image/jpeg');
    }

    /** the number of pages of a PDF, counted in the file (an estimate for files that keep their page list packed; null when it cannot be told) */
    private function countPdfPages(string $path): ?int
    {
        $size = (int)@filesize($path);
        if ($size < 1 || $size > 60 * 1048576) {
            return null;
        }
        $data = (string)@file_get_contents($path);
        if (preg_match_all('/\/Type\s*\/Pages\b[^>]*?\/Count\s+(\d+)/s', $data, $m) && $m[1]) {
            return max(array_map('intval', $m[1])) ?: null;
        }
        $n = preg_match_all('/\/Type\s*\/Page(?![a-zA-Z])/', $data);

        return $n > 0 ? $n : null;
    }

    private function fail(string $message): array
    {
        return ['ok' => false, 'error' => $message, 'id' => 0];
    }
}
