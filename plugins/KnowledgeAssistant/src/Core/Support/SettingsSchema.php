<?php

namespace Plugin\KnowledgeAssistant\Core\Support;

use Plugin\KnowledgeAssistant\Core\Ai\ProviderFactory;

/**
 * The AI settings that sit next to the provider, key and model on the Knowledge AI Assistant's settings screen: where they are listed, what each
 * one means in plain words, and what a value may be. The screen draws itself from this, and a value is checked here before it is saved.
 * Every setting is stored as knowledgeassistant_<name> (see Settings::key()).
 */
final class SettingsSchema
{
    /** settings only the platform's super administrator may change (they widen what the server may reach) */
    public const PLATFORM_ONLY = ['allow_private_endpoints'];

    /** settings that hold a secret: never shown again, an empty field keeps the stored value */
    public const SECRET = ['embedding_api_key', 'image_api_key'];

    /**
     * @return array<string, array{help:string, fields:array<string, array{type:string,label:string,help?:string,min?:int,max?:int,max_length?:int,options?:array<string,string>}>}>
     */
    public static function groups(): array
    {
        return self::pluginGroups() + [
            Text::t('Where the AI runs') => [
                'help' => Text::t('Only needed for some providers. Leave empty to use the usual address of the provider chosen above.'),
                'fields' => [
                    'compatible_base_url' => ['type' => 'url', 'label' => Text::t('Address of the service'), 'help' => Text::t('For OpenAI-compatible services and models you run yourself, for example http://localhost:11434/v1')],
                    'azure_endpoint' => ['type' => 'url', 'label' => Text::t('Azure OpenAI address'), 'help' => Text::t('The address of your Azure OpenAI resource. The model above is then the name of your deployment.')],
                    'azure_api_version' => ['type' => 'text', 'label' => Text::t('Azure OpenAI version'), 'max_length' => 20],
                    'compatible_timeout' => ['type' => 'int', 'label' => Text::t('Seconds to wait for an answer'), 'min' => 5, 'max' => 600],
                    'allow_private_endpoints' => ['type' => 'onoff', 'label' => Text::t('Allow a model on a private address'), 'help' => Text::t('Lets the server call an address inside your own network (a local model). Only the platform\'s super administrator can change this.')],
                    'streaming' => ['type' => 'onoff', 'label' => Text::t('Show answers as they are written')],
                ],
            ],
            Text::t('Search by meaning') => [
                'help' => Text::t('Finds text that means the same even when the words differ. Claude makes no embeddings, so with Claude choose another company here.'),
                'fields' => [
                    'semantic_enabled' => ['type' => 'onoff', 'label' => Text::t('Search by meaning')],
                    'embedding_provider' => ['type' => 'select', 'label' => Text::t('Company that makes the embeddings'), 'help' => Text::t('Empty = the provider above, when it can.'), 'options' => ['' => Text::t('The provider above'), 'openai' => 'OpenAI', 'gemini' => 'Google Gemini', 'azure_openai' => 'Azure OpenAI', 'ollama' => 'A local model (Ollama)']],
                    'embedding_api_key' => ['type' => 'password', 'label' => Text::t('Embeddings key'), 'help' => Text::t('Empty = the key above, when it is for the same company.')],
                    'embedding_model' => ['type' => 'text', 'label' => Text::t('Embeddings model'), 'max_length' => 80],
                    'embedding_base_url' => ['type' => 'url', 'label' => Text::t('Embeddings address')],
                    'embedding_dimensions' => ['type' => 'int', 'label' => Text::t('Size of the vectors'), 'min' => 64, 'max' => 1536],
                    'semantic_floor' => ['type' => 'int', 'label' => Text::t('Lowest match kept (0-100)'), 'min' => 0, 'max' => 90],
                    'semantic_ceiling' => ['type' => 'int', 'label' => Text::t('Match that counts as certain (0-100)'), 'min' => 0, 'max' => 100],
                    'semantic_max_chunks' => ['type' => 'int', 'label' => Text::t('Most passages compared'), 'min' => 50, 'max' => 200000],
                ],
            ],
            Text::t('Pictures') => [
                'help' => Text::t('AI pictures in new course lessons are made by OpenAI only. A Claude or Gemini key is never sent to OpenAI.'),
                'fields' => [
                    'image_api_key' => ['type' => 'password', 'label' => Text::t('Picture key (OpenAI)')],
                    'image_model' => ['type' => 'text', 'label' => Text::t('Picture model'), 'max_length' => 80],
                    'image_quality' => ['type' => 'select', 'label' => Text::t('Picture quality'), 'options' => ['low' => Text::t('Low (cheapest)'), 'medium' => Text::t('Medium'), 'high' => Text::t('High')]],
                    'image_base_url' => ['type' => 'url', 'label' => Text::t('Picture service address')],
                ],
            ],
            Text::t('Privacy') => [
                'help' => Text::t('Shown to learners next to the course help.'),
                'fields' => [
                    'privacy_url' => ['type' => 'url', 'label' => Text::t('Link to your privacy page')],
                ],
            ],
        ];
    }

    /** settings of AI plugins that have no screen of their own, shown while the plugin is active */
    private static function pluginGroups(): array
    {
        if (!class_exists('PluginManager', false) || !\PluginManager::is_plugin_active('AtRiskNudges')) {
            return [];
        }

        return [
            Text::t('At-risk reminders') => [
                'help' => Text::t('Learners likely to miss a course deadline are listed with a drafted reminder. Nothing is sent until it is approved.'),
                'fields' => [
                    'atrisk_enabled' => ['type' => 'onoff', 'label' => Text::t('At-risk reminders')],
                    'atrisk_ai_wording' => ['type' => 'onoff', 'label' => Text::t('Offer "Improve wording with AI"')],
                    'atrisk_high_days' => ['type' => 'int', 'label' => Text::t('High: not started, days left'), 'min' => 0, 'max' => 365],
                    'atrisk_medium_days' => ['type' => 'int', 'label' => Text::t('Medium: not started, days left'), 'min' => 0, 'max' => 365],
                    'atrisk_watch_days' => ['type' => 'int', 'label' => Text::t('Watch: not started, days left'), 'min' => 0, 'max' => 365],
                    'atrisk_repeat_days' => ['type' => 'int', 'label' => Text::t('Days before the same reminder is suggested again'), 'min' => 1, 'max' => 365],
                    'atrisk_overdue_limit_days' => ['type' => 'int', 'label' => Text::t('Leave out courses overdue by more than (days)'), 'min' => 0, 'max' => 999],
                ],
            ],
        ];
    }

    /** @return array<string, array> every field by name */
    public static function fields(): array
    {
        $all = [];
        foreach (self::groups() as $group) {
            $all += $group['fields'];
        }

        return $all;
    }

    /**
     * The value to save, or null when it is not acceptable (then nothing is saved for that setting).
     *
     * @param mixed $value
     */
    public static function sanitize(string $name, $value): ?string
    {
        $field = self::fields()[$name] ?? null;
        if ($field === null || !is_scalar($value)) {
            return null;
        }
        $value = trim((string)$value);
        switch ($field['type']) {
            case 'onoff':
                return in_array($value, ['on', 'off'], true) ? $value : null;
            case 'int':
                if ($value === '') {
                    return '';
                }

                return preg_match('/^\d{1,9}$/', $value) && (int)$value >= $field['min'] && (int)$value <= $field['max'] ? $value : null;
            case 'url':
                if ($value === '') {
                    return '';
                }

                return strlen($value) <= 255 && preg_match('#^https?://[^\s<>"\']+$#i', $value) ? $value : null;
            case 'select':
                return array_key_exists($value, $field['options']) ? $value : null;
            case 'password':
                return strlen($value) <= 255 && !preg_match('/[\x00-\x1f]/', $value) ? $value : null;
            default:
                return strlen($value) <= ($field['max_length'] ?? 255) && !preg_match('/[\x00-\x1f<>]/', $value) ? $value : null;
        }
    }

    /** the providers the chat can use, for the provider list (the engine's own list) */
    public static function providers(): array
    {
        return ProviderFactory::providers();
    }
}
