<?php

namespace Plugin\CourseCreator\Scorm\Input;

/**
 * What an uploaded file is, decided from its name and from the first bytes of the file, never from what the browser says.
 * A file whose name and content disagree is refused. Pure functions on a path, no database.
 */
final class FileKind
{
    public const VIDEO = 'video';
    public const AUDIO = 'audio';
    public const PDF = 'pdf';
    public const DOCX = 'docx';
    public const PPTX = 'pptx';
    public const IMAGE = 'image';
    public const TEXT = 'text';

    /** extension => [kind, needs a converter program to become something a browser plays] */
    private const TYPES = [
        'mp4' => [self::VIDEO, false], 'm4v' => [self::VIDEO, false], 'webm' => [self::VIDEO, false], 'ogv' => [self::VIDEO, false],
        'mov' => [self::VIDEO, true], 'avi' => [self::VIDEO, true], 'mkv' => [self::VIDEO, true], 'wmv' => [self::VIDEO, true],
        'flv' => [self::VIDEO, true], '3gp' => [self::VIDEO, true], 'mpg' => [self::VIDEO, true], 'mpeg' => [self::VIDEO, true],
        'mp3' => [self::AUDIO, false], 'm4a' => [self::AUDIO, false], 'ogg' => [self::AUDIO, false], 'oga' => [self::AUDIO, false],
        'wav' => [self::AUDIO, false], 'aac' => [self::AUDIO, false], 'wma' => [self::AUDIO, true], 'amr' => [self::AUDIO, true],
        'pdf' => [self::PDF, false],
        'docx' => [self::DOCX, false],
        'pptx' => [self::PPTX, false],
        'png' => [self::IMAGE, false], 'jpg' => [self::IMAGE, false], 'jpeg' => [self::IMAGE, false], 'gif' => [self::IMAGE, false], 'webp' => [self::IMAGE, false],
        'txt' => [self::TEXT, false],
    ];

    /** what to tell the author about a file type that is known but not supported */
    private const ADVICE = [
        'doc' => 'Old Word files (.doc) cannot be read. Save it as .docx, or as a PDF, and upload that.',
        'ppt' => 'Old PowerPoint files (.ppt) cannot be read. Save it as .pptx, or as a PDF, and upload that.',
        'xls' => 'Spreadsheets cannot be converted. Save the sheet as a PDF and upload that.',
        'xlsx' => 'Spreadsheets cannot be converted. Save the sheet as a PDF and upload that.',
        'odt' => 'OpenDocument files cannot be read. Save it as .docx, or as a PDF, and upload that.',
        'odp' => 'OpenDocument files cannot be read. Save it as .pptx, or as a PDF, and upload that.',
        'rtf' => 'RTF files cannot be read. Save it as .docx, or as a PDF, and upload that.',
        'svg' => 'SVG pictures are not accepted because they can carry scripts. Save it as a PNG.',
        'html' => 'Web pages are not accepted. If it is already a SCORM package, upload it to the course directly.',
        'htm' => 'Web pages are not accepted. If it is already a SCORM package, upload it to the course directly.',
        'zip' => 'A zip file is not converted. If it is already a SCORM package, upload it to the course directly.',
    ];

    /**
     * @return array kind, extension (lower case), convert (true when a converter program is needed)
     *
     * @throws \InvalidArgumentException with a message fit to show the author
     */
    public static function detect(string $originalName, string $path): array
    {
        $extension = strtolower(trim((string)pathinfo(trim($originalName), PATHINFO_EXTENSION)));
        if ($extension === '') {
            throw new \InvalidArgumentException('"' . self::label($originalName) . '" has no file type after its name.');
        }
        if (!isset(self::TYPES[$extension])) {
            throw new \InvalidArgumentException('"' . self::label($originalName) . '": ' . (self::ADVICE[$extension] ?? 'this file type (.' . self::label($extension) . ') is not supported. Use video (mp4, webm), audio (mp3, m4a), PDF, Word (docx), PowerPoint (pptx), a picture (png, jpg, gif, webp) or text (txt).'));
        }
        [$kind, $convert] = self::TYPES[$extension];
        if (!is_file($path) || filesize($path) === 0) {
            throw new \InvalidArgumentException('"' . self::label($originalName) . '" is empty.');
        }
        if (!self::contentMatches($kind, $extension, $path)) {
            throw new \InvalidArgumentException('"' . self::label($originalName) . '" is not really a ' . strtoupper($extension) . ' file. Check that it is not damaged and that it was not renamed.');
        }

        return ['kind' => $kind, 'extension' => $extension, 'convert' => $convert];
    }

    public static function isSupportedExtension(string $extension): bool
    {
        return isset(self::TYPES[strtolower($extension)]);
    }

    /** @return string[] every extension that is accepted */
    public static function extensions(): array
    {
        return array_keys(self::TYPES);
    }

    private static function contentMatches(string $kind, string $extension, string $path): bool
    {
        $head = (string)file_get_contents($path, false, null, 0, 4096);
        switch ($kind) {
            case self::PDF:
                return strpos(substr($head, 0, 1024), '%PDF-') !== false;
            case self::DOCX:
                return self::zipHas($path, ['[Content_Types].xml', 'word/document.xml']);
            case self::PPTX:
                return self::zipHas($path, ['[Content_Types].xml', 'ppt/presentation.xml']);
            case self::IMAGE:
                return self::isImage($extension, $head);
            case self::TEXT:
                return strpos($head, "\0") === false && (mb_check_encoding($head, 'UTF-8') || self::cutInsideCharacter($head));
            case self::VIDEO:
            case self::AUDIO:
                return self::isMedia($extension, $head);
        }

        return false;
    }

    public static function isImage(string $extension, string $head): bool
    {
        switch ($extension) {
            case 'png':
                return strncmp($head, "\x89PNG\r\n\x1a\n", 8) === 0;
            case 'jpg':
            case 'jpeg':
                return strncmp($head, "\xFF\xD8\xFF", 3) === 0;
            case 'gif':
                return strncmp($head, 'GIF87a', 6) === 0 || strncmp($head, 'GIF89a', 6) === 0;
            case 'webp':
                return strncmp($head, 'RIFF', 4) === 0 && substr($head, 8, 4) === 'WEBP';
        }

        return false;
    }

    private static function isMedia(string $extension, string $head): bool
    {
        $iso = substr($head, 4, 4) === 'ftyp';
        switch ($extension) {
            case 'mp4':
            case 'm4v':
            case 'm4a':
                return $iso;
            case 'mov':
            case '3gp':
                return $iso || in_array(substr($head, 4, 4), ['moov', 'mdat', 'free', 'wide', 'skip', 'pnot'], true);
            case 'webm':
            case 'mkv':
                return strncmp($head, "\x1A\x45\xDF\xA3", 4) === 0;
            case 'ogv':
            case 'ogg':
            case 'oga':
                return strncmp($head, 'OggS', 4) === 0;
            case 'mp3':
                return strncmp($head, 'ID3', 3) === 0 || (strlen($head) > 1 && ord($head[0]) === 0xFF && (ord($head[1]) & 0xE0) === 0xE0);
            case 'wav':
                return strncmp($head, 'RIFF', 4) === 0 && substr($head, 8, 4) === 'WAVE';
            case 'avi':
                return strncmp($head, 'RIFF', 4) === 0 && substr($head, 8, 4) === 'AVI ';
            case 'aac':
                return strlen($head) > 1 && ord($head[0]) === 0xFF && (ord($head[1]) & 0xF0) === 0xF0 || strncmp($head, 'ADIF', 4) === 0;
            case 'wmv':
            case 'wma':
                return strncmp($head, "\x30\x26\xB2\x75\x8E\x66\xCF\x11", 8) === 0;
            case 'flv':
                return strncmp($head, 'FLV', 3) === 0;
            case 'mpg':
            case 'mpeg':
                return strncmp($head, "\x00\x00\x01", 3) === 0;
            case 'amr':
                return strncmp($head, '#!AMR', 5) === 0;
        }

        return false;
    }

    private static function zipHas(string $path, array $entries): bool
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return false;
        }
        $ok = true;
        foreach ($entries as $entry) {
            if ($zip->locateName($entry) === false) {
                $ok = false;
                break;
            }
        }
        $zip->close();

        return $ok;
    }

    /** the first 4 KB may end in the middle of a character */
    private static function cutInsideCharacter(string $head): bool
    {
        for ($cut = 1; $cut <= 3; $cut++) {
            if (mb_check_encoding(substr($head, 0, -$cut), 'UTF-8')) {
                return true;
            }
        }

        return false;
    }

    /** a name as it can be shown in a message: control characters removed, shortened (the screen escapes it when it shows it) */
    private static function label(string $name): string
    {
        return mb_substr((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $name), 0, 80);
    }
}
