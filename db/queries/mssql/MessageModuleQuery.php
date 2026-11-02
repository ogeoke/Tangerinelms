<?php
namespace Tangerine365\db\queries\mssql;

use \Tangerine365\lib\Tangerine365User;
use \Tangerine365\lib\Get;
use \Tangerine365\lib\Tangerine365;

class MessageModuleQuery
{

    public static function inbox($params = [])
    {
        extract($params, EXTR_SKIP);

        $acl_man = Tangerine365::getAclManager();
        $currentUser = isset($id_user) ? (int)$id_user : Tangerine365User::getCurrentUser()->getIdSt();

        $query = "
            SELECT m.idMessage, m.idCourse, m.sender, m.posted, m.attach, m.title, m.priority,
                muser.[read] AS is_read, m.textof,
                sender.firstname AS sender_firstname, sender.lastname AS sender_lastname
            FROM %adm_message AS m
            JOIN %adm_message_user AS muser
                ON m.idMessage = muser.idMessage
            LEFT JOIN %adm_user AS sender
                ON m.sender = sender.idst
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
                case 'rid': $query .= 'muser.[read],'; break;
            }
        }

        $offset = isset($ini) ? max(0, (int)$ini) : 0;
        $rowLimit = isset($limit) ? max(1, (int)$limit) : (int)Get::sett('visuItem', 25);
        $query .= "m.posted DESC OFFSET $offset ROWS FETCH NEXT $rowLimit ROWS ONLY";

        return $query;
    }

    public static function writemessage($params = []){
        extract($params, EXTR_SKIP);

        return "INSERT INTO %adm_message_user (idMessage, idUser, idCourse, [read]) VALUES ('" . $id_message . "','" . $id_recipient . "','" . $msg_course_filter . "','" . ($id_recipient == $logged_user ? _MESSAGE_MY : _MESSAGE_UNREADED) . "') ";
    }

    public static function readmessage($params = []){
        extract($params, EXTR_SKIP);

        $currentUser = Tangerine365User::getCurrentUser()->getIdSt();

        return "UPDATE %adm_message_user SET [read] = '" . _MESSAGE_READED . "' WHERE idMessage = '" . $id_message . "' AND idUser = '" . $urrentUser . "' AND [read] = '" . _MESSAGE_UNREADED . "' ";
    }

    public static function quickSendMessage($params = []){
        extract($params, EXTR_SKIP);

        return "INSERT INTO %adm_message_user (idMessage, idUser, idCourse, [read]) VALUES ('" . $id_message . "','" . $id_recipient . "','0','" . ($id_recipient == $logged_user ? _MESSAGE_MY : _MESSAGE_UNREADED) . "'
			) ";
    }

    public static function getCountUnreaded($params = []){
        extract($params, EXTR_SKIP);

        return "SELECT [user].idCourse, COUNT(*) FROM %adm_message_user AS [user] WHERE [user].idUser = '" . $id_user . "' AND [user].[read] = '" . _MESSAGE_UNREADED . "' AND ([user].deleted = '" . _MESSAGE_VALID . "' OR [user].deleted IS NULL) GROUP BY [user].idCourse ";
    }

}
