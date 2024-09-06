<?php

namespace FormaLms\db\queries\mysqli;

use FormaLms\lib\FormaUser;

class DashboardBlockCourseAttendanceGraphLmsQuery
{
  public static function getCourseInfo($params = [])
  {
    extract($params, EXTR_SKIP);

    return "SELECT COALESCE(cu.`status`,0) AS `status`, count(cu.idUser) as cnt"
            . " FROM " . $subscribeManager . " cu"
            . " WHERE cu.iduser = " . FormaUser::getCurrentUser()->getId()
            . " GROUP BY `status`";
  }
}
