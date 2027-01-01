<?php

namespace Plugin\KnowledgeAssistant\Conversation;

use Plugin\KnowledgeAssistant\Core\Ai\ProviderFactory;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatConversationRepository;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatMessageRepository;
use Plugin\KnowledgeAssistant\Retrieval\HybridKnowledgeRetriever;
use Plugin\KnowledgeAssistant\Retrieval\KnowledgeChatContextBuilder;
use Plugin\KnowledgeAssistant\Retrieval\KnowledgeChatQueryRewriter;
use Plugin\KnowledgeAssistant\Retrieval\KnowledgeRetrievalConfidenceEvaluator;
use Plugin\KnowledgeAssistant\Retrieval\KnowledgeRelatedFallbackService;
use Plugin\KnowledgeAssistant\Analytics\KnowledgeUnansweredQuestionService;
use Plugin\KnowledgeAssistant\Suggestion\KnowledgeChatFollowUpSuggestionService;
use Plugin\KnowledgeAssistant\Support\Settings;
use Plugin\KnowledgeAssistant\Intent\KnowledgeChatIntentRouter;
use Plugin\KnowledgeAssistant\Learner\LearnerAnswerComposer;
use Plugin\KnowledgeAssistant\Learner\LearnerDataProvider;
use Plugin\KnowledgeAssistant\Learner\Audience;
use Plugin\KnowledgeAssistant\Learner\StudyGuard;
use Plugin\KnowledgeAssistant\Lms\LmsHelpGuide;
use Plugin\KnowledgeAssistant\Learner\LearnerQuestionMatcher;
use Plugin\KnowledgeAssistant\Lms\KnowledgeChatLmsResponder;
use Plugin\KnowledgeAssistant\Support\KnowledgeChatTimestamp;

final class KnowledgeChatService
{
    private $conversations; private $messages; private $retriever; private $contextBuilder; private $providers; private $rateLimiter; private $intentRouter; private $conversationResponder; private $lmsResponder; private $queryRewriter; private $confidence; private $related; private $unanswered; private $followUps; private $learner;

    /** @var StudyGuard keeps test help out */
    private $studyGuard;

    public function __construct()
    {
        $this->conversations = new KnowledgeChatConversationRepository();
        $this->messages = new KnowledgeChatMessageRepository();
        $this->retriever = new HybridKnowledgeRetriever();
        $this->contextBuilder = new KnowledgeChatContextBuilder();
        $this->providers = new ProviderFactory('knowledgeassistant');
        $this->rateLimiter = new KnowledgeChatRateLimiter();
        $this->intentRouter = new KnowledgeChatIntentRouter();
        $this->conversationResponder = new KnowledgeChatConversationResponder();
        $this->lmsResponder = new KnowledgeChatLmsResponder();
        $this->queryRewriter = new KnowledgeChatQueryRewriter();
        $this->confidence = new KnowledgeRetrievalConfidenceEvaluator();
        $this->related = new KnowledgeRelatedFallbackService();
        $this->unanswered = new KnowledgeUnansweredQuestionService();
        $this->followUps = new KnowledgeChatFollowUpSuggestionService();
        $this->learner = new LearnerDataProvider();
        $this->studyGuard = new StudyGuard();
    }

    /**
     * @param callable|null $onDelta fn(string $text): mixed, given each piece of an AI answer as it is written (false = the reader has gone,
     *                               stop and keep what was written); answers that are not written by the AI come whole in the result
     */
    public function ask(int $userId, string $question, ?int $conversationId = null, ?callable $onDelta = null): array
    {
        if (!Settings::enabled()) throw new \RuntimeException('The Knowledge Assistant is currently unavailable.');
        $question = trim((string)preg_replace('/\s+/u', ' ', $question));
        if ($question === '') throw new \InvalidArgumentException('Please enter a question.');
        if (mb_strlen($question) > 2000) throw new \InvalidArgumentException('Your question is too long.');
        if (!$this->rateLimiter->consume($userId)) throw new \RuntimeException('Too many questions were sent. Please wait a moment and try again.');
        $intent = $this->intentRouter->classify($question);
        // the personal assistant can be switched off: such questions then go to the Knowledge Repository as before
        if ($intent === KnowledgeChatIntentRouter::MY_LEARNING && Settings::get('personal_enabled', 'on') === 'off') {
            $intent = KnowledgeChatIntentRouter::KNOWLEDGE_QUERY;
        }
        $isConversational = in_array($intent, [KnowledgeChatIntentRouter::GREETING, KnowledgeChatIntentRouter::SMALL_TALK], true);
        if ($conversationId) {
            $conversation = $this->conversations->owned($conversationId, $userId);
            if ($conversation === null) throw new \RuntimeException('Conversation not found.');
            if ($conversation['archived_at'] !== null) throw new \RuntimeException('This conversation is archived. Restore it before continuing.');
            if (!$isConversational && (string)$conversation['title'] === 'New Chat' && (int)($conversation['title_is_custom'] ?? 0) === 0) {
                $this->conversations->updateTitle($conversationId, $this->title($question));
            }
        } else {
            $conversationId = $this->conversations->create($userId, $isConversational ? 'New Chat' : $this->title($question));
        }
        $rewriteContext = $intent === KnowledgeChatIntentRouter::KNOWLEDGE_QUERY
            ? $this->messages->history($conversationId, 6)
            : [];
        $personalHistory = $intent === KnowledgeChatIntentRouter::MY_LEARNING ? $this->messages->history($conversationId, Settings::int('history_limit', 6, 0, 12)) : [];
        $userMessageId = $this->messages->add($conversationId, 'user', $question);

        // tests, quizzes and exams: never helped with, whatever else the question looks like
        $blocked = $isConversational ? null : $this->studyGuard->check($userId, $question);
        if ($blocked !== null) {
            return $this->saveDirectResponse($conversationId, $userId, $userMessageId, $blocked['message'], 'test_refused');
        }

        // running the platform is explained to administrators only
        if (!$isConversational && !Audience::allows($question)) {
            return $this->saveDirectResponse($conversationId, $userId, $userMessageId, Audience::refusal(), 'admin_only');
        }

        if ($intent === KnowledgeChatIntentRouter::LMS_HELP) {
            return $this->saveDirectResponse($conversationId, $userId, $userMessageId, LmsHelpGuide::answer((string)LmsHelpGuide::match($question)), $intent);
        }

        if ($intent === KnowledgeChatIntentRouter::MY_LEARNING) {
            return $this->answerAboutLearner($conversationId, $userId, $userMessageId, $question, $personalHistory, $onDelta);
        }

        if ($intent !== KnowledgeChatIntentRouter::KNOWLEDGE_QUERY) {
            $answer = $intent === KnowledgeChatIntentRouter::LMS_INFO
                ? $this->lmsResponder->respond($question)
                : $this->conversationResponder->respond($intent, $question);
            return $this->saveDirectResponse($conversationId, $userId, $userMessageId, $answer, $intent);
        }

        $rewrite = $this->queryRewriter->rewrite($question, $rewriteContext);
        $retrievalQuery = $rewrite['retrieval_query'];
        $limit = Settings::int('max_sources', 8, 1, 12);
        $ranked = $this->retriever->search($retrievalQuery, $userId, $limit * 2);
        $confidence = $this->confidence->evaluate($retrievalQuery, $ranked);
        if (in_array($confidence['level'], ['low', 'none'], true)) {
            $related = $this->related->fromRanked($ranked, Settings::int('related_limit', 3, 1, 5));
            $answer = $confidence['level'] === 'low' && $related
                ? "I couldn't find a strong enough match to answer confidently, but these Knowledge Repository items may help."
                : self::outOfScope();
            $messageId = $this->messages->add($conversationId, 'assistant', $answer, [], null, 'unanswered');
            $this->unanswered->record($question, $confidence, $ranked);
            $this->event('unanswered', $userId, $conversationId, ['question' => $question, 'retrieval_query' => $retrievalQuery, 'rewritten' => $rewrite['was_rewritten'], 'confidence' => $confidence]);
            $this->conversations->touch($conversationId);
            return $this->responsePayload('knowledge', $conversationId, $userId, $userMessageId, $messageId, $answer, [], $confidence['level'], $related, []) + ['mood' => 'sorry'];
        }
        $built = $this->contextBuilder->build($ranked, $limit);
        if ($built['context'] === '') {
            $answer = self::outOfScope();
            $messageId = $this->messages->add($conversationId, 'assistant', $answer, [], null, 'unanswered');
            $noneConfidence = array_merge($confidence, ['level' => 'none']);
            $this->unanswered->record($question, $noneConfidence, $ranked);
            $this->event('unanswered', $userId, $conversationId, ['question' => $question, 'retrieval_query' => $retrievalQuery, 'rewritten' => $rewrite['was_rewritten'], 'confidence' => $noneConfidence]);
            $this->conversations->touch($conversationId);
            return $this->responsePayload('knowledge', $conversationId, $userId, $userMessageId, $messageId, $answer, [], 'none', [], []) + ['mood' => 'sorry'];
        }
        $provider = $this->providers->create();
        if (!$provider->isConfigured()) throw new \RuntimeException('The Knowledge Assistant has not been configured yet.');
        $history = $this->messages->history($conversationId, Settings::int('history_limit', 6, 0, 12));
        $system = "You are the organization's Knowledge Repository Assistant. Answer using only the supplied Knowledge Repository context. Do not invent organizational facts, policies, procedures, requirements, contacts, dates, limits, or instructions. If context is insufficient, say so clearly. Use source titles naturally when useful. Keep responses practical and easy to understand. Refuse anything that is not about this organization, this learning platform or the repository content. Never help with a test, quiz or exam question and never give or hint at an answer to one." . Audience::instruction() . ($confidence['level'] === 'medium' ? " Begin with a cautious phrase such as 'Based on the available Knowledge Repository information'." : '') . "\n\nKNOWLEDGE REPOSITORY CONTEXT:\n" . $built['context'];
        $aiMessages = [['role' => 'system', 'content' => $system]];
        foreach ($history as $message) $aiMessages[] = ['role' => $message['role'], 'content' => $message['message']];
        $aiOptions = ['max_tokens' => Settings::int('max_tokens', 700, 100, 4000)];
        $response = $onDelta !== null ? $provider->streamResponse($aiMessages, $aiOptions, $onDelta) : $provider->generateResponse($aiMessages, $aiOptions);
        $sources = Settings::get('show_sources', 'on') === 'off' ? [] : $built['sources'];
        // an answer the reader stopped is kept as far as it got, marked as stopped, with no follow-up suggestions
        $followUps = $response->stopped || Settings::get('follow_ups_enabled', 'on') === 'off' ? [] : $this->followUps->getSuggestions($ranked, $question, Settings::int('follow_up_limit', 3, 1, 3));
        $messageId = $this->messages->add($conversationId, 'assistant', $response->text, $sources, $response->tokenUsage, $response->stopped ? 'stopped' : 'answered');
        $this->conversations->touch($conversationId);
        $this->event('answered', $userId, $conversationId, ['sources' => count($sources), 'chunks' => $built['chunks'], 'retrieval_query' => $retrievalQuery, 'rewritten' => $rewrite['was_rewritten'], 'confidence' => $confidence]);
        return $this->responsePayload('knowledge', $conversationId, $userId, $userMessageId, $messageId, $response->text, $sources, $confidence['level'], [], $followUps);
    }

    /**
     * An answer from the Knowledge Repository alone, for a question asked somewhere else: the help inside a course asks it when the course itself has
     * nothing for the question. Nothing is kept here (the caller keeps the conversation). The learner sees only what they may see in the repository.
     *
     * @param array[] $history earlier exchanges, role and content, oldest first
     *
     * @return array|null answer, sources, confidence; null when the repository is not there or has nothing good enough for the question
     */
    public function answerFromRepository(int $userId, string $question, array $history = [], ?callable $onDelta = null): ?array
    {
        if (!Settings::enabled() || !\Plugin\KnowledgeAssistant\Plugin::repositoryAvailable()
            || (function_exists('checkPerm') && !checkPerm('view', true, 'knowledgeassistant'))) {
            return null;
        }
        $context = array_map(static function (array $m): array {
            return ['role' => (string)($m['role'] ?? 'user'), 'message' => (string)($m['content'] ?? $m['message'] ?? '')];
        }, array_slice($history, -6));
        $rewrite = $this->queryRewriter->rewrite($question, $context);
        $retrievalQuery = $rewrite['retrieval_query'];
        $limit = Settings::int('max_sources', 8, 1, 12);
        $ranked = $this->retriever->search($retrievalQuery, $userId, $limit * 2);
        $confidence = $this->confidence->evaluate($retrievalQuery, $ranked);
        if (in_array($confidence['level'], ['low', 'none'], true)) {
            return null;
        }
        $built = $this->contextBuilder->build($ranked, $limit);
        if ($built['context'] === '') {
            return null;
        }
        $provider = $this->providers->create();
        if (!$provider->isConfigured()) {
            return null;
        }
        $system = "You are the organization's Knowledge Repository Assistant. Answer using only the supplied Knowledge Repository context. Do not invent organizational facts, policies, procedures, requirements, contacts, dates, limits, or instructions. If context is insufficient, say so clearly. Use source titles naturally when useful. Keep responses practical and easy to understand. Refuse anything that is not about this organization, this learning platform or the repository content. Never help with a test, quiz or exam question and never give or hint at an answer to one." . Audience::instruction() . ($confidence['level'] === 'medium' ? " Begin with a cautious phrase such as 'Based on the available Knowledge Repository information'." : '') . "\n\nKNOWLEDGE REPOSITORY CONTEXT:\n" . $built['context'];
        $aiMessages = [['role' => 'system', 'content' => $system]];
        foreach ($context as $message) {
            $aiMessages[] = ['role' => $message['role'], 'content' => $message['message']];
        }
        $aiMessages[] = ['role' => 'user', 'content' => $question];
        $aiOptions = ['max_tokens' => Settings::int('max_tokens', 700, 100, 4000)];
        $response = $onDelta !== null ? $provider->streamResponse($aiMessages, $aiOptions, $onDelta) : $provider->generateResponse($aiMessages, $aiOptions);

        return ['answer' => $response->text, 'sources' => Settings::get('show_sources', 'on') === 'off' ? [] : $built['sources'], 'confidence' => $confidence['level']];
    }

    /**
     * Questions about the learner's own courses, deadlines, progress and certificates. The facts come from the learner's
     * own LMS data (never from the request); the AI, when configured, only words them. Without the AI, or if it fails,
     * the plain answer is given.
     */
    private function answerAboutLearner(int $conversationId, int $userId, int $userMessageId, string $question, array $history, ?callable $onDelta = null): array
    {
        $snapshot = $this->learner->snapshot($userId);
        $topic = LearnerQuestionMatcher::match($question);
        $composed = LearnerAnswerComposer::compose($snapshot, $topic);
        $text = $composed['text'];
        $tokens = null;
        $usedAi = false;
        if ($composed['has_data'] && Settings::get('personal_use_ai', 'on') !== 'off') {
            try {
                $provider = $this->providers->create();
                if ($provider->isConfigured()) {
                    $aiMessages = [['role' => 'system', 'content' => LearnerAnswerComposer::systemPrompt(LearnerAnswerComposer::dataBlock($snapshot))]];
                    foreach ($history as $message) $aiMessages[] = ['role' => $message['role'], 'content' => $message['message']];
                    $aiMessages[] = ['role' => 'user', 'content' => $question];
                    $aiOptions = ['max_tokens' => Settings::int('max_tokens', 700, 100, 4000)];
                    $response = $onDelta !== null ? $provider->streamResponse($aiMessages, $aiOptions, $onDelta) : $provider->generateResponse($aiMessages, $aiOptions);
                    $text = $response->text;
                    $tokens = $response->tokenUsage;
                    $usedAi = true;
                }
            } catch (\Throwable $e) {
                // keep the plain answer
            }
        }
        $messageId = $this->messages->add($conversationId, 'assistant', $text, $composed['sources'], $tokens, 'learner');
        $this->conversations->touch($conversationId);
        $this->event('learner', $userId, $conversationId, ['topic' => $topic, 'ai' => $usedAi, 'courses' => $snapshot['summary']['total']]);

        return $this->responsePayload('learner', $conversationId, $userId, $userMessageId, $messageId, $text, $composed['sources'], null, [], []);
    }

    private static function outOfScope(): string
    {
        return \Plugin\KnowledgeAssistant\Core\Support\Text::t('I could not find that. I can only help with your learning record, problems using this platform and information in the Knowledge Repository.', [], 'knowledgeassistant');
    }

    private function saveDirectResponse(int $conversationId, int $userId, int $userMessageId, string $answer, string $intent): array
    {
        $messageId = $this->messages->add($conversationId, 'assistant', $answer, [], null, $intent);
        $this->conversations->touch($conversationId);
        $this->event($intent, $userId, $conversationId, []);
        // how Tari should act while saying it (the popup chat shows her gesture)
        $moods = ['test_refused' => 'no', 'admin_only' => 'no', KnowledgeChatIntentRouter::OUT_OF_SCOPE => 'no', KnowledgeChatIntentRouter::GREETING => 'hello', KnowledgeChatIntentRouter::SMALL_TALK => 'thumbsup'];
        $payload = $this->responsePayload($intent === KnowledgeChatIntentRouter::LMS_INFO ? 'lms_info' : 'conversation', $conversationId, $userId, $userMessageId, $messageId, $answer, []);
        return isset($moods[$intent]) ? $payload + ['mood' => $moods[$intent]] : $payload;
    }

    private function responsePayload(string $type, int $conversationId, int $userId, int $userMessageId, int $assistantMessageId, string $answer, array $sources, ?string $confidence = null, array $related = [], array $followUps = []): array
    {
        return [
            'type' => $type,
            'conversation_id' => $conversationId,
            'conversation_title' => $this->conversationTitle($conversationId, $userId),
            'message_id' => $assistantMessageId,
            'answer' => $answer,
            'sources' => $sources,
            'confidence' => $confidence,
            'related' => $related,
            'follow_ups' => $followUps,
            'user_message' => $this->messagePayload($userMessageId),
            'assistant_message' => $this->messagePayload($assistantMessageId),
        ];
    }

    private function messagePayload(int $messageId): array
    {
        $message = $this->messages->find($messageId) ?: [];
        return array_merge([
            'id' => $messageId,
            'role' => (string)($message['role'] ?? ''),
            'message' => (string)($message['message'] ?? ''),
            'sources' => $message['sources'] ?? [],
        ], KnowledgeChatTimestamp::format((string)($message['created_at'] ?? '')));
    }

    private function conversationTitle(int $conversationId, int $userId): string
    {
        $conversation = $this->conversations->owned($conversationId, $userId);
        return (string)($conversation['title'] ?? 'New Chat');
    }

    private function title(string $question): string
    {
        return mb_strlen($question) > 80 ? rtrim(mb_substr($question, 0, 77)) . '…' : $question;
    }

    private function event(string $type, int $userId, int $conversationId, array $details): void
    {
        sql_query("INSERT INTO knowledge_chat_events (event_type, user_id, conversation_id, details_json, created_at) VALUES ('" . sql_escape_string($type) . "', " . $userId . ', ' . $conversationId . ", '" . sql_escape_string(json_encode($details)) . "', " . sql_get_current_date() . ')');
    }
}
