<?php

namespace Tangerine365\db\queries\mssql;

class CommunicationAlmsQuery
{
    public static function findAllUnread($params = [])
    {
        extract($params, EXTR_SKIP);

        $qtxt = "SELECT c.id_comm, coalesce(cl.title, c.title) as title, coalesce(cs.name,'--') as courseName, coalesce(cl.description, c.description) as description, publish_date, type_of, id_resource, access_entity, coalesce(ccl.translation,'') as categoryTitle FROM %lms_communication AS c JOIN (SELECT id_comm, idst, COUNT(id_comm) as access_entity FROM %lms_communication_access GROUP BY id_comm,idst) AS ca ON c.id_comm = ca.id_comm LEFT JOIN %lms_communication_category AS cc ON c.id_category = cc.id_category LEFT JOIN %lms_communication_category_lang AS ccl ON cc.id_category = ccl.id_category AND ccl.lang_code = '" . $lang_code . "' LEFT JOIN %lms_communication_lang AS cl ON c.id_comm = cl.id_comm AND cl.lang_code = '" . $lang_code . "' LEFT JOIN %lms_course AS cs ON c.id_course = cs.idCourse LEFT JOIN %lms_communication_track AS ct ON c.id_comm = ct.idReference AND ct.idUser = " . (int) $reader . " WHERE " . ($onlyToReadCondition ? "1" : "(ct.[status] = 'failed' OR ct.[status] = 'in-progress' OR ct.[status] = 'attempted' OR idReference IS NULL)") ;

        $qtxt .= (!empty($filter["text"]) ? " AND (title LIKE '%" . $filter["text"] . "%' OR description LIKE '%" . $filter["text"] . "%')" : "");
        $qtxt .= (!empty($filter["viewer"]) ? " AND ca.idst IN (" . implode(",", $filter["viewer"]) . ")" : "");
        $qtxt .= (!empty($filter["categories"]) ? " AND c.id_category IN (" . implode(",", $filter["categories"]) . ")" : "");

        $qtxt .= " ORDER BY " . (isset($sortable[$sort]) ? $sort . " " . ($dir == "asc" ? "ASC" : "DESC") : "");
        $qtxt .= ($results != 0 ? " LIMIT " . (int) $start_index . ", " . (int) $results : "");
        
        return $qtxt;
    }

    public static function findAllReaded($params = [])
    {
        extract($params, EXTR_SKIP);

        $qtxt = "SELECT c.id_comm, coalesce(cl.title, c.title) as title, coalesce(cs.name,'--') as courseName, coalesce(cl.description, c.description) as description, publish_date, type_of, id_resource, COUNT(ca.id_comm) as access_entity, coalesce(ccl.translation,'') as categoryTitle  "
        . " FROM  %lms_communication AS c "
        . "	JOIN %lms_communication_access AS ca ON (c.id_comm = ca.id_comm) "
        . " LEFT JOIN %lms_communication_category AS cc ON (c.id_category = cc.id_category)"
        . " LEFT JOIN %lms_communication_category_lang AS ccl ON (cc.id_category = ccl.id_category) AND ccl.lang_code = '" . $lang_code . "'"
        . " LEFT JOIN %lms_communication_lang AS cl ON (c.id_comm = cl.id_comm) AND cl.lang_code = '" . $lang_code . "'"
        . " LEFT JOIN %lms_course AS cs ON (c.id_course = cs.idCourse)"
        . "	LEFT JOIN %lms_communication_track AS ct ON (c.id_comm = ct.idReference AND ct.idUser = " . (int) $reader . "  )"
        . " WHERE (  ct.[status] = 'passed' OR  ct.[status] = 'completed' ) "
        . (!empty($filter["text"]) ? " AND ( title LIKE '%" . $filter["text"] . "%' OR description LIKE '%" . $filter["text"] . "%' ) " : "")
        . (!empty($filter["viewer"]) ? " AND ca.idst IN ( " . implode(",", $filter["viewer"]) . " ) " : "")
        . " GROUP BY c.id_comm"
        . (isset($sortable[$sort]) ? " ORDER BY " . $sort . " " . ($dir == "asc" ? "ASC" : "DESC") : "")
        . ($results != 0 ? " LIMIT " . (int) $start_index . ", " . (int) $results : "");

        return $qtxt;
    }


    public static function markAsRead($params = [])
    {
        extract($params, EXTR_SKIP);

        return "INSERT INTO %lms_communication_track ( idReference, idUser, idTrack, objectType, firstAttempt, dateAttempt, [status] ) VALUES (" . (int) $id_comm . ", ". (int) $id_user . ",0, 'none', '" . date("Y-m-d H:i:s") . "', '" . date("Y-m-d H:i:s") . "', 'completed')";
    }
}
