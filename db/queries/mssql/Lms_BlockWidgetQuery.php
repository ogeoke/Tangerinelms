<?php

namespace Tangerine365\db\queries\mssql;

class Lms_BlockWidgetQuery
{
    public static function credits($params = [])
    {
        extract($params, EXTR_SKIP);

        return "SELECT c.idCourse, c.name, c.course_type, c.credits, cu.[status] " . " FROM %lms_course as c " . " JOIN %lms_courseuser as cu " . " ON (cu.idCourse = c.idCourse) WHERE cu.idUser=" . (int) $currentUser . " AND c.course_type IN (" . $courseTypeString . ") " . " AND cu.[status] = '" . _CUS_END . "' " . ($period_start != '' ? " AND cu.date_complete > '" . $period_start . "' " : '') . ($period_end != '' ? " AND cu.date_complete < '" . $period_end . "' " : '') . " ORDER BY c.name";

    }

}
