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

class PluginmanagerAdmController extends AdmController
{
    public Services_JSON $json;
    public PluginmanagerAdm $model;

    public function init()
    {
        $this->model = new PluginmanagerAdm();
        $this->json = new Services_JSON();
    }

    public function showTask()
    {
        $plugins = $this->model->getPlugins();
        $feedback = '';
        switch ($res = FormaLms\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'ok': $feedback = Lang::t('_OPERATION_SUCCESSFUL', 'standard'); break;
            case 'err': $feedback = Lang::t('_OPERATION_FAILURE', 'standard') . PHP_EOL . \FormaLms\lib\Forma::getFormattedErrors(true); break;
            default:
        }
        $this->render('show', [
                'plugins' => $plugins,
                'feedback' => $feedback,
                'res' => $res,
            ]
        );
    }

    // nuova
    public function getTableData()
    {
        $plugins = $this->model->getPlugins();

        echo $this->json->encode([
            'data' => array_values($plugins),
            'recordsTotal' => count($plugins),
            'recordsFiltered' => count($plugins),
        ]);
        exit;
    }

    public function install()
    {
        $plugin = FormaLms\lib\Get::req('plugin');
        $pluginName = $this->auditPluginName($plugin);
        $res = $this->model->installPlugin($plugin, 0);
        $this->auditPlugin('Plugin Installation', 'Plugin installed', 'plugin.installed', $pluginName, $res, []);
        if ($res) {
            Util::jump_to('index.php?r=adm/pluginmanager/show&active_tab=' . $plugin . '&result=ok');
        } else {
            Util::jump_to('index.php?r=adm/pluginmanager/show&active_tab=' . $plugin . '&result=err');
        }
    }

    public function uninstall()
    {
        $plugin = FormaLms\lib\Get::req('plugin');
        $pluginName = $this->auditPluginName($plugin);
        $res = $this->model->uninstallPlugin($plugin);
        $this->auditPlugin('Plugin Uninstallation', 'Plugin uninstalled', 'plugin.uninstalled', $pluginName, $res, []);
        if ($res) {
            Util::jump_to('index.php?r=adm/pluginmanager/show&active_tab=' . $plugin . '&result=ok');
        } else {
            Util::jump_to('index.php?r=adm/pluginmanager/show&active_tab=' . $plugin . '&result=err');
        }
    }

    public function update()
    {
        $plugin = FormaLms\lib\Get::req('plugin');
        $online = FormaLms\lib\Get::req('online', DOTY_BOOL, false);
        $pluginName = $this->auditPluginName($plugin);
        $res = $this->model->updatePlugin($plugin, $online);
        $this->auditPlugin('Plugin Update', 'Plugin updated', 'plugin.updated', $pluginName, $res, ['Source' => $online ? 'Online' : 'Local package']);
        if ($res) {
            Util::jump_to('index.php?r=adm/pluginmanager/show&active_tab=' . $plugin . '&result=ok');
        } else {
            Util::jump_to('index.php?r=adm/pluginmanager/show&active_tab=' . $plugin . '&result=err');
        }
    }

    public function activate()
    {
        $plugin = FormaLms\lib\Get::req('plugin');
        $pluginName = $this->auditPluginName($plugin);
        $res = $this->model->setupPlugin($plugin, 1);
        $this->auditPlugin('Plugin Activation', 'Plugin enabled', 'plugin.enabled', $pluginName, $res, []);
        if ($res) {
            Util::jump_to('index.php?r=adm/pluginmanager/show&active_tab=' . $plugin . '&result=ok');
        } else {
            Util::jump_to('index.php?r=adm/pluginmanager/show&active_tab=' . $plugin . '&result=err');
        }
    }

    public function deactivate()
    {
        $plugin = FormaLms\lib\Get::req('plugin');
        $pluginName = $this->auditPluginName($plugin);
        $res = $this->model->setupPlugin($plugin, 0);
        $this->auditPlugin('Plugin Deactivation', 'Plugin disabled', 'plugin.disabled', $pluginName, $res, []);
        if ($res) {
            Util::jump_to('index.php?r=adm/pluginmanager/show&active_tab=' . $plugin . '&result=ok');
        } else {
            Util::jump_to('index.php?r=adm/pluginmanager/show&active_tab=' . $plugin . '&result=err');
        }
    }

    public function set_priority()
    {
        $plugin = FormaLms\lib\Get::req('plugin');
        $priority = FormaLms\lib\Get::req('priority', DOTY_INT, 0);
        $pluginName = $this->auditPluginName($plugin);
        $res = $this->model->setPriority($plugin, $priority);
        $this->auditPlugin('Plugin Priority Change', 'Plugin load priority changed', 'plugin.priority_changed', $pluginName, $res, ['Priority' => $priority]);
        if ($res) {
            Util::jump_to('index.php?r=adm/pluginmanager/show&active_tab=' . $plugin . '&result=ok');
        } else {
            Util::jump_to('index.php?r=adm/pluginmanager/show&active_tab=' . $plugin . '&result=err');
        }
    }

    public function showSettings()
    {
        $plugin = FormaLms\lib\Get::req('plugin');
        $settingAdm = new SettingAdm();
        $pg_adm = new PluginmanagerAdm();
        $plugin_info = $pg_adm->getPluginFromDB($plugin, 'name');

        // Provenance: NULL installed_by covers both pre-existing rows and installs without
        // an authenticated user, so it is shown as "Not recorded" rather than "System".
        $installedBy = 'Not recorded';
        if (!empty($plugin_info['installed_by'])) {
            $installer = \FormaLms\lib\Forma::getAclManager()->getUser((int)$plugin_info['installed_by'], false);
            if ($installer) {
                $name = trim($installer[ACL_INFO_FIRSTNAME] . ' ' . $installer[ACL_INFO_LASTNAME]);
                $username = \FormaLms\lib\Forma::getAclManager()->relativeId($installer[ACL_INFO_USERID]);
                $installedBy = $name !== '' ? $name . ' (' . $username . ')' : $username;
            } else {
                $installedBy = 'Deleted user #' . (int)$plugin_info['installed_by'];
            }
        }

        $this->render('show_settings', [
                'setting_adm' => $settingAdm,
                'plugin' => $plugin,
                'regroup' => $plugin_info['regroup'],
                'provenance' => $plugin_info ? [
                    'Installed by' => $installedBy,
                    'Installed' => !empty($plugin_info['created_at']) ? Format::date($plugin_info['created_at'], 'datetime') : 'Not recorded',
                    'Version' => $plugin_info['version'] ?? '',
                ] : [],
            ]
        );
    }

    public function upload()
    {
        $pg_adm = new PluginmanagerAdm();
        $res = $pg_adm->uploadPlugin($_FILES['plugin_file_upload']);
        $this->auditPlugin('Plugin Upload', 'Plugin package uploaded', 'plugin.uploaded', basename((string)($_FILES['plugin_file_upload']['name'] ?? '')), $res);
        if ($res) {
            Util::jump_to('index.php?r=adm/pluginmanager/show&result=ok');
        } else {
            Util::jump_to('index.php?r=adm/pluginmanager/show&result=err');
        }
    }

    public function purge()
    {
        $plugin = FormaLms\lib\Get::req('plugin');
        $pg_adm = new PluginmanagerAdm();
        $res = $pg_adm->delete_files($plugin);
        $this->auditPlugin('Plugin Files Purge', 'Plugin files deleted from server', 'plugin.purged', $this->auditPluginName($plugin), $res);
        if ($res) {
            Util::jump_to('index.php?r=adm/pluginmanager/show&active_tab=' . $plugin . '&result=ok');
        } else {
            Util::jump_to('index.php?r=adm/pluginmanager/show&active_tab=' . $plugin . '&result=err');
        }
    }

    /**
     * Plugin name for audit events, resolved before the operation changes the registry.
     */
    private function auditPluginName($plugin)
    {
        if (is_numeric($plugin)) {
            $info = $this->model->getPluginFromDB($plugin, 'plugin_id');
            if (!empty($info['name'])) {
                return $info['name'];
            }
        }

        return (string)$plugin;
    }

    private function auditPlugin($action, $summary, $eventType, $pluginName, $ok, array $context = [])
    {
        \FormaLms\lib\Audit\AuditLog::record($action, [
            'summary' => $ok ? $summary : $summary . ' (operation failed)',
            'event_type' => $eventType,
            'category' => 'plugin',
            'resource' => \FormaLms\lib\Audit\AuditLog::resource('plugin', null, $pluginName, ['label' => 'Plugin']),
            'context' => $context,
            'result' => $ok ? \FormaLms\lib\Audit\AuditLog::RESULT_SUCCESS : \FormaLms\lib\Audit\AuditLog::RESULT_FAILED,
        ]);
    }
}
