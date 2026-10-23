<?php

namespace Plugin\KnowledgeAssistant\Repository;

final class KnowledgeChatMessageRepository extends SqlRepository
{
    public function add(int $conversationId, string $role, string $message, array $sources = [], ?int $tokens = null, string $status = 'answered'): int
    {
        sql_query('INSERT INTO knowledge_chat_messages (conversation_id, role, message, sources_json, token_usage, status, created_at) VALUES ('
            . $conversationId . ', ' . $this->q($role) . ', ' . $this->q($message) . ', '
            . ($sources ? $this->qJson($sources, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : 'NULL') . ', '
            . ($tokens === null ? 'NULL' : $tokens) . ', ' . $this->q($status) . ', ' . $this->now() . ')');
        return (int)sql_insert_id();
    }

    public function list(int $conversationId): array
    {
        $rows = $this->rows('SELECT * FROM knowledge_chat_messages WHERE conversation_id = ' . $conversationId . ' ORDER BY id ASC');
        foreach ($rows as &$row) {
            $row['sources'] = \Plugin\KnowledgeAssistant\Core\Support\JsonColumn::decode($row['sources_json'] ?? '');
        }
        unset($row);
        return $rows;
    }

    /** Return the administration transcript with persisted quality metadata. */
    public function listForAdministration(int $conversationId): array
    {
        $rows = $this->list($conversationId);
        if (!$rows) return [];

        $messageIds = array_map(static function (array $row): int { return (int)$row['id']; }, $rows);
        $feedbackByMessage = [];
        foreach ($this->rows('SELECT message_id, rating, comment FROM knowledge_chat_feedback WHERE message_id IN (' . implode(',', $messageIds) . ') ORDER BY id ASC') as $item) {
            $feedbackByMessage[(int)$item['message_id']] = $item;
        }

        $confidenceQueue = [];
        foreach ($this->rows("SELECT event_type, details_json FROM knowledge_chat_events WHERE conversation_id = " . $conversationId . " AND event_type IN ('answered', 'unanswered') ORDER BY id ASC") as $event) {
            $details = \Plugin\KnowledgeAssistant\Core\Support\JsonColumn::decode($event['details_json'] ?? '');
            $level = (string)($details['confidence']['level'] ?? '');
            $confidenceQueue[] = in_array($level, ['high', 'medium', 'low', 'none'], true) ? $level : null;
        }

        $confidenceIndex = 0;
        $lastUserMessage = '';
        foreach ($rows as &$row) {
            $row['feedback'] = $feedbackByMessage[(int)$row['id']] ?? null;
            $row['confidence'] = null;
            if ($row['role'] === 'user') $lastUserMessage = (string)$row['message'];
            if ($row['role'] === 'assistant' && in_array($row['status'], ['answered', 'unanswered'], true)) {
                $row['confidence'] = $confidenceQueue[$confidenceIndex] ?? null;
                ++$confidenceIndex;
            }
            if ($row['role'] === 'assistant' && !empty($row['sources'])) {
                $row['sources'] = $this->relevantStoredSources($row['sources'], $lastUserMessage, (string)$row['message']);
            }
        }
        unset($row);
        return $rows;
    }

    private function relevantStoredSources(array $sources, string $question, string $answer): array
    {
        $contextTerms = $this->terms($question . ' ' . $answer);
        foreach ($sources as $index => &$source) {
            $sourceTerms = $this->terms((string)($source['title'] ?? $source['source_title'] ?? '') . ' ' . (string)($source['section'] ?? ''));
            $source['_original_order'] = $index;
            $source['_display_score'] = isset($source['score']) ? (float)$source['score'] : (float)count(array_intersect($sourceTerms, $contextTerms));
        }
        unset($source);
        usort($sources, static function (array $a, array $b): int {
            return ($b['_display_score'] <=> $a['_display_score']) ?: ($a['_original_order'] <=> $b['_original_order']);
        });
        $hasPersistedScores = isset($sources[0]['score']);
        $topScore = (float)($sources[0]['_display_score'] ?? 0);
        $topItem = (int)($sources[0]['knowledge_item_id'] ?? $sources[0]['id'] ?? 0);
        $seen = [];
        $filtered = [];
        foreach ($sources as $index => $source) {
            $itemId = (int)($source['knowledge_item_id'] ?? $source['id'] ?? 0);
            $key = $itemId . '|' . mb_strtolower(trim((string)($source['section'] ?? '')));
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $score = (float)$source['_display_score'];
            $keep = $hasPersistedScores
                ? $score >= max(4.0, $topScore * ($itemId === $topItem ? .5 : .8))
                : ($index === 0 || $score > 0);
            unset($source['_original_order'], $source['_display_score']);
            if ($keep) $filtered[] = $source;
        }
        return $filtered;
    }

    private function terms(string $value): array
    {
        $parts = preg_split('/[^\pL\pN]+/u', mb_strtolower($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $stop = ['and','are','for','from','how','that','the','this','was','what','when','where','which','with','you','your'];
        return array_values(array_unique(array_filter($parts, static function (string $term) use ($stop): bool {
            return mb_strlen($term) > 2 && !in_array($term, $stop, true);
        })));
    }

    public function find(int $id): ?array
    {
        $row = $this->row('SELECT * FROM knowledge_chat_messages WHERE id = ' . $id);
        if ($row !== null) {
            $row['sources'] = \Plugin\KnowledgeAssistant\Core\Support\JsonColumn::decode($row['sources_json'] ?? '');
        }
        return $row;
    }

    public function history(int $conversationId, int $limit): array
    {
        $rows = $this->rows('SELECT role, message FROM knowledge_chat_messages WHERE conversation_id = ' . $conversationId . ' ORDER BY id DESC ' . sql_get_limit($limit, 0, true));
        return array_reverse($rows);
    }
}
