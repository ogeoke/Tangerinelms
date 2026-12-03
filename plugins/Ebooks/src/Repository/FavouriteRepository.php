<?php

namespace Plugin\Ebooks\Repository;

use Plugin\Ebooks\Support\SqlRepository;
use Plugin\Ebooks\Support\TenantScope;

/** The books a person marked as a favourite. */
final class FavouriteRepository extends SqlRepository
{
    /** @return int[] the book ids of one person */
    public function ofUser(int $userId): array
    {
        return array_map(static function (array $r): int {
            return (int)$r['book_id'];
        }, $this->rows('SELECT book_id FROM ebk_favourite WHERE user_id = ' . $userId . TenantScope::andWhere()));
    }

    public function has(int $userId, int $bookId): bool
    {
        return $this->row('SELECT id FROM ebk_favourite WHERE user_id = ' . $userId . ' AND book_id = ' . $bookId . TenantScope::andWhere()) !== null;
    }

    /** marks or unmarks; returns true when the book is a favourite afterwards */
    public function toggle(int $userId, int $bookId): bool
    {
        if ($this->has($userId, $bookId)) {
            $this->exec('DELETE FROM ebk_favourite WHERE user_id = ' . $userId . ' AND book_id = ' . $bookId . TenantScope::andWhere());

            return false;
        }
        $this->exec('INSERT INTO ebk_favourite (tenant_id, book_id, user_id, created_at) VALUES (' . TenantScope::id() . ', ' . $bookId . ', ' . $userId . ', ' . $this->now() . ')');

        return true;
    }
}
