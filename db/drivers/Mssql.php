<?php

namespace FormaLms\db\drivers;

use FormaLms\db\DbConn;

defined("IN_FORMA") or exit("Direct access is forbidden.");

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
        if (\FormaLms\lib\Get::cfg("set_mysql_tz", false)) {
            $dt = new \DateTime();
            $offset = $dt->format("P");
            $this->query("SET time_zone='" . $offset . "'");
            $this->log("MSSQL set connection timezone offset to : " . $offset);
        }
        return true;
    }

    public function escape($escapestr)
    {
        if ($this->conn) {
            return $this->conn->quote($escapestr);
        }
        return false;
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

            // var_dump($removeUnnecessaryWhereOne);
            $parsed_query = $this->parse_query(
                $sqlQuery,
                $data
            );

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
        } catch (\Exception $exception) {
            echo "<pre>" . print_r($exception, true) . "</pre>";
            exit();
            return false;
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


    private function removeUnnecessaryOneAnd($sqlQuery)
    {
        $pattern = "/WHERE\s+1\s+AND\s+/i";
        $replacement = "WHERE ";
        $correctedQuery = preg_replace($pattern, $replacement, $sqlQuery);

        return $correctedQuery;
    }

    private function removeUnnecessaryWhereOne($sqlQuery)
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

    private function replaceLimitWithOffsetFetch($sqlQuery) {
        // Check if the query contains a LIMIT clause
        if (preg_match('/\bLIMIT\b\s+(\d+)(?:,\s*(\d+))?/i', $sqlQuery, $matches)) {
            $offset = isset($matches[2]) ? $matches[1] : 0;
            $limit = isset($matches[2]) ? $matches[2] : $matches[1];
            // Replace LIMIT clause with OFFSET and FETCH clauses
            $replacement = 'OFFSET ' . $offset . ' ROWS FETCH NEXT ' . $limit . ' ROWS ONLY';
            $sqlQuery = preg_replace('/\bLIMIT\b\s+(\d+)(?:,\s*(\d+))?/i', $replacement, $sqlQuery);
        }

        return $sqlQuery;
    }


    private function correctQuery($sqlQuery)
    {
        // Replace LIMIT clause with OFFSET and FETCH clauses
        // $sqlQuery = $this->replaceLimitWithOffsetFetch($sqlQuery);
        // Convert LIMIT to TOP
        $sqlQuery = $this->convertLimitToTop($sqlQuery);
        // Remove unnecessary 'WHERE 1 AND'
        $sqlQuery = $this->removeUnnecessaryOneAnd($sqlQuery);
        // Remove unnecessary 'WHERE 1'
        $sqlQuery = $this->removeUnnecessaryWhereOne($sqlQuery);
        // Replace date functions
        $sqlQuery = $this->replaceUnixTimestamp($sqlQuery);
        $sqlQuery = $this->replaceDateFormat($sqlQuery);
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
            die($e);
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
            $this->parse_query($query, $data) .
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
        return $this->false_if_null($result->fetch(\PDO::FETCH_ASSOC));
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

    // public function num_rows($result)
    // {
    //     if (!$result) {
    //         return false;
    //     }

    //     // return $result->rowCount();

    //     return $result->fetchColumn();
    //     // return 1;
    // }

    public function num_rows($result)
    {
        if (!$result) {
            return false;
        }

        return $result->rowCount();
    }


    public function affected_rows()
    {
        if ($this->conn) {
            // Use @@ROWCOUNT to get the number of rows affected
            $statement = $this->conn->prepare('SELECT @@ROWCOUNT');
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
        return $this->conn->getAttribute(\PDO::ATTR_CLIENT_VERSION);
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

    public function real_escape_string($escapestring)
    {
        return $this->escape($escapestring);
    }

    public function start_transaction()
    {
        $this->conn->beginTransaction();
    }

    /**
     * Commit a transaction.
     */
    public function commit()
    {
        $this->conn->commit();
    }

    /**
     * Rollback a transaction.
     */
    public function rollback()
    {
        $this->conn->rollBack();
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
