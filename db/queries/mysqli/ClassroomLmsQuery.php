<?php

namespace Tangerine365\db\queries\mysqli;

class ClassroomLmsQuery
{
    public static function getUserEditionsInfo($params = [])
    {
        extract($params, EXTR_SKIP);

        return "
            WITH DistinctLocations AS (
                SELECT DISTINCT l.location, dd.id_date
                FROM %lms_course_date_day AS dd
                LEFT JOIN %lms_classroom AS c ON dd.classroom = c.idClassroom
                LEFT JOIN %lms_class_location AS l ON l.location_id = c.location_id
                WHERE dd.id_date IN (" . $id_date_arr . ") AND dd.deleted = 0
            )
            SELECT dd.id_date, MIN(dd.date_begin) AS date_begin, MAX(dd.date_end) AS date_end, dd.pause_begin, dd.pause_end,
                   c.idClassroom, c.name AS class_name, GROUP_CONCAT(DistinctLocations.location SEPARATOR ', ') AS location,
                   d.id_course
            FROM %lms_course_date_day AS dd
            JOIN %lms_course_date AS d ON d.id_date = dd.id_date
            LEFT JOIN %lms_classroom AS c ON dd.classroom = c.idClassroom
            LEFT JOIN DistinctLocations ON DistinctLocations.id_date = dd.id_date
            WHERE dd.id_date IN (" . $id_date_arr . ") AND dd.deleted = 0
            GROUP BY dd.id_date, dd.pause_begin, dd.pause_end, c.idClassroom, c.name, d.id_course";
    }

    public static function getUserEditionsInfo1($params = [])
    {
      extract($params, EXTR_SKIP);

      return  "SELECT d.id_date, d.id_course, d.code, d.name, d.`status`, d.unsubscribe_date_limit FROM %lms_course_date AS d JOIN %lms_course_date_user AS du ON (du.id_date = d.id_date) WHERE du.id_user = " . (int)$id_user . " AND d.id_course IN (" . $courses . ")";
    }


    public static function findAll($params = [])
    {
      extract($params, EXTR_SKIP);

        return "SELECT c.idCourse, c.course_type, c.idCategory, c.code, c.name, c.description, c.lang_code, c.difficult, "
            . "c.subscribe_method, c.date_begin, c.date_end, c.max_num_subscribe, c.create_date, "
            . "c.status AS course_status, c.course_edition, "
            . "c.classrooms, c.img_othermaterial, c.course_demo, c.course_vote, "
            . "c.use_logo_in_courselist, c.img_course, "
            . "c.can_subscribe, c.sub_start_date, c.sub_end_date, c.valid_time, c.userStatusOp, c.show_result, "
            . "cu.status AS user_status, cu.level, cu.date_inscr, cu.date_first_access, cu.date_complete, cu.waiting, "
            . "c.auto_unsubscribe, c.unsubscribe_date_limit "
            . "FROM %lms_course AS c "
            . "JOIN %lms_courseuser AS cu ON c.idCourse = cu.idCourse "
            . "WHERE " . $where_clause . " "
            . "ORDER BY " . $orderby;
    }

}
