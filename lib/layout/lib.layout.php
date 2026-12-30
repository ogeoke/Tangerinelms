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

use Tangerine365\lib\Session\SessionManager;

class Layout
{
    public const LAYOUT_LMS = 'lms';
    public const LAYOUT_HOME = 'home';
    public const LAYOUT_ADM = 'adm';
    public const LAYOUT_LMS_USER = 'lms_user';

    protected static $_lang = false;

    public static function templateList()
    {
        $templ_array = [];
        $templ = dir(_templates_ . '/');
        while ($elem = $templ->read()) {
            if ((is_dir(_templates_ . '/' . $elem)) && $elem[0] != '.' && $elem[0] != '_') {
                $templ_array[] = $elem;
            }
        }
        closedir($templ->handle);

        sort($templ_array);

        return $templ_array;
    }

    public static function charset()
    {
        return 'utf-8';
    }

    public static function lang_code()
    {
        if (!self::$_lang) {
            self::$_lang = \Tangerine365\lib\Tangerine365::langManager()->getLanguageInfo(Lang::get());
        }
        if (!isset(self::$_lang->lang_browsercode)) {
            return 'en';
        }

        $browser_code = self::$_lang->lang_browsercode;
        $pos = strpos($browser_code, ';');
        if ($pos !== false) {
            $browser_code = substr($browser_code, 0, $pos);
        }

        return $browser_code;
    }

    public static function title($customTitle = null)
    {
        if (!empty($customTitle)) {
            $pageName = $customTitle;
        } else {
            $pageName = getPageName();
        }


        if (\Tangerine365\lib\OneGov\OneGovAuthService::is1Gov()) {
            return (is1GovSource() ? 'Gov Knowledge' : 'Tangerine365') . ' | ' . $pageName;
        }

        return Tangerine365\lib\Get::sett('page_title', 'Tangerine365') . ' | ' . $pageName;
    }

    public static function description()
    {
        return '';
    }

    public static function keyword()
    {
        return '';
    }

    public static function path()
    {
        return Tangerine365\lib\Get::tmpl_path('base');
    }

    public static function meta()
    {
        return '<meta http-equiv="Content-Type" content="text/html; charset=' . self::charset() . '" />' . "\n"
            . "\t\t" . '<meta name="Copyright" content="' . Tangerine365\lib\Get::sett('owned_by', 'Copyright &copy; forma.lms') . '" />' . "\n"
            . "\t\t" . '<meta name="Generator" content="www.tangerine365.com ' . Tangerine365\lib\Get::sett('core_version', '') . '" />' . "\n"
            . "\t\t" . '<link rel="Copyright" href="http://www.tangerine365.com/copyright" title="Copyright Notice" />' . "\n"
            . "\t\t" . '<link rel="Author" href="http://www.tangerine365.com/about" title="About" />' . "\n";
    }

    protected static function getIndexableSeoRoutes(): array
    {
        return [
            '/',
            '/index.php?r=adm/homepage/show',
        ];
    }

    protected static function normalizeRequestSeoRoute(?string $requestUri = null, ?string $scriptName = null): string
    {
        $requestUri = $requestUri ?? ($_SERVER['REQUEST_URI'] ?? '/');
        $scriptName = $scriptName ?? ($_SERVER['SCRIPT_NAME'] ?? '');

        $path = parse_url($requestUri, PHP_URL_PATH) ?: '/';
        $query = parse_url($requestUri, PHP_URL_QUERY) ?: '';
        $basePath = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');

        if ($basePath !== '' && $basePath !== '.' && $basePath !== '/' && strpos($path, $basePath) === 0) {
            $path = substr($path, strlen($basePath));
            if ($path === '') {
                $path = '/';
            }
        }

        $path = '/' . ltrim($path, '/');

        return $query !== '' ? $path . '?' . $query : $path;
    }

    public static function isIndexableSeoRoute(?string $requestUri = null, ?string $scriptName = null): bool
    {
        return in_array(self::normalizeRequestSeoRoute($requestUri, $scriptName), self::getIndexableSeoRoutes(), true);
    }

    public static function getRobotsMeta(?string $requestUri = null, ?string $scriptName = null): string
    {
        if (defined('_verifycert_') && ($_GET['r'] ?? '') === _verifycert_) {
            return 'noindex,nofollow,noarchive';
        }

        return self::isIndexableSeoRoute($requestUri, $scriptName) ? 'index,follow' : 'noindex,follow';
    }

    public static function getCanonicalUrl(?string $requestUri = null, ?string $scriptName = null): string
    {
        // Determine scheme
        $https = $_SERVER['HTTPS'] ?? null;
        $xfp = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? null;
        $scheme = 'http';
        if (!empty($https) && strtolower($https) !== 'off') {
            $scheme = 'https';
        } elseif (!empty($xfp) && strtolower($xfp) === 'https') {
            $scheme = 'https';
        } elseif (!empty($_SERVER['REQUEST_SCHEME'])) {
            $scheme = $_SERVER['REQUEST_SCHEME'];
        }

        $host = $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost');

        // Compute base path from script name
        $script = $scriptName ?? ($_SERVER['SCRIPT_NAME'] ?? '');
        $basePath = rtrim(str_replace('\\', '/', dirname($script)), '/');
        $basePath = ($basePath === '' || $basePath === '.') ? '' : $basePath;

        $url = $scheme . '://' . $host;
        if ($basePath !== '') {
            $url .= $basePath;
        }
        // Ensure trailing slash
        if (substr($url, -1) !== '/') {
            $url .= '/';
        }

        return $url;
    }

    public static function resetter()
    {
        echo '<link rel="stylesheet" type="text/css" href="' . Layout::path() . 'style/reset-fonts-grids.css" />';
        if (!self::$_lang) {
            self::$_lang = \Tangerine365\lib\Tangerine365::langManager()->getLanguageInfo(Lang::get());
        }
        if (isset(self::$_lang->lang_direction) && self::$_lang->lang_direction == 'rtl') {
            echo '<link rel="stylesheet" type="text/css" href="' . Layout::path() . 'style/reset-fonts-grids-rtl.css" />';
        }
    }

    public static function GetResetter()
    {
        $retval = '<link rel="stylesheet" type="text/css" href="' . Layout::path() . 'style/reset-fonts-grids.css" />' . "\n";
        if (!self::$_lang) {
            self::$_lang = \Tangerine365\lib\Tangerine365::langManager()->getLanguageInfo(Lang::get());
        }
        if (isset(self::$_lang->lang_direction) && self::$_lang->lang_direction == 'rtl') {
            $retval .= '<link rel="stylesheet" type="text/css" href="' . Layout::path() . 'style/reset-fonts-grids-rtl.css" />' . "\n";
        }

        return $retval;
    }

    public static function rtl()
    {
        if (!self::$_lang) {
            self::$_lang = \Tangerine365\lib\Tangerine365::langManager()->getLanguageInfo(Lang::get());
        }
        if (isset(self::$_lang->lang_direction) && self::$_lang->lang_direction == 'rtl') {
            echo '<link rel="stylesheet" type="text/css" href="' . Layout::path() . 'style/base-rtl.css" />';
        }
    }

    public static function highContrast()
    {
        $html = '';
        if (getAccessibilityStatus() == true) {
            $cookieName = "high_contrast";
            if (isset($_COOKIE[$cookieName])) {
                $cookieValue = 0;
                $label = Lang::t('_DISABLE_HIGH_CONTRAST', 'screen_reader');
            } else {
                $cookieValue = 1;
                $label = Lang::t('_ENABLE_HIGH_CONTRAST', 'screen_reader');
            }
            $html .= "<div class='pull-right'>
                        <a href='index.php?r=adm/homepage/enableHighContrast&enabled=$cookieValue'>$label</a>
                     </div>";
        }
        return $html;
    }

    public static function highContrastCss()
    {
        if (getAccessibilityStatus() && isset($_COOKIE["high_contrast"])) {
            return 'highcontrast.';
        } else {
            return '';
        }
    }

    public static function zone($zone_name)
    {
        return $GLOBALS['page']->getContent($zone_name);
    }

    public static function lang_flag()
    {
        $lang_sel = Lang::get();
        $langs_var = \Tangerine365\lib\Tangerine365::langManager()->getAllLanguages();
        if (count($langs_var) <= 1) {
            return '';
        }

        $html = '<ul id="language_selection">';
        foreach ($langs_var as $k => $v) {
            $html .= '<li><a ' . ($v[0] == $lang_sel ? 'class="current" ' : '')
                . 'href="' . (isset($args['redirect_on']) ? $args['redirect_on'] : 'index.php')
                . '?special=changelang&amp;new_lang=' . rawurlencode($v[0]) . '" title="' . $v[1] . '">'
                . Tangerine365\lib\Get::img('language/' . rawurlencode($v[0]) . '.png', $v[0])
                . '</a></li>';
        }
        $html .= '</ul>';

        return $html;
    }

    /**
     * Return the complete code for the lms cart.
     *
     * @return string
     */
    public static function cart()
    {
        require_once _lms_ . '/lib/lib.cart.php';
        Learning_Cart::init();

        $html = '<div id="cart_box" class="cart_box" style="display:' . (Learning_Cart::cartItemCount() == 0 ? 'none' : 'inline') . ';">';
        $html .= '<a id="cart_action" href="index.php?r=cart/show"><span>' . Lang::t('_SHOPPING_CART', 'catalogue')
            . ' <sub class="num_notify" id="cart_element">' . Learning_Cart::cartItemCount() . '</sub></span></a></div>';

        return $html;
    }

    /**
     * Build the restyled layout for lang selection.
     *
     * @return string
     */
    public static function buildLanguages()
    {
        $r = Tangerine365\lib\Get::req('r', DOTY_MIXED, '');
        $lang_sel = Lang::get();
        $lang_model = new LangAdm();
        $lang_list = $lang_model->getLangListNoStat(false, false, 'lang_description', 'ASC');

        $server_query_string = $_SERVER['QUERY_STRING'];
        $pos = strpos($server_query_string, 'special=changelang&new_lang=');
        if ($pos !== false) {
            if ($pos == 0) {
                $pos = 1;
            }
            if ($server_query_string[$pos - 1] === '&') {
                $pos = $pos - 1;
            }
            $server_query_string = substr($server_query_string, 0, $pos);
        }

        $html = '<ul class="list-inline" id="language_selection">';
        foreach ($lang_list as $lang) {
            $html .= '<li><a aria-label="' . Lang::t('_DEFAULT_LANGUAGE') . ' ' . $lang->lang_code . '" class="lang-sprite lang_' . strtolower(str_replace(' ', '_', $lang->lang_code)) . ($lang->lang_code == $lang_sel ? ' current' : '') . '"'
                . ' href="' . (isset($args['redirect_on']) ? $args['redirect_on'] : 'index.php')
                . '?' //.($r !== '' ? '?r='.$r.'&amp;' : '?')
                . ($server_query_string !== '' ? str_replace('&', '&amp;', $server_query_string) . '&amp;' : '')
                . 'special=changelang&new_lang=' . rawurlencode($lang->lang_code) . '" title="' . $lang->lang_description . '">'
                . '</a></li>';
        }
        $html .= '</ul>';

        return $html;
    }

    /**
     * Return the complete code for change lang dropdown.
     *
     * @return string
     */
    public static function change_lang()
    {
        $lang_sel = Lang::get();

        $lang_model = new LangAdm();
        $lang_list = $lang_model->getLangListNoStat(false, false, 'lang_description', 'ASC');

        $server_query_string = $_SERVER['QUERY_STRING'];
        $pos = strpos($server_query_string, 'special=changelang&new_lang=');

        if ($pos !== false) {
            if ($pos == 0) {
                $pos = 1;
            }
            if ($server_query_string[$pos - 1] === '&') {
                $pos = $pos - 1;
            }
            $server_query_string = substr($server_query_string, 0, $pos);
        }

        $html = '<div class="dropdown">';

        $options = [];
        foreach ($lang_list as $keyLang => $lang) {
            if ($keyLang !== $lang_sel) {
                $href = isset($args['redirect_on']) ? $args['redirect_on'] : 'index.php';
                //			$href .= '?' . $server_query_string !== '' ? str_replace('&', '&amp;', $server_query_string).'&amp;' : '';
                $href .= '?s&special=changelang&amp;new_lang=' . rawurlencode($lang->lang_code);

                $options[] = '<a class="dropdown-item" href="' . $href . '">' . $lang->lang_description . '</a>';
            } else {
                $html .= '<a id="change_language" class="dropdown-toggle" href="#" data-toggle="dropdown">' . $lang->lang_description . '<i data-lucide="chevron-down"></i></a>';
                $html .= '<div class="dropdown-menu" aria-labelledby="change_language">';
            }
        }

        foreach ($options as $option) {
            $html .= $option;
        }

        //		echo var_dump($href);
        //        die();

        $html .= '</div>';
        $html .= '</div>';

        return $html;
    }

    /**
     * Return the code for the catalogue link.
     *
     * @return string
     */
    public static function get_catalogue()
    {
        $html = '';
        if (HomepageAdm::staticIsCatalogToShow()) {
            $eventResult = Events::trigger('lms.catalogue.external.showing', ['catalogueLink' => _homecatalog_]);
            $html = '<a class="forma-button forma-button-v1" href="index.php?r=' . $eventResult['catalogueLink'] . '">' . Lang::t('_CATALOGUE', 'standard') . '</a>';
        }

        return $html;
    }

    public static function lang_dropdown()
    {
        $lang_sel = Lang::get();
        $langs_var = \Tangerine365\lib\Tangerine365::langManager()->getAllLanguages();

        $html = Form::openForm('language_selection', '?special=changelang')
            . '<select id="new_lang" name="new_lang" onchange="submit();">';
        foreach ($langs_var as $k => $v) {
            $html .= '<option value="' . rawurlencode($v[0]) . '"' . ($v[0] == $lang_sel ? ' selected="selected"' : '') . '>'
                . $v[0]
                . '</option>';
        }
        $html .= '</select>'
            . Form::closeForm();

        return $html;
    }

    public static function render($layout, $dataForView = [])
    {
        $session = SessionManager::getInstance()->getSession();

        if ($session->has('template') && $session->get('template') !== getTemplate() && \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() == ADMIN_GROUP_GODADMIN && defined('CORE') && CORE === true) {
            // if ($session->has('template') && $session->get('template') !== getTemplate() && \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() == ADMIN_GROUP_GODADMIN && CORE === true) {
            $msgChangeTemplate = Lang::t('_MSG_CHANGE_TEMPLATE', 'standard');
            $msgChangeTemplate = !empty($session->get('template')) ? str_replace('[template_name]', $session->get('template'), $msgChangeTemplate) : '';
            $msgChangeTemplate = str_replace('[template_min_version]', \Tangerine365\lib\Version\VersionChecker::getMinimumTemplateVersion(), $msgChangeTemplate);

            if (!empty($msgChangeTemplate)) {
                UIFeedback::notice($msgChangeTemplate);
            }
        }
        $browser = Tangerine365\lib\Get::user_agent();
        header('Content-Type: text/html; charset=' . self::charset() . '');
        if ($browser !== 'msie') {
            $intest = '<?xml version="1.0" encoding="' . self::charset() . '"?' . '>' . "\n";
        }

        //check custom layout
        $clientName = strtolower(getClientName());
        $layoutFile = $layout;
        $layoutPath = _templates_ . '/' . getTemplate() . '/layout/';
        $custmoLayoutPath = _templates_ . '/' . getTemplate() . '/layout/custom/';
        if (!empty($clientName)) {
            $layoutFile = $layout . '_' . $clientName;
        }

        ob_start();
        if (file_exists($custmoLayoutPath . $layoutFile . '.html.twig') || file_exists($custmoLayoutPath . $layoutFile . '.php')) {
            if (file_exists($custmoLayoutPath . $layoutFile . '.html.twig')) {
                $dataforview = array_merge($dataForView, self::PrepareInclude($layout));

                echo Tangerine365\appCore\Template\TwigManager::getInstance()->render($layoutFile . '.html.twig', $dataforview, $custmoLayoutPath);
            } else {
                include $custmoLayoutPath . $layoutFile . '.php';
            }
        } else {
            if (file_exists($layoutPath . $layout . '.html.twig')) {
                $dataforview = array_merge($dataForView, self::PrepareInclude($layout));
                echo Tangerine365\appCore\Template\TwigManager::getInstance()->render($layout . '.html.twig', $dataforview, $layoutPath);
            } else {
                include $layoutPath . $layout . '.php';
            }
        }
        echo self::versionAssets(ob_get_clean());
    }

    /**
     * Points every local script and stylesheet of the page at its file's modification time (?v=<mtime>, replacing
     * any v= already there), so browsers fetch a file again as soon as it changes instead of a cached old copy.
     */
    public static function versionAssets(string $html): string
    {
        static $mtimes = [];
        $base = realpath(_base_);
        $script = $_SERVER['SCRIPT_FILENAME'] ?? '';
        $scriptDir = dirname($script);
        // the URL path of the application root, e.g. /lms for /var/www/html/lms
        $rootUrl = str_starts_with($script, $base) ? substr($_SERVER['SCRIPT_NAME'] ?? '', 0, -strlen(substr($script, strlen($base)))) : '';

        return preg_replace_callback('/\b(src|href)=(["\'])([^"\'?#\s]+\.(?:js|css))(\?[^"\'#]*)?\2/i', function ($m) use (&$mtimes, $base, $scriptDir, $rootUrl) {
            $url = parse_url($m[3]);
            if ($url === false || (isset($url['host']) && $url['host'] !== ($_SERVER['HTTP_HOST'] ?? '') && $url['host'] . ':' . ($url['port'] ?? '') !== ($_SERVER['HTTP_HOST'] ?? ''))) {
                return $m[0];
            }
            $path = $url['path'] ?? '';
            if ($path === '') {
                return $m[0];
            }
            $file = $path[0] === '/'
                ? ($rootUrl !== '' && !str_starts_with($path, $rootUrl . '/') ? null : $base . substr($path, strlen($rootUrl)))
                : $scriptDir . '/' . $path;
            if ($file === null) {
                return $m[0];
            }
            if (!array_key_exists($file, $mtimes)) {
                $real = realpath($file);
                $mtimes[$file] = ($real && str_starts_with($real, $base) && is_file($real)) ? filemtime($real) : null;
            }
            if (!$mtimes[$file]) {
                return $m[0];
            }
            $query = preg_replace('/(^|&amp;|&)v=[^&]*/', '', ltrim($m[4] ?? '', '?'));
            $query = trim(preg_replace('/^(&amp;|&)/', '', $query));

            return $m[1] . '=' . $m[2] . $m[3] . '?' . ($query !== '' ? $query . '&amp;' : '') . 'v=' . $mtimes[$file] . $m[2];
        }, $html);
    }

    public static function PrepareInclude($whichLayout)
    {
        $debug = $GLOBALS['cfg']['do_debug'] ?? false;
        $minimized = ($debug ? '' : '.min');
        $retArray = [
            'debug' => $debug,
            'robots_meta' => self::getRobotsMeta(),
            'canonical_url' => self::getCanonicalUrl(),
        ];
        // base.html.twig
        $retArray['jqueryLib'] = JQueryLib::loadJQuery($minimized);
        $retArray['boostrap'] = JQueryLib::loadBootstrap($minimized);
        $retArray['main_style'] = JQueryLib::loadTangerineScripts($minimized);
        $retArray['locale_calendar'] = JQueryLib::loadCalenderLocal();
        $retArray['jsAddons'] = JQueryLib::loadJsAddons($minimized);
        $retArray['cssAddons'] = JQueryLib::loadCssAddons($minimized);

        if (file_exists(_templates_ . '/' . getTemplate() . '/style/custom.css')) {
            $customCssPath = $GLOBALS['where_templates_relative'] . '/' . getTemplate() . '/style/custom.css';
            $retArray['custom_css_path'] = str_replace('/./', '/', $customCssPath);
        }
        switch ($whichLayout) {
            case self::LAYOUT_HOME:
                $retArray['jsAddons'] = JQueryLib::loadJsAddons($minimized, null, 'datepicker');
                $retArray['cssAddons'] = JQueryLib::loadCssAddons($minimized, null, 'datepicker');

                $retArray['copyright'] = self::copyright();
                $retArray['external_page'] = LoginLayout::external_page();
                $retArray['homepage_text'] = Lang::t('_HOMEPAGE', 'login');
                $retArray['intro_text'] = Lang::t('_INTRO_STD_TEXT', 'login');
                $retArray['lang_number'] = LoginLayout::lang_number();

                if ($GLOBALS['maintenance'] != 'on') {
                    $retArray['changeLanguage_text'] = Lang::t('_CHANGELANG', 'register');
                    $retArray['changeLanguageBox'] = self::change_lang();
                    $retArray['service_msg'] = LoginLayout::service_msg();
                    $retArray['layout_zone_footer'] = self::zone('footer');
                    $retArray['login_links'] = LoginLayout::links();
                } else {
                    $retArray['configuration_maintenance_text'] = Lang::t('_MAINTENANCE', 'configuration');
                    $retArray['login_maintenance_text'] = Lang::t('_MAINTENANCE', 'login');
                }

                $retArray['login_box_css'] = 'login-box';

                if ($GLOBALS['framework']['course_block'] == 'on' and $GLOBALS['maintenance'] != 'on') {
                    $retArray['catalogue'] = self::get_catalogue();
                }
                break;
            case self::LAYOUT_LMS_USER:
                $retArray['resetter'] = self::GetResetter();
                break;
            case self::LAYOUT_ADM:
                $exclude_widget[] = 'swipe';   // do not need swipe on admin menu
                $retArray['jsAddons'] = JQueryLib::loadJsAddons($minimized, $exclude_widget);
                $retArray['cssAddons'] = JQueryLib::loadCssAddons($minimized, $exclude_widget);
                break;
            case self::LAYOUT_LMS:
                $courseMenu = Layout::courseMenu();
                $retArray = array_merge($courseMenu, $retArray);

                if (SessionManager::getInstance()->getSession()->has('direct_play') && !empty(SessionManager::getInstance()->getSession()->get('direct_play'))) {
                    $retArray['direct_play'] = '<div class="yui-b">' . Layout::zone('content') . '</div>';
                } else {
                    $retArray['direct_play'] = Layout::zone('content');
                }
                break;
            default:
                break;
        }

        return $retArray;
    }

    /** Whether request route $r ("lms/lo/show") is the menu item's mvc path, written with or without the "lms/" prefix. */
    private static function sameRoute(string $r, string $mvcPath): bool
    {
        $strip = static function (string $route): string {
            return preg_replace('#^lms/#', '', strtolower(trim($route, '/')));
        };

        return $r !== '' && $strip($r) === $strip($mvcPath);
    }

    /**
     * Controller of a route ("lms/coursereport/testvote" -> "coursereport"), with the pages a plugin adds to a menu
     * item's screen counted as that item's: the proctoring review is opened from the grade book.
     */
    private static function routeController(string $route): string
    {
        $parts = explode('/', preg_replace('#^lms/#', '', strtolower(trim($route, '/'))));
        $controller = $parts[0] ?? '';

        return ['proctorpro' => 'coursereport'][$controller] ?? $controller;
    }

    public static function courseMenu()
    {
        $sessionIdCourse = SessionManager::getInstance()->getSession()->get('idCourse');
        if (!\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous() && $sessionIdCourse) {
            $db = \Tangerine365\db\DbConn::getInstance();

            $query_course = 'SELECT name, img_course FROM %lms_course WHERE idCourse = ' . $sessionIdCourse . ' ';
            $course_data = $db->query($query_course);
            $path_course = $GLOBALS['where_files_relative'] . '/appLms/' . Tangerine365\lib\Get::sett('pathcourse') . '/';
            while ($course = $db->fetch_obj($course_data)) {
                $course_name = $course->name;
                $course_img = (empty($course->img_course) || is_null($course->img_course) || !is_file($path_course . $course->img_course)) ? Tangerine365\lib\Get::tmpl_path() . 'images/course/course_nologo.png' : $path_course . $course->img_course;
            }

            // get select menu
            $id_list = [];
            $dropdown_menu = [];
            $query = 'SELECT idMain AS id, name FROM %lms_menucourse_main WHERE idCourse = ' . $sessionIdCourse . ' ORDER BY sequence';
            $re_main = $db->query($query);

            $main_menu_id = Tangerine365\lib\Get::req('id_main_sel', DOTY_INT, 0);
            $module_menu_id = Tangerine365\lib\Get::req('id_module_sel', DOTY_INT, 0);

            if ($main_menu_id > 0) {
                SessionManager::getInstance()->getSession()->set('current_main_menu', $main_menu_id);
                SessionManager::getInstance()->getSession()->save();
            }

            if ($module_menu_id > 0) {
                SessionManager::getInstance()->getSession()->set('sel_module_id', $module_menu_id);
                SessionManager::getInstance()->getSession()->save();
            }

            while ($main = $db->fetch_obj($re_main)) {
                $checkperm_under = false; //permesso di visualizzazione del menu principale

                $slider_menu = [];
                $query_menu = 'SELECT mo.idModule AS id, mo.module_name, mo.default_op, mo.default_name, mo.token_associated AS token, mo.mvc_path, under.idMain AS id_main, under.my_name
                            FROM %lms_module AS mo JOIN %lms_menucourse_under AS under ON (mo.idModule = under.idModule) WHERE under.idCourse = ' . $sessionIdCourse . '
                            AND under.idMain = ' . $main->id . ' ORDER BY under.idMain, under.sequence';

                $re_menu_voice = $db->query($query_menu);

                while ($obj = $db->fetch_obj($re_menu_voice)) {
                    // checkmodule module
                    if (checkPerm($obj->token, true, $obj->module_name)) {
                        $GLOBALS['module_assigned_name'][$obj->module_name] = ($obj->my_name != '' ? $obj->my_name : Lang::t($obj->default_name, 'menu_course'));

                        $slider_menu[] = [
                            'id_submenu' => $obj->id,
                            'name' => $GLOBALS['module_assigned_name'][$obj->module_name],
                            'selected' => ($obj->id === '' . SessionManager::getInstance()->getSession()->get('sel_module_id') ? true : false),
                            // the page shown is this item's module: 'selected' alone stays on the last item clicked, also
                            // on pages outside the menu (course info, tracking), so the breadcrumb only names a current item
                            'current' => $obj->mvc_path != ''
                                ? self::sameRoute((string) \Tangerine365\lib\Get::req('r', DOTY_STRING, ''), (string) $obj->mvc_path)
                                : \Tangerine365\lib\Get::req('modname', DOTY_STRING, '') === $obj->module_name,
                            // the page shown belongs to this item's screen (another task of its controller, another op of its
                            // module): its area is the one to show, whatever link led here
                            'owns' => $obj->mvc_path != ''
                                ? self::routeController((string) \Tangerine365\lib\Get::req('r', DOTY_STRING, '')) === self::routeController((string) $obj->mvc_path)
                                    && (string) \Tangerine365\lib\Get::req('r', DOTY_STRING, '') !== ''
                                : \Tangerine365\lib\Get::req('modname', DOTY_STRING, '') === $obj->module_name,
                            'link' => ($obj->mvc_path != ''
                                ? 'index.php?r=' . $obj->mvc_path . '&id_module_sel=' . $obj->id . '&id_main_sel=' . $obj->id_main
                                : 'index.php?modname=' . $obj->module_name . '&op=' . $obj->default_op . '&id_module_sel=' . $obj->id . '&id_main_sel=' . $obj->id_main),
                        ];

                        $checkperm_under = true; // Posso visualizzare il menu principale
                    } // end if checkPerm
                } // end while

                if ($checkperm_under == true) { // Se ho almeno un permesso sul menu under, visualizzo il menu principale
                    $dropdown_menu[] = [
                        // 'submenu'=> array(),
                        'id_menu' => $main->id,
                        'slug' => strtolower(str_replace(' ', '-', $main->name)),
                        'name' => Lang::t($main->name, 'menu_course', false, false, $main->name),
                        'link' => $slider_menu[0]['link'],
                        'selected' => ($main->id === '' . SessionManager::getInstance()->getSession()->get('current_main_menu') ? true : false),
                        'slider_menu' => $slider_menu,
                    ];

                    $id_list[] = '"menu_lat_' . $main->id . '"';
                }
            }

            // the area follows the page shown: the menu item that is this page (or whose screen it belongs to) selects its
            // area and itself, also when the link that led here carried no id_main_sel (redirects, the proctoring
            // review, a report's sub-pages). Pages outside every menu keep the last area chosen.
            // several items can be pages of one module (stats: User stats and Learning object stats): the one whose op
            // is the page shown wins, then the item last clicked (an op that is no menu item, e.g. one learning object),
            // then the first
            // a sub-page names the menu op it belongs to (stats: one learner belongs to User stats, one object to
            // Learning object stats); a menu page is its own op
            $op = (string) ($GLOBALS['course_menu_op'] ?? \Tangerine365\lib\Get::req('op', DOTY_STRING, ''));
            $lastClicked = (string) SessionManager::getInstance()->getSession()->get('sel_module_id');
            $owner = null;
            foreach (['current', 'owns'] as $match) {
                $candidates = [];
                foreach ($dropdown_menu as $m => $main) {
                    foreach ($main['slider_menu'] as $i => $item) {
                        if (!empty($item[$match])) {
                            $candidates[] = [$m, $i, $item];
                        }
                    }
                }
                foreach ([
                    function ($item) use ($op) { return $op !== '' && strpos($item['link'], '&op=' . $op . '&') !== false; },
                    function ($item) use ($lastClicked) { return $lastClicked !== '' && (string) $item['id_submenu'] === $lastClicked; },
                    function () { return true; },
                ] as $prefer) {
                    foreach ($candidates as [$m, $i, $item]) {
                        if ($owner === null && $prefer($item)) {
                            $owner = [$m, $i];
                        }
                    }
                }
                if ($owner !== null) {
                    break;
                }
            }
            if ($owner !== null) {
                [$m, $i] = $owner;
                foreach ($dropdown_menu as $k => $main) {
                    $dropdown_menu[$k]['selected'] = ($k === $m);
                    foreach ($main['slider_menu'] as $j => $item) {
                        $dropdown_menu[$k]['slider_menu'][$j]['selected'] = ($k === $m && $j === $i);
                    }
                }
                SessionManager::getInstance()->getSession()->set('current_main_menu', (int) $dropdown_menu[$m]['id_menu']);
                SessionManager::getInstance()->getSession()->set('sel_module_id', (int) $dropdown_menu[$m]['slider_menu'][$i]['id_submenu']);
                SessionManager::getInstance()->getSession()->save();
            } elseif (SessionManager::getInstance()->getSession()->get('current_main_menu') === 0) {
                $dropdown_menu[0]['selected'] = true;
            }
            // horizontal menu
            $courseAlms = new CourseAlms();
            $courseStats = $courseAlms->getCourseCompletedPercentage($sessionIdCourse, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());

            $stats = [];
            if (SessionManager::getInstance()->getSession()->has('is_ghost') || SessionManager::getInstance()->getSession()->get('is_ghost') !== true) {
                // the course descriptor is not loaded when the session's course changed in another tab
                $courseDescriptor = \Tangerine365\lib\Tangerine365::course();
                if ($courseDescriptor && $courseDescriptor->getValue('show_time') == 1) {
                    $tot_time_sec = TrackUser::getUserPreviousSessionCourseTime(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $sessionIdCourse);
                    $partial_time_sec = TrackUser::getUserCurrentSessionCourseTime($sessionIdCourse);
                    $tot_time_sec += $partial_time_sec;

                    $hours = (int)($partial_time_sec / 3600);
                    $minutes = (int)(($partial_time_sec % 3600) / 60);
                    $seconds = (int)($partial_time_sec % 60);
                    if ($minutes < 10) {
                        $minutes = '0' . $minutes;
                    }
                    if ($seconds < 10) {
                        $seconds = '0' . $seconds;
                    }
                    $partial_time = ($hours != 0 ? $hours . 'h ' : '') . $minutes . 'm '; //.$seconds.'s ';

                    $hours = (int)($tot_time_sec / 3600);
                    $minutes = (int)(($tot_time_sec % 3600) / 60);
                    $seconds = (int)($tot_time_sec % 60);
                    if ($minutes < 10) {
                        $minutes = '0' . $minutes;
                    }
                    if ($seconds < 10) {
                        $seconds = '0' . $seconds;
                    }
                    $tot_time = ($hours != 0 ? $hours . 'h ' : '') . $minutes . 'm '; //.$seconds.'s ';

                    $stats['user_stats']['show_time']['partial_time'] = $partial_time;

                    $stats['user_stats']['show_time']['total_time'] = $tot_time;
                }
            }

            // who is online ---------------------------------------------------------
            $stats['user_stats']['who_is_online']['type'] = \Tangerine365\lib\Tangerine365::course()->getValue('show_who_online');
            $stats['user_stats']['who_is_online']['user_online'] = TrackUser::getWhoIsOnline($sessionIdCourse);

            $total = getNumCourseItems(
                $sessionIdCourse,
                false,
                \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(),
                false
            );
            $tot_complete = getStatStatusCount(
                \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(),
                $sessionIdCourse,
                ['completed', 'passed']
            );

            $tot_incomplete = $total - $tot_complete;

            $tot_failed = getStatStatusCount(
                \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(),
                $sessionIdCourse,
                ['failed']
            );
            // print first pannel

            // print progress bar -------------------------------------------------
            if (\Tangerine365\lib\Tangerine365::course()->getValue('show_progress') == 1) {
                $show_progress = true;
                require_once _lms_ . '/lib/lib.stats.php';


                $tot_passed = getStatStatusCount(
                    \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(),
                    $sessionIdCourse,
                    ['passed']
                );


                $stats['course_stats']['materials'] = $total;
                $stats['course_stats']['materials_complete'] = $tot_complete;
                $stats['course_stats']['materials_incomplete'] = $tot_incomplete;
                //$stats['course_stats']['materials_passed'] = $tot_passed;
                //$stats['course_stats']['materials_failed'] = $tot_failed;
            } else {
                $show_progress = false;
            }

            return [
                'dropdown' => $dropdown_menu,
                'course_name' => $course_name,
                'show_progress' => $show_progress,
                'course_img' => $course_img,
                'stats' => [
                    'total' => $total,
                    'total_complete' => $tot_complete,
                    'total_failed' => $tot_failed,
                    'perc_completed' => $courseStats['complete_percentage'],
                    'perc_failed' => $courseStats['failed_percentage'],
                ],
                'modal_stats' => $stats,
                // 1Gov course header: the learner's status on the course (courseuser.status)
                'user_status' => useNewUi() ? self::courseUserStatus((int) $sessionIdCourse) : null,
            ];
        }

        // no course in the session (or an anonymous user): no course menu
        return [];
    }

    /** ['code' => courseuser.status, 'label' => its translated name], or null when not enrolled. */
    private static function courseUserStatus(int $idCourse): ?array
    {
        $row = sql_fetch_row(sql_query('SELECT status FROM %lms_courseuser WHERE idCourse = ' . $idCourse
            . ' AND idUser = ' . (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()));
        if (!$row) {
            return null;
        }
        require_once _lms_ . '/lib/lib.subscribe.php';

        return ['code' => (int) $row[0], 'label' => (new CourseSubscribe_Manager())->getUserStatusTr((int) $row[0])];
    }

    public static function copyright()
    {
        $html = '
    <div class="layout_footer-container">
      <div class="layout_footer-logo">
        <img src="' . self::getAppLogo('secondary') . '" alt=""/>
      </div>

      <p class="powered_by">
        <span class="ownedby"> &copy;' . DATE('Y') . ' ' . trim(Tangerine365\lib\Get::sett('owned_by', 'Tangerine365')) . '. All rights reserved.' . '</span>
        <br />
      </p>
    </div>';
        return $html;
    }

    public static function getCopyright()
    {
        if (\Tangerine365\lib\OneGov\OneGovAuthService::is1Gov() && !is1GovSource()) {
            return "&copy;" . DATE('Y') . " Tangerine365. All rights reserved.";
        }
        $content = "&copy;" . DATE('Y') . " " . trim(Tangerine365\lib\Get::sett('title_organigram_chart', 'Tangerine365')) . ". All rights reserved.";
        return $content;
    }

    /**
     * function highlight
     *    Highlight parts of text strings with HTML tags.
     *
     * @param $string string text that will be checked for parts to highlight
     * @param $key string text to be highlighted
     * @param $classname string of the highlight <span> tag, "highlight" by default
     *
     * @return string highlighted text
     **/
    public static function highlight($string, $key, $classname = 'highlight')
    {
        if ($key == false) {
            return $string;
        }

        return preg_replace('/' . $key . '/i', '<span class="highlight">$0</span>', $string);
    }

    public static function analytics()
    {
        if (Tangerine365\lib\Get::sett('google_stat_in_lms', '0') == '1' && Tangerine365\lib\Get::sett('google_stat_code', '') != '') {
            return Tangerine365\lib\Get::sett('google_stat_code');
        }
    }

    public static function cssvariables($inline = true)
    {
        $primaryColor = Tangerine365\lib\Get::sett('color_primary', '') ?: \EnvUtil::getEnv('COLOR_PRIMARY');
        $primaryLightColor = Tangerine365\lib\Get::sett('color_primary_light', '') ?: \EnvUtil::getEnv('COLOR_PRIMARY_LIGHT');
        $primaryLighterColor = Tangerine365\lib\Get::sett('color_primary_lighter', '') ?: \EnvUtil::getEnv('COLOR_PRIMARY_LIGHTER');
        $primaryTextColor = Tangerine365\lib\Get::sett('color_primary_text', '') ?: \EnvUtil::getEnv('COLOR_PRIMARY_TEXT');
        $secondaryColor = Tangerine365\lib\Get::sett('color_secondary', '') ?: \EnvUtil::getEnv('COLOR_SECONDARY');
        $secondaryTextColor = Tangerine365\lib\Get::sett('color_secondary_text', '') ?: \EnvUtil::getEnv('COLOR_SECONDARY_TEXT');
        $footerBgColor = Tangerine365\lib\Get::sett('color_footer_bg', '') ?: \EnvUtil::getEnv('COLOR_FOOTER_BG');

        // Check if this is a 1Gov instance with 1Gov source (not direct base domain access)
        $is1Gov = self::use1GovBranding();

        // Default to 1Gov logo if applicable, otherwise use custom logo setting
        if ($is1Gov) {
            $mainLogo = 'onegov_logo.png';
        } else {
            $mainLogo = Tangerine365\lib\Get::sett('main_logo', '');
        }
        $loginBgImage = Tangerine365\lib\Get::sett('login_page_bg', '');


        $logo = '';
        $logoPath = _folder_files_ . '/common/brands/';
        if (is_file($logoPath . $mainLogo)) {
            $logo = $logoPath . $mainLogo;
        }

        if (is_file($logoPath . $loginBgImage)) {
            $loginBgImage = $logoPath . $loginBgImage;
        }


        $variablesDef = [
            'color-primary' => !empty($primaryColor) ? $primaryColor : '',
            'color-primary-light' => !empty($primaryLightColor) ? $primaryLightColor : '',
            'color-primary-lighter' => !empty($primaryLighterColor) ? $primaryLighterColor : '',
            'color-primary-text' => !empty($primaryTextColor) ? $primaryTextColor : '',
            'color-secondary' => !empty($secondaryColor) ? $secondaryColor : '',
            'color-secondary-text' => !empty($secondaryTextColor) ? $secondaryTextColor : '',
            'color-footer-bg' => !empty($footerBgColor) ? $footerBgColor : '',
        ];

        $retVal = '';
        foreach ($variablesDef as $var => $val) {
            if (!empty($val)) {
                $retVal .= '--' . $var . ': ' . $val . '; ';
            }
        }
        $retData = ($inline) ? '<!-- start variables customization --> <style>' : '';
        if (!empty($retVal)) {
            $retData .= '
        :root {
            ' . $retVal . '
        }';
        }
        if (!empty($logo)) {
            $retData .= ' .auth-page__logo{
            background-image: url(' . $logo . ') !important;
            background-repeat: no-repeat !important;
          }';
        }
        if (!empty($loginBgImage)) {
            $retData .= ' .auth-page{
            background: url(' . $loginBgImage . ') !important;
          background-size: cover !important;
          background-position: center !important;
          background-repeat: no-repeat !important;
          }
          .authbg-image{
          background: url(' . $loginBgImage . ') !important;
          background-size: cover !important;
          background-position: center !important;
          background-repeat: no-repeat !important;
          }
          .bg-login{
          background: url(' . $loginBgImage . ') !important;
          background-size: cover !important;
          background-position: center !important;
          background-repeat: no-repeat !important;
          }';
        }

        $retData .= ($inline) ? '</style><!-- end variables customization -->' : '';

        return $retData;
    }

    public static function getAppLogo($logotype = 'main', $relative = false)
    {
        $path = self::path();

        // Remove '../' from the beginning of the path if present
        if (strpos($path, '../') === 0) {
            $path = substr($path, 3);
        }

        // Default 1Gov logos and favicon if this is a 1Gov instance accessed via 1Gov source
        $is1Gov = self::use1GovBranding();

        $logo = [
            'main' => $path . ($is1Gov ? 'images/onegov_logo.png' : 'images/company_logo.png'),
            'secondary' => $path . ($is1Gov ? 'images/onegov_logo_white.png' : 'images/company_logo-white.png'),
            'favicon' => $path . ($is1Gov ? 'images/onegov_favicon.png' : 'images/favicon.png'),
        ];

        // Client default logos (custom/images/<client>/logo.png, logo-white.png) replace the stock ones
        $client = strtolower((string)getClientName());
        if (!$is1Gov && $client !== '') {
            foreach (['main' => 'logo.png', 'secondary' => 'logo-white.png'] as $type => $file) {
                if (is_file(self::path() . 'custom/images/' . $client . '/' . $file)) {
                    $logo[$type] = $path . 'custom/images/' . $client . '/' . $file;
                }
            }
        }

        // Custom logo settings (unless 1Gov, where we use defaults)
        if (!$is1Gov) {
            $mainLogo = Tangerine365\lib\Get::sett('main_logo', '');
            $secondaryLogo = Tangerine365\lib\Get::sett('secondary_logo', '');
            $favicon = Tangerine365\lib\Get::sett('favicon', '');
            $logoPath = (fsMethod()) ? '/common/brands/' : _folder_files_ . '/common/brands/';

            // Update logo paths if custom logos exist
            self::updateLogoPath($logo, 'main', $mainLogo, $logoPath);
            self::updateLogoPath($logo, 'secondary', $secondaryLogo, $logoPath);
            self::updateLogoPath($logo, 'favicon', $favicon, $logoPath);
        }

        if (isset($logo[$logotype])) {
            if (fsMethod()) {
                return $logo[$logotype];
            }
            return $relative ? Tangerine365\lib\Get::rel_path('base') . $logo[$logotype] : Tangerine365\lib\Get::abs_path('base') . $logo[$logotype];
        }

        return '';
    }

    private static function updateLogoPath(&$logo, $type, $customLogo, $logoPath)
    {
        if (fsMethod()) {
            $logo[$type] = \Tangerine365\lib\Get::cfg("fsfilepath") . $logoPath . $customLogo;
        } else {
            if (is_file(_files_ . '/common/brands/' . $customLogo)) {
                $logo[$type] = $logoPath . $customLogo;
            }
        }
    }

    public static function cleanSlashes(string $value): string
    {
        return stripslashes($value);
    }

    public static function getClientScript()
    {
        $clientName = strtolower(getClientName());
        if (!empty($clientName)) {
            $clientScriptPath = self::path() . 'custom/' . $clientName . '.js';
            if (file_exists($clientScriptPath)) {
                return $clientScriptPath;
            }
        }

        return '';
    }

    public static function getClientStyle()
    {
        $clientName = strtolower(getClientName());
        if ($clientName === '1gov' && !self::use1GovBranding()) {
            return '';
        }
        if (!empty($clientName)) {
            $clientScriptPath = self::path() . 'custom/' . $clientName . '.css';
            if (file_exists($clientScriptPath)) {
                return $clientScriptPath;
            }
        }

        return '';
    }

    public static function getClientName()
    {
        return getClientName();
    }


    public static function getUserSidebar()
    {
    }

    public static function getAdminSidebar()
    {
    }

    public static function getFooter()
    {
        return '<footer class="main-footer">
	  &copy; ' . DATE('Y') . ' <a href="https://tangerine365.com/" target="_blank">' . trim(Tangerine365\lib\Get::sett('title_organigram_chart', 'Tangerine365')) . '</a>. All Rights Reserved.
  </footer>';
    }

    public static function getLoginLayoutData(): array
    {
        // Fetch settings
        $layoutType = \Tangerine365\lib\Get::sett('welcome_layout', 'split');
        $showLoginTitle = \Tangerine365\lib\Get::sett('show_headline', 'on') === 'on';
        $loginTitle = \Tangerine365\lib\Get::sett('welcome_headline', 'Unlock Potential. Drive Growth.');
        $showLoginLead = \Tangerine365\lib\Get::sett('show_text', 'on') === 'on';
        $loginLead = \Tangerine365\lib\Get::sett('welcome_text', 'Empower your team with Tangerine365 — your all-in-one platform for smarter onboarding, continuous learning, and workplace excellence.');
        $formPosition = \Tangerine365\lib\Get::sett('login_form_position', 'right');

        if ($layoutType == 'split' && $formPosition == 'center') {
            $formPosition = 'right';
        }

        $formOrder = $formPosition === 'left' ? 'order-0' : 'order-1';
        $bgOrder = $formPosition === 'left' ? 'order-1' : 'order-0';

        switch ($formPosition) {
            case 'left':
                $justifyClass = 'justify-content-start px-lg-5';
                break;
            case 'center':
                $justifyClass = 'justify-content-center';
                break;
            case 'right':
            default:
                $justifyClass = 'justify-content-end px-lg-5';
                break;
        }

        // Optional overlay flag
        $showOverlay = true;

        return [
            'layoutType' => $layoutType,
            'formPosition' => $formPosition,
            'formOrder' => $formOrder,
            'bgOrder' => $bgOrder,
            'justifyClass' => $justifyClass,
            'showOverlay' => $showOverlay,
            'showLoginTitle' => $showLoginTitle,
            'showLoginLead' => $showLoginLead,
            'loginTitle' => $loginTitle,
            'loginLead' => $loginLead,
        ];
    }

    public static function getNewsMarque($colorMode = 'dark')
    {
        $model = new HomepageAdm();
        $external_pages = $model->getExternalPages();

        if (empty($external_pages)) {
            return '';
        }

        $colorClass = $colorMode === 'dark' ? 'primary-color' : 'text-white';

        $marqueeItems = '';
        foreach ($external_pages as $id_page => $title) {
            $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
            $marqueeItems .= <<<HTML
        <span class="mx-4 fs-3 {$colorClass} d-inline-block">
            <i data-lucide="megaphone"></i>
            <span class="headline-text">{$safeTitle}</span>
            <a href="#" class="news-readmore fw-bold secondary-color" data-id="{$id_page}">...Read More</a>
        </span>
        HTML;
        }

        return <<<HTML
    <!-- Modern News Marquee -->
    <div class="newsdiv position-relative overflow-hidden" style="min-height: 3rem;">
        <div class="news-marquee">
            <div class="news-track ms-5">{$marqueeItems}{$marqueeItems}{$marqueeItems}</div>
        </div>
    </div>

    <!-- Modal -->
    <div class="modal center-modal modal-fill fade" data-backdrop="false" id="newsModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
      <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header primary-bg">
            <h5 class="modal-title text-white">News title</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body" id="newsModalBody">

          </div>
          <div class="modal-footer">

          </div>
        </div>
      </div>
    </div>

    <!-- Script -->
    <script>
      document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.news-readmore').forEach(btn => {
          btn.addEventListener('click', function (e) {
            e.preventDefault();
            const newsId = this.dataset.id;
            fetchNewsById(newsId);
          });
        });
      });
    </script>
    HTML;
    }

  /** One row of the bell panel: icon tile, title, and a meta line. $tone is warning, primary or danger. */
  public static function notifyItem(string $icon, string $tone, string $title, string $meta, string $href): string
  {
      $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

      return '<li class="gn-item"><a href="' . $e($href) . '">'
          . '<span class="gn-item__icon gn-item__icon--' . $tone . '"><i data-lucide="' . $icon . '" aria-hidden="true"></i></span>'
          . '<span class="gn-item__body"><span class="gn-item__title">' . $e($title) . '</span>'
          . '<span class="gn-item__meta">' . $e($meta) . '</span></span>'
          . '</a></li>';
  }

  private static function notifyEmpty(string $icon, string $title, string $text): string
  {
      return '<div class="gn-empty"><span class="gn-empty__icon"><i data-lucide="' . $icon . '" aria-hidden="true"></i></span>'
          . '<strong>' . $title . '</strong><span>' . $text . '</span></div>';
  }

  /** Approvals tab (admins): the three courses with the most learners waiting; count covers every such course. */
  public static function getCourseApprovalNotifications(): array
  {
      if (!isAdmin()) {
          return ['count' => 0, 'html' => ''];
      }

      $pendingCourses = getCoursesWithPendingApprovalRequests();
      if (empty($pendingCourses)) {
          return ['count' => 0, 'html' => ''];
      }

      $adminPath = \Tangerine365\lib\Get::rel_path('adm');
      $html = '';
      foreach (array_slice($pendingCourses, 0, 3) as $course) {
          $waiting = (int) $course['waiting_count'];
          $html .= self::notifyItem(
              'book-open',
              'warning',
              (string) $course['name'],
              $waiting . ($waiting === 1 ? ' user' : ' users') . ' awaiting approval',
              $adminPath . '/index.php?r=alms/subscription/waitinguser&id_course=' . (int) $course['idCourse']
          );
      }
      $html .= '<li class="gn-more"><a href="' . $adminPath . '/index.php?r=alms/course/show&view=waiting">View all requests</a></li>';

      return ['count' => count($pendingCourses), 'html' => $html];
  }

  /** Certificates tab: one row while any certificate is ready to download. */
  public static function getDownloadNotifications(): array
  {
      $available = (int) getUserAvailableCertificates();
      if ($available <= 0) {
          return ['count' => 0, 'html' => ''];
      }

      return [
          'count' => 1,
          'html' => self::notifyItem(
              'badge-check',
              'primary',
              'Certificates ready to download',
              $available . ($available === 1 ? ' certificate' : ' certificates') . ' in My Certificates',
              'index.php?r=lms/mycertificate/show&sop=unregistercourse'
          ),
      ];
  }

  /**
   * The bell and its modal. Rows are grouped by what they are about, in tabs:
   * Approvals (admins), Certificates (not in the admin area) and Proctoring (the ProctorPro plugin).
   */
  public static function getUserNotifications(bool $includeCertificates = true){
    $tabs = [];
    if (isAdmin()) {
        $tabs['approvals'] = ['label' => 'Approvals', 'empty' => ['user-check', 'No approvals', 'You have no course approval requests waiting.']]
            + self::getCourseApprovalNotifications();
    }
    if ($includeCertificates) {
        $tabs['downloads'] = ['label' => 'Certificates', 'empty' => ['download', 'No certificates', 'You have no certificates ready to download.']]
            + self::getDownloadNotifications();
    }
    // plugins add their own rows (<li> items from notifyItem) and how many of them are unread
    $plugin = Events::trigger('core.notifications.collect', ['html' => '', 'count' => 0]);
    $tabs['proctoring'] = ['label' => 'Proctoring', 'empty' => ['shield-check', 'No proctoring reviews', 'You have no proctored test reviews to see.'],
        'count' => (int) ($plugin['count'] ?? 0), 'html' => (string) ($plugin['html'] ?? '')];

    // At-risk Nudges: deadline reminders, in a tab of their own while there is one
    $deadlines = Events::trigger('core.notifications.deadlines', ['html' => '', 'count' => 0]);
    if (!empty($deadlines['count'])) {
        $tabs['deadlines'] = ['label' => 'Deadlines', 'empty' => ['clock', 'No deadlines', 'You have no deadline reminders.'],
            'count' => (int) $deadlines['count'], 'html' => (string) $deadlines['html']];
    }
    $total = array_sum(array_column($tabs, 'count'));
    $notifyBadge = ($total > 0) ? '<span class="badge badge-dot badge-danger position-absolute"></span>' : '';

    // open on the first tab that has rows, otherwise the first tab
    $activeKey = array_key_first($tabs);
    foreach ($tabs as $key => $tab) {
        if ($tab['count'] > 0) {
            $activeKey = $key;
            break;
        }
    }

    $buttons = '';
    $options = '';
    $panes = '';
    foreach ($tabs as $key => $tab) {
        $active = $key === $activeKey;
        $buttons .= '<li role="presentation"><button type="button" class="gn-tab' . ($active ? ' active' : '') . '" role="tab" id="gn-tab-' . $key
            . '" data-bs-toggle="tab" data-bs-target="#gn-pane-' . $key . '" aria-controls="gn-pane-' . $key
            . '" aria-selected="' . ($active ? 'true' : 'false') . '">' . $tab['label'] . '</button></li>';
        $options .= '<option value="' . $key . '"' . ($active ? ' selected' : '') . '>' . $tab['label'] . '</option>';
        $body = $tab['count'] > 0
            ? '<ul class="gn-list">' . $tab['html'] . '</ul>'
            : self::notifyEmpty(...$tab['empty']);
        $panes .= '<div class="tab-pane' . ($active ? ' active' : '') . '" id="gn-pane-' . $key . '" role="tabpanel" aria-labelledby="gn-tab-' . $key . '">'
            . $body . '</div>';
    }

    return <<<HTML
      <li class="notifications-menu">
        <a href="#" class="waves-effect waves-light bg-theme position-relative onegov-header-toggle main-header-toggle" data-bs-toggle="modal" data-bs-target="#gnModal" role="button" aria-haspopup="dialog" title="Notifications" aria-label="Notifications">
          {$notifyBadge}
          <i data-lucide="bell" class="header-icon" aria-hidden="true"></i>
        </a>
        <div class="modal fade gn-modal" id="gnModal" tabindex="-1" role="dialog" aria-labelledby="gnModalTitle" aria-hidden="true">
          <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content gn-panel">
              <div class="gn-panel__head">
                <div>
                  <div class="gn-panel__title" id="gnModalTitle">Notifications <span class="gn-panel__count">{$total}</span></div>
                  <div class="gn-panel__sub">Updates that need your attention</div>
                </div>
                <button type="button" class="gn-panel__close" data-bs-dismiss="modal" aria-label="Close"><i data-lucide="x" aria-hidden="true"></i></button>
              </div>
              <ul class="nav gn-tabs" role="tablist">{$buttons}</ul>
              <select class="gn-select" aria-label="Notification type">{$options}</select>
              <div class="tab-content">{$panes}</div>
            </div>
          </div>
        </div>
        <script>document.body.appendChild(document.getElementById('gnModal'));</script>
        <script>
          (function () {
            var m = document.getElementById('gnModal'), s = m.querySelector('.gn-select');
            s.addEventListener('change', function () { document.getElementById('gn-tab-' + s.value).click(); });
            m.addEventListener('shown.bs.tab', function (e) { s.value = e.target.id.replace('gn-tab-', ''); });
          })();
        </script>
      </li>
    HTML;
    }

    public static function getLmsNotifications()
    {
        return Notification::get();
    }

    public static function getHomeLayoutRender(string $clientName, string $task): string
    {
        if (in_array($task, ['landing', 'privacy_policy', 'terms'])) {
            return 'home_landing';
        }
        // 1Gov: the certificate verification page is a single centred page (home_onegov), not the split login screen
        if ($task === 'verifycert' && self::use1GovBranding()) {
            return 'home_onegov';
        }

        $layoutType = \Tangerine365\lib\Get::sett('welcome_layout', 'split');
        $allowedLayouts = ['split', 'card'];

        if (!in_array($layoutType, $allowedLayouts)) {
            $layoutType = 'split';
        }

        switch ($clientName) {
            case 'premiumtrust':
                return 'home';

            default:
                return "home_{$layoutType}";
        }
    }

    public static function getTabClass()
    {
        return self::useNewUi() ? 'nav nav-underline' : 'nav nav-pills';
    }

    /**
     * Whether to apply 1Gov branding (logo, favicon, colors).
     * Mirrors Util_use1GovBranding (appCore/Template/Extensions/UtilExtension.php):
     * true when the instance is 1Gov AND the request either originates from
     * the 1Gov portal, or we're in a local/dev environment (no gateway header).
     */
    /** Redesigned screens on every instance: see useNewUi() in lib/lib.utils_ext.php. */
    public static function useNewUi(): bool
    {
        return useNewUi();
    }

    public static function use1GovBranding(): bool
    {
        return \Tangerine365\lib\OneGov\OneGovAuthService::is1Gov()
            && (is1GovSource() || self::isDev());
    }

    private static function isDev(): bool
    {
        $env = strtolower(trim((string) \EnvUtil::getEnv('APP_ENV')));

        return in_array($env, ['dev', 'development', 'local'], true);
    }

    private static function isProd(): bool
    {
        $env = strtolower(trim((string) \EnvUtil::getEnv('APP_ENV')));

        return in_array($env, ['prod', 'production', 'live'], true);
    }

}
