<?php

namespace Tangerine365\db\queries\mssql;

class MyFilesPolicyQuery
{
  public static function getFileCount($params = [])
  {
    extract($params, EXTR_SKIP);

    $query = "SELECT [area], COUNT(*) FROM " . $table . " WHERE [owner] = '" . $user_id . "' AND " . $policy_field . " IN (" . implode(',', $arr_policy) . ") ";
            if (!empty($extra_filter)) {
                $query .= $extra_filter;
            }
            $query .= " GROUP BY [area] ";

    return $query;
  }
}
