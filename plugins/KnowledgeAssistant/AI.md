# The AI engine of the Knowledge AI Assistant

(Until version 2.0 this was a plugin of its own, **the Knowledge AI Assistant**. It is now part of the Knowledge AI Assistant: one plugin, one settings screen. The table names `aicore_*` and the audit event names `aicore.*` kept their names so that nothing stored had to move.)

The AI engine every AI feature uses: the Knowledge chat, the course help, the Course Creator and Admin Insights. It holds the things that must exist once:

| What | Where |
| --- | --- |
| The AI provider, API key and model, entered once | `Support/Settings`, `Ai/ProviderFactory`, `Ai/OpenAiProvider`, `Ai/AnthropicProvider`, `Ai/GeminiProvider`, `Ai/AzureOpenAiProvider`, `Ai/OpenAiCompatibleProvider`, `Ai/Presets`, `Ai/EndpointGuard` |
| Answers shown as they are written | `Ai/StreamingProviderInterface`, `Ai/StreamReader`, `Ai/SseParser`, `Ai/ThinkStripper`, `Stream/SseEmitter` |
| Usage counting per plugin and per tenant, and a monthly allowance | `Ai/MeteredProvider`, `Usage/UsageMeter` (table `aicore_usage`) |
| Embeddings (search by meaning): storage, comparing, ranking | `Embedding/EmbeddingStore`, `EmbeddingCodec`, `HybridRanker` (table `aicore_embeddings`) |
| A per-user rate limit for each AI feature | `Limit/RateLimiter` (table `aicore_rate_limits`) |
| Reading the text of docx, pdf, txt and csv files | `Text/FileTextExtractor` |

Its settings are on the Knowledge AI Assistant's **Settings** tab (provider, key, model, where the AI runs, search by meaning, pictures, privacy link). Its one other screen, **Usage and limits**, is a tab of the same administration, for the platform's super administrator only; see "Usage and the monthly allowance". The code is in `src/Core/`.

```
Knowledge AI Assistant  (engine in src/Core, course help in src/Course)
        ^                ^
  CourseCreator     AdminInsights
```

Course Creator and Admin Insights depend on the Knowledge AI Assistant (it must be active first; the Plugin Manager enforces it) and **never on each other**. The engine depends on none of them (a test checks that no file of `src/Core` names another plugin).

## Settings

| Setting | Default | Meaning |
| --- | --- | --- |
| `knowledgeassistant_ai_enabled` | on | master switch of every AI feature |
| `knowledgeassistant_provider` | openai | the provider: `openai`, `anthropic` (Claude), `gemini`, `azure_openai`, or an OpenAI-compatible one: `ollama`, `openai_compatible`, `groq`, `mistral`, `together`, `deepseek`, `openrouter` |
| `knowledgeassistant_api_key` | | the API key |
| `knowledgeassistant_model` | by provider | the chat model. Defaults: `gpt-4.1-mini` (OpenAI), `claude-haiku-5-5` (Claude), `gemini-2.5-flash` (Gemini). Azure OpenAI has none: enter the name of your chat deployment |
| `knowledgeassistant_embedding_provider` | | who makes the embeddings when it is not the chat provider (`openai`, `gemini`, `azure_openai`). Needed for search by meaning with Claude |
| `knowledgeassistant_embedding_api_key` | | the key of that embeddings provider (empty = the chat key, when it is the same provider) |
| `knowledgeassistant_embedding_model` | by provider | the model used for search by meaning. Defaults: `text-embedding-3-small` (OpenAI, Azure), `gemini-embedding-001` (Gemini). For Azure, the name of your embeddings deployment |
| `knowledgeassistant_embedding_dimensions` | 256 | size of an embedding (64-1536); smaller is cheaper and faster |
| `knowledgeassistant_semantic_enabled` | on | search by meaning on or off |
| `knowledgeassistant_semantic_floor`, `knowledgeassistant_semantic_ceiling` | 25, 60 | similarity (percent) that counts as no match and as a full match |
| `knowledgeassistant_semantic_max_chunks` | 20000 | most vectors compared per question |
| `knowledgeassistant_monthly_token_limit` | 0 | tokens one site (the platform, or one tenant) may use per month; 0 = no limit |
| `knowledgeassistant_compatible_base_url` | | OpenAI-compatible services and local models: the address (for example `http://gpu-box:11434/v1`). Empty = the usual address of the chosen service; the generic `openai_compatible` has none, so it must be set |
| `knowledgeassistant_embedding_base_url` | | the address of the embeddings service, when it is an OpenAI-compatible one and not the chat service |
| `knowledgeassistant_compatible_timeout` | 120 | seconds an OpenAI-compatible service or local model may take to answer (10-600): a local model can be slow |
| `knowledgeassistant_streaming` | on | answers appear as they are written (see "Streaming"); off = the whole answer at once |
| `knowledgeassistant_allow_private_endpoints` | off | **platform administrator only.** Lets the server call addresses on a private network (a local model). See "Local models" below |
| `knowledgeassistant_azure_endpoint` | | Azure OpenAI only: the address of your resource, for example `https://my-resource.openai.azure.com`. Anything that is not an Azure address is refused, so the key can never be sent elsewhere |
| `knowledgeassistant_azure_api_version` | 2024-10-21 | Azure OpenAI only: the API version |

**Nothing to enter twice.** A setting left empty here falls back to the same setting of the Knowledge Assistant
(`knowledgeassistant_provider`, `_api_key`, `_model`, ...), where the key was entered before the Knowledge AI Assistant existed. A site that already
runs the Knowledge Assistant keeps working; to move to the Knowledge AI Assistant, enter the key here. A value set here always wins.

## Providers

| Provider | Chat | Embeddings | Notes |
| --- | --- | --- | --- |
| OpenAI (`openai`) | yes | yes | |
| Anthropic, Claude (`anthropic`) | yes | **no** | Claude has no embeddings. For search by meaning set `knowledgeassistant_embedding_provider` (and its key); with none set, the plugins search by words |
| Google Gemini (`gemini`) | yes | yes | The key goes in a header, not in the address. Embeddings are asked for in batches of 100 and cut to the size set |
| OpenAI-compatible services | yes | if the service has them | One class, `OpenAiCompatibleProvider`, for every service that speaks the OpenAI format. The model name is always entered (there is no default). The key is optional (a local model has none) |
| &nbsp;&nbsp;`ollama` | yes | yes (`nomic-embed-text`) | A model on your own machine, usual address `http://localhost:11434/v1`. Needs private endpoints allowed |
| &nbsp;&nbsp;`openai_compatible` | yes | yes, name the model | LM Studio, vLLM, llama.cpp and the like. No usual address: set `knowledgeassistant_compatible_base_url` |
| &nbsp;&nbsp;`groq`, `deepseek` | yes | no | Hosted. Usual addresses are built in and can be replaced in the settings |
| &nbsp;&nbsp;`mistral` | yes | yes (`mistral-embed`) | Hosted |
| &nbsp;&nbsp;`together`, `openrouter` | yes | yes, name the embeddings model | Hosted |
| Azure OpenAI (`azure_openai`) | yes | yes | Your own Azure resource: set the address, the key, and the **deployment names** as the models. Name the embeddings deployment after its model (it must contain `embedding-3` to be asked for short vectors) |

Claude is called without a temperature or thinking setting (the current models fix or refuse them) and only its text blocks are
read as the answer. Gemini and Claude leave room for the model's own thinking on top of the answer asked for.

**A new provider** is a class that extends `Ai/HttpProvider` (the request, the reading of the answer, the error code and message) and
implements `EmbeddingProviderInterface` if it can embed, plus one line in `ProviderFactory::make()` and one in `providers()`.
No AI plugin has to change. All network calls go through `Ai/Http`, which tests replace, so no test ever reaches a provider.

**Switching provider** leaves model names behind: a model name that belongs to OpenAI (`gpt-…`, `o3`, `text-embedding-3…`) left in
the settings is ignored for Claude and Gemini, which then use their own default. Embeddings are kept per model name, so after a
switch to a different embeddings model the index is built again, and search by words works meanwhile.

## Streaming

The Knowledge Assistant (the floating widget and the full page) and the course help (a question or a summary) show the answer
as it is written, instead of after a wait. A quiz is not streamed (it is data, not text), and neither are the one-shot structured
answers of Admin Insights and the Course Creator. The mobile API (`api.knowledge-ai.php`) is unchanged.

**How it works.** The browser asks with `stream=1`. The server calls the provider with `streamResponse()` (every provider streams:
OpenAI, Azure OpenAI, Claude, Gemini and the compatible services), reads the provider's events with `Ai/SseParser`, and sends each piece
to the browser as a server-sent event (`Stream/SseEmitter`): `delta` events with the text, then one `done` event with exactly the JSON
the ordinary answer has (sources, follow-up questions, message id), or an `error` event. The page shows the pieces as they come and then
replaces them with the finished answer, so what is on screen at the end is always what was saved. A provider that cannot stream
gives its whole answer as one piece.

- **An error before the first piece is an ordinary error** (status 422, 409, 503, with JSON), whether or not a stream was asked for.
  An error in the middle is an `error` event, and nothing half-written is saved: the question stays in the conversation.
- **If the reader goes away** (the page is closed), the provider call is stopped, what was written is saved with the status `stopped`
  and no follow-up questions, and the tokens used are counted.
- **Tokens** are counted once per answer, after it, from the provider's own count when it gives one (estimated from the text
  otherwise), per tenant, against the monthly allowance. An answer over the allowance is not started.
- **The thinking** that local reasoning models write into their answer (`<think>...</think>`) is removed as the answer arrives.
- **Switching it off:** `knowledgeassistant_streaming` = off. The browser then gets the whole answer as before.
- **The session** is saved and released when the stream starts, so a long answer does not hold up the user's other requests.

**Servers and proxies.** The stream is sent with `Cache-Control: no-cache, no-transform` and `X-Accel-Buffering: no`, compression is
turned off for it, and a first padded comment line starts a proxy that buffers. Some setups still buffer the whole reply (a reverse
proxy with `proxy_buffering on`, `mod_deflate`, some CDNs); the answer then simply appears at the end, as it did before streaming,
and nothing breaks. For nginx in front of PHP-FPM: `proxy_buffering off;` (or `fastcgi_buffering off;`) for these two addresses.

## Local models and your own servers

An OpenAI-compatible address is typed in by an administrator and then called by the server, from the server's own place on the
network. So it is checked (`Ai/EndpointGuard`) before anything is sent, and the call is pinned to the address that was checked:

- A service on the internet must be reached over **https**.
- **Cloud metadata and link-local addresses are never allowed** (`169.254.x.x`, `fe80::`, `100.100.100.200`, `fd00:ec2::254` ...), nor
  addresses with a user name, a query or a fragment.
- **Private addresses** (`localhost`, `10.x`, `172.16-31.x`, `192.168.x`, `fc00::/7`, and names that resolve to them) are refused
  unless the platform administrator switches on `knowledgeassistant_allow_private_endpoints`. Then they may use plain http. Leave it off on a
  shared multi-tenant installation unless every administrator who can edit these settings is trusted with the server's network.
- A name is resolved here and every address it answers with is checked; one private address among the answers is enough to refuse it.
- The key is only ever sent to the address in the setting. A key left in the old Knowledge Assistant settings is never used with a
  different provider than the one it was entered for.

Things to know about local models: they can be slow (raise `knowledgeassistant_compatible_timeout`; the connection test waits up to two minutes
for a model to load); a reasoning model's `<think>...</think>` text is removed from the answer; embeddings are asked for in batches of
64 without a size, so the vectors have the size the model gives (compared by angle, any size works). The first call of the day to a
local model that has been unloaded is the slow one.

## Privacy

What the AI features send to an AI company, what the LMS keeps, who can see it, and for how long are in [PRIVACY.md](PRIVACY.md), with a notice to adapt, a checklist for the agreement with the AI company, and what to do when someone asks about their data. Read it before the first use.

## Usage and the monthly allowance

Every AI call made through `ProviderFactory` is counted: which plugin, chat or embedding, how many tokens, when, and for which
tenant. Never what was asked or answered. When a site has used `knowledgeassistant_monthly_token_limit` tokens this calendar month, further calls
are refused with a clear message before they reach the provider (so nothing more is paid) and start again on the first of the month.
Tenants are counted apart: one tenant using its allowance does not stop another.
Each site has its own allowance, **and only the platform's super administrator decides it** (see "Allowances", below).

### Allowances, money and alerts (version 1.7)

On the AI usage and limits screen (super administrator only):

- **One allowance for the platform and one for each tenant.** The platform's is `knowledgeassistant_monthly_token_limit`. A tenant's is set in the table of tenants (an empty box means it follows the default), and a **default for every tenant** is set under it. They are kept in `aicore_tenant_limits`, not in the tenant's own settings, so **a tenant administrator cannot raise its own allowance**. Every site is counted on its own: a tenant that uses its allowance does not stop another. 0 means no limit. While the platform has set neither an allowance for a tenant nor a default, a tenant's own the Knowledge AI Assistant setting applies, as it did before; the screen says so ("not set by the platform").
- **Alerts.** When a site's use passes **80%** and when it reaches **100%** (its AI features then pause until the 1st), the platform is told once for that month: an audit event (`aicore.allowance_warning`, `aicore.allowance_reached`) and, if you typed addresses (up to 5) under "Prices and alerts", an e-mail with the site, the figures and the day the count restarts. A notice that cannot be e-mailed never stops the AI call.
- **Money.** Type what a million tokens cost you for text, pictures and embeddings (they are priced very differently) and the screen shows an estimate next to the tokens, for the platform, each feature and each tenant. It is an estimate: the invoice of your AI provider decides. With no price set, no money is shown.
- **Learners.** The course help limits each learner (5 questions a minute, 30 an hour, 100 a day by default; `knowledgeassistant_course_per_minute`, `_per_hour`, `_per_day`).

### The AI usage and limits screen (version 1.4)

Menu: Admin Area > Contents > "AI Usage And Limits" (`index.php?r=adm/knowledgeusage/usage`; the entry is added by the plugin when it is installed, activated or updated, and only the super administrator's role gets it). The screen is also the **Usage and limits** tab of the Knowledge AI Assistant's administration. **Only the platform's super administrator** (the god administrator, on the platform site) can open it or its menu entry: any other administrator, and the god administrator of a tenant, get "Access denied" (`Usage\UsageAccess`). It shows, in **tokens only**:

- this month's use of the platform, against its monthly allowance (a bar, the percentage, last month, the day the count restarts, a warning from 80% and a notice when the AI is paused);
- the use by feature (Knowledge Assistant, course help, Course Creator, Admin Insights, recommendations), with calls and share;
- the use for each of the last 30 days;
- the use of every tenant this month, each one a link to that tenant's own figures (the same page with `&tenant=N`);
- a form for the platform's monthly allowance (0 = no limit). The change is a POST with a session token, checked as a whole number from 0 to 2,000,000,000, written to the platform's setting row only (a tenant's own row is never touched), and audited as `aicore.limit_changed` with the old and new number.

Not shown, on purpose: any question or answer (the usage table does not hold them). Since version 1.7 the screen also shows an estimate in money (when prices are typed in), each tenant's allowance (set here, by the super administrator only) and sends the 80% and 100% alerts (see "Allowances, money and alerts" above); since 1.8 the totals it reads are kept in one row a month, so it stays fast however many calls a site makes.

### Pictures (version 1.6)

`ProviderFactory::createImages()` gives an AI plugin a picture maker (`Image\ImageGeneratorInterface`), or `null` when the site cannot make pictures. Like text, a picture is counted in the monthly allowance (kind `image`, the tokens the service reports, 4000 when it does not say) and refused when the allowance is used.

- Pictures come from OpenAI (`gpt-image-1-mini` by default; `gpt-image-1.5`, `gpt-image-2`, `dall-e-3` / `dall-e-2` also work; some accounts refuse `gpt-image-1` itself), or from any service with the same `/images/generations` format at `knowledgeassistant_image_base_url` (checked by the same address guard as local models; private addresses need "allow private endpoints"). Claude and Gemini chat keys are never sent to OpenAI: pictures use `knowledgeassistant_image_api_key`, or the chat key only when the chat provider is OpenAI.
- Settings: `knowledgeassistant_image_model` (default gpt-image-1-mini), `knowledgeassistant_image_quality` (low, medium or high; default low, enough for a lesson banner), `knowledgeassistant_image_api_key`, `knowledgeassistant_image_base_url`.
- Only a picture sent back inside the answer is used. An address in the answer is never fetched. The bytes must be a real PNG, JPEG or WebP picture of up to 12 MB or they are refused. A refusal by the service's safety system, a key problem, a model the account cannot use, a quota or a timeout each get a plain message.

### Unanswered learner questions (version 1.5)

When the course help finds nothing in a course to answer a learner's question from, it can hand the question to the Knowledge AI Assistant (`Unanswered\UnansweredStore::record()`), so the Course Creator can later draft FAQ answers. The two plugins do not know each other; both only use the Knowledge AI Assistant.

- **Off by default.** The setting `knowledgeassistant_unanswered_days` (0 to 365) is how many days questions are kept; **0 keeps nothing** (nothing is written). The platform's value is set on the AI usage and limits screen, "Unanswered learner questions" (super admin only; audited as `aicore.unanswered_days_changed`; setting it to 0 deletes what the platform holds). A tenant has its own value in its the Knowledge AI Assistant settings.
- **What is kept**: the question cleaned (web addresses, e-mail addresses, telephone numbers and long digit strings replaced; control characters removed; at most 300 characters; too short or number-only questions dropped), the course, how many times it was asked, first and last time, and a status (open, drafted, dismissed). **Never who asked** (no user id, no name), and never the answer. The same question in other capitals or punctuation counts as one.
- At most 300 questions are kept for a course (when a new one comes and there are 300, the one not asked for the longest time is deleted); anything older than the days set is deleted (this runs when a new question is recorded, so with no new questions old ones wait until the next one or until the setting is changed to 0). Tenants are separate: every read and write is limited to the current tenant.
- A failure to record never changes what the learner sees.
- Table `aicore_unanswered` (scripts for MySQL and MSSQL in `db/`; the 1.5 update script creates it).

**Audit log.** Every event this plugin writes, including refusals and failures (with a reason code, never the words), is listed in `plugins/KnowledgeAssistant/AUDIT.md`; a test keeps that list and the code the same.

## For a developer writing an AI plugin

1. Declare the Knowledge AI Assistant in `manifest.xml` as a required dependency, and load it in your `Plugin::bootstrap()`:
   `require_once _plugins_ . '/KnowledgeAssistant/Plugin.php';`
2. Get the provider with `new \Plugin\KnowledgeAssistant\Core\Ai\ProviderFactory('yourplugin')` and call `create()`. Never call OpenAI yourself: the
   factory is what counts the usage and enforces the allowance. It throws `AiException` when the AI is switched off, not configured
   or over its allowance; handle it and show a plain message.
3. For search by meaning, store with `EmbeddingStore`, compare with `EmbeddingCodec::cosine()`, turn a similarity into a score with
   `HybridRanker::semanticScore()`. Keep your own texts and your own tenant checks in your own tables.
4. Limit requests with `new \Plugin\KnowledgeAssistant\Core\Limit\RateLimiter('yourplugin')`.
5. Never log the text of a question or an answer.
6. Add a provider by writing a class that implements `AiProviderInterface` (and `EmbeddingProviderInterface`) and one `case` in
   `ProviderFactory::create()`. No AI plugin has to change.

## Install

The PDF reader needs Composer: run `composer install` in `plugins/the Knowledge AI Assistant` (`smalot/pdfparser`). A site that already installed it in
`plugins/KnowledgeAssistant` keeps working from there.

## Upgrading a site that has the Knowledge Assistant 1.4

1. Deploy the code of all three plugins.
2. In the Plugin Manager: install and activate **the Knowledge AI Assistant** first (nothing to enter: the key and model already set in the Knowledge
   Assistant are used until the Knowledge AI Assistant has its own).
3. Then update the **Knowledge Assistant** (1.6.0). Then, if wanted, install and activate the **course help**.
4. In Knowledge AI Assistant, run **Rebuild index** (it now also makes the meaning-search data).

## Tests

Without a database or an AI provider:

    php plugins/KnowledgeAssistant/tests/core/aicore.php

## Scheduled cleanup (version 1.8)

The LMS scheduler task **AI Maintenance Task** (added by the migration `Version20261018000001`; Administration > Scheduler, once a day by default, can be switched off or changed there) deletes what the AI plugins keep for a number of days, **even when nobody uses the assistant any more**:

- learners' conversations with the course help past `knowledgeassistant_course_memory_days` (and conversations left empty);
- unanswered questions past `knowledgeassistant_unanswered_days`;
- Course Creator drafts, with their pictures, not touched for `coursecreator_draft_days` (180 by default, 0 = keep) and picture folders whose draft is gone (a draft being made into a course is never touched);
- the call-by-call usage rows older than `knowledgeassistant_usage_keep_months` (13 by default, 0 = keep; the monthly totals stay);
- the learners' day totals and the finished rate-limit windows.

It deletes by age only and keeps nothing of what it deletes; the scheduler log gets counts only. The platform's own data follows the platform's days; a tenant's data is never kept longer than a year (the most any site can choose), while a shorter period a tenant chose is still applied as it uses the assistant. An AI plugin that keeps data adds its own `Plugin\<Name>\Maintenance\Cleanup` implementing `the Knowledge AI Assistant\Maintenance\Cleanable`.

## Learners' daily tokens and the speed of the counting (version 1.8)

- **Per learner, per day.** The course help stops a learner who has used `knowledgeassistant_course_daily_tokens` tokens (60000 by default, 0 = no limit) in a day; every AI call made while answering them counts (`Limit/LearnerBudget`, table `aicore_user_day`: a learner number, a day, a total; nothing about what was asked).
- **Running totals.** What a site has used this month is one row (`aicore_usage_month`) that each call adds to, so checking the allowance reads one row. Measured on MySQL 8 and SQL Server 2022 with `tests/cloud-docker/load_ai_usage.php` (invented rows, one small test machine): with 3 million calls already made in a month, checking the allowance took about 0.6 s and recording a call about 0.6 s (the old way added the month up each time); now recording takes under 0.01 s whatever the volume, and the check is one row read; the first check after the upgrade (or of a new month) adds up what was recorded before, once (about 0.6 s at 3 million calls). 8 programs calling at the same moment keep the total exact (`load_ai_concurrent.php`). The call-by-call rows stay for the usage screen and are removed after `knowledgeassistant_usage_keep_months` months.
