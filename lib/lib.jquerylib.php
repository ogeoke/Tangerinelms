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

/**
 * Jquery handling library.
 */
class JQueryLib
{
    // public const _jquery_version = '2.2.4';
    public const _jquery_version = '3.7.1';
    //public const _jquery_ui_version = '1.13.3';
    public const _jquery_ui_version = '1.14.1';
    public const _path = 'jquery';

    public static $array_js_addons = [
        'html5support',  //  HTML5 shim and Respond.js IE8 support of HTML5 elements and media queries
        'helpdesk',
        'swipe',
        'select',
        'datepicker',
        'bootstrap-treeview',
        'datatables',
        'moment',
        'table-edits',
        'malihu-custom-scrollbar-plugin',
        'cookie',
        'sweetalert2',
        'toastr',
        'select2',
        'select2-bootstrap4-theme',
        'jscolor',
        'fslightbox',
        'clipboard',
        'kinetic',
        'jquery-scrollTo',
        'enjoyhint',
        'driver',
    ]; // malihu custom scrollbar

    public static $array_css_addons = ['table',    //  media query for table formatting
        'helpdesk',
        'swipe',
        'select',
        'datepicker',
        'datatables',
        'malihu-custom-scrollbar-plugin',
        'sweetalert2',
        'toastr',
        'select2',
        'select2-bootstrap4-theme',
        'enjoyhint',
        'driver'
    ]; // malihu custom scrollbar

    public static function loadJQuery($which_version = '')
    {
        //$jquery_core_lib = '/addons/' . self::_path . '/core/jquery' . $which_version . '.js';
        $jquery_core_lib = '/addons/' . self::_path . '/core/jquery-' . self::_jquery_version . $which_version . '.js';
        $local_link = Util::get_js($jquery_core_lib);

         $jquery_core_lib = '/addons/' . self::_path . '/core/ui/jquery-ui-' . self::_jquery_ui_version . '/jquery-ui' . $which_version . '.js';
        //$jquery_core_lib = '/addons/' . self::_path . '/core/ui/js/jquery-ui-' . self::_jquery_ui_version . $which_version . '.js';
        $local_link .= Util::get_js($jquery_core_lib);
        $local_link .= self::initJQueryAjax();

        $lang = Tangerine365LangManager::getInstance()->getLanguageBrowsercode(Lang::get());
        $jquery_core_lang = '/addons/' . self::_path . "/core/ui/js/i18n/datepicker-$lang.js";
        $local_link .= Util::get_js($jquery_core_lang);

        // load css
        $jquery_ui_css = '/addons/' . self::_path . '/core/ui/jquery-ui-' . self::_jquery_ui_version . '/jquery-ui' . $which_version . '.css';
        //$jquery_ui_css = '/addons/' . self::_path . '/core/ui/css/jquery-ui-' . self::_jquery_ui_version . $which_version . '.css';
        $local_link .= Util::get_css(Tangerine365\lib\Get::rel_path('base') . $jquery_ui_css, true);

        return $local_link;
    }

    public static function loadTangerineScripts($which_version = '')
    {
        $tangerine_core_lib = '/addons/' . self::_path . '/tangerine/js/tangerine' . $which_version . '.js';
        $local_link = Util::get_js($tangerine_core_lib);

        // load css
        $tangerine_core_css = '/addons/' . self::_path . '/tangerine/css/tangerine' . $which_version . '.css';

        $local_link .= Util::get_css(Tangerine365\lib\Get::rel_path('base') . $tangerine_core_css, true);

        $local_link .= Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/templates/standard/static/fonts/google/fonts.css', true);

        return $local_link;
    }

    public static function loadBootstrap($which_version = '')
    {
        // $bootstrap_core_lib = '/addons/' . self::_path . '/bootstrap/js/bootstrap' . $which_version . '.js';
        // $local_link = Util::get_js($bootstrap_core_lib);

        // load css
        $bootstrap_core_css = '/addons/' . self::_path . '/bootstrap/css/bootstrap' . $which_version . '.css';
        $local_link = Util::get_css(Tangerine365\lib\Get::rel_path('base') . $bootstrap_core_css, true);

        $bootstrap_grid_css = '/addons/' . self::_path . '/bootstrap/css/bootstrap-grid' . $which_version . '.css';
        $local_link .= Util::get_css(Tangerine365\lib\Get::rel_path('base') . $bootstrap_grid_css, true);

        return $local_link;
    }

    /** Only the guided tour library chosen by TOUR_DRIVER is loaded. */
    private static function isUnusedTourAddon($addon)
    {
        return in_array($addon, ['driver', 'enjoyhint'], true) && $addon !== EnvUtil::getTourDriver();
    }

    public static function loadJsAddons($which_version, $exclude_addons = null, $single_addon = null)
    {
        if (!is_null($single_addon)) {
            self::$array_js_addons = [$single_addon];
        }

        $local_link = "\n\t\t";
        foreach (self::$array_js_addons as $a_addon_path) {
            if (self::isUnusedTourAddon($a_addon_path)) {
                continue;
            }
            if (!$exclude_addons || (is_array($exclude_addons) && !in_array($a_addon_path, $exclude_addons, true))) {
                $full_path = '/addons/' . self::_path . '/' . $a_addon_path . '/';
                $addon_files = self::select_file($full_path, $which_version . '.js');
                if (count($addon_files) > 0) {
                    foreach ($addon_files as $js_file) {
                        $js_file = $full_path . $js_file;
                        $local_link .= Util::get_js($js_file);
                        if($a_addon_path == 'jscolor'){
                            $local_link .= self::initColorPicker();
                        }
                    }
                }
            }
        }

        return $local_link;
    }

    public static function loadCssAddons($which_version, $exclude_addons = null, $single_addon = null)
    {
        if (!is_null($single_addon)) {
            self::$array_css_addons = [$single_addon];
        }

        $local_link = "\n\t\t";
        foreach (self::$array_css_addons as $a_addon_path) {
            if (self::isUnusedTourAddon($a_addon_path)) {
                continue;
            }
            if (!$exclude_addons || (is_array($exclude_addons) && !in_array($a_addon_path, $exclude_addons, true))) {
                $full_path = '/addons/' . self::_path . '/' . $a_addon_path . '/';
                $addon_files = self::select_file($full_path, $which_version . '.css');
                if (count($addon_files) > 0) {
                    foreach ($addon_files as $css_file) {
                        $css_file = $full_path . $css_file;
                        $local_link .= Util::get_css(Tangerine365\lib\Get::rel_path('base') . $css_file, true);
                    }
                }
            }
        }

        return $local_link;
    }

    // init locale for calendar widget
    // if locale does not exist or http header fails, default to en-us
    public static function loadCalenderLocal()
    {
        $_lang = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getPreference('ui.lang_code');
        $locale_calender_path = '/addons/' . self::_path . '/datepicker/locales/';
        if (!is_null($_lang)) {
            $local_js = $locale_calender_path . 'bootstrap-datepicker.' . $_lang . '.min.js';
            $complete_js_path = Tangerine365\lib\Get::rel_path('base') . $local_js;
            if (file_exists($complete_js_path)) {
                return Util::get_js($local_js);
            }
        }

        return '';
    }

    private static function select_file($which_path, $which_extension)
    {
        $dircontents = scandir(dirname(__FILE__) . '/..' . $which_path);
        $ret_array = [];
        foreach ($dircontents as $file) {
            if (strpos($which_extension, 'min.') && strpos($file, 'min.')) {
                if (strpos($which_extension, pathinfo($file, PATHINFO_EXTENSION))) {
                    $ret_array[] = $file;
                }
            }
            if (!strpos($which_extension, 'min.') && !strpos($file, 'min.')) {
                if (strpos($which_extension, pathinfo($file, PATHINFO_EXTENSION))) {
                    $ret_array[] = $file;
                }
            }
        }

        return $ret_array;
    }

    public static function initJQueryAjax()
    {
        $retval = "\n" . '<script type=\'text/javascript\'>
                             $.ajaxSetup(
                                {
                                    headers: {"X-Signature":"' . Util::getSignature() . '"}
                                }
                             )
                            </script>';

        return $retval;
    }

    public static function initColorPicker()
    {
        $retval = "\n" . '<script type="text/javascript">
                             jscolor.presets.default = {
                                format:"rgba", required:false, hash:false, previewSize:50,
                                previewPadding:10, paletteHeight:50, width:200, closeButton:true,
                                buttonHeight:30
                            };
                            </script>';

        return $retval;
    }
}
