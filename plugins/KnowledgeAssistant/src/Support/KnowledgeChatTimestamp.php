<?php

namespace Plugin\KnowledgeAssistant\Support;

final class KnowledgeChatTimestamp
{
    /** @return array{created_at:string,created_at_iso:string,created_at_display:string,created_at_title:string,date_key:string,date_label:string} */
    public static function format(string $createdAt): array
    {
        $timestamp = strtotime($createdAt);
        if ($timestamp === false) {
            return ['created_at' => $createdAt, 'created_at_iso' => '', 'created_at_display' => '', 'created_at_title' => '', 'date_key' => '', 'date_label' => ''];
        }
        $dateKey = date('Y-m-d', $timestamp);
        $today = date('Y-m-d');
        $yesterday = date('Y-m-d', strtotime('yesterday'));
        if ($dateKey === $today) {
            $dateLabel = 'Today';
        } elseif ($dateKey === $yesterday) {
            $dateLabel = 'Yesterday';
        } elseif (date('Y', $timestamp) === date('Y')) {
            $dateLabel = date('F j', $timestamp);
        } else {
            $dateLabel = date('F j, Y', $timestamp);
        }
        return [
            'created_at' => $createdAt,
            'created_at_iso' => date(DATE_ATOM, $timestamp),
            'created_at_display' => date('g:i A', $timestamp),
            'created_at_title' => date('M j, Y \\a\\t g:i A', $timestamp),
            'date_key' => $dateKey,
            'date_label' => $dateLabel,
        ];
    }
}
