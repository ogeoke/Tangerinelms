<?php

namespace FormaLms\db\queries\mssql;

class ModuleStatisticsQuery
{
    public static function dayCase(): array
    {
        return [
            'select' => ' DATEPART(HOUR, timeof) AS from_time ',
            'group_by' => ' from_time ',
        ];
    }
    public static function weekCase(): array
    {
        return [
            'select' => ' DATEPART(WEEKDAY, timeof) AS from_time ',
            'group_by' => ' from_time ',
        ];
    }
}