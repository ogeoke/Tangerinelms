<?php

namespace Tangerine365\db\queries\mysqli;

class Track_ObjectQuery
{
    public static function isPrerequisitesSatisfied($params = [])
    {
        extract($params, EXTR_SKIP);

        $query = 'SELECT idReference, `status` '
                    . ' FROM ' . $table . ''
                    . ' WHERE ((idReference IN ( ' . rtrim(implode(',', $idList), ',') . ' ))'
                    . "   AND (idUser = '" . (int) $idUser . "'))";

        $query .= "   AND ((`status` = 'completed') OR (`status` = 'passed'))";

        return $query;

    }

}
