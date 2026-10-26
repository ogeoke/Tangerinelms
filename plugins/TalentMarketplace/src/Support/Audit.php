<?php

namespace Plugin\TalentMarketplace\Support;

/**
 * Writes what happened (not the words of a person) to the LMS audit log, through the AI engine's helper when it is there.
 * Best effort: a missing audit class or an error here never stops the work that is being recorded.
 */
final class Audit
{
    /** @var callable|null for tests: fn(string $action, string $summary, array $context): void */
    public static $sink = null;

    public static function record(string $action, string $summary, string $eventType, string $resourceType, ?int $resourceId, array $context = [], string $result = 'success'): void
    {
        try {
            if (self::$sink !== null) {
                (self::$sink)($action, $summary, $context);

                return;
            }
            if (class_exists('Plugin\\KnowledgeAssistant\\Core\\Audit\\AiAudit')) {
                \Plugin\KnowledgeAssistant\Core\Audit\AiAudit::record($action, $summary, $eventType, 'talent_marketplace', [$resourceType, $resourceId, $summary, 'Talent Marketplace'], $context, $result);
            }
        } catch (\Throwable $e) {
            // auditing must never break the action
        }
    }
}
