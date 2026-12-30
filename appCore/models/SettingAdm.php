<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

define('SMS_GROUP', 11);
define('TWIG_GROUP', 13);
define('MANUAL_UTILS_GROUP', 14);

class SettingAdm extends Model
{
    protected $db;

    protected $table;

    public const NAMES = [
        1 => 'Main_options',
        3 => 'User',
        4 => 'conf_lms',
        6 => 'Videoconference',
        7 => 'Ldap',
        8 => 'Advanced',
        5 => 'Ecommerce',
        9 => 'Api_SSO',
        10 => 'Google',
        11 => 'Sms',
        12 => 'Social',
        13 => 'Twig',
        14 => 'Utilities',
    ];

    public const EXCLUDE_PACKS_FOR_TENANTS = [
        'Main_options' => ['0'],
        'User' => [],
        'conf_lms' => [],
        'Videoconference' => [],
        'Ldap' => [],
        'Advanced' => [],
        'Ecommerce' => [],
        'Api_SSO' => [],
        'Google' => [],
        'Sms' => [],
        'Social' => [],
        'Twig' => [],
        'Manual_Utils' => []
    ];

    // Main options sections that customise the look of a tenant: appearance, homepage, logo and favicon
    private const CUSTOMIZATION_PACKS = ['appearace_settings', 'appearance_settings', 'homepage_settings', 'background_sett', 'logo_and_favicon', 'logo_favicon'];

    // logo settings shown as preview cards (Change / Remove); login_page_bg keeps its plain file field
    private const BRAND_IMAGES = ['main_logo', 'secondary_logo', 'favicon'];

    private static $brandingAssetsPrinted = false;

    // User options packs that make no sense on 1Gov: password rules and self-registration
    private const ONEGOV_HIDDEN_USER_PACKS = ['password', 'register'];

    // 1Gov tenant admins: users sign in through 1Gov SSO and are managed there, so profile editing, login lockout,
    // inactive-user locking and the login hint are not theirs to set; nor are server file paths or super-admin options
    private const ONEGOV_ADMIN_HIDDEN_PARAMS = [
        'User' => ['profile_modify', 'profile_modify_url', 'request_mandatory_fields_compilation', 'register_deleted_user',
            'max_log_attempt', 'save_log_attempt', 'lock_inactive_users', 'inactive_user_lock_days', 'login_hint'],
        'Advanced' => ['htmledit_image_godadmin', 'report_storage_folder'],
    ];
    private const ONEGOV_ADMIN_HIDDEN_ADVANCED_PACKS = ['path', 'twig_cache'];

    /**
     * 1Gov: Videoconference and Ecommerce are not in use for anyone; Utilities, SSO/API, LDAP and 2FA
     * (the Api_SSO and Ldap tabs) are for the base Super Administrator only, never for tenant admins or tenant-bound superadmins.
     */
    private function isRegroupHidden($regroup): bool
    {
        if (!is1Gov()) {
            return false;
        }

        $name = self::NAMES[(int)$regroup] ?? '';
        if (in_array($name, ['Videoconference', 'Ecommerce'], true)) {
            return true;
        }

        // only the base Super Administrator (not tied to a tenant) keeps these
        return !$this->isBaseSuperAdmin() && in_array($name, ['Utilities', 'Api_SSO', 'Ldap'], true);
    }

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        $this->table = '%adm_setting';
        parent::__construct();
    }

    public function getPerm()
    {
        return ['view' => 'standard/view.png'];
    }

    /**
     * @return array this array contains association trought id and name of the regroup units
     */
    public function getRegroupUnit()
    {
        $re_regroup = sql_query('SELECT DISTINCT regroup
		FROM ' . $this->table . "
		WHERE hide_in_modify = '0'
		ORDER BY regroup ");

        // $event = new \appCore\Events\Core\ConfigGetRegroupUnitsEvent();
        if (!\Tangerine365\lib\Get::cfg('sms_on')) {
            $names = array_diff(self::NAMES, ['Sms']);
        } else {
            $names = self::NAMES;
        }

        // $event->setGroupUnits($names);
        // \appCore\Events\DispatcherManager::dispatch(\appCore\Events\Core\ConfigGetRegroupUnitsEvent::EVENT_NAME, $event);
        // $names = $event->getGroupUnits();

        $eventNames = Events::trigger('core.config.get_group_units', ['names' => $names]);
        $names = $eventNames['names'];

        if (!isset($names[MANUAL_UTILS_GROUP])) {
            $names[MANUAL_UTILS_GROUP] = 'Utilities';
        }

        $group = [];
        foreach ($re_regroup as $row) {
            if (array_key_exists($row['regroup'], $names)) {
                $group[$row['regroup']] = $names[$row['regroup']];
            }
        }

        if (array_key_exists(MANUAL_UTILS_GROUP, $names)) {
            $group[MANUAL_UTILS_GROUP] = $names[MANUAL_UTILS_GROUP];
            ksort($group, SORT_NUMERIC);
        }


        //$group['suite_man'] = 'suite_man';

        return array_filter($group, fn($name, $id) => !$this->isRegroupHidden($id)
            && ((int) $id === MANUAL_UTILS_GROUP || (int) $id === SMS_GROUP || $this->hasVisibleSettings((int) $id)), ARRAY_FILTER_USE_BOTH);
    }

    public function server_info()
    {
        $lang = Tangerine365Language::createInstance('configuration', 'framework');

        $php_conf = ini_get_all();

        $intest = '<div>'
            . '<div class="label_effect">';

        $html = '<div class="conf_line_title">' . $lang->def('_SERVERINFO') . '</div>'
            . config_line($lang->def('_SERVER_ADDR'), $_SERVER['SERVER_ADDR'])
            . config_line($lang->def('_SERVER_PORT'), $_SERVER['SERVER_PORT'])
            . config_line($lang->def('_SERVER_NAME'), $_SERVER['SERVER_NAME'])
            . config_line($lang->def('_SERVER_ADMIN'), $_SERVER['SERVER_ADMIN'])
            . config_line($lang->def('_SERVER_SOFTWARE'), $_SERVER['SERVER_SOFTWARE'])
            . '<br />'

            . '<div class="conf_line_title">' . $lang->def('_SERVER_MYSQL') . '</div>'
            . config_line($lang->def('_sql_VERS'), sql_get_server_info())
            . '<br />'

            . '<div class="conf_line_title">' . $lang->def('_PHPINFO') . '</div>'
            . config_line($lang->def('_PHPVERSION'), PHP_VERSION)
            . config_line($lang->def('_SAFEMODE'), ($php_conf['safe_mode']['local_value']
                ? $lang->def('_ON')
                : $lang->def('_OFF')))
            . config_line($lang->def('_REGISTER_GLOBAL'), ($php_conf['register_globals']['local_value']
                ? $lang->def('_ON')
                : $lang->def('_OFF')))
            . config_line($lang->def('_MAGIC_QUOTES_GPC'), ($php_conf['magic_quotes_gpc']['local_value']
                ? $lang->def('_ON')
                : $lang->def('_OFF')))
            . config_line($lang->def('_UPLOAD_MAX_FILESIZE'), $php_conf['upload_max_filesize']['local_value'])
            . config_line($lang->def('_POST_MAX_SIZE'), $php_conf['post_max_size']['local_value'])
            . config_line($lang->def('_MAX_EXECUTION_TIME'), $php_conf['max_execution_time']['local_value'] . 's')
            . config_line($lang->def('_LDAP'), (extension_loaded('ldap')
                ? $lang->def('_ON')
                : '<span class="font_red">' . $lang->def('_OFF') . ' ' . $lang->def('_USEFULL_ONLY_IF') . '</span>'))
            . config_line($lang->def('_PHP_TIMEZONE'), @date_default_timezone_get());

        if (version_compare(PHP_VERSION, '5.0.0') == -1) {
            echo config_line($lang->def('_DOMXML'), (extension_loaded('domxml')
                ? $lang->def('_ON')
                : '<span class="font_red">' . $lang->def('_OFF') . ' (' . $lang->def('_NOTSCORM') . ')</span>'));
        }
        if (version_compare(PHP_VERSION, '5.2.0', '>')) {
            echo config_line($lang->def('_ALLOW_URL_INCLUDE'), ($php_conf['allow_url_include']['local_value']
                ? '<span class="font_red">' . $lang->def('_ON') . '</span>'
                : $lang->def('_OFF')));
        }
        if (Tangerine365\lib\Get::cfg('uploadType') == 'ftp') {
            if (function_exists('ftp_connect')) {
                require_once _base_ . '/lib/lib.upload.php';
                $re_con = sl_open_fileoperations();
                echo config_line($lang->def('_UPLOADFTP'), ($re_con
                    ? $lang->def('_FTPOK')
                    : '<span class="font_red">' . $lang->def('_FTPERR') . '</span>'));
                if ($re_con) {
                    sl_close_fileoperations();
                }
            } else {
                echo config_line($lang->def('_UPLOADFTP'), '<span class="font_red">' . $lang->def('_FTPERR') . '</span>');
            }
        }
        echo '<div class="nofloat"></div><br />';

        return $html;
    }

    /**
     * Draw the mask for the template manager, i hope to remove it from here.
     *
     * @return string
     */
    public function _maskSuiteManager()
    {
        require_once _base_ . '/lib/lib.form.php';
        require_once _base_ . '/lib/lib.platform.php';

        $lang = Tangerine365Language::createInstance('configuration', 'framework');
        $plat_man = &PlatformManager::createInstance();

        $all_platform = $plat_man->getPlatformsInfo();
        $code_list_home = [];

        $html = Form::getOpenFieldset($lang->def('_LOAD_UNLOAD_PLATFORM'));
        reset($all_platform);
        foreach ($all_platform as $code => $info) {
            if ($info['hidden_in_config'] != 'true') {
                $code = $info['platform'];
                echo Form::getCheckbox(
                    $info['name'],
                    'activate_platform_' . $code,
                    'activate_platform[' . $code . ']',
                    1,
                    ($info['is_active'] == 'true'),
                    ($info['mandatory'] == 'true' ? ' disabled="disabled"' : '')
                );

                if ($info['is_active'] == 'true') {
                    $code_list_home[$code] = $info['name'];
                }
            }
        }
        unset($code_list_home['scs']);
        unset($code_list_home['framework']);

        echo Form::getCloseFieldset();
        echo Form::getDropdown(
            $lang->def('_HOME_PLATFORM'),
            'platform_in_home',
            'platform_in_home',
            $code_list_home,
            $plat_man->getHomePlatform()
        );

        return '';
    }

    /**
     * Draw the mask for the template manager, i hope to remove it from here.
     *
     * @return string
     */
    public function _saveSuiteManager()
    {
        require_once _base_ . '/lib/lib.platform.php';

        $plat_man = &PlatformManager::createInstance();

        $all_platform = $plat_man->getPlatformsInfo();
        $re = true;

        reset($all_platform);
        foreach ($all_platform as $code => $info) {
            if ($info['hidden_in_config'] != 'true') {
                $code = $info['platform'];
                if (isset($_POST['activate_platform'][$code])) {
                    $re = $re && $plat_man->activatePlatform($code);
                    $code_list_home[$code] = $info['name'];
                } elseif ($info['mandatory'] == 'false') {
                    $re = $re && $plat_man->deactivatePlatform($code);
                }
            }
        }
        if (isset($code_list_home[$_POST['platform_in_home']])) {
            $re = $re && $plat_man->putInHome($_POST['platform_in_home']);
        }

        \Tangerine365\lib\Audit\AuditLog::record('Platform Modules Update', [
            'summary' => 'Platform modules (suite manager) updated',
            'event_type' => 'settings.updated',
            'category' => 'settings',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('settings', 'suiteman', 'Suite manager', ['label' => 'Settings']),
            'context' => [
                'Active Platforms' => implode(', ', array_keys($_POST['activate_platform'] ?? [])),
                'Platform In Home' => (string) ($_POST['platform_in_home'] ?? ''),
            ],
            'result' => $re ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
        ]);

        return $re;
    }

    /**
     * Icon (lucide name) of a settings group, chosen from the words of its title.
     */
    private function settingsGroupIcon(string $title): string
    {
        $icons = [
            'appear' => 'palette', 'homepage' => 'house', 'logo' => 'image', 'password' => 'key-round',
            'register' => 'user-plus', 'commerce' => 'shopping-cart', 'debug' => 'bug', 'google' => 'globe',
            'newsletter' => 'mail', 'upload' => 'folder', 'report' => 'bar-chart-3', 'security' => 'shield-check',
            'twig' => 'database', 'api' => 'plug', 'ldap' => 'network', 'sso' => 'log-in',
            'factor' => 'smartphone',
        ];
        $title = strtolower($title);
        foreach ($icons as $word => $icon) {
            if (strpos($title, $word) !== false) {
                return $icon;
            }
        }

        return 'settings';
    }

    /**
     * REturnes the displayable information for a selected group.
     *
     * @return string
     */
    public function printPageWithElement($regroup, $includeDisabledPlugins = false)
    {
        if ($this->isRegroupHidden($regroup)) {
            return;
        }

        $i_after = null;
        $i_before = '';
        $i_param = '';
        $maxlenght = null;
        require_once _base_ . '/lib/lib.form.php';

        if ($regroup == 'suite_man') {
            return $this->_maskSuiteManager();
        }

        $currentTenantId = getCurrentTenantId();

        $groups = sql_query("SELECT DISTINCT(pack) FROM core_setting WHERE regroup = '$regroup' AND (hide_in_modify = '0' OR hide_in_modify IS NULL) ORDER BY pack");

        echo '<div class="ut-main settings-groups">';
        $groupIndex = 0;
        while (list($groupPack) = sql_fetch_row($groups)) {
            if ($this->shouldExcludePackForTenant($regroup, $groupPack)) {
                continue;
            }
            $groupTitle = $groupPack
                ? Lang::t('_' . strtoupper($groupPack), 'configuration')
                : Lang::t('MAIN_SET_' . strtoupper($regroup), 'configuration');
            // the same look as the Utilities tab: a tinted panel with an icon and a title, the settings in a white card
            echo '<section class="ut-group tone-' . ($groupIndex++ % 3) . '" data-pack="' . htmlspecialchars((string) $groupPack, ENT_QUOTES, 'UTF-8') . '">'
                . '<h4 class="ut-group-title"><i data-lucide="' . $this->settingsGroupIcon($groupTitle) . '"></i> ' . htmlspecialchars($groupTitle, ENT_QUOTES) . '</h4>'
                . '<div class="ut-card stack ut-fields">';

            $tenantConditions = getTenantSettingsQuery('core_setting');

            $reQuery = "SELECT pack, param_name, param_value, value_type, max_size, extra_info FROM " . $this->table . " WHERE pack = '$groupPack' AND regroup = '$regroup' AND (hide_in_modify = '0' OR hide_in_modify IS NULL) $tenantConditions ORDER BY sequence";
            $reSetting = sql_query($reQuery);

            foreach ($reSetting as $row) {
                $pack = $row['pack'];
                $var_name = $row['param_name'];
                $var_value = $row['param_value'];
                $value_type = $row['value_type'];
                $max_size = $row['max_size'];
                $extra_info = $row['extra_info'];
                $i_param = ($var_name === 'client_id' && !isSpecialUser()) ? ' readonly = "readonly" ' : '';
                if (($var_name == 'client_id' && !isSpecialUser()) || $this->isParamHidden((int) $regroup, (string) $var_name)) {
                    continue;
                }

                // settings that store markup: html (saved through strip_tags) and the analytics snippet
                if ($value_type === 'html' || $var_name === 'google_stat_code') {
                    Validator::allowMarkup('option[' . $var_name . ']');
                }
                //while (list($pack, $var_name, $var_value, $value_type, $max_size) = sql_fetch_row($reSetting)) {
                switch ($value_type) {
                    case 'register_type':
                        $layout = [
                            'self' => Lang::t('_REGISTER_TYPE_SELF', 'configuration'),
                            'self_optin' => Lang::t('_REGISTER_TYPE_SELF_OPTIN', 'configuration'),
                            'moderate' => Lang::t('_REGISTER_TYPE_MODERATE', 'configuration'),
                            'admin' => Lang::t('_REGISTER_TYPE_ADMIN', 'configuration'),
                        ];
                        echo Form::getDropdown(
                            Lang::t('_' . strtoupper($var_name), 'configuration'),
                            $var_name,
                            'option[' . $var_name . ']',
                            $layout,
                            $var_value
                        );
                        break;
                    case 'registration_code_type':
                        $layout = [
                            '0' => Lang::t('_NONE'),
                            'tree_man' => Lang::t('_ASK_FOR_MANUAL_TREE_CODE', 'configuration'),
                            'tree_drop' => Lang::t('_ASK_FOR_DROPDOWN_TREE_CODE', 'configuration'),
                            // "tree_course" => Lang::t('_ASK_FOR_TREE_COURSE_CODE'),
                            'code_module' => Lang::t('_ASK_FOR_CODE_MODULE', 'configuration'),
                        ];
                        echo Form::getDropdown(
                            Lang::t('_' . strtoupper($var_name), 'configuration'),
                            $var_name,
                            'option[' . $var_name . ']',
                            $layout,
                            $var_value
                        );
                        break;
                    case 'save_log_attempt':
                        //on off

                        echo Form::getOpenCombo(Lang::t('_' . strtoupper($var_name), 'configuration'))
                            . Form::getLineRadio(
                                '',
                                'label_bold',
                                Lang::t('_SAVE_LA_ALL', 'configuration'),
                                $var_name . '_all',
                                'option[' . $var_name . ']',
                                'all',
                                ($var_value == 'all')
                            )
                            . Form::getLineRadio(
                                '',
                                'label_bold',
                                Lang::t('_SAVE_LA_AFTER_MAX', 'configuration'),
                                $var_name . '_after_max',
                                'option[' . $var_name . ']',
                                'after_max',
                                ($var_value == 'after_max')
                            )
                            . Form::getLineRadio(
                                '',
                                'label_bold',
                                Lang::t('_NO', 'configuration'),
                                $var_name . '_no',
                                'option[' . $var_name . ']',
                                'no',
                                ($var_value == 'no')
                            )
                            . Form::getCloseCombo($i_after);
                        break;
                    case 'profile_modify':
                        echo Form::getOpenCombo(Lang::t('_' . strtoupper($var_name), 'configuration'))
                            . Form::getLineRadio(
                                '',
                                'label_bold',
                                Lang::t('_ALLOW_FULL_EDIT_PROFILE', 'configuration'),
                                $var_name . '_allow',
                                'option[' . $var_name . ']',
                                'allow',
                                ($var_value == 'allow')
                            )
                            . Form::getLineRadio(
                                '',
                                'label_bold',
                                Lang::t('_MOD_LIMIT_PROFILE', 'configuration'),
                                $var_name . '_limit',
                                'option[' . $var_name . ']',
                                'limit',
                                ($var_value == 'limit')
                            )
                            . Form::getLineRadio(
                                '',
                                'label_bold',
                                Lang::t('_DISALLOW_EDIT_PROFILE', 'configuration'),
                                $var_name . '_disallow',
                                'option[' . $var_name . ']',
                                'disallow',
                                ($var_value == 'disallow')
                            )
                            . Form::getLineRadio(
                                '',
                                'label_bold',
                                Lang::t('_REDIRECT_URL_PROFILE', 'configuration'),
                                $var_name . '_redirect',
                                'option[' . $var_name . ']',
                                'redirect',
                                ($var_value == 'redirect')
                            )
                            . Form::getCloseCombo($i_after);
                        break;
                    case 'language':
                        //drop down language
                        $langs = \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();
                        echo Form::getDropdown(
                            Lang::t('_' . strtoupper($var_name), 'configuration'),
                            $var_name,
                            'option[' . $var_name . ']',
                            $langs,
                            array_search($var_value, $langs),
                            $i_after
                        );
                        break;
                    case 'template':
                        //drop down template
                        $templ = getTemplateList();
                        echo Form::getDropdown(
                            Lang::t('_' . strtoupper($var_name), 'configuration'),
                            $var_name,
                            'option[' . $var_name . ']',
                            $templ,
                            array_search($var_value, $templ),
                            $i_after
                        );
                        break;
                    case 'hteditor':
                        //drop down hteditor
                        $ht_edit = getHTMLEditorList();
                        echo Form::getDropdown(
                            Lang::t('_' . strtoupper($var_name), 'configuration'),
                            $var_name,
                            'option[' . $var_name . ']',
                            $ht_edit,
                            $var_value,
                            $i_after
                        );
                        break;
                    case 'layout_chooser':
                        //drop down hteditor
                        $layout = [
                            'left' => Lang::t('_LAYOUT_LEFT'),
                            'over' => Lang::t('_LAYOUT_OVER'),
                            'right' => Lang::t('_LAYOUT_RIGHT'),
                        ];
                        echo Form::getDropdown(
                            Lang::t('_' . strtoupper($var_name), 'configuration'),
                            $var_name,
                            'option[' . $var_name . ']',
                            $layout,
                            $var_value,
                            $i_after
                        );
                        break;
                    case 'pubflow_method_chooser':
                        //drop down hteditor
                        $options = [
                            'onestate' => Lang::t('_PUBFLOW_ONESTATE'),
                            'twostate' => Lang::t('_PUBFLOW_TWOSTATE'),
                            'advanced' => Lang::t('_PUBFLOW_ADVANCED'),
                        ];
                        echo Form::getDropdown(
                            Lang::t('_' . strtoupper($var_name), 'configuration'),
                            $var_name,
                            'option[' . $var_name . ']',
                            $options,
                            $var_value,
                            $i_after
                        );
                        break;
                    case 'field_select':
                        require_once _adm_ . '/lib/lib.field.php';

                        $fl = new FieldList();
                        $all_fields = $fl->getAllFields();
                        $fields = [];
                        $fields[''] = Lang::t('_NO_VALUE');
                        foreach ($all_fields as $key => $val) {
                            $fields[$val[FIELD_INFO_ID]] = $val[FIELD_INFO_TRANSLATION];
                        }
                        echo Form::getDropdown(
                            Lang::t('_' . strtoupper($var_name), 'configuration'),
                            $var_name,
                            'option[' . $var_name . ']',
                            $fields,
                            $var_value,
                            $i_after
                        );

                        break;
                    case 'sel_sms_gateway':
                        $options = [
                            '0' => Lang::t('_SMS_GATEWAY_AUTO'),
                            '1' => Lang::t('_SMS_GATEWAY_1'),
                            '2' => Lang::t('_SMS_GATEWAY_2'),
                            '3' => Lang::t('_SMS_GATEWAY_3'),
                            '4' => Lang::t('_SMS_GATEWAY_4'),
                        ];
                        echo Form::getDropdown(
                            Lang::t('_' . strtoupper($var_name), 'configuration'),
                            $var_name,
                            'option[' . $var_name . ']',
                            $options,
                            $var_value,
                            $i_after
                        );

                        break;
                    case 'layout_chooser':
                        //drop down hteditor
                        $layout = [
                            'left' => Lang::t('_LAYOUT_LEFT'),
                            'over' => Lang::t('_LAYOUT_OVER'),
                            'right' => Lang::t('_LAYOUT_RIGHT'),
                        ];
                        echo Form::getDropdown(
                            Lang::t('_' . strtoupper($var_name), 'configuration'),
                            $var_name,
                            'option[' . $var_name . ']',
                            $layout,
                            $var_value,
                            $i_after
                        );
                        break;
                    case 'grpsel_chooser':
                        $layout = [
                            'group' => Lang::t('_GROUPS', 'configuration'),
                            'orgchart' => Lang::t('_ORGCHART', 'configuration'),
                        ];
                        echo Form::getDropdown(
                            Lang::t('_' . strtoupper($var_name), 'configuration'),
                            $var_name,
                            'option[' . $var_name . ']',
                            $layout,
                            $var_value,
                            $i_after
                        );
                        break;
                    case 'tablist_mycourses':
                        $arr_value = explode(',', $var_value);
                        $tab_list = [];
                        $tab_list['status'] = Lang::t('_STATUS');
                        $tab_list['name'] = Lang::t('_NAME');
                        $tab_list['code'] = Lang::t('_CODE');

                        echo '<div class="form_line_l"><p>' .
                            '<label class="floating">' . Lang::t('_' . strtoupper($var_name), 'configuration') . '</label></p>';
                        for ($i = 0; $i < 3; ++$i) {
                            echo Form::getInputDropdown(
                                'dropdown',
                                $var_name . '_' . $i,
                                "mycourses[$i]",
                                $tab_list,
                                (isset($arr_value[$i]) ? $arr_value[$i] : ''),
                                ''
                            );
                        }
                        echo $i_after . '</div>';
                        break;
                    case 'point_field':
                        require_once _adm_ . '/lib/lib.field.php';
                        $fl = new FieldList();
                        $all_fields = $fl->getAllFields();
                        $fields[0] = Lang::t('_NO_VALUE', 'configuration');
                        foreach ($all_fields as $key => $val) {
                            $fields[$val[FIELD_INFO_ID]] = $val[FIELD_INFO_TRANSLATION];
                        }
                        echo Form::getDropdown(
                            Lang::t('_' . strtoupper($var_name), 'configuration'),
                            $var_name,
                            'option[' . $var_name . ']',
                            $fields,
                            $var_value,
                            $i_after
                        );

                        break;
                    case 'rest_auth_sel_method':
                        $value_set = [
                            Lang::t('_REST_AUTH_CODE', 'configuration') => 0,
                            Lang::t('_REST_AUTH_TOKEN', 'configuration') => 1,
                            Lang::t('_REST_AUTH_SECRET_KEY', 'configuration') => 2,
                        ];
                        echo Form::getRadioSet(Lang::t('_REST_AUTH_METHOD', 'configuration'), $var_name, 'option[' . $var_name . ']', $value_set, $var_value, $i_after);

                        break;

                    case 'home_page_option':
                        $tab_list = [];
                        $tab_list['my_courses'] = Lang::t('_MY_COURSES');
                        $tab_list['catalogue'] = Lang::t('_CATALOGUE');
                        $tab_list['dashboard'] = Lang::t('_DASHBOARD');
                        $tab_list['home'] = Lang::t('_HOME_PAGE');
                        if (!is1Gov()) { // 1Gov has no Welcome page (its admin menu entry is hidden too)
                            $tab_list['welcome'] = Lang::t('_HOME_WELCOME_MESSAGE');
                        }
                        $which_home = $var_value;

                        echo '<div class="form_line_l"><p><b>' .
                            Lang::t('_LANDING_PAGE') . '</b></p>';
                        echo Form::getInputDropdown('dropdown', $var_name, $var_name, $tab_list, $var_value, '')
                            . '</div>';
                        break;
                    // Common types
                    case 'password':
                        echo Form::getPassword(
                            Lang::t('_' . strtoupper($var_name), 'configuration'),
                            $var_name,
                            'option[' . $var_name . ']',
                            $max_size,
                            '',
                            $i_after,
                            '',
                            $var_value
                        );
                        break;
                    // a list of choices kept in extra_info as "value=Label|value=Label"
                    case 'select':
                        $choices = [];
                        foreach (explode('|', (string)$extra_info) as $choice) {
                            [$choiceValue, $choiceLabel] = array_pad(explode('=', $choice, 2), 2, '');
                            if ($choiceValue !== '') {
                                $choices[$choiceValue] = $choiceLabel !== '' ? $choiceLabel : $choiceValue;
                            }
                        }
                        echo Form::getDropdown(Lang::t('_' . strtoupper($var_name), 'configuration'), $var_name, 'option[' . $var_name . ']', $choices, $var_value, $i_after);
                        break;
                    // a password or key: stored encrypted, never sent back to the page; left empty, the saved value is kept
                    case 'secret':
                        $hint = $var_value !== '' && $var_value !== null ? Lang::t('_SECRET_SAVED', 'configuration', [], false, 'Saved. Leave empty to keep it, or type a new value to replace it.') : '';
                        echo Form::getPassword(
                            Lang::t('_' . strtoupper($var_name), 'configuration'),
                            $var_name,
                            'option[' . $var_name . ']',
                            $max_size,
                            '',
                            $i_after,
                            '',
                            '',
                            'autocomplete="new-password" placeholder="' . htmlspecialchars($hint, ENT_QUOTES, 'UTF-8') . '"'
                        );
                        break;
                    case 'textarea':
                        echo Form::getSimpletextarea(
                            Lang::t('_' . strtoupper($var_name), 'configuration'),
                            $var_name,
                            'option[' . $var_name . ']',
                            $var_value,
                            false,
                            false,
                            false,
                            5,
                            22,
                            $i_after
                        );
                        break;
                    case 'tinymyce_textarea':
                        echo Form::getTextarea(
                            Lang::t('_' . strtoupper($var_name), 'configuration'),
                            $var_name,
                            'option[' . $var_name . ']',
                            $var_value
                        );
                        break;

                    case 'on_usercourse_empty':
                        if ($which_home == 'my_courses') {
                            echo Form::getCheckbox(Lang::t('_' . strtoupper($var_name), 'configuration'), $var_name . '_on', 'option[' . $var_name . ']', 'on', ($var_value == 'on'), '', ' ' . $i_after);
                        } else {
                            echo Form::getCheckbox(Lang::t('_' . strtoupper($var_name), 'configuration'), $var_name . '_on', 'option[' . $var_name . ']', 'on', false, 'disabled', '', ' ' . $i_after);
                        }
                        break;

                    case 'menuvoice':
                    case 'menuvoice_course_public':
                    case 'check':
                        echo Form::getCheckbox(Lang::t('_' . strtoupper($var_name), 'configuration'), $var_name, 'option[' . $var_name . ']', 1, ($var_value == 1), '', ' ' . $i_after);
                        break;
                    case 'enum':
                        echo Form::getCheckbox(Lang::t('_' . strtoupper($var_name), 'configuration'), $var_name . '_on', 'option[' . $var_name . ']', 'on', ($var_value == 'on'), '', ' ' . $i_after);
                        break;
                    case 'button':
                        if (strtolower($var_name) == 'reset_appearance') {
                            echo '<br/><a class="forma-button btn-sm" role="button" href="' . $var_value . '" onclick="return confirm(\'Are you sure you want to reset appearance?\');">' . ucwords(Lang::t('_' . strtoupper($var_name), 'configuration')) . '</a>';
                        } else {
                            echo '<br/><a class="forma-button btn-sm" role="button" href="' . $var_value . '">' . ucwords(Lang::t('_' . strtoupper($var_name), 'configuration')) . '</a>';
                        }
                        break;
                    case 'password_algorithms':
                        //drop down hteditor
                        $layout = [
                            PASSWORD_BCRYPT => Lang::t('PASSWORD_BCRYPT', 'configuration'),
                            // 0 => Lang::t('PASSWORD_MD5'),
                        ];
                        echo Form::getDropdown(
                            Lang::t('_' . strtoupper($var_name), 'configuration'),
                            $var_name,
                            'option[' . $var_name . ']',
                            $layout,
                            $var_value
                        );
                        break;
                    case 'on_off':
                        $layout = [
                            'on' => Lang::t('ON'),
                            'off' => Lang::t('OFF'),
                        ];
                        echo Form::getDropdown(
                            Lang::t('_' . strtoupper($var_name), 'configuration'),
                            $var_name,
                            'option[' . $var_name . ']',
                            $layout,
                            $var_value
                        );
                        break;
                    case '2fa_apply_to':
                        $layout = [
                            'all' => 'All Users',
                            'admins' => 'Admins',
                            'users' => 'Users',
                        ];
                        echo Form::getDropdown(
                            Lang::t('_' . strtoupper($var_name), 'configuration'),
                            $var_name,
                            'option[' . $var_name . ']',
                            $layout,
                            $var_value
                        );
                        break;
                    case 'twofa_method':
                        $layout = [
                            'both' => 'Email or Authenticator',
                            'email' => 'Email',
                            'authenticator' => 'Authenticator',
                        ];
                        echo Form::getDropdown(
                            Lang::t('_' . strtoupper($var_name), 'configuration'),
                            $var_name,
                            'option[' . $var_name . ']',
                            $layout,
                            $var_value
                        );
                        break;
                    case 'color':
                        if ($pack === 'appearace_settings' || $pack === 'appearance_settings') {
                            echo $this->colorField(Lang::t('_' . strtoupper($var_name), 'configuration', [], false, false, $includeDisabledPlugins), $var_name, (string) $var_value);
                            break;
                        }
                        echo Form::getTextfield(
                            Lang::t('_' . strtoupper($var_name), 'configuration', [], false, false, $includeDisabledPlugins),
                            $var_name,
                            'option[' . $var_name . ']',
                            $max_size,
                            $var_value,
                            false,
                            $i_after,
                            '',
                            'data-jscolor="{}"'
                        );
                        break;
                    case 'logo':
                        $extra_info = !empty($extra_info) ? (int)$extra_info : 5;
                        if (in_array($var_name, self::BRAND_IMAGES, true)) {
                            echo $this->brandImageCard(Lang::t('_' . strtoupper($var_name), 'configuration', [], false, false, $includeDisabledPlugins), $var_name, (string) $var_value, $extra_info);
                            break;
                        }
                        $other_param = ($var_name == 'login_page_bg' ? 'accept=".jpg,.jpeg,.png"' : 'accept=".png"');
                        $other_after = '<br><p style="color:red;">The allowed file extensions are: <strong>(' . ($var_name == 'login_page_bg' ? '*.jpg, *.jpeg, *.png' : '*.png') . ')</strong></p>';
                        echo Form::getFilefield2(
                            Lang::t('_' . strtoupper($var_name), 'configuration', [], false, false, $includeDisabledPlugins),
                            $var_name,
                            'option[' . $var_name . ']',
                            $var_name,
                            '',
                            $other_param,
                            $other_after,
                            '', '', $extra_info
                        );
                        break;
                    case 'date_field':
                        //Date Field
                        echo
                            '<div class="form_line_l">
                            <p><label class="floating" for="' . $var_name . '">' . Lang::t('_' . strtoupper($var_name), 'configuration', [], false, false, $includeDisabledPlugins) . '</label></p>
                            <input type="date" class="form-control textfield" id="' . $var_name . '" name="option[' . $var_name . ']" value="' . $var_value . '" maxlength="50" alt="">
                        </div>';

                        break;
                    case 'welcome_layout':
                        $layout_list = [];
                        $layout_list['split'] = 'Split Layout';
                        $layout_list['card'] = 'Card Layout';

                        echo '<div class="form_line_l">
                            <p><label class="floating" for="' . $var_name . '">' . Lang::t('_' . strtoupper($var_name), 'configuration', [], false, false, $includeDisabledPlugins) . '</label></p>';
                        echo Form::getInputDropdown('dropdown', $var_name, 'option[' . $var_name . ']', $layout_list, $var_value, '')
                            . '
                                  <button type="button" class="btn-sm forma-button ms-2" data-bs-toggle="modal" data-bs-target="#welcome_layout_modal">
                	               Preview
                				  </button>
                                </div>';
                        break;
                    case 'login_form_position':
                        $layout_list = [];
                        $layout_list['left'] = 'Left';
                        $layout_list['right'] = 'Right';
                        $layout_list['center'] = 'Center';

                        echo '<div class="form_line_l">
                            <p><label class="floating" for="' . $var_name . '">' . Lang::t('_' . strtoupper($var_name), 'configuration', [], false, false, $includeDisabledPlugins) . '</label></p>';
                        echo Form::getInputDropdown('dropdown', $var_name, 'option[' . $var_name . ']', $layout_list, $var_value, '')
                            . '</div>';
                        break;
                    default:
                        //string or int
                        if ($value_type == 'int') {
                            $i_param .= ' data-type="int" inputmode="numeric"';

                        }
                        echo Form::getTextfield(
                            Lang::t('_' . strtoupper($var_name), 'configuration', [], false, false, $includeDisabledPlugins),
                            $var_name,
                            'option[' . $var_name . ']',
                            $max_size,
                            $var_value,
                            false,
                            $i_after,
                            $i_before,
                            $i_param
                        );
                }
            }
            if ((int)$regroup === 9 && $groupPack === 'ldap_settings' && isSpecialUser()) {

                // LDAP Diagnostics: tests the connection with the values typed above (saved or not); styled by .ldap-diag in style_override.css
                echo '
                    <div class="ldap-diag">
                        <div class="ldap-diag__head">
                            <span class="ldap-diag__icon"><i data-lucide="activity" aria-hidden="true"></i></span>
                            <div>
                                <h4>LDAP Diagnostics</h4>
                                <p>Tests the connection with the settings above, as typed, before you save them.</p>
                            </div>
                        </div>

                        <label for="ldap_test_user">Test username</label>
                        <div class="ldap-diag__row">
                            <input type="text" id="ldap_test_user" class="form-control" placeholder="john.doe" autocomplete="off" />
                            <button type="button" id="ldap_test_btn" class="forma-button forma-button-secondary">
                                <i data-lucide="plug-zap" aria-hidden="true"></i><span>Test LDAP Connection</span>
                            </button>
                        </div>
                        <small class="text-muted">Optional: looks this user up in the directory. Not saved.</small>

                        <div id="ldap_test_result" aria-live="polite"></div>
                    </div>

                    <script>
                    (function () {
                        var btn = document.getElementById("ldap_test_btn");
                        var input = document.getElementById("ldap_test_user");
                        var resultBox = document.getElementById("ldap_test_result");
                        if (!btn) return;

                        // directory values are shown as text, never as markup
                        var esc = function (v) {
                            var d = document.createElement("div");
                            d.textContent = v == null ? "" : String(v);
                            return d.innerHTML;
                        };
                        var icon = function (name) { return "<i data-lucide=\"" + name + "\" aria-hidden=\"true\"></i>"; };
                        var show = function (html) {
                            resultBox.innerHTML = html;
                            if (window.lucide && window.lucide.createIcons) window.lucide.createIcons({root: resultBox});
                        };
                        var banner = function (ok, text) {
                            return "<div class=\"ldap-diag__banner " + (ok ? "is-ok" : "is-fail") + "\">" + icon(ok ? "circle-check" : "circle-x") + "<span>" + esc(text) + "</span></div>";
                        };
                        var field = function (name) {
                            var el = document.querySelector("input[name=\"option[" + name + "]\"]");
                            return el ? el.value : "";
                        };
                        var record = function (data) {
                            var names = Object.keys(data.attributes || {});
                            var rows = names.map(function (name) {
                                return "<tr><th scope=\"row\">" + esc(name) + "</th><td>" + [].concat(data.attributes[name]).map(esc).join("<br>") + "</td></tr>";
                            }).join("");
                            return "<details class=\"ldap-diag__record\" open><summary>Directory record <span>" + names.length + " attribute(s)</span></summary>"
                                + (data.dn ? "<p class=\"ldap-diag__dn\">" + esc(data.dn) + "</p>" : "")
                                + "<table><tbody>" + rows + "</tbody></table></details>";
                        };
                        var done = function (html) {
                            show(html);
                            btn.disabled = false;
                            if (typeof hideLoadingModal === "function") hideLoadingModal();
                        };

                        // Enter in the test field runs the test instead of saving the settings form
                        input.addEventListener("keydown", function (e) {
                            if (e.key === "Enter") { e.preventDefault(); btn.click(); }
                        });

                        btn.addEventListener("click", function () {
                            var payload = {
                                ldap_host: field("ldap_server"),
                                ldap_port: field("ldap_port"),
                                bind_dn: field("ldap_bind_dn"),
                                bind_password: field("ldap_bind_password"),
                                base_dn: field("ldap_user_string"),
                                ldap_uid: field("ldap_uid"),
                                test_user: input.value || ""
                            };

                            btn.disabled = true;
                            show("<div class=\"ldap-diag__banner is-busy\">" + icon("loader-circle") + "<span>Testing LDAP connection…</span></div>");
                            if (typeof showLoadingModal === "function") showLoadingModal("Testing LDAP connection…");

                            var xhr = new XMLHttpRequest();
                            xhr.open("POST", "ajax.adm_server.php?r=adm/setting/ldaptest", true);
                            xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
                            xhr.onerror = function () { done(banner(false, "Request failed")); };
                            xhr.onload = function () {
                                if (xhr.status !== 200) {
                                    done(banner(false, "Request failed (" + xhr.status + ")"));
                                    return;
                                }
                                var res;
                                try { res = JSON.parse(xhr.responseText); } catch (e) { res = null; }
                                if (!res || !res.steps || !res.steps.length) {
                                    done(banner(false, "Invalid response from server"));
                                    return;
                                }
                                var passed = res.success && res.steps.every(function (s) { return s.ok; });
                                var out = banner(passed, passed ? "Connection test passed" : "Connection test failed") + "<ol class=\"ldap-diag__steps\">";
                                res.steps.forEach(function (s) {
                                    out += "<li class=\"" + (s.ok ? "is-ok" : "is-fail") + "\">" + icon(s.ok ? "check" : "x") + "<span>" + esc(s.label) + "</span></li>";
                                });
                                out += "</ol>";
                                res.steps.forEach(function (s) {
                                    if (s.data && s.data.attributes) out += record(s.data);
                                });
                                done(out);
                            };

                            xhr.send(Object.keys(payload).map(function (k) {
                                return encodeURIComponent(k) + "=" + encodeURIComponent(payload[k]);
                            }).join("&"));
                        });
                    })();
                    </script>
                    ';
            }
            echo '</div></section>';
        }
        echo '</div><script>if (window.lucide && window.lucide.createIcons) { window.lucide.createIcons(); }</script>';

        return;
    }

    /**
     * Save the information recived for a group.
     *
     * @return bool true if the operation was successfull false otherwise
     */
    public function saveElement($regroup)
    {
        if ($regroup == 'suiteman') {
            return $this->_saveSuiteManager();
        }

        if ((int) $regroup === MANUAL_UTILS_GROUP || $this->isRegroupHidden($regroup)) {
            return true;
        }

        $tenantConditions = getTenantSettingsQuery('core_setting');

        $reSetting = sql_query("
		SELECT param_name, value_type, extra_info, param_value, pack
		FROM " . $this->table . "
		WHERE regroup = '" . $regroup . "' AND (hide_in_modify = '0' OR hide_in_modify IS NULL) and value_type != 'button' $tenantConditions");

        $re = true;
        $auditChanges = [];
        $auditFailed = [];
        while (list($var_name, $value_type, $extra_info, $param_value, $pack) = sql_fetch_row($reSetting)) {
            // a hidden section is not posted: leave its values untouched instead of blanking them
            if ($this->isPackHidden((int)$regroup, (string)$pack) || $this->isParamHidden((int)$regroup, (string)$var_name)) {
                continue;
            }
            $skip = false;
            switch ($value_type) {
                case 'menuvoice':
                    require_once _adm_ . '/lib/lib.menu.php';
                    $menu_man = new MenuManager();
                    if (isset($_POST['option'][$var_name]) && $_POST['option'][$var_name] == 1) {
                        $menu_man->addPerm(ADMIN_GROUP_GODADMIN, '/lms/admin' . $extra_info);
                        $new_value = 1;
                    } else {
                        $menu_man->removePerm(ADMIN_GROUP_GODADMIN, '/lms/admin' . $extra_info);
                        $new_value = 0;
                    }
                    break;
                case 'menuvoice_course_public':
                    $after_reload_perm = true;
                    require_once _adm_ . '/lib/lib.menu.php';
                    $menu_man = new MenuManager();
                    if (isset($_POST['option'][$var_name]) && $_POST['option'][$var_name] == 1) {
                        $perm = explode(';', $extra_info);
                        foreach ($perm as $k => $perm_suffix) {
                            $menu_man->addPerm('/oc_0', '/lms/course' . trim($perm_suffix));
                        }
                        $new_value = 1;
                    } else {
                        $perm = explode(';', $extra_info);
                        foreach ($perm as $k => $perm_suffix) {
                            $menu_man->removePerm('/oc_0', '/lms/course' . trim($perm_suffix));
                        }
                        $new_value = 0;
                    }
                    break;
                case 'tablist_coursecatalogue':
                    $tab_selected = [];
                    foreach ($_POST['tablist'] as $tab_code => $v) {
                        $tab_selected[$tab_code] = 1;
                    }
                    $new_value = urlencode(Util::serialize($tab_selected));
                    break;

                case 'tablist_mycourses':
                    $temp_arr = [];
                    for ($i = 0; $i < 3; ++$i) {
                        $temp_var = $_POST['mycourses'][$i];
                        if ($temp_var != '' && !in_array($temp_var, $temp_arr)) { //avoid repeated params
                            $temp_arr[] = $temp_var;
                        }
                    }
                    $new_value = implode(',', $temp_arr);
                    break;
                case 'home_page_option':
                    // setting enabled in middle_area options
                    $new_value = $_POST['home_page_option'];
                    switch ($new_value) {
                        case 'my_courses':
                            CoreMenu::set(CoreMenu::getByMVC('lms/mycourses/show')->idMenu, ['is_active' => true]);
                            break;
                        case 'catalogue':
                            CoreMenu::set(CoreMenu::getByMVC('lms/catalog/show')->idMenu, ['is_active' => true]);
                            break;
                        case 'dashboard':
                            CoreMenu::set(CoreMenu::getByMVC('lms/dashboard/show')->idMenu, ['is_active' => true]);
                            break;
                        case 'home':
                            CoreMenu::set(CoreMenu::getByMVC('lms/home/show')->idMenu, ['is_active' => true]);
                            break;
                        case 'welcome':
                            CoreMenu::set(CoreMenu::getByMVC('home/welcome')->idMenu, ['is_active' => true]);
                            break;
                    }
                    break;

                //if is int cast it
                case 'language':
                    $lang = \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();
                    $new_value = $lang[$_POST['option'][$var_name]];
                    break;
                case 'template':
                    $templ = getTemplateList();
                    $new_value = $templ[$_POST['option'][$var_name]];
                    break;
                case 'template_domain_node':
                    $values = [];
                    for ($i = 0; $i < count($_POST['option'][$var_name]['template']); ++$i) {
                        $item = $_POST['option'][$var_name];
                        $values[] = [
                            'template' => $item['template'][$i],
                            'node' => $item['node'][$i],
                            'domain' => $item['domain'][$i],
                        ];
                    }

                    $new_value = json_encode($values, true);
                    break;
                case 'int':
                    $new_value = (int)$_POST['option'][$var_name];
                    break;
                case 'select':
                    $allowed = array_map(static function ($choice) {
                        return explode('=', $choice, 2)[0];
                    }, explode('|', (string)$extra_info));
                    $new_value = (string)($_POST['option'][$var_name] ?? '');
                    if (!in_array($new_value, $allowed, true)) {
                        $skip = true;
                    }
                    break;
                case 'secret':
                    $new_value = trim((string)($_POST['option'][$var_name] ?? ''));
                    if ($new_value === '') {
                        $skip = true;
                    } else {
                        require_once _lms_ . '/lib/lib.certificate_storage.php';
                        $new_value = CertificateStorage::encryptSecret($new_value);
                    }
                    break;
                //if is enum switch value to on or off
                case 'on_usercourse_empty':
                case 'enum':
                    if (isset($_POST['option'][$var_name])) {
                        $new_value = 'on';
                    } else {
                        $new_value = 'off';
                    }
                    break;
                case 'check':
                    if (isset($_POST['option'][$var_name]) && $_POST['option'][$var_name] == 1) {
                        $new_value = 1;
                    } else {
                        $new_value = 0;
                    }
                    break;
                case 'menuvoice':
                    require_once _adm_ . '/lib/lib.menu.php';
                    $menu_man = new MenuManager();
                    if (isset($_POST['option'][$var_name]) && $_POST['option'][$var_name] == 1) {
                        $menu_man->addPerm(ADMIN_GROUP_GODADMIN, '/framework/admin' . $extra_info);
                        $new_value = 1;
                    } else {
                        $menu_man->removePerm(ADMIN_GROUP_GODADMIN, '/framework/admin' . $extra_info);
                        $new_value = 0;
                    }
                    break;
                //else simple assignament
                case 'html':
                    $new_value = $_POST['option'][$var_name];
                    $new_value = strip_tags($_POST['option'][$var_name], '<a><b><i><sup>');
                    $new_value = str_replace('"', "'", $new_value);
                    break;
                case 'logo':
                    $new_value = $this->uploadLogo($var_name);
                    if ($new_value === false || empty($new_value)) {
                        $skip = true;
                        // Remove on the settings page clears the setting only: the file may still be linked elsewhere (Tangerinelive)
                        if ($new_value === '' && !empty($_POST['remove_logo'][$var_name]) && in_array($var_name, self::BRAND_IMAGES, true)) {
                            $skip = false;
                        }
                    }
                    break;
                case 'color':
                    $new_value = self::validColor((string) ($_POST['option'][$var_name] ?? ''));
                    if ($new_value === null) {
                        // never written to the page's CSS unchecked: keep the saved color
                        $skip = true;
                        $re = false;
                        $auditFailed[] = $var_name;
                    }
                    break;
                default:
                    $new_value = $_POST['option'][$var_name];
            }
            //skip values that are not set in the post request if it is a tenant
            if (!empty(getCurrentTenantId()) && !isset($_POST['option'][$var_name]) && $value_type != 'logo') {
                $skip = true;
            }
            if (!$skip) {
                $query = "UPDATE " . $this->table . " SET param_value = '" . sanitizeData($new_value) . "' WHERE param_name = '" . sanitizeData($var_name) . "' AND regroup = '" . sanitizeData($regroup) . "' $tenantConditions ";
                if (!sql_query($query)) {
                    $re = false;
                    $auditFailed[] = $var_name;
                } else {
                    // only changed parameters are audited; secrets never keep their values
                    $change = \Tangerine365\lib\Audit\AuditLog::diff([$var_name => $param_value], [$var_name => stripslashes((string)$new_value)], [
                        'labels' => [$var_name => $var_name],
                        'sensitive' => in_array($value_type, ['password', 'secret'], true) ? [$var_name] : [],
                    ]);
                    $auditChanges += $change;
                }
            }
        }

        if ($auditChanges || $auditFailed) {
            $plugin = Tangerine365\lib\Get::req('plugin', DOTY_STRING, '');
            \Tangerine365\lib\Audit\AuditLog::record('Core App Setting Update', [
                'summary' => $auditFailed ? 'System settings partially saved' : 'System settings updated',
                'event_type' => 'settings.updated',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('settings', $regroup, $plugin !== '' ? $plugin . ' plugin settings' : 'Settings group ' . $regroup, ['label' => 'Settings']),
                'changes' => $auditChanges,
                'context' => $auditFailed ? ['Failed Parameters' => implode(', ', $auditFailed)] : [],
                'result' => $auditFailed ? \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED : \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS,
            ]);
        }


        return $re;
    }

    /**
     * A color setting is written straight into the page's CSS (Layout::getVariablesDef), so only
     * empty, hex (#abc, #aabbcc, #aabbccdd, with or without #) and rgb()/rgba() values are accepted.
     *
     * @return string|null the trimmed value, or null when it is not a color
     */
    public static function validColor(string $value): ?string
    {
        $value = trim($value);
        if ($value === '' || preg_match('/^#?([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value)) {
            return $value;
        }
        if (!preg_match('/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*(?:,\s*(\d*\.?\d+)\s*)?\)$/i', $value, $m)) {
            return null;
        }

        return max($m[1], $m[2], $m[3]) <= 255 && (!isset($m[4]) || (float) $m[4] <= 1) ? $value : null;
    }

    /** Script, stylesheet and color picker library of the Appearance and Logo & Favicon sections, printed once. */
    private function brandingAssets(): string
    {
        if (self::$brandingAssetsPrinted) {
            return '';
        }
        self::$brandingAssetsPrinted = true;
        $version = static function (string $file): string {
            $path = _templates_ . '/' . getDefaultTemplate() . '/' . $file;

            return is_file($path) ? (string) filemtime($path) : '1';
        };

        return '<link rel="stylesheet" href="' . Layout::path() . 'style/settings-branding.css?v=' . $version('style/settings-branding.css') . '">'
            // iro.js 5.5.2 (MPL 2.0), kept in addons/iro
            . '<script src="' . \Tangerine365\lib\Get::rel_path('base') . '/addons/iro/iro.min.js?v=5.5.2"></script>'
            . '<script src="' . Layout::path() . 'script/settings-branding.js?v=' . $version('script/settings-branding.js') . '"></script>';
    }

    /** One Appearance row: swatch, value (HEX or RGBA display), picker button and opacity; option[...] always posts rgba(). */
    private function colorField(string $label, string $name, string $value): string
    {
        $e = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        $id = 'color_' . $e($name);

        return $this->brandingAssets()
            . '<div class="color-row" data-color-row data-css-var="--' . $e(str_replace('_', '-', $name)) . '">'
            . '<label class="color-row__label" for="' . $id . '_text">' . $label . '</label>'
            . '<div class="color-row__controls">'
            . '<button type="button" class="color-row__swatch" data-color-open aria-label="' . $e(strip_tags($label)) . ': open color picker"><span></span></button>'
            . '<input type="text" class="form-control color-row__text" id="' . $id . '_text" autocomplete="off" spellcheck="false" placeholder="Not set" aria-describedby="' . $id . '_err">'
            . '<input type="hidden" name="option[' . $e($name) . ']" value="' . $e($value) . '" data-color-value>'
            . '<span class="color-row__alpha" data-color-alpha title="Opacity">100%</span>'
            . '<button type="button" class="color-row__pick" data-color-open aria-label="' . $e(strip_tags($label)) . ': open color picker"><i data-lucide="pipette"></i></button>'
            . '</div>'
            . '<div class="color-row__error" id="' . $id . '_err" role="alert"></div>'
            . '</div>';
    }

    /** One Logo & Favicon card: saved image or placeholder, Change (picked file previewed until saved) and Remove. */
    private function brandImageCard(string $label, string $name, string $value, int $maxMb): string
    {
        $e = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        // the same limit the plain file field shows (Form::getFilefield2)
        $maxMb = min(array_filter([intval(ini_get('post_max_size')), intval(ini_get('upload_max_filesize')), $maxMb])) ?: $maxMb;

        $src = '';
        if ($value !== '' && basename($value) === $value) {
            if (fsMethod()) {
                $src = \Tangerine365\lib\Get::cfg('fsfilepath') . '/common/brands/' . $value;
            } elseif (is_file(_files_ . '/common/brands/' . $value)) {
                // same file name on every upload: the modification time keeps the browser from showing the old one
                $src = \Tangerine365\lib\Get::rel_path('base') . '/' . _folder_files_ . '/common/brands/' . rawurlencode($value) . '?v=' . filemtime(_files_ . '/common/brands/' . $value);
            }
        }
        $plainLabel = $e(strip_tags($label));

        return $this->brandingAssets()
            . '<div class="brand-card" data-brand-card data-label="' . $plainLabel . '" data-max-mb="' . $maxMb . '">'
            . '<div class="brand-card__meta">'
            . '<strong>' . $label . '</strong>'
            . '<span>(Max. ' . $maxMb . ' Mb)</span>'
            . '<span class="brand-card__allowed">Allowed: *.png</span>'
            . '<span class="brand-card__status" data-brand-status role="status"></span>'
            . '</div>'
            . '<div class="brand-card__preview' . ($name === 'favicon' ? ' brand-card__preview--icon' : '') . '">'
            . '<img src="' . $e($src) . '" alt="' . $plainLabel . ' preview" data-brand-img data-saved="' . $e($src) . '"' . ($src === '' ? ' hidden' : '') . '>'
            . '<span class="brand-card__empty" data-brand-empty' . ($src === '' ? '' : ' hidden') . '><i data-lucide="image-off"></i>No image</span>'
            . '</div>'
            . '<div class="brand-card__actions">'
            . '<button type="button" class="brand-btn brand-btn--change" data-brand-change><i data-lucide="pencil"></i> Change</button>'
            . '<button type="button" class="brand-btn brand-btn--remove" data-brand-remove' . ($value === '' ? ' hidden' : '') . '><i data-lucide="trash-2"></i> Remove</button>'
            . '</div>'
            . '<input type="file" name="option[' . $e($name) . ']" accept=".png" data-brand-file hidden>'
            . '<input type="hidden" name="remove_logo[' . $e($name) . ']" value="" data-brand-remove-flag>'
            . '</div>';
    }

    public function uploadLogo($logotype)
    {
        require_once _base_ . '/lib/lib.upload.php';
        $logoFile = (isset($_FILES['option']) && $_FILES['option']['tmp_name'][$logotype] != '' ? $_FILES['option']['tmp_name'][$logotype] : false);

        $currentTenantId = getCurrentTenantId();
        $filename = '';
        $filename_suffix = !empty($currentTenantId) ? '_' . $currentTenantId : '';

        sl_open_fileoperations();
        $path = '/common/brands/';
        if (!fsMethod()) {
            if (!is_dir(_files_ . $path)) {
                mkdir(_files_ . $path, 0777, true);
            }
        }

        $path = $path . (substr($path, -1) != '/' && substr($path, -1) != '\\' ? '/' : '');
        if (!empty($logoFile)) {
            // the stored name drops the original one, so check it (danger.exe.png) before it is lost; logos are images only
            if (($rejection = Validator::imageUploadRejection($_FILES['option']['tmp_name'][$logotype], $_FILES['option']['name'][$logotype])) !== null) {
                \Tangerine365\lib\Tangerine365::addError("Error: The file type is not allowed. Please upload a valid file. ($rejection)");
                return false;
            }
            $logoFilename = explode('.', $_FILES['option']['name'][$logotype]);
            $file_extension = strtolower(end($logoFilename));
            $scrLogo = $_FILES['option']['tmp_name'][$logotype];
            $filename = $logotype . $filename_suffix . '.' . $file_extension;
            $dstLogo = $path . $filename;
            $strategy = UploadStrategyFactory::getStrategy();
            $uploadResult = $strategy->upload($scrLogo, $dstLogo);
            if (!$uploadResult['success']) {
                return false;
            }

        }
        sl_close_fileoperations();

        return $filename;
    }


    public function getSystemVariablesGroup()
    {
        $tenant_query = getTenantQuery("core_system_variables");
        $sysvargroup = sql_query("SELECT * FROM core_system_variables WHERE parent_id = '0' $tenant_query ORDER BY id ");

        $group = [];
        foreach ($sysvargroup as $row) {
            $group[$row['id']] = $row['description'];
        }

        return $group;
    }

    public function printSysVariableTable($regroup)
    {
        $tenant_query = getTenantQuery("core_system_variables");
        $query = "SELECT * FROM core_system_variables WHERE parent_id = '$regroup' $tenant_query ORDER BY id";
        $parentElement = $this->getSystemVariable($regroup);
        $parentDesc = (!empty($parentElement)) ? $parentElement['description'] : "";
        $newButton = '<div class="gap-3">
                            <button type="button" class="forma-button" data-modal-title="Create New ' . $parentDesc . '" data-bs-toggle="modal" data-bs-target="#systemVariableModal" data-href="ajax.adm_server.php?r=adm/setting/savesysvariables&parent_id=' . $regroup . '">
                                Create New
                            </button>
                            <button type="button" class="forma-button forma-button-v1 ms-2" data-modal-title="CSV Import - ' . $parentDesc . '" data-bs-toggle="modal" data-bs-target="#systemVariableImportModal" data-href="ajax.adm_server.php?r=adm/setting/importsysvariables&parent_id=' . $regroup . '">
                                <i data-lucide="upload"></i> CSV Import
                            </button>
                        </div><br><br>';

        // disciplines that learners added from their CV wait here until an administrator approves them
        $pendingBanner = '';
        if (\Tangerine365\lib\CvImport\DisciplineApproval::isAvailable() && (int) $regroup === \Tangerine365\lib\CvImport\DisciplineApproval::parentId()) {
            $pendingCount = count(\Tangerine365\lib\CvImport\DisciplineApproval::listPending());
            if ($pendingCount > 0) {
                $pendingBanner = '<div class="alert alert-warning d-flex justify-content-between align-items-center">'
                    . '<span><strong>' . $pendingCount . '</strong> discipline' . ($pendingCount === 1 ? '' : 's') . ' added from learners\' CVs '
                    . ($pendingCount === 1 ? 'is' : 'are') . ' waiting for your approval.</span>'
                    . '<a class="forma-button btn-sm" href="index.php?r=adm/setting/disciplineapproval">Review and approve</a></div>';
            }
        }

        $res = sql_query($query);
        $tableData = '
        <table class="table">
            <thead>
                <tr>
                <th scope="col">#</th>
                <th scope="col">Short Code</th>
                <th scope="col">Description</th>
                <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
        ';
        if ($res && $this->db->num_rows($res) > 0) {
            $sno = 1;
            while ($records = $this->db->fetch_assoc($res)) {
                $isPending = isset($records['status']) && $records['status'] === \Tangerine365\lib\CvImport\DisciplineApproval::PENDING;
                $pendingBadge = $isPending ? ' <span class="badge bg-warning text-dark">Pending approval</span>' : '';
                $tableData .= '<tr>
                    <td>
                        ' . $sno++ . '
                    </td>
                    <td>' . $records['code'] . '</td>
                    <td>' . $records['description'] . $pendingBadge . '</td>
                    <td>
                        <button class="forma-button__action forma-edit" data-modal-title="Edit ' . $parentDesc . '" data-bs-toggle="modal" data-bs-target="#systemVariableModal" data-code="' . htmlspecialchars((string) $records['code'], ENT_QUOTES, 'UTF-8') . '" data-desc="' . htmlspecialchars((string) $records['description'], ENT_QUOTES, 'UTF-8') . '" data-href="ajax.adm_server.php?r=adm/setting/savesysvariables&parent_id=' . $regroup . '&id=' . $records['id'] . '"><i data-lucide="pencil"></i> <span>Edit</span></button>
                        <a class="forma-button__action forma-delete" href="ajax.adm_server.php?r=adm/setting/deletesysvariable&id=' . $records['id'] . '" onclick="return deleteItem(this);"><i data-lucide="trash-2"></i> Delete</a>
                    </td>
                </tr>';
            }
        } else {
            $tableData .= '<tr>
                <td colspan="4" align="center">
                NO RECORD FOUND
                </td>
            </tr>';
        }
        $tableData .= '
                </tbody>
            </table>';
        echo $newButton . $pendingBanner . $tableData;
        return;
    }

    public function getSystemVariable($itemid = null)
    {
        $records = [];
        $itemIdQuery = (!empty($itemid)) ? "AND (id='$itemid') " : "";
        $tenant_query = getTenantQuery("core_system_variables");
        $query = "SELECT * FROM core_system_variables WHERE (1=1) $itemIdQuery $tenant_query ORDER BY id";
        $res = sql_query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            $records = $this->db->fetch_assoc($res);
        }

        return $records;
    }

    public function saveSysVariables($requestData)
    {
        $response = [
            'success' => false,
            'message' => 'Invalid request please try again',
        ];

        // Check if $requestData is empty or not an array
        if (empty($requestData) || !is_array($requestData)) {
            $response['message'] = "Incomplete request";
            return $response;
        }

        $id = isset($requestData['id']) ? $requestData['id'] : null;
        $parent_id = $requestData['parent_id'];
        $code = $requestData['code'];
        $description = sanitizeData($requestData['description']);
        $tenant_query = getTenantQuery("core_system_variables");
        try {
            if (!empty($id)) {
                //Update query
                $query = "UPDATE core_system_variables SET description='$description' ";
                if (!empty($code)) {
                    $query .= ",code='$code' ";
                }
                $query .= "WHERE id='$id' "  . $tenant_query;

                // Check if the code has changed and already exists in another record
                if (!empty($code)) {
                    $codeQuery = "SELECT 1 FROM core_system_variables WHERE parent_id='$parent_id' AND id != '$id' AND code='$code' $tenant_query LIMIT 1";
                    $codeResp = sql_query($codeQuery);
                    if ($codeResp && $this->db->num_rows($codeResp) > 0) {
                        $response['message'] = 'Sorry, Short Code already in use by another record';
                        return $response;
                    }
                }
            } else {
                //Insert query
                $query = "INSERT INTO core_system_variables (parent_id, description";
                if (!empty($code)) {
                    $query .= ", code";
                }
                $query .= ") VALUES ('$parent_id', '$description'";
                if (!empty($code)) {
                    $query .= ", '$code'";
                }
                $query .= ")";
            }

            // Check if code already exists
            if (empty($id)) {
                $existQuery = "SELECT 1 FROM core_system_variables WHERE parent_id='$parent_id' AND code='$code' $tenant_query LIMIT 1";
                $resp = sql_query($existQuery);
                if ($resp && $this->db->num_rows($resp) > 0) {
                    $response['message'] = 'Sorry, Short Code already exists';
                    return $response;
                }
            }

            $queryResult = sql_query($query);
            if($queryResult && empty($id)) {
                updateTenantIdAfterInsert("core_system_variables");
            }

            if ($queryResult) {
                $response = [
                    'success' => true,
                    'message' => 'Record saved successfully',
                    'query' => $query
                ];
            } else {
                $response = [
                    'success' => false,
                    'message' => 'Failed to save record',
                    'query' => $query
                ];
            }
        } catch (\Exception $ex) {
            $response = [
                'success' => false,
                'message' => $ex->getMessage(),
            ];
        }

        return $response;
    }

    public function importSysVariables($parentId, $rows)
    {
        $result = [
            'success' => true,
            'imported' => 0,
            'skipped' => 0,
            'errors' => [],
        ];

        $lineNo = 0;
        $firstRow = true;
        foreach ($rows as $row) {
            $lineNo++;

            if ($firstRow) {
                $firstRow = false;

                if (isset($row[0])) {
                    $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', $row[0]);
                }

                $firstCell = strtolower(trim($row[0] ?? ''));
                if (strpos($firstCell, 'code') !== false || strpos($firstCell, 'short') !== false) {
                    continue;
                }
            }

            $code = trim($row[0] ?? '');
            $description = trim($row[1] ?? '');

            if ($code === '') {
                $result['skipped']++;
                $result['errors'][] = ['line' => $lineNo, 'code' => '', 'message' => 'Short Code is empty'];
                continue;
            }

            if ($description === '') {
                $result['skipped']++;
                $result['errors'][] = ['line' => $lineNo, 'code' => $code, 'message' => 'Description is empty'];
                continue;
            }

            $code = sanitizeData($code);
            $response = $this->saveSysVariables([
                'parent_id' => $parentId,
                'code' => $code,
                'description' => $description,
            ]);

            if (!empty($response['success'])) {
                $result['imported']++;
            } else {
                $result['skipped']++;
                $result['errors'][] = [
                    'line' => $lineNo,
                    'code' => $code,
                    'message' => $response['message'] ?? 'Failed to import record',
                ];
            }
        }

        if ($result['imported'] === 0 && !empty($result['errors'])) {
            $result['success'] = false;
        }

        return $result;
    }

    public function deleteSysVariables($id)
    {
        $tenant_query = getTenantQuery("core_system_variables");
        $query = "DELETE FROM core_system_variables WHERE id = '" . $id . "'" . $tenant_query;
        $queryResult = sql_query($query);
        return $queryResult;
    }


    //Save banner
    public function saveBanner($bannerid, $title, $filename, $link, $status)
    {
        $bannerid = $this->db->real_escape_string($bannerid);
        $title = $this->db->real_escape_string($title);
        $filename = $this->db->real_escape_string($filename);
        $link = $this->db->real_escape_string($link);
        $status = $this->db->real_escape_string($status);

        if (empty($bannerid)) {
            // Insert new banner
            $params = [
                'title' => $title,
                'filename' => $filename,
                'link' => $link,
                'status' => $status
            ];
            $sql = getQuery("SettingAdmQuery", "saveBanner", $params);
        } else {
            // Update existing banner
            $imagePath = !empty($filename) ? ", image_path = '$filename'" : '';
            $params = [
                'title' => $title,
                'imagePath' => $imagePath,
                'link' => $link,
                'status' => $status,
                'bannerid' => $bannerid
            ];
            $sql = getQuery("SettingAdmQuery", "updateBanner", $params);
        }

        // Execute the query
        $res = sql_query($sql);

        return $res ? true : false;
    }

   // Fetch banners
    public function getBanners($status = null)
    {
        $banners = [];
        $siteUrl = Tangerine365\lib\Get::site_url();
        $path = _files_ . '/common/banners/';
        $bannerBaseUrl = $siteUrl . _folder_files_ . '/common/banners/';

        $params = [];
        if (!empty($status)) {
            $status = $this->db->real_escape_string($status);
            $params = [
                'status' => $status
            ];
        }
        $query = getQuery("SettingAdmQuery", "getBanners", $params);

        $res = sql_query($query);

        if ($res && $this->db->num_rows($res) > 0) {
            while ($row = $this->db->fetch_assoc($res)) {
                if (!empty($row['image_path']) && is_file($path . $row['image_path'])) {
                    $row['banner_url'] = $bannerBaseUrl . $row['image_path'];
                    $banners[] = $row;
                }
            }
        }

        return $banners;
    }

    //Fetch banner by ID
    public function getBannerById($id)
    {
        $banner = [];

        $params = [
            'id' => $id
        ];
        $query = getQuery("SettingAdmQuery", "getBannerById", $params);

        $res = sql_query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            $banner = $this->db->fetch_assoc($res);
        }
        return $banner;
    }

    //Delete banner
    public function deleteBanner($id)
    {
        $oldBannerData = $this->getBannerById($id);
        $oldBannerFile = $oldBannerData['image_path'] ?? '';
        $path = _files_ . '/common/banners/';

        $query = "DELETE FROM core_footer_banners WHERE id = $id";
        $res = sql_query($query);

        if ($res && !empty($oldBannerFile)) {
            if (is_file("$path$oldBannerFile")) {
                unlink("$path$oldBannerFile");
            }
        }

        return $res ? true : false;
    }

    private function isBaseSuperAdmin(): bool
    {
        return isBaseSuperAdmin();
    }

    /**
     * 1Gov sections (packs) that are not shown: E-commerce and Google are not in use for anyone; Security and
     * Debug options are for the base Super Administrator only; accounts and passwords are managed in Gov
     * Workspace, so the password and registration rules stay with Super Administrators (they still govern base accounts).
     */
    /**
     * Branding is for the base Super Administrator on 1Gov. Elsewhere a tenant admin keeps it only while
     * ALLOW_TENANT_CUSTOMIZATION is on (when it is off the tenant values are ignored anyway).
     */
    private function isCustomizationPackHidden(int $groupId, string $pack): bool
    {
        if ((self::NAMES[$groupId] ?? '') !== 'Main_options' || !in_array($pack, self::CUSTOMIZATION_PACKS, true)) {
            return false;
        }
        if (is1Gov()) {
            return !$this->isBaseSuperAdmin();
        }

        return !empty(getCurrentTenantId()) && !allowTenantCustomization();
    }

    private function isPackHidden(int $groupId, string $pack): bool
    {
        // certificate storage (target, Google service-account key, API token) is platform-wide: base Super Administrator only
        if ($pack === 'cert_storage' && !$this->isBaseSuperAdmin()) {
            return true;
        }

        return $this->isPackHiddenOnOneGov($groupId, $pack) || $this->isCustomizationPackHidden($groupId, $pack);
    }

    private function isPackHiddenOnOneGov(int $groupId, string $pack): bool
    {
        if (!is1Gov()) {
            return false;
        }

        $group = self::NAMES[$groupId] ?? '';
        if ($pack === 'ecommerce') {
            return true;
        }
        if ($group === 'Advanced') {
            if ($pack === 'google') {
                return true;
            }
            if (in_array($pack, ['security', 'debug'], true) || in_array($pack, self::ONEGOV_ADMIN_HIDDEN_ADVANCED_PACKS, true)) {
                return !$this->isBaseSuperAdmin();
            }
        }

        return $group === 'User' && in_array($pack, self::ONEGOV_HIDDEN_USER_PACKS, true) && !isSuperAdmin();
    }

    private function isParamHidden(int $groupId, string $param): bool
    {
        return is1Gov() && !$this->isBaseSuperAdmin()
            && in_array($param, self::ONEGOV_ADMIN_HIDDEN_PARAMS[self::NAMES[$groupId] ?? ''] ?? [], true);
    }

    // a tab is listed only when at least one of its settings would be shown
    private function hasVisibleSettings(int $groupId): bool
    {
        $tenantConditions = getTenantSettingsQuery('core_setting');
        $rows = sql_query("SELECT pack, param_name FROM " . $this->table . " WHERE regroup = '" . $groupId . "' AND (hide_in_modify = '0' OR hide_in_modify IS NULL) $tenantConditions");
        foreach ($rows as $row) {
            if ($row['param_name'] === 'client_id' && !isSpecialUser()) {
                continue;
            }
            if (!$this->shouldExcludePackForTenant($groupId, (string) $row['pack']) && !$this->isParamHidden($groupId, (string) $row['param_name'])) {
                return true;
            }
        }

        return false;
    }

    private function shouldExcludePackForTenant(int $groupId, string $pack): bool
    {
        if ($this->isPackHidden($groupId, $pack)) {
            return true;
        }

        if (empty(getCurrentTenantId())) {
            return false;
        }

        if (!isset(self::NAMES[$groupId])) {
            return false;
        }

        $groupName = self::NAMES[$groupId];

        if (!isset(self::EXCLUDE_PACKS_FOR_TENANTS[$groupName])) {
            return false;
        }

        if (empty(self::EXCLUDE_PACKS_FOR_TENANTS[$groupName])) {
            return false;
        }

        return in_array($pack, (array)self::EXCLUDE_PACKS_FOR_TENANTS[$groupName], true);
    }

}
