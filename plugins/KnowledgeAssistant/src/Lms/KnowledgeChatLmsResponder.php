<?php

namespace Plugin\KnowledgeAssistant\Lms;

use Plugin\KnowledgeAssistant\Intent\KnowledgeChatIntentRouter;

final class KnowledgeChatLmsResponder
{
    /** @var LmsAssistantContextProvider */
    private $context;

    public function __construct(?LmsAssistantContextProvider $context = null)
    {
        $this->context = $context ?: new LmsAssistantContextProvider();
    }

    public function respond(string $message): string
    {
        $text = (new KnowledgeChatIntentRouter())->normalize($message);
        $features = $this->context->availableFeatures();

        if (strpos($text, 'knowledge repository') !== false) {
            return "The Knowledge Repository is your organization's central library for published guides, procedures, FAQs, files, and other useful information available to you.";
        }

        $topic = $this->topic($text);
        if ($topic !== null) {
            if (!isset($features[$topic])) {
                return "I don't have enough verified information to confirm that this feature is available to your account.";
            }
            return 'You can open ' . $features[$topic]['label'] . ' from the main LMS navigation.';
        }

        $labels = array_values(array_unique(array_map(static function (array $feature): string {
            return $feature['label'];
        }, $features)));
        $answer = "You're using " . $this->context->platformName() . ", your organization's learning platform.";
        if ($labels) {
            $answer .= ' Features available from your navigation include ' . implode(', ', array_slice($labels, 0, 6)) . '.';
        }
        return $answer;
    }

    private function topic(string $text): ?string
    {
        foreach (['courses', 'catalogue', 'certificates', 'competences', 'curricula', 'messages'] as $topic) {
            if (strpos($text, rtrim($topic, 's')) !== false || strpos($text, $topic) !== false) {
                return $topic;
            }
        }
        return null;
    }
}
