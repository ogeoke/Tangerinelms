<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden');

/**
 * Tangerine Live's admin UI: a Provider Overview page (General Settings +
 * one summary card per provider, no credentials shown) that links to a
 * dedicated Configure page per provider (Jitsi/Zoom/Microsoft Teams).
 *
 * There is no longer a separate "Provider Configuration" page competing
 * with "Tangerine Live Settings" as a second configuration concept — every
 * provider's configuration lives at providerconfig&provider={key}, and the
 * tenant/default scope for Zoom/Teams is resolved silently server-side
 * (TangerineliveAlms::getProviderConfigTenantId()) exactly the same way for
 * an Enterprise admin, a cloud superadmin, and a cloud tenant admin — the
 * admin never needs to know or choose which scope applies.
 */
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

    private function requireAdmin(): void
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
    }

    /**
     * Landing action for the "Tangerine Live" nav item — always the
     * Provider Overview, for every deployment type and every admin level.
     */
    public function show()
    {
        return $this->settings();
    }

    public function settings()
    {
        $this->requireAdmin();

        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        $res = FormaLms\lib\Get::req('result', DOTY_ALPHANUM, '');
        if ($res === 'ok') {
            UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
        } elseif ($res === 'err') {
            $errMessage = FormaLms\lib\Get::req('msg', DOTY_STRING, '');
            UIFeedback::error($errMessage !== '' ? $errMessage : Lang::t('_OPERATION_FAILURE', 'standard'));
        }

        $params = [
            'overview' => $this->model->getOverviewData(),
        ];

        return $this->render('settings', $params);
    }

    /**
     * Saves ONLY the Default Provider + tenant-fallback toggle. Never
     * touches any provider's own configuration.
     *
     * AJAX-only (called on <select>/toggle change from settings.js, not
     * behind a Save button) — always responds with JSON, matching
     * testconnection()'s convention. Backend validation is unchanged:
     * saveGeneralSettings() still rejects a default provider that isn't
     * currently enabled + configured, and tenant/configuration scope is
     * still derived entirely server-side — nothing here accepts a tenant
     * id or a "this provider is valid" claim from the request.
     */
    public function savegeneral()
    {
        header('Content-Type: application/json');
        $this->requireAdminJson();

        $defaultProvider = isset($this->requestObj['default_provider']) ? (string)$this->requestObj['default_provider'] : '';
        $allowFallback = !empty($this->requestObj['allow_tenant_provider_fallback']);

        $result = $this->model->saveGeneralSettings($defaultProvider, $allowFallback);

        if (!empty($result['success'])) {
            Events::trigger('core.logger.activitylog', [
                'action' => 'User updated system settings',
                'details' => 'User updated Tangerinelive general settings (default provider)',
                'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3)
            ]);
            echo json_encode(['success' => true]);
        } else {
            $msg = isset($result['message']) ? (string)$result['message'] : 'Could not update the default provider. Please try again.';
            echo json_encode(['success' => false, 'message' => $msg]);
        }
        exit;
    }

    /**
     * Dedicated Configure page for a single provider (?provider=jitsimeet|zoom|msteams).
     */
    public function providerconfig()
    {
        $this->requireAdmin();

        $provider = strtolower(trim((string)FormaLms\lib\Get::req('provider', DOTY_ALPHANUM, '')));
        if (!TangerineliveAlms::isKnownProvider($provider)) {
            Util::jump_to('index.php?r=alms/tangerinelive/show');
            return;
        }

        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        $res = FormaLms\lib\Get::req('result', DOTY_ALPHANUM, '');
        if ($res === 'ok') {
            UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
        } elseif ($res === 'err') {
            $errMessage = FormaLms\lib\Get::req('msg', DOTY_STRING, '');
            UIFeedback::error($errMessage !== '' ? $errMessage : Lang::t('_OPERATION_FAILURE', 'standard'));
        }

        $providerData = $provider === 'jitsimeet'
            ? $this->model->getJitsiConfig()
            : $this->model->getTenantProviderConfig($provider);

        $params = [
            'provider' => $provider,
            'providerData' => $providerData,
        ];

        return $this->render('provider_config', $params);
    }

    /**
     * Saves ONE provider's configuration — never loops over other providers,
     * so saving Zoom cannot modify Teams/Jitsi and vice versa. Tenant scope
     * for Zoom/Teams is derived server-side (never from the request).
     */
    public function saveproviderconfig()
    {
        $this->requireAdmin();

        $provider = strtolower(trim((string)($this->requestObj['provider'] ?? '')));
        if (!TangerineliveAlms::isKnownProvider($provider)) {
            http_response_code(400);
            echo 'Unknown provider.';
            exit;
        }

        $enabled = isset($this->requestObj['enabled']);
        $configData = isset($this->requestObj['config']) && is_array($this->requestObj['config'])
            ? $this->requestObj['config']
            : [];
        $secretData = isset($this->requestObj['secret']) && is_array($this->requestObj['secret'])
            ? $this->requestObj['secret']
            : [];

        $configData = array_map(static function ($value) {
            return trim((string)$value);
        }, $configData);

        $result = $provider === 'jitsimeet'
            ? $this->model->saveJitsiConfig($configData, $secretData, $enabled)
            : $this->model->saveTenantProviderConfig($provider, $configData, $secretData, $enabled);

        Events::trigger('core.logger.activitylog', [
            'action' => 'User updated system settings',
            'details' => 'User updated Tangerinelive ' . $provider . ' configuration',
            'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
            'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3)
        ]);

        $redirect = 'index.php?r=alms/tangerinelive/providerconfig&provider=' . rawurlencode($provider);
        if (!empty($result['success'])) {
            Util::jump_to($redirect . '&result=ok');
        } else {
            $msg = isset($result['message']) ? (string)$result['message'] : '';
            Util::jump_to($redirect . '&result=err' . ($msg !== '' ? '&msg=' . rawurlencode($msg) : ''));
        }
    }

    /**
     * AJAX "Test Connection" (Phase 2 §12, extended to Jitsi in this
     * redesign). Tests the values currently in the admin form (not
     * necessarily saved), never returns a secret or raw token — only a
     * status keyword and a human-readable message.
     */
    public function testconnection()
    {
        header('Content-Type: application/json');

        $this->requireAdminJson();

        $provider = strtolower(trim((string)FormaLms\lib\Get::req('provider', DOTY_ALPHANUM, '')));
        if (!TangerineliveAlms::isKnownProvider($provider)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Unknown provider.']);
            exit;
        }

        $configData = isset($this->requestObj['config']) && is_array($this->requestObj['config'])
            ? $this->requestObj['config']
            : [];
        $secretData = isset($this->requestObj['secret']) && is_array($this->requestObj['secret'])
            ? $this->requestObj['secret']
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

    private function requireAdminJson(): void
    {
        if (!isAdmin()) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Access denied.']);
            exit;
        }
    }
}
