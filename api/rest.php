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
date_default_timezone_set('Africa/Lagos');
define('CORE', true);
define('IN_TANGERINE365', true);
define('IS_API', true);
define('_deeppath_', '../');
require dirname(__DIR__, 1) . '/base.php';

// start buffer
ob_start();

// ********************************************
// TEMPORARY SOLUTION TO AUTHENTICATION PROBLEM
// ********************************************
$GLOBALS['UNFILTERED_POST'] = $_POST;

// initialize
require _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);

// Structured request logging for API calls (best-effort)
try {
    require_once _base_ . '/lib/logging/ApplicationLogger.php';
    $loggedQuery = $_GET ?? [];
    if (array_key_exists('auth', $loggedQuery)) {
        $loggedQuery['auth'] = '[REDACTED]';
    }
    $loggedUri = preg_replace(
        '/([?&]auth=)[^&]*/i',
        '$1[REDACTED]',
        (string)($_SERVER['REQUEST_URI'] ?? '')
    );
    ApplicationLogger::logRequest([
        'method' => $_SERVER['REQUEST_METHOD'] ?? 'GET',
        'uri' => $loggedUri,
        'query' => $loggedQuery,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
        'user_id' => \Tangerine365\lib\Get::req('userid', DOTY_STRING, false) ?: null,
        'content_type' => $_SERVER['CONTENT_TYPE'] ?? '',
        'content_length' => $_SERVER['CONTENT_LENGTH'] ?? 0,
    ]);
} catch (\Throwable $_) {
    // ignore logging failures
}

$GLOBALS['output'] = '';
function rest_cout($string)
{
    $GLOBALS['output'] .= $string;
}

// -----------------------------------------------------------------------------

if (Tangerine365\lib\Get::sett('use_rest_api', 'off') !== 'on') {
    rest_cout(RestAPI::HandleError('Error: API not enabled.', $GLOBALS['REST_API_ACCEPT']));
    exit();
}

require_once _base_ . '/api/lib/lib.api.php';
require_once _base_ . '/api/lib/lib.rest.php';
// parsing request
if (!isset($_GET[_REST_PARAM_NAME])) {
    rest_cout(RestAPI::HandleError('Error: no input parameters.', $GLOBALS['REST_API_ACCEPT']));
    exit();
}

//code provided by the user in the request
$auth_code = Tangerine365\lib\Get::req('auth', DOTY_STRING, false);
$idst = Tangerine365\lib\Get::req('idst', DOTY_STRING, false);
$userid = Tangerine365\lib\Get::req('userid', DOTY_STRING, false);

$rest_params = explode('/', $_GET[_REST_PARAM_NAME]);
$numparams = count($rest_params);
if ($numparams < _REST_MINIMUM_PARAMS) {
    rest_cout(RestAPI::HandleError('Error: not enough input parameters.', $GLOBALS['REST_API_ACCEPT']));
    exit();
}
$last_index = $numparams - 1;


// check if this is a valid call
if ($rest_params[0] != '' || $rest_params[1] != _REST_VALIDATOR_PARAM) {
    rest_cout(RestAPI::HandleError('Error: Invalid request.', $GLOBALS['REST_API_ACCEPT']));
    exit();
}

// you may force a different REQUEST_METHOD
$matches = [];
$rest_method = $_SERVER['REQUEST_METHOD'];
if (preg_match('/^(.*)!(DELETE|PUT|GET|POST|OPTIONS|HEAD|TRACE|CONNECT)$/', $rest_params[$last_index], $matches)) {
    //if ($rest_method == 'POST' && preg_match('/^(.*)!(DELETE|PUT|GET|POST|OPTIONS|HEAD|TRACE|CONNECT)$/', $rest_params[$last_index], $matches)) {
    $rest_params[$last_index] = $matches[1];
    if ($rest_method == 'POST') {
        //$rest_params[$last_index] = $matches[1];
        $rest_method = $matches[2];
    }
}

// set the output data type (XML or JSON for now)
switch ($_SERVER['HTTP_ACCEPT']) {
    case _MIME_TYPE_JSON:
        $GLOBALS['REST_API_ACCEPT'] = _REST_OUTPUT_JSON;
        break;
    case _MIME_TYPE_XML:
        $GLOBALS['REST_API_ACCEPT'] = _REST_OUTPUT_XML;
        break;
    default:
        $matches = [];
        if (preg_match('/^(.*)\.(xml|json)$/', $rest_params[$last_index], $matches)) {
            // backward compatibility way
            $rest_params[$last_index] = $matches[1];
            $GLOBALS['REST_API_ACCEPT'] = $matches[2];
        } else {
            $GLOBALS['REST_API_ACCEPT'] = _REST_OUTPUT_JSON;
        }
        break;
}

//set MIME type
$content_type = '';
switch ($GLOBALS['REST_API_ACCEPT']) {
    case _REST_OUTPUT_JSON:
        $content_type = _MIME_TYPE_JSON;
        break;
    case _REST_OUTPUT_XML:
    default:
        $content_type = _MIME_TYPE_XML;
        break;
}
header('Content-type:' . $content_type . '; charset=utf-8');

$rest_obj = false;
$rest_module = $rest_params[_REST_APINAME_INDEX]; //the module specification
$rest_function = isset($rest_params[_REST_APIMETHOD_INDEX]) ? $rest_params[_REST_APIMETHOD_INDEX] : 'index'; //the name of module's method to call

// extract additional parameters from GET string, void and outputtype parameter should be already avoided
$i = _REST_APIMETHOD_INDEX + 1;
$rest_subparams = [];
while ($i < count($rest_params)) {//$numparams) {
    $rest_subparams[] = $rest_params[$i];
    ++$i;
}

// routes of api/routes.php come first; any other path stays on the module/method handling above, so existing URLs keep working
$routes = require __DIR__ . '/routes.php';
$route = RestAPI::matchRoute($rest_method, $_GET[_REST_PARAM_NAME], $routes);
if ($route !== null) {
    [$rest_module, $rest_function, $rest_subparams] = $route;
}
// a route called with another verb: 405, not the module/method handling (which looked for a module named after the path)
$allowedMethods = $route === null ? RestAPI::allowedMethods($_GET[_REST_PARAM_NAME], $routes) : [];

// browser apps listed in API_CORS_ORIGINS (comma separated, e.g. the 1Gov PMS front end) may call the routes; their preflight ends here.
// An entry ending in :* allows any port of that host (http://localhost:*)
// The header is built from the configured entry (plus the port as a number), never echoed from the request.
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$corsOrigins = array_filter(array_map('trim', explode(',', (string) EnvUtil::getEnv('API_CORS_ORIGINS'))));
$allowOrigin = null;
if ($origin !== '') {
    $exact = array_search($origin, $corsOrigins, true);
    if ($exact !== false) {
        $allowOrigin = $corsOrigins[$exact];
    } elseif (preg_match('#:(\d{1,5})$#D', $origin, $port)) {
        $anyPort = array_search(substr($origin, 0, -strlen($port[0])) . ':*', $corsOrigins, true);
        $allowOrigin = $anyPort !== false ? substr($corsOrigins[$anyPort], 0, -1) . (int) $port[1] : null;
    }
}
if (($route !== null || $allowedMethods) && $allowOrigin !== null) {
    header('Access-Control-Allow-Origin: ' . $allowOrigin); // guardrails-disable-line
    header('Vary: Origin');
    if ($rest_method === 'OPTIONS') {
        // every route in api/routes.php is GET or POST; a route called with the wrong one still gets its 405
        header('Access-Control-Allow-Methods: GET, POST');
        header('Access-Control-Allow-Headers: Authorization, Content-Type, Accept');
        header('Access-Control-Max-Age: 600');
        http_response_code(204);
        exit();
    }
}

try {
    if ($allowedMethods) {
        http_response_code(405);
        header('Allow: ' . implode(', ', $allowedMethods));
        $res = ['success' => false, 'message' => 'Method not allowed. Use ' . implode(' or ', $allowedMethods) . '.'];
    } else {
        $res = API::Execute($auth_code, $idst, $userid, $rest_module, $rest_function, $rest_subparams);
    }
    if (!$res['success']) {
        // a route answers with a real status; legacy URLs keep their 200
        if ($route !== null && http_response_code() === 200) {
            http_response_code(400);
        }
        if (!isset($res['error'])) {
            $res['error'] = !empty($res['message'])
                ? $res['message']
                : 'An unexpected error occurred. Please try again later.';
        }

        rest_cout(RestAPI::HandleError($res, $GLOBALS['REST_API_ACCEPT']));
    } else {
        rest_cout(RestAPI::HandleOutput($res, $GLOBALS['REST_API_ACCEPT']));
    }

} catch (\Throwable $e) {
    if ($route !== null) {
        http_response_code(500);
    }
    rest_cout(RestAPI::HandleError('An unexpected error occurred. Please try again later.', $GLOBALS['REST_API_ACCEPT']));
}

// finalize
Boot::finalize();

//clear debug messages and clean buffer for output
$debug = ob_get_contents();
ob_clean();

echo $GLOBALS['output'];

// flush buffer
ob_end_flush();
