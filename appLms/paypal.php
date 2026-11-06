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

define('IS_PAYPAL', true);
define('IN_TANGERINE365', true);
define('_deeppath_', '../');
require dirname(__FILE__) . '/../base.php';

// start buffer
ob_start();

$GLOBALS['orig_post'] = $_POST; // not filtered

// initialize
require _base_ . '/lib/lib.bootstrap.php';
Boot::init(CHECK_SYSTEM_STATUS);

// -----------------------------------------------------------------------------

if (!empty($_GET['op'])) {
    switch ($_GET['op']) {
        case 'ok':  // redirect to the success message
            $link = Tangerine365\lib\Get::rel_path('lms') . '/index.php?r=cart/show&ok=1';
            Util::jump_to($link);
         break;
    }
    exit();
} else { // Default action: paypal notify
    $cart = new CartLmsController();
    $cart->paypalNotifyTask();
}

// -----------------------------------------------------------------------------

// finalize
Boot::finalize();
