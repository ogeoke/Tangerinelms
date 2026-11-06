<?php

namespace Tangerine365\db\queries\mysqli;

class MycertificateLmsQuery
{
    public static function getMyMetaCertificates($params = []): string
    {
        extract($params, EXTR_SKIP);
        return "SELECT CASE WHEN cu.idUser IS NOT NULL THEN 1 ELSE 0 END AS completed,
                c.id_certificate,
                aca.idAssociation,
                c.code,
                c.name,
                CASE WHEN aca.on_date IS NOT NULL THEN DATE_FORMAT(aca.on_date, '%Y/%m/%d') ELSE '' END as 'on_date',
                aca.cert_file,
                cc.name as 'course_name',
                '' as 'path_name'
            FROM %lms_certificate AS c
            INNER JOIN %lms_aggregated_cert_assign aca ON c.id_certificate = aca.idCertificate
            INNER JOIN %lms_aggregated_cert_course acc ON aca.idAssociation = acc.idAssociation
            INNER JOIN %lms_course cc ON acc.idCourse = cc.idCourse AND acc.idUser = aca.idUser
            LEFT JOIN %lms_courseuser cu ON cu.idCourse = acc.idCourse AND cu.idUser = acc.idUser AND cu.status = 2 AND cu.date_complete IS NOT NULL
            WHERE aca.idUser = " . (int) $userId . ' ORDER BY completed, c.id_certificate ASC';
    }
}