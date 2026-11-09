<?php

namespace Plugin\KnowledgeAssistant\Core\Usage;

use Plugin\KnowledgeAssistant\Core\Support\Tenant;

/**
 * Who may open the usage screen: the super administrator of the platform, and nobody else. Not an administrator, and not the god administrator
 * of a tenant (a tenant sees none of this, and not the other tenants' figures).
 */
final class UsageAccess
{
    /**
     * @param string   $levelId the signed-in user's level (the id of the level group, such as "/framework/level/godadmin")
     * @param int|null $tenant  the tenant of this request, null on the platform
     */
    public static function allowed(string $levelId, ?int $tenant): bool
    {
        return $tenant === null && $levelId !== '' && $levelId === (string)ADMIN_GROUP_GODADMIN;
    }

    /** a client's own administrator (the god administrator or an administrator of a tenant) may open the page of its tenant's usage and buy tokens */
    public static function clientAllowed(string $levelId, ?int $tenant): bool
    {
        return $tenant !== null && $levelId !== '' && in_array($levelId, [(string)ADMIN_GROUP_GODADMIN, (string)ADMIN_GROUP_ADMIN], true);
    }

    /** @return int|null the tenant whose page this user sees: its own, or (the super administrator only, read only) the one asked for with ?tenant=N */
    public static function clientTenant(): ?int
    {
        $level = (string)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
        $own = Tenant::currentId();
        if (self::clientAllowed($level, $own)) {
            return $own;
        }
        $asked = (int)($_GET['tenant'] ?? 0);

        return self::allowed($level, $own) && $asked > 0 ? $asked : null;
    }

    public static function currentUserAllowed(): bool
    {
        return self::allowed((string)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId(), Tenant::currentId());
    }
}
