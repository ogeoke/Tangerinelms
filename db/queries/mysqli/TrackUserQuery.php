<?php

namespace FormaLms\db\queries\mysqli;

class TrackUserQuery
{
    public static function setActionTrack($params = [])
    {
        extract($params, EXTR_SKIP);

        $query_track = "
        INSERT INTO %lms_trackingeneral
        ( idUser, idEnter, idCourse, `function`, type, timeof, session_id, ip ) VALUES (
            '" . $id_user . "',
            '" . $id_enter_course . "',
            '" . $id_course . "',
            '" . $mod_name . "',
            '" . $mode . "',
            '" . $now . "',
            '',
            '" . $_SERVER['REMOTE_ADDR'] . "' )";

        return $query_track;

    }

}
