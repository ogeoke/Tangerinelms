<?php

namespace Tangerine365\db\queries\mysqli;

use Tangerine365\lib\Tangerine365User;

class DashboardBlockCourseAttendanceGraphLmsQuery
{
  public static function getCourseInfo($params = [])
  {
    extract($params, EXTR_SKIP);

    return "SELECT COALESCE(cu.`status`,0) AS `status`, count(cu.idUser) as cnt"
            . " FROM " . $subscribeManager . " cu"
            . " WHERE cu.iduser = " . Tangerine365User::getCurrentUser()->getId()
            . " GROUP BY `status`";
  }
}
