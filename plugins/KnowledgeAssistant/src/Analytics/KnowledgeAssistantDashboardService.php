<?php

namespace Plugin\KnowledgeAssistant\Analytics;

use Plugin\KnowledgeRepository\KnowledgeService;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatChunkRepository;
use Plugin\KnowledgeAssistant\Repository\SqlRepository;

final class KnowledgeAssistantDashboardService extends SqlRepository
{
    public function getDashboard(): array
    {
        $events = $this->knowledgeEvents();
        $confidence = ['high' => 0, 'medium' => 0, 'low' => 0, 'none' => 0];
        foreach ($events as $event) {
            $details = \Plugin\KnowledgeAssistant\Core\Support\JsonColumn::decode($event['details_json'] ?? '');
            $level = (string)($details['confidence']['level'] ?? '');
            if (isset($confidence[$level])) ++$confidence[$level];
        }

        $index = $this->indexHealth();
        $quality = $this->answerQuality($confidence);
        return [
            'summary' => [
                'indexed' => $index['indexed_items'],
                'questions' => $this->countWhere('knowledge_chat_messages', "role = 'user' AND conversation_id NOT IN (SELECT id FROM knowledge_chat_conversations WHERE course_id IS NOT NULL)"),
                'conversations' => $this->countWhere('knowledge_chat_conversations', 'course_id IS NULL'),
                'unanswered' => $this->countWhere('knowledge_chat_unanswered', "status IN ('open','reviewing')"),
                'helpful' => $quality['helpful'],
                'provider_errors' => $this->countWhere('knowledge_chat_events', "event_type = 'provider_error'"),
            ],
            'usage' => $this->usageTrend(30),
            'quality' => $quality,
            'confidence' => $confidence,
            'most_used' => $this->mostUsedKnowledge(5),
            'gaps' => $this->recentGaps(5),
            'index' => $index,
        ];
    }

    private function usageTrend(int $days): array
    {
        $start = new \DateTimeImmutable('today');
        $start = $start->modify('-' . ($days - 1) . ' days');
        $counts = [];
        foreach ($this->rows("SELECT created_at FROM knowledge_chat_messages WHERE role = 'user' AND created_at >= " . $this->q($start->format('Y-m-d 00:00:00')) . ' ORDER BY created_at ASC') as $row) {
            $key = substr((string)$row['created_at'], 0, 10);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        $result = [];
        for ($day = $start; count($result) < $days; $day = $day->modify('+1 day')) {
            $key = $day->format('Y-m-d');
            $result[] = ['date' => $key, 'label' => $day->format('M j'), 'count' => (int)($counts[$key] ?? 0)];
        }
        return $result;
    }

    private function answerQuality(array $confidence): array
    {
        $ratings = ['helpful' => 0, 'not_helpful' => 0];
        foreach ($this->rows('SELECT rating, COUNT(*) AS total FROM knowledge_chat_feedback GROUP BY rating') as $row) {
            if ((int)$row['rating'] > 0) $ratings['helpful'] += (int)$row['total'];
            elseif ((int)$row['rating'] < 0) $ratings['not_helpful'] += (int)$row['total'];
        }
        $ratings['unanswered'] = $confidence['low'] + $confidence['none'];
        $ratings['feedback_received'] = $ratings['helpful'] + $ratings['not_helpful'];
        $ratings['answers'] = $this->countWhere('knowledge_chat_messages', "role = 'assistant'");
        return $ratings;
    }

    private function knowledgeEvents(): array
    {
        return $this->rows("SELECT event_type, details_json FROM knowledge_chat_events WHERE event_type IN ('answered','unanswered')");
    }

    private function mostUsedKnowledge(int $limit): array
    {
        $usage = [];
        foreach ($this->rows("SELECT sources_json FROM knowledge_chat_messages WHERE role = 'assistant' AND sources_json IS NOT NULL") as $row) {
            $seen = [];
            foreach (\Plugin\KnowledgeAssistant\Core\Support\JsonColumn::decode($row['sources_json']) as $source) {
                $id = (int)($source['id'] ?? 0);
                if ($id <= 0 || isset($seen[$id])) continue;
                $seen[$id] = true;
                if (!isset($usage[$id])) $usage[$id] = ['id' => $id, 'title' => (string)($source['title'] ?? ('Knowledge #' . $id)), 'count' => 0];
                ++$usage[$id]['count'];
            }
        }
        usort($usage, static function (array $a, array $b): int { return $b['count'] <=> $a['count'] ?: strcasecmp($a['title'], $b['title']); });
        return array_slice($usage, 0, $limit);
    }

    private function recentGaps(int $limit): array
    {
        return $this->rows("SELECT sample_question, occurrence_count, last_confidence_level, last_seen_at, status FROM knowledge_chat_unanswered WHERE status IN ('open','reviewing') ORDER BY last_seen_at DESC, occurrence_count DESC " . sql_get_limit($limit, 0, true));
    }

    private function indexHealth(): array
    {
        $chunks = new KnowledgeChatChunkRepository();
        $stats = $chunks->stats();
        $files = 0; $extracted = 0; $failed = 0;
        foreach ($chunks->diagnostics(10000) as $item) {
            $files += (int)$item['file_count'];
            $extracted += (int)$item['extracted_files'];
            $failed += (int)$item['failed_files'];
        }
        $knowledge = KnowledgeService::getInstance();
        $expected = (int)($this->row('SELECT COUNT(*) AS total FROM knowledge_items ki WHERE ' . $knowledge->publicCondition('ki'))['total'] ?? 0);
        $healthy = (int)$stats['items'] === $expected && $extracted === $files && $failed === 0;
        return ['repository_items' => $expected, 'indexed_items' => (int)$stats['items'], 'chunks' => (int)$stats['chunks'], 'files' => $files, 'extracted_files' => $extracted, 'failed_files' => $failed, 'last_indexed' => $stats['last_indexed'], 'status' => $healthy ? 'Healthy' : 'Needs Attention'];
    }

    private function countWhere(string $table, string $where = '1=1'): int
    {
        return (int)($this->row('SELECT COUNT(*) AS total FROM ' . $table . ' WHERE ' . $where)['total'] ?? 0);
    }
}
