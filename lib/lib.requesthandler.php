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
                    exit("You can't access");
                }

                $this->guardTenantCourse();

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
