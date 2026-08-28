# Knowledge AI Assistant

Independent FormaLMS plugin providing access-aware, grounded chat over the existing Knowledge Repository.

Install and activate the plugin through FormaLMS Plugin Manager. Its lifecycle SQL under `db/mysqli` or `db/mssql` creates the plugin-owned tables automatically. Configure the provider in **Knowledge AI Assistant → Settings**, then rebuild the derived index. The index is disposable and can always be recreated from `knowledge_*` repository tables.

The plugin never reads from or depends on another chatbot plugin.
