<?php

namespace Plugin\CourseCreator\Attachment;

/**
 * Which videos an author may upload into a lesson: an MP4 or a WebM file, up to the size the platform allows. The file is opened and looked at, not
 * trusted by its name: an MP4 starts with an "ftyp" box (and is not one of the picture kinds that share that box), a WebM starts with the Matroska
 * header and says "webm". A file whose name says one kind and whose content says another is refused. Pure functions on a file path, no database.
 */
final class VideoPolicy
{
    /** the hard upper limit of the platform's setting, in megabytes */
    public const MAX_MB = 500;

    /** brands of the "ftyp" box that are pictures, not video */
    private const PICTURE_BRANDS = ['heic', 'heix', 'hevc', 'hevx', 'heim', 'heis', 'mif1', 'msf1', 'avif', 'avis'];

    /**
     * @param string $path     the received file
     * @param string $name     the name the author's computer gave it (only its end and its title are used)
     * @param int    $maxBytes the most that is allowed
     *
     * @return array ext (mp4 or webm), title (the name without its end), size (bytes)
     *
     * @throws \InvalidArgumentException with a plain sentence the author can read
     */
    public static function inspect(string $path, string $name, int $maxBytes): array
    {
        $size = is_file($path) ? (int)filesize($path) : 0;
        if ($size <= 0) {
            throw new \InvalidArgumentException('The video file is empty.');
        }
        if ($size > $maxBytes) {
            throw new \InvalidArgumentException('The video is larger than ' . self::megabytes($maxBytes) . ' MB, the most that can be uploaded.');
        }
        $name = str_replace(['/', '\\'], ' ', strip_tags($name));   // a name is a name: no path, no tags
        $ext = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, ['mp4', 'm4v', 'webm'], true)) {
            throw new \InvalidArgumentException('Only MP4 and WebM videos can be uploaded.');
        }
        $handle = @fopen($path, 'rb');
        $head = $handle ? (string)fread($handle, 4096) : '';
        if ($handle) {
            fclose($handle);
        }
        $kind = self::kind($head);
        if ($kind === null) {
            throw new \InvalidArgumentException('This file is not an MP4 or WebM video.');
        }
        if (($kind === 'webm') !== ($ext === 'webm')) {
            throw new \InvalidArgumentException('The file is not the kind of video its name says.');
        }
        $title = trim((string)preg_replace('/\s+/u', ' ', strip_tags(str_replace(["'", '"', '`', '\\'], '', (string)pathinfo($name, PATHINFO_FILENAME)))));

        return ['ext' => $kind, 'title' => mb_substr($title !== '' ? $title : 'video', 0, 80), 'size' => $size];
    }

    /** @return string|null mp4 or webm from the first bytes of a file; null when it is neither */
    public static function kind(string $head): ?string
    {
        if (strlen($head) >= 12 && substr($head, 4, 4) === 'ftyp') {
            $brand = strtolower(substr($head, 8, 4));

            return in_array($brand, self::PICTURE_BRANDS, true) ? null : 'mp4';
        }
        if (strncmp($head, "\x1A\x45\xDF\xA3", 4) === 0 && strpos(substr($head, 0, 64), 'webm') !== false) {
            return 'webm';
        }

        return null;
    }

    public static function megabytes(int $bytes): int
    {
        return (int)max(1, round($bytes / 1048576));
    }
}
