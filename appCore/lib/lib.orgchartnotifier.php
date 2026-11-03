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

require_once _base_ . '/lib/lib.event.php';

/**
 * This is the class for ClassEvents in Tangerine365.
 *
 * @version  $Id:$
 */
class Tangerine365OrgchartNotifier extends Tangerine365EventConsumer
{
    public function _getConsumerName()
    {
        return 'Tangerine365OrgchartNotifier';
    }

    public function actionEvent(&$event)
    {
        parent::actionEvent($event);

        $event_throw = $event->getClassName();
        switch ($event_throw) {
            case 'UserDel':
                $id_user = $event->getProperty('userdeleted');
                // remove user from associated
                $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
                $acl_man->removeFromAllGroup($id_user);
             break;
        }

        return true;
    }
}
