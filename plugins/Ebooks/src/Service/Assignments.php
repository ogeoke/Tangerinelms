<?php

namespace Plugin\Ebooks\Service;

use Plugin\Ebooks\Repository\AssignmentRepository;
use Plugin\Ebooks\Repository\BookRepository;
use Plugin\Ebooks\Support\Audit;
use Plugin\Ebooks\Support\TenantScope;
use Plugin\Ebooks\Support\Text;

/**
 * Required reading: who a book is assigned to. What the administrator chooses with the people selector (users, groups, organization chart, roles, levels)
 * is kept as it is, and a person is "assigned" when the book is chosen for them or for anything they belong to, so a person who joins a chosen department
 * gets the book at once.
 */
final class Assignments
{
    /** @var callable|null for tests: fn(int $userId): int[], the idst of every group, node, role and level the person is in */
    public static $groupsOf = null;

    /** @var callable|null for tests: fn(int $idst): bool, whether the idst is a person (a user), not a group */
    public static $isUser = null;

    private $repo;
    private $books;

    public function __construct(?AssignmentRepository $repo = null, ?BookRepository $books = null)
    {
        $this->repo = $repo ?: new AssignmentRepository();
        $this->books = $books ?: new BookRepository();
    }

    /** @return int[] the person's own idst and the idst of everything they belong to */
    public function targetsOf(int $userId): array
    {
        $groups = self::$groupsOf !== null ? (array)(self::$groupsOf)($userId) : self::lmsGroupsOf($userId);

        return array_values(array_unique(array_merge([$userId], array_map('intval', $groups))));
    }

    /** @return int[] the ids of the books assigned to the person */
    public function bookIdsFor(int $userId): array
    {
        return $this->repo->bookIdsFor($this->targetsOf($userId));
    }

    /** @return int[] what is chosen for the book */
    public function selection(int $bookId): array
    {
        return $this->books->find($bookId) === null ? [] : $this->repo->targets($bookId);
    }

    /**
     * Saves what the administrator chose for the book. A person of another company, and (for a limited administrator) a person outside the part they
     * manage, is refused: the whole save is refused, nothing is changed.
     *
     * @param int[]|null $allowedUsers null = any person of the company; else the people the administrator may choose
     * @return array ['ok' => bool, 'error' => string, 'added' => int, 'removed' => int]
     */
    public function save(int $adminId, int $bookId, array $selection, ?array $allowedUsers = null): array
    {
        if ($this->books->find($bookId) === null) {
            return ['ok' => false, 'error' => Text::t('That book was not found.'), 'added' => 0, 'removed' => 0];
        }
        $selection = array_values(array_unique(array_filter(array_map('intval', $selection), static function (int $v): bool {
            return $v > 0;
        })));
        foreach ($selection as $idst) {
            if (!$this->isUser($idst)) {
                continue;
            }
            if (!TenantScope::owns($idst) || ($allowedUsers !== null && !in_array($idst, array_map('intval', $allowedUsers), true))) {
                return ['ok' => false, 'error' => Text::t('You may not choose people outside the part of the company you manage.'), 'added' => 0, 'removed' => 0];
            }
        }
        $result = $this->repo->replace($bookId, $selection, $adminId);
        if ($result['added'] || $result['removed']) {
            Audit::record('Ebook Assignment Changed', 'The people a book is assigned to were changed', 'ebooks.assignment_changed', 'ebook', $bookId, ['Book id' => (string)$bookId, 'Added' => (string)$result['added'], 'Removed' => (string)$result['removed']]);
        }

        return ['ok' => true, 'error' => '', 'added' => $result['added'], 'removed' => $result['removed']];
    }

    private function isUser(int $idst): bool
    {
        if (self::$isUser !== null) {
            return (bool)(self::$isUser)($idst);
        }
        $result = sql_query('SELECT 1 FROM core_user WHERE idst = ' . $idst);

        return $result && sql_fetch_row($result) !== false;
    }

    /** @return int[] */
    private static function lmsGroupsOf(int $userId): array
    {
        try {
            $groups = \Tangerine365\lib\Tangerine365::getAcl()->getUserGroupsST($userId);

            return is_array($groups) ? $groups : [];
        } catch (\Throwable $e) {
            return [];
        }
    }
}
