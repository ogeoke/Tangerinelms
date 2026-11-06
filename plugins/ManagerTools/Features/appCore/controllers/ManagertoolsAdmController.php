<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\ManagerTools\Support\Settings;
use Plugin\ManagerTools\Team\Assignments;
use Plugin\ManagerTools\Team\ManagerRepository;
use Plugin\ManagerTools\Team\SelectionLabels;
use Plugin\ManagerTools\Team\TeamResolver;
use Plugin\TalentMarketplace\Support\Csrf;
use Plugin\TalentMarketplace\Support\SqlRepository;
use Plugin\TalentMarketplace\Support\TenantScope;

/**
 * Admin > Users > Manager tools: who the managers are and who is in each manager's team (chosen with the people selector).
 * Permissions of the administrator profiles: view (open the screens), manage (add or remove managers, change teams).
 * Everything is limited to the tenant of the signed-in administrator by the repositories.
 */
class ManagertoolsAdmController extends AdmController
{
    public $name = 'managertools';

    public function init()
    {
        \Plugin\ManagerTools\Plugin::bootstrap();
        if (!\PluginManager::is_plugin_active('ManagerTools') || !\PluginManager::is_plugin_active('TalentMarketplace')) {
            http_response_code(404);
            exit('Manager Tools is not available on this instance (it needs the Talent Marketplace).');
        }
        if (!checkPerm('view', true, 'managertools', 'framework')) {
            http_response_code(403);
            exit('Access denied.');
        }
        \Util::get_css(\Tangerine365\lib\Get::rel_path('base') . '/plugins/TalentMarketplace/assets/talentmarketplace.css?v=' . (int)filemtime(_plugins_ . '/TalentMarketplace/assets/talentmarketplace.css'), true, true);
        \Util::get_js(\Tangerine365\lib\Get::rel_path('base') . '/plugins/TalentMarketplace/assets/talentmarketplace.js?v=' . (int)filemtime(_plugins_ . '/TalentMarketplace/assets/talentmarketplace.js'), true, true, 'text/javascript', 'defer');
        \Util::get_css(\Tangerine365\lib\Get::rel_path('base') . '/plugins/ManagerTools/assets/managertools.css?v=' . (int)filemtime(_plugins_ . '/ManagerTools/assets/managertools.css'), true, true);
    }

    public function viewPath()
    {
        return _plugins_ . '/ManagerTools/Features/appCore/views';
    }

    private function canManage(): bool
    {
        return checkPerm('manage', true, 'managertools', 'framework');
    }

    private function actorId(): int
    {
        return (int)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
    }

    private function back(string $url): void
    {
        \Util::jump_to($url);
        exit;
    }

    private function requirePost(string $permission = 'manage'): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Csrf::valid() || !checkPerm($permission, true, 'managertools', 'framework')) {
            http_response_code(403);
            exit('Access denied.');
        }
    }

    /** the name of a person, for the lists */
    private function names(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $db = new class extends SqlRepository {
            public function names(array $ids): array
            {
                $out = [];
                foreach ($this->rows('SELECT idst, userid, firstname, lastname, email FROM core_user WHERE idst IN (' . implode(',', $ids) . ')' . TenantScope::lmsAnd('core_user')) as $r) {
                    $name = trim($r['firstname'] . ' ' . $r['lastname']);
                    $out[(int)$r['idst']] = ['name' => $name !== '' ? $name : ltrim((string)$r['userid'], '/'), 'userid' => ltrim((string)$r['userid'], '/'), 'email' => (string)$r['email']];
                }

                return $out;
            }
        };

        return $db->names($ids);
    }

    /** the active administrators (administrators and super administrators) of the tenant who are not managers yet, by name */
    private function administrators(array $exclude): array
    {
        $repo = new class extends SqlRepository {
            public function find(array $exclude): array
            {
                $skip = $exclude ? ' AND u.idst NOT IN (' . implode(',', array_map('intval', $exclude)) . ')' : '';
                $rows = $this->rows(
                    'SELECT DISTINCT u.idst, u.userid, u.firstname, u.lastname FROM core_user u'
                    . ' JOIN core_group_members m ON m.idstMember = u.idst JOIN core_group g ON g.idst = m.idst'
                    . " WHERE g.groupid IN ('/framework/level/godadmin', '/framework/level/admin') AND u.valid = 1" . TenantScope::lmsAnd('core_user', 'u') . $skip
                    . ' ORDER BY u.lastname, u.firstname'
                );

                return array_map(static function (array $r): array {
                    $name = trim($r['firstname'] . ' ' . $r['lastname']);

                    return ['idst' => (int)$r['idst'], 'name' => $name !== '' ? $name : ltrim((string)$r['userid'], '/'), 'userid' => ltrim((string)$r['userid'], '/')];
                }, $rows);
            }
        };

        return $repo->find($exclude);
    }

    private function searchUsers(string $word, array $exclude): array
    {
        $names = new class extends SqlRepository {
            public function find(string $word, array $exclude): array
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
                    $name = trim($r['firstname'] . ' ' . $r['lastname']);

                    return ['idst' => (int)$r['idst'], 'name' => $name !== '' ? $name : ltrim((string)$r['userid'], '/'), 'userid' => ltrim((string)$r['userid'], '/'), 'email' => (string)$r['email']];
                }, $rows);
            }
        };

        return $names->find($word, $exclude);
    }

    /** the managers, with the size of their teams; and the box to make somebody a manager */
    public function show()
    {
        $managers = new ManagerRepository();
        $resolver = new TeamResolver($managers);
        $list = $managers->managers();
        $names = $this->names(array_column($list, 'manager_id'));
        $rows = [];
        foreach ($list as $m) {
            $rows[] = [
                'id' => $m['manager_id'],
                'name' => $names[$m['manager_id']]['name'] ?? ('#' . $m['manager_id']),
                'userid' => $names[$m['manager_id']]['userid'] ?? '',
                'chosen' => $m['chosen'],
                'people' => count($resolver->usersOf($m['manager_id'])),
            ];
        }
        $word = trim((string)\Tangerine365\lib\Get::req('q', DOTY_STRING, ''));
        $this->render('show', [
            'managers' => $rows,
            'canManage' => $this->canManage(),
            'word' => $word,
            'found' => $this->canManage() ? $this->searchUsers($word, array_column($list, 'manager_id')) : [],
            'administrators' => $this->canManage() ? $this->administrators(array_column($list, 'manager_id')) : [],
            'msg' => (string)\Tangerine365\lib\Get::req('msg', DOTY_ALPHANUM, ''),
            'csrf' => Csrf::field() . Csrf::signatureField(),
        ]);
    }

    /** one manager: what was chosen for them, the team that gives, and the button that opens the people selector */
    public function team()
    {
        $managerId = (int)\Tangerine365\lib\Get::req('manager', DOTY_INT, 0);
        $managers = new ManagerRepository();
        if (!$managers->isManager($managerId)) {
            $this->back('index.php?r=adm/managertools/show&msg=unknown');
        }
        $resolver = new TeamResolver($managers);
        $people = $resolver->usersOf($managerId);
        $names = $this->names(array_merge([$managerId], array_slice($people, 0, 200)));
        $labels = (new SelectionLabels())->describe($managers->selection($managerId), \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() == ADMIN_GROUP_GODADMIN);   // only a super administrator, who sees every company in the selector, is told who they are
        $others = [];
        foreach ($people as $id) {
            $others[$id] = count(array_diff($resolver->managersOf($id), [$managerId]));
        }
        $this->render('team', [
            'managerId' => $managerId,
            'managerName' => $names[$managerId]['name'] ?? ('#' . $managerId),
            'labels' => $labels,
            'people' => array_map(static function (int $id) use ($names, $others): array {
                return ['id' => $id, 'name' => $names[$id]['name'] ?? ('#' . $id), 'userid' => $names[$id]['userid'] ?? '', 'otherManagers' => $others[$id] ?? 0];
            }, array_slice($people, 0, 200)),
            'total' => count($people),
            'sharedWithOthers' => count(array_filter($others)),
            'canManage' => $this->canManage(),
            'selectorUrl' => 'index.php?r=adm/userselector/show&instance=managerteam&id=' . $managerId . '&load=1',
            'msg' => (string)\Tangerine365\lib\Get::req('msg', DOTY_ALPHANUM, ''),
            'csrf' => Csrf::field() . Csrf::signatureField(),
        ]);
    }

    public function addmanager()
    {
        $this->requirePost();
        $userId = (int)\Tangerine365\lib\Get::req('user', DOTY_INT, 0);
        $added = (new Assignments())->addManager($this->actorId(), $userId);
        $this->back($added ? 'index.php?r=adm/managertools/team&manager=' . $userId . '&msg=added' : 'index.php?r=adm/managertools/show&msg=notadded');
    }

    public function removemanager()
    {
        $this->requirePost();
        $managerId = (int)\Tangerine365\lib\Get::req('manager', DOTY_INT, 0);
        (new Assignments())->removeManager($this->actorId(), $managerId);
        $this->back('index.php?r=adm/managertools/show&msg=removed');
    }
}
