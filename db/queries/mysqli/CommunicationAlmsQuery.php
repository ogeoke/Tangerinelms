<?php

namespace FormaLms\db\queries\mysqli;

class CommunicationAlmsQuery
{
    public static function findAllUnread($params = [])
    {
        extract($params, EXTR_SKIP);

        $qtxt = "SELECT c.id_comm, COALESCE(cl.title, c.title) AS title, COALESCE(cs.name, '--') AS courseName, "
              . "COALESCE(cl.description, c.description) AS description, publish_date, type_of, id_resource, "
              . "access_entity, COALESCE(ccl.translation, '') AS categoryTitle "
              . "FROM " . $GLOBALS['prefix_fw'] . "_communication AS c "
              . "JOIN (SELECT id_comm, idst, COUNT(id_comm) AS access_entity FROM " . $GLOBALS['prefix_fw'] . "_communication_access GROUP BY id_comm, idst) AS ca ON c.id_comm = ca.id_comm "
              . "LEFT JOIN " . $GLOBALS['prefix_fw'] . "_communication_category AS cc ON c.id_category = cc.id_category "
              . "LEFT JOIN " . $GLOBALS['prefix_fw'] . "_communication_category_lang AS ccl ON cc.id_category = ccl.id_category AND ccl.lang_code = '" . $GLOBALS['db']->escape_string($lang_code) . "' "
              . "LEFT JOIN " . $GLOBALS['prefix_fw'] . "_communication_lang AS cl ON c.id_comm = cl.id_comm AND cl.lang_code = '" . $GLOBALS['db']->escape_string($lang_code) . "' "
              . "LEFT JOIN " . $GLOBALS['prefix_fw'] . "_course AS cs ON c.id_course = cs.idCourse "
              . "LEFT JOIN " . $GLOBALS['prefix_fw'] . "_communication_track AS ct ON c.id_comm = ct.idReference AND ct.idUser = " . (int) $reader . " "
              . "WHERE " . ($onlyToReadCondition ? "1" : "(ct.status = 'failed' OR ct.status = 'in-progress' OR ct.status = 'attempted' OR idReference IS NULL)");

        $qtxt .= (!empty($filter["text"]) ? " AND (title LIKE '%" . $GLOBALS['db']->escape_string($filter["text"]) . "%' OR description LIKE '%" . $GLOBALS['db']->escape_string($filter["text"]) . "%')" : "");
        $qtxt .= (!empty($filter["viewer"]) ? " AND ca.idst IN (" . implode(",", array_map([$GLOBALS['db'], 'escape_string'], $filter["viewer"])) . ")" : "");
        $qtxt .= (!empty($filter["categories"]) ? " AND c.id_category IN (" . implode(",", array_map([$GLOBALS['db'], 'escape_string'], $filter["categories"])) . ")" : "");

        $qtxt .= " ORDER BY " . (isset($sortable[$sort]) ? $sortable[$sort] . " " . ($dir == "asc" ? "ASC" : "DESC") : "");
        $qtxt .= ($results != 0 ? " LIMIT " . (int) $start_index . ", " . (int) $results : "");

        return $qtxt;
    }

    public static function findAllReaded($params = [])
    {
        extract($params, EXTR_SKIP);

        $qtxt = "SELECT c.id_comm, COALESCE(cl.title, c.title) AS title, COALESCE(cs.name, '--') AS courseName, "
              . "COALESCE(cl.description, c.description) AS description, publish_date, type_of, id_resource, "
              . "COUNT(ca.id_comm) AS access_entity, COALESCE(ccl.translation, '') AS categoryTitle "
              . "FROM " . $GLOBALS['prefix_fw'] . "_communication AS c "
              . "JOIN " . $GLOBALS['prefix_fw'] . "_communication_access AS ca ON c.id_comm = ca.id_comm "
              . "LEFT JOIN " . $GLOBALS['prefix_fw'] . "_communication_category AS cc ON c.id_category = cc.id_category "
              . "LEFT JOIN " . $GLOBALS['prefix_fw'] . "_communication_category_lang AS ccl ON cc.id_category = ccl.id_category AND ccl.lang_code = '" . $GLOBALS['db']->escape_string($lang_code) . "' "
              . "LEFT JOIN " . $GLOBALS['prefix_fw'] . "_communication_lang AS cl ON c.id_comm = cl.id_comm AND cl.lang_code = '" . $GLOBALS['db']->escape_string($lang_code) . "' "
              . "LEFT JOIN " . $GLOBALS['prefix_fw'] . "_course AS cs ON c.id_course = cs.idCourse "
              . "LEFT JOIN " . $GLOBALS['prefix_fw'] . "_communication_track AS ct ON c.id_comm = ct.idReference AND ct.idUser = " . (int) $reader . " "
              . "WHERE (ct.status = 'passed' OR ct.status = 'completed') "
              . (!empty($filter["text"]) ? " AND (title LIKE '%" . $GLOBALS['db']->escape_string($filter["text"]) . "%' OR description LIKE '%" . $GLOBALS['db']->escape_string($filter["text"]) . "%')" : "")
              . (!empty($filter["viewer"]) ? " AND ca.idst IN (" . implode(",", array_map([$GLOBALS['db'], 'escape_string'], $filter["viewer"])) . ")" : "")
              . " GROUP BY c.id_comm "
              . (isset($sortable[$sort]) ? " ORDER BY " . $sortable[$sort] . " " . ($dir == "asc" ? "ASC" : "DESC") : "")
              . ($results != 0 ? " LIMIT " . (int) $start_index . ", " . (int) $results : "");

        return $qtxt;
    }

    public static function markAsRead($params = [])
    {
        extract($params, EXTR_SKIP);

        return "INSERT INTO " . $GLOBALS['prefix_fw'] . "_communication_track (idReference, idUser, idTrack, objectType, firstAttempt, dateAttempt, status) VALUES (" . (int) $id_comm . ", " . (int) $id_user . ", 0, 'none', '" . date("Y-m-d H:i:s") . "', '" . date("Y-m-d H:i:s") . "', 'completed')";
    }
}
