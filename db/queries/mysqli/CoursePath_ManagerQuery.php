<?php

namespace Tangerine365\db\queries\mysqli;

class CoursePath_ManagerQuery
{
    public static function subscribeUserToCoursePath($params = [])
    {
        extract($params, EXTR_SKIP);

        $query = 'SELECT idUser, COUNT(*) '
        . ' FROM %lms_courseuser '
        . ' WHERE idCourse IN (' . implode(',', array_values($courses)) . ') '
        . ' AND idUser IN (' . implode(',', $users) . ") AND `status` = '" . _CUS_END . "' "
        . ' GROUP BY idUser';

        return $query;
    }

}
