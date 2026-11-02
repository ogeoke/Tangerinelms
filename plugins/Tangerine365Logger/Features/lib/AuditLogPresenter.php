<?php

use Tangerine365\lib\Audit\AuditLog;

/**
 * Turns a stored core_auditlogs row into display data for the Log Details
 * drawer, the detail page and the PDF/Text exports.
 *
 * Works for both structured records (metadata schema >= 1) and legacy records
 * (description only, metadata NULL/''/'[]'). No database access.
 */
final class AuditLogPresenter
{
    private const RESULTS = ['success' => 'Success', 'failed' => 'Failed', 'denied' => 'Denied', 'partial' => 'Partially Successful'];

    public static function decodeMetadata($raw): array
    {
        $raw = trim((string)$raw);
        if ($raw === '' || $raw[0] !== '{') {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Plain text description (no HTML), with legacy <br> separators converted
     * to new lines and sensitive values redacted.
     */
    public static function description(array $log): string
    {
        $detail = stripslashes((string)($log['detail'] ?? ''));
        $detail = preg_replace('/<br\s*\/?\s*>/i', "\n", $detail);
        $detail = self::redactLegacyDetail($detail);
        $detail = html_entity_decode(strip_tags($detail), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace("/[ \t]+\n/", "\n", $detail));
    }

    /**
     * Masks secrets that older versions wrote into descriptions, e.g.
     * "Parameter: sso_secret, Old Value: abc, New Value: def".
     */
    public static function redactLegacyDetail(string $detail): string
    {
        return preg_replace_callback(
            // single-line only: an empty value must not let a match run into the next parameter's line
            '/Parameter:[ \t]*([^,<\n]+),[ \t]*Old Value:[ \t]*([^\n]*?),[ \t]*New Value:[ \t]*([^\n]*?)(?=[ \t]*(<br\s*\/?>|\n|$))/i',
            static function ($match) {
                $name = trim($match[1]);
                if (!AuditLog::isSensitiveKey($name)) {
                    return $match[0];
                }

                return 'Parameter: ' . $name . ', Old Value: ' . AuditLog::REDACTED . ', New Value: ' . AuditLog::REDACTED;
            },
            $detail
        );
    }

    /**
     * Structured view of a log row.
     *
     * @return array{
     *   structured: bool, summary: string, result: string, result_label: string,
     *   resource: array, resource_type: string, resource_title: string, resource_fields: array,
     *   related_label: string, related: array, related_total: int,
     *   changes: array, context: array, outcomes: array, description: string
     * }
     */
    public static function present(array $log): array
    {
        $meta = self::decodeMetadata($log['metadata'] ?? null);
        $structured = isset($meta['schema']);
        $result = isset($meta['result'], self::RESULTS[$meta['result']]) ? $meta['result'] : '';
        $resource = is_array($meta['resource'] ?? null) ? $meta['resource'] : [];

        $related = [];
        foreach (is_array($meta['related'] ?? null) ? $meta['related'] : [] as $item) {
            if (is_array($item)) {
                $related[] = AuditLog::resourceInline($item);
            }
        }

        $changes = [];
        foreach (is_array($meta['changes'] ?? null) ? $meta['changes'] : [] as $field => $change) {
            if (!is_array($change)) {
                continue;
            }
            $redacted = !empty($change['redacted']) || AuditLog::isSensitiveKey((string)$field);
            $changes[] = [
                'field' => (string)$field,
                'label' => (string)($change['label'] ?? AuditLog::labelFor((string)$field)),
                'old' => $redacted ? AuditLog::REDACTED : AuditLog::scalarToString($change['old'] ?? null),
                'new' => $redacted ? AuditLog::REDACTED : AuditLog::scalarToString($change['new'] ?? null),
                'redacted' => $redacted,
            ];
        }

        $context = [];
        foreach (is_array($meta['context'] ?? null) ? $meta['context'] : [] as $label => $value) {
            $context[] = [
                'label' => (string)$label,
                'value' => AuditLog::isSensitiveKey((string)$label) ? AuditLog::REDACTED : AuditLog::scalarToString($value),
            ];
        }

        // per-outcome item groups (bulk operations); empty groups are kept so "None" can be shown
        $outcomes = [];
        foreach (is_array($meta['outcomes'] ?? null) ? $meta['outcomes'] : [] as $group) {
            if (!is_array($group) || empty($group['label'])) {
                continue;
            }
            $items = [];
            foreach (is_array($group['items'] ?? null) ? $group['items'] : [] as $item) {
                if (is_array($item)) {
                    $items[] = AuditLog::outcomeItemInline($item);
                }
            }
            $total = max(count($items), (int)($group['total'] ?? 0));
            $outcomes[] = [
                'key' => (string)($group['key'] ?? ''),
                'label' => (string)$group['label'],
                'total' => $total,
                'items' => $items,
                'more' => $total - count($items),
            ];
        }

        return [
            'structured' => $structured,
            'summary' => (string)($meta['summary'] ?? ''),
            'result' => $result,
            'result_label' => $result !== '' ? self::RESULTS[$result] : '',
            'resource' => $resource,
            'resource_type' => (string)($resource['label'] ?? ''),
            'resource_title' => $resource ? self::resourceTitle($resource) : '',
            'resource_fields' => AuditLog::resourceFields($resource),
            'related_label' => (string)($meta['related_label'] ?? 'Related'),
            'related' => $related,
            'related_total' => (int)($meta['related_total'] ?? count($related)),
            'changes' => $changes,
            'context' => $context,
            'outcomes' => $outcomes,
            // structured records already show resource/changes in their own sections
            'description' => $structured && !empty($meta['summary']) ? (string)$meta['summary'] : self::description($log),
        ];
    }

    /**
     * One-line label for the Activity Logs table, e.g. "Course: Excel (EXCEL-ADV)".
     */
    public static function resourceSummary(array $log): string
    {
        $meta = self::decodeMetadata($log['metadata'] ?? null);
        if (empty($meta['resource']) || !is_array($meta['resource'])) {
            return '';
        }

        return AuditLog::resourceInline($meta['resource']);
    }

    /**
     * Text used for the "Download as Text" export and embedded in the PDF.
     */
    public static function toText(array $log): string
    {
        $view = self::present($log);
        $out = "AUDIT LOG DETAILS\n\n";
        $rows = [
            'Event ID' => $log['id'] ?? '',
            'Date' => $log['created_at'] ?? '',
            'Log Type' => $log['logtype'] ?? '',
            'Severity' => $log['severity'] ?? '',
        ];
        if ($view['result_label'] !== '') {
            $rows['Result'] = $view['result_label'];
        }
        $rows += [
            'User' => $log['userid'] ?? '',
            'IP' => $log['ip'] ?? '',
            'OS' => $log['osplatform'] ?? '',
            'Browser' => $log['browser'] ?? '',
            'Action' => $log['action'] ?? '',
        ];
        if (!empty($log['event_type'])) {
            $rows['Event Type'] = $log['event_type'];
        }
        foreach ($rows as $label => $value) {
            $out .= $label . ': ' . $value . "\n";
        }

        if ($view['resource_fields']) {
            $out .= "\nAffected Resource:\n";
            foreach ($view['resource_fields'] as $field) {
                $out .= '  ' . $field['label'] . ': ' . $field['value'] . "\n";
            }
        }
        if ($view['context']) {
            $out .= "\nAdditional Details:\n";
            foreach ($view['context'] as $item) {
                $out .= '  ' . $item['label'] . ': ' . $item['value'] . "\n";
            }
        }
        if ($view['related']) {
            $out .= "\n" . $view['related_label'] . ' (' . $view['related_total'] . "):\n";
            foreach ($view['related'] as $item) {
                $out .= '  - ' . $item . "\n";
            }
            if ($view['related_total'] > count($view['related'])) {
                $out .= '  - … and ' . ($view['related_total'] - count($view['related'])) . " more\n";
            }
        }
        foreach ($view['outcomes'] as $group) {
            $out .= "\n" . $group['label'] . ' (' . $group['total'] . "):\n";
            foreach ($group['items'] ?: ['None'] as $item) {
                $out .= '  - ' . $item . "\n";
            }
            if ($group['more'] > 0) {
                $out .= '  - … and ' . $group['more'] . " more (not stored in the audit log)\n";
            }
        }
        if ($view['changes']) {
            $out .= "\nChanges:\n";
            foreach ($view['changes'] as $change) {
                $out .= '  ' . $change['label'] . ': ' . AuditLog::quote($change['old']) . ' → ' . AuditLog::quote($change['new']) . "\n";
            }
        }

        $out .= "\nDescription:\n" . $view['description'] . "\n";
        $out .= "\nURL: " . ($log['url'] ?? '') . "\nOriginating File: " . ($log['originatingfile'] ?? '') . "\n";
        $out .= "\nTechnical Information:\n" . preg_replace('/<br\s*\/?>/i', "\n", stripslashes((string)($log['debuginfo'] ?? ''))) . "\n";

        return $out;
    }

    private static function resourceTitle(array $resource): string
    {
        return (string)($resource['name'] ?? (isset($resource['id']) ? ($resource['label'] ?? 'Resource') . ' #' . $resource['id'] : ''));
    }
}
