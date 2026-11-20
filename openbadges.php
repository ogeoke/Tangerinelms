<?php

/*
 * Public Open Badges 3.0 documents of a tenant (Gamification): issuer profile, achievements, credentials, revocation
 * list and signing keys - what verifiers and digital wallets fetch. See
 * plugins/Gamification/src/OpenBadges/OpenBadgesEndpoint.php for the addresses.
 *
 * Loads the LMS up to the platform (database, settings, tenant helpers, plugins) without a session or sign-in.
 */

define('CORE', true);
define('IN_TANGERINE365', true);
define('_deeppath_', '');

require __DIR__ . '/base.php';
require _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_PLATFORM);

$bootstrap = _plugins_ . '/Gamification/src/bootstrap.php';
if (!is_file($bootstrap)) {
    http_response_code(404);
    exit;
}
require_once $bootstrap;
\Plugin\Gamification\OpenBadges\OpenBadgesEndpoint::serve();
