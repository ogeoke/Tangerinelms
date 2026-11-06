<?php

namespace Tangerine365\db\queries\mysqli;

class ApiUserQuery
{
    public static function getUserCourseAttendance($params = [])
    {
        extract($params, EXTR_SKIP);

        return "SELECT COALESCE(cu.`status`,0) AS `status`, count(cu.idUser) as cnt FROM learning_courseuser cu WHERE cu.iduser = $idst GROUP BY `status`";

    }

}
