<?php

namespace Plugin\Marketplace\Client;

use Plugin\Marketplace\Support\Db;

/**
 * What this site's administrators asked for: a free course of the library (source "free") or a partner course (source "partner"), and how far it is.
 *
 *   requested  the request is kept, the (hidden) course is being made
 *   approved   the hidden course exists; the package is being fetched (a partner course waits here for its payment and package)
 *   delivered  the package is in the course; it is closed to learners (the site keeps added courses closed until an administrator opens them)
 *   live       open: learners see it in the course catalogue
 *   failed     something went wrong (the reason is kept); it can be tried again
 *   cancelled  stopped by an administrator
 */
final class OrderRepository
{
    public const STATUSES = ['requested', 'approved', 'delivered', 'live', 'failed', 'cancelled'];
    /** statuses of an order that is still wanted: a second order for the same course is not made */
    public const OPEN = ['requested', 'approved', 'delivered', 'live'];

    private function tenant(): string
    {
        try {
            return function_exists('getTenantQuery') ? (string)getTenantQuery('marketplace_order') : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    public function insert(string $source, string $remoteId, string $title, int $userId, ?int $version = null, ?int $numUsers = null, ?float $price = null): int
    {
        $id = Db::insert('INSERT INTO marketplace_order (source, remote_id, remote_version, title, status, num_users, price, requested_by, requested_at) VALUES ('
            . Db::q($source === 'partner' ? 'partner' : 'free') . ', ' . Db::q($remoteId) . ', ' . ($version === null ? 'NULL' : Db::int($version)) . ', ' . Db::q(mb_substr($title, 0, 255, 'UTF-8'))
            . ", 'requested', " . ($numUsers === null ? 'NULL' : Db::int($numUsers)) . ', ' . ($price === null ? 'NULL' : (float)$price) . ', ' . Db::int($userId) . ', ' . Db::q(Db::now()) . ')');
        if ($id > 0 && function_exists('updateTenantIdAfterInsert')) {
            try {
                updateTenantIdAfterInsert('marketplace_order', $id);
            } catch (\Throwable $e) {
                // a site without tenants has nothing to set
            }
        }

        return $id;
    }

    public function find(int $id): ?array
    {
        return Db::row('SELECT * FROM marketplace_order WHERE id = ' . Db::int($id) . $this->tenant());
    }

    /** The order that is still wanted for this remote course, if any. */
    public function openFor(string $source, string $remoteId): ?array
    {
        return Db::row('SELECT * FROM marketplace_order WHERE source = ' . Db::q($source) . ' AND remote_id = ' . Db::q($remoteId)
            . " AND status IN ('" . implode("','", self::OPEN) . "')" . $this->tenant() . ' ORDER BY id DESC');
    }

    /** @return array[] */
    public function all(?string $source = null): array
    {
        return Db::rows('SELECT * FROM marketplace_order WHERE 1 = 1' . ($source !== null ? ' AND source = ' . Db::q($source) : '') . $this->tenant() . ' ORDER BY id DESC');
    }

    public function setStatus(int $id, string $status, ?string $failure = null): bool
    {
        if (!in_array($status, self::STATUSES, true)) {
            return false;
        }

        return Db::exec('UPDATE marketplace_order SET status = ' . Db::q($status) . ', failure = ' . Db::q($status === 'failed' ? mb_substr((string)$failure, 0, 255, 'UTF-8') : null)
            . ', updated_at = ' . Db::q(Db::now()) . ' WHERE id = ' . Db::int($id) . $this->tenant());
    }

    public function setCourse(int $id, int $courseId): bool
    {
        return Db::exec('UPDATE marketplace_order SET local_course_id = ' . Db::int($courseId) . ', updated_at = ' . Db::q(Db::now()) . ' WHERE id = ' . Db::int($id) . $this->tenant());
    }

    public function setVersion(int $id, int $version): bool
    {
        return Db::exec('UPDATE marketplace_order SET remote_version = ' . Db::int($version) . ' WHERE id = ' . Db::int($id) . $this->tenant());
    }
}
