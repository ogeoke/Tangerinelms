<?php

namespace Plugin\KnowledgeAssistant\Retrieval;

final class KnowledgeChatQueryRewriter
{
    public function rewrite(string $question, array $context): array
    {
        $original = trim($question);
        if (!$this->isFollowUp($original)) return $this->result($original, $original);
        $previous = $this->lastUserQuestion($context);
        if ($previous === '') return $this->result($original, $original);
        $topic = $this->topic($previous);
        if ($topic === '') return $this->result($original, $original);
        $rewritten = $original;
        if (preg_match('/^can i do (that|this)(.*)$/iu', $original, $match)) {
            $action = $this->action($previous);
            if ($action !== '') $rewritten = rtrim('Can I ' . $action . ($match[2] !== '' ? ' ' . trim($match[2]) : ''), ' ?') . '?';
        } elseif (preg_match('/^how do i set (it|that|this) up\??$/iu', $original)) {
            $rewritten = 'How do I set up ' . $topic . '?';
        } elseif (preg_match('/^how many days do i get\??$/iu', $original)) {
            $rewritten = 'How many ' . $topic . ' days do I get?';
        } elseif (preg_match('/^(what|how) about (.+)$/iu', $original, $match)) {
            $rewritten = ucfirst(mb_strtolower($match[1])) . ' about ' . preg_replace('/\b(it|that|this)\b/iu', $topic, $match[2]);
            if (stripos($rewritten, $topic) === false) $rewritten .= ' for ' . $topic;
            $rewritten = rtrim($rewritten, ' ?') . '?';
        } elseif (preg_match('/^and (.+)$/iu', $original, $match)) {
            $rewritten = rtrim($match[1], ' ?') . ' for ' . $topic . '?';
        } else {
            $rewritten = preg_replace('/\b(it|that|this|there)\b/iu', $topic, $original);
        }
        $rewritten = trim((string)preg_replace('/\s+/u', ' ', $rewritten));
        return $this->result($original, $rewritten);
    }

    private function isFollowUp(string $question): bool
    {
        return (bool)preg_match('/\b(it|that|this|there)\b|^(what|how) about\b|^and\b|^how many days do i get/iu', $question);
    }

    private function lastUserQuestion(array $context): string
    {
        for ($i = count($context) - 1; $i >= 0; --$i) if (($context[$i]['role'] ?? '') === 'user') return trim((string)$context[$i]['message']);
        return '';
    }

    private function topic(string $question): string
    {
        $topic = preg_replace('/^(what is|what are|tell me about|how do i|how can i|can i)\s+/iu', '', trim($question));
        return trim((string)$topic, " \t\n\r\0\x0B?.!");
    }

    private function action(string $question): string
    {
        if (preg_match('/^(how do i|how can i|can i)\s+(.+?)[?.!]*$/iu', trim($question), $match)) return trim($match[2]);
        return '';
    }

    private function result(string $original, string $retrieval): array
    {
        return ['original_query' => $original, 'retrieval_query' => $retrieval, 'was_rewritten' => $retrieval !== $original];
    }
}
