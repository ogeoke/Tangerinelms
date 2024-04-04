<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */
namespace FormaLms\db\drivers;

use FormaLms\db\DbConn;
use FormaLms\lib\Helpers\HelperTool;

defined('IN_FORMA') or exit('Direct access is forbidden.');

class Mssql extends DbConn
{
    protected $conn = null;

    public function __destruct()
    {
        if (is_resource($this->conn)) {
            $this->close();
        }
    }

    private function false_if_null($return)
    {
        return $return ?? false;
    }

    public function connect($host, $user, $pwd, $dbname = false)
    {
        if (is_resource($this->conn)) {
            return $this->conn;
        }
        try {

            if ($dbname != false) {
                if (!$this->conn = sqlsrv_connect($host, array("UID"=>$user, "PWD"=>$pwd, "Database"=>$dbname, "TrustServerCertificate"=>True))) {
                    $this->log('sqlsrv connect error : ' . print_r(sqlsrv_errors(), true));
                    //Util::fatal('Cannot connect to the database server.');
                    return false;
                }
                $GLOBALS['dbConn'] = $this;
                $this->log('sqlsrv connected to : ' . $host);
                $this->log('sqlsrv db selected');
            } else {

                    if (!$this->conn = sqlsrv_connect($host, array("UID"=>$user, "PWD"=>$pwd))) {
                        $this->log('sqlsrv connect error : ' . print_r(sqlsrv_errors(), true));
                        //Util::fatal('Cannot connect to the database server.');
                        return false;
                    }

                $GLOBALS['dbConn'] = $this;
                $this->log('sqlsrv connected to : ' . $host);
            }

        } catch (\Exception $exception) {
            var_dump($exception);exit;
            return false;
        }

        $this->set_timezone();    // set connection tz
        if ($dbname != false) {
            //return $this->select_db($dbname);
        }

        return $this;
    }

    public function select_db($dbname)
    {
        if (!$this->conn || !@sqlsrv_select_db($this->conn, $dbname)) {
            $this->log('sqlsrv select db error');
            //Util::fatal('Cannot connect to the database server.');
            return false;
        }
        $this->log('sqlsrv db selected ');

        // change charset for utf8 (or other if user config in another way)
        // connection with the server
        $charset = \FormaLms\lib\Get::cfg('db_charset', 'utf8');
        $this->query("SET NAMES '" . $charset . "'");
        $this->query("SET CHARACTER SET '" . $charset . "'");
        //TODO NO_Strict_MODE: to be confirmed
        $this->query("SET SQL_MODE = 'NO_AUTO_CREATE_USER'");

        return true;
    }

    public function set_timezone()
    {
        // set connection timezone according to php settings

        if (\FormaLms\lib\Get::cfg('set_mysql_tz', false)) {
            $dt = new \DateTime();
            $offset = $dt->format('P');        // get current timezone offeset
            $this->query("SET time_zone='" . $offset . "'");
            $this->log('sqlsrv set connection timezone offset to : ' . $offset);
        }

        return true;
    }

    public function get_null()
    {
        return 'NULL';
    }

    public function escape($escapestr)
    {
        if (!isset($escapestr) or empty($escapestr))
            return '';

        if (is_numeric($escapestr))
            return $escapestr;

        $non_displayables = array(
            '/%0[0-8bcef]/',        // URL encoded 00-08, 11, 12, 14, 15
            '/%1[0-9a-f]/',         // url encoded 16-31
            '/[\x00-\x08]/',        // 00-08
            '/\x0b/',               // 11
            '/\x0c/',               // 12
            '/[\x0e-\x1f]/',        // 14-31
            '/\27/'
        );
        foreach ($non_displayables as $regex)
            $escapestr = preg_replace( $regex, '', $escapestr);
        $reemplazar = array('"', "'", '=');
        $escapestr = str_replace($reemplazar, "*", $escapestr);
        return $escapestr;
    }

    public function query($query)
    {
        try {
            // $query ="SELECT idst, userid, firstname, lastname, pass, email, avatar, signature, level, lastenter, valid, pwd_expire_at, register_date, lastenter , force_change, facebook_id, twitter_id, linkedin_id, google_id, privacy_policy  FROM core_user WHERE userid = '/Anonymous'";
            // var_dump("original query",$query);


            $data = func_get_args();
            array_shift($data); //remove the query form the list

            if (isset($data[0]) && is_array($data[0])) {
                $data = $data[0];
            }

            $sqlQuery = $this->correctQuery($query);

            // $parsed_query = $this->parse_query($query, $data);
            $parsed_query = $this->parse_query($sqlQuery, $data);
            HelperTool::logDebugData($parsed_query, "parsed query",false,['full_trace'=>true,'dump'=>true]);

            if ($this->debug) {
                $start_at = $this->get_time();
            }

            if ($this->conn) {
                //$stmt = sqlsrv_prepare($this->conn, $parsed_query);
                //$re = sqlsrv_execute($stmt);
                $re = sqlsrv_query($this->conn, $parsed_query);

                if ($this->debug) {
                    $this->query_log($parsed_query, ($this->get_time() - $start_at));
                }
                //
                if(!$re){
                    var_dump($parsed_query);
                     var_dump(sqlsrv_errors());exit;
                }
                var_dump($re);
                // HelperTool::logDebugData($this->fetch_row($re));
                return $re;
            }
            return false;
        } catch (\Exception $exception) {
            var_dump($query);
            var_dump($exception);exit;
            return false;
        }
    }

    public function query_limit($query)
    {
        $data = func_get_args();

        $results = array_pop($data);    //number of element
        $from = array_pop($data);    //from the element
        array_shift($data);        //remove the query form the list

        if (isset($data[0]) && is_array($data[0])) {
            $data = $data[0];
        }

        $parsed_query = $this->parse_query($query, $data)
            . ' OFFSET ' . (int)$from . ' ROWS FETCH NEXT ' . (int)$results . ' ROWS ONLY';

        if ($this->debug) {
            $start_at = $this->get_time();
        }

        $re = sqlsrv_query($this->conn, $parsed_query);

        if ($this->debug) {
            $this->query_log($parsed_query, ($this->get_time() - $start_at));
        }

        return $re;
    }

    public function insert_id()
    {
        $stmt = sqlsrv_query($this->conn, "SELECT SCOPE_IDENTITY()");
        $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_NUMERIC);
        return $row[0];
    }

    public function fetch_row($result)
    {
        if (!$result) {
            return false;
        }
        //mysql and mysqli returns different value if empty result
        return $this->false_if_null(sqlsrv_fetch_array($result, SQLSRV_FETCH_NUMERIC));
    }

    public function fetch_assoc($result)
    {
        if (!$result) {
            return false;
        }
        //mysql and mysqli returns different value if empty result
        return $this->false_if_null(sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC));
    }

    public function fetch_array($result)
    {
        if (!$result) {
            return false;
        }
        //mysql and mysqli returns different value if empty result
        return $this->false_if_null(sqlsrv_fetch_array($result, SQLSRV_FETCH_BOTH));
    }

    public function fetch_obj($result, $class_name = null, $params = null)
    {
        if (!$result) {
            return false;
        }
        if ($params) {
            //mysql and mysqli returns different value if empty result
            return $this->false_if_null(sqlsrv_fetch_object($result, $class_name, $params));
        }
        if ($class_name) {
            //mysql and mysqli returns different value if empty result
            return $this->false_if_null(sqlsrv_fetch_object($result, $class_name));
        }
        //mysql and mysqli returns different value if empty result
        return $this->false_if_null(sqlsrv_fetch_object($result));
    }

    public function num_rows($result)
    {
        if (!$result) {
            return false;
        }
        $return = sqlsrv_num_rows($result);

        return $return ?: 1;
    }

    public function affected_rows()
    {
        if ($this->conn) {
            return sqlsrv_rows_affected($this->conn);
        }
        return false;
    }

    public function errno()
    {
        $errors = sqlsrv_errors();
        return isset($errors[0]['code']) ? $errors[0]['code'] : '';
    }

    public function error()
    {
        $errors = sqlsrv_errors();
        return isset($errors[0]['message']) ? $errors[0]['message'] : '';
    }

    public function free_result($result)
    {
        return sqlsrv_free_stmt($result);
    }

    public function get_client_info()
    {
        return sqlsrv_client_info($this->conn);
    }

    public function get_server_info()
    {
        if ($this->conn) {
            return sqlsrv_server_info($this->conn);
        }
        return false;

    }

    public function data_seek($result, $offset)
    {
        return sqlsrv_fetch($result, $offset);
    }

    public function field_seek($result, $fieldnr)
    {
        return false; // No equivalent in SQLSRV
    }

    public function num_fields($result)
    {
        return sqlsrv_num_fields($result);
    }

    public function fetch_field($result)
    {
        return sqlsrv_fetch_field($result);
    }

    public function escape_string($escapestring)
    {
        return $this->escape($escapestring);
    }

    public function real_escape_string($escapestring)
    {
        return $this->escape($escapestring);
    }

    public function start_transaction()
    {
        return $this->query('START TRANSACTION');
    }

    /**
     * Commit a transaction.
     */
    public function commit()
    {
        return $this->query('COMMIT');
    }

    /**
     * Rollback a transaction.
     */
    public function rollback()
    {
        return $this->query('ROLLBACK');
    }

    public function close()
    {
        if ($this->conn) {
            @sqlsrv_close($this->conn);
        }
        $this->log('sqlsrv close connection');
    }

    public function query_log($qtxt, $time_used = false)
    {
        if ($this->errno()) {
            $this->log('<b>(' . $this->errno() . ') ' . $this->error() . '</b>'
                . ' :: ' . '<span style="color:red">' . $qtxt . '</span>'
                . ($time_used ? ' in :' . $time_used . ' s' : ''));
        } else {
            $this->log($qtxt . ($time_used ? ' in :' . $time_used . ' s' : ''));
        }
    }


    private function convertLimitToTop($sqlQuery)
    {
        if (preg_match("/\blimit\b/i", $sqlQuery)) {
            preg_match("/\blimit\s+(\d+)/i", $sqlQuery, $matches);
            $limit = $matches[1] ?? 0;

            $queryWithoutLimit = preg_replace("/\blimit\s+\d+/i", "", $sqlQuery);

            $queryWithTop = preg_replace(
                "/\bselect\b/i",
                "SELECT TOP " . $limit,
                $queryWithoutLimit,
                1
            );

            return $queryWithTop;
        }

        return $sqlQuery;
    }

     // Function To Change Limit to Top
     private function getLimit($query)
     {
         preg_match_all("#LIMIT[^\w]{1,}([0-9]{1,})[\s]*([\,]{0,})[\s]*([0-9]{0,})#i",$query,$matches);
         $patterns = '#LIMIT[^\w]{1,}([0-9]{1,})[\s]*([\,]{0,})[\s]*([0-9]{0,})#i';
         $replacements = '';
         $query = preg_replace($patterns, $replacements, $query);
         if(!empty($matches[1][0]) && empty($matches[3][0]))
         {
             $query = str_ireplace("SELECT ", "SELECT TOP ".$matches[1][0]." ", $query);
         }
         else if(!empty($matches[3][0]))
         {
             $limitQuery = " OFFSET  ".$matches[1][0]." ROWS FETCH NEXT ".$matches[3][0]." ROWS ONLY";
            // if(stripos($query, "ORDER BY"))
            // {
            //     $query .= $limitQuery;
            // }
            // else
            // {
            //     $selectList = $this->selectList($query,"SELECT","FROM");
            //     $selectList = $this->sqlParser($selectList);
            //     $selectList = preg_replace('#[\s]as[\s]\w*#i', " ", $selectList);
            //     $query .= " ORDER BY ".$selectList[0].$limitQuery;
            // }
            $query .= $limitQuery;
         }

         return $query;
     }

      // Function Used to select column list from Mysql Query
      private function selectList($string, $start, $end){
        preg_match_all("#select(?s)(.*)[\W]from#iU",$string,$selectFrom);
        return $selectFrom[1][0];
    }

     // Function Used to select column list from Mysql Query
     private function sqlParser($str)
     {
         $str = str_split($str);
             $tokens = array();
             $token = "";
             $stack = array();
             foreach($str as $char) {
                 if($char == "," && empty($stack)) {
                     $tokens[] = trim($token);
                     $token = "";
                 } else {
                     $token = $token .$char;
                     if($char == '(') {
                         array_unshift($stack, $char);
                     }

                     if($char == ')') {
                         array_shift($stack);
                     }
                 }

             }

             $tokens[] = trim($token);
             return $tokens;
     }


    private function removeUnnecessaryOneAnd($sqlQuery)
    {
        $pattern = "/WHERE\s+1\s+AND\s+/i";
        $replacement = "WHERE ";
        $correctedQuery = preg_replace($pattern, $replacement, $sqlQuery);

        return $correctedQuery;
    }

    function removeUnnecessaryWhereOne($sqlQuery)
    {
        // Remove from ORDER BY
        $pattern = '/WHERE\s+1(\s+ORDER\s+BY|\s*$)/i';
        $replacement = '$1';
        $correctedQuery = preg_replace($pattern, $replacement, $sqlQuery);

         // Remove from ORDER BY
         $pattern = '/WHERE\s+1(\s+GROUP\s+BY|\s*$)/i';
         $replacement = '$1';
         $correctedQuery = preg_replace($pattern, $replacement, $correctedQuery);
        return $correctedQuery;
    }

    private function replaceUnixTimestamp($sqlQuery) {
        // Replace the occurrences of UNIX_TIMESTAMP
        $pattern = '/UNIX_TIMESTAMP\((.*?)\)/';
        $replacement = "DATEDIFF(second, '1970-01-01', $1)";
        $correctedQuery = preg_replace($pattern, $replacement, $sqlQuery);
        return $correctedQuery;
    }

    private function replaceDateFormat($sqlQuery) {
        // Regex pattern to match DATE_FORMAT function
        $pattern = '/DATE_FORMAT\((.*?),[^\)]*?%H:[^\)]*?%i[^\)]*?\)/i';
        // Replacement string with CONVERT function
        $replacement = 'CONVERT(VARCHAR(5), $1, 108)';
        // Perform the replacement using preg_replace
        $correctedQuery = preg_replace($pattern, $replacement, $sqlQuery);

        //REPLACE THE TIME FUNCTION NOW() WITH GETDATE()
        $correctedQuery = str_replace("NOW()", "GETDATE()", $correctedQuery);


        return $correctedQuery;
    }

    private function replaceLastInsertId($sqlQuery){
        return str_replace("LAST_INSERT_ID()", "SCOPE_IDENTITY()", $sqlQuery);
    }

     // Function To Change DateFormat
     private function getMSSQLDateFormat($query)
     {
             if(stripos($query, "%b %d"))
             {
                 preg_match_all("#DATE_FORMAT[\s]*\([\s]*[\w].*[,]{1}[\s]*\'%b{1}[\s]*%d{1}\'[\s]*\)#iU",$query,$dateFormat);
                 if(!empty($dateFormat))
                     {
                         $columnName = explode(",",$dateFormat[0][0]);
                         $columnName = str_ireplace("date_format(","",$columnName[0]);
                         $query = str_ireplace($dateFormat[0][0],"convert(char(3), ".$columnName.", 0)+' '+CONVERT(char(2), ".$columnName.", 4)",$query);
                     }
                 return $query;
             }
             else if(strpos($query, "%Y-%M"))
             {
                 preg_match_all("#DATE_FORMAT[\s]*\([\s]*[\w].*[,]{1}[\s]*\'%Y{1}[\s]*-%M{1}\'[\s]*\)#iU",$query,$dateFormat);
                 $columnName = explode(",",$dateFormat[0][0]);
                 $columnName = str_ireplace("date_format(","",$columnName[0]);
                 $query = str_ireplace($dateFormat[0][0],"DATENAME(year,".$columnName.")+'-'+DATENAME(month,".$columnName.")",$query);
                 return $query;
             }
                 else if(stripos($query, "%Y-%m"))
             {
                 preg_match_all("#DATE_FORMAT[\s]*\([\s]*[\w].*[,]{1}[\s]*\'%Y{1}[\s]*-%m{1}\'[\s]*\)#iU",$query,$dateFormat);
                 $columnName = explode(",",$dateFormat[0][0]);
                 $columnName = str_ireplace("date_format(","",$columnName[0]);
                 $query = str_ireplace($dateFormat[0][0],"CONVERT(VARCHAR(7), ".$columnName.", 120)",$query);
                 return $query;
             }
                 else if(stripos($query, "%M %d, %Y") || stripos($query, "%M %d. %Y"))
             {
                 preg_match_all("#DATE_FORMAT[\s]*\([\s]*[\w].*[,]{1}[\s]*\'%M{1} %d{1}[\,|\.][\s]*%Y{1}\'[\s]*\)#iU",$query,$dateFormat);
                 foreach($dateFormat[0] as $key => $value)
                 {
                     $columnName = explode(",",$dateFormat[0][$key]);
                     $columnName = str_ireplace("date_format(","",$columnName[0]);
                     $query = str_ireplace($dateFormat[0][$key],"CONVERT(VARCHAR(12), ".$columnName.", 107)",$query);


                 }
                 return $query;


             }
                 else if(stripos($query, "%d/%m/%Y %H:%i:%S"))
             {

                 preg_match_all("#DATE_FORMAT[\s]*\([\s]*[\w].*[,]{1}[\s]*\'\%d/\%m/\%Y[\s]*\%H:\%i:\%S\'[\s]*\)#iU",$query,$dateFormat);
                 $columnName = explode(",",$dateFormat[0][0]);
                 $columnName = str_ireplace("date_format(","",$columnName[0]);
                 $query = str_ireplace($dateFormat[0][0],"CONVERT(VARCHAR(10), ".$columnName.", 103)+' '+CONVERT(VARCHAR(18),".$columnName.",108)",$query);
                 return $query;


             }
                 else if(stripos($query, "%d%m%Y"))
             {
                 preg_match_all("#DATE_FORMAT[\s]*\([\s]*[\w]*.*\)#i",$query,$dateFormat);
                 $columnName = explode(",",$dateFormat[0][0]);
                 $columnName = str_ireplace("date_format(","",$columnName[0]);
                 $query = str_ireplace($dateFormat[0][0]," REPLACE(CONVERT(VARCHAR(10),".$columnName.",103), '/','')",$query);
                 return $query;


             }

                 else if(stripos($query, "%d/%m/%Y"))
             {
                 preg_match_all("#DATE_FORMAT[\s]*\([\s]*[\w].*[,]{1}[\s]*\'\%d{1}/\%m{1}/\%Y{1}\'[\s]*\)#iU",$query,$dateFormat);
                 $columnName = explode(",",$dateFormat[0][0]);
                 $columnName = str_ireplace("date_format(","",$columnName[0]);
                 $query = str_ireplace($dateFormat[0][0],"CONVERT(VARCHAR(10), ".$columnName.", 103)",$query);
                 return $query;


             }
                 else if(stripos($query, "%d %M,%Y"))
             {

                 preg_match_all("#DATE_FORMAT[\s]*\([\s]*[\w].*[,]{1}[\s]*\'\%d{1}[\s]*\%M{1}[,]\%Y{1}\'[\s]*\)#iU",$query,$dateFormat);
                 $columnName = explode(",",$dateFormat[0][0]);
                 $columnName = str_ireplace("date_format(","",$columnName[0]);
                 $query = str_ireplace($dateFormat[0][0],"CONVERT(VARCHAR(11), ".$columnName.", 106)",$query);
                 return $query;


             }
                 else if(stripos($query, "%H:00"))
             {

                 preg_match_all("#DATE_FORMAT[\s]*\([\s]*[\w].*[,]{1}[\s]*\'[\s]*\%H{1}:00[\s]*\'[\s]*\)#iU",$query,$dateFormat);
                 $columnName = explode(",",$dateFormat[0][0]);
                 $columnName = str_ireplace("date_format(","",$columnName[0]);
                 $query = str_ireplace($dateFormat[0][0],"RIGHT(100 + DATEPART(HOUR, ".$columnName."),2)+':00'",$query);


                 return $query;


             }
                 else if(stripos($query, "datediff"))
             {
                 preg_match_all("#datediff[\s]*\([\s]*[\w].*[,]{1}[\s]*[\w].*[\s]*\)#iU",$query,$dateDiff);

                 if (isset($dateDiff[0])) {

                     foreach($dateDiff[0] as $key => $value)
                     {
                         $columnName = explode(",",$dateDiff[0][$key]);
                         if (count($columnName) < 3) {
                             $Param1 = substr($columnName[1],0,-1);
                             $Param2 = str_ireplace("datediff("," ",$columnName[0]);
                             $query = str_ireplace($dateDiff[0][$key],"datediff(DAY,$Param1,$Param2)",$query);
                         }
                     }
                 }

                 return $query;
             }

             else
             {
                 return $query;
             }
     }

    private function autoCorrectIsNull($query) {
        // Define the regular expression pattern
        $pattern = "/(NOT )?ISNULL\((.*?)\)/";

        // Find all matches of the pattern in the query
        preg_match_all($pattern, $query, $matches);

        // Loop through each match and replace it with the appropriate equivalent
        foreach ($matches[0] as $match) {
            // Extract the column name from the match
            $columnName = $matches[2][0];

            // Replace NOT ISNULL(columnName) with columnName IS NOT NULL
            $replacement = "$columnName IS NOT NULL";
            $query = str_replace($match, $replacement, $query);

            // Replace ISNULL(columnName) with columnName IS NULL
            $replacement = "$columnName IS NULL";
            $query = str_replace($match, $replacement, $query);
        }

        return $query;
    }
    private function correctQuery($sqlQuery)
    {
        // Convert LIMIT to TOP
        // $sqlQuery = $this->convertLimitToTop($sqlQuery);
        $sqlQuery = $this->getLimit($sqlQuery);
        // Remove unnecessary 'WHERE 1 AND'
        $sqlQuery = $this->removeUnnecessaryOneAnd($sqlQuery);
        // Remove unnecessary 'WHERE 1'
        $sqlQuery = $this->removeUnnecessaryWhereOne($sqlQuery);
        // Replace date functions
        $sqlQuery = $this->replaceUnixTimestamp($sqlQuery);
        $sqlQuery = $this->replaceDateFormat($sqlQuery);
        $sqlQuery = $this->getMSSQLDateFormat($sqlQuery);
        $sqlQuery = $this->autoCorrectIsNull($sqlQuery);
        // Replace LAST_INSERT_ID() with SCOPE_IDENTITY()
        $sqlQuery = $this->replaceLastInsertId($sqlQuery);

        return $sqlQuery;
    }

}
