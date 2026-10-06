<?php

/*
 * Tangerine365 Support Desk - Shared Helper
 *
 * Shared status/priority definitions and a strict, allowlist-based HTML
 * sanitizer used whenever free-form rich text (descriptions, replies) is
 * stored or rendered. Keeping the sanitizer here guarantees a single
 * implementation is reused by the controller, the model and the views.
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class SupportdeskHelper
{
    const STATUS_OPEN = 'Open';
    const STATUS_IN_PROGRESS = 'In Progress';
    const STATUS_WAITING = 'Waiting for Customer';
    const STATUS_RESOLVED = 'Resolved';
    const STATUS_CLOSED = 'Closed';

    const PRIORITY_LOW = 'Low';
    const PRIORITY_MEDIUM = 'Medium';
    const PRIORITY_HIGH = 'High';
    const PRIORITY_URGENT = 'Urgent';

    /**
     * @return array the complete set of valid statuses
     */
    public static function statuses()
    {
        return [
            self::STATUS_OPEN,
            self::STATUS_IN_PROGRESS,
            self::STATUS_WAITING,
            self::STATUS_RESOLVED,
            self::STATUS_CLOSED,
        ];
    }

    /**
     * Calculate the SLA due date from a creation timestamp and the category
     * SLA (total work hours). Returns null when there is no SLA.
     *
     * @param string|null $createdAt
     * @param int         $slaHours
     *
     * @return string|null
     */
    public static function calculateDueDate($createdAt, $slaHours)
    {
        $slaHours = (int) $slaHours;
        if ($slaHours <= 0 || empty($createdAt)) {
            return null;
        }

        return date('Y-m-d H:i:s', strtotime($createdAt . ' + ' . $slaHours . ' hours'));
    }

    /**
     * Build the SLA countdown / overdue state for a ticket.
     *
     * @param string|null $dueDate
     * @param string      $status
     *
     * @return array{has_sla: bool, overdue: bool, label: string, class: string, due_date: string|null}
     */
    public static function slaStatus($dueDate, $status)
    {
        $result = ['has_sla' => false, 'overdue' => false, 'label' => '', 'class' => '', 'due_date' => $dueDate];

        if (empty($dueDate) || in_array($status, [self::STATUS_RESOLVED, self::STATUS_CLOSED], true)) {
            return $result;
        }

        $dueTs = strtotime($dueDate);
        if (!$dueTs) {
            return $result;
        }

        $now = time();
        $result['has_sla'] = true;
        $result['overdue'] = $dueTs < $now;

        $abs = abs($dueTs - $now);
        $days = (int) floor($abs / 86400);
        $hours = (int) floor(($abs % 86400) / 3600);
        $minutes = (int) floor(($abs % 3600) / 60);

        if ($days > 0) {
            $remaining = $days . 'd ' . $hours . 'h';
        } elseif ($hours > 0) {
            $remaining = $hours . 'h ' . $minutes . 'm';
        } else {
            $remaining = max(1, $minutes) . 'm';
        }

        if ($result['overdue']) {
            $result['label'] = 'Overdue by ' . $remaining;
            $result['class'] = 'sd-sla--overdue';
        } else {
            $result['label'] = 'Due in ' . $remaining;
            $result['class'] = $days == 0 ? 'sd-sla--due-soon' : 'sd-sla--ok';
        }

        return $result;
    }

    /**
     * @return array the complete set of valid priorities
     */
    public static function priorities()
    {
        return [
            self::PRIORITY_LOW,
            self::PRIORITY_MEDIUM,
            self::PRIORITY_HIGH,
            self::PRIORITY_URGENT,
        ];
    }

    /**
     * @param mixed $status
     *
     * @return bool
     */
    public static function isStatus($status)
    {
        return in_array($status, self::statuses(), true);
    }

    /**
     * @param mixed $priority
     *
     * @return bool
     */
    public static function isPriority($priority)
    {
        return in_array($priority, self::priorities(), true);
    }

    /**
     * Decide whether a status transition is allowed. Every ticket starts as
     * Open. Closed tickets can only be reopened (new Open), while Resolved
     * tickets can be reopened or closed.
     *
     * @param string $from current status
     * @param string $to   requested status
     *
     * @return bool
     */
    public static function canTransition($from, $to)
    {
        if ($from === $to) {
            return true;
        }

        $rules = [
            self::STATUS_OPEN => [self::STATUS_IN_PROGRESS, self::STATUS_WAITING, self::STATUS_RESOLVED, self::STATUS_CLOSED],
            self::STATUS_IN_PROGRESS => [self::STATUS_OPEN, self::STATUS_WAITING, self::STATUS_RESOLVED, self::STATUS_CLOSED],
            self::STATUS_WAITING => [self::STATUS_OPEN, self::STATUS_IN_PROGRESS, self::STATUS_RESOLVED, self::STATUS_CLOSED],
            self::STATUS_RESOLVED => [self::STATUS_OPEN, self::STATUS_IN_PROGRESS, self::STATUS_CLOSED],
            self::STATUS_CLOSED => [self::STATUS_OPEN],
        ];

        return in_array($to, $rules[$from] ?? [], true);
    }

    /**
     * True when a rich text value contains no real content (e.g. TinyMCE
     * produces "<p><br></p>" for an empty editor).
     *
     * @param string|null $html
     *
     * @return bool
     */
    public static function isEmptyRichText($html)
    {
        if ($html === null) {
            return true;
        }

        $text = trim(strip_tags((string) $html));
        if ($text === '') {
            return true;
        }

        return in_array($text, ['&nbsp;', "\xC2\xA0"], true);
    }

    /**
     * Sanitize rich text (TinyMCE output) so only a safe allowlist of tags and
     * attributes survive. Scripts, event handlers, style attributes and unsafe
     * URLs are always stripped. Plain text (no markup) is escaped.
     *
     * @param string|null $html
     *
     * @return string
     */
    public static function sanitizeRichText($html)
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        if (stripos($html, '<') === false) {
            return htmlspecialchars($html, ENT_QUOTES, 'UTF-8');
        }

        if (!class_exists('DOMDocument')) {
            $html = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html);
            return (string) preg_replace('#\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html);
        }

        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->loadHTML('<?xml encoding="utf-8" ?><div id="sd-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($dom);
        $root = $xpath->query('//*[@id="sd-root"]')->item(0);
        if (!$root) {
            return strip_tags($html);
        }

        $allowedTags = [
            'p', 'br', 'b', 'strong', 'i', 'em', 'u', 's',
            'ul', 'ol', 'li', 'a', 'blockquote', 'code', 'pre',
            'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'span', 'div',
            'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'hr', 'img',
        ];

        $allowedAttrs = ['href', 'title', 'target', 'rel', 'src', 'alt', 'width', 'height', 'colspan', 'rowspan'];

        foreach ($xpath->query('//*') as $node) {
            $tag = strtolower($node->nodeName);

            if (!in_array($tag, $allowedTags, true)) {
                $node->parentNode->removeChild($node);
                continue;
            }

            $removeAttrs = [];
            foreach ($node->attributes as $attr) {
                $name = strtolower($attr->nodeName);
                $value = $attr->nodeValue;

                if (strpos($name, 'on') === 0 || $name === 'style' || !in_array($name, $allowedAttrs, true)) {
                    $removeAttrs[] = $name;
                    continue;
                }

                if (($name === 'href' || $name === 'src') && preg_match('/^\s*(javascript|data|vbscript)\s*:/i', $value)) {
                    $removeAttrs[] = $name;
                }
            }
            foreach ($removeAttrs as $name) {
                $node->removeAttribute($name);
            }

            if ($tag === 'a' && $node->getAttribute('target') === '_blank' && !$node->hasAttribute('rel')) {
                $node->setAttribute('rel', 'noopener noreferrer');
            }
        }

        $inner = '';
        foreach ($root->childNodes as $child) {
            $inner .= $dom->saveHTML($child);
        }

        return trim($inner);
    }
}
