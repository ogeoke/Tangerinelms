# Knowledge AI Assistant

Independent FormaLMS plugin providing access-aware, grounded chat over the existing Knowledge Repository.

Install and activate the plugin through FormaLMS Plugin Manager. Its lifecycle SQL under `db/mysqli` or `db/mssql` creates the plugin-owned tables automatically. Configure the provider in **Knowledge AI Assistant → Settings**, then rebuild the derived index. The index is disposable and can always be recreated from `knowledge_*` repository tables.

The plugin never reads from or depends on another chatbot plugin.

## Conversation archive migration

Version 1.1 adds reversible conversation archiving. Fresh installations receive
`archived_at`, `archived_by`, and the `(user_id, archived_at)` index from the
driver install schema. Existing installations receive the same idempotent schema
changes from the driver-specific `db/mysqli/update.sql` or `db/mssql/update.sql`
file invoked by FormaLMS Plugin Manager. The plugin update hook also registers
the new conversation-management ACL roles.

Version 1.2 adds owner-editable conversation titles. The cumulative driver
`update.sql` adds `title_is_custom`, which protects a manually renamed title
from subsequent automatic title generation.

Version 1.3 adds contextual retrieval-query rewriting, calibrated retrieval
confidence, related Knowledge fallback, aggregated unanswered-question
analytics, and accessible FAQ-derived follow-up suggestions. The cumulative
driver `update.sql` creates the unanswered-question analytics table.

## Version 1.5: personal answers and search by meaning

**Personal answers.** A learner can ask about their own learning: "What is due this week?", "Which courses are overdue?",
"How far am I?", "What should I do next?", "What certificates do I have?", "Which courses have I completed?". The assistant
reads that learner's own enrolments, deadlines, progress and certificates and answers with a link to each course
(shown under the answer as "Your learning"). Questions about rules or how to do something ("How do I get a certificate?",
"What is the leave policy?") still go to the Knowledge Repository.

- Which question is about the learner is decided by fixed rules (`Learner/LearnerQuestionMatcher`), not by the AI.
- The facts always come from the LMS (`Learner/LearnerSnapshot`, `LearnerAnswerComposer`). A course is due on the earliest of
  the enrolment expiry, the course end date, and first access + days to complete (same rule as Report > Compliance).
  Due soon = within 14 days. Progress is counted like the progress bar on the course page, for the 10 most urgent open courses.
- The AI only words the answer. It is sent the learner's course titles, dates, progress and certificate names, nothing else
  (no name, e-mail or ids). If the AI is not configured or fails, the plain answer is given.
- Settings: `personal_enabled` (off sends such questions to the Knowledge Repository as before), `personal_use_ai` (off keeps
  the learner data inside the LMS and always gives the plain answer).

**Search by meaning.** The assistant finds Knowledge Repository text by meaning as well as by words ("how do I get my money
back" finds "Refund policy"). Each chunk gets an embedding from the AI provider, kept by the hash of the chunk text in the `aicore_embeddings` table, so an unchanged chunk is never embedded twice. The question is embedded at ask time and compared with the
stored vectors; the result is joined with the keyword result and goes through the same confidence rules. If the provider fails, is
not configured, or nothing is embedded yet, the keyword search works alone, exactly as before.

- Run **Rebuild index** once after updating: it makes the embeddings in batches and stops after about 20 seconds; run it again
  until `pending` is 0. Editing a Knowledge item embeds its new chunks.
- The settings for it (`semantic_enabled`, `embedding_model`, `embedding_dimensions`, `semantic_floor`, `semantic_ceiling`,
  `semantic_max_chunks`) are part of the engine now. See `AI.md`.
- Each question compares against all stored vectors in PHP. That is fine for thousands of chunks; for a very large repository
  use a smaller `semantic_max_chunks` or an external vector store.

## Version 2.0: one plugin for the chat, the course help and the AI settings

The AI engine (provider, key, model, embeddings, usage count with its monthly allowance, document reader) used to be the plugin **AI Core**, and the learner's course help used to be the plugin **Course Assistant**. Both are now part of this plugin:

- **One settings screen.** Provider, key, model, where the AI runs (Azure OpenAI, OpenAI-compatible and local models), search by meaning and the privacy link are all on this plugin's **Settings** tab, and the **Usage and limits** tab (super administrator only) sits next to it. The Course Creator and Admin Insights read the same settings.
- **One chat.** The floating Knowledge Assistant button is also the course help: inside a course it says "Help with this course", answers from the course's own lessons first and the Knowledge Repository second, and offers **Summarise** and **Practice quiz**. A learner's course chats are listed, renamed and archived in the same widget. They are private to the learner and are not in the administration's chat list. See `COURSE-HELP.md`.
- **The Knowledge Repository is optional.** Without it the plugin still gives course help and serves the AI settings; the repository chat appears when the repository is installed.

Activate: KnowledgeAssistant (and KnowledgeRepository, if you use it), then Course Creator and Admin Insights. See `ROLLOUT.md`.

Tests that need no database or provider: `php plugins/KnowledgeAssistant/tests/personal_assistant.php`.

## Version 1.7: answers appear as they are written

The widget and the full page show the AI's answer as it is written (server-sent events), then replace it with the finished answer, with
its sources, follow-up questions and rating buttons. `KnowledgeChatService::ask()` takes an optional callback for the pieces; without it the
answer is whole, as before, and the mobile API is unchanged. An answer the reader stops is saved with the status `stopped`. Switch it
off with `knowledgeassistant_streaming` = off. See `AI.md`, "Streaming".
