<?php

use FormaLms\lib\Audit\AuditLog;

if (!class_exists(AuditLog::class)) {
    require_once dirname(__DIR__, 4) . '/lib/Audit/AuditLog.php';
}

/**
 * Turns a stored core_auditlogs row into display data for the Log Details
 * drawer, the detail page and the PDF/Text exports.
 *
 * Works for both structured records (metadata schema >= 1) and legacy records
 * (description only, metadata NULL/''/'[]'). No database access.
 */
final class AuditLogPresenter
{
    private const RESULTS = ['success' => 'Success', 'failed' => 'Failed', 'denied' => 'Denied'];

    public static function decodeMetadata($raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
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
            '/Parameter:\s*([^,<\n]+),\s*Old Value:\s*(.*?),\s*New Value:\s*(.*?)(?=\s*(<br\s*\/?>|\n|$))/is',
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
     *   resource: array, resource_title: string, resource_fields: array,
     *   related_label: string, related: array, related_total: int,
     *   changes: array, context: array, description: string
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
                $related[] = self::inline($item);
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
                'old' => $redacted ? AuditLog::REDACTED : self::scalar($change['old'] ?? null),
                'new' => $redacted ? AuditLog::REDACTED : self::scalar($change['new'] ?? null),
                'redacted' => $redacted,
            ];
        }

        $context = [];
        foreach (is_array($meta['context'] ?? null) ? $meta['context'] : [] as $label => $value) {
            $context[] = [
                'label' => (string)$label,
                'value' => AuditLog::isSensitiveKey((string)$label) ? AuditLog::REDACTED : self::scalar($value),
            ];
        }

        return [
            'structured' => $structured,
            'summary' => (string)($meta['summary'] ?? ''),
            'result' => $result,
            'result_label' => $result !== '' ? self::RESULTS[$result] : '',
            'resource' => $resource,
            'resource_title' => $resource ? self::resourceTitle($resource) : '',
            'resource_fields' => $resource ? self::resourceFields($resource) : [],
            'related_label' => (string)($meta['related_label'] ?? 'Related'),
            'related' => $related,
            'related_total' => (int)($meta['related_total'] ?? count($related)),
            'changes' => $changes,
            'context' => $context,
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

        return self::inline($meta['resource']);
    }

    /**
     * Ordered label/value pairs describing the primary resource.
     */
    public static function resourceFields(array $resource): array
    {
        $label = (string)($resource['label'] ?? 'Resource');
        $fields = [];
        if (isset($resource['name'])) {
            $fields[] = ['label' => $label, 'value' => (string)$resource['name']];
        }
        foreach ($resource as $key => $value) {
            if (in_array($key, ['type', 'label', 'name', 'id'], true) || is_array($value)) {
                continue;
            }
            $fields[] = [
                'label' => $label . ' ' . AuditLog::labelFor((string)$key),
                'value' => AuditLog::isSensitiveKey((string)$key) ? AuditLog::REDACTED : (string)$value,
            ];
        }
        if (isset($resource['id'])) {
            $fields[] = ['label' => $label . ' ID', 'value' => (string)$resource['id']];
        }

        return $fields;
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
        if ($view['changes']) {
            $out .= "\nChanges:\n";
            foreach ($view['changes'] as $change) {
                $out .= '  ' . $change['label'] . ': ' . self::quote($change['old']) . ' → ' . self::quote($change['new']) . "\n";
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

    private static function inline(array $item): string
    {
        $parts = [];
        if (isset($item['name'])) {
            $parts[] = (string)$item['name'];
        }
        if (isset($item['username']) && $item['username'] !== ($item['name'] ?? null)) {
            $parts[] = '@' . $item['username'];
        }
        if (isset($item['code'])) {
            $parts[] = '(' . $item['code'] . ')';
        }
        if (isset($item['id'])) {
            $parts[] = '#' . $item['id'];
        }

        return (string)($item['label'] ?? 'Item') . ': ' . ($parts ? implode(' ', $parts) : '—');
    }

    private static function scalar($value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_array($value)) {
            return implode(', ', array_map([self::class, 'scalar'], $value));
        }
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        return (string)$value;
    }

    private static function quote(string $value): string
    {
        if ($value === '') {
            return '(empty)';
        }

        return $value === AuditLog::REDACTED ? $value : '"' . $value . '"';
    }
}
