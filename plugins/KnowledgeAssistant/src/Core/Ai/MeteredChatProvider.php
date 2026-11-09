<?php

namespace Plugin\KnowledgeAssistant\Core\Ai;

/** A metered provider that can chat but not embed (for example Claude, when no other provider is set for embeddings). */
final class MeteredChatProvider extends MeteredChat
{
}
