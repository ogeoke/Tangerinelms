<?php

namespace Tangerine365\db\queries\mssql;

class JitsimeetLmsQuery
{
    public static function getCourseList($params = []): string
    {
        extract($params, EXTR_SKIP);
        return "SELECT idCourse,code, CONCAT([name], ' - [', code,']') AS course_title FROM %lms_course WHERE course_type <> 'assessment' $courseidQry ORDER BY [name]";
    }

    public static function getNextMeetingId(): string
    {
        return "SELECT IDENT_CURRENT('learning_jitsimeet') AS currentId";
    }
}