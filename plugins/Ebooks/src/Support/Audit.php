<?php

namespace Plugin\Ebooks\Support;

/**
 * Writes what happened (never the words a person typed) to the LMS audit log (Admin > Audit log), category "ebooks". Best effort: a missing audit
 * class or an error here never stops the work that is being recorded. Every event type is listed in AUDIT.md of this plugin.
 */
final class Audit
{
    public const CATEGORY = 'ebooks';

    /** @var callable|null for tests: fn(string $action, string $summary, array $context): void */
    public static $sink = null;

    /** @var string where the action came from, added to every event's context (the mobile API sets 'API'; empty on the LMS screens) */
    public static $channel = '';

    /**
     * @param array $context label => text: counts, titles, codes
     * @param array $changes the output of AuditLog::diff(), for a setting that was changed
     */
    public static function record(string $action, string $summary, string $eventType, string $resourceType, ?int $resourceId, array $context = [], string $result = 'success', array $changes = []): void
    {
        if (self::$channel !== '') {
            $context['Via'] = self::$channel;
        }
        try {
            if (self::$sink !== null) {
                (self::$sink)($action, $summary, $context);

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
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource($resourceType, $resourceId, $summary, ['label' => 'Ebooks']),
            ];
            if ($changes) {
                $event['changes'] = $changes;
            }
            \Tangerine365\lib\Audit\AuditLog::record($action, $event);
        } catch (\Throwable $e) {
            // auditing must never break the action
        }
    }

    /** the differences between two sets of values, for the log (empty when nothing changed or the audit class is missing) */
    public static function diff(array $old, array $new, array $labels = []): array
    {
        try {
            return class_exists('Tangerine365\\lib\\Audit\\AuditLog') ? \Tangerine365\lib\Audit\AuditLog::diff($old, $new, ['labels' => $labels]) : [];
        } catch (\Throwable $e) {
            return [];
        }
    }
}
