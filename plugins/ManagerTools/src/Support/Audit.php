<?php

namespace Plugin\ManagerTools\Support;

/**
 * Writes what happened (never what a person typed or answered) to the LMS audit log (Admin > Audit log), category "manager_tools". Best effort: a missing
 * audit class or an error here never stops the work that is being recorded. Every event type is listed in AUDIT.md of this plugin.
 */
final class Audit
{
    public const CATEGORY = 'manager_tools';

    /** @var callable|null for tests: fn(string $eventType, string $summary, array $context, array $related): void */
    public static $sink = null;

    /**
     * @param int[] $relatedUsers the people the event is about (a manager, an employee)
     * @param array $context label => text: counts, codes
     */
    public static function record(string $action, string $summary, string $eventType, array $relatedUsers = [], array $context = [], string $result = 'success'): void
    {
        try {
            if (self::$sink !== null) {
                (self::$sink)($eventType, $summary, $context, $relatedUsers);

                return;
            }
            if (!class_exists('Tangerine365\\lib\\Audit\\AuditLog')) {
                return;
            }
            $clean = [];
            foreach ($context as $label => $value) {
                $clean[(string)$label] = is_scalar($value) ? mb_substr((string)$value, 0, 200, 'UTF-8') : '';
            }
            $event = [
                'summary' => $summary,
                'event_type' => $eventType,
                'category' => self::CATEGORY,
                'result' => $result,
                'context' => $clean,
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('manager_tools', null, $summary, ['label' => 'Manager Tools']),
            ];
            if ($relatedUsers) {
                $event['related'] = \Tangerine365\lib\Audit\AuditLog::users(array_values(array_unique(array_map('intval', $relatedUsers))));
                $event['related_label'] = 'People';
            }
            \Tangerine365\lib\Audit\AuditLog::record($action, $event);
        } catch (\Throwable $e) {
            // auditing must never break the action
        }
    }
}
