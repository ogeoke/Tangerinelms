<?php

/*
 * Tangerine365 Support Desk - Audit log
 *
 * Writes what happened with the answer suggestions (never the words of a ticket, a reply or a draft) to the LMS audit log (Admin > Audit log), category
 * "support_desk". Best effort: a missing audit class or an error here never stops the work that is being recorded. Every event type is listed in AUDIT.md
 * of this plugin.
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

final class SupportdeskAudit
{
    public const CATEGORY = 'support_desk';

    /** @var callable|null for tests: fn(string $action, string $eventType, array $context, string $result): void */
    public static $sink = null;

    /**
     * @param array $context label => text: counts, ticket number, a reason code
     * @param array $changes the output of AuditLog::diff(), for a setting that was changed
     */
    public static function record(string $action, string $summary, string $eventType, ?string $ticketId, array $context = [], string $result = 'success', array $changes = []): void
    {
        try {
            if (self::$sink !== null) {
                (self::$sink)($action, $eventType, $context, $result);

                return;
            }
            if (!class_exists('Tangerine365\\lib\\Audit\\AuditLog')) {
                return;
            }
            $clean = [];
            foreach ($context as $label => $value) {
                $clean[(string) $label] = is_scalar($value) ? mb_substr((string) $value, 0, 200, 'UTF-8') : '';
            }
            $event = [
                'summary' => $summary,
                'event_type' => $eventType,
                'category' => self::CATEGORY,
                'result' => $result,
                'context' => $clean,
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource($ticketId !== null ? 'support_ticket' : 'support_desk', $ticketId, $ticketId !== null ? 'Ticket ' . $ticketId : 'Support Desk', ['label' => 'Support Desk']),
            ];
            if ($changes) {
                $event['changes'] = $changes;
            }
            \Tangerine365\lib\Audit\AuditLog::record($action, $event);
        } catch (\Throwable $e) {
            // auditing must never break the action
        }
    }
}
