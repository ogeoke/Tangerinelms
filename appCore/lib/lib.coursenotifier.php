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
 * @version  $Id: lib.coursenotifier.php 113 2006-03-08 18:08:42Z ema $
 */
class Tangerine365CourseNotifier extends Tangerine365EventConsumer
{
    public function _getConsumerName()
    {
        return 'Tangerine365UserNotifier';
    }

    public function actionEvent(&$event)
    {
        require_once _lms_ . '/lib/lib.subscribe.php';

        parent::actionEvent($event);

        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();;

        // recover event information
        $id_user = $event->getProperty('userdeleted');

        $man_subs = new CourseSubscribe_Management();
        $man_subs->unsubscribeUserFromAllCourses($id_user);

        return true;
    }
}
