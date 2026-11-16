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

date_default_timezone_set('Africa/Lagos');

header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');

define("IN_TANGERINE365", true);
define("_deeppath_", "");
require __DIR__ . "/base.php";

// start buffer
ob_start();

// initialize
require _lib_ . "/lib.bootstrap.php";

// force_standard mode
if (isset($_REQUEST["notuse_plugin"])) {
    $GLOBALS["notuse_plugin"] = true;
}
if (isset($_REQUEST["notuse_customscript"])) {
    $GLOBALS["notuse_customscript"] = true;
}
if (isset($_REQUEST["notuse_template"])) {
    $GLOBALS["notuse_template"] = true;
}

Boot::init(CHECK_SYSTEM_STATUS);

// connect to the database
$db = \Tangerine365\db\DbConn::getInstance();


// Log every 4xx/5xx response with who asked, so production errors (e.g. a 404 for one user) can be traced
register_shutdown_function(function () {
    $status = http_response_code();
    if (!$status || $status < 400) {
        return;
    }
    try {
        require_once _base_ . '/lib/logging/ApplicationLogger.php';
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        ApplicationLogger::logError('HTTP ' . $status . ' response', [
            'stage' => 'response',
            'status' => $status,
            'method' => $_SERVER['REQUEST_METHOD'] ?? '',
            'uri' => $_SERVER['REQUEST_URI'] ?? '',
            'host' => $_SERVER['HTTP_HOST'] ?? '',
            'referer' => $_SERVER['HTTP_REFERER'] ?? '',
            'user' => $user->isLoggedIn() ? [
                'idst' => $user->getIdSt(),
                'userid' => $user->getUserId(),
                'email' => $user->getEmail(),
                'tenant_id' => $user->getTenantId(),
                'level' => $user->getUserLevelId(),
            ] : null,
            'session_tenant' => $session ? $session->get('tenant') : null,
        ]);
    } catch (\Throwable $_) {
    }
});

//handle subdomain
subdomainMiddleware();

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

// -----------------------------------------------------------------------------

// get maintenence setting
$maintenance = \Tangerine365\lib\Get::sett("maintenance");

if ($maintenance === "on") {
    // get maintenence password
    $maintenancePassword = \Tangerine365\lib\Get::sett("maintenance_pw");

    $password = Tangerine365\lib\Get::req("passwd", DOTY_STRING, "");

    if ($maintenancePassword !== $password) {
        // access maintenence denied - login will not appear
        $GLOBALS["block_for_maintenance"] = true;
    } else {
        $GLOBALS["block_for_maintenance"] = false;
    }
}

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
    }
}
// --- End 1Gov SSO Integration ---

// old SSO-URL backward compatibility
$sso =
    Tangerine365\lib\Get::req("login_user", DOTY_MIXED, false) &&
    Tangerine365\lib\Get::req("time", DOTY_MIXED, false) &&
    Tangerine365\lib\Get::req("token", DOTY_MIXED, false);

// get required action - default: homepage if not logged in, no action if logged in
$instance = strtolower(\EnvUtil::getEnv('APP_INSTANCE') ?: '');
$clientName = strtolower(\EnvUtil::getEnv('CLIENT_NAME') ?: '');

$excludedInstances = [
    'humanmanager',
    '1gov'
];

$defaultUrl = (isCloudInstance() && empty(TenantContext::getSubdomain())
    && !in_array($instance, $excludedInstances, true)) ? _landingpage_ : _homepage_;

$req = Tangerine365\lib\Get::req(
    "r",
    DOTY_MIXED,
    $sso
        ? _sso_
        : (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()
            ? $defaultUrl
            : false)
);

$req = preg_replace("/[^a-zA-Z0-9\-\_\/]+/", "", $req);
$explodedRequest = (array) explode("/", $req);

if (count($explodedRequest) < 3) {
    // If url segment is appCore and user is logged in -> admin
    if (
        isset($explodedRequest[0]) &&
        strtolower($explodedRequest[0]) === 'appcore' &&
        Tangerine365\lib\Tangerine365User::getCurrentUser()->isLoggedIn()
    ) {
        Util::jump_to(Tangerine365\lib\Get::rel_path("adm"));
        exit;
    }

    // normal lms user redirects
    if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isLoggedIn()) {
        //if from login and user is admin
        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAdmin()) {
            $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
            if ($session->has('auto_redirect_admin')) {
                $session->remove('auto_redirect_admin');
                Util::jump_to(Tangerine365\lib\Get::rel_path("adm"));
                exit;
            }
        }

        Util::jump_to(Tangerine365\lib\Get::rel_path("lms"));
        exit;
    }

    Util::jump_to(Tangerine365\lib\Get::rel_path("base"));
    exit;
}

[$platform, $mvcName, $task] = $explodedRequest;

$requestedRoute = sprintf("%s/%s", $platform, $mvcName);

$allowedControllers = [_system_base_, _homepage_base_, _homecatalog_base_];

$templatesToRender = [
    _system_base_ => "system",
    _homepage_base_ => "home",
    _homecatalog_base_ => "home_catalogue",
];

if ($req) {
    $eventData = Events::trigger("lms.index.loading", [
        "allowedControllers" => $allowedControllers,
        "templatesToRender" => $templatesToRender,
    ]);

    $allowedControllers = $eventData["allowedControllers"];
    $templatesToRender = $eventData["templatesToRender"];
    if (!in_array($requestedRoute, $allowedControllers, true)) {
        // reload
        Util::jump_to(Tangerine365\lib\Get::rel_path("base"));
    }

    // instance page writer
    onecolPageWriter::createInstance();

    // get mvc structure
    $mvcClass =
        ucfirst(strtolower($mvcName)) .
        ucfirst(strtolower($platform)) .
        "Controller";

    ob_clean();

    // execute requested task
    $controller = new $mvcClass($mvcName);
    $controller->request($task);
    // add content to page
    $GLOBALS["page"]->add(ob_get_contents(), "content");
    ob_clean();
}
else {
    // redirect to requested page (default: lms index)
    Util::jump_to(_folder_lms_ . DIRECTORY_SEPARATOR);
}

// -----------------------------------------------------------------------------

//// finalize TEST_COMPATIBILITA_PHP54
// Boot::finalize();

// remove all the echo and put them in the debug zone
$GLOBALS["page"]->add(ob_get_contents(), "debug");
ob_clean();

if (array_key_exists($requestedRoute, $templatesToRender)) {
    $render = $templatesToRender[$requestedRoute];
} else {
    $render = "home";
}

/*
 * Render the matching page from /templates/layout
 * Takes in the page to render and optional view-data as second argument
 */
if(empty($task) || $task == 'show'){
    $popups = getWebpagePopups();
    renderWebpagePopups($popups);
}
$layoutData =[];
if ($render === 'home') {
    $layoutData = Layout::getLoginLayoutData();
    $render = Layout::getHomeLayoutRender($clientName, $task);
}

Layout::render($render,$layoutData);

//// finalize TEST_COMPATIBILITA_PHP54
Boot::finalize();

// flush buffer
ob_end_flush();
