<?php

namespace Tangerine365\db\queries\mysqli;

class TrackUserQuery
{
    public static function setActionTrack($params = []): string
    {
        extract($params, EXTR_SKIP);
        return "
			INSERT INTO %lms_trackingeneral
			( idUser, idEnter, idCourse, `function`, `type`, timeof, session_id, ip ) VALUES (
				'" . $id_user . "',
				'" . $id_enter_course . "',
				'" . $id_course . "',
				'" . $mod_name . "',
				'" . $mode . "',
				'" . $now . "',
				'',
				'" . $ip . "' )";
    }
}