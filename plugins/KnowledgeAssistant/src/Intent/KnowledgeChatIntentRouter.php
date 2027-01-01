<?php

namespace Plugin\KnowledgeAssistant\Intent;

final class KnowledgeChatIntentRouter
{
    public const GREETING = 'greeting';
    public const SMALL_TALK = 'small_talk';
    public const CAPABILITY = 'capability';
    public const LMS_INFO = 'lms_info';
    public const OUT_OF_SCOPE = 'out_of_scope';
    public const MY_LEARNING = 'my_learning';
    public const KNOWLEDGE_QUERY = 'knowledge_query';
    public const LMS_HELP = 'lms_help';

    public function classify(string $message): string
    {
        $text = $this->normalize($message);

        if (preg_match('/^(hi|hello|hey|howdy)( there| assistant)?$/u', $text)
            || preg_match('/^good (morning|afternoon|evening)$/u', $text)) {
            return self::GREETING;
        }

        if (preg_match('/^(thanks|thank you|thanks a lot|thank you very much|okay|ok|got it|great|that helped|bye|goodbye|see you)$/u', $text)) {
            return self::SMALL_TALK;
        }

        $capability = [
            'who are you', 'what are you', 'what can you do', 'what do you do',
            'how can you help', 'how can you help me', 'what can i ask',
            'what can i ask you', 'what questions can i ask', 'what questions can i ask you', 'what should i ask', 'what should i ask you',
            'what information can you provide', 'how do you work',
            'what is knowledge assistant', 'what is the knowledge assistant',
            'tell me about yourself', 'what is this',
        ];
        if (in_array($text, $capability, true)) {
            return self::CAPABILITY;
        }

        if (preg_match('/^(what is (this|the) lms|what is this learning (platform|management system)|what can i do (here|on this platform))$/u', $text)
            || preg_match('/^(where (are|is|can i find|do i find|can i see) (my )?(courses|course catalogue|catalogue|certificates|competences|curricula|messages|communications|knowledge repository)|how do i access my (courses|certificates|competences|curricula|messages))$/u', $text)
            || in_array($text, ['what is the knowledge repository', 'what is this lms', 'where is the knowledge repository'], true)) {
            return self::LMS_INFO;
        }

        // the learner's own courses, deadlines, progress and certificates
        if (\Plugin\KnowledgeAssistant\Learner\LearnerQuestionMatcher::match($message) !== null) {
            return self::MY_LEARNING;
        }

        // a problem using the platform, answered from the built-in guide
        if (\Plugin\KnowledgeAssistant\Lms\LmsHelpGuide::match($message) !== null) {
            return self::LMS_HELP;
        }

        if (preg_match('/^(who is the president of .+|who won the world cup|what is the weather|what is the weather .+|write me a poem|solve (this )?(calculus|math) problem)$/u', $text)) {
            return self::OUT_OF_SCOPE;
        }

        return self::KNOWLEDGE_QUERY;
    }

    public function normalize(string $message): string
    {
        $message = mb_strtolower(trim($message));
        $message = trim($message, " \t\n\r\0\x0B.!?,;:");
        return trim((string)preg_replace('/\s+/u', ' ', $message));
    }
}
