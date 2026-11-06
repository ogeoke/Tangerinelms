<?php

namespace Tangerine365\db\queries\mysqli;

class CoursestatsLmsQuery
{
    public function getUserScormHistoryTrackInfo($params = []): string
    {
        extract($params, EXTR_SKIP);
        return "SELECT t1.date_action, t1.score_raw, t1.score_max, SEC_TO_TIME( TIME_TO_SEC( t1.session_time ) ) as session_total_time, t1.lesson_status, t1.session_time FROM %lms_organization AS t3 JOIN %lms_scorm_tracking AS t2 ON ( t3.objectType = 'scormorg' AND t3.idOrg = t2.idReference ) JOIN  " . $tables['scorm_tracking_history'] . ' as t1 ON (t1.idscorm_tracking=t2.idscorm_tracking) WHERE t3.idOrg =' . $id_lo . ' AND t2.idUser=' . $id_user .
            ' ORDER BY t1.date_action ASC ';
    }
}