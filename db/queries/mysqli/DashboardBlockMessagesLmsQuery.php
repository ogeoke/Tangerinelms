<?php

namespace Tangerine365\db\queries\mysqli;

class DashboardBlockMessagesLmsQuery
{
  public static function getMessagesForBlock($params = [])
  {
    extract($params, EXTR_SKIP);

    $query = "SELECT m.idMessage, CONCAT(u.firstname, ' ', u.lastname) AS sender, m.posted, m.attach, m.title, m.textof, m.priority, mu.`read`, c.`name` AS course, c.`code` AS course_code
            FROM %adm_message AS m
            JOIN %adm_message_user AS mu ON m.idMessage = mu.idMessage
            INNER JOIN %adm_user u ON u.idst = m.sender
            LEFT JOIN %lms_course c ON c.idCourse = m.idCourse
            WHERE m.sender <> $id_user AND mu.idUser = $id_user
            ORDER BY m.priority DESC, m.posted DESC";
    if ($limit > 0) {
      $query .= " LIMIT $limit";
    }

    return $query;
  }
}
