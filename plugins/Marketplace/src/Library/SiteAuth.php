<?php

namespace Plugin\Marketplace\Library;

/**
 * Who may read the library: a client site that Zercom registered. The site sends its id and its key in the headers X-Marketplace-Site and
 * X-Marketplace-Key. Only a hash of the key is stored here, so the key cannot be read back; it is shown once, when the site is made.
 */
final class SiteAuth
{
    private $repo;

    public function __construct(?LibraryRepository $repo = null)
    {
        $this->repo = $repo ?: new LibraryRepository();
    }

    /** A new key: long, random, made of characters that are safe in a header. */
    public static function newKey(): string
    {
        return bin2hex(random_bytes(24));
    }

    public static function hash(string $key): string
    {
        return hash('sha256', $key);
    }

    /** @return array|null the site when the id and the key are right and the site is not blocked; null otherwise */
    public function authenticate(string $siteId, string $key): ?array
    {
        $id = (int)$siteId;
        if ($id <= 0 || $key === '' || !ctype_digit(trim($siteId))) {
            return null;
        }
        $site = $this->repo->site($id);
        // the comparison is done even for an unknown site, so the time taken does not tell which part was wrong
        $stored = $site['key_hash'] ?? str_repeat('0', 64);
        $ok = hash_equals((string)$stored, self::hash($key));
        if ($site === null || !$ok || ($site['status'] ?? '') !== 'active') {
            return null;
        }
        $this->repo->touchSite($id);

        return $site;
    }
}
