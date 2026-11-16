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
use Tangerine365\lib\Session\SessionManager;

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

const LMS = true;
const IN_TANGERINE365 = true;
const _deeppath_ = "../";
require __DIR__ . "/../base.php";
require_once _lms_ . "/lib/LMSTemplateController.php";

LMSTemplateController::init();

// initialize
require _base_ . "/lib/lib.bootstrap.php";
Boot::init(CHECK_SYSTEM_STATUS);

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
                    // a course link from another 1Gov app (course_url) goes on to the course after sign-in
                    $linkedCourse = Tangerine365\lib\Get::req('op', DOTY_ALPHANUM, '') === 'aula' ? Tangerine365\lib\Get::req('idCourse', DOTY_INT, 0) : 0;
                    Util::jump_to($linkedCourse > 0
                        ? 'index.php?modname=course&op=aula&idCourse=' . $linkedCourse
                        : 'index.php?r=' . $oneGovAuth->getPostLoginRedirect());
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
require_once _lms_ . "/lib/lib.istance.php";
require_once _lms_ . "/lib/lib.permission.php";
require_once _lms_ . "/lib/lib.track_user.php";
require_once _lms_ . "/class.module/class.definition.php";

// -----------------------------------------------------------------------------

$module_cfg = false;
$GLOBALS["modname"] = Tangerine365\lib\Get::req("modname", DOTY_ALPHANUM, "");
$GLOBALS["op"] = Tangerine365\lib\Get::req("op", DOTY_ALPHANUM, "");
$GLOBALS["req"] = Tangerine365\lib\Get::req("r", DOTY_MIXED, "");

$user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
if ($user->isLoggedIn() && !$user->isAnonymous()) {
    trackUserTime();
}

YuiLib::activateConnectLoadingBox();

$session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

// a main-area page (dashboard, my courses, profile...) is outside any course, however it was reached; course menu
// links carry id_module_sel and never leave. Done before the page writer and layout read idCourse.
if ($session->has("idCourse") && ($_SERVER["REQUEST_METHOD"] ?? "GET") === "GET" && !isset($_GET["id_module_sel"])
    && isMainAreaPage((string) $GLOBALS["req"], (string) $GLOBALS["modname"], (string) $GLOBALS["op"])) {
    logOutOfCourse();
}

// instanciate the page-writer that we want (maybe we can rewrite it in a
// different way with the introduction of the layout manager)
if (isset($_GET["no_redirect"]) || isset($_POST["no_redirect"])) {
    onecolPageWriter::createInstance();
} elseif (
    (!$session->has("idCourse") || empty($session->get("idCourse"))) &&
    !\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()
) {
    onecolPageWriter::createInstance();
} elseif ($module_cfg !== false && $module_cfg->hideLateralMenu()) {
    onecolPageWriter::createInstance();
} else {
    require_once _lms_ . "/lib/lib.lmspagewriter.php";
    LmsPageWriter::createInstance();
}

require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . "/lib/lib.preoperation.php");

require_once _lms_ . "/lib/lib.module.php";

// create the class for management the called module
if (!empty($GLOBALS["modname"])) {
    $module_cfg = createModule($GLOBALS["modname"]);
    if (method_exists($module_cfg, "beforeLoad")) {
        $module_cfg->beforeLoad();
    }
}

$user = \Tangerine365\lib\Tangerine365User::getCurrentUser();

// New MVC structure
if (!empty($GLOBALS["req"])) {
    $requesthandler = new RequestHandler($GLOBALS["req"], "lms");
    $requesthandler->run();
    $GLOBALS["page_title"] =
        Tangerine365\lib\Get::sett("page_title", "") .
        " &rsaquo; " .
        getPageName($GLOBALS["req"]);
} else {
    // load module body
    if (!empty($GLOBALS["modname"])) {
        if ($user->isLoggedIn() && !$user->isAnonymous() &&  $GLOBALS["modname"] != 'check_inactivity') {
            setLastInteractionAt();
        }
        if (method_exists($module_cfg, "loadBody")) {
            $module_cfg->loadBody();
        }
    }
}
//Tiga Events
Events::trigger('core.tiga.incompleteprofile');
Events::trigger('core.tiga.loadTiga');

if($session->has('badge_notify')){
    $badgeData = $session->get('badge_notify');

    if(!empty($badgeData)){
        Events::trigger('core.tiga.badgeNotify', $badgeData);
    }
    $session->remove('badge_notify');
    $session->save();
}

Events::trigger('core.ai.widget');
Events::trigger('knowledge.repository.widget');

//Events::trigger('core.tiga.badgeNotify', ['badgeId' => 4, 'userIdst' => 11840]);
$excludedPaths = ['lms/lo/show', 'lomanagerorganization','lomanager','coursereport','coursestats','adm/userselector'];
//$excludedModNames = ['course','test',''];
if (!array_filter($excludedPaths, fn($path) => str_contains($GLOBALS['req'], $path))
    && empty($GLOBALS['modname'])) {
    $popups = getWebpagePopups();
    renderWebpagePopups($popups);
}

LMSTemplateController::getInstance()->show();


// -----------------------------------------------------------------------------

//// finalize TEST_COMPATIBILITA_PHP54
Boot::finalize();

LMSTemplateController::flush();
