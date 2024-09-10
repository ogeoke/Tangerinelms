<?php

namespace FormaLms\db\queries\mssql;

class scorm_trackingQuery
{
    public static function setXmlDoc($params = [])
    {
        extract($params, EXTR_SKIP);

         $query = "UPDATE $tracktable SET "
         . "xmldata =CONVERT(varbinary(max), '" . (!empty($xmldoc->saveXML()) ? $db->real_escape_string($xmldoc->saveXML()) : $xmldoc->saveXML()) . "') "
         . "WHERE idscorm_tracking = $idtrack";

        return $query;

    }

}
