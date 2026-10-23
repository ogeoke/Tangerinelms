<?php

namespace Plugin\KnowledgeAssistant\Suggestion;

use Plugin\KnowledgeRepository\KnowledgeService;
use Plugin\KnowledgeRepository\KnowledgeTenantScope;

final class KnowledgeChatSuggestionService
{
    private const CANDIDATE_POOL_SIZE = 80;

    /** @var KnowledgeService */
    private $knowledge;

    public function __construct(?KnowledgeService $knowledge = null)
    {
        $this->knowledge = $knowledge ?: KnowledgeService::getInstance();
    }

    /**
     * Return randomized prompts sourced only from Knowledge visible to the current user.
     *
     * @param object|int $currentUser
     * @return array<int, array{question:string, knowledge_item_id:int, source_type:string, faq_item_id:?int}>
     */
    public function getSuggestions($currentUser, int $limit): array
    {
        $userId = is_object($currentUser) && method_exists($currentUser, 'getIdSt')
            ? (int)$currentUser->getIdSt()
            : (int)$currentUser;
        if ($userId <= 0 || $limit <= 0) {
            return [];
        }

        return KnowledgeTenantScope::asUser($userId, function () use ($limit): array {
            return $this->suggestionsForViewer(min(20, $limit));
        });
    }

    private function suggestionsForViewer(int $limit): array
    {
        $visible = [];
        $seen = [];
        $faqs = [];
        $titles = [];

        $faqSql = 'SELECT kfi.id AS faq_item_id, kfi.question, ki.id AS knowledge_item_id '
            . 'FROM knowledge_faq_items kfi '
            . 'JOIN knowledge_contents kc ON kc.id = kfi.content_id '
            . 'JOIN knowledge_items ki ON ki.id = kc.knowledge_item_id '
            . 'WHERE ' . $this->knowledge->publicCondition('ki') . ' '
            . 'ORDER BY ki.updated_at DESC, kfi.id DESC '
            . sql_get_limit(self::CANDIDATE_POOL_SIZE, 0, true);
        $result = sql_query($faqSql);
        if ($result) {
            while ($row = sql_fetch_assoc($result)) {
                $question = $this->normalizeQuestion((string)$row['question']);
                $itemId = (int)$row['knowledge_item_id'];
                if ($question === '' || !$this->isVisible($itemId, $visible) || !$this->claim($question, $seen)) {
                    continue;
                }
                $faqs[] = [
                    'question' => $question,
                    'knowledge_item_id' => $itemId,
                    'source_type' => 'faq',
                    'faq_item_id' => (int)$row['faq_item_id'],
                ];
            }
        }

        shuffle($faqs);
        if (count($faqs) >= $limit) {
            return array_slice($faqs, 0, $limit);
        }

        $titleSql = 'SELECT ki.id AS knowledge_item_id, ki.title FROM knowledge_items ki '
            . 'WHERE ' . $this->knowledge->publicCondition('ki') . ' '
            . 'ORDER BY ki.updated_at DESC, ki.id DESC '
            . sql_get_limit(self::CANDIDATE_POOL_SIZE, 0, true);
        $result = sql_query($titleSql);
        if ($result) {
            while ($row = sql_fetch_assoc($result)) {
                $itemId = (int)$row['knowledge_item_id'];
                if (!$this->isVisible($itemId, $visible)) {
                    continue;
                }
                $question = $this->questionFromTitle((string)$row['title']);
                if ($question === '' || !$this->claim($question, $seen)) {
                    continue;
                }
                $titles[] = [
                    'question' => $question,
                    'knowledge_item_id' => $itemId,
                    'source_type' => 'title',
                    'faq_item_id' => null,
                ];
            }
        }

        shuffle($titles);
        return array_slice(array_merge($faqs, $titles), 0, $limit);
    }

    private function isVisible(int $itemId, array &$cache): bool
    {
        if (!array_key_exists($itemId, $cache)) {
            // This is the same final access-aware check used by repository display and chat retrieval.
            $cache[$itemId] = $this->knowledge->getVisibleItem($itemId, false) !== null;
        }
        return $cache[$itemId];
    }

    private function claim(string $question, array &$seen): bool
    {
        $key = mb_strtolower($question);
        if (isset($seen[$key])) {
            return false;
        }
        $seen[$key] = true;
        return true;
    }

    private function normalizeQuestion(string $question): string
    {
        return trim((string)preg_replace('/\s+/u', ' ', $question));
    }

    private function questionFromTitle(string $title): string
    {
        $title = $this->normalizeQuestion($title);
        if ($title === '') {
            return '';
        }
        if (preg_match('/\?$/u', $title)) {
            return $title;
        }
        if (preg_match('/\bpolicy$/iu', $title)) {
            return 'What does the ' . $title . ' say?';
        }
        if (preg_match('/\b(guide|manual|handbook)$/iu', $title)) {
            return 'How do I use the ' . $title . '?';
        }
        return 'Tell me about ' . $title;
    }
}
