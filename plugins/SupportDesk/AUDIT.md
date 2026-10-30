# Support Desk: audit log events (answer suggestions)

The answer suggestions on a ticket write what happened (never the words of a ticket, a reply, an article or a draft) to the LMS audit log (Admin > Audit log), category `support_desk`. Recording is best effort: it can never stop the work being recorded. The events are made through `lib/SupportdeskAudit.php`. The ticket itself keeps its own activity log, which is unchanged.

The first column is checked by a test: an event type in the code that is not listed here, or listed here and not in the code, fails `php plugins/SupportDesk/tests/assistant.php`.

| Event type | When | Context |
| --- | --- | --- |
| `support_desk.ai_draft_created` | an agent asked AI for a draft reply to a ticket (result `success` when a draft was made, `failed` when none could be made) | the ticket number; how many articles were used, or a reason (`not available`, `no articles`, `no usable answer`) |
| `support_desk.settings_changed` | an administrator saved the settings of the answer suggestions (suggested articles, AI reply draft, drafts per agent per hour) | the changed settings, old and new value |

Showing the suggested articles is not recorded: it only reads the knowledge base, for the person who asked the ticket.
