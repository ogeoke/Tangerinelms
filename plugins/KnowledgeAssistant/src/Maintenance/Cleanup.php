<?php

namespace Plugin\KnowledgeAssistant\Maintenance;

use Plugin\KnowledgeAssistant\Core\Maintenance\Cleanable;
use Plugin\KnowledgeAssistant\Course\Memory\ConversationMemory;

/** The scheduled cleanup of what the course help keeps: the learners' course conversations older than the days set (knowledgeassistant_course_memory_days). */
class Cleanup implements Cleanable
{
    public function run(): array
    {
        return ['messages' => (new ConversationMemory())->purgeAll()];
    }
}
