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

require_once \Tangerine365\lib\Tangerine365::inc(_lib_ . '/Helpers/Filters/FilterManager.php');

class FilterCourseManager extends FilterManager
{
    public function getCookieIndex(string $param, ?string $prefix = null): string
    {
        $arrayPartitions = [];
        $cookieIndex = '';
        if ($prefix) {
            $arrayPartitions[] = $prefix;
        }

        switch ($param) {
            case 'filter_cat':
                    $arrayPartitions[] = 'my_course';
                    $arrayPartitions[] = 'category';
                break;

            default:
            //not defined behaviour
                $arrayPartitions = [];
                break;
        }

        if (count($arrayPartitions)) {
            $cookieIndex = implode('.', $arrayPartitions);
        }

        return $cookieIndex;
    }
}
