<?php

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

defined('IN_FORMA') or exit('Direct access is forbidden.');

class PluginmanagerAdm extends Model
{
    private const PLUGIN_ICONS = [
        'plug', 'puzzle', 'bot', 'database', 'trophy', 'headphones', 'headset',
        'book-open', 'video', 'mail', 'calendar-days', 'shield-check', 'key-round',
        'lightbulb', 'users', 'file-text', 'store', 'wifi', 'clipboard-check',
        'triangle-alert', 'facebook', 'linkedin', 'twitter',
    ];
    protected $db;
    protected $table;
    protected $plugin_core;
    public static $plugins_active;
    protected $systemManager;

    public function __construct()
    {
        $this->db = \FormaLms\db\DbConn::getInstance();
        $this->table = '%adm_plugin';
        $this->plugin_core = [
            'FormaAuth',
        ];
        $this->systemManager = \FormaLms\lib\System\SystemManager::getInstance();
        parent::__construct();
    }

    public function getPerm()
    {
        return [
            'view' => 'standard/view.png',
        ];
    }

    /**
     * Read specified plugin manifest.
     *
     * @param $plugin_name
     * @param bool $key
     *
     * @return bool|mixed
     */
    public static function readPluginManifest($plugin_name, $key = false)
    {
        $plugin_file = _plugins_ . '/' . $plugin_name . '/manifest.xml';
        if (!file_exists($plugin_file)) {
            return [];
        }
        if ($xml = simplexml_load_string(file_get_contents($plugin_file))) {
            $man_json = json_encode($xml);
            $man_array = json_decode($man_json, true);

            if (!$xml->name) {
                return [];
            } else {
                $icon = strtolower(trim((string)($man_array['icon'] ?? '')));
                $man_array['icon'] = in_array($icon, self::PLUGIN_ICONS, true) ? $icon : 'puzzle';
                if (is_array($man_array) && $key !== false) {
                    if (array_key_exists($key, $man_array)) {
                        return $man_array[(string)$key];
                    }
                }
                return $man_array;
            }
        } else {
            return [];
        }
    }

    /**
     * Get specified plugin information giving [plugin_id | code | name].
     *
     * @param $id
     * @param string $type_id
     *
     * @return array
     */
    public function getPluginFromDB($id, $type_id = 'plugin_id')
    {
        switch ($type_id) {
            case 'plugin_id':
                $where_id = '  plugin_id = ' . FormaLms\lib\Get::filter($id, DOTY_INT);
                break;
            case 'name':
                $where_id = "  name = '" . FormaLms\lib\Get::filter($id, DOTY_MIXED) . "' ";
                break;
        }

        $query = 'SELECT * FROM ' . $this->table . ' WHERE  ' . $where_id;
        $re = sql_query($query);

        $row = sql_fetch_assoc($re);

        return $row;
    }

    /**
     * Compare two plugin's versions.
     *
     * @param $old
     * @param $new
     *
     * @return bool
     */
    public function isNewerVersion($old, $new)
    {
        return version_compare($old, $new) < 0;
    }

    /**
     * Check if there are online updates for specified plugin.
     *
     * @param $name
     *
     * @return bool
     */
    public function checkOnlineUpdate($name)
    {
        $info = self::readPluginManifest($name);
        if (isset($info['update'])) {
            $last_version = file_get_contents($info['update'] . '/?action=manifest&plugin=' . $name);
            $last_version_parsed = @json_decode(@json_encode(simplexml_load_string($last_version)), 1);
            if ($this->isNewerVersion($info['version'], $last_version_parsed['version'])) {
                return true;
            }
        }

        return false;
    }

    private static function scan_dir()
    {
        return array_diff(scandir(_plugins_), ['..', '.']);
    }

    /**
     * Normalize the legacy XML dependency shape into a predictable list.
     * A dependency version is treated as a minimum version; "required" defaults
     * to true so existing manifests retain their current behaviour.
     */
    private function normalizeDependencies(array $manifest)
    {
        if (empty($manifest['dependencies']) || !is_array($manifest['dependencies'])) {
            return [];
        }

        $dependencies = $manifest['dependencies']['dependency'] ?? $manifest['dependencies'];
        if (isset($dependencies['name']) || isset($dependencies['plugin'])) {
            $dependencies = [$dependencies];
        }

        $normalized = [];
        foreach ((array)$dependencies as $dependency) {
            if (!is_array($dependency)) {
                continue;
            }
            $name = trim((string)($dependency['plugin'] ?? $dependency['name'] ?? ''));
            if ($name === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $name)) {
                continue;
            }
            $requiredValue = strtolower(trim((string)($dependency['required'] ?? 'true')));
            $normalized[] = [
                'name' => $name,
                'version' => ltrim(trim((string)($dependency['version'] ?? '')), '>= '),
                'required' => !in_array($requiredValue, ['0', 'false', 'no'], true),
            ];
        }

        return $normalized;
    }

    private function getInstalledPluginRegistry()
    {
        $registry = [];
        $result = sql_query('SELECT name, title, version, active FROM ' . $this->table);
        if (is_iterable($result)) {
            foreach ($result as $row) {
                $registry[$row['name']] = $row;
            }
        }
        return $registry;
    }

    private function getDependencyStatuses(array $manifest, array $registry = null)
    {
        $registry = $registry ?? $this->getInstalledPluginRegistry();
        $statuses = [];
        foreach ($this->normalizeDependencies($manifest) as $dependency) {
            $installed = $registry[$dependency['name']] ?? null;
            $status = 'satisfied';
            if (!$installed) {
                $status = 'missing';
            } elseif (!$installed['active']) {
                $status = 'inactive';
            } elseif ($dependency['version'] !== '' && version_compare($installed['version'], $dependency['version'], '<')) {
                $status = 'incompatible';
            }
            $dependency['title'] = $installed['title'] ?? (self::readPluginManifest($dependency['name'], 'title') ?: $dependency['name']);
            $dependency['installed_version'] = $installed['version'] ?? null;
            $dependency['status'] = $status;
            $dependency['satisfied'] = $status === 'satisfied';
            $statuses[] = $dependency;
        }
        return $statuses;
    }

    private function requiredDependencyErrors(array $manifest)
    {
        return array_values(array_filter($this->getDependencyStatuses($manifest), static function ($dependency) {
            return $dependency['required'] && !$dependency['satisfied'];
        }));
    }

    private function addDependencyErrors(array $manifest)
    {
        foreach ($this->requiredDependencyErrors($manifest) as $dependency) {
            $requirement = $dependency['version'] !== '' ? ' >= ' . $dependency['version'] : '';
            \FormaLms\lib\Forma::addError(($manifest['title'] ?? $manifest['name']) . ' requires ' . $dependency['title'] . $requirement . '.');
        }
    }

    private function getActiveDependants($pluginName)
    {
        $dependants = [];
        foreach ($this->getInstalledPluginRegistry() as $name => $installed) {
            if (!$installed['active'] || $name === $pluginName) {
                continue;
            }
            foreach ($this->normalizeDependencies((array)self::readPluginManifest($name)) as $dependency) {
                if ($dependency['required'] && strcasecmp($dependency['name'], $pluginName) === 0) {
                    $dependants[] = $installed['title'] ?: $name;
                }
            }
        }
        return array_values(array_unique($dependants));
    }

    private function check_dependencies($manifest, $dependence = false)
    {
        if ($dependence) {
            $manifest = self::readPluginManifest($dependence);
        }
        $forma_version = FormaLms\lib\Get::sett('core_version');
        $check['dependencies'] = [];
        $check['forma_version'] = [];

        if (array_key_exists('forma_version', $manifest)) {
            if (is_array($manifest['forma_version']) && array_key_exists('min', $manifest['forma_version'])) {
                if (version_compare($forma_version, $manifest['forma_version']['min']) < 0) {
                    $check['forma_version'][] = ['name' => 'forma.lms', 'version' => $manifest['forma_version']['min']];
                }
            }
            if (is_array($manifest['forma_version']) && array_key_exists('max', $manifest['forma_version'])) {
                if (version_compare($manifest['forma_version']['max'], $forma_version) < 0) {
                    $check['forma_version'][] = ['name' => 'forma.lms', 'version' => $manifest['forma_version']['max']];
                }
            }
        }

        foreach ($this->getDependencyStatuses((array)$manifest) as $dependency) {
            if ($dependency['required'] && !$dependency['satisfied']) {
                $dependency['active'] = $dependency['status'] !== 'missing' && $dependency['status'] !== 'inactive';
                $check['dependencies'][] = $dependency;
            }
        }

        return $check;
    }

    private function is_dependence($name)
    {
        $dependencies = [];
        foreach ($this->getInstalledPlugins() as $file => $content) {
            $manifest = self::readPluginManifest($file);

            $dependencies = $this->check_dependencies($manifest, $name);
        }

        return $dependencies;
    }

    public function getInstalledPlugins()
    {
        $query = 'SELECT * FROM ' . $this->table;
        $re = sql_query($query);
        $plugins = [];
        while ($row = sql_fetch_assoc($re)) {
            if ($row['core'] == 1) {
                if ($row['active'] == 1) {
                    $plugins[$row['name']] = $row;
                } else {
                    $plugins[$row['name']] = false;
                }
            } else {
                $plugins[$row['name']] = $row;
            }
        }
        foreach ($this->plugin_core as $core_name) {
            if (!array_key_exists($core_name, $plugins)) {
                $manifest = self::readPluginManifest($core_name);
                $plugins[$manifest['name']] = $manifest;
            }
        }

        return array_filter($plugins);
    }

    public function getActivePlugins()
    {
        $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();

        if ($this->systemManager->checkSystemRoutes()) {
            self::$plugins_active = [];
            return self::$plugins_active;
        }
        if (!isset(self::$plugins_active)) {

            if ($session && $session->has('notuse_plugin') && $session->get('notuse_plugin') === true) {
                $query = 'SELECT * FROM ' . $this->table . ' WHERE core=1 ORDER BY priority ASC';
            } else {
                $query = 'SELECT * FROM ' . $this->table . ' WHERE  active=1 or core=1 ORDER BY priority ASC';
            }
            $re = sql_query($query);
            $plugins = [];
            if (is_iterable($re)) {
                foreach ($re as $row) {
                    if ($row['core'] == 1) {
                        if ($row['active'] == 1) {
                            $plugins[$row['name']] = $row;
                        } else {
                            $plugins[$row['name']] = [];
                        }
                    } else {
                        $plugins[$row['name']] = $row;
                    }
                    $plugins[$row['name']]['missing'] = !file_exists(_base_ . '/plugins/' . $row['name']);
                }
            }
            foreach ($this->plugin_core as $core_name) {
                if (!array_key_exists($core_name, $plugins)) {
                    $manifest = self::readPluginManifest($core_name);
                    $plugins[$manifest['name']] = $manifest;
                }
            }
            self::$plugins_active = array_filter($plugins);
        }

        return self::$plugins_active;
    }

    /**
     * Get plugins list (if parameter true returns only active plugins).
     *
     * @param bool $onlyActive
     *
     * @return array
     */
    public function getPlugins($onlyActive = false)
    {
        $plugins = [];
        $dp = opendir(_plugins_);
        //read each plugin in folder
        while ($file = readdir($dp)) {
            if (!preg_match("/^\./", $file)) {
                $manifest = self::readPluginManifest($file);
                //accept only plugins where manifest name is the folder name
                if ($manifest && $manifest['name'] == $file) {
                    $info = $this->getPluginFromDB($file, 'name');
                    //if plugin is installed
                    if ($info) {
                        // UI metadata always comes from the manifest, including for installed plugins.
                        $info = array_merge($manifest, $info);
                        $info['version_error'] = false;
                        // check plugin version
                        if ($this->isNewerVersion($info['version'], $manifest['version'])) {
                            $info['update'] = true;
                            $info['online'] = false;
                        } elseif ($info['version'] != $manifest['version']) {
                            $info['version_error'] = true;
                        } elseif ($this->checkOnlineUpdate($file)) {
                            $info['update'] = true;
                            $info['online'] = true;
                        }
                        if (!$onlyActive) {
                            $dependencyCheck = $this->check_dependencies($manifest);
                            if (count($dependencyCheck['forma_version'])) {
                                $info['unsuitable_forma'] = true;
                                $info['active'] = 0;
                                $this->setupPlugin($info['name'], false);
                            }

                            $info['dependency_statuses'] = $this->getDependencyStatuses($manifest);
                            $info['dependencies_unsatisfied'] = $this->requiredDependencyErrors($manifest);
                            $plugins[$file] = $info;
                        } else {
                            if ($info['active'] == 1) {
                                $plugins[$file] = $info;
                            }
                        }
                        // if plugin is not installed
                    } elseif (!$onlyActive) {
                        // check if plugin depends from other plugins
                        $manifest['dependency_statuses'] = $this->getDependencyStatuses($manifest);
                        if (!count($dependencies = $this->requiredDependencyErrors($manifest))) {
                            $manifest['dependencies_unsatisfied'] = false;
                        } else {
                            $manifest['dependencies_unsatisfied'] = $dependencies;
                        }

                        $plugins[$file] = $manifest;
                    }
                }
            }
        }

        foreach ($plugins as $name => $manifest) {
            $dependants = $this->getActiveDependants($name);
            if ($dependants) {
                $plugins[$name]['dependence_of'] = array_fill_keys($dependants, true);
            }
        }
        closedir($dp);

        return $plugins;
    }

    /**
     * Import plugin's sql files.
     *
     * @param $fn
     *
     * @return array
     */
    public function importSqlFile($fn)
    {
        $res = ['ok' => true, 'log' => ''];
        if (file_exists($fn)) {
            $handle = fopen($fn, 'rb');
            if ($handle == false) {
                $res = ['ok' => false, 'log' => 'error opening file'];
            } else {
                $fileSz = filesize($fn);
                if ($fileSz > 0) {
                    $content = fread($handle, $fileSz);
                    fclose($handle);
                    // This two regexp works fine; don't edit them! :)
                    $content = preg_replace('/--(.*)[^$]/', '', $content);
                    $sql_arr = preg_split("/;([\s]*)[\n\r]/", $content);
                    foreach ($sql_arr as $sql) {
                        $qtxt = trim($sql);
                        if (!empty($qtxt)) {
                            $q = sql_query($qtxt);
                            if (!$q) {
                                $res['log'] .= sql_error() . "\n";
                                \FormaLms\lib\Forma::addError(sql_error() ?? '');
                                $res['ok'] = false;
                            }
                        }
                    }
                }
            }
        }
        return $res;
    }

    /**
     * Run specified plugin standard methods.
     *
     * @param $plugin_id
     * @param $method
     *
     * @return mixed
     */
    public function callPluginMethod($plugin_id, $method)
    {
        $res = sql_query('select name, version from ' . $this->table . "
					where name = '" . $plugin_id . "'");
        $plugin_name = $plugin_id;
        $plugin_version = null;
        if (sql_num_rows($res) > 0) {
            [$plugin_name, $plugin_version] = sql_fetch_row($res);
        }

        $plugin_class = 'Plugin';
        require_once _plugins_ . '/' . $plugin_name . '/' . $plugin_class . '.php';
        $dbDriver = getDatabaseDriver();
        $SqlFile = _plugins_ . '/' . $plugin_name . '/db/' . $method . '.sql';
        if(!empty($dbDriver) && is_dir(_plugins_ . '/' . $plugin_name . '/db/' . $dbDriver)){
             $SqlFile = _plugins_ . '/' . $plugin_name . '/db/' . $dbDriver . '/' . $method . '.sql';
        }
        $res = $this->importSqlFile($SqlFile);
        if (!$res['ok']) {
            return false;
        }
        if (method_exists('Plugin\\' . $plugin_name . '\\' . $plugin_class, $method)) {
            $fnResult = call_user_func(['Plugin\\' . $plugin_name . '\\' . $plugin_class, $method], $plugin_name, $plugin_version);

            return $fnResult === false ? false : true;
        }
    }

    /**
     * Remove plugin's settings from forma's settings.
     *
     * @param $plugin_name
     *
     * @return bool
     */
    private function removeSettings($plugin_name)
    {
        return (bool)sql_query("DELETE FROM %adm_setting WHERE pack='" . $plugin_name . "'");
    }

    /**
     * Remove plugin's requests from forma's requests.
     *
     * @param $plugin_name
     *
     * @return bool
     */
    private function removeRequests($plugin_name)
    {
        $plugin_info = $this->getPluginFromDB($plugin_name, 'name');

        return (bool)sql_query("DELETE FROM %adm_requests WHERE plugin='" . $plugin_info["plugin_id"] . "'");
    }

    private function getIdMenu($plugin_name)
    {
        $plugin_info = $this->getPluginFromDB($plugin_name, 'name');
        $idMenu = null;
        // Get idMenu
        $idMenuQuery = "SELECT idMenu FROM %adm_menu WHERE idPlugin = '" . $plugin_info['plugin_id'] . "'";
        $idMenuResult = sql_query($idMenuQuery);
        if ($idMenuResult) {
            if ($idMenuRow = sql_fetch_row($idMenuResult)) {
                return $idMenuRow[0];
            } else {
                return false;
            }
        } else {
            return false;
        }
    }

    /**
     * Remove plugin's menu.
     *
     * @param $plugin_name
     *
     * @return bool
     */
    private function removeMenu($plugin_name)
    {
        $plugin_info = $this->getPluginFromDB($plugin_name, 'name');
        $plugin_id = $plugin_info['plugin_id'];
        if (sql_query("DELETE FROM %adm_menu_under WHERE idMenu IN ( SELECT idMenu FROM %adm_menu WHERE idPlugin = $plugin_id ) ")) {
            if (sql_query("DELETE FROM %adm_menu WHERE idPlugin = $plugin_id ")) {
                return true;
            }
        }

        return false;
    }

    public function installTranslations($plugin_name)
    {
        $plugin_info = $this->getPluginFromDB($plugin_name, 'name');
        $check = true;
        $path = _plugins_ . '/' . $plugin_name . '/translations/';
        $model = new LangAdm();

        $installedLangs = $model->getLangCodeList();
        foreach ($installedLangs as $installedLang) {
            $lang_file = $path . 'lang[' . $installedLang . '].xml';

            if (file_exists($lang_file)) {
                $check = $model->importTranslation($lang_file, true, false, (int)$plugin_info['plugin_id']);
            }
        }

        return $check !== false;
    }

    public function removeTranslations($plugin_name)
    {
        $plugin_info = $this->getPluginFromDB($plugin_name, 'name');
        $idPlugin = $plugin_info['plugin_id'];
        $plugin_name = strtoupper($plugin_name);
        $queryKey = " DELETE FROM %adm_lang_text WHERE plugin_id = $idPlugin ";

        return sql_query($queryKey) ? true : false;
    }

    /**
     * Insert specified plugin in forma.
     *
     * @param $plugin_name
     * @param int $priority
     * @param bool $update
     * @param int $core
     *
     * @return bool|mixed
     */
    public function installPlugin($plugin_name, $priority = 0, $update = false, $core = 0)
    {
        $plugin_info = self::readPluginManifest($plugin_name);
        if (!$plugin_info || $this->requiredDependencyErrors($plugin_info)) {
            $this->addDependencyErrors((array)$plugin_info);
            return false;
        }
        $currentDate = sql_get_current_date();
        if (array_key_exists('core', $plugin_info) && $plugin_info['core'] == 'true') {
            $core = 1;
        }
        // installed_by exists once migration Version20261005000001 has run
        $withInstaller = sql_column_exists('core_plugin', 'installed_by');
        $installedBy = self::installerIdst();
        //FORMA_PLUGIN: QUI AGGIUNGERE IL CONTROLLO DELLA VERSIONE
        $query = "INSERT INTO " . $this->table . "
                ( name, title, category, version, author, link, priority, description, regroup, active, core, created_at, updated_at" . ($withInstaller ? ', installed_by' : '') . ")
				values('" . sanitizeData($plugin_name) . "', '" . sanitizeData($plugin_info['title']) . "', '" . sanitizeData($plugin_info['category']) . "',
					'" . sanitizeData($plugin_info['version']) . "', '" . sanitizeData($plugin_info['author']) . "', '" . sanitizeData($plugin_info['link']) . "', $priority,
					'" . (is_array($plugin_info['description']) ? 'Description' : sanitizeData($plugin_info['description'])) . "'," . time() . " ,0," . (int)$core . ",". $currentDate .", ". $currentDate . ($withInstaller ? ', ' . ($installedBy ?? 'NULL') : '') . ")";
        if ($plugin_info) {
            $result = sql_query($query);
            if ($result) {
                if (!$update) {
                    if (
                        $this->callPluginMethod($plugin_name, 'install') &&
                        $this->installTranslations($plugin_name)
                    ) {
                        return true;
                    } else {
                        return false;
                    }
                }

                return $plugin_info;
            } else {
                return false;
            }
        } else {
            return false;
        }
    }

    /**
     * idst of the authenticated user registering a plugin, for core_plugin.installed_by.
     * Taken only from the server-side session user; null when there is none (CLI,
     * deployment scripts, anonymous). Only written on INSERT, never on later updates.
     */
    private static function installerIdst(): ?int
    {
        try {
            $user = \FormaLms\lib\FormaUser::getCurrentUser();
            $idst = $user && !$user->isAnonymous() ? (int)$user->getIdSt() : 0;
        } catch (\Throwable $e) {
            $idst = 0;
        }

        return $idst > 0 ? $idst : null;
    }

    /**
     * Set specified priority for specified plugin.
     *
     * @param $plugin_name
     * @param int $priority
     *
     * @return bool
     */
    public function setPriority($plugin_name, $priority = 0)
    {
        $updateQuery = sql_query('
        UPDATE ' . $this->table . '
        SET priority=' . (int)$priority . "
        WHERE name = '" . $plugin_name . "'");
        if ($updateQuery) {
            return true;
        } else {
            return false;
        }
    }

    /**
     * Uninstall specified plugin.
     *
     * @param $plugin_id
     * @param bool $update
     *
     * @return bool
     */
    public function uninstallPlugin($plugin_id, $update = false)
    {
        if (!$update && ($dependants = $this->getActiveDependants($plugin_id))) {
            \FormaLms\lib\Forma::addError('Cannot uninstall ' . $plugin_id . '. Active plugins depend on it: ' . implode(', ', $dependants) . '.');
            return false;
        }
        $reSetting = true;
        if (!$update) {
            if (
                $this->setupPlugin($plugin_id, false) &&
                $this->callPluginMethod($plugin_id, 'uninstall') &&
                $this->removeSettings($plugin_id) &&
                $this->removeRequests($plugin_id) &&
                $this->removeTranslations($plugin_id) &&
                $this->removeMenu($plugin_id)
            ) {
                $reSetting = true;
            } else {
                $reSetting = false;
            }
        }

        sql_query('
			DELETE FROM ' . $this->table . "
			WHERE name='" . $plugin_id . "'");

        return $reSetting;
    }

    /**
     * Activate or deactivate specified plugin.
     *
     * @param $plugin_id
     * @param $active
     *
     * @return mixed
     */
    public function setupPlugin($plugin_id, $active)
    {
        if ((int)$active === 1) {
            $manifest = (array)self::readPluginManifest($plugin_id);
            if ($this->requiredDependencyErrors($manifest)) {
                $this->addDependencyErrors($manifest);
                return false;
            }
        } elseif ($dependants = $this->getActiveDependants($plugin_id)) {
            \FormaLms\lib\Forma::addError('Cannot deactivate ' . $plugin_id . '. Active plugins depend on it: ' . implode(', ', $dependants) . '.');
            return false;
        }
        $reSetting = true;
        if ($active == 1) {
            $reSetting = $this->callPluginMethod($plugin_id, 'activate');
        } else {
            $reSetting = $this->callPluginMethod($plugin_id, 'deactivate');
        }

        sql_query('
			UPDATE ' . $this->table . '
			SET active=' . (int)$active . "
			WHERE name = '" . $plugin_id . "'");

        return $reSetting;
    }

    /**
     * Download plugin's last version online.
     *
     * @param $name
     *
     * @return bool
     */
    public function downloadPlugin($name)
    {
        $info = self::readPluginManifest($name);
        if (!isset($info['update'])) {
            return false;
        }
        $link = $info['update'] . '?action=download&plugin=' . $name;
        $f = file_put_contents(_plugins_ . '/' . 'temp_update.zip', fopen($link, 'r'), LOCK_EX);
        if (false === $f) {
            return false;
        }

        return $this->unpackPlugin('temp_update.zip', $name);
    }

    /**
     * Unpack package zip and optionally rename given plugin folder adding ".old".
     *
     * @param $package_name
     * @param $rename
     *
     * @return bool
     */
    public function unpackPlugin($package_name, $rename = false)
    {
        $zip = new ZipArchive();
        $res = $zip->open(_plugins_ . '/' . $package_name);
        if ($res === true) {
            if ($rename) {
                $rename_file = _plugins_ . '/' . $rename;
                $rename_file_time = $rename_file;
                if (file_exists($rename_file_time)) {
                    $rename_file_time .= '.' . time();
                }
                rename($rename_file, $rename_file_time);
            }
            $zip->extractTo(_plugins_);
            $zip->close();
            unlink(_plugins_ . '/' . $package_name);

            return true;
        } else {
            return false;
        }
    }

    /**
     * Upload a plugin to forma.
     *
     * @param $file_uploaded ($_FILES['plugin_file_upload'])
     *
     * @return bool
     */
    public function uploadPlugin($file_uploaded)
    {
        require_once _base_ . '/lib/lib.upload.php';
        if ($file_uploaded['name'] == '') {
            return false;
        } else {
            $path = '/';
            $savefile = $file_uploaded['name'];
            if (!file_exists(_plugins_ . '/' . $savefile)) {
                sl_open_fileoperations();
                if (!sl_upload($file_uploaded['tmp_name'], $path . $savefile, 'zip', _plugins_)) {
                    sl_close_fileoperations();

                    return false;
                }
                $name = pathinfo($file_uploaded['name'], PATHINFO_FILENAME);

                return $this->unpackPlugin($savefile, $name);
                sl_close_fileoperations();
            } else {
                return false;
            }
        }
    }

    public static function removeDirectory($path)
    {
        $files = scandir($path . '/');
        foreach ($files as $file) {
            if ($file != '.' && $file != '..') {
                if (!(is_dir($path . '/' . $file) ? self::removeDirectory($path . '/' . $file) : unlink($path . '/' . $file))) {
                    return false;
                }
            }
        }

        return rmdir($path);
    }

    /**
     * Delete all plugins files.
     *
     * @param $name
     *
     * @return bool
     */
    public function delete_files($name)
    {
        $path = _plugins_ . '/' . $name;
        if (file_exists($path)) {
            return self::removeDirectory($path);
        } else {
            return false;
        }
    }

    /**
     * Update specified plugin locally.
     *
     * @param $plugin_id
     * @param bool $online
     *
     * @return bool
     */
    public function updatePlugin($plugin_id, $online = false)
    {
        if ($online) {
            if (!$this->downloadPlugin($plugin_id)) {
                return false;
            }
        }
        if ($this->callPluginMethod($plugin_id, 'update') !== false) {
            $plugin_db = $this->getPluginFromDB($plugin_id, 'name');
            $plugin_info = self::readPluginManifest($plugin_id);
            $query = 'UPDATE ' . $this->table . "
                    SET
                        title = '" . sanitizeData($plugin_info['title']) . "',
                        category = '" . sanitizeData($plugin_info['category']) . "',
                        version = '" . sanitizeData($plugin_info['version']) . "',
                        author = '" . sanitizeData($plugin_info['author']) . "',
                        link = '" . sanitizeData($plugin_info['link']) . "',
                        description = '" . sanitizeData($plugin_info['description']) . "',
                        updated_at = now()
                    WHERE
                        plugin_id = " . $plugin_db['plugin_id'];
            $result = sql_query($query);
            if ($result) {
                $this->installTranslations($plugin_id);

                return true;
            }
        }

        return false;
    }

    public static function getPluginCore()
    {
        $plugins = array_diff(scandir(_plugins_), ['..', '.']);
        $plugin_list = [];
        foreach ($plugins as $plugin) {
            if (self::readPluginManifest($plugin, 'core') == 'true') {
                $plugin_list[] = $plugin;
            }
        }

        return $plugin_list;
    }
}
