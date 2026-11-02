<?php

namespace Plugin\Marketplace\Library;

use Plugin\Marketplace\Support\Audit;

/**
 * Publishing the free courses of Zercom: a SCORM package (the output of the SCORM Builder, Storyline and the like) with the words that describe it.
 * A package is checked before it is kept: it must be a zip with an imsmanifest.xml at its top, with no file that tries to leave its folder and no size
 * that would fill the disk when it is unpacked. Files are kept under random names; they are only given to registered client sites, through the library API.
 */
final class LibraryService
{
    public const MAX_PACKAGE_BYTES = 536870912;      // 512 MB
    public const MAX_UNPACKED_BYTES = 2147483648;    // 2 GB
    public const MAX_ENTRIES = 20000;
    public const MAX_IMAGE_BYTES = 3145728;          // 3 MB

    private $repo;
    /** @var string|null for tests: the folder the files are kept in */
    public static $storageDir = null;

    public function __construct(?LibraryRepository $repo = null)
    {
        $this->repo = $repo ?: new LibraryRepository();
    }

    public static function storageDir(): string
    {
        $dir = self::$storageDir ?? (rtrim(defined('_files_') ? _files_ : _base_ . '/files', '/\\') . '/common/marketplace_library');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir;
    }

    /** @return string|null why the zip cannot be a SCORM package, or null when it can */
    public static function packageProblem(string $path): ?string
    {
        if (!is_file($path) || filesize($path) === 0) {
            return 'No package was received.';
        }
        if (filesize($path) > self::MAX_PACKAGE_BYTES) {
            return 'The package is bigger than 512 MB.';
        }
        if (!class_exists('ZipArchive')) {
            return 'The server cannot read zip files.';
        }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return 'The file is not a zip package.';
        }
        $manifest = false;
        $unpacked = 0;
        if ($zip->numFiles > self::MAX_ENTRIES) {
            $zip->close();

            return 'The package holds too many files.';
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = str_replace('\\', '/', (string)$stat['name']);
            if ($name === '' || $name[0] === '/' || preg_match('~(^|/)\.\.(/|$)~', $name) || preg_match('~^[A-Za-z]:~', $name)) {
                $zip->close();

                return 'The package holds a file with an unsafe path.';
            }
            $unpacked += (int)$stat['size'];
            if (strtolower($name) === 'imsmanifest.xml') {
                $manifest = true;
            }
        }
        $zip->close();
        if ($unpacked > self::MAX_UNPACKED_BYTES) {
            return 'The package is too big when unpacked.';
        }

        return $manifest ? null : 'The package has no imsmanifest.xml at its top, so it is not a SCORM package.';
    }

    /** @return string|null why the image cannot be used */
    public static function imageProblem(string $path): ?string
    {
        if (!is_file($path)) {
            return null;
        }
        if (filesize($path) > self::MAX_IMAGE_BYTES) {
            return 'The picture is bigger than 3 MB.';
        }
        $info = @getimagesize($path);

        return $info && in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF], true) ? null : 'The picture must be a JPG, PNG or GIF file.';
    }

    /** @return string|null why the words cannot be kept */
    public static function metaProblem(array $meta): ?string
    {
        if (trim((string)($meta['title'] ?? '')) === '') {
            return 'The course needs a title.';
        }
        if (mb_strlen((string)$meta['title'], 'UTF-8') > 255) {
            return 'The title is too long (at most 255 characters).';
        }
        if (isset($meta['hours']) && (!is_numeric($meta['hours']) || $meta['hours'] < 0 || $meta['hours'] > 999)) {
            return 'The hours of training must be a number.';
        }

        return null;
    }

    /**
     * Keeps a new course as a draft.
     *
     * @param array      $meta  title, summary, description, category, hours, language, terms
     * @param string     $zip   path of the uploaded package
     * @param string|null $image path of the uploaded picture
     *
     * @return array [id => int] or [error => string]
     */
    public function create(array $meta, string $zip, ?string $image, int $userId): array
    {
        if (($p = self::metaProblem($meta)) !== null || ($p = self::packageProblem($zip)) !== null || ($p = $image ? self::imageProblem($image) : null) !== null) {
            return ['error' => $p];
        }
        $stored = $this->keep($zip, 'zip');
        $imageFile = $image && is_file($image) ? $this->keep($image, 'img') : null;
        if ($stored === null) {
            return ['error' => 'The package could not be saved on the server.'];
        }
        $id = $this->repo->insertCourse([
            'title' => trim((string)$meta['title']),
            'summary' => self::cut($meta['summary'] ?? '', 500),
            'description' => (string)($meta['description'] ?? ''),
            'category' => self::cut($meta['category'] ?? '', 100),
            'hours' => (float)($meta['hours'] ?? 0),
            'language' => self::cut($meta['language'] ?? '', 20),
            'terms' => self::cut($meta['terms'] ?? '', 500),
            'image_file' => $imageFile,
            'package_file' => $stored,
            'package_size' => filesize(self::storageDir() . '/' . $stored),
            'package_sha256' => hash_file('sha256', self::storageDir() . '/' . $stored),
            'created_by' => $userId,
        ]);
        if ($id <= 0) {
            @unlink(self::storageDir() . '/' . $stored);

            return ['error' => 'The course could not be saved.'];
        }
        Audit::record('Marketplace Library Course Created', 'A free course was added to the library (draft)', 'marketplace.library_created', 'marketplace_library_course', (string)$id, ['Package size' => filesize(self::storageDir() . '/' . $stored)]);

        return ['id' => $id];
    }

    /** A new package for a course: the version goes up, so client sites can see that there is something new. */
    public function replacePackage(int $id, string $zip): array
    {
        $course = $this->repo->course($id);
        if ($course === null) {
            return ['error' => 'That course was not found.'];
        }
        if (($p = self::packageProblem($zip)) !== null) {
            return ['error' => $p];
        }
        $stored = $this->keep($zip, 'zip');
        if ($stored === null) {
            return ['error' => 'The package could not be saved on the server.'];
        }
        $this->repo->updateCourse($id, [
            'package_file' => $stored,
            'package_size' => filesize(self::storageDir() . '/' . $stored),
            'package_sha256' => hash_file('sha256', self::storageDir() . '/' . $stored),
            'version' => (int)$course['version'] + 1,
        ]);
        @unlink(self::storageDir() . '/' . basename((string)$course['package_file']));
        Audit::record('Marketplace Library Package Replaced', 'The package of a free course was replaced', 'marketplace.library_updated', 'marketplace_library_course', (string)$id, ['Version' => (int)$course['version'] + 1]);

        return ['id' => $id, 'version' => (int)$course['version'] + 1];
    }

    /** The words of a course (and a new picture, when one is given). */
    public function updateMeta(int $id, array $meta, ?string $image): array
    {
        $course = $this->repo->course($id);
        if ($course === null) {
            return ['error' => 'That course was not found.'];
        }
        if (($p = self::metaProblem($meta)) !== null || ($p = $image ? self::imageProblem($image) : null) !== null) {
            return ['error' => $p];
        }
        $fields = [
            'title' => trim((string)$meta['title']),
            'summary' => self::cut($meta['summary'] ?? '', 500),
            'description' => (string)($meta['description'] ?? ''),
            'category' => self::cut($meta['category'] ?? '', 100),
            'hours' => (float)($meta['hours'] ?? 0),
            'language' => self::cut($meta['language'] ?? '', 20),
            'terms' => self::cut($meta['terms'] ?? '', 500),
        ];
        if ($image && is_file($image)) {
            $kept = $this->keep($image, 'img');
            if ($kept !== null) {
                $fields['image_file'] = $kept;
                if (!empty($course['image_file'])) {
                    @unlink(self::storageDir() . '/' . basename((string)$course['image_file']));
                }
            }
        }
        $this->repo->updateCourse($id, $fields);
        Audit::record('Marketplace Library Course Updated', 'The words of a free course were changed', 'marketplace.library_updated', 'marketplace_library_course', (string)$id, ['Version' => (int)$course['version']]);

        return ['id' => $id];
    }

    public function setStatus(int $id, string $status): bool
    {
        if (!in_array($status, ['published', 'withdrawn', 'draft'], true) || $this->repo->course($id) === null) {
            return false;
        }
        $fields = ['status' => $status];
        if ($status === 'published') {
            $fields['published_at'] = date('Y-m-d H:i:s');
        }
        $ok = $this->repo->updateCourse($id, $fields);
        if ($ok) {
            Audit::record('Marketplace Library Status', 'A free course was ' . ($status === 'published' ? 'published' : ($status === 'withdrawn' ? 'withdrawn' : 'set back to draft')), $status === 'published' ? 'marketplace.library_published' : 'marketplace.library_withdrawn', 'marketplace_library_course', (string)$id, ['Status' => $status]);
        }

        return $ok;
    }

    /** The fields a client site may see. */
    public static function publicView(array $row, bool $withDescription = true): array
    {
        $view = [
            'id' => (int)$row['id'],
            'title' => (string)$row['title'],
            'summary' => (string)($row['summary'] ?? ''),
            'category' => (string)($row['category'] ?? ''),
            'hours' => (float)$row['hours'],
            'language' => (string)($row['language'] ?? ''),
            'version' => (int)$row['version'],
            'has_image' => !empty($row['image_file']),
        ];
        if ($withDescription) {
            $view['description'] = (string)($row['description'] ?? '');
            $view['terms'] = (string)($row['terms'] ?? '');
            $view['package_size'] = (int)$row['package_size'];
            $view['package_sha256'] = (string)$row['package_sha256'];
        }

        return $view;
    }

    private function keep(string $path, string $kind): ?string
    {
        $name = bin2hex(random_bytes(16)) . ($kind === 'zip' ? '.zip' : '.img');
        $target = self::storageDir() . '/' . $name;
        $ok = is_uploaded_file($path) ? @move_uploaded_file($path, $target) : @copy($path, $target);

        return $ok ? $name : null;
    }

    private static function cut($text, int $max): string
    {
        return mb_substr(trim((string)$text), 0, $max, 'UTF-8');
    }
}
