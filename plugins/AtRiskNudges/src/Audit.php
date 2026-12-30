<?php

namespace Plugin\AtRiskNudges;

use Plugin\KnowledgeAssistant\Core\Audit\AiAudit;

/** The audit log, in the one shape of the AI plugins. Never the wording of a message. Events: KnowledgeAssistant/AUDIT.md. */
final class Audit
{
    public static function record(string $action, string $summary, string $eventType, array $context = [], string $category = 'course'): void
    {
        AiAudit::record($action, $summary, $eventType, $category, ['at_risk_nudges', null, 'At-risk Nudges', 'At-risk Nudges'], $context);
    }
}
