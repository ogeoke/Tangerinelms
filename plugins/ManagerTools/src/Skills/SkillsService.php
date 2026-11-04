<?php

namespace Plugin\ManagerTools\Skills;

use Plugin\ManagerTools\Support\Settings;
use Plugin\TalentMarketplace\Matching\EvidenceResolver;
use Plugin\TalentMarketplace\Repository\CompanyRoleRepository;
use Plugin\TalentMarketplace\Repository\ProfileRepository;
use Plugin\TalentMarketplace\Service\MatchService;
use Plugin\TalentMarketplace\Support\SqlRepository;
use Plugin\TalentMarketplace\Support\Settings as TalentSettings;

/**
 * What a person has against what their role(s) need, with the rules of the Talent Marketplace (EvidenceResolver): a verified competence of the LMS counts
 * fully, a skill the person declared counts only when they agreed to share it, and missing data is "unknown", never a gap.
 *
 * States of a requirement, for the screens:
 *   met      the LMS holds the competence at the level the role needs
 *   self     the person declared a skill at that level (not verified by the LMS)
 *   close    the verified score is below the need but at least the "close" share of it (setting managertools_close_percent)
 *   gap      evidence exists and falls short (a lower score, an expired one, a self-declared level that is too low)
 *   unknown  nothing is recorded
 */
class SkillsService extends SqlRepository
{
    public const MET = 'met';
    public const SELF = 'self';
    public const CLOSE = 'close';
    public const GAP = 'gap';
    public const UNKNOWN = 'unknown';

    private $match;
    private $roles;
    private $profiles;
    /** @var array roleId => ['id' => int, 'name' => string, 'competences' => array]|null */
    private $roleCache = [];
    /** @var array userId => array */
    private $profileCache = [];

    public function __construct(?MatchService $match = null, ?CompanyRoleRepository $roles = null, ?ProfileRepository $profiles = null)
    {
        $this->match = $match ?: new MatchService();
        $this->roles = $roles ?: new CompanyRoleRepository();
        $this->profiles = $profiles ?: new ProfileRepository();
    }

    /** @return array|null the company role (id, name) and what it asks for, or null when it is not a role of this tenant */
    public function role(int $roleId): ?array
    {
        if (!array_key_exists($roleId, $this->roleCache)) {
            $role = $this->roles->find($roleId);
            $this->roleCache[$roleId] = $role === null ? null : $role + ['competences' => $this->roles->competences($roleId)];
        }

        return $this->roleCache[$roleId];
    }

    /** @return array [['id' => int, 'name' => string]] every company role of the tenant, by name */
    public function allRoles(): array
    {
        return array_map(static function (array $r): array {
            return ['id' => $r['id'], 'name' => $r['name']];
        }, $this->roles->all());
    }

    /**
     * The company roles each person holds.
     *
     * @param int[] $userIds
     * @return array [userId => [roleId, ...]] only roles of this tenant
     */
    public function rolesOf(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), static function (int $v): bool {
            return $v > 0;
        })));
        $known = array_column($this->roles->all(), 'id');
        $out = [];
        foreach (array_chunk($userIds, 500) as $chunk) {
            foreach ($this->rows(
                'SELECT gm.idstMember AS u, gm.idst AS r FROM core_group_members gm JOIN core_group g ON g.idst = gm.idst'
                . " AND g.groupid LIKE '/fncroles/%' WHERE gm.idstMember IN (" . implode(',', $chunk) . ')'
            ) as $r) {
                if (in_array((int)$r['r'], $known, true)) {
                    $out[(int)$r['u']][] = (int)$r['r'];
                }
            }
        }

        return $out;
    }

    /** What the matching knows about a person. What they declared themselves is used only when they agreed to share it (the Talent Marketplace consent). */
    public function profile(int $userId): array
    {
        if (!isset($this->profileCache[$userId])) {
            $profile = $this->match->profile($userId);
            $shared = $this->profiles->hasConsent($userId);
            if (!$shared) {
                $profile['selfByCompetence'] = [];
                $profile['developing'] = [];
                $profile['skills'] = [];
                $profile['career'] = ['desired_role' => '', 'desired_department' => '', 'learning_goals' => ''];
            }
            $profile['shared'] = $shared;
            $this->profileCache[$userId] = $profile;
        }

        return $this->profileCache[$userId];
    }

    /**
     * What a set of roles asks for together: each competence once, at the highest level any of the roles needs.
     *
     * @param int[] $roleIds
     * @return array [['id_competence' => int, 'name' => string, 'min_score' => float|null, 'importance' => 'required', 'roles' => string[]]]
     */
    public function requirements(array $roleIds): array
    {
        $byCompetence = [];
        foreach ($roleIds as $roleId) {
            $role = $this->role((int)$roleId);
            if ($role === null) {
                continue;
            }
            foreach ($role['competences'] as $c) {
                $id = $c['id_competence'];
                if (!isset($byCompetence[$id])) {
                    $byCompetence[$id] = ['id_competence' => $id, 'name' => $c['name'], 'min_score' => $c['min_score'], 'importance' => 'required', 'roles' => []];
                } elseif ($c['min_score'] !== null && ($byCompetence[$id]['min_score'] === null || $c['min_score'] > $byCompetence[$id]['min_score'])) {
                    $byCompetence[$id]['min_score'] = $c['min_score'];
                }
                $byCompetence[$id]['roles'][] = $role['name'];
            }
        }
        usort($byCompetence, static function (array $a, array $b): int {
            return strcasecmp($a['name'], $b['name']);
        });

        return array_values($byCompetence);
    }

    /**
     * A person against a list of requirements.
     *
     * @return array one row per requirement: id_competence, name, need, have, state, evidence, roles
     */
    public function assess(int $userId, array $requirements): array
    {
        $profile = $this->profile($userId);
        $resolved = EvidenceResolver::resolve($requirements, $profile['earned'], $profile['selfByCompetence'], TalentSettings::selfThreshold());
        $roles = [];
        foreach ($requirements as $r) {
            $roles[$r['id_competence']] = $r['roles'] ?? [];
        }
        $close = Settings::closePercent();
        $out = [];
        foreach ($resolved as $row) {
            $row['state'] = self::stateOf($row, $close);
            $row['roles'] = $roles[$row['id_competence']] ?? [];
            $out[] = $row;
        }

        return $out;
    }

    /** the state of a resolved requirement for the screens (see the class description) */
    public static function stateOf(array $row, int $closePercent): string
    {
        switch ($row['status']) {
            case EvidenceResolver::MET_VERIFIED:
                return self::MET;
            case EvidenceResolver::MET_SELF:
                return self::SELF;
            case EvidenceResolver::GAP:
                if ($row['evidence'] === 'verified' && $row['reason'] === 'score_too_low' && $row['need'] !== null && $row['have'] !== null
                    && (float)$row['have'] >= (float)$row['need'] * $closePercent / 100) {
                    return self::CLOSE;
                }

                return self::GAP;
            default:
                return self::UNKNOWN;
        }
    }
}
