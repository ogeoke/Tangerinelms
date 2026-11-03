<?php

namespace Tangerine365\db\queries\mysqli;

class SubscriptionAlmsQuery
{
    public static function approveusers($params = [])
    {
        extract($params, EXTR_SKIP);

        return "UPDATE " . $GLOBALS['prefix_lms'] . "_courseuser SET waiting = 0, `status` = '" . _CUS_SUBSCRIBED . "', date_inscr = '" . date('Y-m-d H:i:s') . "' WHERE idCourse = '" . $id_course . "' AND idUser = '" . $id_user . "' AND edition_id='" . $edition_id . "'";

    }

}
