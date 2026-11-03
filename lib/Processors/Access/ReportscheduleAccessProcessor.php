<?php

namespace Tangerine365\lib\Processors\Access;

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

class ReportscheduleAccessProcessor extends AccessProcessor
{

    public const NAME = 'reportschedule';

    public function getAccessList($resourceId) : array {

        return $this->accessModel->getAccessList($resourceId);
    }

    public function setAccessList($resourceId, array $selection) : self {

        $result =$this->accessModel->setAccessList($resourceId, $selection);

        if ($result !== false) {
            $this->setRedirect('index.php?modname=report&op=schedulelist&idrep=' . $resourceId);
        }

        return $this;
        
    }
}


