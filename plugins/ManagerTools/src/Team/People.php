<?php

namespace Plugin\ManagerTools\Team;

use Plugin\TalentMarketplace\Support\SqlRepository;
use Plugin\TalentMarketplace\Support\TenantScope;

/** Names of people of the signed-in user's tenant, for the lists. Read only. */
class People extends SqlRepository
{
    /**
     * @param int[] $ids
     * @return array [idst => ['name' => string, 'userid' => string, 'email' => string, 'initials' => string]]
     */
    public function names(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static function (int $v): bool {
            return $v > 0;
        })));
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach ($this->rows('SELECT idst, userid, firstname, lastname, email FROM core_user WHERE idst IN (' . implode(',', $chunk) . ')' . TenantScope::lmsAnd('core_user')) as $r) {
                $out[(int)$r['idst']] = self::shape($r);
            }
        }

        return $out;
    }

    /**
     * Active people of the tenant matching a typed word (name, username or e-mail), at most 15, without the people in $exclude.
     *
     * @param int[] $exclude
     * @return array [['idst' => int, 'name' => string, 'userid' => string, 'email' => string, 'initials' => string]]
     */
    public function search(string $word, array $exclude = []): array
    {
        $word = trim($word);
        if (mb_strlen($word) < 2) {
            return [];
        }
        $like = "'%" . sql_escape_string(str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $word)) . "%'";
        $skip = $exclude ? ' AND u.idst NOT IN (' . implode(',', array_map('intval', $exclude)) . ')' : '';
        $rows = $this->rows(
            'SELECT u.idst, u.userid, u.firstname, u.lastname, u.email FROM core_user u WHERE u.valid = 1' . TenantScope::lmsAnd('core_user', 'u') . $skip
            . ' AND (u.firstname LIKE ' . $like . ' OR u.lastname LIKE ' . $like . ' OR u.userid LIKE ' . $like . ' OR u.email LIKE ' . $like . ')'
            . ' ORDER BY u.lastname, u.firstname ' . sql_get_limit(15, 0, true)
        );

        return array_map(static function (array $r): array {
            return ['idst' => (int)$r['idst']] + self::shape($r);
        }, $rows);
    }

    private static function shape(array $r): array
    {
        $name = trim((string)$r['firstname'] . ' ' . (string)$r['lastname']);
        $userid = ltrim((string)$r['userid'], '/');
        $name = $name !== '' ? $name : $userid;
        $parts = preg_split('/\s+/', $name) ?: [];
        $initials = mb_strtoupper(mb_substr((string)($parts[0] ?? ''), 0, 1) . (count($parts) > 1 ? mb_substr((string)end($parts), 0, 1) : ''));

        return ['name' => $name, 'userid' => $userid, 'email' => (string)$r['email'], 'initials' => $initials !== '' ? $initials : '?'];
    }
}
