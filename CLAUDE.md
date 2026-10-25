# Notes for Claude Code sessions in this repository

- **Keep `Docs/CHANGES.md` up to date.** Every task that changes the platform (a feature, a UI change, a fix, a database change, a setting, a menu entry, an audit event) adds an entry at the top of that file *in the same commit*: what, where (files), database, audit log events, texts, go-live steps, and what was tested or not. The developer reads it to follow the work.
- **Audit log.** An action an administrator may later ask "who did this, and when?" about writes an event to the LMS audit log. For the AI plugins add the event type to `plugins/KnowledgeAssistant/AUDIT.md` (a test fails if the code and the document differ). Never record what a person asked or the AI answered.
- Work on the local copy first; commit and push only when the user asks. The user is not a developer: report in plain language and say what could not be tested.
- Use `Text::t('...')` / `Lang::t` for every visible text; regenerate texts with `php plugins/KnowledgeAssistant/tests/texts.php --write`. Every new screen must work on a phone.
