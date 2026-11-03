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

Events::listen('platform.upgrade', function ($event) {
    
    $upgraderPath = _base_ . '/eventListeners/Upgrade/';
    $params = $event['params'] ?? [];
    $upgradeNamespace = 'Tangerine365\eventListeners\Upgrade\\';

    if(!$event['upgrade_class']) {
        throw new \Exception('Missing upgrade class');
    }

    if(!preg_match('/\b[(Pre|Post)+Version]+[0-9]{14}+$/', $event['upgrade_class'])) {
        throw new \Exception('Wrong format class');
    }

    if(file_exists($upgraderPath . $event['upgrade_class'] . '.php')) {
        
        $className = $upgradeNamespace . $event['upgrade_class'];
       
        return (new $className($params))->run();
    }


});