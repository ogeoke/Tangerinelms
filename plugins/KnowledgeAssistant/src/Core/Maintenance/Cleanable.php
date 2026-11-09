<?php

namespace Plugin\KnowledgeAssistant\Core\Maintenance;

/**
 * An AI plugin that keeps something for a number of days says so by having the class Plugin\<Name>\Maintenance\Cleanup implement this: the Knowledge AI Assistant's scheduled
 * cleanup finds it (when the plugin is active) and runs it. run() deletes by age only, and returns what it deleted as counts.
 */
interface Cleanable
{
    /** @return array what was deleted: name => count */
    public function run(): array;
}
