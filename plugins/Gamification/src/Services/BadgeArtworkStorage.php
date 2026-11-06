<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Catalog\CatalogException;

/**
 * Badge artwork files, stored the Tangerine365 way: under the LMS files folder
 * (_files_, where core keeps course logos and other uploads, served as
 * static files with PHP execution disabled by files/.htaccess), in
 * files/appLms/gamification/badges/<tenant>/, one folder per tenant
 * ("main" for Enterprise / the main instance). The database keeps the path
 * relative to the files folder, like core's img_course.
 *
 * Only PNG, JPEG and WebP are accepted (no SVG: Tangerine365 has no SVG
 * sanitiser). An upload must pass every check:
 *   - a real HTTP upload (is_uploaded_file), no upload error;
 *   - at most MAX_BYTES; not empty;
 *   - the original name: no path separators or NUL bytes, an allowed final
 *     extension, and no executable / markup extension anywhere in it
 *     ("x.php.png", "x.html.jpg" are refused);
 *   - the content sniffed by finfo is PNG / JPEG / WebP and agrees with
 *     the extension (a PHP or HTML file renamed .png is refused);
 *   - getimagesize() decodes it as that type, within MIN/MAX_DIMENSION;
 *   - no script / markup / PHP markers anywhere in the bytes (polyglots);
 *   - Tangerine365's own Validator::isExecutableOrWebAppFile(), when available.
 * The stored file is then re-encoded with GD when GD supports the type
 * (dropping metadata and any trailing payload), under a generated name
 * "badge-<id>-<random>.<ext>": nothing from the client's file name is used.
 */
class BadgeArtworkStorage
{
    public const MAX_BYTES = 1048576;
    public const MIN_DIMENSION = 16;
    public const MAX_DIMENSION = 2048;
    public const DIRECTORY = '/appLms/gamification/badges';
    /** Overridable by a subclass (reward images): stored file prefix, form field of the errors, noun in the messages. */
    public const PREFIX = 'badge-';
    public const FIELD = 'artwork';
    public const LABEL = 'artwork';

    /** MIME => [stored extension, IMAGETYPE_*] */
    private const TYPES = ['image/png' => ['png', IMAGETYPE_PNG], 'image/jpeg' => ['jpg', IMAGETYPE_JPEG], 'image/webp' => ['webp', IMAGETYPE_WEBP]];
    private const EXTENSIONS = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'];
    private const DANGEROUS_EXTENSIONS = '/^(php\d?|phtml|phar|pht|phps|inc|cgi|pl|py|rb|sh|bash|asp|aspx|jsp|exe|bat|cmd|com|dll|js|mjs|html?|xhtml|shtml|svgz?|xml|htaccess|user\.ini)$/i';
    private const MARKERS = ['<?php', '<?=', '<script', '<html', '<svg', '<iframe', '<body', 'javascript:'];

    private string $filesRoot;
    private string $tenantDir;
    /** @var callable(string): bool */
    private $isUploaded;

    /**
     * @param string        $filesRoot  absolute LMS files folder (_files_)
     * @param ?int          $tenantId   the Db's tenant (null = Enterprise / main)
     * @param callable|null $isUploaded upload check (is_uploaded_file; replaceable in tests)
     */
    public function __construct(string $filesRoot, ?int $tenantId, ?callable $isUploaded = null)
    {
        $this->filesRoot = rtrim($filesRoot, '/');
        $this->tenantDir = $tenantId === null ? 'main' : 't' . $tenantId;
        $this->isUploaded = $isUploaded ?? 'is_uploaded_file';
    }

    public static function forTenant(?int $tenantId): self
    {
        return new self(_files_, $tenantId);
    }

    /**
     * Checks an entry of $_FILES and returns [tmp path, MIME].
     *
     * @throws CatalogException 422 on the "artwork" field
     */
    public function validate($file): array
    {
        if (!is_array($file) || !isset($file['error'], $file['tmp_name'], $file['name']) || is_array($file['error'])) {
            throw $this->refuse('The ' . static::LABEL . ' upload could not be read. Choose the file again.');
        }
        $error = (int)$file['error'];
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw $this->refuse('The image is too large. Upload a file of at most ' . static::MAX_BYTES / 1048576 . ' MB.');
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw $this->refuse('The ' . static::LABEL . ' upload failed. Choose the file again.');
        }
        $tmp = (string)$file['tmp_name'];
        if ($tmp === '' || !($this->isUploaded)($tmp) || !is_file($tmp)) {
            throw $this->refuse('The ' . static::LABEL . ' upload could not be read. Choose the file again.');
        }
        $size = (int)filesize($tmp);
        if ($size <= 0) {
            throw $this->refuse('The image file is empty.');
        }
        if ($size > static::MAX_BYTES) {
            throw $this->refuse('The image is too large. Upload a file of at most ' . static::MAX_BYTES / 1048576 . ' MB.');
        }
        $name = (string)$file['name'];
        if ($name === '' || strlen($name) > 255 || preg_match('#[/\\\\\x00-\x1f]#', $name) || str_contains($name, '..')) {
            throw $this->refuse('Rename the image file (no folders or special characters) and try again.');
        }
        $parts = explode('.', strtolower($name));
        $extension = count($parts) > 1 ? array_pop($parts) : '';
        if (!isset(self::EXTENSIONS[$extension])) {
            throw $this->refuse('Upload a PNG, JPEG or WebP image.');
        }
        foreach (array_slice($parts, 1) as $inner) {
            if (preg_match(self::DANGEROUS_EXTENSIONS, $inner)) {
                throw $this->refuse('The file name looks like it hides another file type. Rename it and try again.');
            }
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!isset(self::TYPES[$mime])) {
            throw $this->refuse('That file is not a PNG, JPEG or WebP image.');
        }
        if (self::EXTENSIONS[$extension] !== $mime) {
            throw $this->refuse('The file extension does not match the image type.');
        }
        $info = @getimagesize($tmp);
        if (!is_array($info) || ($info[2] ?? null) !== self::TYPES[$mime][1]) {
            throw $this->refuse('The image could not be read. It may be damaged.');
        }
        [$width, $height] = $info;
        if ($width < static::MIN_DIMENSION || $height < static::MIN_DIMENSION || $width > static::MAX_DIMENSION || $height > static::MAX_DIMENSION) {
            throw $this->refuse('Use an image between ' . static::MIN_DIMENSION . ' and ' . static::MAX_DIMENSION . ' pixels on each side.');
        }
        $bytes = (string)file_get_contents($tmp);
        foreach (self::MARKERS as $marker) {
            if (stripos($bytes, $marker) !== false) {
                throw $this->refuse('That image contains embedded code and cannot be used.');
            }
        }
        if (class_exists('Validator', false) && method_exists('Validator', 'isExecutableOrWebAppFile') && \Validator::isExecutableOrWebAppFile($tmp)) {
            throw $this->refuse('That file type is not allowed.');
        }
        return [$tmp, $mime];
    }

    /**
     * Validates and stores an upload for a badge; returns the path to keep
     * in badges.image_path (relative to the files folder).
     */
    public function store($file, int $badgeId): string
    {
        [$tmp, $mime] = $this->validate($file);
        $dir = $this->filesRoot . static::DIRECTORY . '/' . $this->tenantDir;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('The ' . static::LABEL . ' folder could not be created.');
        }
        foreach ([$this->filesRoot . static::DIRECTORY, $dir] as $folder) {
            if (!is_file($folder . '/index.html')) {
                @file_put_contents($folder . '/index.html', '');
            }
        }
        $extension = self::TYPES[$mime][0];
        $name = static::PREFIX . $badgeId . '-' . bin2hex(random_bytes(8)) . '.' . $extension;
        $target = $dir . '/' . $name;
        $partial = $target . '.part';
        if (!$this->reencode($tmp, $mime, $partial) && !@copy($tmp, $partial)) {
            throw new \RuntimeException('The ' . static::LABEL . ' could not be saved.');
        }
        @chmod($partial, 0644);
        if (!@rename($partial, $target)) {
            \Tangerine365\lib\Helpers\SafeFile::delete($partial);
            throw new \RuntimeException('The ' . static::LABEL . ' could not be saved.');
        }
        return static::DIRECTORY . '/' . $this->tenantDir . '/' . $name;
    }

    /** Deletes a stored artwork file of this tenant; anything else is ignored. */
    public function remove(?string $path): void
    {
        if ($path !== null && $this->owns($path) && is_file($this->filesRoot . $path)) {
            \Tangerine365\lib\Helpers\SafeFile::delete($this->filesRoot . $path);
        }
    }

    /** Whether $path is an artwork path this storage wrote for this tenant. */
    public function owns(string $path): bool
    {
        return (bool)preg_match('#^' . preg_quote(static::DIRECTORY . '/' . $this->tenantDir . '/', '#') . preg_quote(static::PREFIX, '#') . '\d+-[0-9a-f]{16}\.(png|jpg|webp)$#', $path);
    }

    /**
     * Public URL of a stored artwork, or null (no artwork, a path that is
     * not ours, or a missing file - the page then shows the badge's icon).
     */
    public function url(?string $path, string $filesBaseUrl): ?string
    {
        if ($path === null || !$this->owns($path) || !is_file($this->filesRoot . $path)) {
            return null;
        }
        return rtrim($filesBaseUrl, '/') . $path;
    }

    /** Re-encodes through GD (drops metadata / appended data); false when GD cannot. */
    private function reencode(string $tmp, string $mime, string $target): bool
    {
        if (!function_exists('imagecreatefromstring')) {
            return false;
        }
        $write = ['image/png' => 'imagepng', 'image/jpeg' => 'imagejpeg', 'image/webp' => 'imagewebp'][$mime];
        if (!function_exists($write)) {
            return false;
        }
        $image = @imagecreatefromstring((string)file_get_contents($tmp));
        if ($image === false) {
            throw $this->refuse('The image could not be read. It may be damaged.');
        }
        if ($mime !== 'image/jpeg') {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }
        $ok = $mime === 'image/jpeg' ? imagejpeg($image, $target, 90) : ($mime === 'image/webp' ? imagewebp($image, $target, 90) : imagepng($image, $target, 6));
        unset($image);
        return $ok;
    }

    private function refuse(string $message): CatalogException
    {
        return CatalogException::invalid([static::FIELD => $message], $message);
    }
}
