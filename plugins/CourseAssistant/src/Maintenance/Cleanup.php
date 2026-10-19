<?php

namespace Plugin\CourseAssistant\Maintenance;

use Plugin\KnowledgeAssistant\Core\Maintenance\Cleanable;
use Plugin\CourseAssistant\Memory\ConversationMemory;

/** The scheduled cleanup of the Course Assistant (see the Knowledge AI Assistant's Maintenance\Cleanup): conversations past their days are deleted. */
class Cleanup implements Cleanable
{
    /** @return array what was deleted: messages */
    public function run(): array
    {
        return ['messages' => (new ConversationMemory())->purgeAll()];
    }
}
