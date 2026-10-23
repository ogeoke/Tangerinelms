<?php

namespace Plugin\CourseCreator\Scorm\Storage;

/**
 * Keeps the finished packages for a day (a setting) so the author can download them, then deletes them. A package is found by
 * a random token and only by the administrator who made it, in the tenant it was made for. The folder is closed to the web
 * server; downloads go through the controller.
 */
class PackageStore
{
    private $base;

    public function __construct(?string $base = null)
    {
        $this->base = rtrim($base ?? (rtrim((string)_files_, '/\\') . '/tmp/coursecreator-scorm'), '/\\');
    }

    public function base(): string
    {
        if (!is_dir($this->base) && !@mkdir($this->base, 0700, true) && !is_dir($this->base)) {
            throw new \RuntimeException('The folder for converted packages could not be made.');
        }
        // closed to the web server whichever one it is
        if (!is_file($this->base . '/.htaccess')) {
            @file_put_contents($this->base . '/.htaccess', "Require all denied\nDeny from all\n");
            @file_put_contents($this->base . '/index.html', '');
            @file_put_contents($this->base . '/web.config', '<?xml version="1.0"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>');
        }

        return $this->base;
    }

    public static function newToken(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function validToken(string $token): bool
    {
        return (bool)preg_match('/^[a-f0-9]{32}$/', $token);
    }

    public function zipPath(string $token): string
    {
        return $this->base() . '/' . $token . '.zip';
    }

    /** a new empty folder for the files made while converting */
    public function workDir(): string
    {
        $dir = $this->base() . '/work-' . bin2hex(random_bytes(8));
        if (!@mkdir($dir, 0700)) {
            throw new \RuntimeException('A work folder could not be made.');
        }

        return $dir;
    }

    public function save(string $token, int $userId, ?int $tenantId, array $details): void
    {
        $meta = ['user' => $userId, 'tenant' => $tenantId, 'created' => time()] + $details;
        if (@file_put_contents($this->base() . '/' . $token . '.json', json_encode($meta, JSON_UNESCAPED_UNICODE)) === false) {
            throw new \RuntimeException('The package could not be saved.');
        }
    }

    /** @return array|null what was saved about the package, when it exists, belongs to this administrator and tenant, and has not expired */
    public function find(string $token, int $userId, ?int $tenantId, int $retentionHours): ?array
    {
        if (!self::validToken($token) || !is_file($this->zipPath($token))) {
            return null;
        }
        $meta = json_decode((string)@file_get_contents($this->base() . '/' . $token . '.json'), true);
        if (!is_array($meta) || (int)($meta['user'] ?? 0) !== $userId || ($meta['tenant'] ?? null) !== $tenantId
            || (int)($meta['created'] ?? 0) < time() - $retentionHours * 3600) {
            return null;
        }

        return $meta;
    }

    /** Remembers that the package was added to a course, so the result page can say so and not add it twice. */
    public function markAdded(string $token, array $entry): void
    {
        if (!self::validToken($token)) {
            return;
        }
        $path = $this->base() . '/' . $token . '.json';
        $meta = json_decode((string)@file_get_contents($path), true);
        if (!is_array($meta)) {
            return;
        }
        $meta['added'] = array_merge($meta['added'] ?? [], [$entry]);
        @file_put_contents($path, json_encode($meta, JSON_UNESCAPED_UNICODE));
    }

    public function discard(string $token): void
    {
        if (self::validToken($token)) {
            @unlink($this->base() . '/' . $token . '.zip');
            @unlink($this->base() . '/' . $token . '.json');
        }
    }

    /** Deletes packages older than the retention time, and work folders left behind by a conversion that was cut off. */
    public function purge(int $retentionHours): int
    {
        $removed = 0;
        foreach (glob($this->base() . '/*') ?: [] as $path) {
            $name = basename($path);
            $old = (int)@filemtime($path) < time() - ($name[0] === 'w' ? 6 * 3600 : $retentionHours * 3600);
            if (!$old) {
                continue;
            }
            if (is_dir($path) && strpos($name, 'work-') === 0) {
                self::removeTree($path);
                ++$removed;
            } elseif (is_file($path) && preg_match('/^[a-f0-9]{32}\.(zip|json)$/', $name)) {
                @unlink($path);
                ++$removed;
            }
        }

        return $removed;
    }

    public static function removeTree(string $dir): void
    {
        if (!is_dir($dir) || is_link($dir)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}
