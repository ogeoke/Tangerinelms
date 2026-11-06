<?php

namespace Tangerine365\db\queries\mysqli;

class DateQuery
{
  public static function getCourseDate($params = [])
  {
    extract($params, EXTR_SKIP);
    return  "SELECT dt.*, subquery.date_begin, subquery.date_end, subquery.num_day, sub_user.user_subscribed, users.user_ids
        FROM %lms_course_date AS dt
        LEFT OUTER JOIN (SELECT id_date, MIN(date_begin) AS date_begin, MAX(date_end) AS date_end, COUNT(id_day) AS num_day FROM %lms_course_date_day GROUP BY id_date) AS subquery ON subquery.id_date = dt.id_date
        LEFT OUTER JOIN (SELECT id_date, COUNT(DISTINCT id_user) AS user_subscribed FROM %lms_course_date_user GROUP BY id_date) AS sub_user ON sub_user.id_date = dt.id_date
        LEFT OUTER JOIN (SELECT id_date, GROUP_CONCAT(id_user,  ',') AS user_ids FROM %lms_course_date_user GROUP BY id_date) AS users ON users.id_date = dt.id_date
        WHERE dt.id_course IN (" . implode(',', $id_course) . ")
        ORDER BY subquery.date_begin " . ($num_element > 0 ? ' LIMIT ' . $ini . ',' . $num_element : '');
  }
}
