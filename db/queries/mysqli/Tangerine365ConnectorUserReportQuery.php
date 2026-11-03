<?php

namespace Tangerine365\db\queries\mysqli;

class Tangerine365ConnectorUserReportQuery
{
    public static function connect($params = [])
    {
        extract($params, EXTR_SKIP);

        return "
        SELECT u.idst, REPLACE(u.userid,'/','') login, CONCAT (u.firstname, ' ', u.lastname) user_name , c.idCourse id_course,
        cat.path category, c.code, c.name course, c.`status` course_status,
        cu.date_inscr subscribe_date,
        cu.date_first_access  begin_date,
        cu.date_complete  complete_date,
        cu.`status`  user_status,
        cu.score_given  score
        FROM  learning_courseuser AS cu
        join learning_course as c on cu.idCourse = c.idCourse
        join core_user as u on cu.idUser = u.idst
        left join learning_category as cat on c.idCategory = cat.idCategory";

    }

}
