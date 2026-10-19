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

    public static function currentUserAllowed(): bool
    {
        return self::allowed((string)\FormaLms\lib\FormaUser::getCurrentUser()->getUserLevelId(), Tenant::currentId());
    }
}
