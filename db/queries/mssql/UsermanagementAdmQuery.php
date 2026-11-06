<?php

namespace Tangerine365\db\queries\mssql;

class UsermanagementAdmQuery
{
    public static function getCustomFieldValues($params = []){
        extract($params, EXTR_SKIP);

        return "(SELECT u.idst, su.value, 'language' AS type " .
        ' FROM %adm_user as u JOIN %adm_setting_user AS su ' .
        " ON (u.idst = su.id_user AND su.path_name = 'ui.language') " .
        ' WHERE u.idst IN (' . implode(',', $users) . ') ) ' .
        ' UNION ' .
        " (SELECT u.idst, CONVERT(NVARCHAR,gm.idst) AS value, 'level' AS type " .
        ' FROM %adm_user AS u JOIN %adm_group_members AS gm ' .
        ' ON (u.idst = gm.idstMember AND gm.idst IN (' . implode(',', array_values($levels_idst)) . '))' .
        ' WHERE u.idst IN (' . implode(',', $users) . ') )';
    }

}
