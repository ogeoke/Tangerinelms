<?php

namespace Plugin\ManagerTools\Team;

use Plugin\TalentMarketplace\Support\SqlRepository;
use Plugin\TalentMarketplace\Support\TenantScope;

/**
 * The team of a manager: what was chosen for them (users, groups, organization chart nodes, company roles, levels) worked out into people, when it is
 * needed. So a person who joins a chosen department or group is in the team at once, and one who leaves is out.
 *
 * Rules: a person chosen twice counts once; a manager is never in their own team; only active people of the manager's own tenant are in a team.
 * Everything a manager is allowed to see (the team pages, the employee page, the role match, a recommendation) goes through manages().
 */
class TeamResolver extends SqlRepository
{
    /** @var callable|null for tests: fn(int[] $idsts): array, instead of the LMS's own expansion of users, groups, nodes and roles into people */
    public static $expand = null;

    /** @var array per request: manager id => int[] */
    private static $cache = [];

    /** forgets what was worked out (after a change of a team, and in tests) */
    public static function reset(): void
    {
        self::$cache = [];
    }

    private $managers;

    public function __construct(?ManagerRepository $managers = null)
    {
        $this->managers = $managers ?: new ManagerRepository();
    }

    public function isManager(int $userId): bool
    {
        return $this->managers->isManager($userId);
    }

    /** @return int[] the people in the manager's team, ascending */
    public function usersOf(int $managerId): array
    {
        $key = TenantScope::id() . ':' . $managerId;
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }
        $users = [];
        if ($this->managers->isManager($managerId)) {
            $chosen = $this->managers->selection($managerId);
            if ($chosen) {
                $users = $this->activeUsersOfTenant($this->expand($chosen), $managerId);
            }
        }

        return self::$cache[$key] = $users;
    }

    public function manages(int $managerId, int $userId): bool
    {
        return $userId > 0 && $userId !== $managerId && in_array($userId, $this->usersOf($managerId), true);
    }

    /** @return int[] the managers who have this person in their team (the "reports to" of the person) */
    public function managersOf(int $userId): array
    {
        $out = [];
        foreach ($this->managers->managers() as $m) {
            if ($m['chosen'] > 0 && $this->manages($m['manager_id'], $userId)) {
                $out[] = $m['manager_id'];
            }
        }

        return $out;
    }

    /** @return int[] the active people of this tenant that the idst values stand for (users, and the members of groups, nodes, roles and levels), ascending */
    public function peopleOf(array $idsts): array
    {
        $idsts = array_values(array_filter(array_map('intval', $idsts), static function (int $v): bool {
            return $v > 0;
        }));

        return $idsts ? $this->activeUsersOfTenant($this->expand($idsts), 0) : [];
    }

    /** @return int[] */
    private function expand(array $idsts): array
    {
        if (self::$expand !== null) {
            return array_map('intval', (array)(self::$expand)($idsts));
        }
        $acl = \Tangerine365\lib\Tangerine365::getAclManager();

        return array_map('intval', (array)$acl->getAllUsersFromIdst($idsts));
    }

    /** @return int[] ascending, without the manager */
    private function activeUsersOfTenant(array $ids, int $managerId): array
    {
        $ids = array_values(array_unique(array_filter($ids, static function (int $v) use ($managerId): bool {
            return $v > 0 && $v !== $managerId;
        })));
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $rows = $this->rows(
                'SELECT u.idst FROM core_user u WHERE u.idst IN (' . implode(',', $chunk) . ') AND u.valid = 1' . TenantScope::lmsAnd('core_user', 'u')
            );
            foreach ($rows as $r) {
                $out[] = (int)$r['idst'];
            }
        }
        sort($out);

        return $out;
    }
}
