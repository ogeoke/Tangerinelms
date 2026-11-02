<?php

namespace Plugin\Marketplace\Support;

/**
 * Writes what happened (never the words of a course, a description or a message) to the LMS audit log (Admin > Audit log), category "marketplace".
 * Best effort: a missing audit class or an error here never stops the work that is being recorded. Every event type is listed in AUDIT.md of this plugin.
 */
final class Audit
{
    public const CATEGORY = 'marketplace';

    /** @var callable|null for tests: fn(string $action, string $eventType, array $context, string $result): void */
    public static $sink = null;

    public static function record(string $action, string $summary, string $eventType, string $resourceType, ?string $resourceId, array $context = [], string $result = 'success', array $changes = []): void
    {
        try {
            if (self::$sink !== null) {
                (self::$sink)($action, $eventType, $context, $result);

                return;
            }
            if (!class_exists('FormaLms\\lib\\Audit\\AuditLog')) {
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
                'resource' => \FormaLms\lib\Audit\AuditLog::resource($resourceType, $resourceId, null, ['label' => 'Content Marketplace']),
            ];
            if ($changes) {
                $event['changes'] = $changes;
            }
            \FormaLms\lib\Audit\AuditLog::record($action, $event);
        } catch (\Throwable $e) {
            // auditing must never break the action
        }
    }
}
