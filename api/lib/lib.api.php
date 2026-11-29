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

define('_API_DEBUG', false);

//use single user-code authentication
define('_AUTH_UCODE', 0);
//use generated token authentication
define('_AUTH_TOKEN', 1);
//use secret key // ---- new auth method (alpha) 20110610
define('_AUTH_SECRET_KEY', 2);

define('_AUTH_UCODE_DESC', 'SINGLE_CODE');
define('_AUTH_TOKEN_DESC', 'GENERATED_TOKEN');
define('_AUTH_SECRET_KEY_DESC', 'SECRET_KEY');

define('_REST_OUTPUT_XML', 'xml');
define('_REST_OUTPUT_JSON', 'json');

define('_MIME_TYPE_XML', 'application/xml');
define('_MIME_TYPE_JSON', 'application/json');

// xml export function
define('_XML_VERSION', '1.0');
define('_XML_ENCODING', 'UTF-8');
define('_GENERIC_ELEMENT', 'element');

class API
{
    protected $db;
    protected $aclManager;
    protected $session;

    protected $needAuthentication = true;
    protected $authenticated = false;
    /** @var int|null User idst resolved from the validated API token. */
    protected $authenticatedUserId = null;
    protected $buffer = '';
    protected \Symfony\Component\HttpFoundation\Request $request;
    public string $_buffer;

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        $this->aclManager = \Tangerine365\lib\Tangerine365::getAclManager();
        $this->session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $this->request = \Tangerine365\lib\Request\RequestManager::getInstance()->getRequest();
    }

    /**
     * Returns the buffer.
     *
     * @return <return>
     */
    public function get()
    {
        return $this->_buffer;
    }

    /**
     * Writes in the buffer.
     *
     * @param string $string
     */
    protected function _write($string)
    {
        $this->_buffer .= $string;
    }

    /**
     * Empty the buffer.
     */
    public function flush()
    {
        $this->_buffer = '';
    }

    public function authenticateUser($username, $password)
    {
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $query = 'SELECT * FROM %adm_user '
            . "WHERE userid='" . $this->aclManager->absoluteId($username) . "' AND pass='" . $this->aclManager->encrypt($password) . "'";
        $res = sql_query($query);

        return $this->db->num_rows($res) > 0;
    }

    /*
     * Check user authentication
     */
    public function checkAuthentication($code, $idst, $userid, $module = '')
    {
        $result = ['success' => false];
        //eliminates old token
        $now = date('Y-m-d H:i:s');
        $query = "DELETE FROM %adm_rest_authentication WHERE expiry_date < '$now'";

        if ($userid) {
            $user_data = $this->aclManager->getUser(false, $userid);
            $idst = $user_data['idst'];
        }
        sql_query($query);

        if(!empty($idst)) {
            $tenantId = TenantContext::getTenantIdForUser($idst);
            if (!empty($tenantId)) {
                TenantContext::setTenantData($tenantId);
            }
        }

        if (!$this->needAuthentication) {
            $result = ['success' => true];
            //no authentication needed for this module
            return $result;
        }

        // ---- new auth method (alpha) 20110610 ---- [

        $auth_method = Tangerine365\lib\Get::sett('rest_auth_method', 'none');

        // ]----

        switch ($auth_method) {
            // use application's pre-set authentication code
            case _AUTH_UCODE:
                $auth_code = Tangerine365\lib\Get::sett('rest_auth_code', false);

                // "FormaLMS" kept so existing API clients and mobile apps keep working
                $headerAuth = str_replace(['Tangerine365', 'FormaLMS', ' '], '', $_SERVER['HTTP_X_AUTHORIZATION']);

                if ($code !== $auth_code && $headerAuth !== $auth_code) {
                    $result['message'] = 'Autentication code is not valid';
                } else {
                    $result['success'] = true;
                }

                break;
            // search the token in  authentications DB table
            case _AUTH_TOKEN:
                $query = "SELECT * FROM %adm_rest_authentication WHERE token='$code'";
                $res = sql_query($query);
                if ($this->db->num_rows($res) > 0) {
                    $data = $this->db->fetch_assoc($res);
                    if ($idst && $idst !== $data['id_user']) {
                        $result['message'] = 'You are not authorized to access this resource';
                        http_response_code(403);
                        return $result;
                    }

                    $this->authenticatedUserId = (int)$data['id_user'];

                    // Hard-gate 2FA: a token still pending 2FA verification may only be used
                    // by the auth/twofa modules until the user completes the 2FA challenge.
                    // The gate only applies while the ENABLE_API_2FA env flag is on, so
                    // clients still on the old mobile app are not locked out.
                    $twofaVerified = $data['twofa_verified'] ?? null;
                    $twofaGateActive = Tangerine2FA::isApi2FAEnabled() && $twofaVerified !== null && (int)$twofaVerified === 0;
                    if ($twofaGateActive && !in_array($module, ['auth', 'twofa'], true)) {
                        $result['success'] = false;
                        $result['message'] = '2FA verification required';
                        $result['requires_2fa'] = true;
                        http_response_code(401);
                        return $result;
                    }

                    $now = time();
//                        $result = true;
                    $query = "UPDATE %adm_rest_authentication SET last_enter_date='" . date('Y-m-d H:i:s', $now) . "' ";
                    if (Tangerine365\lib\Get::sett('rest_auth_update', false)) {
                        $lifetime = Tangerine365\lib\Get::sett('rest_auth_lifetime', 60) * 60;
                        $query .= " , expiry_date='" . date('Y-m-d H:i:s', $now + $lifetime) . "' ";
                    }
                    $query .= " WHERE token='$code'";
                    $res = sql_query($query);
                    $result['success'] = true;
                } else {
                    $result['message'] = 'Authentication Token is not valid';
                    http_response_code(401);
                }

                break;
            case _AUTH_SECRET_KEY:
                // ---- new auth method (alpha) 20110610 ---- [
                $result = $this->checkKeys($GLOBALS['UNFILTERED_POST']);

                break; // ]----
            default:
        }

        return $result;
    }

    /** Return the user identity established by token authentication. */
    protected function getAuthenticatedUserId()
    {
        return $this->authenticatedUserId;
    }

    /**
     * Check if the request is valid.
     *
     * @param array $params the parameters recived by the api
     *
     * @return array
     */
    public function checkKeys($params)
    {
        $result = ['success' => true];
        if (!isset($_SERVER['HTTP_X_AUTHORIZATION'])) {
            return false;
        }

        // "FormaLMS" kept so existing API clients and mobile apps keep working
        $auth = base64_decode(str_replace(['Tangerine365 ', 'FormaLMS '], '', $_SERVER['HTTP_X_AUTHORIZATION']), true);
        if ($auth === false) {
            $result['success'] = false;
            $result['message'] = 'Invalid authorization header';
            return $result;
        }

        $params_to_check = $this->getValuesFromParams($params);
        $secret = Tangerine365\lib\Get::sett('rest_auth_api_secret', '');
        $apiKey = Tangerine365\lib\Get::sett('rest_auth_api_key', '');

        $hash_sha1 = sha1(implode(',', $params_to_check) . ',' . $secret);
        $expected = $apiKey . ':' . $hash_sha1;

        if (!hash_equals($expected, $auth)) {
            $result['success'] = false;
            $result['message'] = 'Api Key or Secret not valid';
        }

        return $result;
    }

    /**
     * Normalize a web-relative or absolute URL for API responses:
     * strips leading dot segments (../, ./), collapses duplicate slashes,
     * converts backslashes, and prefixes the configured base URL when relative.
     */
    protected function normalizeWebUrl($url)
    {
        if (empty($url)) {
            return $url;
        }

        $url = str_replace('\\', '/', trim((string)$url));
        $url = preg_replace('#\.\./|\./#', '/', $url);
        $url = preg_replace('#(?<!:)//+#', '/', $url);

        if (preg_match('#^https?://#i', $url)) {
            return rtrim($url, '/');
        }

        $baseUrl = rtrim((string)\Tangerine365\lib\Get::sett('url'), '/');

        return $baseUrl . '/' . ltrim($url, '/');
    }

    /** Return only the web-relative path for a local or absolute asset URL. */
    protected function normalizeWebPath($url)
    {
        if (empty($url)) {
            return $url;
        }

        $url = str_replace('\\', '/', trim((string)$url));
        if (preg_match('#^https?://#i', $url)) {
            $path = parse_url($url, PHP_URL_PATH);
            $query = parse_url($url, PHP_URL_QUERY);
            $url = is_string($path) ? $path : '';
            if ($query !== null && $query !== false && $query !== '') {
                $url .= '?' . $query;
            }
        }

        $url = preg_replace('#\.\./|\./#', '/', $url);
        $url = preg_replace('#/+#', '/', $url);

        return '/' . ltrim($url, '/');
    }

    private function getValuesFromParams($params)
    {
        $params_to_check = [];
        foreach ($params as $val) {
            if (is_array($val)) {
                $values = $this->getValuesFromParams($val);
                foreach ($values as $value) {
                    $params_to_check[] = $value;
                }
            } else {
                $params_to_check[] = $val;
            }
        }

        return $params_to_check;
    }

    public function call($name, $params)
    {
        $params = $this->populateParams($params);

        // Normalize hyphens to underscores for function name
        $name = str_replace('-', '_', $name);

        if (empty($name) || !method_exists($this, $name)) {
            // REST convention: /api/<module>/<id> routes a numeric segment to index()
            if ($name !== '' && ctype_digit($name)) {
                array_unshift($params, (int)$name);
                return $this->index($params);
            }

            return [
                'success'  => false,
                'message' => 'The requested API method is not available.'
            ];
        }

        return $this->$name($params);
    }

    private function populateParams($params)
    {
        $query = $_GET;
        unset($query[_REST_PARAM_NAME], $query['auth'], $query['idst'], $query['userid']);
        $params = $this->fillParamsFrom($params, $query);
        if (stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') === 0) {
            $json = json_decode((string)$this->request->getContent(), true);
            if (is_array($json)) {
                $params = $this->fillParamsFrom($params, $json);
            }
        }
        $params = $this->fillParamsFrom($params, $_POST);
        $params = $this->checkExternalUser($params, $_POST);
        $params = $this->normalizeUsernameToUserid($params);

        return $params;
    }

    protected function normalizeUsernameToUserid($params)
    {
        if (is_array($params) && isset($params['username']) && !isset($params['userid'])) {
            $params['userid'] = $params['username'];
        }

        return $params;
    }

    public static function Execute($auth_code, $idst, $userid, $module, $function, $params)
    {
        $result = ['success' => true, 'message' => ''];
        // Normalize hyphens to underscores for class name
        $class_name = str_replace('-', '_', ucfirst(strtolower($module))) . '_API';
        $file_name = \Tangerine365\lib\Tangerine365::inc(_base_ . '/api/lib/api.' . strtolower($module) . '.php');

        // an unknown module is answered without naming the file or class looked for (it showed the server path)
        require_once _base_ . '/lib/logging/ApplicationLogger.php';
        if (!file_exists($file_name)) {
            $result['success'] = false;
            $result['message'] = 'The requested API is not available.';
            http_response_code(404);
            \ApplicationLogger::logError('API module file not found', ['stage' => 'api_execute', 'module' => (string) $module, 'file' => $file_name]);
        }
        if ($result['success']) {
            require_once $file_name;

            if (!class_exists($class_name)) {
                $result['success'] = false;
                $result['message'] = 'The requested API is not available.';
                http_response_code(404);
            \ApplicationLogger::logError('API module class not found', ['stage' => 'api_execute', 'module' => (string) $module, 'class' => $class_name]);
            }
            if ($result['success']) {
                /** @var API $api_obj */
                $api_obj = new $class_name();

                $result = $api_obj->checkAuthentication($auth_code, $idst, $userid, $module);

                if ($result['success']) {
                    $params = $api_obj->populateParams($params);
                    $result = $api_obj->call($function, $params);
                }
            }
        }

        return $result;
    }

    /**
     * Return the array of nested element into an xml format.
     *
     * @param array $arr
     *
     * @return string the xml formatted output
     */
    public static function getXML($arr)
    {
        $output = '';
        if (is_array($arr)) {
            $output .= '<?xml version="' . _XML_VERSION . '" encoding="' . _XML_ENCODING . '"?>';
            $output .= '<XMLoutput>';
            self::convert($output, $arr);
            $output .= '</XMLoutput>';
        }

        return $output;
    }

    protected static function getopentag($tagkey)
    {
        $output = '<';
        if (is_numeric($tagkey)) {
            $output .= _GENERIC_ELEMENT;
        } else {
            $output .= $tagkey;
        }
        $output .= '>';
        return $output;
    }

    protected static function getclosetag($tagkey)
    {
        $output = '</';
        if (is_numeric($tagkey)) {
            $output
                .= _GENERIC_ELEMENT;
        } else {
            $output .= $tagkey;
        }
        $output .= '>';
        return $output;
    }

    protected static function
    getstringval(&$value)
    {
        $output = '';
        if (is_bool($value)) {
            switch ($value) {
                case true:
                    $output .= 'true';
                    break;
                case false:
                    $output .= 'false';
                    break;
            }
        } else {
            $output .= $value;
        }
        return $output;
    }

    protected static function
    convert(&$out, &$data)
    {
        if (!is_array($data)) {
            return;
        }
        foreach ($data as $key => $val) {
            $out .= self::getopentag($key);
            if (is_array($val)) {
                self::convert($out, $val);
            } else {
                $out .= self::getstringval($val);
            }
            $out .= self::getclosetag($key);
        }
    }

    /**
     * Check if the params array contains information about the external user;
     * if found the idst value of the array will be overwritten with the
     * data found.
     *
     * @param <array> $params
     *
     * @return <array>
     */
    public function checkExternalUser($params, $data)
    {
        if (defined('_API_DEBUG') && _API_DEBUG) {
            file_put_contents('check_ext_user.txt', "\n\n----------------\n\n" . print_r($params, true) . ' || ' .
                print_r($data, true), FILE_APPEND);
        }

        if (!empty($data['ext_user']) && !empty($data['ext_user_type'])) {
            $pref_path = 'ext.user.' . $data['ext_user_type'];
            $pref_val = 'ext_user_' . $data['ext_user_type'] . '_' . (int)$data['ext_user'];

            $res = $this->aclManager->getUsersBySetting($pref_path, $pref_val);

            if (defined('_API_DEBUG') && _API_DEBUG) {
                file_put_contents('check_ext_user.txt', print_r($res, true), FILE_APPEND);
            }

            if (count($res) > 0) {
                $params[0] = $res[0];
                $params['idst'] = $res[0];
            } else {
                $params[0] = 0;
                $params['ext_not_found'] = true;

                // this will be useful for example for the createUser method..
                $params['ext_user'] = $data['ext_user'];
                $params['ext_user_type'] = $data['ext_user_type'];
            }
        }

        if (defined('_API_DEBUG') && _API_DEBUG) {
            file_put_contents('check_ext_user.txt', print_r($params, true), FILE_APPEND);
        }

        return $params;
    }

    public function fillParamsFrom($params, $data, $overwrite = false)
    {
        foreach ($data as $k => $val) {
            if (!isset($params[$k]) || $overwrite) {
                $params[$k] = $val;
            }
        }

        return $params;
    }
}
