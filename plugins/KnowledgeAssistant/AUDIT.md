# Audit log of the AI plugins

Everything an AI plugin does that an administrator may later ask "who did this, and when?" is written to the LMS audit log (`FormaLms\lib\Audit\AuditLog`, the Activity Logs screen). The events are made through one helper, `Plugin\KnowledgeAssistant\Core\Audit\AiAudit`, so they all have the same shape. The LMS adds who did it, when, from where and for which tenant.

**What is recorded is what was done and to which thing.** Counts, titles of drafts and courses, a feature name and a reason code. **Never the words**: no question, answer, lesson text, description of a picture, alt text or learner message, no key and no address. A failed AI call is recorded with a short reason code (`allowance used`, `rate limited`, `not configured`, `key rejected`, `quota`, `model unavailable`, `refused by provider`, `unreachable`, `provider error`, `unexpected`), never the provider's own text. Recording is best effort: it can never stop the work being audited.

## The events

The first column is checked by a test: an event type in the code that is not listed here, or listed here and not in the code, fails `php plugins/KnowledgeAssistant/tests/core/aicore.php`.

| Event type | Category | Result | When | Recorded |
| --- | --- | --- | --- | --- |
| `aicore.limit_changed` | settings | success | the super administrator changed the monthly allowance (AI usage screen) | old and new number |
| `aicore.unanswered_days_changed` | settings | success | the days unanswered learner questions are kept were changed | old and new number |
| `aicore.unanswered_deleted` | privacy | success | setting the days to 0 deleted kept learner questions | how many were deleted |
| `aicore.tenant_limit_changed` | settings | success | the super administrator set or cleared the allowance of one tenant | tenant, old and new number |
| `aicore.default_tenant_limit_changed` | settings | success | the default allowance of the tenants was changed | old and new number |
| `aicore.cost_settings_changed` | settings | success | the prices behind the estimate in money, or the alert addresses, were changed | old and new prices; how many alert addresses (never the addresses) |
| `aicore.allowance_warning` | ai | success | a site passed 70%, 80% or 90% of its monthly allowance (each level told once a month) | the site, the figures, the day the count restarts |
| `aicore.topup_requested` | ai | success | a client asked to buy a bundle of AI tokens (online or by transfer) | the bundle, the tokens, the price, the method, the reference |
| `aicore.topup_paid` | ai | success | a bundle was paid for and its tokens were added to the client's credit (once) | the bundle, the tokens, the price, the method, the reference |
| `aicore.tier_saved` | settings | success | the platform made, changed, deleted or switched off a token bundle | the number of the bundle |
| `aicore.transfer_details_changed` | settings | success | the platform changed the bank transfer details shown to clients | how many characters (never the text) |
| `aicore.topup_rejected` | ai | success | the platform turned down a request for AI tokens | the bundle, the tokens, the price, the method, the reference |
| `aicore.allowance_reached` | ai | success | a site used all of its monthly allowance and its AI features paused (told once a month) | the site, the figures, the day the count restarts |
| `aicore.access_denied` | security | denied | someone who is not the super administrator asked for the AI usage screen or tried to change its settings | the page asked for |
| `course_creator.questions_drafted` | course | success | test questions drafted from a course | course, draft, counts |
| `course_creator.course_planned` | course | success | a whole new course planned | draft, counts |
| `course_creator.lesson_drafted` | course | success | the text of a lesson written | draft, lesson title and number |
| `course_creator.lesson_stopped` | course | success | the author stopped a lesson that was being written | draft, lesson number |
| `course_creator.description_applied` | course | success | an AI description replaced a course's description | course, old and new description |
| `course_creator.course_created` | course | success | a course made from a draft | course, counts of modules, lessons, pictures, and those not added |
| `course_creator.test_created` | course | success | a test made from the questions of a draft | course, draft, test title, counts |
| `course_creator.test_extended` | course | success | questions of a draft added to a test that exists (the test's options and visibility are not changed) | course, draft, test title, counts |
| `course_creator.faqs_drafted` | course | success | FAQ answers drafted from learner questions | course, draft, counts |
| `course_creator.faq_created` | course | success | an FAQ made from a draft (hidden until published) | course, draft, FAQ title, count |
| `course_creator.faq_extended` | course | success | answers of a draft added to an FAQ that exists | course, draft, FAQ title, count |
| `course_creator.questions_dismissed` | course | success | learner questions set aside | course, how many |
| `course_creator.image_made` | course | success | a picture made with AI for a lesson | draft, lesson number, whether it replaced one |
| `course_creator.image_uploaded` | course | success | the author uploaded a picture into a lesson in the lesson editor | draft, kind (jpg), size in bytes; never the name |
| `course_creator.video_uploaded` | course | success | the author uploaded a video into a lesson in the lesson editor | draft, kind (mp4 or webm), size in bytes; never the name or the link |
| `course_creator.image_removed` | course | success | a picture removed from a lesson | draft, lesson number |
| `course_creator.file_attached` | course | success | a file added to a lesson for learners to download (in the lesson editor) | draft, kind of file (pdf, docx, ...), size in bytes; never the name or content |
| `course_creator.file_removed` | course | success | a file taken off a lesson | draft, lesson number |
| `course_creator.scorm_exported` | course | success | a course draft exported as a SCORM package | draft, counts |
| `course_creator.scorm_add_failed` | course | failed | a new course was made as a SCORM course and its package could not be added to it (the package is kept on the SCORM page) | draft, kind of error (never the message) |
| `course_creator.item_reopened` | course | success | the lessons of a SCORM item of a course were reopened for editing (a copy of the lessons; the item is not changed until it is updated) | draft, item, the draft it came from, how many pictures, videos and files were restored |
| `course_creator.draft_discarded` | course | success | a draft thrown away | course, draft, kind |
| `course_creator.request_failed` | ai | failed or denied | an AI request of the Course Creator failed, or the AI or an hourly limit refused it | feature, reason code, course |
| `course_creator.error` | course | failed | an unexpected error in a Course Creator request | the kind of error, the feature |
| `course_creator.access_denied` | security | denied | someone without the permission asked for a Course Creator page or action | which feature |
| `course_help.request_failed` | ai | failed or denied | a question, practice quiz or summary of the course help failed, or the AI or a limit refused it | feature (chat, quiz, summary), reason code, course (never what was asked or answered) |
| `knowledge_assistant.request_failed` | ai | failed or denied | a question to the Knowledge Assistant failed, or the AI or a limit refused it | feature, reason code |
| `admin_insights.report_run` | report | success | a report was run (from a question or from the list) | report, options, number of rows |
| `admin_insights.report_downloaded` | report | success | a report was downloaded as CSV | report, options, number of rows |
| `admin_insights.declined` | report | success | a question no report could answer | the length of the question |
| `admin_insights.request_failed` | ai | failed or denied | a question to Admin Insights failed, or the AI or the hourly limit refused it | feature, reason code |
| `admin_insights.access_denied` | security | denied | someone without the permission asked for Admin Insights | which feature |

## At-risk Nudges

| Event type | Category | Result | When | Kept |
| --- | --- | --- | --- | --- |
| `at_risk.nudge_sent` | course | success | a deadline reminder was approved and sent | learner and course ids, e-mail on or off |
| `at_risk.nudge_skipped` | course | success | a suggested reminder was skipped | learner and course ids |
| `at_risk.checked` | course | success | the list was brought up to date by hand | counts |
| `at_risk.reworded` | course | success | the AI reworded a suggested reminder | learner and course ids, never the words |
| `at_risk.wording_failed` | ai | failed or denied | the AI could not reword a reminder | feature, reason code |

## Covered by the LMS itself

- **Settings of the AI plugins.** Every way to change one is recorded, as old and new value, and a key is shown as `[redacted]` (only the fact that it was replaced):
  - the Knowledge AI Assistant's Settings tab (provider, model, key, where the AI runs, search by meaning, pictures, privacy link, the master switch): `settings.updated`, "Knowledge Assistant Settings Update";
  - **Test connection** on that tab (it sends a request to the AI company with the stored key): `settings.connection_tested`, with the provider and whether it worked, never the key or the answer;
  - the Usage and limits tab (allowance, tenant allowances, prices, alert addresses, days unanswered questions are kept): the `aicore.*` events above;
  - the LMS's own configuration screen for the plugin settings (the course help limits, the Course Creator and Admin Insights limits ...): "Core App Setting Update" (`settings.updated`), a password-type setting as `[redacted]`.
- **Language management.** The texts of the AI screens are keys of the LMS's Language management, so everything an administrator does to them is recorded by the LMS: Language Creation, Language Edit, Language Deletion, Language Export, Language Import, Language Label Edit (also in the side-by-side view and inline), Language Label Reset, Language Key Creation, Language Key Deletion. Importing a plugin's English texts when it is installed or updated is part of the plugin's install or update, which the Plugin Manager records.
- **Switching a plugin on or off** is recorded by the Plugin Manager (`plugin` category).
- **Knowledge Assistant** administrator actions (settings, index, chats, gaps) are recorded by that plugin.

- **The SCORM converter** (part of the Course Creator) records `scorm_converter.package_created`, `scorm_converter.added_to_course` and `scorm_converter.error` (category course: the number and kinds of files, the size, the course; never a file name or content). They are listed in `plugins/CourseCreator/SCORM.md`.

## Not recorded, on purpose

- **Each successful question to a chat.** Every use of a chat would fill the log and say who asked what about; the number of calls and tokens of each feature is already in the AI usage screen. Only failures and refusals are recorded (`course_help.request_failed`, `knowledge_assistant.request_failed`), as a reason code.
- **What learners ask the course help, and what it answers.** That is private, and an audit log is read by many. The course help keeps, apart from the learner's own chats, only counts of use (`knowledge_course_events`) and the tokens (Usage and limits tab). The one exception is the optional list of unanswered questions, kept cleaned and without who asked, only when the platform sets a number of days; it is changed and deleted through the events above.
- **A learner's chat in a course** (what they asked and were answered, kept so that a follow-up is understood) is theirs alone: no administrator and no report sees it, and the audit log does not record it. See `PRIVACY.md`.
- **The mobile API** (`/api/course-assistant`) is the same service as the web panel and is recorded the same way: not at all, for the reasons above.
- **A request refused for the author's own mistake** (an empty box, a file that is not a picture, a bad number) is not an event: it is not an incident.
