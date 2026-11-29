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

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

define('_REST_PARAM_NAME', 'q');
define('_REST_VALIDATOR_PARAM', 'api');
define('_REST_MINIMUM_PARAMS', 3);
define('_REST_APINAME_INDEX', 2);
define('_REST_APIMETHOD_INDEX', 3);

if (!defined('_REST_AUTH_CODE')) {
    define('_REST_AUTH_CODE', 0);
}
if (!defined('_REST_AUTH_TOKEN')) {
    define('_REST_AUTH_TOKEN', 1);
}

class RestAPI
{
    private const SERVICE_TOKEN_MIN_LENGTH = 32;

    /**
     * Checks a token against the comma-separated service tokens of the environment. A list lets an old and a new token work together
     * while a caller changes over. Values too short to be safe are never accepted.
     */
    public static function serviceTokenIsValid(string $token, string $configured): bool
    {
        foreach (explode(',', $configured) as $allowed) {
            $allowed = trim($allowed);
            if (strlen($allowed) >= self::SERVICE_TOKEN_MIN_LENGTH && hash_equals($allowed, $token)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Finds the route of api/routes.php for a request.
     *
     * @param string $method HTTP verb
     * @param string $path   the q parameter, e.g. /api/courses/12
     * @param array  $routes the list from api/routes.php
     *
     * @return array|null [module, method, named params], null when the path is not a route
     */
    public static function matchRoute($method, $path, array $routes)
    {
        foreach (self::routesForPath($path, $routes) as [$verb, $module, $function, $params]) {
            if ($verb === $method) {
                return [$module, $function, $params];
            }
        }

        return null;
    }

    /**
     * The HTTP verbs api/routes.php declares for a path, so a path called with another verb is answered 405
     * instead of falling through to the module/method handling.
     *
     * @return string[]
     */
    public static function allowedMethods($path, array $routes)
    {
        return array_values(array_unique(array_column(self::routesForPath($path, $routes), 0)));
    }

    /** @return array[] [verb, module, method, named params] of every route matching the path */
    private static function routesForPath($path, array $routes)
    {
        // /api/api/... is the same route: a proxy in front (the 1Gov gateway maps /lms/ to /api/) turns /lms/api/courses into
        // /api/api/courses, and no API module is called "api"
        $path = trim(preg_replace('#^/api/(api/)?#', '', (string) $path), '/');
        $found = [];
        foreach ($routes as [$verb, $pattern, $module, $function]) {
            $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#D';
            if (preg_match($regex, $path, $matches)) {
                $found[] = [$verb, $module, $function, array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY)];
            }
        }

        return $found;
    }

    /**
     * Error handling.
     *
     * @param <type> $error error message to print
     * @param <type> $type error output type
     *
     * @return <type>
     */
    public static function HandleError($error = _REST_STANDARD_ERROR, $type = _REST_OUTPUT_XML)
    {
        $output = '';

        // Allow structured errors
        if (is_array($error)) {
            $temp = array_merge(['status' => 'error'], $error);
        } else {
            $temp = [
                'status' => 'error',
                'error' => $error
            ];
        }

        switch ($type) {
            case _REST_OUTPUT_XML:
                $output .= API::getXML($temp);
                break;
            case _REST_OUTPUT_JSON:
                $json = new Services_JSON();
                $output .= $json->encode($temp);
                break;
            default:
                $output .= is_string($error) ? $error : json_encode($error);
                break;
        }

        return $output;
    }

    /**
     * Debug information handling, it's used only in developement context.
     *
     * @param string $message debug message
     * @param string $type output type to use
     *
     * @return string formatted error message
     */
    public static function HandleDebugInfo($message, $type = _REST_OUTPUT_XML)
    {
        $output = '';
        $f_msg = $message;
        $temp = ['debug' => $f_msg];
        switch ($type) {
            case _REST_OUTPUT_XML:  $output .= API::getXML($temp); break;
            case _REST_OUTPUT_JSON:
                $json = new Services_JSON();
                $output .= $json->encode($temp);
             break;
            default: $output .= $message; break; //handler doesn't know how to format the output, so send raw string
        }

        return $output;
    }

    /**
     * Handle the output in the correct format.
     *
     * @param <type> $arr
     * @param <type> $type
     *
     * @return string
     */
    public static function HandleOutput(&$arr, $type = _REST_OUTPUT_XML)
    {
        $output = '';
        $arr = array_merge(['status' => 'success'], $arr);
        switch ($type) {
            case _REST_OUTPUT_XML:
                $output .= API::getXML($arr);
             break;
            case _REST_OUTPUT_JSON:
                $json = new Services_JSON();
                $output .= $json->encode($arr);
             break;
            default:
                $output .= '<error>Invalid type setting.</error>';
        }

        return $output;
    }

    /**
     * Retrieve an user id by token, if authenticated.
     *
     * @param <type> $token auth token
     *
     * @return <type> the user associated to the token
     */
    public static function getUserIdByToken($token)
    {
        $output = false;
        $query = "SELECT * FROM %adm_rest_authentication WHERE token='$token'";
        $res = sql_query($query);
        if (sql_num_rows($res) > 0) {
            $row = sql_fetch_assoc($res);
            $output = $row['id_user'];
        }

        return $output;
    }
}
