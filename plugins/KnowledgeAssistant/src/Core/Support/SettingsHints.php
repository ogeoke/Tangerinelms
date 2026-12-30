<?php

namespace Plugin\KnowledgeAssistant\Core\Support;

/**
 * What each field of the settings screen is for and what to enter in it, and whether the field has to be filled in. The screen shows both next to the field's name:
 * a small badge (Required, Optional or Sometimes required) and a tip that opens on hover, focus or tap. Pure data: no database, no output.
 *
 * "Required" = the AI does not work without it. "Sometimes required" = only for certain providers or set-ups; the tip says which. "Optional" = the field has a working
 * default, so it can be left as it is (an empty box uses the default).
 */
final class SettingsHints
{
    public const REQUIRED = 'required';
    public const OPTIONAL = 'optional';
    public const SOMETIMES = 'sometimes';
    /** a field that cannot be changed: it has a tip and no badge */
    public const FIXED = '';

    /** @return array<string, array{0: string, 1: string}> the name of the field => [level, tip] */
    public static function all(): array
    {
        $r = self::REQUIRED;
        $o = self::OPTIONAL;
        $s = self::SOMETIMES;

        return [
            // At-risk reminders
            'atrisk_enabled' => [$o, Text::t('Lists learners likely to miss a course deadline. Choose Off to stop the daily check and the reminders.')],
            'atrisk_ai_wording' => [$o, Text::t('Lets an approver ask the AI to reword a reminder. The AI is not given the learner\'s name.')],
            'atrisk_high_days' => [$o, Text::t('Not started and this many days or fewer to the due date: high risk. Usually 3.')],
            'atrisk_medium_days' => [$o, Text::t('Not started and this many days or fewer to the due date: medium risk. Usually 7.')],
            'atrisk_watch_days' => [$o, Text::t('Not started and this many days or fewer to the due date: watch. Usually 14.')],
            'atrisk_repeat_days' => [$o, Text::t('How long after a reminder was sent or skipped it may be suggested again. Usually 7.')],
            'atrisk_overdue_limit_days' => [$o, Text::t('Very old overdue courses are left out of the list. Usually 90.')],
            // the switches, the provider and the key
            'ai_enabled' => [$o, Text::t('The main switch of every AI feature: the knowledge chat, the course help, the SCORM Builder and Admin Insights. It must be On for any of them to work. Choose Off to stop all of them at once.')],
            'enabled' => [$o, Text::t('Switches the chat over the Knowledge Repository and the courses on or off. The other AI features keep working when it is Off. Choose On or Off.')],
            'provider' => [$r, Text::t('The company whose AI answers (OpenAI, Claude, Gemini, Azure OpenAI, or another company in the list, such as a compatible or local model). Pick the company that gave you your key. If you change it, enter the key for the new company too.')],
            'api_key' => [$s, Text::t('The secret key your AI company gave you, so the site can use your account. Paste it once and save; it is never shown again. Leave it blank to keep the current key. Needed for every provider except a local model.')],
            'model' => [$r, Text::t('The name of the AI model that writes the answers, for example gpt-4.1-mini. Use a name your provider offers. A smaller model costs less and is faster. For Azure OpenAI, enter the name of your deployment.')],
            // where the AI runs
            'compatible_base_url' => [$s, Text::t('The web address of an OpenAI-compatible service or of a model you run yourself, for example http://localhost:11434/v1. Needed only for those providers. Leave it empty to use the usual address of the provider you chose.')],
            'azure_endpoint' => [$s, Text::t('The address of your Azure OpenAI resource, for example https://my-resource.openai.azure.com. Needed only when the provider is Azure OpenAI. Leave it empty otherwise.')],
            'azure_api_version' => [$o, Text::t('The Azure OpenAI version to call, for example 2024-10-21. Used only with Azure OpenAI. Leave it empty to use the built-in version.')],
            'compatible_timeout' => [$o, Text::t('How many seconds the site waits for the AI to answer before it gives up. Enter a number from 10 to 600. The usual value is 120. Slow local models may need more.')],
            'allow_private_endpoints' => [$s, Text::t('Lets the server call an address inside your own network, which a model running on your own computer needs. Choose On only if you use such a model. Only the platform administrator can change it.')],
            'streaming' => [$o, Text::t('On shows an answer word by word as it is written. Off shows the whole answer at once. Choose On or Off.')],
            // search by meaning
            'semantic_enabled' => [$o, Text::t('Finds knowledge that means the same thing even when the words differ, so answers are better. It needs an embeddings service (see this section). Choose On or Off.')],
            'embedding_provider' => [$o, Text::t('The company that turns texts into numbers for searching by meaning. Leave it as the provider above when that company can do it. Claude cannot, so with Claude choose another company here.')],
            'embedding_api_key' => [$s, Text::t('The key for the embeddings company, only when it is a different company from the provider above. Leave it blank to keep the current key; when no key is stored here, the key above is used.')],
            'embedding_model' => [$o, Text::t('The name of the embeddings model, for example text-embedding-3-small. Leave it empty to use the usual model of the company.')],
            'embedding_base_url' => [$o, Text::t('The web address of an embeddings service you run yourself. Leave it empty to use the usual address of the company.')],
            'embedding_dimensions' => [$o, Text::t('The size of the number lists used for searching by meaning, from 64 to 1536. The usual value is 256. Bigger lists can be a little more exact but use more space. Do not change it unless you know why: the search must be rebuilt afterwards.')],
            'semantic_floor' => [$o, Text::t('A number from 0 to 90. Passages that match a question less than this are ignored. The usual value is 25. Higher means fewer, closer matches.')],
            'semantic_ceiling' => [$o, Text::t('A number from 10 to 100. A passage that matches at least this much counts as a sure answer. The usual value is 60. It should be higher than the lowest match above.')],
            'semantic_max_chunks' => [$o, Text::t('The most passages the search compares for each question, from 100 to 100000. The usual value is 20000. Lower is faster on a big library, higher is more thorough.')],
            // pictures
            'image_api_key' => [$o, Text::t('The OpenAI key used to make pictures for course lessons. Leave it blank to keep the current key; when no key is stored here, the main key is used if the provider is OpenAI. Without an OpenAI key, lessons get no AI pictures.')],
            'image_model' => [$o, Text::t('The name of the picture model. Leave it empty to use the usual one, gpt-image-1.')],
            'image_quality' => [$o, Text::t('Low costs the least and is enough for a lesson banner. Medium and High look sharper but cost more for each picture. Choose one.')],
            'image_base_url' => [$o, Text::t('The web address of an OpenAI-compatible picture service. Leave it empty to use OpenAI itself.')],
            // privacy
            'privacy_url' => [$o, Text::t('A link to your privacy page, shown to learners next to the course help. Enter a full address starting with https://. Leave it empty to show no link.')],
            // answers
            'max_sources' => [$o, Text::t('The most knowledge items the AI reads for one answer, from 1 to 12. The usual value is 8. More gives richer answers but costs more.')],
            'max_tokens' => [$o, Text::t('The length limit of one answer, from 100 to 4000. About 100 tokens is 75 words. The usual value is 700. A bigger number allows longer answers and costs more.')],
            'history_limit' => [$o, Text::t('How many earlier messages of a chat the AI remembers when it answers, from 0 to 12. The usual value is 6. Use 0 to make every question stand alone.')],
            'show_sources' => [$o, Text::t('On shows learners which knowledge items an answer came from. Choose On or Off.')],
            'grounded_mode' => [self::FIXED, Text::t('The AI answers only from the Knowledge Repository, never from its general knowledge. This version supports only On, so it cannot be changed.')],
            'confidence_high' => [$o, Text::t('A number from 10 to 100. A knowledge item that scores at least this much is used for a direct answer. The usual value is 26. Higher is stricter.')],
            'confidence_medium' => [$o, Text::t('A number from 4 to 100. A score at least this high, but below the direct-answer score, gives a careful answer. The usual value is 14. Keep it lower than the direct-answer score.')],
            'confidence_related' => [$o, Text::t('A number from 1 to 100. A score at least this high, but below the careful-answer score, is only suggested as related reading. The usual value is 4.')],
            'related_limit' => [$o, Text::t('The most related knowledge items suggested below an answer, from 1 to 5. The usual value is 3.')],
            'follow_ups_enabled' => [$o, Text::t('On shows suggested next questions under an answer. Choose On or Off.')],
            'follow_up_limit' => [$o, Text::t('The most suggested next questions shown, from 1 to 3. The usual value is 3.')],
        ];
    }

    /** @return array{0: string, 1: string}|null [level, tip] of one field, or null when it has none */
    public static function for(string $field): ?array
    {
        return self::all()[$field] ?? null;
    }

    /** the words on the badge of a level */
    public static function badge(string $level): string
    {
        switch ($level) {
            case self::FIXED:
                return '';
            case self::REQUIRED:
                return Text::t('Required');
            case self::SOMETIMES:
                return Text::t('Sometimes required');
            default:
                return Text::t('Optional');
        }
    }
}
