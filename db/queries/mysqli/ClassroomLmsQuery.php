<?php

namespace FormaLms\db\queries\mysqli;

class ClassroomLmsQuery
{
  public static function getUserEditionsInfo($params = [])
  {
    extract($params, EXTR_SKIP);
    return "
      WITH DistinctLocations AS (
        SELECT DISTINCT l.location, dd.id_date
        FROM %lms_course_date_day AS dd
        LEFT JOIN %lms_classroom AS c ON dd.classroom = c.idClassroom
        LEFT JOIN %lms_class_location AS l ON l.location_id = c.location_id
        WHERE dd.id_date IN (" . implode(',', $id_date_arr) . ") AND dd.deleted = 0
      )
      SELECT dd.id_date, MIN(dd.date_begin) AS date_begin, MAX(dd.date_end) AS date_end, dd.pause_begin, dd.pause_end, c.idClassroom, c.`name` AS class_name, GROUP_CONCAT(DistinctLocations.location SEPARATOR ', ') AS location, d.id_course
      FROM %lms_course_date_day AS dd
      JOIN %lms_course_date AS d ON d.id_date = dd.id_date
      LEFT JOIN %lms_classroom AS c ON dd.classroom = c.idClassroom
      LEFT JOIN DistinctLocations ON DistinctLocations.id_date = dd.id_date
      WHERE dd.id_date IN (" . implode(',', $id_date_arr) . ") AND dd.deleted = 0
      GROUP BY dd.id_date, dd.pause_begin, dd.pause_end, c.idClassroom, c.`name`, d.id_course
    ";
  }
}
