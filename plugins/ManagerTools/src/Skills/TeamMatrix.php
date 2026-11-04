<?php

namespace Plugin\ManagerTools\Skills;

use Plugin\ManagerTools\Team\People;

/**
 * The team skills view: every person of a team against what their own role(s) need.
 *
 * One row per person; one column per competence that at least one person's role needs; a cell is the state of that person for that competence
 * (SkillsService::MET, SELF, CLOSE, GAP, UNKNOWN) or null when the person's roles do not ask for it. Also says what is missing in the set-up, so that an
 * empty matrix is understood (people with no company role, roles that ask for nothing).
 */
class TeamMatrix
{
    public const MAX_COLUMNS = 25;

    private $skills;
    private $people;

    public function __construct(?SkillsService $skills = null, ?People $people = null)
    {
        $this->skills = $skills ?: new SkillsService();
        $this->people = $people ?: new People();
    }

    /**
     * @param int[] $userIds
     * @return array ['columns' => [['id', 'name', 'needed_by', 'gaps']], 'rows' => [['id', 'name', 'userid', 'initials', 'roles' => string[], 'cells' => [competenceId => state|null], 'counts' => state => n, 'attention' => int]], 'summary' => [...], 'setup' => [...], 'hidden_columns' => int]
     */
    public function build(array $userIds): array
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        $names = $this->people->names($userIds);
        $rolesOf = $this->skills->rolesOf($userIds);
        $columns = [];
        $rows = [];
        $noRole = 0;
        $emptyRoles = [];
        $totals = [SkillsService::MET => 0, SkillsService::SELF => 0, SkillsService::CLOSE => 0, SkillsService::GAP => 0, SkillsService::UNKNOWN => 0];

        foreach ($userIds as $id) {
            if (!isset($names[$id])) {
                continue;
            }
            $roleIds = $rolesOf[$id] ?? [];
            $roleNames = [];
            foreach ($roleIds as $rid) {
                $role = $this->skills->role($rid);
                if ($role !== null) {
                    $roleNames[] = $role['name'];
                    if (!$role['competences']) {
                        $emptyRoles[$rid] = $role['name'];
                    }
                }
            }
            if (!$roleIds) {
                ++$noRole;
            }
            $requirements = $this->skills->requirements($roleIds);
            $assessed = $requirements ? $this->skills->assess($id, $requirements) : [];
            $cells = [];
            $counts = array_fill_keys(array_keys($totals), 0);
            foreach ($assessed as $a) {
                $cells[$a['id_competence']] = $a['state'];
                ++$counts[$a['state']];
                ++$totals[$a['state']];
                if (!isset($columns[$a['id_competence']])) {
                    $columns[$a['id_competence']] = ['id' => $a['id_competence'], 'name' => $a['name'], 'needed_by' => 0, 'gaps' => 0];
                }
                ++$columns[$a['id_competence']]['needed_by'];
                if ($a['state'] === SkillsService::GAP || $a['state'] === SkillsService::CLOSE) {
                    ++$columns[$a['id_competence']]['gaps'];
                }
            }
            $rows[] = [
                'id' => $id,
                'name' => $names[$id]['name'],
                'userid' => $names[$id]['userid'],
                'initials' => $names[$id]['initials'],
                'roles' => $roleNames,
                'cells' => $cells,
                'counts' => $counts,
                'attention' => $counts[SkillsService::GAP] + $counts[SkillsService::CLOSE],
            ];
        }
        // the competences most people need (and most lack) first; a very wide matrix shows the first columns only
        $columns = array_values($columns);
        usort($columns, static function (array $a, array $b): int {
            return [$b['gaps'], $b['needed_by'], $a['name']] <=> [$a['gaps'], $a['needed_by'], $b['name']];
        });
        $hidden = max(0, count($columns) - self::MAX_COLUMNS);
        $columns = array_slice($columns, 0, self::MAX_COLUMNS);
        usort($rows, static function (array $a, array $b): int {
            return $b['attention'] <=> $a['attention'] ?: strcasecmp($a['name'], $b['name']);
        });

        return [
            'columns' => $columns,
            'rows' => $rows,
            'hidden_columns' => $hidden,
            'summary' => ['people' => count($rows), 'with_attention' => count(array_filter($rows, static function (array $r): bool {
                return $r['attention'] > 0;
            })), 'totals' => $totals],
            'setup' => ['people_without_role' => $noRole, 'roles_without_requirements' => array_values($emptyRoles)],
        ];
    }
}
