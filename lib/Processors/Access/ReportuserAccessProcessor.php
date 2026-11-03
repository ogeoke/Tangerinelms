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

class ReportuserAccessProcessor extends AccessProcessor
{

    public const NAME = 'reportuser';

    public function getAccessList($resourceId) : array {

        return $this->accessModel->getAccessList($resourceId);
    }

    public function setAccessList($resourceId, array $selection) : self {

        $flag = $this->accessModel->setAccessList($resourceId, $selection);

        switch((int) $resourceId) {
            case 5:
            case 2:
                $link = 'index.php?modname=report&op=report_sel_columns';
                break;

            case 4:

                $link = 'index.php?modname=report&op=report_save';
                if ((string) $resourceId === '4') {
                    $link = 'index.php?modname=report&op=report_columns_filter&substep=columns_selection';
                }
                break;
        }

        
        $link = !$flag ? $this->accessModel->getLink() : $link;
        $this->setRedirect($link);
     

        return $this;
        
    }
}


