<?php

namespace Tangerine365\db\drivers;

use Tangerine365\db\DbConn;
use Tangerine365\lib\Helpers\MssqlHelper;

defined("IN_TANGERINE365") or exit("Direct access is forbidden.");

class Mssql extends DbConn
{
    protected $conn = null;
    private $params;
    private $sQuery;

    public function __destruct()
    {
        if ($this->conn !== null) {
            $this->close();
        }
    }

    private function false_if_null($value)
    {
        return $value !== null ? $value : false;
    }

    public function connect($host, $user, $pwd, $dbname = null)
    {
        if ($this->conn !== null) {
            return $this->conn;
        }
        try {
            $dsn =
                "sqlsrv:Server=$host;TrustServerCertificate=true" .
                ($dbname ? ";Database=$dbname" : "");
            $this->conn = new \PDO($dsn, $user, $pwd);
            $this->conn->setAttribute(
                \PDO::ATTR_ERRMODE,
                \PDO::ERRMODE_EXCEPTION
            );
            $this->conn->setAttribute(
                \PDO::SQLSRV_ATTR_ENCODING,
                \PDO::SQLSRV_ENCODING_UTF8
            );
            $GLOBALS["dbConn"] = $this;
            $this->log("MSSQL connected to: " . $host);
            if (!$dbname) {
                $this->select_db($dbname);
            }
        } catch (\PDOException $exception) {
            // die($exception);
            $this->log("MSSQL connect error: " . $exception->getMessage());
            return false;
        }
        $this->set_timezone();
        if ($dbname != null) {
            return $this->select_db($dbname);
        }
        return $this;
    }

    public function select_db($dbname)
    {
        try {
            $this->conn->exec("USE [$dbname]");
            $this->log("MSSQL db selected: " . $dbname);
            return true;
        } catch (\PDOException $exception) {
            $this->log("MSSQL select db error: " . $exception->getMessage());
            return false;
        }
    }

    public function prepare($query)
    {
        return $this->conn->prepare($query);
    }

    public function set_timezone()
    {
        if (\Tangerine365\lib\Get::cfg("set_mysql_tz", false)) {
            $dt = new \DateTime();
            $offset = $dt->format("P");
            $this->query("SET time_zone='" . $offset . "'");
            $this->log("MSSQL set connection timezone offset to : " . $offset);
        }
        return true;
    }

    public function escape($escapestr)
    {
        return $this->_escape($escapestr);
    }

    public function _escape_old($escapestr)
    {
        if (!isset($escapestr) or empty($escapestr)) {
            return "";
        }

        if (is_numeric($escapestr)) {
            return $escapestr;
        }

        $non_displayables = [
            "/%0[0-8bcef]/", // URL encoded 00-08, 11, 12, 14, 15
            "/%1[0-9a-f]/", // url encoded 16-31
            '/[\x00-\x08]/', // 00-08
            '/\x0b/', // 11
            '/\x0c/', // 12
            '/[\x0e-\x1f]/', // 14-31
            '/\27/',
        ];
        foreach ($non_displayables as $regex) {
            $escapestr = preg_replace($regex, "", $escapestr);
        }
        $reemplazar = ['"', "'", "="];
        $escapestr = str_replace($reemplazar, "*", $escapestr);
        return $escapestr;
    }

    public function _escape($escapestr)
    {
        if (!isset($escapestr) || empty($escapestr)) {
            return "";
        }

        if (is_numeric($escapestr)) {
            return $escapestr;
        }

        // Escape single quotes by doubling them
        $escapestr = str_replace("'", "''", $escapestr);

        // Escape backslashes by doubling them
        $escapestr = str_replace("\\", "\\\\", $escapestr);

        return $escapestr;
    }

    public function get_null()
    {
        return "NULL";
    }

    public function query($query)
    {
        try {
            $data = func_get_args();
            array_shift($data);

            if (isset($data[0]) && is_array($data[0])) {
                $data = $data[0];
            }

            $sqlQuery = $this->correctQuery($query);
            // $mssqlHelper = new MssqlHelper();
            // $sqlQuery = $mssqlHelper->correctQuery($query);

            $parsed_query = $this->parse_query($sqlQuery, $data);

            if ($this->debug) {
                $start_at = $this->get_time();
            }

            if ($this->conn) {
                if ($this->debug) {
                    $this->query_log(
                        $parsed_query,
                        $this->get_time() - $start_at
                    );
                }

                $res = $this->conn->prepare($parsed_query);
                $res->execute();
                // echo "<pre>" . print_r($res->fetchAll(\PDO::FETCH_ASSOC), true) . "</pre>"; exit;
                return $res;

                return $res->fetchAll(\PDO::FETCH_BOTH);
            }
        } catch (\Throwable $exception) { // also a lost connection (an Error, not an Exception): log it and answer false
            logError($parsed_query, $exception);
            // Sql query error logs
            \Events::trigger('core.logger.systemlog', [
                'action' => 'SQL QUERY',
                'details' => "An error occured while processing the below query: <br>" .
                            "Query: $parsed_query <br>",
                'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
                'exception' => $exception
            ]);
            return false;
        }
    }

    private function convertLimitToTop($sqlQuery)
    {
        if (preg_match("/\blimit\b/i", $sqlQuery)) {
            preg_match("/\blimit\s+(\d+)/i", $sqlQuery, $matches);
            $limit = $matches[1] ?? 0;

            $queryWithoutLimit = preg_replace(
                "/\blimit\s+\d+/i",
                "",
                $sqlQuery
            );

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

    private function isSelectQuery($query)
    {
        // Match SELECT queries at the beginning of the string ignoring case
        return stripos(ltrim($query), 'SELECT') === 0;
    }


    // Function To Change Limit to Top
    private function getLimit($query)
    {
        if (!$this->isSelectQuery($query)) {
            return $query;
        }
        preg_match_all(
            "#LIMIT[^\w]{1,}([0-9]{1,})[\s]*([\,]{0,})[\s]*([0-9]{0,})#i",
            $query,
            $matches
        );
        $patterns =
            "#LIMIT[^\w]{1,}([0-9]{1,})[\s]*([\,]{0,})[\s]*([0-9]{0,})#i";
        $replacements = "";
        $query = preg_replace($patterns, $replacements, $query);
        if (!empty($matches[1][0]) && empty($matches[3][0])) {
            $query = str_ireplace(
                "SELECT ",
                "SELECT TOP " . $matches[1][0] . " ",
                $query
            );
        } elseif (!empty($matches[3][0])) {
            $limitQuery =
                " OFFSET  " .
                $matches[1][0] .
                " ROWS FETCH NEXT " .
                $matches[3][0] .
                " ROWS ONLY";
            if (stripos($query, "ORDER BY")) {
                $query .= $limitQuery;
            } else {
                $selectList = $this->selectList($query, "SELECT", "FROM");
                $selectList = $this->sqlParser($selectList);
                $selectList = preg_replace(
                    "#[\s]as[\s]\w*#i",
                    " ",
                    $selectList
                );
                $query .= " ORDER BY " . $selectList[0] . $limitQuery;
            }
        }

        return $query;
    }

    // Function Used to select column list from Mysql Query
    private function selectList($string, $start, $end)
    {
        preg_match_all("#select(?s)(.*)[\W]from#iU", $string, $selectFrom);
        return $selectFrom[1][0];
    }

    // Function Used to select column list from Mysql Query
    private function sqlParser($str)
    {
        $str = str_split($str);
        $tokens = [];
        $token = "";
        $stack = [];
        foreach ($str as $char) {
            if ($char == "," && empty($stack)) {
                $tokens[] = trim($token);
                $token = "";
            } else {
                $token = $token . $char;
                if ($char == "(") {
                    array_unshift($stack, $char);
                }

                if ($char == ")") {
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

    private function replaceUnixTimestamp($sqlQuery)
    {
        // Replace the occurrences of UNIX_TIMESTAMP
        $pattern = "/UNIX_TIMESTAMP\((.*?)\)/";
        $replacement = "DATEDIFF(second, '1970-01-01', $1)";
        $correctedQuery = preg_replace($pattern, $replacement, $sqlQuery);
        return $correctedQuery;
    }

    private function replaceDateFormat($sqlQuery)
    {
        // Regex pattern to match DATE_FORMAT function
        $pattern = "/DATE_FORMAT\((.*?),[^\)]*?%H:[^\)]*?%i[^\)]*?\)/i";
        // Replacement string with CONVERT function
        $replacement = 'CONVERT(VARCHAR(5), $1, 108)';
        // Perform the replacement using preg_replace
        $correctedQuery = preg_replace($pattern, $replacement, $sqlQuery);

        $pattern = "/DATE_FORMAT\(([^)]+),'%d-%m-%Y'\)/";

        // Replace DATE_FORMAT(cu.date_complete,'%d-%m-%Y') with FORMAT(cu.date_complete, 'dd-MM-yyyy')
        $correctedQuery = preg_replace($pattern, "FORMAT($1, 'dd-MM-yyyy')", $correctedQuery);

        //REPLACE THE TIME FUNCTION NOW() WITH GETDATE()
        $correctedQuery = str_replace("NOW()", "GETDATE()", $correctedQuery);

        return $correctedQuery;
    }

    private function replaceLastInsertId($sqlQuery)
    {
        // return str_replace("LAST_INSERT_ID()", "SCOPE_IDENTITY()", $sqlQuery);
        return str_replace("LAST_INSERT_ID()", "@@IDENTITY", $sqlQuery);
    }

    // Function To Change DateFormat
    private function getMSSQLDateFormat($query)
    {
        if (stripos($query, "%b %d")) {
            preg_match_all(
                "#DATE_FORMAT[\s]*\([\s]*[\w].*[,]{1}[\s]*\'%b{1}[\s]*%d{1}\'[\s]*\)#iU",
                $query,
                $dateFormat
            );
            if (!empty($dateFormat)) {
                $columnName = explode(",", $dateFormat[0][0]);
                $columnName = str_ireplace("date_format(", "", $columnName[0]);
                $query = str_ireplace(
                    $dateFormat[0][0],
                    "convert(char(3), " .
                        $columnName .
                        ", 0)+' '+CONVERT(char(2), " .
                        $columnName .
                        ", 4)",
                    $query
                );
            }
            return $query;
        } elseif (strpos($query, "%Y-%M")) {
            preg_match_all(
                "#DATE_FORMAT[\s]*\([\s]*[\w].*[,]{1}[\s]*\'%Y{1}[\s]*-%M{1}\'[\s]*\)#iU",
                $query,
                $dateFormat
            );
            $columnName = explode(",", $dateFormat[0][0]);
            $columnName = str_ireplace("date_format(", "", $columnName[0]);
            $query = str_ireplace(
                $dateFormat[0][0],
                "DATENAME(year," .
                    $columnName .
                    ")+'-'+DATENAME(month," .
                    $columnName .
                    ")",
                $query
            );
            return $query;
        } elseif (stripos($query, "%Y-%m")) {
            preg_match_all(
                "#DATE_FORMAT[\s]*\([\s]*[\w].*[,]{1}[\s]*\'%Y{1}[\s]*-%m{1}\'[\s]*\)#iU",
                $query,
                $dateFormat
            );
            $columnName = explode(",", $dateFormat[0][0]);
            $columnName = str_ireplace("date_format(", "", $columnName[0]);
            $query = str_ireplace(
                $dateFormat[0][0],
                "CONVERT(VARCHAR(7), " . $columnName . ", 120)",
                $query
            );
            return $query;
        } elseif (stripos($query, "%Y/%m/%d")) {
            // Convert MySQL's DATE_FORMAT to MSSQL's CONVERT
            $query = $this->convertDateFormat($query);
            return $query;
        } elseif (
            stripos($query, "%M %d, %Y") ||
            stripos($query, "%M %d. %Y")
        ) {
            preg_match_all(
                "#DATE_FORMAT[\s]*\([\s]*[\w].*[,]{1}[\s]*\'%M{1} %d{1}[\,|\.][\s]*%Y{1}\'[\s]*\)#iU",
                $query,
                $dateFormat
            );
            foreach ($dateFormat[0] as $key => $value) {
                $columnName = explode(",", $dateFormat[0][$key]);
                $columnName = str_ireplace("date_format(", "", $columnName[0]);
                $query = str_ireplace(
                    $dateFormat[0][$key],
                    "CONVERT(VARCHAR(12), " . $columnName . ", 107)",
                    $query
                );
            }
            return $query;
        } elseif (stripos($query, "%d/%m/%Y %H:%i:%S")) {
            preg_match_all(
                "#DATE_FORMAT[\s]*\([\s]*[\w].*[,]{1}[\s]*\'\%d/\%m/\%Y[\s]*\%H:\%i:\%S\'[\s]*\)#iU",
                $query,
                $dateFormat
            );
            $columnName = explode(",", $dateFormat[0][0]);
            $columnName = str_ireplace("date_format(", "", $columnName[0]);
            $query = str_ireplace(
                $dateFormat[0][0],
                "CONVERT(VARCHAR(10), " .
                    $columnName .
                    ", 103)+' '+CONVERT(VARCHAR(18)," .
                    $columnName .
                    ",108)",
                $query
            );
            return $query;
        } elseif (stripos($query, "%d%m%Y")) {
            preg_match_all(
                "#DATE_FORMAT[\s]*\([\s]*[\w]*.*\)#i",
                $query,
                $dateFormat
            );
            $columnName = explode(",", $dateFormat[0][0]);
            $columnName = str_ireplace("date_format(", "", $columnName[0]);
            $query = str_ireplace(
                $dateFormat[0][0],
                " REPLACE(CONVERT(VARCHAR(10)," .
                    $columnName .
                    ",103), '/','')",
                $query
            );
            return $query;
        } elseif (stripos($query, "%d/%m/%Y")) {
            preg_match_all(
                "#DATE_FORMAT[\s]*\([\s]*[\w].*[,]{1}[\s]*\'\%d{1}/\%m{1}/\%Y{1}\'[\s]*\)#iU",
                $query,
                $dateFormat
            );
            $columnName = explode(",", $dateFormat[0][0]);
            $columnName = str_ireplace("date_format(", "", $columnName[0]);
            $query = str_ireplace(
                $dateFormat[0][0],
                "CONVERT(VARCHAR(10), " . $columnName . ", 103)",
                $query
            );
            return $query;
        } elseif (stripos($query, "%d %M,%Y")) {
            preg_match_all(
                "#DATE_FORMAT[\s]*\([\s]*[\w].*[,]{1}[\s]*\'\%d{1}[\s]*\%M{1}[,]\%Y{1}\'[\s]*\)#iU",
                $query,
                $dateFormat
            );
            $columnName = explode(",", $dateFormat[0][0]);
            $columnName = str_ireplace("date_format(", "", $columnName[0]);
            $query = str_ireplace(
                $dateFormat[0][0],
                "CONVERT(VARCHAR(11), " . $columnName . ", 106)",
                $query
            );
            return $query;
        } elseif (stripos($query, "%H:00")) {
            preg_match_all(
                "#DATE_FORMAT[\s]*\([\s]*[\w].*[,]{1}[\s]*\'[\s]*\%H{1}:00[\s]*\'[\s]*\)#iU",
                $query,
                $dateFormat
            );
            $columnName = explode(",", $dateFormat[0][0]);
            $columnName = str_ireplace("date_format(", "", $columnName[0]);
            $query = str_ireplace(
                $dateFormat[0][0],
                "RIGHT(100 + DATEPART(HOUR, " . $columnName . "),2)+':00'",
                $query
            );

            return $query;
        } elseif (stripos($query, "datediff")) {
            preg_match_all(
                "#datediff[\s]*\([\s]*[\w].*[,]{1}[\s]*[\w].*[\s]*\)#iU",
                $query,
                $dateDiff
            );

            if (isset($dateDiff[0])) {
                foreach ($dateDiff[0] as $key => $value) {
                    $columnName = explode(",", $dateDiff[0][$key]);
                    if (count($columnName) < 3) {
                        $Param1 = substr($columnName[1], 0, -1);
                        $Param2 = str_ireplace(
                            "datediff(",
                            " ",
                            $columnName[0]
                        );
                        $query = str_ireplace(
                            $dateDiff[0][$key],
                            "datediff(DAY,$Param1,$Param2)",
                            $query
                        );
                    }
                }
            }

            return $query;
        } else {
            return $query;
        }
    }

    private function convertDateFormat($sqlQuery)
    {
        // Define the regex pattern to match DATE_FORMAT function calls
        $pattern = '/DATE_FORMAT\(([^,]+),[ ]*\'%Y\/%m\/%d\'\)/';

        // Replace DATE_FORMAT calls with equivalent MSSQL date formatting
        $replacement = 'CONVERT(varchar, $1, 111)';

        // Perform the replacement using preg_replace
        $convertedQuery = preg_replace($pattern, $replacement, $sqlQuery);

        return $convertedQuery;
    }
    private function autoCorrectIsNull($query)
    {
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
    /**
     * Turn MySQL-style \' inside string literals into T-SQL's ''. Legacy code pastes addslashes()'d input (the boot
     * input filter does that to every $_GET/$_POST value) into quoted SQL; SQL Server has no backslash escape, so \'
     * ended the string there and let the rest of the value run as SQL. Every other backslash pair is left as it was,
     * so stored data and comparisons do not change. Comments are skipped so a quote in them cannot shift the parse.
     */
    public static function fixMysqlQuoteEscapes(string $sqlQuery): string
    {
        if (strpos($sqlQuery, "\\'") === false) {
            return $sqlQuery;
        }
        $fixed = preg_replace_callback(
            "/--[^\n]*+|\/\*.*?\*\/|'(?:[^'\\\\]++|\\\\.|'')*+'/s",
            function ($m) {
                if ($m[0][0] !== "'") {
                    return $m[0];
                }

                return preg_replace_callback('/\\\\./s', fn ($pair) => $pair[0] === "\\'" ? "''" : $pair[0], $m[0]);
            },
            $sqlQuery
        );

        // a regex failure (backtrack limit on a huge query) keeps the query as it was
        return $fixed ?? $sqlQuery;
    }

    private function correctQuery($sqlQuery)
    {
        $sqlQuery = self::fixMysqlQuoteEscapes($sqlQuery);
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

    public function init($query, $params = null)
    {
        try {
            $this->params = $params;
            $this->sQuery = $this->conn->prepare($query);

            # Bind params
            if (!empty($this->params)) {
                foreach ($this->params as $param) {
                    $params = explode("\x7F", $param);
                    $this->sQuery->bindParam($params[0], $params[1]);
                }
            }

            $this->sQuery->execute();
        } catch (\PDOException $e) {
            // die($e);
            return false;
            // $this->ExceptionLog($e->getMessage(), $query );
        }

        $this->params = [];
    }

    public function buildParams($query, $params = null)
    {
        if (!empty($params)) {
            $array_param_found = false;
            foreach ($params as $param_key => $param) {
                if (is_array($param)) {
                    $array_param_found = true;
                    $in = "";
                    foreach ($param as $key => $value) {
                        $name_placeholder = $param_key . "_" . $key;
                        $in .= ":" . $name_placeholder . ", ";
                        $params[$name_placeholder] = $value;
                    }
                    $in = rtrim($in, ", ");
                    $query = preg_replace("/:" . $param_key . "/", $in, $query);
                    unset($params[$param_key]);
                }
            }
            if ($array_param_found) {
                $this->params = $params;
            }
        }
        return $query;
    }

    public function query_limit($query)
    {
        $data = func_get_args();

        $results = array_pop($data); // Number of elements
        $from = array_pop($data); // From the element
        array_shift($data); // Remove the query from the list

        if (isset($data[0]) && is_array($data[0])) {
            $data = $data[0];
        }

        $parsed_query =
            $this->parse_query(self::fixMysqlQuoteEscapes($query), $data) .
            " OFFSET " .
            (int) $from .
            " ROWS FETCH NEXT " .
            (int) $results .
            " ROWS ONLY";

        if ($this->debug) {
            $start_at = $this->get_time();
        }

        $re = $this->conn->query($parsed_query);

        if ($this->debug) {
            $this->query_log($parsed_query, $this->get_time() - $start_at);
        }

        return $re;
    }

    public function insert_id()
    {
        return $this->conn->lastInsertId();
    }

    public function fetch_row($result)
    {
        if (!$result) {
            return false;
        }
        // return $result;
        //$r = reset($result);
        // return $r;
        return $this->false_if_null($result->fetch(\PDO::FETCH_NUM));
    }

    public function fetch_assoc($result)
    {
        if (!$result) {
            return false;
        }

        //return $result;

        return $this->false_if_null($result->fetch(\PDO::FETCH_ASSOC));
    }

    public function fetch_array($result)
    {
        if (!$result) {
            return false;
        }
        // return array_values($result);
        return $this->false_if_null($result->fetch(\PDO::FETCH_BOTH));
    }

    public function fetch_obj($result, $class_name = null, $params = null)
    {
        if (!$result) {
            return false;
        }
        // return (object) $result;
        if ($params) {
            return $this->false_if_null(
                $result->fetchObject($class_name, $params)
            );
        }
        if ($class_name) {
            return $this->false_if_null($result->fetchObject($class_name));
        }
        return $this->false_if_null($result->fetchObject());
    }

    public function num_rows($result)
    {
        return $this->_num_rows($result);
        // if (!$result) {
        //     return false;
        // }

        // $result->execute();
        // // $res = $result->execute();
        // // $res->fetchAll(\PDO::FETCH_NUM);
        //     // var_dump($res);
        // // return 1;
        // $all = $result->fetchAll(\PDO::FETCH_NUM);
        // $result->execute();

        // return count($all);
        // return sqlsrv_num_rows($result);
    }

    public function _num_rows($result)
    {
        if (!$result) {
            return false;
        }

        $queryString = strtolower(trim($result->queryString));

        if (
            strpos($queryString, "insert") === 0 ||
            strpos($queryString, "delete") === 0 ||
            strpos($queryString, "update") === 0
        ) {
            $row_count = $result->rowCount();

            // Reset the result pointer to the beginning
            $result->execute();

            return $row_count;
        } elseif (strpos($queryString, "select") === 0) {
            $result->execute();
            $rows = $result->fetchAll(\PDO::FETCH_ASSOC);
            $row_count = count($rows);

            // Reset the result pointer to the beginning
            $result->execute();

            return $row_count;
        }

        return 1;
    }

    public function affected_rows()
    {
        if ($this->conn) {
            // Use @@ROWCOUNT to get the number of rows affected
            $statement = $this->conn->prepare("SELECT @@ROWCOUNT");
            $statement->execute();
            // Fetch the result
            $result = $statement->fetchColumn();
            // Return the result
            return $result;
        } else {
            return 0;
        }
    }

    public function errno()
    {
        $errorInfo = $this->conn->errorInfo();
        return $errorInfo[0];
    }

    public function error()
    {
        return $this->conn->errorInfo()[2];
    }

    public function free_result($result)
    {
        $result->closeCursor();
    }

    public function get_client_info()
    {
        $clientInfo = $this->conn->getAttribute(\PDO::ATTR_CLIENT_VERSION);
        return $clientInfo['DriverVer'];
        // return $this->conn->getAttribute(\PDO::ATTR_CLIENT_VERSION);
    }

    public function get_server_info()
    {
        return $this->conn->getAttribute(\PDO::ATTR_SERVER_VERSION);
    }

    public function data_seek($result, $offset)
    {
        // Not directly supported in PDO
        // You may need to fetch all rows and then seek
        return false;
    }

    public function field_seek($result, $fieldnr)
    {
        // Not directly supported in PDO
        // You may need to fetch all rows and then seek
        return false;
    }

    public function num_fields($result)
    {
        // Not directly supported in PDO
        // You may need to fetch all rows and count the fields
        return false;
    }

    public function fetch_field($result)
    {
        // Not directly supported in PDO
        // You may need to fetch all rows and get the field information
        return false;
    }

    public function escape_string($escapestring)
    {
        return $this->escape($escapestring);
    }

    public function real_escape_string($escapestring = null)
    {
        if (empty($escapestring)) {
            return;
        }
        return $this->escape($escapestring);
    }

    public function start_transaction()
    {
        try {
            $this->conn->beginTransaction();
            return true;
        } catch (\PDOException $e) {
            $this->log("MSSQL start transaction error: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Commit a transaction.
     */
    public function commit()
    {
        try {
            $this->conn->commit();
            return true;
        } catch (\PDOException $e) {
            $this->log("MSSQL commit error: " . $e->getMessage());
            // Attempt rollback on commit failure
            try {
                $this->conn->rollBack();
            } catch (\Exception $rollbackError) {
                $this->log("MSSQL rollback after commit failure error: " . $rollbackError->getMessage());
            }
            throw $e;
        }
    }

    /**
     * Rollback a transaction.
     */
    public function rollback()
    {
        try {
            $this->conn->rollBack();
            return true;
        } catch (\PDOException $e) {
            $this->log("MSSQL rollback error: " . $e->getMessage());
            throw $e;
        }
    }

    public function close()
    {
        $this->conn = null;
        $this->log("PDO connection closed");
    }

    public function query_log($qtxt, $time_used = false)
    {
        if ($this->errno()) {
            $this->log(
                "<b>(" .
                    $this->errno() .
                    ") " .
                    $this->error() .
                    "</b>" .
                    " :: " .
                    '<span style="color:red">' .
                    $qtxt .
                    "</span>" .
                    ($time_used ? " in :" . $time_used . " s" : "")
            );
        } else {
            $this->log($qtxt . ($time_used ? " in :" . $time_used . " s" : ""));
        }
    }
}