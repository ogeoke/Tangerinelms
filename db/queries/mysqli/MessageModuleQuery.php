<?php
namespace FormaLms\db\queries\mysqli;

use \FormaLms\lib\FormaUser;
use \FormaLms\lib\Get;
use \FormaLms\lib\Forma;

class MessageModuleQuery
{

    public static function inbox($params = [])
    {
        extract($params, EXTR_SKIP);

        $acl_man = Forma::getAclManager();
        $currentUser = FormaUser::getCurrentUser()->getIdSt();

        $query = "
            SELECT m.idMessage, m.idCourse, m.sender, m.posted, m.attach, m.title, m.priority, muser.`read`
            FROM %adm_message AS m
            JOIN %adm_message_user AS muser
                ON m.idMessage = muser.idMessage
            WHERE m.sender <> '" . $currentUser . "'
            AND muser.idUser = '" . $currentUser . "'
            AND (muser.deleted = '" . _MESSAGE_VALID . "' OR muser.deleted IS NULL)";

        if (!empty($_filter) && $_filter != 0) {
            $res = $acl_man->getGroupsIdstFromBasePath('/lms/course/' . $_filter . '/subscribed/');
            $res = $acl_man->getAllUsersFromIdst($res);
            $query .= ' AND muser.idMessage IN (SELECT idMessage FROM %adm_message_user AS muser WHERE muser.idUser IN (' . implode(',', $res) . ') AND muser.idUser <> ' . (int)$currentUser . ')';
        } elseif (isset($idCourse) && empty($_filter)) {
            $_filter = $idCourse;
            $res = $acl_man->getGroupsIdstFromBasePath('/lms/course/' . $_filter . '/subscribed/');
            $res = $acl_man->getAllUsersFromIdst($res);
            $query .= ' AND muser.idMessage IN (SELECT idMessage FROM %adm_message_user AS muser WHERE muser.idUser IN (' . implode(',', $res) . ') AND muser.idUser <> ' . (int)$currentUser . ')';
        }

        $query .= ' ORDER BY ';
        if (isset($ord) && !empty($ord)) {
            switch ($ord) {
                case 'pry': $query .= 'm.priority DESC,'; break;
                case 'sen': $query .= 'm.sender,'; break;
                case 'tit': $query .= 'm.title,'; break;
                case 'ath': $query .= 'm.attach DESC,'; break;
                case 'rid': $query .= 'muser.`read`,'; break;
            }
        }

        $query .= "m.posted DESC LIMIT " . (isset($ini) ? $ini : 0) . ", " . Get::sett('visuItem', 25);

        return $query;
    }

    public static function writemessage($params = []){
        extract($params, EXTR_SKIP);

        return "INSERT INTO %adm_message_user (idMessage, idUser, idCourse, `read`) VALUES ('" . $id_message . "','" . $id_recipient . "','" . (int)$msg_course_filter . "','" . ($id_recipient == $logged_user ? _MESSAGE_MY : _MESSAGE_UNREADED) . "') ";
    }

    public static function readmessage($params = []){
        extract($params, EXTR_SKIP);

        $currentUser = FormaUser::getCurrentUser()->getIdSt();

        return "UPDATE %adm_message_user SET `read` = '" . _MESSAGE_READED . "' WHERE idMessage = '" . $id_message . "' AND idUser = '" . $currentUser . "' AND `read` = '" . _MESSAGE_UNREADED . "' ";
    }

    public static function quickSendMessage($params = []){
        extract($params, EXTR_SKIP);

        return "INSERT INTO %adm_message_user (idMessage, idUser, idCourse, `read`) VALUES ('" . $id_message . "','" . $id_recipient . "','0','" . ($id_recipient == $logged_user ? _MESSAGE_MY : _MESSAGE_UNREADED) . "'
			) ";
    }

    public static function getCountUnreaded($params = []){
        extract($params, EXTR_SKIP);

        return "SELECT `user`.idCourse, COUNT(*) FROM %adm_message_user AS `user` WHERE `user`.idUser = '" . $id_user . "' AND `user`.`read` = '" . _MESSAGE_UNREADED . "' AND (`user`.deleted = '" . _MESSAGE_VALID . "' OR `user`.deleted IS NULL) GROUP BY `user`.idCourse ";
    }

}
