<?php

namespace FormaLms\lib\Helpers;

use ReflectionClass;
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

class HelperTool
{

    /**
     * Method to turn camel case string to snake case string.
     *
     * @param string $string String to turn
     * @param string $separator Separator to identify in the string (Default = _)
     *
     * @return string
     */
    public static function camelCaseToSnake($string, $separator = '_') {
        return strtolower(preg_replace(
            '/(?<=\d)(?=[A-Za-z])|(?<=[A-Za-z])(?=\d)|(?<=[a-z])(?=[A-Z])/', $separator, $string));
    }

    /**
     * Method to turn snake case string to camel case string.
     *
     * @param string $string String to turn
     * @param string $separator Separator to identify in the string (Default = _)
     *
     * @return string
     */
    public static function snakeToCamelCase($string, $separator = '_') {
        return lcfirst(str_replace(' ', '', ucwords(str_replace($separator, ' ', $string))));
    }


    public static function classMapping($obj) {

        $refl = new ReflectionClass($obj);

        // Retrieve the properties and strip the ReflectionProperty objects down
        // to their values, accessing even private members.
        return array_merge(...array_map(function($prop) use ($obj) {
            $prop->setAccessible(true);
            return [$prop->getName() => $prop->getValue($obj)];
        }, $refl->getProperties()));
    }



    public static function dropForeignKeyIfExistsQueryBuilder(string $foreignKey, string $table) : string{

        return 'SET @dbname = DATABASE();
        SET @index = "' . $foreignKey . '";

        SET @preparedStatement = (SELECT IF(
          (
            SELECT count(*) FROM information_schema.TABLE_CONSTRAINTS
          WHERE table_schema = @dbname AND CONSTRAINT_TYPE = "FOREIGN KEY"
            AND constraint_name = @index
          ) > 0,
          "ALTER TABLE ' . $table . '
                DROP FOREIGN KEY ' . $foreignKey . '",
          "SELECT 1"
            )
        );
        PREPARE dropForeignKeyIfExists FROM @preparedStatement;
        EXECUTE dropForeignKeyIfExists;
        DEALLOCATE PREPARE dropForeignKeyIfExists;';
    }

    public static function dropIndexIfExistsQueryBuilder() : string{

        return HelperTool::dropProcedure('drop_index_if_exists') . '
        CREATE PROCEDURE drop_index_if_exists ( IN theIndexName VARCHAR ( 128 ), IN theTable VARCHAR ( 128 ) )
            BEGIN
                DECLARE existing INT;
        SELECT
            COUNT(*) INTO existing
        FROM
            information_schema.statistics
        WHERE
            TABLE_SCHEMA = DATABASE ()
            AND table_name = theTable
            AND index_name = theIndexName;

            IF existing > 0 THEN

                SET @s = CONCAT( "DROP INDEX ", theIndexName, " ON ", theTable, "" );
                PREPARE stmt FROM @s;
                EXECUTE stmt;

            END IF;

        END;';
    }

    public static function dropProcedure($procedure) : string{

        return 'DROP PROCEDURE
                IF
                EXISTS '. $procedure .';';
    }

    public static function createColumnIfNotExistsQueryBuilder(string $column, string $table, string $definition) : string{


        return 'SET @dbname = DATABASE();
        SET @column = "' . $column . '";
        SET @table = "' . $table . '";

        SET @preparedStatement = (SELECT IF(
          (
            SELECT count(*) FROM information_schema.COLUMNS
          WHERE table_schema = @dbname AND table_name = @table
            AND column_name = @column
          ) <= 0,
          "ALTER TABLE ' . $table . '
                ADD ' . $column . ' '. $definition . '",
          "SELECT 1"
            )
        );
        PREPARE createColumnIfNotExists FROM @preparedStatement;
        EXECUTE createColumnIfNotExists;
        DEALLOCATE PREPARE createColumnIfNotExists;';
    }



    public static function shortCodeReplacer($template, $replacements, $enclosingChars = ['[', ']']) {
        $placeholderStart = $enclosingChars[0];
        $placeholderEnd = $enclosingChars[1];

        if($replacements && is_array($replacements)){
            foreach ($replacements as $key => $value) {
                // Check if the key already has the enclosing characters
                if (strpos($key, $placeholderStart) === 0 && strrpos($key, $placeholderEnd) === strlen($key) - 1) {
                    $shortCode = $key;
                } else {
                    $shortCode = $placeholderStart . $key . $placeholderEnd;
                }
                if (strpos($template, $shortCode) !== false) {
                    $template = str_replace($shortCode, $value, $template);
                }
            }
        }
        return $template;
    }

    public static function logDebugData($data, $title = '', $die = false, $options = [])
    {
        // Determine if the 'show_args' option is set.
        $showArguments = !empty($options['show_args']);

        // Determine the depth for backtrace based on the 'full_trace' option.
        $backtraceDepth = !empty($options['full_trace']) ? 0 : 1;

        // Determine if the 'dump' option is set.
        $shouldDump = !empty($options['dump']);

        // Construct the log title.
        $logTitle = 'DEBUG-LOG';
        if (!empty($title)) {
            $logTitle .= ":::$title";
        }

        // Start the debug output container.
        echo '<div class="debug-container" style="border: 1px solid #ccc; padding: 10px; margin-top: 70px;">';
        echo '<pre class="debugger">';

        // Print the backtrace with the specified depth.
        debug_print_backtrace($showArguments ? 0 : DEBUG_BACKTRACE_IGNORE_ARGS, $backtraceDepth);

        // Print the log title.
        echo $logTitle . '<br>';

        if ($shouldDump) {
            // Dump the data using var_dump.
            var_dump($data);
            echo '</pre>';
            if ($die) {
                // Terminate script execution if 'die' option is set.
                die();
            }
            return 1;
        }

        // Print the data using print_r.
        print_r($data);

        echo '</pre>';
        echo '</div>';

        if ($die) {
            // Terminate script execution if 'die' option is set.
            die();
        }

        return 1;
    }

    public static function getSysVariable($parentid, $code='') {
        $db = \FormaLms\db\DbConn::getInstance();
        $records = [];

        $parentIdQuery = !empty($parentid) ? "AND parent_id='$parentid' " : "";
        //$codeQuery = !empty($code) ? "AND (code IN('$code') OR id IN('$code')) " : "";

        if (!empty($code)) {
            $quoteExist = ($code[0] == "'" && $code[strlen($code) - 1] == "'");

            $codeQuery = $quoteExist ?
                "AND code IN($code) " :
                "AND code IN('$code') ";
        } else {
            $codeQuery = "";
        }

        $query = "SELECT * FROM core_system_variables WHERE 1=1 $parentIdQuery $codeQuery ORDER BY parent_id, id";

        $res = $db->query($query);

        if ($res && $db->num_rows($res) > 0) {
            while ($row = $db->fetch_assoc($res)) {
                $records[] = $row;
            }
        }

        return $records;
    }

    public static function getSysVariableWithOptions($parentid, $code='', $selectedVal ='') {
        $records = self::getSysVariable($parentid, $code);
        $selectedValArray = explode("#", $selectedVal);
        $options = '';

        if(!empty($records)){
            foreach ($records as $record) {
                $selected = in_array($record['code'], $selectedValArray) ? 'selected="selected"' : '';
                $options .= "<option value='{$record['code']}' $selected>{$record['description']}</option>";
            }
        }
        return $options;
    }

    public static function getItemDesc($id, $type)
    {
        // Handle empty or 'NONE'/'None' IDs
        if (empty($id) || in_array(strtoupper($id), ['NONE', 'NONE'])) {
            return $id;
        }

        $desc = $id;

        if (!empty($id)) {
            switch ($type) {
                case "dept":
                    $deptList = self::getSysVariable(1, $id);
                    if (!empty($deptList)) {
                        $desc = $deptList[0]['description'];
                    }
                    break;
                case "edulevel":
                    $eduList = self::getSysVariable(2, $id);
                    if (!empty($eduList)) {
                        $desc = $eduList[0]['description'];
                    }
                    break;
                case "discipline":
                    $disciplineList = self::getSysVariable(3, $id);
                    if (!empty($disciplineList)) {
                        $desc = $disciplineList[0]['description'];
                    }
                    break;
                case "profcert":
                    $profCertArray = array_map(function ($element) {
                        return "'" . $element . "'";
                    }, explode("#", $id));
                    $profCertList = self::getSysVariable(4, implode(', ', $profCertArray));
                    if (!empty($profCertList)) {
                        $descriptions = array_column($profCertList, 'description');
                        $desc = implode(', ', $descriptions);
                    }
                    break;
                case "orggrade":
                    $gradeList = self::getSysVariable(5, $id);
                    if (!empty($gradeList)) {
                        $desc = $gradeList[0]['description'];
                    }
                    break;
                default:
            }
        }

        return $desc;
    }

    public static function getSpecialUsersArray(){
        return ['admin','zercom'];
    }

    public static function convertToMssqlDateFormat($format) {
        $search = array("%d", "%m", "%Y", "%y", "%H", "%I", "%M", "%S", "%P");
        $replace = array("dd", "MM", "yyyy", "yy", "HH", "hh", "mm", "ss", "tt");
        return str_replace($search, $replace, $format);
    }

    public static function logError($parsed_query, $exception = null)
    {
        // Get the current date and time
        $current_datetime = date("Y-m-d H:i:s");

        // Get information about the caller
        $caller_info = debug_backtrace()[1];
        $file = $caller_info['file'];
        $line = $caller_info['line'];

        // Prepare the error message
        $error_message = "\n\nDate: " . $current_datetime . "\n";
        $error_message .= "File: " . $file . " (Line: " . $line . ")\n";
        $error_message .= "Parsed Query: " . $parsed_query . "\n";

        if ($exception !== null) {
            $error_message .= "Exception: " . $exception->getMessage() . "\n";
            $error_message .= "Trace: " . $exception->getTraceAsString() . "\n";
        }

        // Define the file path where you want to store the error log
        $log_file = _base_ . "/mssql-error.log";

        // Write the error message to the log file
        file_put_contents($log_file, $error_message, FILE_APPEND);
    }


}
