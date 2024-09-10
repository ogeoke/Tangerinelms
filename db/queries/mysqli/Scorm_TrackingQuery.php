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

    public static function setParamXML($params = []):string
    {
        extract($params, EXTR_SKIP);
        $isFirst = true;
        $query = "UPDATE $table SET ";
        foreach ($arrFields as $fname => $fvalue) {
            if ($fname == 'score_raw') {
                $fvalue = str_replace(',', '.', $fvalue);
            }
            if ($isFirst) {
                $query .= "`$fname` = '" . sanitizeData($fvalue) . "' ";
                $isFirst = false;
            } else {
                $query .= ", `$fname` = '" . sanitizeData($fvalue) . "' ";
            }
        }
        $query .= "WHERE idscorm_tracking = $idtrack";

        return $query;
    }
}