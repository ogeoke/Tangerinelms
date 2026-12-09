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
            // Main cloud site only (not 1Gov or HumanManager, not a tenant's own address):
            // the public "create an instance" sign-up, linked from the login page.
            new TwigFunction('TenantUtil_canCreateInstance', function (): bool {
                return strtolower(\EnvUtil::getEnv('APP_INSTANCE') ?: '') === 'cloud' && !isTenantInstance();
            }),
            new TwigFunction('TenantUtil_useSingleDomain', function () {
                return useSingleDomain();
            }),
            // The current tenant's organisation name (core_domain_configs.title),
            // or '' outside a tenant. Read by orgId rather than from the session
            // copy so a rename shows without signing in again. Titles are stored
            // entity-encoded (sanitizeData); decode so Twig escapes them once.
            new TwigFunction('TenantUtil_currentTenantTitle', function (): string {
                if (!class_exists('TenantContext')) {
                    return '';
                }
                $tenantId = (int)(\TenantContext::id() ?? 0);
                if ($tenantId <= 0) {
                    return '';
                }
                $tenant = \TenantContext::getTenantByOrgId($tenantId);

                return trim(strip_tags(html_entity_decode((string)($tenant['title'] ?? ''), ENT_QUOTES, 'UTF-8')));
            }),
        ];
    }
}
