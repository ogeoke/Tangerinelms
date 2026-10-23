<?php

namespace Plugin\CourseCreator\Attachment;

/**
 * Which files an author may attach to a lesson, and the check that a file is what its name says. Documents only: PDF, Word, Excel and PowerPoint in their
 * current formats (docx, xlsx, pptx), the OpenDocument formats, plain text, CSV and RTF. Nothing that can run (programs, scripts, web pages, archives), and
 * nothing that carries macros: the old binary Office formats (doc, xls, ppt) and macro-enabled ones (docm and the like) are refused because a macro cannot be
 * told from the outside, and a PDF that holds scripts or launches programs is refused. Every file is opened and looked at, not trusted by its name.
 */
final class AttachmentPolicy
{
    public const MAX_FILES = 10;
    public const MAX_MB = 50;

    /** extension => what it is called to the author */
    public const TYPES = [
        'pdf' => 'PDF', 'docx' => 'Word', 'xlsx' => 'Excel', 'pptx' => 'PowerPoint', 'odt' => 'OpenDocument text', 'ods' => 'OpenDocument spreadsheet',
        'odp' => 'OpenDocument presentation', 'txt' => 'Text', 'csv' => 'CSV', 'rtf' => 'Rich text',
    ];

    /** the file inside a zip-based document that only that format has */
    private const ZIP_MARK = ['docx' => 'word/document.xml', 'xlsx' => 'xl/workbook.xml', 'pptx' => 'ppt/presentation.xml'];
    private const ODF_MIME = ['odt' => 'application/vnd.oasis.opendocument.text', 'ods' => 'application/vnd.oasis.opendocument.spreadsheet', 'odp' => 'application/vnd.oasis.opendocument.presentation'];
    private const MAX_ZIP_ENTRIES = 5000;
    private const MAX_ZIP_BYTES = 209715200;

    /** a short list of the kinds, for the page */
    public static function kinds(): string
    {
        return 'PDF, Word (.docx), Excel (.xlsx), PowerPoint (.pptx), OpenDocument (.odt, .ods, .odp), text, CSV and RTF';
    }

    /** the type of download the browser is told for a file of this kind (a download, never shown inside the page) */
    public static function downloadType(string $ext): string
    {
        return 'application/octet-stream';
    }

    /**
     * Looks at a file that was sent.
     *
     * @return array ext (lower case), name (a safe file name that ends in the ext), title (what the lesson list shows)
     *
     * @throws \InvalidArgumentException with a plain message when the file is not allowed
     */
    public static function inspect(string $bytes, string $originalName, int $maxBytes): array
    {
        if ($bytes === '') {
            throw new \InvalidArgumentException('The file is empty.');
        }
        if (strlen($bytes) > $maxBytes) {
            throw new \InvalidArgumentException('The file is larger than ' . self::megabytes($maxBytes) . ' MB.');
        }
        $ext = strtolower((string)pathinfo(str_replace('\\', '/', $originalName), PATHINFO_EXTENSION));
        if (!isset(self::TYPES[$ext])) {
            throw new \InvalidArgumentException('That kind of file cannot be attached. Allowed: ' . self::kinds() . '.');
        }
        switch ($ext) {
            case 'pdf':
                self::pdf($bytes);
                break;
            case 'txt':
            case 'csv':
                self::text($bytes);
                break;
            case 'rtf':
                if (strncmp($bytes, '{\\rtf', 5) !== 0 || stripos($bytes, '\\objdata') !== false) {
                    throw new \InvalidArgumentException('That is not a plain RTF document (or it holds an embedded object).');
                }
                break;
            default:
                self::zipDocument($bytes, $ext);
        }
        $stem = self::stem($originalName);

        return ['ext' => $ext, 'name' => $stem . '.' . $ext, 'title' => $stem];
    }

    /** a size for the page: 800 bytes, 12 KB, 1.5 MB */
    public static function size(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' bytes';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024) . ' KB';
        }

        return self::megabytes($bytes) . ' MB';
    }

    public static function megabytes(int $bytes): string
    {
        return rtrim(rtrim(number_format($bytes / 1048576, 1, '.', ''), '0'), '.');
    }

    /** the name of a file for the lesson list: letters, digits and a few marks; never a path */
    public static function stem(string $originalName): string
    {
        $base = basename(str_replace('\\', '/', $originalName));
        $stem = (string)pathinfo($base, PATHINFO_FILENAME);
        $stem = (string)preg_replace('/[^\p{L}\p{N} ._()\-]+/u', '_', $stem);
        $stem = trim((string)preg_replace('/\s+/u', ' ', $stem), " ._-");
        $stem = mb_substr($stem, 0, 80);

        return $stem !== '' ? $stem : 'File';
    }

    private static function pdf(string $bytes): void
    {
        if (strncmp(ltrim(substr($bytes, 0, 1024)), '%PDF-', 5) !== 0) {
            throw new \InvalidArgumentException('That is not a PDF document.');
        }
        // the parts of a PDF that can run something are named in the file; a name can be hidden by writing it with #xx codes, so those are undone first
        $plain = preg_replace_callback('/#([0-9a-fA-F]{2})/', static function (array $m): string { return chr(hexdec($m[1])); }, $bytes);
        if (preg_match('~/(JavaScript|JS|Launch|EmbeddedFile|RichMedia|XFA)\b~', (string)$plain)) {
            throw new \InvalidArgumentException('That PDF holds scripts or embedded files, so it cannot be attached. Save it again as a plain PDF.');
        }
    }

    private static function text(string $bytes): void
    {
        // text in any code page is text; a file with NUL bytes is not
        if (strpos($bytes, "\0") !== false) {
            throw new \InvalidArgumentException('That is not a text file.');
        }
    }

    private static function zipDocument(string $bytes, string $ext): void
    {
        if (strncmp($bytes, "PK\x03\x04", 4) !== 0 || !class_exists('ZipArchive')) {
            throw new \InvalidArgumentException('That is not a ' . self::TYPES[$ext] . ' document.');
        }
        $file = tempnam(sys_get_temp_dir(), 'ccatt');
        try {
            file_put_contents($file, $bytes);
            $zip = new \ZipArchive();
            if ($zip->open($file, \ZipArchive::RDONLY) !== true) {
                throw new \InvalidArgumentException('That is not a ' . self::TYPES[$ext] . ' document.');
            }
            if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_ZIP_ENTRIES) {
                $zip->close();
                throw new \InvalidArgumentException('That document is not in a form that can be attached.');
            }
            $names = [];
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $names[] = strtolower((string)$stat['name']);
                $total += (int)$stat['size'];
            }
            $mime = isset(self::ODF_MIME[$ext]) ? (string)$zip->getFromName('mimetype') : '';
            $zip->close();
            if ($total > self::MAX_ZIP_BYTES) {
                throw new \InvalidArgumentException('That document is not in a form that can be attached.');
            }
            if (isset(self::ODF_MIME[$ext]) ? $mime !== self::ODF_MIME[$ext] : !in_array(self::ZIP_MARK[$ext], $names, true)) {
                throw new \InvalidArgumentException('That is not a ' . self::TYPES[$ext] . ' document.');
            }
            foreach ($names as $name) {
                // macros, embedded programs and objects, and anything that is not document content
                if (strpos($name, 'vbaproject') !== false || preg_match('~(^|/)(embeddings|activex|macros|scripts|basic)/~', $name) || preg_match('~\.(exe|dll|bat|cmd|com|scr|js|vbs|ps1|sh|jar|php|html?)$~', $name)) {
                    throw new \InvalidArgumentException('That document holds macros or embedded programs, so it cannot be attached. Save a copy without them.');
                }
            }
        } finally {
            @unlink($file);
        }
    }
}
