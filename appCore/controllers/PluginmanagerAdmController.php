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

class PluginmanagerAdmController extends AdmController
{
    public Services_JSON $json;
    public PluginmanagerAdm $model;

    public function init()
    {
        $this->requireGodAdmin();
        $this->model = new PluginmanagerAdm();
        $this->json = new Services_JSON();
    }

    public function showTask()
    {
        $plugins = $this->model->getPlugins();
        $feedback = '';
        switch ($res = Tangerine365\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'ok': $feedback = Lang::t('_OPERATION_SUCCESSFUL', 'standard'); break;
            case 'err': $feedback = Lang::t('_OPERATION_FAILURE', 'standard') . PHP_EOL . \Tangerine365\lib\Tangerine365::getFormattedErrors(true); break;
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
        $plugin = Tangerine365\lib\Get::req('plugin');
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
        $plugin = Tangerine365\lib\Get::req('plugin');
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
        $plugin = Tangerine365\lib\Get::req('plugin');
        $online = Tangerine365\lib\Get::req('online', DOTY_BOOL, false);
        $pluginName = $this->auditPluginName($plugin);
        if ($online) {
            // online update downloads and extracts a package into plugins/: code reaches the server only by deployment
            $this->rejectPackageOperation('Blocked Plugin Online Update', 'plugin.online_update_blocked', $pluginName);
        }
        $previous = $this->model->getPluginFromDB($plugin, 'name');
        $res = $this->model->updatePlugin($plugin, $online);
        $this->auditPlugin('Plugin Update', 'Plugin updated', 'plugin.updated', $pluginName, $res, ['Source' => $online ? 'Online' : 'Local package', 'Previous Version' => (string)($previous['version'] ?? '')]);
        if ($res) {
            Util::jump_to('index.php?r=adm/pluginmanager/show&active_tab=' . $plugin . '&result=ok');
        } else {
            Util::jump_to('index.php?r=adm/pluginmanager/show&active_tab=' . $plugin . '&result=err');
        }
    }

    public function activate()
    {
        $plugin = Tangerine365\lib\Get::req('plugin');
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
        $plugin = Tangerine365\lib\Get::req('plugin');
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
        $plugin = Tangerine365\lib\Get::req('plugin');
        $priority = Tangerine365\lib\Get::req('priority', DOTY_INT, 0);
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
        $plugin = Tangerine365\lib\Get::req('plugin');

        // a plugin that has a settings screen of its own says where it is; the Settings button then opens that screen instead of the plain form of the LMS
        // (the plain form stays reachable with &plain=1). Only an address inside the LMS is followed.
        if (Tangerine365\lib\Get::req('plain', DOTY_INT, 0) !== 1) {
            $own = Events::trigger('adm.pluginmanager.settings_page', ['plugin' => (string) $plugin, 'url' => '']);
            $ownUrl = is_array($own) || $own instanceof ArrayAccess ? (string) ($own['url'] ?? '') : '';
            if ($ownUrl !== '' && strpos($ownUrl, 'index.php?r=') === 0) {
                Util::jump_to($ownUrl);
            }
        }

        $settingAdm = new SettingAdm();
        $pg_adm = new PluginmanagerAdm();
        $plugin_info = $pg_adm->getPluginFromDB($plugin, 'name');

        // Provenance: NULL installed_by covers both pre-existing rows and installs without
        // an authenticated user, so it is shown as "Not recorded" rather than "System".
        $installedBy = 'Not recorded';
        if (!empty($plugin_info['installed_by'])) {
            $installer = \Tangerine365\lib\Tangerine365::getAclManager()->getUser((int)$plugin_info['installed_by'], false);
            if ($installer) {
                $name = trim($installer[ACL_INFO_FIRSTNAME] . ' ' . $installer[ACL_INFO_LASTNAME]);
                $username = \Tangerine365\lib\Tangerine365::getAclManager()->relativeId($installer[ACL_INFO_USERID]);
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

    /**
     * Web upload of plugin packages is disabled: plugin code reaches the server only through deployment.
     * The uploaded file is never read; PHP discards the temporary upload when the request ends.
     */
    public function upload()
    {
        $this->rejectPackageOperation('Blocked Plugin Upload Attempt', 'plugin.upload_blocked', basename((string)($_FILES['plugin_file_upload']['name'] ?? '')));
    }

    /**
     * Deleting plugin files from the web is disabled: plugin code is removed only through deployment.
     */
    public function purge()
    {
        $this->rejectPackageOperation('Blocked Plugin Delete Attempt', 'plugin.delete_blocked', $this->auditPluginName(Tangerine365\lib\Get::req('plugin')));
    }

    /**
     * Rejects an operation that would add or remove plugin code on the server: audits it as denied and answers 403.
     */
    private function rejectPackageOperation($action, $eventType, $pluginName)
    {
        \Tangerine365\lib\Audit\AuditLog::record($action, [
            'summary' => 'Rejected: plugin code is managed through the deployment process',
            'event_type' => $eventType,
            'category' => 'plugin',
            'result' => \Tangerine365\lib\Audit\AuditLog::RESULT_DENIED,
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('plugin', null, $pluginName !== '' ? $pluginName : null, ['label' => 'Plugin']),
        ]);
        http_response_code(403);
        echo 'Plugin installation and removal are managed through the deployment process and are unavailable from the LMS interface.';
        exit;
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
        $version = (string)(PluginmanagerAdm::readPluginManifest($pluginName)['version'] ?? '');
        if ($version !== '' && !isset($context['Version'])) {
            $context = ['Version' => $version] + $context;
        }
        \Tangerine365\lib\Audit\AuditLog::record($action, [
            'summary' => $ok ? $summary : $summary . ' (operation failed)',
            'event_type' => $eventType,
            'category' => 'plugin',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('plugin', null, $pluginName, ['label' => 'Plugin']),
            'context' => $context,
            'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
        ]);
    }
}
