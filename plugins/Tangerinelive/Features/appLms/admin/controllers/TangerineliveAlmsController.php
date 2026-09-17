<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden');

class TangerineliveAlmsController extends AlmsController
{
    public const mod_name = 'tangerinelive';
    public $name = 'tangerinelive';

    protected $model;
    protected $queryString;
    protected $requestObj;
    protected $cssPath;
    protected $jsPath;

    public function init()
    {
        $this->model = new TangerineliveAlms();
        $this->requestObj = $this->request->request->all();
        $this->queryString = $this->request->query->all();

        $this->cssPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/Tangerinelive/Features/appLms/admin/views/tangerinelive/settings.css?v=' . time();
        $this->jsPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/Tangerinelive/Features/appLms/admin/views/tangerinelive/settings.js?v=' . time();
    }

    public function viewPath()
    {
        return _plugins_ . '/Tangerinelive/Features/appLms/admin/views';
    }

    public function show()
    {
        return $this->settings();
    }

    public function settings()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }

        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        $res = FormaLms\lib\Get::req('result', DOTY_ALPHANUM, '');
        if ($res === 'ok') {
            UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
        } elseif ($res === 'err') {
            UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard'));
        }

        $config = $this->model->getConfig();

        $params = [
            'configs' => $config,
            'model' => $this->model,
            'isCloudInstance' => isCloudInstance(),
        ];

        return $this->render('settings', $params);
    }

    public function savesettings()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }

        $row = sql_fetch_assoc(sql_query("SELECT regroup FROM core_setting WHERE pack = 'Tangerinelive' LIMIT 1"));
        if (!$row || empty($row['regroup'])) {
            Util::jump_to('index.php?r=alms/tangerinelive/settings&result=err');
            return;
        }

        $regroup = $row['regroup'];
        $model = new SettingAdm();
        $res = $model->saveElement($regroup);

        if ($res) {
            // Credential rotation (Phase 2.1 §6): this legacy form can also change
            // the Teams tenant/client id/secret (the default/enterprise fallback —
            // see ProviderConfigResolver). Invalidate any cached Graph token for
            // that identity so a just-rotated secret takes effect immediately
            // instead of a still-valid old token being reused until it expires.
            // Read straight from the submitted POST, not Get::sett(), to avoid any
            // ambiguity about whether the in-process settings cache already
            // reflects the value saveElement() just persisted.
            $submittedOptions = isset($this->requestObj['option']) && is_array($this->requestObj['option']) ? $this->requestObj['option'] : [];
            $newTenantId = trim((string)($submittedOptions['tangerinelive_msteams_tenant_id'] ?? ''));
            $newClientId = trim((string)($submittedOptions['tangerinelive_msteams_client_id'] ?? ''));
            if ($newTenantId !== '' && $newClientId !== '') {
                \Plugin\Tangerinelive\Features\Lib\GraphTokenCache::forget(
                    \Plugin\Tangerinelive\Features\Lib\MicrosoftGraphClient::buildCacheKey($newTenantId, $newClientId)
                );
            }

            Events::trigger('core.logger.activitylog', [
                'action' => 'User updated system settings',
                'details' => 'User updated Tangerinelive settings',
                'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3)
            ]);
            Util::jump_to('index.php?r=alms/tangerinelive/settings&result=ok');
        } else {
            Util::jump_to('index.php?r=alms/tangerinelive/settings&result=err');
        }
    }

    /**
     * Tenant-scoped provider configuration (Phase 2): on a cloud install this
     * manages the acting admin's own tenant's Zoom/Teams credentials,
     * isolated from every other tenant; on a non-cloud install it manages
     * the same default/enterprise row the legacy settings() page's Zoom
     * fields fall back to. There is no tenant selector anywhere on this page
     * — see TangerineliveAlms::getProviderConfigTenantId().
     */
    public function providerconfig()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }

        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        $res = FormaLms\lib\Get::req('result', DOTY_ALPHANUM, '');
        if ($res === 'ok') {
            UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
        } elseif ($res === 'err') {
            UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard'));
        }

        $params = [
            'zoomConfig' => $this->model->getTenantProviderConfig('zoom'),
            'teamsConfig' => $this->model->getTenantProviderConfig('msteams'),
            'isCloudInstance' => isCloudInstance(),
        ];

        return $this->render('provider_config', $params);
    }

    public function saveproviderconfig()
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }

        foreach (['zoom', 'msteams'] as $provider) {
            $enabled = isset($this->requestObj['provider_enabled'][$provider]);
            $configData = isset($this->requestObj['provider_config'][$provider]) && is_array($this->requestObj['provider_config'][$provider])
                ? $this->requestObj['provider_config'][$provider]
                : [];
            $secretData = isset($this->requestObj['provider_secret'][$provider]) && is_array($this->requestObj['provider_secret'][$provider])
                ? $this->requestObj['provider_secret'][$provider]
                : [];

            $configData = array_map(static function ($value) {
                return trim((string)$value);
            }, $configData);

            $this->model->saveTenantProviderConfig($provider, $configData, $secretData, $enabled);
        }

        Events::trigger('core.logger.activitylog', [
            'action' => 'User updated system settings',
            'details' => 'User updated Tangerinelive tenant-scoped provider configuration',
            'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
            'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3)
        ]);

        Util::jump_to('index.php?r=alms/tangerinelive/providerconfig&result=ok');
    }

    /**
     * AJAX "Test Connection" (Phase 2 §12). Tests the values currently in
     * the admin form (not necessarily saved), never returns a secret or raw
     * token — only a status keyword and a human-readable message.
     */
    public function testconnection()
    {
        header('Content-Type: application/json');

        if (!isAdmin()) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Access denied.']);
            exit;
        }

        $provider = strtolower(trim((string)FormaLms\lib\Get::req('provider', DOTY_ALPHANUM, '')));
        if (!in_array($provider, ['zoom', 'msteams'], true)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Unknown provider.']);
            exit;
        }

        $configData = isset($this->requestObj['provider_config'][$provider]) && is_array($this->requestObj['provider_config'][$provider])
            ? $this->requestObj['provider_config'][$provider]
            : [];
        $secretData = isset($this->requestObj['provider_secret'][$provider]) && is_array($this->requestObj['provider_secret'][$provider])
            ? $this->requestObj['provider_secret'][$provider]
            : [];

        $configData = array_map(static function ($value) {
            return trim((string)$value);
        }, $configData);

        // Test against the submitted values as if enabled, regardless of the
        // enabled toggle's current state — an admin should be able to verify
        // credentials before flipping a provider on.
        $result = $this->model->testProviderConnection($provider, $configData, $secretData, true);

        echo json_encode($result);
        exit;
    }
}
