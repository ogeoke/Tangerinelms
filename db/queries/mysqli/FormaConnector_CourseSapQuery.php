<?php

namespace FormaLms\db\queries\mysqli;

class FormaConnector_CourseSapQuery
{
    public static function connect($params = [])
    {
        extract($params, EXTR_SKIP);

        return "
		SELECT cu.idUser, c.idCourse, c.code, cu.date_complete
		FROM  %lms_courseuser AS cu
			JOIN " . $GLOBALS['prefix_lms'] . "_course AS c
		WHERE cu.idCourse = c.idCourse
			AND cu.`status` = '" . _CUS_END . "' ";

    }

}
