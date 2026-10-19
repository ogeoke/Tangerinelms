<?php

namespace Plugin\KnowledgeAssistant\Core\Support;

/** Which tenant the current request is for, so that usage and limits are kept apart per tenant. */
final class Tenant
{
    /**
     * @return int|null the tenant of a multi-tenant installation; null for the platform site and for an installation that is not multi-tenant
     */
    public static function currentId(): ?int
    {
        if (!function_exists('isCloudInstance') || !isCloudInstance() || !function_exists('getCurrentTenantId')) {
            return null;
        }
        $id = getCurrentTenantId();

        return $id !== null && (int)$id > 0 ? (int)$id : null;
    }
}
