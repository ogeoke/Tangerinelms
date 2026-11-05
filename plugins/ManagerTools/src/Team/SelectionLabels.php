<?php

namespace Plugin\ManagerTools\Team;

use Plugin\TalentMarketplace\Support\SqlRepository;
use Plugin\TalentMarketplace\Support\TenantScope;

/**
 * Puts a name to each thing chosen with the people selector, grouped as the selector's tabs are: people, groups, organization chart, roles, levels.
 * Read only; used to show a manager's choices as chips.
 */
class SelectionLabels extends SqlRepository
{
    private const LEVELS = ['godadmin' => 'Super administrator', 'admin' => 'Administrator', 'user' => 'User'];

    /**
     * @param int[] $idsts
     * @return array ['otherCompany' => int (chosen people of another company: not counted, not named), 'user' => [['idst' => int, 'label' => string, 'note' => string]], 'group' => [...], 'org' => [...], 'role' => [...], 'level' => [...]]
     */
    public function describe(array $idsts, bool $nameOtherCompany = false): array
    {
        $out = ['user' => [], 'group' => [], 'org' => [], 'role' => [], 'level' => [], 'otherCompany' => 0];
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsts), static function (int $v): bool {
            return $v > 0;
        })));
        if (!$ids) {
            return $out;
        }
        $in = implode(',', $ids);
        $lang = $this->language();

        $owned = [];
        foreach ($this->rows('SELECT idst, userid, firstname, lastname, valid FROM core_user WHERE idst IN (' . $in . ')' . TenantScope::lmsAnd('core_user')) as $r) {
            $name = trim($r['firstname'] . ' ' . $r['lastname']);
            $owned[(int)$r['idst']] = true;
            $out['user'][] = ['idst' => (int)$r['idst'], 'label' => $name !== '' ? $name : ltrim((string)$r['userid'], '/'), 'note' => (int)$r['valid'] === 1 ? '' : 'inactive, not in the team'];
        }
        // people of another company are chosen but never counted: only their number is shown, never their names
        $other = 0;
        foreach ($this->rows('SELECT idst, userid, firstname, lastname FROM core_user WHERE idst IN (' . $in . ')') as $r) {
            if (!isset($owned[(int)$r['idst']])) {
                ++$other;
                if ($nameOtherCompany) {
                    $name = trim($r['firstname'] . ' ' . $r['lastname']);
                    $out['user'][] = ['idst' => (int)$r['idst'], 'label' => $name !== '' ? $name : ltrim((string)$r['userid'], '/'), 'note' => 'other company, not in the team'];
                }
            }
        }
        $out['otherCompany'] = $other;

        // an organization node can be chosen alone (idst_oc) or with everything below it (idst_ocd)
        $nodes = [];
        foreach ($this->rows(
            'SELECT t.idst_oc, t.idst_ocd, c.lang_code, c.translation FROM core_org_chart_tree t JOIN core_org_chart c ON c.id_dir = t.idOrg'
            . ' WHERE t.idst_oc IN (' . $in . ') OR t.idst_ocd IN (' . $in . ')'
        ) as $r) {
            foreach (['idst_oc' => false, 'idst_ocd' => true] as $column => $with) {
                $key = (int)$r[$column];
                if (!in_array($key, $ids, true)) {
                    continue;
                }
                if (!isset($nodes[$key]) || $r['lang_code'] === $lang || ($nodes[$key]['lang'] !== $lang && $r['lang_code'] === 'english')) {
                    $nodes[$key] = ['label' => (string)$r['translation'], 'with' => $with, 'lang' => (string)$r['lang_code']];
                }
            }
        }
        foreach ($nodes as $idst => $n) {
            $out['org'][] = ['idst' => $idst, 'label' => $n['label'] !== '' ? $n['label'] : '(unnamed)', 'note' => $n['with'] ? 'with its sub-departments' : ''];
        }

        $roleNames = [];
        foreach ($this->rows('SELECT id_fncrole, lang_code, name FROM core_fncrole_lang WHERE id_fncrole IN (' . $in . ')' . TenantScope::lmsAnd('core_fncrole_lang')) as $r) {
            $id = (int)$r['id_fncrole'];
            if (!isset($roleNames[$id]) || $r['lang_code'] === $lang) {
                $roleNames[$id] = (string)$r['name'];
            }
        }
        foreach ($roleNames as $idst => $name) {
            $out['role'][] = ['idst' => $idst, 'label' => $name, 'note' => ''];
        }

        $known = array_merge(array_column($out['user'], 'idst'), array_keys($nodes), array_keys($roleNames));
        foreach ($this->rows('SELECT idst, groupid FROM core_group WHERE idst IN (' . $in . ')') as $r) {
            $idst = (int)$r['idst'];
            if (in_array($idst, $known, true)) {
                continue;
            }
            $groupId = (string)$r['groupid'];
            if (strpos($groupId, '/framework/level/') === 0) {
                $level = substr($groupId, strlen('/framework/level/'));
                $out['level'][] = ['idst' => $idst, 'label' => self::LEVELS[$level] ?? $level, 'note' => ''];
            } elseif (strpos($groupId, '/oc') === false) {
                $out['group'][] = ['idst' => $idst, 'label' => ltrim($groupId, '/'), 'note' => ''];
            }
        }
        foreach (['user', 'group', 'org', 'role', 'level'] as $kind) {
            $list = $out[$kind];
            usort($list, static function (array $a, array $b): int {
                return strcasecmp($a['label'], $b['label']);
            });
            $out[$kind] = $list;
        }

        return $out;
    }

    private function language(): string
    {
        return class_exists('Lang', false) && method_exists('Lang', 'get') ? (string)\Lang::get() : 'english';
    }
}
