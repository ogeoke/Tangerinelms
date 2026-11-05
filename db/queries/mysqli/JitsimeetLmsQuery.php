<?php

namespace Tangerine365\db\queries\mysqli;

class JitsimeetLmsQuery
{
    public static function getCourseList($params = [])
    {
        extract($params, EXTR_SKIP);
        return "SELECT idCourse,code, CONCAT(`name`, ' - `', code,'`') AS course_title FROM %lms_course WHERE course_type <> 'assessment' $courseidQry ORDER BY `name`";
    }

    public static function getNextMeetingId()
    {
        return "SELECT LAST_INSERT_ID('learning_jitsimeet') AS currentId";
    }
}