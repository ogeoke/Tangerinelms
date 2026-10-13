<?php

namespace Plugin\AiCore\Ai;

use Plugin\AiCore\Support\Settings;
use Plugin\AiCore\Usage\UsageMeter;

/**
 * Gives an AI plugin the configured provider. Every AI plugin asks this factory, so the provider, the key and the model are
 * set in one place, and the provider it gets counts its usage and respects the site's monthly allowance.
 *
 * Only OpenAI is wired up. A new provider is a class that implements AiProviderInterface (and EmbeddingProviderInterface to
 * make embeddings) plus one line in create(); no AI plugin has to change.
 */
class ProviderFactory
{
    private $plugin;
    private $meter;

    /**
     * @param string $plugin the plugin asking, for the usage count (for example "knowledgeassistant")
     */
    public function __construct(string $plugin = 'aicore', ?UsageMeter $meter = null)
    {
        $this->plugin = $plugin;
        $this->meter = $meter ?: new UsageMeter();
    }

    public function create(): AiProviderInterface
    {
        if (!Settings::enabled()) {
            throw new AiException('The AI features are switched off.');
        }
        switch (Settings::provider()) {
            case 'openai':
                $provider = new OpenAiProvider(Settings::apiKey(), Settings::model());
                break;
            default:
                throw new AiException('Unsupported AI provider.');
        }

        return new MeteredProvider($provider, $this->meter, $this->plugin);
    }
}
