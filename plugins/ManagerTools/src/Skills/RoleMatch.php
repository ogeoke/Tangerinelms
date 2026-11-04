<?php

namespace Plugin\ManagerTools\Skills;

use Plugin\ManagerTools\Team\People;
use Plugin\TalentMarketplace\Matching\MatchEngine;
use Plugin\TalentMarketplace\Support\Settings as TalentSettings;

/**
 * "Who could take on this role?": the people of a team ranked by how closely their skills match what a company role asks for, with the reason.
 *
 * The match is the Talent Marketplace's own (EvidenceResolver and MatchEngine, with its weights), so a person has one match, not two. It is a range: the
 * confirmed share counts only what the LMS holds or the person declared at the right level; the possible share adds half of what nobody knows yet.
 * People are ordered by the confirmed share, then the possible one; a person with little recorded is never hidden, only ranked lower with a wide range.
 */
class RoleMatch
{
    private $skills;
    private $people;

    public function __construct(?SkillsService $skills = null, ?People $people = null)
    {
        $this->skills = $skills ?: new SkillsService();
        $this->people = $people ?: new People();
    }

    /**
     * @param int[] $userIds
     * @return array|null null when the role is not a role of this tenant; else ['role' => [...], 'requirements' => [...], 'rows' => [...]]
     */
    public function rank(int $roleId, array $userIds): ?array
    {
        $role = $this->skills->role($roleId);
        if ($role === null) {
            return null;
        }
        $requirements = array_map(static function (array $c) use ($role): array {
            return ['id_competence' => $c['id_competence'], 'name' => $c['name'], 'min_score' => $c['min_score'], 'importance' => 'required', 'roles' => [$role['name']]];
        }, $role['competences']);
        $names = $this->people->names($userIds);
        $holders = $this->skills->rolesOf(array_keys($names));
        $rows = [];
        foreach ($names as $id => $person) {
            $assessed = $requirements ? $this->skills->assess($id, $requirements) : [];
            $resolved = $assessed;   // the same rows: assess() is EvidenceResolver::resolve() plus a state
            $match = MatchEngine::evaluate($resolved, TalentSettings::selfWeight(), TalentSettings::unknownWeight(), TalentSettings::selfThreshold());
            $first = explode(' ', $person['name'])[0];
            $rows[] = [
                'id' => $id,
                'name' => $person['name'],
                'userid' => $person['userid'],
                'initials' => $person['initials'],
                'holds_role' => in_array($roleId, $holders[$id] ?? [], true),
                'confirmed' => $match['confirmed'],
                'potential' => $match['potential'],
                'requirements' => $assessed,
                'text' => Explain::match($first, $assessed, $role['name']),
                'shared' => (bool)($this->skills->profile($id)['shared'] ?? false),
            ];
        }
        usort($rows, static function (array $a, array $b): int {
            return [$b['confirmed'] ?? -1, $b['potential'] ?? -1, $a['name']] <=> [$a['confirmed'] ?? -1, $a['potential'] ?? -1, $b['name']];
        });
        $rank = 0;
        foreach ($rows as &$r) {
            $r['rank'] = ++$rank;
        }
        unset($r);

        return ['role' => ['id' => $role['id'], 'name' => $role['name']], 'requirements' => $requirements, 'rows' => $rows];
    }
}
