<?php

namespace Tangerine365\db\queries\mysqli;

class DashboardsettingsAdmQuery
{
    public static function loadLayouts(): string
    {
        return "SELECT dashboard_layouts.id, `name`, caption, `status`, `default`, idst_list
                    FROM dashboard_layouts
                    LEFT JOIN dashboard_permission ON dashboard_layouts.id =dashboard_permission.id_dashboard
                    ORDER BY  `dashboard_layouts`.`default` DESC,  dashboard_layouts.created_at ASC";
    }


    public static function saveLayout($params=[]): string
    {
        extract($params, EXTR_SKIP);
        return "INSERT INTO dashboard_layouts ( `name`, caption, `status`, `default`, created_at)
            VALUES ( '" . sanitizeData($name) . "', '" . sanitizeData($caption) . "', '" . sanitizeData($status) . "', " . $default . ", CURRENT_TIMESTAMP)";
    }

    public static function defaultLayout(): string
    {
        return "UPDATE dashboard_layouts SET `default` = 0";
    }

    public static function defaultLayout2($params=[]): string
    {
        extract($params, EXTR_SKIP);
        return "UPDATE dashboard_layouts SET `default` = 1, `status` = 'publish' WHERE id = $id_layout";
    }


}