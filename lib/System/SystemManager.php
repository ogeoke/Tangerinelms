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

namespace Tangerine365\lib\System;

use Tangerine365\lib\Request\RequestManager;

class SystemManager
{

    protected $request;

    private static ?SystemManager $instance = null;

    /**
     * @return SystemManager
     */
    public static function getInstance() : SystemManager
    {
        if (self::$instance === null) {
            $c = __CLASS__;
            self::$instance = new $c();
        }
        // echo '<pre>' .print_r(self::$instance, true) .'</pre>'; exit;

        return self::$instance;
    }


    public function __construct() {

        $this->request = RequestManager::getInstance()->getRequest();
    }


    public function checkSystemRoutes($check = false)
    {
        $route = '/^(adm\/system\/)(\w+)+$/';
        if ($check) {
            $route = '/^(adm\/system\/checkSystemStatus)+$/';
        }
        return $this->request->query->get('r') && (bool)preg_match($route, $this->request->query->get('r'));
    }

    public function fileLockExistence()
    {
        // forma.lock is the name installs made before the rename to Tangerine365 still have
        return file_exists(_base_ . '/tangerine365.lock') || file_exists(_base_ . '/forma.lock');
    }


    //Disabled - htacces use not used at moment
    public function checkWebServer()
    {

        return (bool)preg_match('/^(Apache)/', $this->request->server->get('SERVER_SOFTWARE')??'');
    }


}