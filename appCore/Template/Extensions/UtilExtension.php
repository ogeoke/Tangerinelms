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

namespace Tangerine365\appCore\Template\Extensions;

use Twig\TwigFunction;

class UtilExtension extends \Twig\Extension\AbstractExtension
{
    public function getFunctions()
    {
        return [
            new TwigFunction('Util_getSignature', function ($link = false) {
                return \Util::getSignature($link);
            }),
            new TwigFunction('Util_checkRole', function ($roleId, $returnValue = true) {
                return \checkRole($roleId, $returnValue);
            }),
            new TwigFunction('Util_getConstant', function ($value) {
                return constant($value);
            }),
            new TwigFunction('Util_userHasMenuAccess', function ($idMenu) {
                return \CoreMenu::userHasMenuAccess($idMenu);
            }),
            new TwigFunction('Util_viewSwitch', function () {
                return \getViewSwitch();
            }),
            new TwigFunction('Util_isSuperAdmin', function () {
                return isSuperAdmin();
            }),
            new TwigFunction('Util_isSpecialUser', function ($userid = '') {
                return isSpecialUser($userid);
            }),
            new TwigFunction('Util_getenv', function ($key) {
                return \EnvUtil::getEnv($key);
            }),
            new TwigFunction('stripslashes', function ($value) {
                return stripslashes($value);
            }),
            new TwigFunction('Util_getCurrentUserIdSt', function () {
                return getCurrentUserIdSt();
            }),
            new TwigFunction('Util_cut', function ($html, $max_char = 100) {
                return \Util::cut($html, $max_char);
            }),
            new TwigFunction('Util_isMultiTier', function () {
                return isMultiTier();
            }),
            new TwigFunction('Util_is1Gov', function () {
                return is1Gov();
            }),
            new TwigFunction('Util_is1GovSource', function () {
                return is1GovSource();
            }),
            new TwigFunction('Util_getTourDriver', function () {
                return \EnvUtil::getTourDriver();
            }),
            new TwigFunction('Util_use1GovBranding', function () {
                $appEnvironment = strtolower(trim((string) \EnvUtil::getEnv('APP_ENV')));
                $isLocalEnvironment = in_array($appEnvironment, ['dev', 'development', 'local'], true);

                return is1Gov() && (is1GovSource() || $isLocalEnvironment);
            }),
            new TwigFunction('Util_get1GovToggles', function () {
                if (file_exists(_base_ . '/lib/OneGov/OneGovAuthService.php')) {
                    require_once _base_ . '/lib/OneGov/OneGovAuthService.php';
                    $toggles = \Tangerine365\lib\OneGov\OneGovAuthService::getToggleDetails();
                    if (is_array($toggles)) {
                        return $toggles;
                    }
                }

                $appEnvironment = strtolower(trim((string) \EnvUtil::getEnv('APP_ENV')));
                if (!is1Gov() || !in_array($appEnvironment, ['dev', 'development', 'local'], true)) {
                    return null;
                }

                return [
                    'appsToggle' => [
                        [
                            'name' => 'Gov ECMS',
                            'app' => 'wfm',
                            'logo' => 'https://res.cloudinary.com/dmwoafliu/image/upload/v1791397176/ECMS_1_onj16l.png',
                            'url' => 'https://govtest.convergenceondemand.com/wfm/',
                        ],
                        [
                            'name' => 'Gov InMail',
                            'app' => 'govmail',
                            'logo' => 'https://govlmssandbox.convergenceondemand.com/ecms/_next/image?url=https%3A%2F%2Fres.cloudinary.com%2Fdmwoafliu%2Fimage%2Fupload%2Fv1791397174%2FInmail_ymmbja.png&w=256&q=75',
                            'url' => 'https://govtest.convergenceondemand.com/govmail/',
                        ],
                        [
                            'name' => 'Gov Drive',
                            'app' => 'cde',
                            'logo' => 'https://res.cloudinary.com/dmwoafliu/image/upload/v1791397176/Drive_xmskpf.png',
                            'url' => 'https://govtest.convergenceondemand.com/cde/',
                        ],
                    ],
                    'adminUI' => [
                        'name' => '1Gov Admin',
                        'url' => 'https://govtest.convergenceondemand.com/admin/tenant',
                    ],
                ];
            }),
            new TwigFunction('Util_get1GovLocalTestToggles', function () {
                if (!is1Gov() || !is1GovSource()) {
                    return null;
                }

                return [
                    'appsToggle' => [
                        [
                            'name' => 'Gov ECMS',
                            'app' => 'wfm',
                            'logo' => 'https://www.convergenceondemand.com/static/img/1Gov/ECMS.svg',
                            'url' => 'https://govtest.convergenceondemand.com/wfm/',
                        ],
                        [
                            'name' => 'Gov InMail',
                            'app' => 'govmail',
                            'logo' => 'https://www.convergenceondemand.com/static/img/1Gov/Email.png',
                            'url' => 'https://govtest.convergenceondemand.com/govmail/',
                        ],
                        [
                            'name' => 'Gov Drive',
                            'app' => 'cde',
                            'logo' => 'https://www.convergenceondemand.com/static/img/1Gov/GovDrive3.svg',
                            'url' => 'https://govtest.convergenceondemand.com/cde/',
                        ],
                    ],
                    'adminUI' => [
                        'name' => '1Gov Admin',
                        'url' => 'https://govtest.convergenceondemand.com/admin/tenant',
                    ],
                ];
            }),
        ];
    }
}
