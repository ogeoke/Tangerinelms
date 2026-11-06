<?php

/** Stand-ins for the few LMS classes the controllers and views use, so they can be run without the LMS (see integration_mysql.php). */

namespace {
    if (!defined('IN_TANGERINE365')) {
        define('IN_TANGERINE365', true);
    }
    if (!defined('_plugins_')) {
        define('_plugins_', dirname(__DIR__, 2));
    }

    class TmRedirect extends \Exception
    {
        public $url;

        public function __construct(string $url)
        {
            parent::__construct($url);
            $this->url = $url;
        }
    }

    class AdmController
    {
        public $name = '';
        public $output = '';

        public function render($view, $params = [])
        {
            extract($params);
            ob_start();
            include $this->viewPath() . '/' . $this->name . '/' . $view . '.php';
            $this->output = ob_get_clean();
        }
    }

    class LmsController extends AdmController
    {
    }

    class Util
    {
        public static function get_css(...$a) {}
        public static function get_js(...$a) {}
        public static function jump_to($url) { throw new TmRedirect((string)$url); }
    }

    class PluginManager
    {
        public static function is_plugin_active($name) { return true; }
    }

    function getContentHeader($title, $crumbs = [], $subtitle = '')
    {
        return '<h1>' . $title . '</h1><p class="sub">' . $subtitle . '</p>';
    }

    function checkPerm($token, $return = false, $module = '', $platform = '')
    {
        return !empty($GLOBALS['tm_perms'][$token]);
    }
}

namespace Tangerine365\lib {
    class Get
    {
        public static function rel_path($what) { return ''; }

        public static function site_url() { return 'https://lms.example/'; }

        public static function sett($name, $default = false) { return $GLOBALS['tm_settings'][$name] ?? $default; }
    }

    class Tangerine365User
    {
        public static function getCurrentUser() { return $GLOBALS['tm_user']; }
    }
}

namespace Plugin\TalentMarketplace {
    /** the real Plugin class needs the LMS; the controllers only call these */
    class Plugin
    {
        public static function bootstrap(): void {}

        public static function profileDataAvailable(): bool { return true; }

        public static function isAvailable(): bool { return true; }

        public static function aiAvailable(): bool { return true; }
    }

    class TmUser
    {
        public $id;

        public function __construct(int $id) { $this->id = $id; }

        public function getIdSt() { return $this->id; }

        public function isLoggedIn() { return true; }

        public function isAnonymous() { return false; }
    }
}
