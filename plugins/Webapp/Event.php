<?php

/*
 * Web App hooks. Core fires these events and never names the plugin.
 *
 *   lms.page.starting     learner pages: the app manifest and the script behind the bell panel's app row
 *   core.user.notified    a notification was emailed to users: their devices get it too
 *   core.user.logging_out this browser stops receiving the notifications of who signs out
 *   core.user.deleted     the user's devices are forgotten
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once __DIR__ . '/Features/lib/lib.webpush.php';

use Plugin\Webapp\WebPush;

Events::listen('lms.page.starting', static function ($event): void {
    // screens a user must finish first (policy, password, directory sign-in) answer every address, ours too
    if (in_array($event['route'], ['lms/precompile/show', 'lms/profile/renewalpwd', 'lms/ldapuser/setup'], true)) {
        return;
    }
    $key = $event['id_user'] > 0 && !\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous() ? WebPush::publicKey() : '';
    if ($key === '' || !isset($GLOBALS['page'])) {
        return;
    }
    $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $base = \Tangerine365\lib\Get::rel_path('base');
    $script = '/plugins/Webapp/assets/webapp.js';
    $GLOBALS['page']->add('<link rel="manifest" href="index.php?r=lms/webapp/manifest" crossorigin="use-credentials">'
        . '<link rel="apple-touch-icon" href="index.php?r=lms/webapp/icon&amp;size=192">'
        . '<script defer src="' . $e($base . $script . '?v=' . filemtime(_base_ . $script)) . '" data-webapp data-base="' . $e($base) . '/" data-key="' . $e($key)
        . '" data-user="' . (int) $event['id_user'] . '" data-signature="' . $e(Util::getSignature()) . '"></script>', 'page_head');
});

Events::listen('core.user.notified', static function ($event): void {
    try {
        WebPush::notify((array) $event['users'], (string) \Tangerine365\lib\Get::sett('page_title', 'LMS'), (string) $event['subject'],
            $event['class'] === 'MsgNewReceived' ? 'appLms/index.php?r=message/show' : 'appLms/index.php');
    } catch (\Throwable $e) { // never stops the email
        error_log('Webapp: ' . $e->getMessage());
    }
});

Events::listen('core.user.logging_out', static function ($event): void {
    $hash = (string) \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('webapp_device', '');
    WebPush::unsubscribe($hash, (int) $event['user']->getIdSt());
});

Events::listen('core.user.deleted', static function ($event): void {
    WebPush::forgetUser((int) $event['idst']);
});
