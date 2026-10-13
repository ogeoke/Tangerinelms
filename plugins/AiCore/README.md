# AI Core

The shared base of every AI plugin. It holds the things that must exist once, whatever AI features a site has:

| What | Where |
| --- | --- |
| The AI provider, API key and model, entered once | `Support/Settings`, `Ai/ProviderFactory`, `Ai/OpenAiProvider` |
| Usage counting per plugin and per tenant, and a monthly allowance | `Ai/MeteredProvider`, `Usage/UsageMeter` (table `aicore_usage`) |
| Embeddings (search by meaning): storage, comparing, ranking | `Embedding/EmbeddingStore`, `EmbeddingCodec`, `HybridRanker` (table `aicore_embeddings`) |
| A per-user rate limit for each AI feature | `Limit/RateLimiter` (table `aicore_rate_limits`) |
| Reading the text of docx, pdf, txt and csv files | `Text/FileTextExtractor` |

It has no screens and no routes. It is installed and switched on from the Plugin Manager; its settings are in the Plugin Manager too.

```
KnowledgeAssistant   CourseAssistant   CourseCreator (to come)
          \                 |                 /
                        AiCore
```

The AI plugins depend on AiCore, **never on each other**. AiCore depends on none of them (a test checks that no AiCore file names
another plugin). Activate AiCore first; the Plugin Manager enforces it, and will not deactivate or uninstall AiCore while an AI plugin
that needs it is active.

## Settings

| Setting | Default | Meaning |
| --- | --- | --- |
| `aicore_enabled` | on | master switch of every AI feature |
| `aicore_provider` | openai | the provider (only OpenAI is wired up) |
| `aicore_api_key` | | the API key |
| `aicore_model` | gpt-4.1-mini | the chat model |
| `aicore_embedding_model` | text-embedding-3-small | the model used for search by meaning |
| `aicore_embedding_dimensions` | 256 | size of an embedding (64-1536); smaller is cheaper and faster |
| `aicore_semantic_enabled` | on | search by meaning on or off |
| `aicore_semantic_floor`, `aicore_semantic_ceiling` | 25, 60 | similarity (percent) that counts as no match and as a full match |
| `aicore_semantic_max_chunks` | 20000 | most vectors compared per question |
| `aicore_monthly_token_limit` | 0 | tokens one site (the platform, or one tenant) may use per month; 0 = no limit |

**Nothing to enter twice.** A setting left empty here falls back to the same setting of the Knowledge Assistant
(`knowledgeassistant_provider`, `_api_key`, `_model`, ...), where the key was entered before AiCore existed. A site that already
runs the Knowledge Assistant keeps working; to move to AiCore, enter the key here. A value set here always wins.

## Usage and the monthly allowance

Every AI call made through `ProviderFactory` is counted: which plugin, chat or embedding, how many tokens, when, and for which
tenant. Never what was asked or answered. When a site has used `aicore_monthly_token_limit` tokens this calendar month, further calls
are refused with a clear message before they reach the provider (so nothing more is paid) and start again on the first of the month.
Tenants are counted apart: one tenant using its allowance does not stop another.
The limit is one value for all sites for now; a limit per tenant is a later step.

## For a developer writing an AI plugin

1. Declare AiCore in `manifest.xml` as a required dependency, and load it in your `Plugin::bootstrap()`:
   `require_once _plugins_ . '/AiCore/Plugin.php';`
2. Get the provider with `new \Plugin\AiCore\Ai\ProviderFactory('yourplugin')` and call `create()`. Never call OpenAI yourself: the
   factory is what counts the usage and enforces the allowance. It throws `AiException` when the AI is switched off, not configured
   or over its allowance; handle it and show a plain message.
3. For search by meaning, store with `EmbeddingStore`, compare with `EmbeddingCodec::cosine()`, turn a similarity into a score with
   `HybridRanker::semanticScore()`. Keep your own texts and your own tenant checks in your own tables.
4. Limit requests with `new \Plugin\AiCore\Limit\RateLimiter('yourplugin')`.
5. Never log the text of a question or an answer.
6. Add a provider by writing a class that implements `AiProviderInterface` (and `EmbeddingProviderInterface`) and one `case` in
   `ProviderFactory::create()`. No AI plugin has to change.

## Install

The PDF reader needs Composer: run `composer install` in `plugins/AiCore` (`smalot/pdfparser`). A site that already installed it in
`plugins/KnowledgeAssistant` keeps working from there.

## Upgrading a site that has the Knowledge Assistant 1.4

1. Deploy the code of all three plugins.
2. In the Plugin Manager: install and activate **AiCore** first (nothing to enter: the key and model already set in the Knowledge
   Assistant are used until AiCore has its own).
3. Then update the **Knowledge Assistant** (1.6.0). Then, if wanted, install and activate the **Course Assistant**.
4. In Knowledge AI Assistant, run **Rebuild index** (it now also makes the meaning-search data).

## Tests

Without a database or an AI provider:

    php plugins/AiCore/tests/aicore.php
