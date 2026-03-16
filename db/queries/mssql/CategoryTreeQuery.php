<?php

namespace FormaLms\db\queries\mssql;

class CategoryTreeQuery
{
    public static function getJoinedChildrensById($params = [])
    {
        extract($params, EXTR_SKIP);

        return "SELECT " . $distinct . $fieldlist . ", COUNT(t2.idCourse), " .$table . ".[status] FROM " . $table . " LEFT JOIN %lms_course as t2 ON " . $table . ".idCategory = t2.idCategory WHERE ((" . $fields['idParent'] . " = '" . (int) $idFolder . "')" . $table_filter . $tenantClause . ") GROUP BY " . $table . ".idCategory, " . implode(",",$fieldlistArr) . ", ". $table . ".[status] ORDER BY " . $orderby . "," . implode(",",$fieldlistArr2);

    }

}
