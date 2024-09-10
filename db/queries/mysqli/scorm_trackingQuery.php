<?php

namespace FormaLms\db\queries\mysqli;

class Scorm_TrackingQuery
{
    public static function setXmlDoc(&$params = []):string
    {
        extract($params, EXTR_SKIP);
        return "UPDATE $table SET "
            . "xmldata = '" . addslashes($xmldoc->saveXML()) . "' "
            . "WHERE idscorm_tracking = $idtrack";
    }

    public static function setParam(&$params = []):string
    {
        extract($params, EXTR_SKIP);
        return "UPDATE $table SET "
            . "$fieldMap = " . (in_array($fieldMap, $varBinaryFieldArr)
                ? "CONVERT('" . sql_real_escape_string($paramval) . "', BINARY)"
                : "'" . sql_real_escape_string($paramval) . "' ")
            . " WHERE idscorm_tracking = $idtrack";
    }
}