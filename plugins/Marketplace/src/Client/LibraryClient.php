<?php

namespace Plugin\Marketplace\Client;

use Plugin\Marketplace\Support\Http;
use Plugin\Marketplace\Support\Settings;

/**
 * Reads the free course library of Zercom (see api/lib/api.marketplace.php). Every call has a time limit and answers in the same shape:
 * ['ok' => bool, 'data' => mixed, 'error' => ?string]; a library that is down, a key that is refused or an answer that makes no sense becomes a plain
 * message for the administrator, never an error page.
 */
final class LibraryClient
{
    public const MAX_PACKAGE_BYTES = 536870912;   // 512 MB

    private $library;

    public function __construct(?array $library = null)
    {
        $this->library = $library ?? Settings::library();
    }

    public function configured(): bool
    {
        return $this->library['endpoint'] !== '' && $this->library['siteID'] !== '' && $this->library['siteKey'] !== '';
    }

    private function headers(): array
    {
        return ['Accept: application/json', 'X-Marketplace-Site: ' . $this->library['siteID'], 'X-Marketplace-Key: ' . $this->library['siteKey']];
    }

    private function url(string $method, array $query = []): string
    {
        return $this->library['endpoint'] . '/' . $method . ($query ? '?' . http_build_query($query) : '');
    }

    private function fail(string $message): array
    {
        return ['ok' => false, 'data' => null, 'error' => $message];
    }

    private function json(string $method, array $query = []): array
    {
        if (!$this->configured()) {
            return $this->fail('The free course library is not set up on this site yet. Ask Zercom for the library address and your site key.');
        }
        $r = Http::get($this->url($method, $query), $this->headers(), 15, null, 0, $this->library['verify']);

        return $this->answer($r);
    }

    private function answer(array $r): array
    {
        if ($r['error'] !== null) {
            return $this->fail($r['error']);
        }
        if ($r['status'] === 401) {
            return $this->fail('The library did not accept this site. Check the site ID and key with Zercom.');
        }
        if ($r['status'] === 404) {
            return $this->fail('That course is no longer in the library.');
        }
        $body = json_decode($r['body'], true);
        if ($r['status'] !== 200 || !is_array($body) || empty($body['success'])) {
            return $this->fail('The library answered in a way this site does not understand. Please try again later.');
        }

        return ['ok' => true, 'data' => $body['data'] ?? null, 'error' => null];
    }

    /** @return array ok, data = string[] */
    public function categories(): array
    {
        return $this->json('categories');
    }

    /** @return array ok, data = [courses => [...], total, page, per_page] */
    public function courses(string $q = '', string $category = '', int $page = 1): array
    {
        return $this->json('courses', array_filter(['q' => $q, 'category' => $category, 'page' => max(1, $page)], static function ($v) {
            return $v !== '' && $v !== null;
        }));
    }

    /** @return array ok, data = the course with its description, terms, size and checksum */
    public function course(int $id): array
    {
        return $this->json('course', ['id' => $id]);
    }

    /** @return array ok, data = ['type' => mime, 'bytes' => string] */
    public function image(int $id): array
    {
        if (!$this->configured()) {
            return $this->fail('The free course library is not set up on this site yet.');
        }
        $r = Http::get($this->url('image', ['id' => $id]), ['X-Marketplace-Site: ' . $this->library['siteID'], 'X-Marketplace-Key: ' . $this->library['siteKey']], 15, null, 0, $this->library['verify']);
        if ($r['error'] !== null || $r['status'] !== 200 || $r['body'] === '') {
            return $this->fail('No picture.');
        }
        $info = @getimagesizefromstring($r['body']);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF], true)) {
            return $this->fail('No picture.');
        }

        return ['ok' => true, 'data' => ['type' => $info['mime'], 'bytes' => $r['body']], 'error' => null];
    }

    /** Downloads the package of a course to a file; the file is checked against the checksum the library gave. */
    public function package(int $id, string $toFile, string $sha256): array
    {
        if (!$this->configured()) {
            return $this->fail('The free course library is not set up on this site yet.');
        }
        $r = Http::get($this->url('package', ['id' => $id]), ['X-Marketplace-Site: ' . $this->library['siteID'], 'X-Marketplace-Key: ' . $this->library['siteKey']], 600, $toFile, self::MAX_PACKAGE_BYTES, $this->library['verify']);
        if ($r['error'] !== null) {
            return $this->fail($r['error']);
        }
        if ($r['status'] === 401) {
            return $this->fail('The library did not accept this site. Check the site ID and key with Zercom.');
        }
        if ($r['status'] !== 200 || !is_file($toFile)) {
            @unlink($toFile);

            return $this->fail('The package could not be downloaded (the library answered ' . $r['status'] . ').');
        }
        if ($sha256 !== '' && !hash_equals(strtolower($sha256), hash_file('sha256', $toFile))) {
            @unlink($toFile);

            return $this->fail('The package arrived damaged (its checksum does not match). Please try again.');
        }

        return ['ok' => true, 'data' => $toFile, 'error' => null];
    }
}
