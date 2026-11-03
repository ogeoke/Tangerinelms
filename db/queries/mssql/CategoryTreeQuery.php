<?php

namespace Tangerine365\db\queries\mssql;

class CategoryTreeQuery
{
    public static function getJoinedChildrensById($params = [])
    {
        extract($params, EXTR_SKIP);

        $courseFilter = "";
        $tenant_join_clause = "";
        if (isset($tenantId) && $tenantId !== 'all' && $tenantId !== 'default') {
            $tId = (int)$tenantId;
            // Filter categories that have courses for this tenant in their subtree
            // Or are owned by this tenant
            $courseFilter = " AND (
                EXISTS (
                    SELECT 1 FROM %lms_course c 
                    JOIN %lms_category cat ON c.idCategory = cat.idCategory 
                    WHERE cat.iLeft >= " . $table . ".iLeft 
                    AND cat.iRight <= " . $table . ".iRight 
                    AND c.tenant_id = " . $tId . "
                )
                OR " . $table . ".tenant_id = " . $tId . "
            )";

            // Allow the tenant clause to include global categories if they contain tenant courses
            $tenantClause = " AND (" . $table . ".tenant_id = " . $tId . " OR " . $table . ".tenant_id IS NULL OR " . $table . ".tenant_id = 0)";

            // Ensure course counts only include this tenant's courses
            $tenant_join_clause = " AND t2.tenant_id = " . $tId;
        }

        return "SELECT " . $distinct . $fieldlist . ", COUNT(t2.idCourse), " .$table . ".[status] FROM " . $table . " LEFT JOIN %lms_course as t2 ON " . $table . ".idCategory = t2.idCategory " . $tenant_join_clause . " WHERE ((" . $fields['idParent'] . " = '" . (int) $idFolder . "')" . $table_filter . $tenantClause . $courseFilter . ") GROUP BY " . $table . ".idCategory, " . implode(",",$fieldlistArr) . ", ". $table . ".[status] ORDER BY " . $orderby . "," . implode(",",$fieldlistArr2);

    }

}
