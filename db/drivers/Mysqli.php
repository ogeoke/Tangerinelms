<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Tangerine365\db\drivers;

use Tangerine365\db\DbConn;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class Mysqli extends DbConn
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
                if (!$this->conn = $this->open($host, $user, $pwd, $dbname)) {
                    $this->log('mysql connect error : ' . mysqli_connect_error());
                    //Util::fatal('Cannot connect to the database server.');
                    return false;
                }
                $GLOBALS['dbConn'] = $this;
                $this->log('mysql connected to : ' . $host);
                $this->log('mysql db selected');
            } else {

                if (!$this->conn = $this->open($host, $user, $pwd)) {
                    $this->log('mysql connect error : ' . mysqli_connect_error());
                    //Util::fatal('Cannot connect to the database server.');
                    return false;
                }

                $GLOBALS['dbConn'] = $this;
                $this->log('mysql connected to : ' . $host);
            }

        } catch (\Exception $exception) {
            self::$connectError = $exception->getMessage();
            return false;
        }

        $this->set_timezone();    // set connection tz
        if ($dbname != false) {
            return $this->select_db($dbname);
        }

        return $this;
    }

    /**
     * mysqli_connect with a connection timeout.
     */
    private function open($host, $user, $pwd, $dbname = null)
    {
        $link = mysqli_init();
        mysqli_options($link, MYSQLI_OPT_CONNECT_TIMEOUT, self::CONNECT_TIMEOUT);
        if (@mysqli_real_connect($link, $host, $user, $pwd, $dbname)) {
            return $link;
        }
        self::$connectError = (string) mysqli_connect_error();

        return false;
    }

    public function select_db($dbname)
    {
        if (!$this->conn || !@mysqli_select_db($this->conn, $dbname)) {
            $this->log('mysql select db error');
            //Util::fatal('Cannot connect to the database server.');
            return false;
        }
        $this->log('mysql db selected ');

        // change charset for utf8 (or other if user config in another way)
        // connection with the server
        $charset = \Tangerine365\lib\Get::cfg('db_charset', 'utf8mb4');
        $this->query("SET NAMES '" . $charset . "'", $this->conn);
        $this->query("SET CHARACTER SET '" . $charset . "'", $this->conn);
        //TODO NO_Strict_MODE: to be confirmed
        $this->query("SET SESSION sql_mode = ''", $this->conn);
//        $this->query("SET SQL_MODE = 'NO_AUTO_CREATE_USER'", $this->conn);

        return true;
    }

    public function set_timezone()
    {
        // set connection timezone according to php settings

        if (\Tangerine365\lib\Get::cfg('set_mysql_tz', false)) {
            $dt = new \DateTime();
            $offset = $dt->format('P');        // get current timezone offeset
            $this->query("SET time_zone='" . $offset . "'", $this->conn);
            $this->log('mysql set connection timezone offset to : ' . $offset);
        }

        return true;
    }

    public function get_null()
    {
        return 'NULL';
    }

    public function escape($escapestr)
    {
        if ($this->conn) {
            return mysqli_real_escape_string($this->conn, $escapestr);
        }
        return false;
    }

    public function query($query)
    {
        try {

            $data = func_get_args();
            array_shift($data); //remove the query form the list

            if (isset($data[0]) && is_array($data[0])) {
                $data = $data[0];
            }

            $parsed_query = $this->parse_query($query, $data);

            $parsed_query = $this->translateQuery($parsed_query);

            if ($this->debug) {
                $start_at = $this->get_time();
            }

            if ($this->conn) {
                $re = mysqli_query($this->conn, $parsed_query);

                if ($this->debug) {
                    $this->query_log($parsed_query, ($this->get_time() - $start_at));
                }

                return $re;
            }
            return false;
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


    public function translateQuery($query)
    {
        // Replace MSSQL-specific syntax with MySQL equivalents

        // Perform the replacement of GETDATE() with NOW()
        $query = preg_replace("/\bGETDATE\s*\(\s*\)/i", "NOW()", $query);
        $query = preg_replace('/\bINT\s+IDENTITY\(1,1\)/i', 'INT AUTO_INCREMENT', $query);
        $query = preg_replace('/\bIDENTITY\(1,1\)/i', 'AUTO_INCREMENT', $query);
        $query = preg_replace('/\b@@IDENTITY\b/', 'LAST_INSERT_ID()', $query);
        $query = preg_replace('/\bSCOPE_IDENTITY\s*\(\s*\)/i', 'LAST_INSERT_ID()', $query);

        // Convert IF NOT EXISTS (MSSQL) to CREATE TABLE IF NOT EXISTS (MySQL)
        $pattern = '/\bIF NOT EXISTS\s*\(.+?\)\s+BEGIN\s+(CREATE TABLE [^\(]+)\(/is';
        $query = preg_replace($pattern, '$1 IF NOT EXISTS (', $query);

        // Remove any remaining END statement
        $query = preg_replace('/\bEND;/i', ';', $query);

        // Replace SQL Server specific data types
        $query = preg_replace('/\bDATETIME2\b/i', 'DATETIME', $query);
        $query = preg_replace('/\bNVARCHAR\(MAX\)\b/i', 'TEXT', $query);
        $query = preg_replace('/\bVARCHAR\(MAX\)\b/i', 'TEXT', $query);

        // Replace TOP with LIMIT
        $query = preg_replace('/\bSELECT\s+TOP\s+(\d+)/i', 'SELECT', $query);
        $query = preg_replace_callback('/\bSELECT(.+?)\bFROM/i', function ($matches) use ($query) {
            if (preg_match('/\bTOP\s+(\d+)/i', $query, $topMatches)) {
                return 'SELECT' . $matches[1] . ' LIMIT ' . $topMatches[1] . ' FROM';
            }
            return $matches[0];
        }, $query);

        // Replace OFFSET syntax with LIMIT and OFFSET
        $query = preg_replace('/\bORDER BY (.+)\s+OFFSET (\d+) ROWS FETCH NEXT (\d+) ROWS ONLY/i', 'ORDER BY $1 LIMIT $3 OFFSET $2', $query);

        // Replace SQL Server style JOIN syntax
        $query = preg_replace('/\bINNER JOIN\b/i', 'JOIN', $query);

        // Replace SQL Server's CONVERT function with MySQL's CAST
        $query = preg_replace('/\bCONVERT\s*\(\s*(.+?)\s*,\s*(.+?)\s*\)/i', 'CAST($1 AS $2)', $query);

        // Replace ISNULL with COALESCE (MySQL equivalent of ISNULL)
        $query = preg_replace('/\bISNULL\s*\(\s*(.+?)\s*,\s*(.+?)\s*\)/i', 'COALESCE($1,$2)', $query);

        // Replace CHARINDEX with INSTR
        $query = preg_replace('/\bCHARINDEX\s*\(\s*(.+?)\s*,\s*(.+?)\s*\)/i', 'INSTR($2, $1)', $query);

        // Replace SUBSTRING with SUBSTR
        $query = preg_replace('/\bSUBSTRING\s*\(\s*(.+?)\s*,\s*(\d+)\s*,\s*(\d+)\s*\)/i', 'SUBSTR($1, $2, $3)', $query);

        // Replace MSSQL's DATEDIFF with MySQL's TIMESTAMPDIFF
        $query = preg_replace('/\bDATEDIFF\s*\(\s*(.+?)\s*,\s*(.+?)\s*\)/i', 'TIMESTAMPDIFF($1, $2)', $query);

        // Replace SQL Server's GETUTCDATE() with MySQL's UTC_TIMESTAMP()
        $query = preg_replace('/\bGETUTCDATE\s*\(\s*\)/i', 'UTC_TIMESTAMP()', $query);

        // Handle DISTINCT in SELECT with COUNT
        $query = preg_replace('/\bCOUNT\s*\(\s*DISTINCT(.+?)\s*\)/i', 'COUNT(DISTINCT $1)', $query);

        // Handle BIT data type (MSSQL) -> TINYINT(1) (MySQL)
        $query = preg_replace('/\bBIT\b/i', 'TINYINT(1)', $query);


        // Replace SQL Server's NEWID() with MySQL's UUID()
        $query = preg_replace('/\bNEWID\s*\(\s*\)/i', 'UUID()', $query);

        // For SELECT and INSERT INTO column names
        $query = preg_replace_callback('/(\bSELECT\b|\bINSERT INTO\b)\s+(.+?)(\s+\bFROM\b|\s*\(|\s+\bVALUES\b)/i', function ($matches) {
            $columns = preg_replace('/\[([^\]]+)\]/', '`$1`', $matches[2]);
            return $matches[1] . ' ' . $columns . $matches[3];
        }, $query);

        // Replace LEN with LENGTH
        $query = preg_replace('/\bLEN\s*\(\s*(.+?)\s*\)/i', 'LENGTH($1)', $query);

        // Perform the replacement of STRING_AGG with GROUP_CONCAT
        $query = preg_replace("/\bSTRING_AGG\s*\(\s*(\w+)\s*,\s*['\"](.*?)['\"]\s*\)/i", "GROUP_CONCAT($1 SEPARATOR '$2')", $query);

        return $query;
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
            . ' LIMIT ' . (int)$from . ', ' . (int)$results . '';

        if ($this->debug) {
            $start_at = $this->get_time();
        }

        $re = mysqli_query($this->conn, $parsed_query);

        if ($this->debug) {
            $this->query_log($parsed_query, ($this->get_time() - $start_at));
        }

        return $re;
    }

    public function insert_id()
    {
        return mysqli_insert_id($this->conn);
    }

    public function fetch_row($result)
    {
        if (!$result) {
            return false;
        }
        //mysql and mysqli returns different value if empty result
        return $this->false_if_null(mysqli_fetch_row($result));
    }

    public function fetch_assoc($result)
    {
        if (!$result) {
            return false;
        }
        //mysql and mysqli returns different value if empty result
        return $this->false_if_null(mysqli_fetch_assoc($result));
    }

    public function fetch_array($result)
    {
        if (!$result) {
            return false;
        }
        //mysql and mysqli returns different value if empty result
        return $this->false_if_null(mysqli_fetch_array($result));
    }

    public function fetch_obj($result, $class_name = null, $params = null)
    {
        if (!$result) {
            return false;
        }
        if ($params) {
            //mysql and mysqli returns different value if empty result
            return $this->false_if_null(mysqli_fetch_object($result, $class_name, $params));
        }
        if ($class_name) {
            //mysql and mysqli returns different value if empty result
            return $this->false_if_null(mysqli_fetch_object($result, $class_name));
        }
        //mysql and mysqli returns different value if empty result
        return $this->false_if_null(mysqli_fetch_object($result));
    }

    public function num_rows($result)
    {
        if (!$result) {
            return false;
        }
        $return = mysqli_num_rows($result);

        return $return ?: false;
    }

    public function affected_rows()
    {
        if ($this->conn) {
            return mysqli_affected_rows($this->conn);
        }
        return false;
    }

    public function errno()
    {
        return mysqli_errno($this->conn);
    }

    public function error()
    {
        if ($this->conn) {
            return mysqli_error($this->conn);
        }
        return false;
    }

    public function free_result($result)
    {
        return mysqli_free_result($result);
    }

    public function get_client_info()
    {
        return mysqli_get_client_info();
    }

    public function get_server_info()
    {
        if ($this->conn) {
            return mysqli_get_server_info($this->conn);
        }
        return false;

    }

    public function data_seek($result, $offset)
    {
        return mysqli_data_seek($result, $offset);
    }

    public function field_seek($result, $fieldnr)
    {
        return mysqli_field_seek($result, $fieldnr);
    }

    public function num_fields($result)
    {
        return mysqli_num_fields($result);
    }

    public function fetch_field($result)
    {
        return mysqli_fetch_field($result);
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
        try {
            return $this->query('START TRANSACTION');
        } catch (\Exception $e) {
            logError("Failed to start transaction: " . $e->getMessage(), $e);
            throw $e;
        }
    }

    /**
     * Commit a transaction.
     */
    public function commit()
    {
        try {
            return $this->query('COMMIT');
        } catch (\Exception $e) {
            logError("Failed to commit transaction: " . $e->getMessage(), $e);
            // Attempt rollback on commit failure
            try {
                $this->query('ROLLBACK');
            } catch (\Exception $rollbackError) {
                logError("Failed to rollback after commit failure: " . $rollbackError->getMessage(), $rollbackError);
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
            return $this->query('ROLLBACK');
        } catch (\Exception $e) {
            logError("Failed to rollback transaction: " . $e->getMessage(), $e);
            throw $e;
        }
    }

    public function close()
    {
        if ($this->conn) {
            @mysqli_close($this->conn);
        }
        $this->log('mysql close connection');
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
}
