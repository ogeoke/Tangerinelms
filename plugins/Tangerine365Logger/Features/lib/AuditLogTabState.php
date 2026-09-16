<?php

final class AuditLogTabState
{
    public static function resolve($requestedTab, $canViewSystemLogs = true)
    {
        $activeTab = in_array($requestedTab, ['activitylogs', 'systemlogs'], true)
            ? $requestedTab
            : 'activitylogs';

        if ($activeTab === 'systemlogs' && !$canViewSystemLogs) {
            $activeTab = 'activitylogs';
        }

        return [
            'active_tab' => $activeTab,
            'log_type' => $activeTab === 'systemlogs' ? 'system' : 'activity',
            'log_type_id' => $activeTab === 'systemlogs' ? 2 : 1,
        ];
    }

    public static function buildQuery(array $parameters)
    {
        // Force raw separators here. Some installations set
        // arg_separator.output=&amp;, and the template performs HTML escaping.
        return http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
    }
}
