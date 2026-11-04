<?php

namespace Plugin\Gamification\Services;

/**
 * Reward images: the badge artwork pipeline (BadgeArtworkStorage: content
 * sniffing, real-image check, no SVG, GD re-encode, generated names, atomic
 * write) with a 3 MiB cap, and stored in a PRIVATE folder - never a public
 * URL. Pages and the RewardImageController route reach an image only through
 * the protected route (tenant + visibility checks); the database keeps the
 * path relative to the private root and no response ever shows it.
 *
 * Private root: .env GAMIFICATION_PRIVATE_PATH (preferably outside the web
 * root), else _files_/appLms/gamification/rewards-private, where deny-all
 * .htaccess and web.config files are written. A web server that ignores both
 * is caught by the admin diagnostic (directUrlReachable()).
 */
class RewardImageStorage extends BadgeArtworkStorage
{
    public const MAX_BYTES = 3145728;
    public const DIRECTORY = '/rewards';
    public const PREFIX = 'reward-';
    public const FIELD = 'image';
    public const LABEL = 'image';

    private string $root;

    public function __construct(string $root, ?int $tenantId, ?callable $isUploaded = null)
    {
        parent::__construct($root, $tenantId, $isUploaded);
        $this->root = rtrim($root, '/');
    }

    public static function privateRoot(): string
    {
        $configured = class_exists('EnvUtil') ? (string)\EnvUtil::getEnv('GAMIFICATION_PRIVATE_PATH') : '';
        return $configured !== '' ? rtrim($configured, '/') : _files_ . '/appLms/gamification/rewards-private';
    }

    public static function forTenant(?int $tenantId): self
    {
        return new self(self::privateRoot(), $tenantId);
    }

    public function store($file, int $rewardId): string
    {
        $path = parent::store($file, $rewardId);
        foreach ([$this->root, $this->root . static::DIRECTORY] as $folder) {
            $this->denyWebAccess($folder);
        }
        return $path;
    }

    /** Absolute path of a stored image of this tenant, or null (not ours / missing). Server side only. */
    public function file(?string $path): ?string
    {
        if ($path === null || !$this->owns($path)) {
            return null;
        }
        $file = $this->root . $path;
        return is_file($file) ? $file : null;
    }

    /** Short content hash for ETags and cache busting. */
    public function hash(string $path): ?string
    {
        $file = $this->file($path);
        return $file === null ? null : substr(hash_file('sha256', $file), 0, 16);
    }

    /** Images are never addressed by a public URL. */
    public function url(?string $path, string $filesBaseUrl): ?string
    {
        return null;
    }

    private function denyWebAccess(string $folder): void
    {
        if (!is_dir($folder)) {
            return;
        }
        $files = [
            '.htaccess' => "Require all denied\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n",
            'web.config' => "<?xml version=\"1.0\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
            'index.html' => '',
        ];
        foreach ($files as $name => $body) {
            if (!is_file($folder . '/' . $name)) {
                @file_put_contents($folder . '/' . $name, $body);
            }
        }
    }
}
