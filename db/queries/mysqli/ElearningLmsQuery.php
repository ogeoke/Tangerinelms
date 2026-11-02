<?php

namespace Tangerine365\db\queries\mysqli;

class ElearningLmsQuery
{
    public static function getFilterStatusCourse($params = [])
    {
        extract($params, EXTR_SKIP);

        return "SELECT DISTINCT COALESCE(`status`,0) AS status_course  FROM learning_courseuser WHERE learning_courseuser.idUser = " .
        (int) $id_user;

    }

    public static function findAll($params = [])
    {
        extract($params, EXTR_SKIP);
        return "SELECT c.idCourse, c.course_type, c.idCategory, c.code, c.name, c.description, c.box_description, c.difficult,  c.`status`, c.level_show_user, " .
        "	  c.course_edition, c.sub_start_date, c.sub_end_date, " .
        "    c.max_num_subscribe, c.create_date, " .
        "    c.direct_play, c.img_othermaterial, c.course_demo, c.use_logo_in_courselist, c.img_course, c.lang_code, " .
        "	  c.course_vote, c.hour_end , c.hour_begin, " .
        "    c.date_begin, c.date_end, c.valid_time, c.show_result, c.userStatusOp, c.auto_unsubscribe, c.unsubscribe_date_limit , " .
        "    COALESCE(cu.`status`,0) AS user_status, cu.level, cu.date_inscr, cu.date_first_access, cu.date_complete, COALESCE(cu.waiting,0) AS waiting," .
        "    cd.unsubscribe_date_limit as date_unsubscribe_date_limit, " .
        " c.show_progress, c.show_rules " .
        " FROM learning_course AS c " .
        " JOIN learning_courseuser AS cu ON (c.idCourse = cu.idCourse)  " .
        " left JOIN learning_course_date AS cd ON (c.idCourse = cd.id_course)  " .
        " left JOIN learning_category AS cat ON (c.idCategory = cat.idCategory) ";

    }
}
