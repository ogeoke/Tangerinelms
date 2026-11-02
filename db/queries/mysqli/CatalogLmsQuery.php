<?php

namespace Tangerine365\db\queries\mysqli;

class CatalogLmsQuery
{
  public static function getMajorCategory($params = [])
  {
    extract($params, EXTR_SKIP);

    return "SELECT idCategory, path, iLeft, iRight, `status` FROM %lms_category WHERE lev = 1" . getTenantQuery('%lms_category') . " ORDER BY path";

  }

  public static function getMinorCategoryTree($params = [])
  {
    extract($params, EXTR_SKIP);

    return "SELECT idCategory, path, idParent, lev, iLeft, iRight, `status`  FROM %lms_category WHERE iLeft > " . (int)$ileft . " AND iRight < " . $iright . " AND lev=" . $lev . getTenantQuery('%lms_category');

  }

  public static function getHiddenCategoryIds($params = [])
  {
    extract($params, EXTR_SKIP);

    return "SELECT idCategory FROM %lms_category WHERE (`status` = '0' OR `status` IS NULL)" . getTenantQuery('%lms_category') . "";

  }


}
