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

if (
    empty($_SERVER['HTTPS']) &&
    isset($_SERVER['HTTP_X_FORWARDED_PROTO']) &&
    strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https'
) {
    $_SERVER['HTTPS'] = 'on';
}
ini_set('session.cookie_secure', '1');
ini_set('session.cookie_httponly', '1');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');

date_default_timezone_set('Africa/Lagos');
const CORE = true;
const IN_TANGERINE365 = true;
const _deeppath_ = '../';
require __DIR__ . '/../base.php';


// start buffer
ob_start();

// initialize
require _base_ . '/lib/lib.bootstrap.php';
Boot::init(CHECK_SYSTEM_STATUS);

if (!isCloudInstance()) {
    ini_set('session.cookie_samesite', 'Strict');
}

// connect to the database
$db = \Tangerine365\db\DbConn::getInstance();

// --- 1Gov SSO Integration ---
// Automatically authenticate users arriving from the 1Gov parent application.
// Requires: ONEGOV_BASE_URL, ONEGOV_API_URL, ONEGOV_VALIDATE_USER_URL, ONEGOV_LOGOUT_URL in .env, onegov_id column in core_user (migration).
if (file_exists(_base_ . '/lib/OneGov/OneGovAuthService.php')) {
    require_once _base_ . '/lib/OneGov/OneGovAuthService.php';

    if (\Tangerine365\lib\OneGov\OneGovAuthService::is1Gov()) {
        // a signed-in session must match the 1Gov sign-in the browser carries now, on its own tenant address
        \Tangerine365\lib\OneGov\OneGovAuthService::enforceSessionMatchesRequest();
        $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();

        if (!$currentUser->isLoggedIn()) {
            // Not logged in on a 1Gov instance — attempt SSO or redirect back
            if (\Tangerine365\lib\OneGov\OneGovAuthService::shouldAuthenticate()) {
                $oneGovAuth = \Tangerine365\lib\OneGov\OneGovAuthService::getInstance();

                if ($oneGovAuth->authenticate()) {
                    Util::jump_to('index.php?r=' . $oneGovAuth->getPostLoginRedirect());
                    exit;
                }

                \Tangerine365\lib\OneGov\OneGovAuthService::renderErrorAndRedirect(
                    $oneGovAuth->getLastAuthenticationError()
                );
            }

            // Requests originating from 1Gov must never fall back to local login
            if (is1GovSource()) {
                $redirectUrl = \Tangerine365\lib\OneGov\OneGovAuthService::getRedirectUrl();
                \Util::jump_to($redirectUrl, '', false, true);
                exit;
            }

            // Otherwise, continue to the normal Tangerine365 login page.
        }

        // a designated Super Administrator switches between their tenant and the platform (base site)
        if (isset($_GET['onegov_scope'])) {
            \Tangerine365\lib\OneGov\OneGovAuthService::switchScope((string) $_GET['onegov_scope'], (string) ($_GET['authentic_request'] ?? ''));
        }
    }
}
// --- End 1Gov SSO Integration ---

// Log incoming request (structured) - best-effort, do not break app on failure
try {
    require_once _base_ . '/lib/logging/ApplicationLogger.php';
    $userId = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserId() ?? null;
    ApplicationLogger::logRequest([
        'method' => $_SERVER['REQUEST_METHOD'] ?? 'GET',
        'uri' => $_SERVER['REQUEST_URI'] ?? '',
        'query' => $_GET ?? [],
        'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
        'user_id' => $userId,
        'content_type' => $_SERVER['CONTENT_TYPE'] ?? '',
        'content_length' => $_SERVER['CONTENT_LENGTH'] ?? 0,
    ]);
} catch (\Throwable $_) {
    // ignore logging failures
}

// some specific lib to load
require_once _base_ . '/lib/lib.platform.php';
require_once _adm_ . '/lib/lib.permission.php';
require_once _adm_ . '/lib/lib.istance.php';
require_once _adm_ . '/class.module/class.definition.php';

// -----------------------------------------------------------------------------

$session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

$module_cfg = false;
$GLOBALS['modname'] = Tangerine365\lib\Get::req('modname', DOTY_ALPHANUM, '');
$GLOBALS['op'] = Tangerine365\lib\Get::req('op', DOTY_ALPHANUM, '');
// create instance of StdPageWriter
StdPageWriter::createInstance();

require_once \Tangerine365\lib\Tangerine365::inc(_adm_ . '/lib/lib.preoperation.php');

if (empty($GLOBALS['modname']) && empty($GLOBALS['r'])) {
    $GLOBALS['req'] = (checkPerm('view', true, 'dashboard', 'framework') ? 'adm/dashboard/show' : '');
    $session->set('current_action_platform', 'framework');
    $session->save();
}

if ($GLOBALS['modname'] != '') {
    $module_cfg = createModule($GLOBALS['modname']);
}

// yui base lib loading
YuiLib::load();
YuiLib::activateConnectLoadingBox();

//general menu
require _adm_ . '/menu/menu_over.php';

$GLOBALS['page']->setWorkingZone('content');

//validate lic
$pg = new PluginManager('licmgr');
if ($pg::is_plugin_active("LicenseManager")) {
    $pg->run('validateLicenseKey', [true]);
}

// New MVC structure
$validatedRoute = getValidatedRoute($_GET['r'] ?? null);

if ($validatedRoute !== null) {
    $GLOBALS['req'] = $validatedRoute;
}

$user = \Tangerine365\lib\Tangerine365User::getCurrentUser();

if (!empty($GLOBALS['req'])) {
    $requesthandler = new RequestHandler($GLOBALS['req'], 'adm');
    $requesthandler->run();
} else {
    // load module body
    if (!empty($GLOBALS['modname'])) {
        if ($user->isLoggedIn() && !$user->isAnonymous() && !in_array($GLOBALS["modname"], ['check_inactivity', 'network_status'])) {
            setLastInteractionAt();
        }

        if (method_exists($module_cfg, 'loadBody')) {
            $module_cfg->loadBody();
        }
    }
}

Events::trigger('core.ai.widget');
Events::trigger('knowledge.repository.widget');

// -----------------------------------------------------------------------------

//// finalize TEST_COMPATIBILITA_PHP54
//Boot::finalize();

// remove all the echo and put them in the debug zone
$GLOBALS['page']->add(ob_get_contents(), 'debug');
ob_clean();

// layout
Layout::render('adm');

//// finalize TEST_COMPATIBILITA_PHP54
Boot::finalize();

// flush buffer
ob_end_flush();
