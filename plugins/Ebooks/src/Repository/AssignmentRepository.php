<?php

namespace Plugin\Ebooks\Repository;

use Plugin\Ebooks\Support\SqlRepository;
use Plugin\Ebooks\Support\TenantScope;

/**
 * Required reading: what was chosen for a book with the people selector (the idst of a user, a group, an organization chart node, a company role or a level).
 * Who the book is assigned to is worked out from these when it is needed.
 */
final class AssignmentRepository extends SqlRepository
{
    /** @return int[] what is chosen for the book */
    public function targets(int $bookId): array
    {
        return array_map(static function (array $r): int {
            return (int)$r['target_idst'];
        }, $this->rows('SELECT target_idst FROM ebk_assignment WHERE book_id = ' . $bookId . TenantScope::andWhere() . ' ORDER BY target_idst'));
    }

    /**
     * Makes the choices for the book exactly $targets. Returns how many were added and removed, so a save that changes nothing can be left out of the audit log.
     *
     * @param int[] $targets
     * @return array ['added' => int, 'removed' => int]
     */
    public function replace(int $bookId, array $targets, int $by): array
    {
        $new = array_values(array_unique(array_filter(array_map('intval', $targets), static function (int $v): bool {
            return $v > 0;
        })));
        $old = $this->targets($bookId);
        $toAdd = array_values(array_diff($new, $old));
        $toRemove = array_values(array_diff($old, $new));
        foreach ($toRemove as $idst) {
            $this->exec('DELETE FROM ebk_assignment WHERE book_id = ' . $bookId . ' AND target_idst = ' . (int)$idst . TenantScope::andWhere());
        }
        foreach ($toAdd as $idst) {
            $this->exec('INSERT INTO ebk_assignment (tenant_id, book_id, target_idst, created_by, created_at) VALUES (' . TenantScope::id() . ', ' . $bookId . ', ' . (int)$idst . ', ' . $by . ', ' . $this->now() . ')');
        }

        return ['added' => count($toAdd), 'removed' => count($toRemove)];
    }

    /**
     * The books assigned to a person: those chosen for the person or for any group, node, role or level the person is in.
     *
     * @param int[] $targetIds the person's idst and the idst of everything they belong to
     * @return int[] book ids
     */
    public function bookIdsFor(array $targetIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $targetIds), static function (int $v): bool {
            return $v > 0;
        })));
        if (!$ids) {
            return [];
        }
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach ($this->rows('SELECT DISTINCT book_id FROM ebk_assignment WHERE target_idst IN (' . implode(',', $chunk) . ')' . TenantScope::andWhere()) as $r) {
                $out[(int)$r['book_id']] = true;
            }
        }

        return array_keys($out);
    }
}
