<?php

namespace Plugin\KnowledgeAssistant\Conversation;

use Plugin\KnowledgeAssistant\Intent\KnowledgeChatIntentRouter;

final class KnowledgeChatConversationResponder
{
    public function respond(string $intent, string $message): string
    {
        $normalized = (new KnowledgeChatIntentRouter())->normalize($message);

        if ($intent === KnowledgeChatIntentRouter::GREETING) {
            if (strpos($normalized, 'good morning') === 0) {
                return 'Good morning! You can ask me about information available in the Knowledge Repository or where to find common LMS features.';
            }
            if (strpos($normalized, 'good afternoon') === 0) {
                return 'Good afternoon! How can I help you today?';
            }
            if (strpos($normalized, 'good evening') === 0) {
                return 'Good evening! How can I help you today?';
            }
            return 'Hello! How can I help you today?';
        }

        if ($intent === KnowledgeChatIntentRouter::SMALL_TALK) {
            if (in_array($normalized, ['bye', 'goodbye', 'see you'], true)) {
                return "Goodbye! I'm here whenever you need help finding information in the Knowledge Repository.";
            }
            if (strpos($normalized, 'thank') === 0 || $normalized === 'that helped') {
                return "You're welcome! Let me know if you'd like help with anything else.";
            }
            return 'Glad to help. What would you like to know?';
        }

        if ($intent === KnowledgeChatIntentRouter::OUT_OF_SCOPE) {
            return "I can only help with your learning, this platform and the Knowledge Repository. Try asking which courses you have not completed, or what is due.";
        }

        return "I'm the Knowledge Assistant for this learning platform. I can help you find and understand guides, procedures, FAQs, products, policies, files, and other published information available to you in the Knowledge Repository. I can also tell you about your own courses, deadlines, progress, results and certificates, and help with problems using the platform. I cannot help with tests or quizzes.";
    }
}
