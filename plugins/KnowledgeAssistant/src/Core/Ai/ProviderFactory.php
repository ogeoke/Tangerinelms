<?php

namespace Plugin\KnowledgeAssistant\Core\Ai;

use Plugin\KnowledgeAssistant\Core\Support\Settings;
use Plugin\KnowledgeAssistant\Core\Usage\UsageMeter;

/**
 * Gives an AI plugin the configured provider. Every AI plugin asks this factory, so the provider, the key and the model are
 * set in one place, and the provider it gets counts its usage and respects the site's monthly allowance.
 *
 * OpenAI, Anthropic (Claude), Google Gemini and Azure OpenAI are wired up. A new provider is a class that implements
 * AiProviderInterface (and EmbeddingProviderInterface to make embeddings) plus one line in make() and one in providers(); no AI
 * plugin has to change.
 *
 * Claude makes no embeddings. A site that chats with Claude and wants search by meaning sets an embeddings provider
 * (knowledgeassistant_embedding_provider) and its key (knowledgeassistant_embedding_api_key); without them, the plugins get a provider that says it cannot
 * embed and fall back to search by words.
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

    /** @return string[] the providers a site can choose, by the name stored in the setting */
    public static function providers(): array
    {
        return ['openai' => 'OpenAI', 'anthropic' => 'Anthropic (Claude)', 'gemini' => 'Google Gemini', 'azure_openai' => 'Azure OpenAI'] + Presets::labels();
    }

    public function create(): AiProviderInterface
    {
        if (!Settings::enabled()) {
            throw new AiException('The AI features are switched off.');
        }
        $name = Settings::canonical(Settings::provider());
        $chat = $this->make($name, Settings::apiKey(), Settings::model(), false, $name);
        $embedder = $this->embedder($name, $chat);

        return $embedder !== null
            ? new MeteredProvider($chat, $this->meter, $this->plugin, $embedder)
            : new MeteredChatProvider($chat, $this->meter, $this->plugin);
    }

    /**
     * The picture maker, or null when the site has no way to make pictures (no OpenAI key, and no picture service address set). Pictures are
     * counted in the same monthly allowance as the rest.
     */
    public function createImages(): ?\Plugin\KnowledgeAssistant\Core\Image\ImageGeneratorInterface
    {
        if (!Settings::enabled()) {
            return null;
        }
        $generator = new \Plugin\KnowledgeAssistant\Core\Image\OpenAiImageGenerator(Settings::imageApiKey(), Settings::imageModel(), Settings::imageQuality(), Settings::imageBaseUrl(), Settings::allowPrivateEndpoints(), Settings::compatibleTimeout());

        return $generator->isConfigured() ? new \Plugin\KnowledgeAssistant\Core\Image\MeteredImages($generator, $this->meter, $this->plugin) : null;
    }

    /** @throws AiException for a provider that is not known */
    private function make(string $name, string $apiKey, string $model, bool $forEmbeddings = false, string $chatName = ''): AiProviderInterface
    {
        switch ($name) {
            case 'openai':
                return new OpenAiProvider($apiKey, $model);
            case 'anthropic':
                return new AnthropicProvider($apiKey, $model);
            case 'gemini':
                return new GeminiProvider($apiKey, $model);
            case 'azure_openai':
                return new AzureOpenAiProvider($apiKey, $model, Settings::azureEndpoint(), Settings::azureApiVersion());
        }
        if (Presets::has($name)) {
            return new OpenAiCompatibleProvider($name, $apiKey, $model, $this->baseUrl($name, $forEmbeddings, $chatName), Settings::allowPrivateEndpoints(), Settings::compatibleTimeout(), Settings::embeddingModelFor($name));
        }
        throw new AiException('Unsupported AI provider.');
    }

    /** where a compatible service or local model is: the address set for it, else the usual address of the chosen service */
    private function baseUrl(string $name, bool $forEmbeddings, string $chatName): string
    {
        if ($forEmbeddings) {
            if (Settings::embeddingBaseUrl() !== '') {
                return Settings::embeddingBaseUrl();
            }
            if ($name !== $chatName) {
                return Presets::url($name) ?: Settings::compatibleBaseUrl();
            }
        }

        return Settings::compatibleBaseUrl() ?: Presets::url($name);
    }

    /** true when the provider has an embeddings model to use (the compatible services have none until the site names one) */
    private function embeddingReady(string $name): bool
    {
        return Settings::canEmbed($name) && (!Presets::has($name) || Settings::embeddingModelFor($name) !== '');
    }

    /** the provider that makes the embeddings, or null when there is none that is ready */
    private function embedder(string $chatName, AiProviderInterface $chat): ?EmbeddingProviderInterface
    {
        $explicit = Settings::embeddingProvider();
        $key = Settings::embeddingApiKey();
        $chatCan = $chat instanceof EmbeddingProviderInterface && $this->embeddingReady($chatName);
        if ($explicit === '' && $key === '') {
            // nothing set for it: the chat provider, if it can
            return $chatCan ? $chat : null;
        }
        $name = $explicit !== '' ? $explicit : Settings::effectiveEmbeddingProvider();
        if (!$this->embeddingReady($name)) {
            return null;
        }
        if ($name === $chatName && $key === '') {
            return $chatCan ? $chat : null;
        }
        $provider = $this->make($name, $key !== '' ? $key : ($name === $chatName ? Settings::apiKey() : ''), $name === 'azure_openai' || Presets::has($name) ? Settings::embeddingModelFor($name) : '', true, $chatName);

        return $provider instanceof EmbeddingProviderInterface && $provider->isConfigured() ? $provider : null;
    }
}
