<?php

namespace FormaLms\db\queries\mysqli;

class scorm_trackingQuery
{
    public static function setXmlDoc($params = [])
    {
        extract($params, EXTR_SKIP);

        $query = "UPDATE $tracktable SET "
         . "xmldata =CONVERT(varbinary(max), '" . (!empty($xmldoc->saveXML()) ? addslashes($xmldoc->saveXML()) : $xmldoc->saveXML()) . "') "
         . "WHERE idscorm_tracking = $idtrack";

        return $query;

    }

}
