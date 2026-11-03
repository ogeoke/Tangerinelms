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

class TenantUtilExtension extends \Twig\Extension\AbstractExtension
{
    public function getFunctions()
    {
        return [
            new TwigFunction('TenantUtil_isCloudInstance', function () {
                return isCloudInstance();
            }),
            new TwigFunction('TenantUtil_getPrivacyPolicyText', function () {
                return getPrivacyPolicyText();
            }),
            new TwigFunction('TenantUtil_useSingleDomain', function () {
                return useSingleDomain();
            }),
        ];
    }
}
