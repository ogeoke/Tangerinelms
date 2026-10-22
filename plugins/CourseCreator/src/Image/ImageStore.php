<?php

namespace Plugin\CourseCreator\Image;

/**
 * Where the pictures of a course draft are kept while the author works: one folder for each draft, one JPEG for each picture, named by a
 * random key. They are shown to the author through the plugin (which checks that the draft is theirs), never by a public address. When the
 * course is created, each picture is copied to the LMS's own folder for pictures in pages, named for the course, and the lesson points there.
 */
class ImageStore
{
    private $base;
    private $public;

    /**
     * @param string|null $base   the folder for drafts; default: the LMS's files folder
     * @param string|null $public the folder the LMS keeps page pictures in; default: files/common/users, where its own editor puts them
     */
    public function __construct(?string $base = null, ?string $public = null)
    {
        $this->base = rtrim($base ?? (defined('_files_') ? _files_ . '/appLms/coursecreator' : sys_get_temp_dir() . '/coursecreator'), '/');
        $this->public = rtrim($public ?? (defined('_files_') ? _files_ . '/common/users' : sys_get_temp_dir() . '/coursecreator-public'), '/');
    }

    public static function newKey(): string
    {
        return bin2hex(random_bytes(8));
    }

    public static function validKey($key): bool
    {
        return is_string($key) && preg_match('/^[a-f0-9]{16}$/', $key) === 1;
    }

    public function put(int $draftId, string $key, string $bytes): void
    {
        if (!self::validKey($key) || $draftId <= 0) {
            throw new \InvalidArgumentException('That picture name is not valid.');
        }
        $dir = $this->dir($draftId);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('The picture could not be saved (the folder cannot be made).');
        }
        $file = $dir . '/' . $key . '.jpg';
        $temp = $file . '.tmp';
        if (@file_put_contents($temp, $bytes) !== strlen($bytes) || !@rename($temp, $file)) {
            @unlink($temp);

            throw new \RuntimeException('The picture could not be saved.');
        }
        @chmod($file, 0664);
    }

    /** @return string|null the bytes, or null when there is no such picture in this draft */
    public function read(int $draftId, string $key): ?string
    {
        $file = $this->file($draftId, $key);
        $bytes = $file !== null ? @file_get_contents($file) : false;

        return $bytes === false ? null : $bytes;
    }

    public function has(int $draftId, string $key): bool
    {
        return $this->file($draftId, $key) !== null;
    }

    public function delete(int $draftId, string $key): void
    {
        $file = $this->file($draftId, $key);
        if ($file !== null) {
            @unlink($file);
        }
    }

    /** removes the pictures of the draft that no lesson uses any more */
    public function sweep(int $draftId, array $keep): void
    {
        foreach (glob($this->dir($draftId) . '/*.jpg') ?: [] as $file) {
            if (!in_array(basename($file, '.jpg'), $keep, true)) {
                @unlink($file);
            }
        }
    }

    /** keeps a file attached to a lesson (its bytes were checked by AttachmentPolicy), under its key */
    public function putFile(int $draftId, string $key, string $bytes): void
    {
        if (!self::validKey($key) || $draftId <= 0) {
            throw new \InvalidArgumentException('That file name is not valid.');
        }
        $dir = $this->dir($draftId);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('The file could not be saved (the folder cannot be made).');
        }
        $file = $dir . '/' . $key . '.att';
        $temp = $file . '.tmp';
        if (@file_put_contents($temp, $bytes) !== strlen($bytes) || !@rename($temp, $file)) {
            @unlink($temp);

            throw new \RuntimeException('The file could not be saved.');
        }
        @chmod($file, 0664);
    }

    /** @return string|null the bytes of an attached file, or null when there is none with this key in this draft */
    public function readFile(int $draftId, string $key): ?string
    {
        if (!self::validKey($key) || $draftId <= 0) {
            return null;
        }
        $bytes = @file_get_contents($this->dir($draftId) . '/' . $key . '.att');

        return $bytes === false ? null : $bytes;
    }

    public function deleteFile(int $draftId, string $key): void
    {
        if (self::validKey($key) && $draftId > 0) {
            @unlink($this->dir($draftId) . '/' . $key . '.att');
        }
    }

    /** removes the attached files of the draft that no lesson uses any more */
    public function sweepFiles(int $draftId, array $keep): void
    {
        foreach (glob($this->dir($draftId) . '/*.att') ?: [] as $file) {
            if (!in_array(basename($file, '.att'), $keep, true)) {
                @unlink($file);
            }
        }
    }

    /**
     * Keeps a video of a lesson: the file is copied from where the upload was received (not read into memory), under its key and kind (mp4 or webm).
     *
     * @param string $from the path of the received file
     */
    public function putVideo(int $draftId, string $key, string $ext, string $from): void
    {
        if (!self::validKey($key) || $draftId <= 0 || !in_array($ext, ['mp4', 'webm'], true) || !is_file($from)) {
            throw new \InvalidArgumentException('That video name is not valid.');
        }
        $dir = $this->dir($draftId);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('The video could not be saved (the folder cannot be made).');
        }
        $file = $dir . '/' . $key . '.' . $ext;
        $temp = $file . '.tmp';
        if (!@copy($from, $temp) || !@rename($temp, $file)) {
            @unlink($temp);

            throw new \RuntimeException('The video could not be saved.');
        }
        @chmod($file, 0664);
    }

    /** @return string|null the path of a video of the draft, or null when there is none with this key */
    public function videoPath(int $draftId, string $key, string $ext): ?string
    {
        if (!self::validKey($key) || $draftId <= 0 || !in_array($ext, ['mp4', 'webm'], true)) {
            return null;
        }
        $file = $this->dir($draftId) . '/' . $key . '.' . $ext;

        return is_file($file) ? $file : null;
    }

    public function deleteVideo(int $draftId, string $key): void
    {
        foreach (['mp4', 'webm'] as $ext) {
            $file = $this->videoPath($draftId, $key, $ext);
            if ($file !== null) {
                @unlink($file);
            }
        }
    }

    /** removes the videos of the draft that no lesson lists any more */
    public function sweepVideos(int $draftId, array $keep): void
    {
        foreach (array_merge(glob($this->dir($draftId) . '/*.mp4') ?: [], glob($this->dir($draftId) . '/*.webm') ?: []) as $file) {
            if (!in_array(pathinfo($file, PATHINFO_FILENAME), $keep, true)) {
                @unlink($file);
            }
        }
    }

    /**
     * Copies a video into the folder the LMS keeps page media in, a stream at a time.
     *
     * @return string the address to put in the lesson, from the site root
     */
    public function publishVideo(int $draftId, string $key, string $ext, int $courseId): string
    {
        $from = $this->videoPath($draftId, $key, $ext);
        if ($from === null || $courseId <= 0) {
            throw new \RuntimeException('The video is not there.');
        }
        if (!is_dir($this->public) && !@mkdir($this->public, 0775, true) && !is_dir($this->public)) {
            throw new \RuntimeException('The folder for page media cannot be made.');
        }
        $name = 'ai-' . $courseId . '-' . $key . '.' . $ext;
        if (!@copy($from, $this->public . '/' . $name)) {
            throw new \RuntimeException('The video could not be copied.');
        }
        @chmod($this->public . '/' . $name, 0664);
        $root = defined('_deeppath_') ? rtrim((string)_deeppath_, '/') : '';

        return $root . '/' . (defined('_folder_files_') ? _folder_files_ : 'files') . '/common/users/' . $name;
    }

    /** @return array the draft folders there are: draft number => when the folder was last changed */
    public function folders(): array
    {
        $out = [];
        foreach (glob($this->base . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (ctype_digit(basename($dir))) {
                $out[(int)basename($dir)] = (int)filemtime($dir);
            }
        }

        return $out;
    }

    public function deleteDraft(int $draftId): void
    {
        $this->sweep($draftId, []);
        $this->sweepFiles($draftId, []);
        $this->sweepVideos($draftId, []);
        @rmdir($this->dir($draftId));
    }

    /**
     * Copies a picture into the folder the LMS keeps page pictures in.
     *
     * @return string the address to put in the lesson, from the site root (for example /files/common/users/ai-12-3f9a....jpg)
     */
    public function publish(int $draftId, string $key, int $courseId): string
    {
        $bytes = $this->read($draftId, $key);
        if ($bytes === null || $courseId <= 0) {
            throw new \RuntimeException('The picture is not there.');
        }
        if (!is_dir($this->public) && !@mkdir($this->public, 0775, true) && !is_dir($this->public)) {
            throw new \RuntimeException('The folder for page pictures cannot be made.');
        }
        $name = 'ai-' . $courseId . '-' . $key . '.jpg';
        if (@file_put_contents($this->public . '/' . $name, $bytes) !== strlen($bytes)) {
            throw new \RuntimeException('The picture could not be copied.');
        }
        @chmod($this->public . '/' . $name, 0664);
        $root = defined('_deeppath_') ? rtrim((string)_deeppath_, '/') : '';

        return $root . '/' . (defined('_folder_files_') ? _folder_files_ : 'files') . '/common/users/' . $name;
    }

    private function dir(int $draftId): string
    {
        return $this->base . '/' . $draftId;
    }

    private function file(int $draftId, string $key): ?string
    {
        if (!self::validKey($key) || $draftId <= 0) {
            return null;
        }
        $file = $this->dir($draftId) . '/' . $key . '.jpg';

        return is_file($file) ? $file : null;
    }
}
