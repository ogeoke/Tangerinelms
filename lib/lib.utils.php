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

defined("IN_TANGERINE365") or exit("Direct access is forbidden.");

/*
 * Utils file, basic function for the nowadays use
 *
 * In this file you can find some usefull functions fot the html generation
 * and for recovering some common ifnormation about the user, the script and
 * so on.
 * @author Fabio Pirovano <gishell@tiscali.it>
 * @version 1.0
 * @package main
 */

/*
 * docebo constant for signature
 */
define("MAX_SIGN_GAP", 3600 * 8);

use RobThree\Auth\TwoFactorAuth;

class Util
{
    protected static $_js_loaded = [];

    public static function purge($html)
    {
        return addslashes(strip_tags($html));
    }

    public static function cut($html, $max_char = 100)
    {
        $html = strip_tags($html);
        if (strlen($html) > $max_char) {
            $html = substr($html, 0, $max_char) . " ...";
        }
        return $html;
    }

    /**
     * Highlight parts of text strings with HTML tags.
     *
     * @param $string the text that will be checked for parts to highlight
     * @param $key the text to be highlighted
     * @param $classname class of the highlight <span> tag, "highlight" by default
     *
     * @return the highlighted text
     **/
    public static function highlight($string, $key, $classname = "highlight")
    {
        if ($key == "") {
            return $string;
        }

        return preg_replace(
            "/" . $key . "/i",
            '<span class="highlight">$0</span>',
            $string
        );
    }

    public static function get_css($css, $is_abspath = false, $print = false)
    {
        if (!$is_abspath) {
            $css = Tangerine365\lib\Get::tmpl_path("base") . "style/" . $css;
        }

        if ($print && function_exists("cout")) {
            cout(
                "\n\t\t" .
                '<link rel="stylesheet" type="text/css" href="' .
                $css .
                '" />',
                "page_head"
            );
        } else {
            return "\n\t\t" .
                '<link rel="stylesheet" type="text/css" href="' .
                $css .
                '" />';
        }
    }

    public static function get_js(
        $js,
        $is_abspath = false,
        $print = false,
        $type = "text/javascript",
        $defer = ""
    )
    {
        if (!$is_abspath) {
            $js = Tangerine365\lib\Get::rel_path("base") . $js;
        }
        if (empty($type)) {
            $type = "text/javascript";
        }

        // sanitize defer value (only allow 'defer' or 'async')
        $deferAttr = '';
        if (in_array(strtolower($defer), ['defer', 'async'], true)) {
            $deferAttr = ' ' . strtolower($defer);
        }

        $scriptTag =
            "\n\t\t" .
            '<script type="' .
            $type .
            '" src="' .
            $js .
            '"' .
            $deferAttr .
            '></script> ';

        if ($print && function_exists("cout")) {
            cout($scriptTag, "page_head");
        } else {
            return $scriptTag;
        }
    }

    public static function jump_to($relative_url, $anchor = "", $folder = false, $absolute_url = false)
    {
        $relative_url = trim(str_replace("&amp;", "&", $relative_url));

        $url = $relative_url;
        if (!$absolute_url) {
            $url = Tangerine365\lib\Get::abs_path($folder) . $relative_url . $anchor;
        }
        header("Location: $url");

        ob_clean();
        exit();
    }

    /**
     * able the user to download a specified file as an attachment.
     *
     * @param string $path where the files is on the server filesystem without the filename
     * @param string $filename the name of the file
     * @param string $ext the extension of the file (.txt, .jpg ...)
     * @param string $sendname the name given to the downlodable file, if not passed it will be constructed in this way:
     *                         assumed that $filename is [number]_[number]_[time]_[filename]
     *                         the file sended will have the name [filename].$ext
     */
    public static function download(
        $path,
        $filename,
        $ext = null,
        $sendname = null
    )
    {
        //empty and close buffer
        if (!(_files_ == substr($path, 0, strlen(_files_)))) {
            $path = _files_ . $path;
        }
        if ($sendname === null) {
            $sendname = implode("_", array_slice(explode("_", $filename), 3));
            if ($sendname == "") {
                $sendname = $filename;
            }
        }

        if ($ext === null || $ext === false) {
            $ext = array_pop(explode(".", $filename));
        }
        if (substr($sendname, -strlen($ext)) != $ext) {
            $sendname .= "." . $ext;
        }

        if (!file_exists($path . $filename)) {
            Util::fatal(
                "Error: the file that you are searching for no longer exists on the server.<br/>Please contact the system administrator"
            );
        }

        $db = \Tangerine365\db\DbConn::getInstance();
        $db->close();

        ob_end_clean();
        //session_write_close();
        //ini_set("output_buffering", 0);
        //Download file
        //send file length info
        header("Content-Length:" . filesize($path . $filename));
        //content type forcing dowlad
        header("Content-type: application/download; charset=utf-8\n");
        //cache control
        header("Cache-control: private");
        //sending creation time
        header("Expires: " . gmdate("D, d M Y H:i:s") . " GMT");
        //content type
        if (Tangerine365\lib\Get::scheme() === "https") {
            header("Pragma: private");
        }
        header('Content-Disposition: attachment; filename="' . $sendname . '"');
        //sending file
        $file = fopen($path . $filename, "rb");
        $i = 0;
        if (!$file) {
            return false;
        }
        while (!feof($file)) {
            $buffer = fread($file, 4096);
            echo $buffer;
            if ($i % 100 == 0) {
                $i = 0;
                @ob_end_flush();
            }
            ++$i;
        }
        fclose($file);

        //and now exit
        exit();
    }

    /**
     * Return if the page was requested in POST by the client.
     *
     * @return bool
     */
    public static function requestIsPost()
    {
        return strtoupper($_SERVER["REQUEST_METHOD"]) == "POST";
    }

    public static function generateSignature($addendum = false)
    {
        if ($addendum == false) {
            $addendum = time();
        }
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        if (!$session->has("mdsign")) {
            $session->set(
                "mdsign",
                bin2hex(random_bytes(16))
            );
            $session->set("mdsign_timestamp", time());
            $session->save();
        }
    }

    /**
     * Get the signature saved in session or generate a new signature if needed.
     *
     * @return string
     */
    public static function getSignature($for_link = false)
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        if (!$session->has("mdsign")) {
            Util::generateSignature();
        }
        if ($for_link) {
            return "authentic_request=" . $session->get("mdsign");
        }

        return $session->get("mdsign");
    }

    /**
     * Check if the signature attached to the page request is valid, user in order to detect foreigns requests.
     */
    public static function checkSignature()
    {
        //signature from a post or get
        $authentic_request = Tangerine365\lib\Get::req(
            "authentic_request",
            DOTY_STRING,
            ""
        );
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        // signature from a ajax request
        if (!$authentic_request && isset($_SERVER["HTTP_X_SIGNATURE"])) {
            $authentic_request = $_SERVER["HTTP_X_SIGNATURE"];
        }
        // signature from SAML request
        if (!$authentic_request) {
            $authentic_request = Tangerine365\lib\Get::req(
                "RelayState",
                DOTY_STRING,
                ""
            );
        }

        if (
            !$session->has("mdsign") ||
            $authentic_request !== $session->get("mdsign")
        ) {
            // Invalid request
            if (!defined("IS_AJAX")) {
                Util::jump_to(
                    Tangerine365\lib\Get::rel_path("base") .
                    "/index.php?r=" .
                    _logout_
                ); // TODO: msg 101
            }
            // Util::fatal('Security issue, the request seem invalid ! Try a new login and retry.');
        }
    }

    /**
     * Display a fatal app message.
     *
     * @param string $msg the errore message
     */
    public static function fatal($msg)
    {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }

        if (defined('IS_AJAX')) {
            $response = ['fatal' => $msg];

            require_once _base_ . '/lib/lib.json.php';
            $json = new \Services_JSON();

            exit($json->encode($response));
        } else {

            $html = '
            <div style="
                margin: 4em auto;
                text-align: center;
                width: 50%;
                padding: 14px 12px 14px 42px;
                font-weight: bold;
                font-size: 100%;
                position: relative; background: #FFFFDD;
                border: 4px solid red;
                border-radius: 6px;
                color: #333;
            ">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#c00000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="position:absolute;left:12px;top:50%;margin-top:-16px" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>' . htmlspecialchars($msg, ENT_QUOTES) . '
            </div>
        ';

            exit($html);
        }
    }

    public static function load_setting($from_table, $into_globals, $force = false)
    {
        if (isset($GLOBALS[$into_globals]) && !$force) {
            return;
        }

        $db = \Tangerine365\db\DbConn::getInstance();

        $settings = [];

        $hasTenantColumn = sql_column_exists($from_table, 'tenant_id');
        $isCloud = isCloudInstance();
        $tenantId = getCurrentTenantId();

        $customizationParams = [
            'color_primary',
            'color_primary_light',
            'color_primary_lighter',
            'color_primary_text',
            'color_secondary',
            'color_secondary_text',
            'color_footer_bg',
            'main_logo',
            'secondary_logo',
            'favicon',
            'login_page_bg',
        ];

        if ($hasTenantColumn) {
            $globalQuery = "
                    SELECT param_name, param_value, value_type
                    FROM {$from_table}
                    WHERE (tenant_id IS NULL OR tenant_id = 0)
                    AND param_load = '1'
                ";
            $globalResult = $db->query($globalQuery);
            while ($row = $db->fetch_assoc($globalResult)) {
                $settings[$row['param_name']] = self::castSetting($row['param_value'], $row['value_type']);
            }

            if ($isCloud && $tenantId) {
                $skipCustomization = !allowTenantCustomization();

                $tenantQuery = "
                    SELECT param_name, param_value, value_type
                    FROM {$from_table}
                WHERE tenant_id = {$tenantId}
                    AND param_load = '1'
                ";

                if ($skipCustomization) {
                    $escapedList = "'" . implode("','", $customizationParams) . "'";
                    $tenantQuery .= " AND param_name NOT IN ({$escapedList})";
                }

                $tenantResult = $db->query($tenantQuery);
                while ($row = $db->fetch_assoc($tenantResult)) {
                    $settings[$row['param_name']] = self::castSetting($row['param_value'], $row['value_type']);
                }
            }

        } else {
            $query = "
                SELECT param_name, param_value, value_type
                FROM {$from_table}
                WHERE param_load = '1'
            ";
            $result = $db->query($query);
            while ($row = $db->fetch_assoc($result)) {
                $settings[$row['param_name']] = self::castSetting($row['param_value'], $row['value_type']);
            }
        }

        $GLOBALS[$into_globals] = $settings;
    }

    private static function castSetting($value, $type)
    {
        switch ($type) {
            case 'int':
                return (int)$value;
            case 'enum':
                return ($value === 'on') ? 'on' : 'off';
            default:
                return $value;
        }
    }

    public static function draw_progress_bar(
        $percent,
        $show_percent = true,
        $bar_class = false,
        $fill_class = false,
        $txt_class = false,
        $text = false
    )
    {
        $res = "";

        if ($bar_class === false) {
            $bar_class = "progress_bar";
        }

        if ($fill_class === false) {
            $fill_class = "bar_fill";
        }

        if ($txt_class === false) {
            $txt_class = "bar_text";
        }

        $res .= '<div class="' . $bar_class . "\">\n";

        $res .= '<div class="' . $txt_class . "\">\n";

        if ($text !== false) {
            $res .= $text;
        } elseif ($show_percent) {
            $res .= $percent . "%";
        }

        $res .= "</div>"; // $txt_class

        if ($percent > 0) {
            $res .=
                '<div class="' .
                $fill_class .
                '" style="width:' .
                $percent .
                "%;\">&nbsp;\n";
            $res .= "</div>"; // $fill_class
        }

        $res .= "</div>"; // $bar_class

        return $res;
    }

    public static function exceed_quota(
        $file_path,
        $quota,
        $used,
        $manual_file_size = false
    )
    {
        if ($quota == 0) {
            return false;
        }

        $quota = $quota * 1024 * 1024;

        if ($manual_file_size === false) {
            $filesize = Tangerine365\lib\Get::dir_size($file_path);
        } else {
            $filesize = $manual_file_size;
        }

        return $used + $filesize > $quota;
    }

    /**
     * Returns the escaped string, only if magic quotes are off.
     *
     * @param string $str
     *
     * @return string returns the escaped string
     */
    public static function add_slashes($str)
    {
        return addslashes($str);
    }

    /**
     * Returns a string with backslashes stripped off, only if
     * magic quotes are on.
     *
     * @param string $str
     *
     * @return string returns a string with backslashes stripped off
     */
    public static function strip_slashes($str)
    {
        return $str;
    }

    public static function str_replace_once(
        $search,
        $replace,
        $subject,
        &$count = false
    )
    {
        if (strpos($subject, strval($replace)) === false) {
            if ($count === false) {
                return str_replace($search, $replace, $subject);
            } else {
                return str_replace($search, $replace, $subject, $count);
            }
        } else {
            return $subject;
        }
    }

    /**
     * unhtmlentities
     * This function convert all html entities code on rispective char
     * (from php manual).
     *
     * @param string $string the text to be converted
     *
     * @return string the converted string
     */
    public static function unhtmlentities($string)
    {
        // replace numeric entities
        $string = preg_replace(
            "~&#x([0-9a-f]+);~ei",
            'chr(hexdec("\\1"))',
            $string
        );
        $string = preg_replace("~&#([0-9]+);~e", 'chr(\\1)', $string);
        // replace literal entities
        $trans_tbl = get_html_translation_table(HTML_ENTITIES);
        $trans_tbl = array_flip($trans_tbl);

        return strtr($string, $trans_tbl);
    }

    public static function widget($widget_name, $params = null, $return = false)
    {
        ob_start();
        $widget = new Widget();
        $widget->widget($widget_name, $params);
        $my_widget = ob_get_contents();
        ob_clean();

        if (!$return) {
            cout($my_widget);
        } else {
            return $my_widget;
        }
    }

    public function array_validate(&$arr, $type)
    {
        if (!is_array($arr)) {
            return false;
        }
        for ($i = 0, $iMax = count($arr); $i < $iMax; ++$i) {
            switch ($type) {
                case DOTY_INT:
                    $arr[$i] = (int)$arr[$i];
                    break;
                case DOTY_STRING:
                    $arr[$i] = (string)$arr[$i];
                    break;
            }
        }

        return true;
    }

    public static function getIsAjaxRequest()
    {
        return isset($_SERVER["HTTP_X_REQUESTED_WITH"]) &&
            strtolower($_SERVER["HTTP_X_REQUESTED_WITH"]) == "xmlhttprequest";
    }

    public function objectToArray($object)
    {
        return is_object($object) ? get_object_vars($object) : false;
    }

    public function arrayToObject($array)
    {
        return is_array($array) ? (object)$array : false;
    }

    /**
     * Used to replace serialize PHP function. (Vunerability FIX).
     *
     * @param mixed $string
     *
     * @return string
     */
    public static function serialize($string)
    {
        return \Tangerine365\lib\Serializer\Tangerine365Serializer::getInstance()->serialize(
            $string,
            "json"
        );
    }

    /**
     * Used to replace unserialize PHP function. (Vunerability FIX).
     *
     * @param $string
     *
     * @return array
     */
    public static function unserialize($string)
    {
        return json_decode($string, true);
    }

    public static function array_column(
        array $input,
              $columnKey,
              $indexKey = null
    )
    {
        $array = [];
        foreach ($input as $value) {
            if (!array_key_exists($columnKey, $value)) {
                return false;
            }
            if (is_null($indexKey)) {
                $array[] = $value[$columnKey];
            } else {
                if (!array_key_exists($indexKey, $value)) {
                    return false;
                }
                if (!is_scalar($value[$indexKey])) {
                    return false;
                }
                $array[$value[$indexKey]] = $value[$columnKey];
            }
        }

        return $array;
    }

    public static function config($path, $plugin = null)
    {
        if (!preg_match("/^[a-z0-9_.]+$/i", $path)) {
            throw new Exception(
                "Config path not regularly expressed:use only chars and dots"
            );
        }

        $pathParts = explode(".", $path);

        $base = _base_ . "/config/";
        if ($plugin) {
            $base = _base_ . "/plugins/" . $plugin . "/Features/config/";
        }

        $configFile = $base . array_shift($pathParts) . ".php";

        if (!file_exists($configFile)) {
            throw new Exception('Config file $configFile not existing');
        }
        $configResult = include $configFile;

        foreach ($pathParts as $index) {
            $configResult =
                is_array($configResult) &&
                array_key_exists($index, $configResult)
                    ? $configResult[$index]
                    : null;
        }

        return $configResult;
    }
}

class UIFeedback
{
    public static function info($message_text, $return = false)
    {
        Notification::success($message_text);
        return '';
    }

    public static function notice($message_text, $return = false)
    {
        Notification::success($message_text);
        return '';
    }

    public static function error($message_text, $return = false)
    {
        Notification::error($message_text);
        return '';
    }

    public static function pinfo($message_text)
    {
        Notification::info($message_text);
        return '';
    }

    public static function pnotice($message_text)
    {
        Notification::success($message_text);
        return '';
    }

    public static function perror($message_text)
    {
        Notification::error($message_text);
        return '';
    }
}

/**
 * Returns the site base url of a website that means the full website
 * url without the platform-specific folder
 * example: browsing "www.mysite.com/test/appCore" you'll get
 * "www.mysite.com/test".
 */
function getSiteBaseUrl()
{
    $current_pl = Tangerine365\lib\Get::cur_plat();
    $url = substr(getPLSetting($current_pl, "url"), 0, -1);

    $search = str_replace("\\", "/", $GLOBALS["where_" . $current_pl]);
    $cut_from = strrpos($search, "/");
    $search = substr($search, $cut_from);
    $search = str_replace("/", "\/", $search);
    $base_url = preg_replace("/" . $search . "/i", "", $url);

    return $base_url;
}

/**
 * Replaces any {site_base_url} tag with the
 * base url of the website. (see the getSiteBaseUrl function).
 */
function fillSiteBaseUrlTag($text)
{
    $res = str_replace("{site_base_url}", getSiteBaseUrl(), $text);

    return $res;
}

/**
 * Replaces any site base url (see the getSiteBaseUrl function)
 * with the {site_base_url} tag.
 * example: www.mysite.com/test/appCore -> {site_base_url}/appCore.
 */
function putSiteBaseUrlTag($text)
{
    $base_url = getSiteBaseUrl();
    $text = str_replace($base_url, "{site_base_url}", $text);

    return $text;
}

/**
 * Return a specific setting from a platform.
 *
 * @param string $platform the code of the platform
 * @param string $param_name the name of the value
 * @param string $default the default value to return if noone is found
 *
 * @return mixed the param required
 */
function getPLSetting($platform, $param_name, $default = false)
{
    require_once _base_ . "/lib/lib.platform.php";
    $pl_man = &PlatformManager::CreateInstance();

    $res = $default;
    if ($pl_man->isLoaded($platform)) {
        /*
        if(!defined("LMS")) Util::load_setting(Tangerine365\lib\Get::cfg('prefix_lms').'_setting', 'lms');
        elseif(!defined("CMS")) Util::load_setting(Tangerine365\lib\Get::cfg('prefix_cms').'_setting', 'cms');
        elseif(!defined("SCS")) Util::load_setting(Tangerine365\lib\Get::cfg('prefix_scs').'_setting', 'scs');
        */
        $res = Tangerine365\lib\Get::sett($param_name);
    }

    return $res;
}

/**
 * Add a css file in the page head.
 *
 * @param string $name
 * @param string $platform
 * @param string $folder
 * @param string $add_start
 *
 * @return void
 */
function addCss($name, $platform = false, $folder = false, $add_start = false)
{
    if (!isset($GLOBALS["page"])) {
        return;
    }
    if ($platform === false) {
        $platform = Tangerine365\lib\Get::cur_plat();
    }

    $clean_name = getCleanTitle($name);
    $clean_folder = $folder !== false ? "_" . getCleanTitle($folder) : "";
    $css_id = $platform . $clean_folder . "_" . $clean_name;

    if (!isset($GLOBALS["_css_cache"])) {
        $GLOBALS["_css_cache"] = [];
    }

    if (!in_array($css_id, $GLOBALS["_css_cache"])) {
        $GLOBALS["_css_cache"][] = $css_id;

        $css =
            Tangerine365\lib\Get::tmpl_path($platform) .
            "style" .
            ($folder !== false ? $folder : "") .
            "/" .
            $name .
            ".css";

        $code =
            '<link href="' .
            $css .
            "\" rel=\"stylesheet\" type=\"text/css\" />\n";

        if (isset($GLOBALS["page"])) {
            if (!$add_start) {
                $GLOBALS["page"]->add($code, "page_head");
            } else {
                $GLOBALS["page"]->addStart($code, "page_head");
            }
        }
    }
}

function addCss2($path, $name)
{
    if (!isset($GLOBALS["page"])) {
        return;
    }
    if (!isset($GLOBALS["_css_cache"])) {
        $GLOBALS["_css_cache"] = [];
    }
    if (!in_array($path . $name, $GLOBALS["_css_cache"])) {
        $GLOBALS["_css_cache"][] = $path . $name;
        $GLOBALS["page"]->add(
            '<link href="' .
            _deeppath_ .
            $path .
            $name .
            '" rel="stylesheet" type="text/css" />' .
            "\n",
            "page_head"
        );
    }
}

/**
 * Add a js file in the page head.
 *
 * @param string $path the relative path to the js file
 * @param string $name the name of the file with the extension .js included i.e. "functions.js"
 */
function addJs($path, $name)
{
    if (!isset($GLOBALS["page"])) {
        return;
    }
    if (!isset($GLOBALS["_js_cache"])) {
        $GLOBALS["_js_cache"] = [];
    }
    if (!in_array($path . $name, $GLOBALS["_js_cache"])) {
        $GLOBALS["_js_cache"][] = $path . $name;
        $GLOBALS["page"]->add(
            '<script type="text/javascript" src="' .
            _deeppath_ .
            $path .
            $name .
            '"></script>' .
            "\n",
            "page_head"
        );
    }
}

/**
 * @param string $txt the string we want to remove accents from
 *
 * @return string the original text with all the accents removed
 *
 * @author Giovanni Derks <virtualdarkness[AT]gmail-com>
 */
function removeAccents($txt)
{
    $res = $txt;

    $res = preg_replace('/[\\xC0..\\xC5]/u', "A", $res);
    $res = preg_replace('/[\\xE7]/u', "c", $res); // ç
    $res = preg_replace('/[\\xC8..\\xCB]/u', "E", $res);
    $res = preg_replace('/[\\xCC..\\xCF]/u', "I", $res);
    $res = preg_replace('/[\\xD1\\xF1]/u', "n", $res); //ñ
    $res = preg_replace('/[\\xD2..\\xD6]/u', "O", $res);
    $res = preg_replace('/[\\xD9..\\xDC]/u', "U", $res);
    $res = preg_replace('/[\\xE0..\\xE5]/u', "a", $res);
    $res = preg_replace('/[\\xE8..\\xEB]/u', "e", $res);
    $res = preg_replace('/[\\xEC..\\xEF]/u', "i", $res);
    $res = preg_replace('/[\\xF2..\\xF6]/u', "o", $res);
    $res = preg_replace('/[\\xF9..\\xFC]/u', "u", $res);

    return $res;
}

/**
 * @param string $title the title we want to clean up
 * @param mixed $max_lengthth the max length of the resulting string; if FALSE
 *                             is passed then length is unlimited
 *
 * @return string the cleaned up title; removes all spaces and characters that doesn't
 *                looks, for example, in a web url
 *
 * @author Giovanni Derks <virtualdarkness[AT]gmail-com>
 */
function getCleanTitle($title, $max_length = false)
{
    $to_underscore = [" ", "/", "\\", "-", ".", "'", ":"];

    $to_null = ["&lt;", "&gt;", ",", ";"];
    for ($i = 33; $i < 48; ++$i) {
        $chr = chr($i);
        if (!in_array($chr, $to_underscore)) {
            $to_null[] = $chr;
        }
    }
    for ($i = 123; $i < 256; ++$i) {
        $chr = chr($i);
        if (!in_array($chr, $to_underscore)) {
            $to_null[] = $chr;
        }
    }

    $res = trim($title);
    $res = removeAccents($res);

    $res = preg_replace("/&#(.);/", "_", $res);
    $res = preg_replace("/&(.)grave/", '$1', $res);
    $res = preg_replace("/&(.)acute/", '$1', $res);

    $res = str_replace($to_underscore, "_", $res);
    $res = str_replace($to_null, "", $res);

    $res = preg_replace("/_+/", "_", $res);

    $res = rawurlencode($res);

    if ($max_length !== false && strlen($res) > $max_length) {
        $res = substr($res, 0, $max_length);
    }

    $res = trim($res, "_%-");

    return $res;
}

function importVar($var, $cast_int = false, $default_value = "")
{
    if ($cast_int) {
        return Tangerine365\lib\Get::req($var, DOTY_INT, $default_value);
    }

    return Tangerine365\lib\Get::req($var, DOTY_MIXED, $default_value);
}

function fromDatetimeToTimestamp($datetime)
{
    $timestamp = "";
    if ($datetime == "") {
        return $timestamp;
    }

    // mktime ( int hour, int minute, int second, int month, int day, int year [, int is_dst])
    // 0123-56-89 12-45-78

    if (strlen($datetime) < 11) {
        $timestamp = mktime(
            0,
            0,
            0,
            substr($datetime, 5, 2),
            substr($datetime, 8, 2),
            substr($datetime, 0, 4)
        );
    } else {
        $timestamp = mktime(
            substr($datetime, 11, 2),
            substr($datetime, 14, 2),
            substr($datetime, 17, 2),
            substr($datetime, 5, 2),
            substr($datetime, 8, 2),
            substr($datetime, 0, 4)
        );
    }

    return $timestamp;
}

function createDateDistance(
    $date,
    $m_name = false,
    $on_over_return_date = false
)
{
    $year = substr($date, 0, 4);
    $month = substr($date, 5, 2);
    $day = substr($date, 8, 2);

    $hour = substr($date, 11, 2);
    $minute = substr($date, 14, 2);
    $second = substr($date, 17, 2);

    $distance = time() - mktime($hour, $minute, $second, $month, $day, $year);
    //second -> minutes
    $distance = (int)($distance / 60);
    // < 1 hour print minutes
    if ($distance >= 0 && $distance < 60) {
        return $distance . " " . Lang::t("_MINUTES", $m_name);
    }

    //minutes -> hour
    $distance = (int)($distance / 60);
    if ($distance >= 0 && $distance < 48) {
        return $distance . " " . Lang::t("_HOURS", $m_name);
    }

    //hour -> day
    $distance = (int)($distance / 24);
    if ($distance >= 0 && $distance < 30) {
        return $distance . " " . Lang::t("_DAYS", $m_name);
    }

    //echo > 1 month
    if ($on_over_return_date) {
        return Format::date($date, "date");
    }

    return Lang::t("_ONEMONTH", $m_name);
}

/**
 * @param string $str our original string
 * @param string $len the lenght of the resulting string
 *
 * @return string example: leadingZero("2", 3) => "002"
 * @author Giovanni Derks <virtualdarkness[AT]gmail-com>
 *
 */
function leadingZero($str, $len)
{
    $zero_to_add = $len - strlen($str);
    if ($zero_to_add > 0) {
        $res = str_repeat("0", $zero_to_add) . $str;
    } else {
        $res = $str;
    }

    return $res;
}

/**
 * @return array contains the html translation charset
 **/
function &getTranslateTable()
{
    $table = get_html_translation_table(HTML_ENTITIES);
    //unset this for html code posted by html text editor
    unset($table[" "]);
    unset($table["&"]);
    unset($table['"']);
    unset($table["<"]);
    unset($table[">"]);

    return $table;
}

/**
 * function translateChr
 *    Do html charset translation.
 *
 * @param $text string text that will be translated
 * @param &$translate_tabel string array that contain the charset substitution rule usualy return by getTranslateTable()
 * @param $reverse bool is true flip the translate_table array
 *
 * @return string translated text
 **/
function translateChr(&$text, &$translate_table, $reverse = false)
{
    if (!is_array($translate_table)) {
        return $text;
    }
    if (!isset($GLOBALS["is_utf"])) {
        $GLOBALS["is_utf"] =
            strpos(Lang::charset(), "utf-8") === false ? false : true;
    }

    if ($GLOBALS["is_utf"] === false) {
        if ($reverse) {
            $translate_table = array_flip($translate_table);
        }

        return str_replace(
            $translate_table,
            array_keys($translate_table),
            $text
        );
    } else {
        return $text;
    }
}

/**
 * @param string $text the result identifier it must be (err_'int' or ok_'int'),
 *                     this function search for the specified _RESULT_'int' as constant to use for message diaply
 *
 * @return string with the html
 */
function guiResultStatus(&$lang, $text)
{
    $numeric_code = substr($text, strrpos($text, "_") + 1);

    if (strpos($text, "ok") !== false) {
        if (!defined("_SUCCESS_" . $numeric_code)) {
            return getResultUi("_SUCCESS_" . $numeric_code);
        } else {
            return getResultUi(
                $lang->def(constant("_SUCCESS_" . $numeric_code))
            );
        }
    } elseif (strpos($text, "err") !== false) {
        if (!defined("_FAIL_" . $numeric_code)) {
            return getErrorUi("_FAIL_" . $numeric_code);
        } else {
            return getErrorUi($lang->def(constant("_FAIL_" . $numeric_code)));
        }
    }
}

/**
 * function highlightText
 *    Highlight parts of text strings with HTML tags.
 *
 * @param $string string text that will be checked for parts to highlight
 * @param $key string text to be highlighted
 * @param $classname string of the highlight <span> tag, "highlight" by default
 *
 * @return string highlighted text
 **/
function highlightText($string, $key, $classname = "highlight")
{
    //return str_ireplace($key, '<span class="highlight">'.$key.'</span>', $string); //str_ireplace is php5 only
    if ($key == "") {
        return $string;
    }

    return preg_replace(
        "/" . $key . "/i",
        '<span class="highlight">$0</span>',
        $string
    );
}

/**
 * function formatUpgradeClass
 *    format the class for upgrade in the right passed string.
 *
 * @param string $classPath whole path of a class
 * @param string $prefix prefix that should be pre or post
 *
 * @return string
 **/
function formatUpgradeClass(string $classPath, string $prefix = "post"): string
{
    return ucfirst($prefix) .
        (new \ReflectionClass($classPath))->getShortName();
}

/**
 * function recursiveRmdir
 *    remove directory and all its content recursively.
 *
 * @param string $dir
 *
 * @return void
 **/
function recursiveRmdir($dir)
{
    if (is_dir($dir)) {
        $objects = scandir($dir);
        foreach ($objects as $object) {
            if ($object != "." && $object != "..") {
                if (is_dir($dir . "/" . $object)) {
                    recursiveRmdir($dir . "/" . $object);
                } else {
                    unlink($dir . "/" . $object);
                }
            }
        }
        rmdir($dir);
    }
}

function doDebug($text)
{
    if (Tangerine365\lib\Get::sett("do_debug") == "on") {
    }
}

function errorCommunication($text)
{
    doDebug($text);
}

function logDebugData($data, $title = "", $die = false, $userid = null)
{
    $currentUserId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();

    if (!empty($userid) && $userid != $currentUserId) {
        return false;
    }

    // Construct the log title.
    $logTitle = "DEBUG-LOG";
    if (!empty($title)) {
        $logTitle .= ":::$title";
    }

    // Start the debug output container.
    echo '<div class="debug-container" style="border: 1px solid #ccc; padding: 10px; margin-top: 70px;">';
    echo '<pre class="debugger">';

    // Print the backtrace with the specified depth.
    debug_print_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1);

    // Print the log title.
    echo $logTitle . "<br>";

    // Print the data using print_r.
    var_dump($data);

    echo "</pre>";
    echo "</div>";

    if ($die) {
        // Terminate script execution if 'die' option is set.
        die();
    }

    return 1;
}

function convertToMssqlDateFormat($format)
{
    $search = ["%d", "%m", "%Y", "%y", "%H", "%I", "%M", "%S", "%P"];
    $replace = ["dd", "MM", "yyyy", "yy", "HH", "hh", "mm", "ss", "tt"];
    return str_replace($search, $replace, $format);
}

function getSpecialUsersArray()
{
    return ["admin", "zercom", "admin2"];
}

function getProfileModifyUrl()
{
    if (
        Tangerine365\lib\Get::sett("profile_modify") == "redirect" &&
        Tangerine365\lib\Get::sett("profile_modify_url")
    ) {
        return Tangerine365\lib\Get::sett("profile_modify_url");
    } elseif (Tangerine365\lib\Get::sett("profile_modify") != "disallow") {
        return "index.php?r=lms/profile/show";
    } else {
        return "";
    }
}

function getSpecialUsersMenu()
{
    return ["_DOMAIN_CONFIG", "_LICENSE_MANAGER"];
}

function getHiddenMenuItems()
{
    $hidden = ["_TRANSACTION"];
    if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
        $hidden[] = '_MOBILE_APP_SETTINGS';
    }
    if (is1Gov()) {
        $hidden[] = '_MANAGEMENT_COMMUNICATION'; // Contents > Communications
        $hidden[] = '_CONTEST'; // Contents > Contests
    }
    return $hidden;
}

function isSpecialUser($userid = null)
{
    $cur_userid = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserId();
    $special_users_array = getSpecialUsersArray();
    if (!empty($userid)) {
        $cur_userid = $userid;
    }

    $aclman = \Tangerine365\lib\Tangerine365::getAclManager();
    $cur_userid = $aclman->relativeId($cur_userid);
    return in_array($cur_userid, $special_users_array);
}

/**
 * The control that switches between the two views of the same signed-in user (no new session, no identity change).
 * Admin area -> Learner View; learner area -> Admin Area, offered only to administrators (the admin area itself still
 * enforces its own permissions). Returns null when there is nothing to offer, e.g. an ordinary learner.
 *
 * @return array{label:string,menu:string,icon:string,menuIcon:string,url:string,target:string}|null
 */
function getViewSwitch(): ?array
{
    if (!isAdmin()) {
        return null;
    }

    $multiTier = isMultiTier();
    $userId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserId();
    if (defined('CORE')) {
        $home = $GLOBALS['where_lms_relative'];
        if ($multiTier) {
            $sso = generateSSO(['username' => $userId, 'url' => getAppUrl()]);
            $home = !empty($sso['sso_url']) ? $sso['sso_url'] : $home;
        }

        return ['label' => 'Learner View', 'menu' => 'Switch to Learner View', 'icon' => 'user', 'menuIcon' => 'house', 'url' => $home, 'target' => $multiTier ? '_blank' : ''];
    }

    if ($multiTier) {
        $sso = generateSSO(['username' => $userId, 'url' => getAdminUrl()]);
        $adminUrl = !empty($sso['sso_url']) ? $sso['sso_url'] : getAdminUrl();
        if (empty($adminUrl)) {
            return null;
        }

        return ['label' => 'Admin Area', 'menu' => 'Switch to Admin View', 'icon' => 'settings', 'menuIcon' => 'settings', 'url' => $adminUrl, 'target' => '_blank'];
    }

    return ['label' => 'Admin Area', 'menu' => 'Switch to Admin View', 'icon' => 'settings', 'menuIcon' => 'settings', 'url' => \Tangerine365\lib\Get::rel_path('adm'), 'target' => ''];
}

function isSuperAdmin()
{
    $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
    return $currentUser->getUserLevelId() == ADMIN_GROUP_GODADMIN;
}

// the platform's own Super Administrator, not a superadmin bound to a tenant
function isBaseSuperAdmin(): bool
{
    return isSuperAdmin() && !\Tangerine365\lib\Tangerine365User::getCurrentUser()->isTenantUser();
}

function isAdmin()
{
    $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();

    return in_array($currentUser->getUserLevelId(), [ADMIN_GROUP_ADMIN, ADMIN_GROUP_GODADMIN]);
}

function logError($parsed_query, $exception = null)
{
    $current_datetime = date("Y-m-d H:i:s");

    $caller_info = debug_backtrace()[1];
    $file = $caller_info["file"];
    $line = $caller_info["line"];

    $error_message = "\n\nDate: " . $current_datetime . "\n";
    $error_message .= "File: " . $file . " (Line: " . $line . ")\n";
    $error_message .=
        "Parsed Query: " .
        (is_array($parsed_query)
            ? json_encode($parsed_query)
            : $parsed_query) .
        "\n";

    if ($exception) {
        $error_message .= "Exception: " . $exception->getMessage() . "\n";
        $error_message .= "Trace: " . $exception->getTraceAsString() . "\n";
    }

    $log_file = _base_ . "/sql-error.log";

    file_put_contents($log_file, $error_message, FILE_APPEND);
    // Also write structured error log (best-effort)
    try {
        require_once _base_ . '/lib/logging/ApplicationLogger.php';
        ApplicationLogger::logError(trim($parsed_query), [
            'file' => $file,
            'line' => $line,
            'exception' => $exception,
        ]);
    } catch (\Throwable $_) {
        // ignore
    }
}

function filterAssociativeRecords($resultSet)
{
    if (!is_array($resultSet) || empty($resultSet)) {
        return [];
    }

    return array_filter(
        $resultSet,
        function ($key) {
            return !is_numeric($key);
        },
        ARRAY_FILTER_USE_KEY
    );
}

function getUpdatedKeys($oldData, $newData)
{
    $updatedKeys = [];
    foreach ($oldData as $key => $value) {
        if (array_key_exists($key, $newData) && $newData[$key] !== $value) {
            $updatedKeys[] = $key;
        }
    }
    return $updatedKeys;
}

function searchStringFromDB($searchTerm)
{
    if (empty($searchTerm)) {
        return;
    }

    // Query to get a list of all tables
    $tablesQuery = "SELECT table_name FROM information_schema.tables";

    // Execute the query
    $tablesResult = sql_query($tablesQuery);

    if ($tablesResult && sql_num_rows($tablesResult) > 0) {
        // Loop through each table
        while ($tableRow = sql_fetch_assoc($tablesResult)) {
            $tableName = $tableRow["table_name"];

            // Query to get a list of all columns in the current table
            $columnsQuery = "SELECT column_name FROM information_schema.columns WHERE table_name = '{$tableName}'";

            // Execute the query
            $columnsResult = sql_query($columnsQuery);

            if (sql_num_rows($columnsResult) > 0) {
                // Loop through each column
                while ($columnRow = sql_fetch_assoc($columnsResult)) {
                    $columnName = $columnRow["column_name"];

                    // Query to search for the search term in the current column
                    $searchQuery = "SELECT * FROM {$tableName} WHERE {$columnName} = '{$searchTerm}'";

                    // Execute the query
                    $searchResult = sql_query($searchQuery);

                    if (sql_num_rows($searchResult) > 0) {
                        // Output the results
                        echo "Found in table '{$tableName}', column '{$columnName}':<br>";
                        while ($row = sql_fetch_assoc($searchResult)) {
                            echo "<pre>" . print_r($row, true) . "</pre>";
                        }
                        echo "<br>";
                    }
                }
            }
        }
    } else {
        echo "No tables found.";
    }
}

function normalize_utf8($str)
{
    $str = trim($str);
    $converted = $str;
    $detected = 'UTF-8';

    if (!mb_check_encoding($str, 'UTF-8')) {
        $encodings = ['Windows-1252', 'ISO-8859-1', 'ASCII'];
        $detected = mb_detect_encoding($str, $encodings, true);

        if ($detected) {
            $converted = mb_convert_encoding($str, 'UTF-8', $detected);
        } else {
            $converted = mb_convert_encoding($str, 'UTF-8', 'Windows-1252');
        }
    }

    return $converted;
}


function sanitizeData($str)
{
    $db = \Tangerine365\db\DbConn::getInstance();
    $dbDriver = getDatabaseDriver();

    if (empty($str)) {
        return $str;
    }

    $str = normalize_utf8($str);

    try {
        switch ($dbDriver) {
            case 'mssql':
                return $db->real_escape_string(stripslashes($str));
            case 'mysqli':
                // input is already addslashes()d by FilterInput: undo it, then escape once
                return $db->real_escape_string(stripslashes($str));
            default:
                return $str;
        }
    } catch (\Throwable $e) {
        return '';
    }
}

function validateInvoice()
{
    $data = file_get_contents(
        "https://lmsmanager.tangerine365.com/api/invoice/WBP7742/check-billing-date"
    );
    $data = json_decode($data, true);
    echo $data["html"];
}

class EnvUtil
{
    private static $envCache = [];
    private static $fileTimestamps = [];

    public static function parseEnv($filePath)
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return [];
        }

        $fileModifiedTime = filemtime($filePath);

        // Check if cached data exists and the file hasn't changed
        if (
            isset(self::$envCache[$filePath]) &&
            self::$fileTimestamps[$filePath] === $fileModifiedTime
        ) {
            return self::$envCache[$filePath];
        }

        $data = [];
        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        foreach ($lines as $line) {
            $line = trim($line);

            // Ignore comments and invalid lines
            if (
                $line === "" ||
                strpos($line, "#") === 0 ||
                strpos($line, "=") === false
            ) {
                continue;
            }

            list($key, $value) = explode("=", $line, 2);
            $key = trim($key);

            // A quoted value is what is between its quotes, and a # after whitespace starts a comment
            // (KEY='value' # comment, KEY=value # comment, KEY=   # comment). A # with no space before it is kept:
            // COLOR_PRIMARY=#3E5A2B. A value that must contain " #" has to be quoted.
            if (preg_match('/^([\'"])(.*?)\1(?:\s+#.*)?$/', trim($value), $quoted)) {
                $value = $quoted[2];
            } else {
                $value = trim(preg_replace('/\s+#.*$/', '', $value));
            }

            // Convert values
            if (is_numeric($value)) {
                $value =
                    strpos($value, ".") !== false
                        ? (float)$value
                        : (int)$value;
            } elseif (in_array(strtolower($value), ["true", "false"], true)) {
                $value = strtolower($value) === "true";
            }

            $data[$key] = $value;
        }

        // Update cache and file modification timestamp
        self::$envCache[$filePath] = $data;
        self::$fileTimestamps[$filePath] = $fileModifiedTime;

        return $data;
    }

    public static function getEnv($key, $filePath = null)
    {
        if (!$key) {
            return false;
        }

        $filePath = $filePath ?: realpath(__DIR__ . "/../.env");
        $envData = self::parseEnv($filePath);

        $value = $envData[$key] ?? false;
        if (is_string($value) && strpos($value, 'enc:v1:') === 0) {
            // Encrypted secret (see lib/lib.configsecret.php)
            require_once __DIR__ . '/lib.configsecret.php';
            $value = ConfigSecret::decrypt($value);
        }

        return $value;
    }

    /**
     * Guided tour library: 'driver' (Driver.js, the default) or 'enjoyhint', from TOUR_DRIVER.
     * Any other value falls back to the default.
     */
    public static function getTourDriver(): string
    {
        $value = strtolower(trim((string) self::getEnv('TOUR_DRIVER')));

        return $value === 'enjoyhint' ? 'enjoyhint' : 'driver';
    }

    /**
     * Read an environment flag using an explicit, safe boolean vocabulary.
     * Missing and invalid values return the supplied default.
     */
    public static function getBool($key, $default = false, $filePath = null): bool
    {
        $value = self::getEnv($key, $filePath);

        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) && ($value === 0 || $value === 1)) {
            return $value === 1;
        }

        if (!is_string($value)) {
            return (bool) $default;
        }

        $normalized = strtolower(trim($value));
        if (in_array($normalized, ['true', '1', 'yes', 'on'], true)) {
            return true;
        }
        if (in_array($normalized, ['false', '0', 'no', 'off'], true)) {
            return false;
        }

        return (bool) $default;
    }
}

class Validator
{
    public static function validateText($text)
    {
        $text = trim($text);
        return preg_match('/^[\w\s-]+$/u', $text);
    }

    /**
     * Allowed characters per kind of plain (non rich text) field.
     * Rich text / WYSIWYG fields are deliberately not covered: they exist to hold any character.
     */
    private const FIELD_PATTERNS = [
        // given names and surnames: letters in any script, space, apostrophe, dot, hyphen (O'Neil, Jean-Luc)
        'person_name' => "/^[\p{L}\p{M}][\p{L}\p{M}' .-]*$/u",
        // usernames: letters, digits, the separators of e-mail style ids and the tenant / prefix
        'username' => '/^[\p{L}\p{M}\p{N}._@\/-]+$/u',
        'phone' => '/^[0-9]{4,20}$/',
        // short codes: letters, digits, dot, underscore, hyphen, slash and space (TRN 101)
        'code' => '/^[\p{L}\p{N} ._\/-]+$/u',
        // titles and labels: letters, digits, space and everyday punctuation only
        'label' => "/^[\p{L}\p{M}\p{N} _.,:;'()&\/+-]+$/u",
        // free plain text (descriptions, messages): anything but markup brackets and control characters
        'plain_text' => '/^[^<>\x00-\x08\x0B\x0C\x0E-\x1F]*$/u',
    ];

    /** True when a plain text field only uses the characters its kind allows; empty is left to required checks. */
    public static function isValidField($value, string $kind): bool
    {
        // request data arrives slash-escaped and entity-encoded by FilterInput; check what the user typed
        $value = trim(html_entity_decode(stripslashes((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return $value === '' || preg_match(self::FIELD_PATTERNS[$kind], $value) === 1;
    }

    /**
     * Let these request fields hold markup when the controller that rendered them saves them: rich text
     * editors and the few settings that store HTML. Every other posted field is refused if it contains
     * < or > (Boot::rejectMarkupInPlainFields). Kept in the session, so a client cannot widen it.
     * In a name, [] matches any numeric index and * matches any text (faq_items[][answer], kr_content_*).
     */
    public static function allowMarkup(string ...$names): void
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $allowed = $session->get('markup_fields', []);
        // the page that renders the field, and the module its form posts to when that is another one
        // (a learning object's editor is shown in modname=storage but posts to modname=htmlpage, faq, ...)
        foreach (array_unique(array_filter([self::requestScope(), self::$formScope])) as $scope) {
            $allowed[$scope] = array_values(array_unique(array_merge($allowed[$scope] ?? [], $names)));
        }
        $session->set('markup_fields', $allowed);
        $session->save();
    }

    /** True when allowMarkup() registered this posted field for the current controller. */
    public static function markupAllowed(string $field): bool
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $field = preg_replace('/\[\d+\]/', '[]', $field);
        foreach ($session->get('markup_fields', [])[self::requestScope()] ?? [] as $name) {
            $pattern = str_replace('\*', '.*', preg_quote(preg_replace('/\[\d+\]/', '[]', $name), '/'));
            if (preg_match('/^' . $pattern . '$/', $field) === 1) {
                return true;
            }
        }

        return false;
    }

    /** The scope the form being rendered posts to (set by Form::openForm, cleared by Form::closeForm). */
    private static ?string $formScope = null;

    /** Form::openForm: remember where this form posts, so its rich text fields are allowed there too. */
    public static function setFormAction(?string $action): void
    {
        self::$formScope = null;
        $action = html_entity_decode(trim((string) $action), ENT_QUOTES);
        if ($action === '' || $action[0] === '#') {
            return; // posts back to this page: the request scope already covers it
        }
        $params = [];
        parse_str((string) parse_url($action, PHP_URL_QUERY), $params);
        self::$formScope = self::scopeOf($params, basename((string) parse_url($action, PHP_URL_PATH)));
    }

    /** The controller (r=platform/mvc) or legacy module (modname) of this request: a form is rendered and saved within one. */
    private static function requestScope(): string
    {
        return self::scopeOf($_GET + $_POST, basename($_SERVER['SCRIPT_NAME'] ?? ''));
    }

    private static function scopeOf(array $params, string $script): string
    {
        $route = is_string($params['r'] ?? null) ? $params['r'] : '';
        if ($route !== '') {
            return strtolower(implode('/', array_slice(explode('/', $route), 0, 2)));
        }

        return 'modname:' . strtolower(is_string($params['modname'] ?? null) ? $params['modname'] : $script);
    }

    /** With the rejected $value, the message also names the characters that were refused (users rarely spot them). */
    public static function fieldError(string $label, string $kind, $value = null): string
    {
        $found = '';
        if ($value !== null && $kind !== 'person_name') { // person_name's rule depends on position, not per character
            $value = trim(html_entity_decode(stripslashes((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $bad = array_unique(array_filter(preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY), static function ($ch) use ($kind) {
                return preg_match(self::FIELD_PATTERNS[$kind], $ch) !== 1;
            }));
            if ($bad) {
                $found = ' (found: ' . implode(' ', array_map(static function ($ch) {
                    return $ch === ' ' ? 'space' : '"' . htmlspecialchars($ch, ENT_QUOTES, 'UTF-8') . '"';
                }, $bad)) . ')';
            }
        }

        $allowed = [
            'person_name' => 'letters, spaces, apostrophes, dots and hyphens',
            'username' => 'letters, numbers, dots, underscores, hyphens, @ and /',
            'phone' => 'digits (4 to 20)',
            'code' => 'letters, numbers, spaces, dots, underscores, hyphens and slashes',
            'label' => 'letters, numbers, spaces and the punctuation . , : ; \' ( ) & / + - _',
            'plain_text' => 'any text except < and >',
        ];

        return $label . ' contains characters that are not allowed' . $found . '. Use only ' . $allowed[$kind] . '.';
    }

    public static function validateNumber($input)
    {
        $input = filter_var($input, FILTER_SANITIZE_NUMBER_INT);

        if (filter_var($input, FILTER_VALIDATE_INT) === false) {
            return false;
        }

        return $input;
    }

    /**
     * Why a support request must not be emailed, or null when it may be. The forms check this in the browser only, so
     * every handler calls it before sending. $required is label => value; markup, entities and invisible characters
     * alone count as blank. Pass $email only where the form asks for one.
     */
    public static function supportRequestError(array $required, $email = null): ?string
    {
        foreach ($required as $label => $value) {
            $text = is_string($value) ? strip_tags(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
            if ((string) preg_replace('/[\s\p{Z}\p{C}]+/u', '', $text) === '') {
                return $label . ' is required';
            }
        }

        return $email === null || self::validateEmail($email) ? null : 'Please enter a valid email';
    }

    public static function validateEmail($email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function sanitizeInput($input): string
    {
        return addslashes(htmlentities(trim($input), ENT_QUOTES, "UTF-8"));
    }

    // Method to check if input is safe from SQL injection
    public static function isSafeInput($input)
    {
        $patterns = [
            "/\b(SELECT|UPDATE|DELETE|INSERT|DROP|ALTER|CREATE|TRUNCATE|RENAME|SHOW|GRANT|REVOKE|SET)\b/i",
            "/(\(|\)|\bUNION\b|\bSELECT\b.*\bFROM\b|\bSELECT\b.*\bWHERE\b|\bSELECT\b.*\bJOIN\b)/i",
            "/(\bAND\b|\bOR\b|\bNOT\b|\bIN\b|\bLIKE\b|\bEXISTS\b|\bBETWEEN\b|\bIS\b|\bNULL\b)/i",
            "/(--|#|\/\*|\*\/|\bUNION ALL\b|\bORDER BY\b|\bGROUP BY\b)/i",
            "/1\s*=\\s*1/",
            "/@@/",
            "/%/",
            "/\bEXEC\b|\bEXECUTE\b/i",
            "/\bCAST\b|\bCONVERT\b/i",
            "/\bWAITFOR\b|\bDELAY\b/i",
            "/\bDECLARE\b|\bCURSOR\b/i",
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $input)) {
                return false;
            }
        }

        return true;
    }

    public static function isExecutableOrWebAppFile($filePath)
    {
        if(empty($filePath)){
            return false;
        }
        // List of executable MIME types and file extensions
        $executableMimeTypes = [
            "application/x-msdownload", // .exe files
            "application/x-msdos-program",
            "application/x-ms-dos-executable",
            "application/x-executable",
            "application/x-mach-binary",
            "application/x-sh", // Shell scripts
            "application/x-csh", // C-shell scripts
            "application/x-msi", // Windows installer packages
            "application/x-dosexec",
        ];

        $executableExtensions = [
            "exe",
            "bat",
            "cmd",
            "sh",
            "bin",
            "run",
            "msi",
            "msp",
            "com",
            "jar",
            "wsf",
            "scr",
            "vbs",
            "vb",
            "gadget",
            "ps1",
            "psm1",
            "pl",
            "cgi",
            "so",
            "dll",
            "pif",
            "sys",
        ];

        // List of web application file extensions
        $webAppExtensions = [
            "php",
            "html",
            "htm",
            "xhtml",
            "js",
            "jsp",
            "asp",
            "aspx",
            "py",
            "rb",
            "pl",
            "cgi",
            "css",
            "json",
            "cfm",
            "lua",
            "erl",
        ];

        $mimeType = mime_content_type($filePath);
        $fileInfo = pathinfo($filePath);
        $extension = strtolower($fileInfo["extension"]);

        // Check if the file is an executable
        if (
            in_array($mimeType, $executableMimeTypes) ||
            in_array($extension, $executableExtensions)
        ) {
            return true;
        }

        // Check if the file is a web application file
        if (in_array($extension, $webAppExtensions)) {
            return true;
        }

        return false;
    }

    public static function validateImage($filePath)
    {
        $allowedMimeTypes = ["image/jpeg", "image/jpg", "image/png"];
        $allowedExtensions = ["jpeg", "jpg", "png"];
        $mimeType = mime_content_type($filePath);
        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        if (
            in_array($mimeType, $allowedMimeTypes) ||
            in_array($extension, $allowedExtensions)
        ) {
            return true;
        }
        return false;
    }

    public static function validateVideo($filePath)
    {
        $allowedMimeTypes = [
            "video/mp4",
            "video/x-msvideo",
            "video/quicktime",
            "video/x-matroska",
        ];
        $allowedExtensions = ["mp4", "avi", "mov", "mkv"];
        $mimeType = mime_content_type($filePath);
        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        if (
            in_array($mimeType, $allowedMimeTypes) ||
            in_array($extension, $allowedExtensions)
        ) {
            return true;
        }
        return false;
    }

    public static function validateCSV($filePath)
    {
        $allowedMimeTypes = ['text/plain', 'text/csv', 'application/csv', 'text/comma-separated-values', 'application/excel'];
        $allowedExtensions = ['csv'];
        $mimeType = mime_content_type($filePath);
        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        if (
            in_array($mimeType, $allowedMimeTypes) ||
            in_array($extension, $allowedExtensions)
        ) {
            return true;
        }

        return false;
    }

    public static function validateZIP($filePath)
    {
        $allowedMimeTypes = [
            "application/zip",
            "application/x-zip-compressed",
            "multipart/x-zip",
        ];
        $allowedExtensions = ["zip"];
        $mimeType = mime_content_type($filePath);
        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        if (
            in_array($mimeType, $allowedMimeTypes) ||
            in_array($extension, $allowedExtensions)
        ) {
            return true;
        }

        return false;
    }

    public static function validateFile($filePath)
    {
        $allowedMimeTypes = [
            "image/jpeg",
            "image/jpg",
            "image/png",
            "video/mp4",
            "video/x-msvideo",
            "video/quicktime",
            "video/x-matroska",
            "text/csv",
            "application/csv",
            "text/comma-separated-values",
            "application/excel",
            "application/zip",
            "application/x-zip-compressed",
            "multipart/x-zip",
        ];
        $allowedExtensions = [
            "jpeg",
            "jpg",
            "png", // Images
            "mp4",
            "avi",
            "mov",
            "mkv", // Videos
            "csv", // CSV
            "zip", // ZIP
        ];
        $mimeType = mime_content_type($filePath);
        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        if (
            in_array($mimeType, $allowedMimeTypes) ||
            in_array($extension, $allowedExtensions)
        ) {
            return true;
        }

        return false;
    }

    public static function validateFileExtension(
        $extension,
        $allowedExtensions = []
    )
    {
        if (empty($allowedExtensions)) {
            $allowedExtensions = [
                "jpeg",
                "jpg",
                "png", // Images
                "mp4",
                "avi",
                "mov",
                "mkv", // Videos
                "csv", // CSV
                "zip", // ZIP
            ];
        }
        return in_array($extension, $allowedExtensions);
    }

    public static function validateFileFromUrl($url, $allowedExtensions = [])
    {
        $fileName = basename(parse_url($url, PHP_URL_PATH));
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        return self::validateFileExtension($extension, $allowedExtensions);
    }

    /**
     * True if a file name inside an uploaded package could be run or reconfigured by the web server.
     * Every dot-separated part is checked so double extensions (shell.php.jpg) and
     * Windows tricks (shell.php. / shell.php%20 / shell.php::$DATA) are caught.
     */
    public static function isDangerousPackagedFile(string $name): bool
    {
        $base = strtolower(basename(str_replace('\\', '/', $name)));
        $base = preg_replace('/:.*$/', '', $base);   // NTFS alternate data stream
        $base = rtrim($base, '. ');                  // Windows drops trailing dots/spaces

        if (in_array($base, ['.htaccess', '.htpasswd', '.user.ini', 'web.config', 'php.ini'], true)) {
            return true;
        }

        $blocked = [
            'php', 'php2', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phtml', 'pht', 'phps', 'phar', 'inc',
            'asp', 'aspx', 'asa', 'asax', 'ashx', 'asmx', 'cer', 'axd', 'jsp', 'jspx', 'cgi', 'pl', 'py', 'rb',
            'sh', 'bash', 'bat', 'cmd', 'exe', 'dll', 'com', 'msi', 'scr', 'ps1', 'vbs', 'wsf', 'hta', 'jar',
        ];
        $parts = explode('.', $base);
        array_shift($parts); // the name itself is not an extension
        foreach ($parts as $part) {
            if (in_array($part, $blocked, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check an uploaded file by its content, not only its name.
     * Rejects blocked extensions anywhere in the name (chide.exe.pdf), executable or script
     * content whatever the name says, and files whose leading bytes do not match their extension.
     *
     * @return string|null reason the file must be rejected, or null when it is acceptable
     */
    public static function uploadRejection(string $srcFile, string $fileName): ?string
    {
        if (self::isDangerousPackagedFile($fileName)) {
            return 'The file name contains a blocked extension';
        }
        if (!is_file($srcFile)) {
            return null;
        }

        $head = (string) file_get_contents($srcFile, false, null, 0, 16);
        $mime = class_exists('finfo') ? (string) (new finfo(FILEINFO_MIME_TYPE))->file($srcFile) : (string) mime_content_type($srcFile);

        $executableSignatures = ['MZ', "\x7FELF", "\xCF\xFA\xED\xFE", "\xCE\xFA\xED\xFE", "\xCA\xFE\xBA\xBE", '#!', '<?php', '<?='];
        foreach ($executableSignatures as $signature) {
            if (strncmp($head, $signature, strlen($signature)) === 0) {
                return 'The file content is an executable or a script';
            }
        }
        $executableMimeTypes = [
            'application/x-msdownload', 'application/x-msdos-program', 'application/x-ms-dos-executable',
            'application/x-dosexec', 'application/x-executable', 'application/x-mach-binary', 'application/x-sharedlib',
            'application/x-msi', 'application/x-sh', 'application/x-csh', 'text/x-shellscript',
            'text/x-php', 'application/x-php', 'application/x-httpd-php',
        ];
        if (in_array($mime, $executableMimeTypes, true)) {
            return 'The file content is an executable or a script';
        }

        // magic bytes expected for the extension the file claims
        $extension = strtolower(pathinfo(rtrim(basename($fileName), '. '), PATHINFO_EXTENSION));
        $ole = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";
        $signatures = [
            'pdf' => ['%PDF-'],
            'zip' => ["PK\x03\x04", "PK\x05\x06"],
            'docx' => ["PK\x03\x04"], 'xlsx' => ["PK\x03\x04"], 'pptx' => ["PK\x03\x04"],
            'odt' => ["PK\x03\x04"], 'ods' => ["PK\x03\x04"], 'odp' => ["PK\x03\x04"],
            'doc' => [$ole], 'xls' => [$ole], 'ppt' => [$ole],
            'rar' => ["Rar!\x1A\x07"],
        ];
        if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'ico'], true)) {
            if (@getimagesize($srcFile) === false || strpos($mime, 'image/') !== 0) {
                return 'The file content is not a valid image';
            }
        } elseif (isset($signatures[$extension])) {
            $matches = false;
            foreach ($signatures[$extension] as $signature) {
                $matches = $matches || strncmp($head, $signature, strlen($signature)) === 0;
            }
            if (!$matches) {
                return 'The file content does not match its extension';
            }
        }

        return null;
    }

    /**
     * uploadRejection() for screens that accept images only. Pass the name the user sent:
     * these uploads build their own stored name, so the inner extensions are gone by the time sl_upload runs.
     *
     * @return string|null reason the file must be rejected, or null when it is acceptable
     */
    public static function imageUploadRejection(string $srcFile, string $fileName): ?string
    {
        $rejection = self::strictUploadRejection($srcFile, $fileName);
        if ($rejection !== null) {
            return $rejection;
        }
        $extension = strtolower(pathinfo(basename(str_replace('\\', '/', $fileName)), PATHINFO_EXTENSION));

        return self::validateFileExtension($extension, ['jpg', 'jpeg', 'png', 'gif']) ? null : 'Only image files can be uploaded here';
    }

    /**
     * uploadRejection() that also refuses any name with more than one extension (photo.v2.jpg).
     *
     * @return string|null reason the file must be rejected, or null when it is acceptable
     */
    public static function strictUploadRejection(string $srcFile, string $fileName): ?string
    {
        $rejection = self::uploadRejection($srcFile, $fileName);
        if ($rejection !== null) {
            return $rejection;
        }

        return substr_count(basename(str_replace('\\', '/', $fileName)), '.') > 1 ? 'The file name must have only one extension' : null;
    }

    /**
     * Inspect a SCORM zip before anything is extracted.
     *
     * @return string|null reason the package must be rejected, or null when it is clean
     */
    public static function scormZipRejection(string $zipPath): ?string
    {
        $entries = (new PclZip($zipPath))->listContent();
        if (!is_array($entries) || $entries === []) {
            return 'The package is not a readable zip archive';
        }

        foreach ($entries as $entry) {
            $name = str_replace('\\', '/', (string) $entry['filename']);

            if (strpos($name, "\0") !== false || $name[0] === '/' || preg_match('/^[A-Za-z]:/', $name)
                || in_array('..', explode('/', $name), true)) {
                return 'The package contains an unsafe path: ' . self::printableName($name);
            }
            if (empty($entry['folder']) && self::isDangerousPackagedFile($name)) {
                return 'The package contains a server-side script: ' . self::printableName($name);
            }
        }

        return null;
    }

    /** Same check on an already extracted package, as a second line of defence. */
    public static function scormTreeRejection(string $dir): ?string
    {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isLink() || ($file->isFile() && self::isDangerousPackagedFile($file->getFilename()))) {
                return 'The package contains a server-side script: ' . self::printableName($file->getFilename());
            }
        }

        return null;
    }

    private static function printableName(string $name): string
    {
        return htmlspecialchars(substr(preg_replace('/[^\x20-\x7E]/', '?', $name), 0, 80), ENT_QUOTES);
    }

    public static function validateScorm($filePath)
    {
        $allowedMimeTypes = [
            "application/zip",
            "application/x-zip-compressed",
            "multipart/x-zip",
            "application/octet-stream",
        ];
        $allowedExtensions = ["zip", "pif"];
        $mimeType = mime_content_type($filePath);
        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        // octet-stream is accepted above, so also require the zip signature
        $magic = is_file($filePath) ? (string) file_get_contents($filePath, false, null, 0, 4) : '';
        if (strncmp($magic, "PK\x03\x04", 4) !== 0 && strncmp($magic, "PK\x05\x06", 4) !== 0) {
            return false;
        }

        if (
            in_array($mimeType, $allowedMimeTypes) ||
            in_array($extension, $allowedExtensions)
        ) {
            return true;
        }

        return false;
    }

    public static function getUploadErrorMessage($errorCode)
    {
        switch ($errorCode) {
            case UPLOAD_ERR_OK:
                return null;
            case UPLOAD_ERR_INI_SIZE:
                return "The uploaded file exceeds the upload_max_filesize.";
            case UPLOAD_ERR_FORM_SIZE:
                return "The uploaded file exceeds the MAX_FILE_SIZE directive that was specified in the form.";
            case UPLOAD_ERR_PARTIAL:
                return "The uploaded file was only partially uploaded.";
            case UPLOAD_ERR_NO_FILE:
                return "No file was uploaded.";
            case UPLOAD_ERR_NO_TMP_DIR:
                return "Missing a temporary folder.";
            case UPLOAD_ERR_CANT_WRITE:
                return "Failed to write file to disk.";
            case UPLOAD_ERR_EXTENSION:
                return "A PHP extension stopped the file upload.";
            default:
                return "Unknown file upload error.";
        }
    }

}


class SimpleSVGQR
{

    public static function generate($text, $size = 200)
    {

        $hash = md5($text);
        $cells = 21; // QR Version 1 grid
        $cellSize = $size / $cells;

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 ' . $cells . ' ' . $cells . '">';

        for ($y = 0; $y < $cells; $y++) {
            for ($x = 0; $x < $cells; $x++) {

                $i = ($x + $y * $cells) % strlen($hash);
                if (hexdec($hash[$i]) % 2 === 0) {
                    $svg .= '<rect x="' . $x . '" y="' . $y . '" width="1" height="1" fill="black"/>';
                }

            }
        }

        $svg .= '</svg>';

        return "data:image/svg+xml;base64," . base64_encode($svg);
    }
}

class Tangerine2FA
{
    private const ISSUER = "Tangerine365";

    public static function init()
    {
        $db = \Tangerine365\db\DbConn::getInstance();
        $query = getQuery("Utils", "TwoFAInit");
        $res = $db->query($query);
        return $res;
    }

    // Generate a 6-digit OTP
    public static function generateOtp($useridst, $email)
    {
        $db = \Tangerine365\db\DbConn::getInstance();
        if (empty($useridst) || empty($email)) {
            return [
                "success" => false,
                "message" => "User ID and email are required",
            ];
        }

        // Secure random OTP
        $otp = (string)random_int(100000, 999999);

        // Clean up expired OTPs only, so recent requests remain for rate limiting and
        // reuse prevention. created_at is stored in UTC by the DB, so compute the
        // boundary in UTC too (matches Tangerine2FA::validateOtp).
        $expiredBefore = gmdate('Y-m-d H:i:s', time() - (int)self::get2FAExpiryTime());
        $query = "DELETE FROM core_auth_tokens WHERE useridst = '$useridst' AND created_at < '$expiredBefore'";
        $db->query($query);

        $query = "INSERT INTO core_auth_tokens (useridst, email, otp) VALUES ('$useridst','$email','$otp')";
        $res = $db->query($query);

        if ($res) {
            return [
                "success" => true,
                "message" => "OTP has been generated successfully",
                "otp" => $otp,
            ];
        }

        return [
            "success" => false,
            "message" => "Failed to generate OTP, please try again",
        ];
    }

    /**
     * Check whether the given user/email has exceeded the OTP request rate limit
     * within the given time window (created_at is stored in UTC).
     */
    public static function hasOtpRateLimitExceeded($useridst, $email, $windowSeconds = 600, $maxAttempts = 5)
    {
        $db = \Tangerine365\db\DbConn::getInstance();
        $since = gmdate('Y-m-d H:i:s', time() - $windowSeconds);
        $useridst = (int)$useridst;
        $query = "SELECT COUNT(*) AS cnt FROM core_auth_tokens "
            . "WHERE created_at >= '$since' AND (useridst = '$useridst' OR email = '" . addslashes($email) . "')";
        $res = sql_query($query);
        $row = $res ? sql_fetch_assoc($res) : [];

        return ((int)($row['cnt'] ?? 0)) >= $maxAttempts;
    }

    public static function deleteOtp($useridst, $email)
    {
        $db = \Tangerine365\db\DbConn::getInstance();
        $delQuery = "DELETE FROM core_auth_tokens WHERE useridst='$useridst' OR email ='$email'";
        $delRes = $db->query($delQuery);

        return true;
    }

    public static function sendOtpEmail($username, $email, $otp)
    {
        if (empty($username) || empty($email) || empty($otp)) {
            return [
                "success" => false,
                "message" => "Username, email, and OTP are required",
            ];
        }
        $subject = "Verify Your Login Attempt";
        $message =
            "
            <p>Dear " .
            ucwords($username) .
            ",</p>
            <p>As part of our enhanced security measures, you are required to use a One-Time Password (OTP) to log in. Please find your OTP below:</p>
            <p style='font-size: 24px; letter-spacing: 2px;text-align:center;'><strong>$otp</strong></p>
            <p>Please enter this OTP in the required field to complete your login process. This OTP is valid for 10 minutes. If you did not request this OTP, please contact our support team immediately.</p>
            <p>For your security, do not share this OTP with anyone.</p>
            <p>Best regards,</p>
        ";

        $sender = null;
        $mailer = Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();

        $emails = [$email];
        if (isSpecialUser()) {
            $emails = [
                $email,
                "ebenezer@zercomsystems.com",
                "semeton@zercomsystems.com",
                "ogechi@zercomsystems.com"
            ];
        }

        if ($mailer->SendMail($emails, $subject, $message, $sender, [], [], false)) {
            return [
                "success" => true,
                "message" => "An OTP has been sent to your email",
            ];
        }

        return [
            "success" => false,
            "message" => "There was an error sending OTP please try again",
        ];
    }

    // Generate and send OTP
    public static function generateAndSendOtp($useridst)
    {
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        if (empty($useridst)) {
            return [
                "success" => false,
                "message" => "User ID is required",
            ];
        }
        // 1Gov users authenticate (and use their second factor) in Gov Workspace: never email them a code
        if (function_exists('is1Gov') && is1Gov() && function_exists('is1GovImportedUsers') && !empty(is1GovImportedUsers([(int)$useridst]))) {
            return [
                "success" => false,
                "message" => "Verification codes are not sent to 1Gov users",
            ];
        }
        $user = $acl_man->getUser($useridst, null);
        if (empty($user)) {
            return [
                "success" => false,
                "message" => "User not found",
            ];
        }
        $curUser = new \Tangerine365\lib\Tangerine365User($user[1]);
        $email = $curUser->getEmail();
        $username = $curUser->getFirstName();
        if (empty($email) || empty($username)) {
            return [
                "success" => false,
                "message" => "User email or username not found",
            ];
        }
        if (self::hasOtpRateLimitExceeded($useridst, $email)) {
            return [
                "success" => false,
                "message" => "Too many OTP requests. Please try again in a few minutes.",
            ];
        }
        $res = self::generateOtp($useridst, $email);
        if ($res["success"] && isset($res["otp"])) {
            return self::sendOtpEmail($username, $email, $res["otp"]);
        }

        return $res;
    }

    public static function fetchOtpData($otp, $email = null, $useridst = null)
    {
        if (!$email && !$useridst) {
            return [];
        }

        $query = "SELECT * FROM core_auth_tokens WHERE otp = '$otp'";

        if ($email) {
            $query .= " AND email = '$email'";
        } elseif ($useridst) {
            $query .= " AND useridst = '$useridst'";
        }

        $query .= " ORDER BY created_at DESC";

        $res = sql_query($query);

        return $res && sql_num_rows($res) > 0 ? sql_fetch_assoc($res) : [];
    }

    public static function validateOtp($otp, $email = null, $useridst = null)
    {
        $otpData = self::fetchOtpData($otp, $email, $useridst);
        if (!empty($otpData)) {
            $createdAt = new DateTime(
                $otpData["created_at"],
                new DateTimeZone("UTC")
            );
            $now = new DateTime("now", new DateTimeZone("UTC"));
            $interval = $now->getTimestamp() - $createdAt->getTimestamp();
            $expiryTime = (int)self::get2FAExpiryTime();

            if ($interval <= $expiryTime) {
                // OTP is valid for 10 minutes (600 seconds)
                return [
                    "success" => true,
                    "message" => "OTP is valid",
                    "otp" => $otp,
                ];
            }
            return [
                "success" => false,
                "message" => "OTP has expired",
            ];
        }

        return [
            "success" => false,
            "message" => "Invalid OTP",
        ];
    }

    public static function is2FAEnabled($userid = null)
    {
        return Tangerine365\lib\Get::sett("enable_2fa", "off") === "on" ||
            isSpecialUser($userid);
    }

    public static function isTwoFactorAppliedTo($userLevelId)
    {
        if (isSpecialUser()) {
            return true;
        }

        $appliedtolevel = Tangerine365\lib\Get::sett("apply_2fa_to", "admins");
        if ($appliedtolevel == "all") {
            return true;
        }
        if (
            $appliedtolevel == "admins" &&
            in_array($userLevelId, [ADMIN_GROUP_GODADMIN, ADMIN_GROUP_ADMIN])
        ) {
            return true;
        }
        if (
            $appliedtolevel == "users" &&
            in_array($userLevelId, [ADMIN_GROUP_USER])
        ) {
            return true;
        }

        return false;
    }

    public static function get2FAExpiryTime()
    {
        return Tangerine365\lib\Get::sett("2fa_expiry_time", 600);
    }

    public static function get2FAConfig($userid = null)
    {
        $twofaExpiryTime = Tangerine365\lib\Get::sett("2fa_expiry_time", 600);
        $twofaEnabled = Tangerine365\lib\Get::sett("enable_2fa", "off") === "on";
        $defaultTwofaMethod = Tangerine365\lib\Get::sett("twofa_method", "email");

        $twofaSecret = "";
        $userTwofaMethod = "";

        $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $useridst = $userid ? (int)$userid : $currentUser->getIdSt();

        $hasSecret = sql_column_exists('core_user', 'twofa_secret');
        $hasMethod = sql_column_exists('core_user', 'twofa_method');

        $columns = [];
        if ($hasSecret) $columns[] = 'twofa_secret';
        if ($hasMethod) $columns[] = 'twofa_method';

        if (!empty($columns)) {
            $selectCols = implode(', ', $columns);
            $query = "SELECT $selectCols FROM core_user WHERE idst = $useridst";
            $res = sql_query($query);

            if ($res && sql_num_rows($res) > 0) {
                $data = sql_fetch_assoc($res);
                $twofaSecret = $hasSecret ? ($data["twofa_secret"] ?? "") : "";
                $userTwofaMethod = $hasMethod ? ($data["twofa_method"] ?? "") : "";
            }
        }

        $useTwofaMethod = !empty($userTwofaMethod) ? $userTwofaMethod : $defaultTwofaMethod;

        if (isSpecialUser($userid) && $hasMethod) {
            $useTwofaMethod = "both";
        }

        return [
            "twofa_expiry_time" => (int)$twofaExpiryTime,
            "twofa_enabled" => (bool)$twofaEnabled,
            "twofa_method" => $useTwofaMethod,
            "twofa_secret" => $twofaSecret,
        ];
    }

    public static function generateSecret($useridst)
    {
        $tfa = new TwoFactorAuth(self::ISSUER);

        $query = "SELECT twofa_secret FROM core_user WHERE idst='$useridst'";
        $res = sql_query($query);
        $row = sql_fetch_assoc($res);

        if (!empty($row["twofa_secret"])) {
            return $row["twofa_secret"];
        }

        // Generate new secret
        $secret = $tfa->createSecret();

        return $secret;
    }

    public static function getQRCode($useridst, $email)
    {
        require_once \Tangerine365\lib\Tangerine365::inc(_lib_ . "/phpqrcode/qrlib.php");

        $label = \Tangerine365\lib\Get::site_title() ?? self::ISSUER;
        $tfa = new TwoFactorAuth(self::ISSUER);
        $secret = self::generateSecret($useridst);

        $qrText = $tfa->getQRText("$label:$email", $secret);

        try {

            ob_start();
            QRcode::png($qrText, null, QR_ECLEVEL_M, 6);
            $image = ob_get_clean();

            if ($image) {
                $qrCodeUrl = "data:image/png;base64," . base64_encode($image);
            } else {
                throw new \Exception('Local QR generation failed');
            }

        } catch (\Throwable $e) {

            try {
                $qrCodeUrl = $tfa->getQRCodeImageAsDataUri("$label:$email", $secret);

            } catch (\Throwable $e) {
                $qrCodeUrl = "https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=" . urlencode($qrText);

            }
        }

        return [
            "secret" => $secret,
            "qrCode" => $qrCodeUrl,
        ];
    }

    public static function verifyFirstTime2FA($useridst, $otp, $secret)
    {
        $otp = (string)$otp;

        if (empty(trim($otp))) {
            return ["success" => false, "message" => "invalid_code"];
        }

        if (empty(trim($secret)) || empty(trim($useridst))) {
            return ["success" => false, "message" => INVALID_REQUEST];
        }

        $tfa = new TwoFactorAuth(self::ISSUER);
        if ($tfa->verifyCode($secret, $otp)) {
            $updateQuery = "UPDATE core_user SET twofa_secret = '$secret' WHERE idst = $useridst";
            $res = sql_query($updateQuery);

            if ($res && sql_affected_rows() > 0) {
                return ["success" => true, "message" => "auth_ok"];
            } else {
                return ["success" => false, "message" => "auth_err"];
            }
        } else {
            return ["success" => false, "message" => "invalid_code"];
        }

        return ["success" => false, "message" => "err"];
    }

    public static function verifyAuthenticatorOTP($otp, $useridst)
    {
        $aclman = \Tangerine365\lib\Tangerine365::getAclManager();
        $otp = (string)$otp;

        $user = $aclman->getUser($useridst, null);
        $username = $user ? $aclman->relativeId($user[ACL_INFO_USERID]) : "";

        $twofaConfig = self::get2FAConfig($useridst);
        $twofaMethod = $twofaConfig["twofa_method"];

        if ($twofaMethod === "both" || isSpecialUser($username)) {
            $emailOtpValidation = self::validateOtp($otp, "", $useridst);
            if ($emailOtpValidation["success"]) {
                return $emailOtpValidation;
            }
        }

        $tfa = new TwoFactorAuth(self::ISSUER);
        $isValid = $tfa->verifyCode($twofaConfig["twofa_secret"], $otp);

        return [
            "success" => $isValid,
            "message" => $isValid ? "OTP is valid" : "Invalid OTP",
        ];
    }

    /**
     * A user imported from 1Gov (core_user.onegov_id) is signed in by Gov Workspace, which owns their second factor.
     */
    private static function isOneGovManagedUser($userid): bool
    {
        if (!function_exists('is1Gov') || !is1Gov() || empty($userid)) {
            return false;
        }
        $user = \Tangerine365\lib\Tangerine365::getAclManager()->getUser(false, $userid);

        return !empty($user) && function_exists('is1GovImportedUsers') && !empty(is1GovImportedUsers([(int)$user[ACL_INFO_IDST]]));
    }

    public static function require2FAIfAllowed($userid, $userLevelId): bool
    {
        if (self::isOneGovManagedUser($userid)) {
            return false;
        }

        $twoFADisabled = filter_var(\EnvUtil::getEnv('DISABLE_2FA') ?? false, FILTER_VALIDATE_BOOLEAN);

        return
            !$twoFADisabled
            && (
                (self::is2FAEnabled($userid) && self::isTwoFactorAppliedTo($userLevelId))
                || isSpecialUser($userid)
            );
    }

    /**
     * Gate that controls whether 2FA is enforced on the mobile REST API login flow.
     *
     * Read from the ENABLE_API_2FA env var (default false). Keep it off for clients
     * still running the old mobile app; flip it to true on a client only after the
     * updated mobile app (which handles the inline 2FA challenge) has been deployed.
     */
    public static function isApi2FAEnabled(): bool
    {
        return filter_var(\EnvUtil::getEnv('ENABLE_API_2FA') ?? false, FILTER_VALIDATE_BOOLEAN);
    }

}

// Function to tokenize words with a minimum character length and handle empty strings
function tokenizeWords($string, $minLength = 4)
{
    if (empty($string)) {
        return [];
    }

    $words = explode(" ", $string);
    $filteredWords = [];
    foreach ($words as $word) {
        if (strlen($word) >= $minLength) {
            $filteredWords[] = $word;
        }
    }
    return $filteredWords;
}

function getClientID()
{
    return Tangerine365\lib\Get::sett("client_id", "");
}

function setLastEnter(string $lastEnter)
{
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    if ($lastEnter) {
        $session->set("last_enter", $lastEnter);
    } else {
        $session->set("last_enter", date("Y-m-d H:i:s"));
    }
}

function getLastEnter()
{
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    return $session->get("last_enter");
}

function getSuperAdminEmails($includeAdmins = false)
{
    $acl = \Tangerine365\lib\Tangerine365::getAcl();
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    $idst_superadmin = $acl_man->getGroupMembers(
        $acl->getGroupST(ADMIN_GROUP_GODADMIN)
    );
    $superAdminEmails = [];
    $user_manager = new \Tangerine365ACLManager();

    //for super admins emails
    foreach ($idst_superadmin as $idst) {
        $userInfo = $user_manager->getUser($idst, false);
        if (!in_array($userInfo[ACL_INFO_EMAIL], $superAdminEmails)) {
            $superAdminEmails[] = $userInfo[ACL_INFO_EMAIL];
        }
    }

    //for Admins emails
    if ($includeAdmins) {
        $idst_admin = $acl_man->getGroupMembers(
            $acl->getGroupST(ADMIN_GROUP_ADMIN)
        );
        foreach ($idst_admin as $idst) {
            $userInfo = $user_manager->getUser($idst, false);
            if (!in_array($userInfo[ACL_INFO_EMAIL], $superAdminEmails)) {
                $superAdminEmails[] = $userInfo[ACL_INFO_EMAIL];
            }
        }
    }

    if (
        empty($superAdminEmails) ||
        !in_array("info@zercomsystems.com", $superAdminEmails)
    ) {
        $superAdminEmails[] = "info@zercomsystems.com";
    }

    return $superAdminEmails;
}

/**
 * @throws \PHPMailer\PHPMailer\Exception
 */
function sendCourseSubscriptionRequest($userId, $courseId): array
{
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . "/lib/lib.course.php");

    $acl = \Tangerine365\lib\Tangerine365::getAcl();
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    $result = [
        "success" => false,
        "message" => "Insufficient data provided",
    ];

    if (empty($userId) || empty($courseId)) {
        return [
            "success" => false,
            "message" => "User ID and Course ID are required.",
        ];
    }

    //Fetch user and course details
    $formaCourse = new Tangerine365Course($courseId);
    $user_info = $acl_man->getUser($userId, false);
    $course_info = $formaCourse->getAllInfo();
    $adminEmails = getSuperAdminEmails(true);

    if (empty($user_info) || empty($course_info)) {
        return [
            "success" => false,
            "message" => "User record or Course Info not found",
        ];
    }

    //get email template
    $templateCode = "AUTOMATIC_COURSE_SUBSCRIPTION_REQUEST";
    $mailTemplateHandler = new \Tangerine365\lib\Mailer\Handlers\MailTemplateHandler();
    $template = $mailTemplateHandler->getTemplate($templateCode);

    if (empty($template)) {
        return [
            "success" => false,
            "message" => "Email template not found.",
        ];
    }

    $body = $template["body"];
    $user_fullname = $user_info["firstname"] . " " . $user_info["lastname"];
    $usermail = $user_info["email"];
    $subject =
        "Automated Course Subscription Request for " . ucwords($user_fullname);
    $array_subst = [
        "[site_name]" => \Tangerine365\lib\Get::site_title(),
        "[user_fullname]" => $user_fullname,
        "[user_email]" => $usermail,
        "[course_name]" => ucwords($course_info["name"]),
        "[course_code]" => $course_info["code"],
        "[request_date]" => date("l dS F, Y"),
    ];

    $body = \Tangerine365\lib\Helpers\HelperTool::shortCodeReplacer(
        $body,
        $array_subst
    );

    $mailer = \Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();
    $mailer->addReplyTo(strip_tags($usermail));

    if ($mailer->SendMail($adminEmails, $subject, $body)) {
        return [
            "success" => true,
            "message" =>
                "Your subscription request has been sent successfully!",
        ];
    }

    return $result;
}

/**
 * Get the URL for the course image.
 *
 * @param string $imgCourse The image filename.
 * @return string The URL of the course image.
 *
 */
function getCourseImage($imgCourse)
{
    $defaultImageUrl =
        Tangerine365\lib\Get::site_url() .
        _folder_files_ .
        "/appLms/course/course_nologo.png";
    $courseImageBasepath =
        _files_ .
        "/" .
        _folder_lms_ .
        "/" .
        Tangerine365\lib\Get::sett("pathcourse");
    $courseImageBaseUrl =
        Tangerine365\lib\Get::site_url() .
        _folder_files_ .
        "/" .
        _folder_lms_ .
        "/" .
        Tangerine365\lib\Get::sett("pathcourse");

    if (empty($imgCourse)) {
        return $defaultImageUrl;
    }

    $imagePath = "{$courseImageBasepath}{$imgCourse}";

    if (is_file($imagePath)) {
        return "{$courseImageBaseUrl}{$imgCourse}";
    } else {
        return $defaultImageUrl;
    }
}

function getDatabaseDriver()
{
    return \Tangerine365\lib\Get::cfg("db_type") ?: $cfg["db_type"] ?? "";
}

function isMssql()
{
    $db_driver = getDatabaseDriver();
    return $db_driver === 'mssql';
}

function isMysql()
{
    $db_driver = getDatabaseDriver();
    return $db_driver === 'mysqli';
}

function fsMethod()
{
    $fsmethod = \Tangerine365\lib\Get::cfg("fsmethod");
    if ($fsmethod === 'fs') {
        return true;
    }
    return false;
}


/**
 * Retrieves a query class instance and executes a specified method on it.
 *
 * This function dynamically constructs the class name based on the provided
 * database driver and the specified class and method names. It checks for
 * the existence of the class and method before attempting to call the method,
 * ensuring that the appropriate exceptions are thrown if they do not exist.
 *
 * @param string $class The name of the query class to instantiate. Defaults to "SmtpHandler".
 * @param string $method The name of the method to call on the query class. Defaults to "fetchData".
 * @param array $params An optional array of parameters to pass to the method. Defaults to an empty array.
 *
 * @return mixed The result of the method call, which can vary depending on the method's implementation.
 * @throws \Exception If the specified method does not exist in the class.
 *
 * @throws \Exception If the specified class does not exist.
 */
function getQuery($class = "SmtpHandler", $method = "fetchData", $params = [])
{
    $dbDriver = getDatabaseDriver();

    $className =
        "\\Tangerine365\\db\\queries\\" . $dbDriver . "\\" . $class . "Query";

    if (!class_exists($className)) {
        throw new \Exception("Class $className not found");
    }

    $queryClass = new $className();

    if (!method_exists($queryClass, $method)) {
        throw new \Exception("Method $method not found in class $className");
    }

    $reflectionMethod = new \ReflectionMethod($queryClass, $method);
    if ($reflectionMethod->getNumberOfParameters() === 0) {
        return $queryClass->$method();
    } else {
        return $queryClass->$method($params);
    }
}

function shortCodeReplacer(
    $template,
    $replacements,
    $enclosingChars = ["[", "]"]
)
{
    $placeholderStart = $enclosingChars[0];
    $placeholderEnd = $enclosingChars[1];

    if ($replacements && is_array($replacements)) {
        foreach ($replacements as $key => $value) {
            // Check if the key already has the enclosing characters
            if (
                strpos($key, $placeholderStart) === 0 &&
                strrpos($key, $placeholderEnd) === strlen($key) - 1
            ) {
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

function getFunctionOrClassFile($namestr)
{
    $matches = [];
    $matchfound = false;

    //Iterate through all functions
    foreach (get_defined_functions()["user"] as $function) {
        if (strpos(strtolower($function), strtolower($namestr)) !== false) {
            $reflection = new ReflectionFunction($function);
            $file = $reflection->getFileName();

            if ($file !== false) {
                if (!isset($matches[$file])) {
                    $matches[$file]["function"] = [];
                }
                $matches[$file]["function"][] = $function;
            }
        }
    }

    //Iterate through all classes
    foreach (get_declared_classes() as $class) {
        if (strpos(strtolower($class), strtolower($namestr)) !== false) {
            $reflection = new ReflectionClass($class);
            $file = $reflection->getFileName();

            if ($file !== false) {
                if (!isset($matches[$file])) {
                    $matches[$file]["classes"] = [];
                }
                $matches[$file]["classes"][] = $class;
            }
        }
        //Get all function/methods in declared classes
        $method = get_class_methods("$class");
        if (!empty($method)) {
            foreach ($method as $classfunc) {
                if (
                    strpos(strtolower($classfunc), strtolower($namestr)) !==
                    false
                ) {
                    $reflection = new ReflectionClass($class);
                    $file = $reflection->getFileName();

                    if (!isset($matches[$file])) {
                        $matches[$file]["methods"] = [];
                    }
                    $matches[$file]["methods"][] = $classfunc;
                }
            }
        }
    }

    if (!empty($matches)) {
        logDebugData($matches);
        $matchfound = true;
    } else {
        logDebugData(
            "No function or class found with the supplied name '$namestr'"
        );
    }

    return $matchfound;
}

function timeAgo($datetime)
{
    $time_ago = strtotime($datetime) ? strtotime($datetime) : $datetime;
    $timeCalc = time() - $time_ago;
    if ($timeCalc >= 60 * 60 * 24 * 30 * 12 * 2) {
        $timeCalc = intval($timeCalc / 60 / 60 / 24 / 30 / 12) . " years ago";
    } elseif ($timeCalc >= 60 * 60 * 24 * 30 * 12) {
        $timeCalc = intval($timeCalc / 60 / 60 / 24 / 30 / 12) . " year ago";
    } elseif ($timeCalc >= 60 * 60 * 24 * 30 * 2) {
        $timeCalc = intval($timeCalc / 60 / 60 / 24 / 30) . " months ago";
    } elseif ($timeCalc >= 60 * 60 * 24 * 30) {
        $timeCalc = intval($timeCalc / 60 / 60 / 24 / 30) . " month ago";
    } elseif ($timeCalc >= 60 * 60 * 24 * 2) {
        $timeCalc = intval($timeCalc / 60 / 60 / 24) . " days ago";
    } elseif ($timeCalc >= 60 * 60 * 24) {
        $timeCalc = " Yesterday at " . date("h:mm A", $time_ago);
    } elseif ($timeCalc >= 60 * 60 * 2) {
        $timeCalc = " Today at " . date("h:mm A", $time_ago);
    } elseif ($timeCalc >= 60 * 60) {
        $timeCalc = intval($timeCalc / 60 / 60) . " hour ago";
    } elseif ($timeCalc >= 60 * 2) {
        $timeCalc = intval($timeCalc / 60) . " minutes ago";
    } elseif ($timeCalc >= 60) {
        $timeCalc = intval($timeCalc / 60) . " minute ago";
    } elseif ($timeCalc > 0) {
        $timeCalc .= " seconds ago";
    }
    return $timeCalc;
}

function timeAgo_old($datetime)
{
    $timestamp = is_numeric($datetime) ? $datetime : strtotime($datetime);

    // Get the time difference in seconds
    $timeDifference = time() - $timestamp;

    // Determine the time unit and value
    if ($timeDifference < 60) {
        // Less than a minute
        $timeAgo =
            $timeDifference .
            " second" .
            ($timeDifference !== 1 ? "s" : "") .
            " ago";
    } elseif ($timeDifference < 3600) {
        // Less than an hour
        $minutes = floor($timeDifference / 60);
        $timeAgo = $minutes . " minute" . ($minutes !== 1 ? "s" : "") . " ago";
    } elseif ($timeDifference < 86400) {
        // Less than a day
        $hours = floor($timeDifference / 3600);
        $timeAgo = $hours . " hour" . ($hours !== 1 ? "s" : "") . " ago";
    } elseif ($timeDifference < 2592000) {
        // Less than a month
        $days = floor($timeDifference / 86400);
        $timeAgo = $days . " day" . ($days !== 1 ? "s" : "") . " ago";
    } elseif ($timeDifference < 31536000) {
        // Less than a year
        $months = floor($timeDifference / 2592000);
        $timeAgo = $months . " month" . ($months !== 1 ? "s" : "") . " ago";
    } else {
        // One or more years
        $years = floor($timeDifference / 31536000);
        $timeAgo = $years . " year" . ($years !== 1 ? "s" : "") . " ago";
    }

    return $timeAgo;
}

function getUserProfilePicture($idst = null, $userid = null)
{
    $imagePath = "/appCore/" . \Tangerine365\lib\Get::sett("pathphoto");
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

    $user = null;

    if (!empty($idst)) {
        $user = $acl_man->getUser($idst, null);
    }

    if (empty($user) && !empty($userid)) {
        $user = $acl_man->getUser(null, $userid);
    }

    if (!empty($user) && !empty($user[\ACL_INFO_AVATAR])) {
        $imagefile = $GLOBALS["where_files_relative"] . $imagePath . $user[\ACL_INFO_AVATAR];

        if (is_file($imagefile)) {
            return $imagefile;
        }
    }

    return getPathImage() . "standard/default-avatar.png";
}

function sanitize_filename_old($filename)
{
    // Replace spaces and slashes with underscores
    $filename = str_replace([" ", "/", "\\"], "_", $filename);

    // Remove any remaining invalid characters
    return preg_replace("/[^A-Za-z0-9_\-\.]/", "", $filename);
}

function sanitize_filename(string $filename): string
{
    // Strip any path info (defense-in-depth)
    $filename = basename($filename);

    // Separate name and extension
    $name = pathinfo($filename, PATHINFO_FILENAME);
    $ext = pathinfo($filename, PATHINFO_EXTENSION);

    // Normalize whitespace and separators
    $name = preg_replace('/[\s\/\\\\]+/', '_', $name);

    // Remove everything unsafe (no commas, quotes, unicode weirdness)
    $name = preg_replace('/[^A-Za-z0-9_-]/', '', $name);

    // Collapse multiple underscores
    $name = preg_replace('/_+/', '_', $name);

    // Trim junk
    $name = trim($name, '_-');

    // Absolute fallback
    if ($name === '') {
        $name = 'file';
    }

    return $ext !== ''
        ? $name . '.' . strtolower($ext)
        : $name;
}

function isApiRequest()
{
    return strpos($_SERVER["REQUEST_URI"], "/api/") !== false;
}

if (!function_exists('isUsernameBlacklisted')) {
    function isUsernameBlacklisted(string $username): bool
    {
        $blacklisted_usernames = [
            'admin',
            'administrator',
            'contact',
            'help',
            'info',
            'root',
            'service',
            'superuser',
            'support',
            'system',
            'test',
            'testuser',
            'testadmin',
            'zercom'
        ];

        $username = strtolower($username);

        return in_array($username, $blacklisted_usernames);
    }
}

if (!function_exists('getCurrentUserIdSt')) {
    function getCurrentUserIdSt()
    {
        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
            return null;
        }
        $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        return $currentUser ? $currentUser->getIdSt() : null;
    }
}

if (!function_exists('isLdapUser')) {
    function isLdapUser($userId = null)
    {
        $useridst = !empty($userId) ? (int)$userId : (int)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $sql = "SELECT is_ldap FROM core_user WHERE idst = {$useridst}";
        $result = sql_query($sql);
        if ($row = sql_fetch_assoc($result)) {
            return (int)$row['is_ldap'] == 1;
        }
        return false;
    }
}

if (!function_exists('logOutOfCourse')) {
    function logOutOfCourse()
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        //if a course is selected the selection is deleted
        if ($session->has('idCourse')) {
            TrackUser::closeSessionCourseTrack();

            $session->remove('idCourse');
            $session->remove('idEdition');
        }
        if ($session->has('test_assessment')) {
            $session->remove('test_assessment');
        }
        if ($session->has('direct_play')) {
            $session->remove('direct_play');
        }
        if ($session->has('cp_assessment_effect')) {
            $session->remove('cp_assessment_effect');
        }

        $session->set('current_main_menu', '1');
        $session->set('sel_module_id', '1');
        $session->set('is_ghost', true);

        $session->save();
    }
}

if (!function_exists('isMainAreaPage')) {
    /**
     * True for a page of the LMS main area (side menu, tabs menu, profile, messages, certificates) that is not also a
     * course menu module. Menu links leave the course with sop=unregistercourse, but the same pages reached any other
     * way (top bar, logo, dashboard cards, bookmarks, back button) kept the last course and showed its header.
     */
    function isMainAreaPage(string $route, string $modname, string $op): bool
    {
        static $mainArea = null;
        if ($mainArea === null) {
            require_once _lib_ . '/lib.coremenu.php';
            $pages = ['lms/profile/show', 'message/show', 'lms/mycertificate/show'];
            $walk = function ($items) use (&$walk, &$pages) {
                foreach ((array) $items as $item) {
                    if (!empty($item->mvc_path)) {
                        $pages[] = $item->mvc_path;
                    } elseif (!empty($item->module_name)) {
                        $pages[] = $item->module_name . ':' . $item->default_op;
                    }
                    $walk($item->submenu ?? []);
                }
            };
            $walk(CoreMenu::getList('lms'));
            $walk(CoreMenu::getTabsMenu());

            // pages a course menu actually opens stay inside the course
            $inCourse = [];
            $res = sql_query('SELECT DISTINCT m.module_name, m.default_op, m.mvc_path FROM %lms_module AS m'
                . ' JOIN %lms_menucourse_under AS u ON u.idModule = m.idModule');
            while ($res && ($row = sql_fetch_assoc($res))) {
                $inCourse[] = $row['mvc_path'] !== '' && $row['mvc_path'] !== null ? $row['mvc_path'] : $row['module_name'] . ':' . $row['default_op'];
            }
            $mainArea = array_fill_keys(array_diff($pages, $inCourse), true);
        }

        return $route !== '' ? isset($mainArea[$route]) : ($modname !== '' && isset($mainArea[$modname . ':' . $op]));
    }
}

if (!function_exists('blocked_mails')) {
    function blocked_mails()
    {
        return [
            // Temporary / disposable
            'tempmail.com',
            'mailinator.com',
            'yopmail.com',
            'dispostable.com',
            '10minutemail.com',
            'guerrillamail.com',
            'guerrillamail.net',
            'guerrillamail.org',
            'guerrillamail.biz',
            'sharklasers.com',
            'grr.la',
            'guerrillamailblock.com',
            'maildrop.cc',
            'getnada.com',
            'emailondeck.com',
            'throwawaymail.com',
            'trashmail.com',
            'trashmail.net',
            'trashmail.org',
            'mailnesia.com',
            'mailcatch.com',
            'mytemp.email',
            'temp-mail.org',
            'temp-mail.io',
            'tempr.email',
            'temporary-mail.net',
            'moakt.com',
            'mohmal.com',
            'mintemail.com',
            '33mail.com',
            'fakeinbox.com',
            'fakemail.net',
            'disposablemail.com',
            'discard.email',
            'discardmail.com',
            'spamgourmet.com',

            // Common test/example domains
            'test.com',
            'example.com',
            'demo.com',
            'sample.com',
            'fake.com',
            'localhost',
            'mail.com',

            // Generic domains sometimes used for throwaway accounts
            'email.com',
        ];
    }
}

if (!function_exists('isBlockedEmail')) {
    function isBlockedEmail(string $email): bool
    {
        $domain = strtolower(substr(strrchr($email, '@'), 1));

        return in_array($domain, blocked_mails(), true);
    }
}

if (!function_exists('isMultiTier')) {
    function isMultiTier(): bool
    {
        $architechture = strtolower(\EnvUtil::getEnv('APP_ARCHITECTURE') ?: '');
        $multiArchitechtures = ['multi', 'multi-tier'];

        return in_array($architechture, $multiArchitechtures, true);
    }
}
if (!function_exists('getAppUrl')) {
    function getAppUrl()
    {
        return strtolower(\EnvUtil::getEnv('APP_URL') ?: '');
    }
}

if (!function_exists('getAdminUrl')) {
    function getAdminUrl()
    {
        return strtolower(\EnvUtil::getEnv('BACKEND_URL') ?: '');
    }
}

if (!function_exists('env')) {
    function env($key, $default = null)
    {
        $value = \EnvUtil::getEnv($key);
        return $value !== null ? $value : $default;
    }
}
