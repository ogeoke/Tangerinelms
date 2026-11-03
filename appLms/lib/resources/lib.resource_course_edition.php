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

/**
 * @version  $Id: $
 */
// ----------------------------------------------------------------------------

require_once _adm_ . '/lib/resources/lib.resource_model.php';

class ResourceCourse_edition extends ResourceModel
{
    public function __construct($prefix = false, $dbconn = null)
    {
        $this->setResourceCode('course_edition');
        parent::__construct($prefix, $dbconn);
    }

    public function checkAvailability($resource_id, $start_date = false, $end_date = false)
    {
        /* $res=FALSE;

        $found=$this->getResourceEntries((int)$resource_id, $start_date, $end_date);

        if (count($found) < $this->getAllowedSimultaneously())
            $res=TRUE; */

        $res = true;

        return $res;
    }
}
