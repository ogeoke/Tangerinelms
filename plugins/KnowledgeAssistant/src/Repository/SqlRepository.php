<?php

namespace Plugin\KnowledgeAssistant\Repository;

abstract class SqlRepository
{
    protected function q(?string $value): string
    {
        return $value === null ? 'NULL' : "'" . sql_escape_string(stripslashes($value)) . "'";
    }

    /** ' AND <condition>', or '' when the condition is empty (KnowledgeTenantScope returns '' when nothing is filtered). */
    protected function scopeAnd(string $condition): string
    {
        return $condition === '' ? '' : ' AND ' . $condition;
    }

    /** Conversations of the users the viewer may analyse (KnowledgeTenantScope::usersSql()), '' when unrestricted. */
    protected function conversationScopeSql(string $conversationColumn): string
    {
        $users = \Plugin\KnowledgeRepository\KnowledgeTenantScope::usersSql('sc.user_id');

        return $users === '' ? '' : $conversationColumn . ' IN (SELECT sc.id FROM knowledge_chat_conversations sc WHERE ' . $users . ')';
    }

    protected function now(): string
    {
        return sql_get_current_date();
    }

    protected function row(string $sql): ?array
    {
        $result = sql_query($sql);
        return $result && ($row = sql_fetch_assoc($result)) ? $row : null;
    }

    protected function rows(string $sql): array
    {
        $rows = [];
        $result = sql_query($sql);
        if ($result) {
            while ($row = sql_fetch_assoc($result)) {
                $rows[] = $row;
            }
        }
        return $rows;
    }
}
