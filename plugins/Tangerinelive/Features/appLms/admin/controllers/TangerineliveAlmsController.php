<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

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
        parent::init();
        $this->model = new TangerineliveAlms();
        $this->requestObj = $this->request->request->all();
        $this->queryString = $this->request->query->all();

        $this->cssPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Tangerinelive/Features/appLms/admin/views/tangerinelive/settings.css?v=' . time();
        $this->jsPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Tangerinelive/Features/appLms/admin/views/tangerinelive/settings.js?v=' . time();
    }

    public function viewPath()
    {
        return _plugins_ . '/Tangerinelive/Features/appLms/admin/views';
    }

    /**
     * Provider configuration needs /lms/admin/tangerinelive/mod.
     */
    private function requireModPerm(): void
    {
        if (!checkPerm('mod', true, self::mod_name, 'lms')) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
    }

    public function show()
    {
        return $this->settings();
    }

    public function settings()
    {
        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        $res = Tangerine365\lib\Get::req('result', DOTY_ALPHANUM, '');
        if ($res === 'ok') {
            UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
        } elseif ($res === 'err') {
            $errMessage = Tangerine365\lib\Get::req('msg', DOTY_STRING, '');
            UIFeedback::error($errMessage !== '' ? $errMessage : Lang::t('_OPERATION_FAILURE', 'standard'));
        }

        $params = [
            'overview' => $this->model->getOverviewData(),
            'canModify' => checkPerm('mod', true, self::mod_name, 'lms'),
        ];

        return $this->render('settings', $params);
    }

    public function savegeneral()
    {
        header('Content-Type: application/json');
        $this->requireModPermJson();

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
        $this->requireModPerm();

        $provider = strtolower(trim((string)Tangerine365\lib\Get::req('provider', DOTY_ALPHANUM, '')));
        if (!TangerineliveAlms::isKnownProvider($provider)) {
            Util::jump_to('index.php?r=alms/tangerinelive/show');
            return;
        }

        Util::get_css($this->cssPath, true, true);
        Util::get_js($this->jsPath, true, true);

        $res = Tangerine365\lib\Get::req('result', DOTY_ALPHANUM, '');
        if ($res === 'ok') {
            UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
        } elseif ($res === 'err') {
            $errMessage = Tangerine365\lib\Get::req('msg', DOTY_STRING, '');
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

    public function saveproviderconfig()
    {
        $this->requireModPerm();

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

    public function testconnection()
    {
        header('Content-Type: application/json');

        $this->requireModPermJson();

        $provider = strtolower(trim((string)Tangerine365\lib\Get::req('provider', DOTY_ALPHANUM, '')));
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

        $result = $this->model->testProviderConnection($provider, $configData, $secretData, true);

        echo json_encode($result);
        exit;
    }

    private function requireModPermJson(): void
    {
        if (!checkPerm('mod', true, self::mod_name, 'lms')) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Access denied.']);
            exit;
        }
    }
}
