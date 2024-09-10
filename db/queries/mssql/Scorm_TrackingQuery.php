<?php

namespace FormaLms\db\queries\mssql;

class Scorm_TrackingQuery
{
    public static function setXmlDoc(&$params = [])
    {
        extract($params, EXTR_SKIP);
        return "UPDATE $table SET "
            . "xmldata =CONVERT(varbinary(max), '" . (!empty($xmldoc->saveXML()) ? sql_real_escape_string($xmldoc->saveXML()) : $xmldoc->saveXML()) . "') "
            . "WHERE idscorm_tracking = $idtrack";
    }
    public static function setParam(&$params = []):string
    {
        extract($params, EXTR_SKIP);
        return "UPDATE $table SET "
            . "$fieldMap = " . (in_array($fieldMap,$varBinaryFieldArr) ? "CONVERT(varbinary(MAX),'". sql_real_escape_string($paramval)."')": "'".sql_real_escape_string($paramval). "' ")
            . " WHERE idscorm_tracking = $idtrack";
    }
}