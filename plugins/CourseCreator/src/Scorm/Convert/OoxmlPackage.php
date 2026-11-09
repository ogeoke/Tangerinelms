<?php

namespace Plugin\CourseCreator\Scorm\Convert;

use Plugin\CourseCreator\Scorm\Input\FileKind;

/**
 * A docx or pptx file opened for reading. Everything in it is treated as hostile: the number and the size of the parts are
 * limited (a small file can unpack into gigabytes), XML that declares its own entities is refused (no entity tricks, no files
 * or addresses fetched), and a picture is only copied out if its first bytes really are a picture.
 */
final class OoxmlPackage
{
    public const MAX_ENTRIES = 10000;
    public const MAX_PART_BYTES = 30 * 1048576;
    public const MAX_TOTAL_BYTES = 400 * 1048576;
    public const MAX_IMAGES = 300;

    public const NS_R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private $zip;
    private $copied = 0;

    /** @throws \RuntimeException when the file cannot be opened or is unreasonably large */
    public function __construct(string $path)
    {
        $this->zip = new \ZipArchive();
        if ($this->zip->open($path) !== true) {
            throw new \RuntimeException('The file could not be opened.');
        }
        if ($this->zip->numFiles > self::MAX_ENTRIES) {
            $this->zip->close();

            throw new \RuntimeException('The file has too many parts.');
        }
        $total = 0;
        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            $stat = $this->zip->statIndex($i);
            $total += (int)($stat['size'] ?? 0);
            if ($total > self::MAX_TOTAL_BYTES) {
                $this->zip->close();

                throw new \RuntimeException('The file is too large once unpacked.');
            }
        }
    }

    public function __destruct()
    {
        @$this->zip->close();
    }

    public function has(string $name): bool
    {
        return $this->zip->locateName($name) !== false;
    }

    /** @return string|null the part, or null when it is missing or too large */
    public function read(string $name): ?string
    {
        $index = $this->zip->locateName($name);
        if ($index === false) {
            return null;
        }
        $stat = $this->zip->statIndex($index);
        if (!$stat || (int)$stat['size'] > self::MAX_PART_BYTES) {
            return null;
        }

        // the size in the header can be a lie: read at most one byte more than allowed and refuse if it was used
        $bytes = $this->zip->getFromIndex($index, self::MAX_PART_BYTES + 1);

        return is_string($bytes) && $bytes !== '' && strlen($bytes) <= self::MAX_PART_BYTES ? $bytes : null;
    }

    /** @return \DOMDocument|null the XML part, or null when it is missing, broken, or declares entities or a document type */
    public function xml(string $name): ?\DOMDocument
    {
        $text = $this->read($name);
        if ($text === null || preg_match('/<!(DOCTYPE|ENTITY)/i', $text)) {
            return null;
        }
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($text, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $loaded ? $document : null;
    }

    /**
     * The relationships of a part: id => target (a path inside the file) for parts that are in the file, so a link to a web
     * address or to anything outside is not followed.
     *
     * @return string[]
     */
    public function relationships(string $part): array
    {
        $dir = dirname($part);
        $rels = $this->xml(($dir === '.' ? '' : $dir . '/') . '_rels/' . basename($part) . '.rels');
        $out = [];
        if ($rels === null) {
            return $out;
        }
        foreach ($rels->getElementsByTagName('Relationship') as $rel) {
            if (strtolower($rel->getAttribute('TargetMode')) === 'external') {
                continue;
            }
            $out[$rel->getAttribute('Id')] = self::resolve($dir === '.' ? '' : $dir, $rel->getAttribute('Target'));
        }

        return $out;
    }

    /** the path of a relationship target, from the folder of the part that names it; stays inside the file */
    public static function resolve(string $baseDir, string $target): string
    {
        $parts = $target !== '' && $target[0] === '/' ? [] : array_values(array_filter(explode('/', $baseDir), 'strlen'));
        foreach (explode('/', ltrim($target, '/')) as $segment) {
            if ($segment === '..') {
                array_pop($parts);
            } elseif ($segment !== '' && $segment !== '.') {
                $parts[] = $segment;
            }
        }

        return implode('/', $parts);
    }

    /**
     * Copies a picture out of the file into $directory under a safe name.
     *
     * @return string|null the name given, or null if it is not a picture a browser shows, or there are too many
     */
    public function copyImage(string $part, string $directory, string $prefix, int $number): ?string
    {
        $extension = strtolower((string)pathinfo($part, PATHINFO_EXTENSION));
        if (!in_array($extension, ['png', 'jpg', 'jpeg', 'gif', 'webp'], true) || $this->copied >= self::MAX_IMAGES) {
            return null;
        }
        $bytes = $this->read($part);
        if ($bytes === null || !FileKind::isImage($extension, substr($bytes, 0, 16))) {
            return null;
        }
        $name = $prefix . $number . '.' . ($extension === 'jpeg' ? 'jpg' : $extension);
        if (file_put_contents(rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $name, $bytes) === false) {
            return null;
        }
        ++$this->copied;

        return $name;
    }
}
