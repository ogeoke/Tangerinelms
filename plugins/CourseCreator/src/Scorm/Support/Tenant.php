<?php

namespace Plugin\CourseCreator\Scorm\Support;

/** Which tenant the current request is for. Null for the platform site and for an installation that is not multi-tenant. */
final class Tenant
{
    public static function currentId(): ?int
    {
        if (!function_exists('isCloudInstance') || !isCloudInstance() || !function_exists('getCurrentTenantId')) {
            return null;
        }
        $id = getCurrentTenantId();

        return $id !== null && (int)$id > 0 ? (int)$id : null;
    }
}
