<?php

namespace Plugin\TalentMarketplace\Service;

use Plugin\TalentMarketplace\Repository\CompanyRoleRepository;
use Plugin\TalentMarketplace\Repository\KeyRoleRepository;
use Plugin\TalentMarketplace\Repository\ProfileRepository;
use Plugin\TalentMarketplace\Support\Settings;
use Plugin\TalentMarketplace\Support\TalentEvents;
use Plugin\TalentMarketplace\Support\TenantScope;

/**
 * The talent pool for the key roles of a company. For a key role, every other employee is placed in one group by how much of the competences of the role the
 * LMS can confirm: ready now, ready in about a year, or needs development. Same rules and same privacy as the match for a vacancy (self-declared skills count only
 * for employees who allowed it); no AI. HR is told by e-mail (Event manager) when somebody changes group and when a key role has nobody ready now.
 */
class SuccessionService
{
    public const READY_NOW = 'ready_now';
    public const READY_SOON = 'ready_soon';
    public const DEVELOPING = 'developing';

    private $roles;
    private $keys;
    private $profiles;
    private $matching;

    public function __construct(?CompanyRoleRepository $roles = null, ?KeyRoleRepository $keys = null, ?ProfileRepository $profiles = null, ?MatchService $matching = null)
    {
        $this->roles = $roles ?: new CompanyRoleRepository();
        $this->keys = $keys ?: new KeyRoleRepository();
        $this->profiles = $profiles ?: new ProfileRepository();
        $this->matching = $matching ?: new MatchService();
    }

    /** the group for a confirmed match (percent, or null when nothing can be said) */
    public static function level($confirmed, ?int $now = null, ?int $soon = null): string
    {
        $now = $now ?? Settings::readyNow();
        $soon = $soon ?? Settings::readySoon();
        if ($confirmed !== null && $confirmed >= $now) {
            return self::READY_NOW;
        }
        if ($confirmed !== null && $confirmed >= $soon) {
            return self::READY_SOON;
        }

        return self::DEVELOPING;
    }

    /**
     * @return array|null ['role' => [...], 'competences' => [...], 'holders' => [person], 'groups' => [level => [['person', 'match', 'resolved', 'consent']]]], null when the role is not this company's
     */
    public function forRole(int $roleId): ?array
    {
        $role = $this->roles->find($roleId);
        if ($role === null) {
            return null;
        }
        $competences = $this->roles->competences($roleId);
        $groups = [self::READY_NOW => [], self::READY_SOON => [], self::DEVELOPING => []];
        $holders = [];
        $holderIds = array_flip($this->roles->holders($roleId));
        foreach ($holderIds as $id => $_) {
            $p = $this->profiles->person($id);
            if ($p !== null) {
                $holders[] = $p;
            }
        }
        if (!$competences) {
            return ['role' => $role, 'competences' => [], 'holders' => $holders, 'groups' => $groups];
        }
        $requirements = array_map(static function (array $c): array {
            return ['id_competence' => $c['id_competence'], 'min_score' => $c['min_score'], 'importance' => 'required'];
        }, $competences);
        $stand = ['id' => 0, 'id_fncrole' => $roleId, 'role_name' => $role['name'], 'department_code' => '', 'apply_by' => '', 'description' => '', 'title' => $role['name']];
        foreach ($this->profiles->candidateIds(array_column($competences, 'id_competence')) as $userId) {
            if (isset($holderIds[$userId])) {
                continue;
            }
            $person = $this->profiles->person($userId);
            if ($person === null) {
                continue;
            }
            $profile = $this->matching->profile($userId);
            $consent = $this->profiles->hasConsent($userId);
            if (!$consent) {
                $profile['selfByCompetence'] = [];
                $profile['developing'] = [];
            }
            $result = $this->matching->evaluate($profile, $stand, null, $requirements);
            $counts = $result['match']['counts'];
            if ($counts['met_verified'] + $counts['met_self'] < 1) {
                continue;
            }
            $groups[self::level($result['match']['confirmed'])][] = ['person' => $person, 'match' => $result['match'], 'resolved' => $result['resolved'], 'consent' => $consent];
        }
        foreach ($groups as &$list) {
            usort($list, static function (array $a, array $b): int {
                return [$b['match']['confirmed'], $b['match']['potential'], $b['person']['id']] <=> [$a['match']['confirmed'], $a['match']['potential'], $a['person']['id']];
            });
        }
        unset($list);

        return ['role' => $role, 'competences' => $competences, 'holders' => $holders, 'groups' => $groups];
    }

    /**
     * Looks at every key role of the current tenant, tells HR what changed since the last look and when a key role has nobody ready now.
     * The first look at a role only records what is there (nobody is told about the starting point).
     *
     * @return array ['roles' => int, 'changes' => int, 'no_successor' => int]
     */
    public function refresh(): array
    {
        $out = ['roles' => 0, 'changes' => 0, 'no_successor' => 0];
        $tenant = TenantScope::id();
        $admins = \PluginEventNotifier::adminIds($tenant > 0 ? $tenant : null);
        $changes = [];
        $empty = [];
        foreach ($this->keys->all() as $key) {
            $data = $this->forRole($key['id_fncrole']);
            if ($data === null) {
                continue;
            }
            ++$out['roles'];
            $last = $this->keys->lastLevels($key['id_fncrole']);
            $now = [];
            foreach ($data['groups'] as $level => $list) {
                foreach ($list as $entry) {
                    $now[$entry['person']['id']] = ['level' => $level, 'confirmed' => $entry['match']['confirmed'], 'name' => $entry['person']['name']];
                }
            }
            if ($last) {
                foreach ($now as $userId => $n) {
                    if (($last[$userId] ?? null) !== null && $last[$userId] !== $n['level']) {
                        $changes[] = $n['name'] . ': ' . $data['role']['name'] . ' (' . self::label($last[$userId]) . ' to ' . self::label($n['level']) . ')';
                    } elseif (!isset($last[$userId]) && $n['level'] !== self::DEVELOPING) {
                        $changes[] = $n['name'] . ': ' . $data['role']['name'] . ' (now ' . self::label($n['level']) . ')';
                    }
                }
            }
            $this->keys->saveLevels($key['id_fncrole'], array_map(static function (array $n): array {
                return ['level' => $n['level'], 'confirmed' => $n['confirmed']];
            }, $now));
            $nobody = count($data['groups'][self::READY_NOW]) === 0;
            if ($nobody && !$key['no_successor_told']) {
                $empty[] = $data['role']['name'];
                $this->keys->setNoSuccessorTold($key['id_fncrole'], true);
            } elseif (!$nobody && $key['no_successor_told']) {
                $this->keys->setNoSuccessorTold($key['id_fncrole'], false);
            }
        }
        \Plugin\TalentMarketplace\Support\Audit::record('talent.pool_checked', 'The key roles were checked for readiness', 'talent.pool_checked', 'key_role', null, ['Key roles' => (string)$out['roles'], 'Changes' => (string)count($changes), 'Roles without a successor' => (string)count($empty)]);
        $url = rtrim((string)\Tangerine365\lib\Get::site_url(), '/') . '/appCore/index.php?r=adm/talentmarketplace/pool';
        if ($changes) {
            $out['changes'] = count($changes);
            TalentEvents::send(TalentEvents::SUCCESSION_CHANGED, $admins, count($changes) === 1 ? 'An employee changed readiness for a key role' : count($changes) . ' employees changed readiness for a key role', ['Readiness is worked out from the competences the LMS holds for each employee (and the skills of those who allowed it).'], array_slice($changes, 0, 30), $url, 'Open the Talent pool');
        }
        if ($empty) {
            $out['no_successor'] = count($empty);
            TalentEvents::send(TalentEvents::NO_SUCCESSOR, $admins, count($empty) === 1 ? 'A key role has nobody ready now' : count($empty) . ' key roles have nobody ready now', ['These key roles have no employee ready to take them over now. Open the Talent pool to see who is closest and what they still need to develop.'], $empty, $url, 'Open the Talent pool');
        }

        return $out;
    }

    /** the scheduled check: every tenant that has key roles, each with its own administrators */
    public function refreshAll(): int
    {
        $total = 0;
        $before = TenantScope::$override;
        try {
            foreach ($this->keys->tenants() as $tenant) {
                TenantScope::$override = $tenant;
                $total += $this->refresh()['roles'];
            }
        } finally {
            TenantScope::$override = $before;
        }

        return $total;
    }

    public static function label(string $level): string
    {
        $labels = [self::READY_NOW => 'ready now', self::READY_SOON => 'ready in about a year', self::DEVELOPING => 'needs development'];

        return $labels[$level] ?? $level;
    }
}
