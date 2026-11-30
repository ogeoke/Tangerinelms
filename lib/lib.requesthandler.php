<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

class RequestHandler
{
    /** Routes that only read data and never write the session: see the session release in run(). */
    private const READ_ONLY_ROUTES = [
        'lms/lomanagerrepo/getfoldertree',
        'lms/lomanagerorganization/getfoldertree',
        'lms/lomanagerhomerepo/getfoldertree',
        'lms/lomanagerrepo/get',
        'lms/lomanagerorganization/get',
        'lms/lomanagerhomerepo/get',
    ];

    private $mvc_app;
    private $mvc_name;
    private $task;

    public function __construct($req, $app)
    {
        $req = preg_replace('/[^a-zA-Z0-9\-\_\/]+/', '', $req);
        $r = explode('/', $req);
        if (count($r) == 2) {
            // Only class and method defined in the path requested
            array_unshift($r, $app);
        }
        if (count($r) == 3) {
            $this->mvc_app = $r[0];
            $this->mvc_name = $r[1];
            $this->task = $r[2];

            return true;
        } else {
            return false;
        }
    }

    /** adm controllers reachable without a session (login, SSO, installer); everything else needs a login. */
    private const PUBLIC_ADM_CONTROLLERS = ['homepage', 'system'];

    private function isBlockedAnonymous(): bool
    {
        if (strtolower($this->mvc_app) !== 'adm' || in_array(strtolower($this->mvc_name), self::PUBLIC_ADM_CONTROLLERS, true)) {
            return false;
        }
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();

        return !$user->isLoggedIn() || $user->isAnonymous();
    }

    /** admin LMS actions that target a course (edit, subscriptions, editions...) only work on the current tenant's courses. */
    private function guardTenantCourse(): void
    {
        if (strtolower($this->mvc_app) !== 'alms') {
            return;
        }
        foreach (['id_course', 'idCourse'] as $key) {
            requireTenantAccess('%lms_course', 'idCourse', \Tangerine365\lib\Get::req($key, DOTY_INT, 0));
        }
    }

    /**
     * Record ids the admin screens take, by controller, or by controller/task where a parameter names other records in
     * that task. A comma separated list (the bulk user actions) is checked id by id.
     */
    private const TENANT_ID_PARAMS = [
        'usermanagement' => ['users' => 'user', 'id_user' => 'user', 'idst' => 'user',
            'node_id' => 'org', 'id_org' => 'org', 'id_parent' => 'org', 'src' => 'org', 'dest' => 'org'],
        'usermanagement/addfolder_dialog' => ['id' => 'org'],
        'usermanagement/assignuser' => ['id' => 'org'],
        'usermanagement/importusers' => ['id' => 'org'],
        'groupmanagement' => ['id' => 'group', 'id_group' => 'group', 'id_user' => 'user'],
        'course' => ['node_id' => 'category'],
        'label' => ['id_common_label' => 'label'],
        'competences' => ['id' => 'competence', 'id_competence' => 'competence', 'id_category' => 'competence_category', 'node_id' => 'competence_category', 'id_user' => 'user'],
        'competences/add_category' => ['id' => 'competence_category'],
        'competences/add_competence' => ['id' => 'competence_category'],
        'competences/mod_category' => ['id' => 'competence_category'],
        'competences/renamecategory' => ['id' => 'competence_category'],
    ];

    /**
     * Admin actions on users, groups, categories, labels and skills only work on records of the current tenant (or of
     * the main site on the main site), the same rule as the lists: an id of another tenant's record typed into the
     * request is refused before the controller runs.
     */
    private function guardTenantIds(): void
    {
        if (!in_array(strtolower($this->mvc_app), ['adm', 'alms'], true) || !isCloudInstance()) {
            return;
        }
        $name = strtolower($this->mvc_name);
        $task = preg_replace('/task$/', '', strtolower($this->task));
        $params = array_merge(self::TENANT_ID_PARAMS[$name] ?? [], self::TENANT_ID_PARAMS[$name . '/' . $task] ?? []);

        foreach ($params as $param => $kind) {
            $value = \Tangerine365\lib\Get::req($param, DOTY_MIXED, '');
            $ids = array_filter(array_map('intval', is_array($value) ? $value : explode(',', (string) $value)));
            foreach ($ids as $id) {
                if (!$this->idInTenant($kind, $id)) {
                    http_response_code(403);
                    accessDenied();
                }
            }
        }
    }

    private function idInTenant(string $kind, int $id): bool
    {
        switch ($kind) {
            case 'user': // an active, pending or deleted user
                if (isBaseSuperAdmin()) {
                    return true; // User Management lists every tenant's users to the base Super Administrator
                }

                return isTenantAccessible('%adm_user', 'idst', $id)
                    && isTenantAccessible('%adm_user_temp', 'idst', $id)
                    && isTenantAccessible('%adm_deleted_user', 'idst', $id);
            case 'group': // groups have no tenant_id: a tenant's groups are the ones its admins manage
                $query = 'SELECT 1 FROM %adm_group AS g WHERE g.idst = ' . $id;
                $exists = sql_query($query);
                if (!$exists || !sql_num_rows($exists)) {
                    return true;
                }
                $visible = sql_query($query . \Tangerine365\lib\Tangerine365::getAclManager()->tenantGroupScope('g'));

                return $visible && (bool) sql_num_rows($visible);
            case 'org': // an org chart node belongs to the tenant whose base node (level 1) holds it
                if (isBaseSuperAdmin()) {
                    return true;
                }
                $top = TenantContext::getTenantIdFromOrgTree($id);
                if ($top === null) {
                    return true; // no such node
                }
                $nodeTenant = TenantContext::getTenantByOrgId($top) ? $top : null;

                return $nodeTenant === getCurrentTenantId();
            case 'category':
                return isTenantAccessible('%lms_category', 'idCategory', $id);
            case 'label':
                return isTenantAccessible('%lms_label', 'id_common_label', $id);
            case 'competence':
                return isTenantAccessible('%lms_competence', 'id_competence', $id);
            case 'competence_category':
                return isTenantAccessible('%lms_competence_category', 'id_category', $id);
        }

        return true;
    }

    private function valid()
    {
        if (isset($this->mvc_app) && isset($this->mvc_name) && isset($this->task)) {
            return true;
        } else {
            return false;
        }
    }

    public function run($ajax = false)
    {
        try{
            if ($this->valid()) {
                $mvc_app = $this->mvc_app;
                $mvc_name = $this->mvc_name;
                $task = $this->task;

                if ($this->isBlockedAnonymous() || is1GovDisabledModule($mvc_name)) {
                    http_response_code(403);
                    accessDenied();
                }

                $this->guardTenantCourse();
                $this->guardTenantIds();

                $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
                if ($user->isLoggedIn() && !$user->isAnonymous() && !in_array($task, ['check_inactivity', 'network_status'])) {
                    setLastInteractionAt();
                }

                // read-only requests that a page sends in bursts (the learning object manager sends 7 or more at once):
                // release the session file lock, otherwise they wait for each other one by one
                if (in_array(strtolower($mvc_app . '/' . $mvc_name . '/' . $task), self::READ_ONLY_ROUTES, true)) {
                    \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->save();
                }

                if (!$controller = PluginManager::get_feature($mvc_app, $mvc_name)) {
                    $mvc_class = ucfirst(strtolower($mvc_name)) . ucfirst(strtolower($mvc_app)) . 'Controller';
                    $controller = new $mvc_class($mvc_name);
                }
                if (!$ajax) {
                    ob_clean();
                }
                $controller->request($task);
                if (!$ajax) {
                    $GLOBALS['page']->add(ob_get_contents(), 'content');
                    ob_clean();
                } else {
                    aout(ob_get_contents());
                }
            } else {
                throw new Exception('Request not valid');
            }

        }
        catch (\Exception $exception) {
            \Events::trigger('core.logger.systemlog', [
                'action' => 'ERROR',
                'details' => "An error occurred while processing the task: <br>" .
                            "Task: $task <br>",
                'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
                'exception' => $exception
            ]);
        }
    }
}
