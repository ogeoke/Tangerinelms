<?php

namespace Plugin\KnowledgeAssistant\Core\Audit;

/**
 * How the AI plugins write to the LMS audit log (Tangerine365\lib\Audit\AuditLog), in one shape:
 *
 *   - what is recorded is WHAT was done and to WHICH thing (the feature, a draft or course, counts, the reason a call failed), never the words:
 *     no question, answer, lesson text, description of a picture, alt text or learner message goes in, and no key or address;
 *   - a call that failed or was refused is recorded too, with a short reason code (reasonOf) in place of the provider's own text;
 *   - nothing here can break the work being audited: a missing audit class or an error while recording is ignored.
 *
 * Every event type an AI plugin records is listed in AUDIT.md; a test fails when the code and the list differ.
 */
final class AiAudit
{
    public const SUCCESS = 'success';
    public const FAILED = 'failed';
    public const DENIED = 'denied';

    /** why an AI call did not give an answer (the reason codes, in the order they are looked for) */
    public const REASONS = ['allowance_used', 'rate_limited', 'not_configured', 'key_rejected', 'quota', 'model_unavailable', 'refused_by_provider', 'unreachable', 'provider_error', 'unexpected'];

    /** @var callable|null fn(string $action, array $event): void, for tests; the default is AuditLog::record() */
    public static $sink = null;

    /**
     * @param string $category   the kind of thing: course, settings, report, security ...
     * @param array  $resource   [type, id|null, name|null, label] of what was acted on
     * @param array  $context    label => text pairs: counts, titles, codes (never the words of a person or of the AI)
     * @param array  $changes    the output of AuditLog::diff(), for a setting that was changed
     */
    public static function record(string $action, string $summary, string $eventType, string $category, array $resource, array $context = [], string $result = self::SUCCESS, array $changes = []): void
    {
        try {
            $event = ['summary' => $summary, 'event_type' => $eventType, 'category' => $category, 'result' => $result, 'context' => self::clean($context)];
            if (self::available()) {
                $event['resource'] = \Tangerine365\lib\Audit\AuditLog::resource($resource[0], $resource[1] ?? null, $resource[2] ?? null, ['label' => $resource[3] ?? ucfirst((string)$resource[0])]);
            }
            if ($changes) {
                $event['changes'] = $changes;
            }
            if (self::$sink !== null) {
                (self::$sink)($action, $event);

                return;
            }
            if (self::available()) {
                \Tangerine365\lib\Audit\AuditLog::record($action, $event);
            }
        } catch (\Throwable $e) {
            // auditing is best effort: it must never stop what was being audited
        }
    }

    /** A call to the AI (or to the picture maker) that did not work: the feature, and the reason as a code. */
    public static function failed(string $action, string $eventType, string $feature, \Throwable $e, array $context = [], array $resource = ['course_creator', null, 'AI call', 'AI']): void
    {
        $reason = self::reasonOf($e);
        // a site that has used its allowance, or was refused for rate, was stopped by a rule rather than by an error
        $result = in_array($reason, ['allowance_used', 'rate_limited'], true) ? self::DENIED : self::FAILED;
        self::record($action, $result === self::DENIED ? 'An AI request was refused (' . self::label($reason) . ')' : 'An AI request failed (' . self::label($reason) . ')', $eventType, 'ai', $resource, ['Feature' => $feature, 'Reason' => $reason] + $context, $result);
    }

    /** A request refused by a rule of ours (a limit, a missing permission). */
    public static function denied(string $action, string $eventType, string $feature, string $reason, array $resource, array $context = []): void
    {
        self::record($action, 'An AI request was refused (' . self::label($reason) . ')', $eventType, 'security', $resource, ['Feature' => $feature, 'Reason' => $reason] + $context, self::DENIED);
    }

    /** @return string one of REASONS, from what went wrong; the provider's own words are never kept */
    public static function reasonOf(\Throwable $e): string
    {
        $m = strtolower($e->getMessage());
        $fromProvider = $e instanceof \Plugin\KnowledgeAssistant\Core\Ai\AiException;
        $has = static function (array $words) use ($m): bool {
            foreach ($words as $w) {
                if (strpos($m, $w) !== false) {
                    return true;
                }
            }

            return false;
        };
        if ($has(['allowance']) && $fromProvider) {
            return 'allowance_used';
        }
        if ($fromProvider ? $has(['too many', 'rate limit', 'is busy']) : strpos($m, 'too many') === 0) {
            return 'rate_limited';
        }
        if ($has(['not configured', 'not been configured', 'switched off', 'set a picture key', 'picture key'])) {
            return 'not_configured';
        }
        if (!$fromProvider && !$has(['too many', 'not been configured', 'picture key', 'switched off'])) {
            // not a refusal of the AI and not one of our limits: something broke on our side, and its words are not kept
            return 'unexpected';
        }
        if ($has(['key was refused', 'key was rejected', 'does not allow this account'])) {
            return 'key_rejected';
        }
        if ($has(['quota', 'billing'])) {
            return 'quota';
        }
        if ($has(['model is unavailable', 'model is not available', 'inaccessible'])) {
            return 'model_unavailable';
        }
        if ($has(['declined', 'would not make a picture', 'safety'])) {
            return 'refused_by_provider';
        }
        if ($has(['could not be reached', 'did not answer in time', 'timed out', 'overloaded'])) {
            return 'unreachable';
        }

        return 'provider_error';
    }

    public static function label(string $reason): string
    {
        return str_replace('_', ' ', $reason);
    }

    private static function available(): bool
    {
        return class_exists('Tangerine365\\lib\\Audit\\AuditLog');
    }

    /** the context as text only: a value that is not scalar is dropped, and a long one is cut */
    private static function clean(array $context): array
    {
        $out = [];
        foreach ($context as $label => $value) {
            if (is_scalar($value) || $value === null) {
                $out[(string)$label] = mb_substr((string)$value, 0, 200);
            }
        }

        return $out;
    }
}
