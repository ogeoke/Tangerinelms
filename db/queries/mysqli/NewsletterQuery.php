<?php

namespace Tangerine365\db\queries\mysqli;

class NewsletterQuery
{
    public static function init_send()
    {
        return "DELETE FROM %adm_newsletter WHERE stime < (DATE_SUB(NOW(), INTERVAL 1 DAY))";
    }

    public static function init_send1()
    {
        return "DELETE FROM %adm_newsletter_sendto WHERE stime < (DATE_SUB(NOW(), INTERVAL 1 DAY))";
    }

    public static function init_send2($params = [])
    {
        extract($params, EXTR_SKIP);

        return "INSERT INTO %adm_newsletter (sub, msg, fromemail, `language`, send_type, stime, `file`) VALUES ('" . $sub . "', '" . $msg . "', '" . $fromemail . "', '" . $lang_selected . "', '" . $send_type . "', NOW(), '" . $savefile . "')";
    }

}
