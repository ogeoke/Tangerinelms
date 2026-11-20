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

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class AdmController extends Controller
{
    protected $_mvc_name = 'admcontroller';

    public function viewPath()
    {
        return _adm_ . '/views';
    }

    public function init()
    {
        parent::init();
        if (!defined('CORE')) {
            checkRole('/framework/admin/' . $this->_mvc_name . '/view', false);
        } else {
            checkPerm('view', false, $this->_mvc_name, 'framework');
        }
    }

    /**
     * Subclasses that override init() skip the role check above, so they must call one of these.
     */
    protected function requireLogin(): void
    {
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if (!$user->isLoggedIn() || $user->isAnonymous()) {
            $this->denyAccess();
        }
    }

    protected function requireGodAdmin(): void
    {
        $this->requireLogin();
        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
            $this->denyAccess();
        }
    }

    protected function requireBaseSuperAdmin(): void
    {
        $this->requireLogin();
        if (!isBaseSuperAdmin()) {
            $this->denyAccess();
        }
    }

    private function denyAccess(): void
    {
        http_response_code(403);
        exit("You can't access");
    }

    public function templatePath()
    {
        return _templates_ . '/' . getTemplate() . '/layout/appCore';
    }
}
