<?php

namespace Tangerine365\db\queries\mysqli;

class DashboardAdmQuery
{
    public static function getDashBoardCertList($params = [])
    {
        extract($params, EXTR_SKIP);

        $query = 'SELECT cc.id_certificate, ce.name, available_for_status, cu.`status` '
            . ' FROM %lms_certificate AS ce '
            . ' JOIN %lms_certificate_course AS cc '
            . '        ON ce.id_certificate = cc.id_certificate '
            . ' JOIN %lms_courseuser AS cu '
            . '        ON cu.idCourse = cc.id_course'
            . ' WHERE cu.idCourse = ' . (int) $id_course . ' '
            . '    AND idUser = ' . (int) $id_user . ' ';

        return $query;

    }

}
