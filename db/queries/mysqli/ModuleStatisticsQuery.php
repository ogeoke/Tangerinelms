<?php

namespace Tangerine365\db\queries\mysqli;

class ModuleStatisticsQuery
{
    public static function dayCase(): array
    {
        return [
            'select' => ' HOUR(timeof) AS from_time ',
            'group_by' => ' timeof ',
        ];
    }
    public static function weekCase(): array
    {
        return [
            'select' => ' DAYOFWEEK(timeof) AS from_time ',
            'group_by' => ' timeof ',
        ];
    }
}