<?php

namespace Plugin\KnowledgeAssistant\Support;

final class KnowledgeChatTimestamp
{
    /** @return array{created_at:string,created_at_iso:string,created_at_display:string,created_at_title:string} */
    public static function format(string $createdAt): array
    {
        $timestamp = strtotime($createdAt);
        if ($timestamp === false) {
            return ['created_at' => $createdAt, 'created_at_iso' => '', 'created_at_display' => '', 'created_at_title' => ''];
        }
        return [
            'created_at' => $createdAt,
            'created_at_iso' => date(DATE_ATOM, $timestamp),
            'created_at_display' => date('g:i A', $timestamp),
            'created_at_title' => date('M j, Y \\a\\t g:i A', $timestamp),
        ];
    }
}
