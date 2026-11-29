<?php

use Tangerine365\lib\Interfaces\Accessible;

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
 * Class DashboardsettingsAdm.
 */
class DashboardsettingsAdm extends Model implements Accessible
{
    protected $db;

    protected $enabledBlocks = [];

    protected $installedBlocks;

    protected $layouts = [];

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        $this->loadLayouts();
        $this->loadInstalledBlocks();
        $this->loadEnabledBlocks();
        parent::__construct();
    }

    public function loadLayouts()
    {
        $query = getQuery("DashboardsettingsAdm", "loadLayouts");

        $result = sql_query($query) ?: [];

        foreach ($result as $layout) {

            /** @var DashboardLayoutLms $layoutObj */
            $layoutObj = new DashboardLayoutLms();
            $layoutObj->setId($layout['id']);
            $layoutObj->setName($layout['name']);
            $layoutObj->setCaption($layout['caption']);
            $layoutObj->setStatus($layout['status']);
            $layoutObj->setDefault($layout['default']);
            $permissionList=[];
            if (!empty($layout['idst_list'])) {
                $permissionList = unserialize($layout['idst_list'], ['allowed_classes' => ['array']]);
            }
            if (is_array($permissionList)) {
                $layoutObj->setPermissionList($permissionList);
            }

            $this->layouts[] = $layoutObj;
        }

        if (count($this->layouts) === 0) {
            $layout = [
                'name' => 'Default Layout',
                'caption' => 'Default Layout Caption',
                'status' => 'publish',
                'default' => true,
            ];

            $this->saveLayout($layout);

            $layoutObj = new DashboardLayoutLms();
            $layoutObj->setId('');
            $layoutObj->setName($layout['name']);
            $layoutObj->setCaption($layout['caption']);
            $layoutObj->setStatus($layout['status']);
            $layoutObj->setDefault($layout['default']);

            $this->layouts[] = $layoutObj;
        }
    }

    public function getLayout($id)
    {

        return array_filter(
            $this->layouts,
            function ($e) use (&$id) {
                return $e->getId() == $id;
            }
        );
    }

    public function loadEnabledBlocks()
    {
        $query_blocks = 'SELECT id, block_class, block_config, position, dashboard_id FROM dashboard_block_config ORDER BY position ASC';

        $result = sql_query($query_blocks);

        foreach ($result as $block) {
            if ($file = self::blockFile($block['block_class'])) {
                require_once $file;
                /** @var DashboardBlockLms $blockObj */
                $blockObj = new $block['block_class']($block['block_config']);
                $blockObj->setOrder($block['position']);

                $this->enabledBlocks[$block['dashboard_id']][] = $blockObj;
            }
        }
    }

    /**
     * The file defining a dashboard block class: appLms/models (core blocks, as before), else
     * Features/appLms/models of an active plugin, so a plugin can ship its own block.
     */
    public static function blockFile($class): ?string
    {
        if (!is_string($class) || !preg_match('/^DashboardBlock[A-Za-z0-9]+Lms$/', $class)) {
            return null;
        }
        $core = \Tangerine365\lib\Tangerine365::inc(_lms_ . '/models/' . $class . '.php');
        if (file_exists($core)) {
            return $core;
        }
        foreach (glob(_plugins_ . '/*/Features/appLms/models/' . $class . '.php') ?: [] as $file) {
            if (PluginManager::is_plugin_active(basename(dirname($file, 4)))) {
                return $file;
            }
        }

        return null;
    }

    public function loadInstalledBlocks()
    {
        $query_blocks = 'SELECT id, block_class FROM dashboard_blocks';

        $result = sql_query($query_blocks);

        $classes = [];
        foreach ($result as $block) {
            $classes[] = $block['block_class'];
        }
        // blocks shipped by active plugins (Features/appLms/models/DashboardBlock*Lms.php) need no row:
        // plugins do not write core tables, and a deactivated plugin's block simply drops out
        foreach (glob(_plugins_ . '/*/Features/appLms/models/DashboardBlock*Lms.php') ?: [] as $file) {
            $classes[] = basename($file, '.php');
        }

        foreach (array_unique($classes) as $class) {
            if ($file = self::blockFile($class)) {
                require_once $file;
                /** @var DashboardBlockLms $blockObj */
                $blockObj = new $class('');

                $this->installedBlocks[] = $blockObj;
            }
        }
    }

    /**
     * @return mixed
     */
    public function getEnabledBlocks()
    {
        return $this->enabledBlocks;
    }

    /**
     * @return mixed
     */
    public function getInstalledBlocks()
    {
        return $this->installedBlocks;
    }

    public function getEnabledBlocksCommonViewData($dashboardId = false)
    {
        $data = [];
        if (false !== $dashboardId && array_key_exists($dashboardId, $this->enabledBlocks)) {
            /** @var DashboardBlockLms $enabledBlocks */
            foreach ($this->enabledBlocks[$dashboardId] as $enabledBlocks) {
                $data[] = $enabledBlocks->getSettingsCommonViewData();
            }
        }

        return $data;
    }

    public function getInstalledBlocksCommonViewData()
    {
        $data = [];
        /** @var DashboardBlockLms $installedBlock */
        foreach ($this->installedBlocks as $installedBlock) {
            $data[] = $installedBlock->getSettingsCommonViewData();
        }

        return $data;
    }

    public function resetOldSettings($dashboard)
    {
        $query_blocks = sprintf('DELETE FROM dashboard_block_config WHERE dashboard_id = %s;', $dashboard);

        sql_query($query_blocks);
    }

    public function saveLayout($layout)
    {

        $name = $layout['name'];
        $caption = $layout['caption'] ?: ' ';
        $status = $layout['status'];
        $default = ($layout['default'] === true || $layout['default'] === 1);

        $query = 'SELECT COUNT(*) AS count FROM dashboard_layouts';
        $res = sql_query($query);
        $res = sql_fetch_array($res);
        if ($res['count'] && $default === false) {
            $default = $res['count'] ? 0 : 1;
        }

        $params = [
            'name' => $name,
            'caption' => $caption,
            'status' => $status,
            'default' => $default
        ];
        $sql = getQuery("DashboardsettingsAdm", "saveLayout", $params);

        return sql_query($sql);
    }

    public function editInlineLayout($data)
    {
        $query = 'UPDATE dashboard_layouts SET ' . $data['col'] . " = '" . sanitizeData($data['new_value']) . "' WHERE id = " . $data['id'];

        return sql_query($query);
    }

    public function delLayout($id_layout)
    {
        // delete permission
        $query = "DELETE FROM dashboard_permission WHERE id_dashboard = $id_layout";
        sql_query($query);

        $query = "DELETE FROM dashboard_layouts WHERE id = $id_layout";

        return sql_query($query);
    }

    public function defaultLayout($id_layout)
    {
        $query = getQuery("DashboardsettingsAdm", "defaultLayout");
        sql_query($query);

        $params = ['id_layout' => $id_layout];
        $query = getQuery("DashboardsettingsAdm", "defaultLayout2", $params);

        return sql_query($query);
    }

    public function saveBlockSetting($block, $setting, $dashboard)
    {

        $config = [
            'type' => $setting['type'],
            'enabled' => $setting['enabled'],
            'enabledActions' => $setting['enabledActions'],
            'data' => $setting['data'],
        ];
        $insertQuery = sprintf("INSERT INTO dashboard_block_config ( block_class, block_config, position, dashboard_id, created_at) VALUES ( '%s' , '%s', '%s', '%s', CURRENT_TIMESTAMP)", $block, json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_APOS), $setting['position'], $dashboard);


        sql_query($insertQuery);
    }

    /**
     * @return mixed
     */
    public function getLayouts()
    {
        return $this->layouts;
    }

    // check permission dashboard
    public function setObjIdstList($dashboardId, $idst_list)
    {
        $idst_list = serialize($idst_list);

        $query = 'SELECT id_dashboard FROM dashboard_permission WHERE id_dashboard = ' . $dashboardId;

        $exists = sql_num_rows(sql_query($query));

        if (!$exists) {
            $query = 'INSERT INTO dashboard_permission ( id_dashboard, idst_list) VALUES ( ' . $dashboardId . ", '" . $idst_list . "' ) ";
        } else {
            $query = "UPDATE dashboard_permission  SET idst_list = '" . $idst_list . "'   WHERE id_dashboard = " . $dashboardId;
        }

        $result = sql_query($query);

        if ($result) {
            $layoutName = null;
            try {
                $layouts = $this->getLayout($dashboardId);
                $layout = array_shift($layouts);
                $layoutName = $layout ? $layout->getName() : null;
            } catch (\Throwable $e) {
                $layoutName = null;
            }
            $selectedList = @unserialize($idst_list);
            \Tangerine365\lib\Audit\AuditLog::record('Dashboard Permission Update', [
                'summary' => 'Dashboard view permissions updated',
                'event_type' => 'dashboard.updated',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('dashboard', $dashboardId, $layoutName, ['label' => 'Dashboard']),
                'context' => ['Users/Groups/Nodes Selected' => is_array($selectedList) ? count($selectedList) : 0],
            ]);
        }

        return $result;
    }

    // get user list permission of dashboard
    public function getObjIdstList($dashboardId)
    {
        $query = 'SELECT idst_list FROM dashboard_permission WHERE id_dashboard= ' . $dashboardId;

        $re_query = sql_query($query);
        if (!$re_query) {
            return false;
        }

        list($idst_list) = sql_fetch_row($re_query);

        if ($idst_list && is_string($idst_list)) {
            return unserialize($idst_list, ['allowed_classes' => false]);
        }

        return [];
    }

    public function getDefaultLayout()
    {
        foreach ($this->layouts as $layout) {
            if ($layout->isDefault()) {
                return $layout->getId();
            }
        }
        return 0;
    }

    public function getAccessList($resourceId): array
    {

        return $this->getObjIdstList($resourceId);
    }

    public function setAccessList($resourceId, array $selection): bool
    {

        return (bool)$this->setObjIdstList((int)$resourceId, $selection);

    }

}
