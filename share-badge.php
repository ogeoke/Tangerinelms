<?php

/*
 * Public page of a badge a learner shared (Gamification badge sharing): share-badge.php?t=<token>
 *
 * Loads the LMS up to the platform (database, settings, tenant helpers, plugins) without a session or sign-in, and
 * hands over to the Gamification plugin, which shows the badge or "not available" (unknown or stopped link, sharing
 * turned off, plugin inactive). Only t= (and o=, the tenant on a single-domain install) are read.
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
\Plugin\Gamification\Sharing\BadgeSharePage::serve();
