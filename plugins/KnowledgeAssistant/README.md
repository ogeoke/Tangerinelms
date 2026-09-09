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
