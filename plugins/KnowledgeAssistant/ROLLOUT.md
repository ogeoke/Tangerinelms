# Switching on the AI features: an administrator's guide

For the person who runs the platform. No programming needed. Everything here is a setting in the Plugin Manager or on one screen, **AI usage and limits**.

## 1. What you are switching on

| Feature | Who uses it | What it does | Where |
| --- | --- | --- | --- |
| **Knowledge AI Assistant** | learners, administrators | One plugin for all the AI: your AI company's key, model and settings (one **Settings** tab), the spending counters and limits (the **Usage and limits** tab, super administrator only), the knowledge-base chat (needs the Knowledge Repository) and **the learner's course help**: the same chat button, inside a course it says "Help with this course", answers from the course's lessons first and the Knowledge Repository second, summarises, writes a practice quiz, remembers the learner's chats. Never helps with tests. | Administration > Knowledge AI Assistant; a chat button on LMS pages |
| **Course Creator** | administrators who may add courses | Drafts a whole course (plan, lessons, pictures, files, test questions, FAQ answers, SCORM export, and a SCORM converter for files: the SCORM upload screen > the AI symbol). Nothing goes live: the new course is closed and in preparation. | Inside a course, an AI symbol in the existing test question list, FAQ list and SCORM upload screen, and on the New course form (no new entries in Create new) |
| **Admin Insights** | administrators | Ask a question about your learners in plain words; the AI only chooses one of nine ready-made reports. | Administration > Admin Insights (AI) |

Order to install and activate in the Plugin Manager: **Knowledge AI Assistant first** (and the Knowledge Repository before it, if you use the knowledge-base chat), then Course Creator and Admin Insights (they will not activate without it). Versions this guide is for: Knowledge AI Assistant 2.0, Course Creator 2.1, Admin Insights 1.1. **the Knowledge AI Assistant and course help no longer exist as plugins**: updating the Knowledge AI Assistant to 2.0 moves their settings and tables into it (see "Updating from the Knowledge AI Assistant and course help" below).

## 2. The keys and the settings to set before anyone uses it

All of these are on the **Settings** tab of the Knowledge AI Assistant (Administration > Knowledge AI Assistant) unless it says otherwise. The Course Creator's own settings are on its Plugin Manager card.

| Setting | What to put | Notes |
| --- | --- | --- |
| **Provider** (`knowledgeassistant_provider`) | The AI company you have an agreement with: OpenAI, Claude (Anthropic), Gemini, Azure OpenAI, or an OpenAI-compatible one (for example a model you run yourself). | Decide this with whoever signs the agreement (see section 6). |
| **API key** (`knowledgeassistant_api_key`) | The key from that company. | Kept like a password. Never shown again. Use a key made for this site only, with a spending limit set at the company. |
| **Model** (`knowledgeassistant_model`) | Leave empty to use the default of the provider. | A smaller, cheaper model is fine for the assistants. |
| **Picture key** (`knowledgeassistant_image_api_key`) | An OpenAI key, if you want AI pictures in courses. | Pictures are made by OpenAI only. A Claude or Gemini key is never sent to OpenAI. Without a picture key, the Course Creator offers uploads only. |
| **Search by meaning** (`aicore_embedding_*`) | Optional. | Only if you want better matching; needs a company that makes "embeddings" (OpenAI, Gemini, Azure). |
| **Link to your privacy page** (`knowledgeassistant_privacy_url`) | The address of the page that tells your users how their questions are used. | Shown next to the Course help. See `PRIVACY.md` for a text you can adapt. |
| **E-mail addresses for alerts** (`knowledgeassistant_alert_email`) | Up to 5 addresses. | They get a message when a site reaches 80% and 100% of its allowance. |
| **Prices** (`knowledgeassistant_price_chat`, `_price_image`, `_price_embedding`, `knowledgeassistant_currency`) | What a million tokens cost you for text, pictures and search. | Only so the usage screen can show an estimate in money. Leave empty to show tokens only. |

Then, on the screen **AI usage and limits** (Admin Area > Contents > **AI Usage And Limits**, next to Knowledge AI Assistant; only the platform's super administrator sees the entry and can open it):

1. **The platform's monthly allowance**: how many tokens the platform's own site may use per month (0 = no limit). **Do not leave it at 0 on a live platform.**
2. **A default allowance for every tenant** and, in the table, a **cap for each tenant** that needs a different one. Only you can change these; a tenant's administrator cannot raise their own.
3. **Unanswered learner questions** (`knowledgeassistant_unanswered_days`): leave at 0 (nothing kept) until you decide you want it, then up to 365 days.

## 3. The default switches (what is on when you install)

| Switch | Default | What it means | Suggested for the first week |
| --- | --- | --- | --- |
| All AI features (`knowledgeassistant_ai_enabled`) | on | One master switch for everything | on; this is also your "stop everything" button |
| Course help (`knowledgeassistant_course_enabled`) | on | The Course help button appears for enrolled learners | on for a pilot course/tenant first |
| Course Creator (`coursecreator_enabled`) | on | The administration menu entry | on |
| AI pictures (`coursecreator_images`) | on (needs a picture key) | The "make with AI" buttons | on only if you set a picture key |
| Admin Insights (`admininsights_enabled`) | on | The menu entry | on |
| Answers appear as they are written (`knowledgeassistant_streaming`) | on | Text streams into the box | on |
| Keep unanswered learner questions (`knowledgeassistant_unanswered_days`) | **0 = off** | Nothing is kept | off until privacy has agreed |
| Learner conversation memory (`knowledgeassistant_course_memory_days`) | 30 days | Conversations are kept for the learner so follow-up questions work; **0 keeps nothing** | 30, or 0 if your privacy people prefer |
| Conversations per learner per course (`knowledgeassistant_course_max_conversations`) | 10 | Learners can start, switch and delete up to 10 | 10 |
| Learner limits per minute / hour / day (`knowledgeassistant_course_per_minute`, `_per_hour`, `_per_day`) | 5 / 30 / 100 questions | Stops a button held down or a script | leave |
| Learner tokens per day (`knowledgeassistant_course_daily_tokens`) | 60000 (about 15 to 20 questions) | Stops a few very long questions costing as much as many | leave; look at the usage screen after a week |
| Draft questions/lessons per hour per administrator (`coursecreator_hourly_limit`) | 30 | | leave |
| AI pictures per hour per administrator (`coursecreator_hourly_image_limit`) | 20 | | leave |
| Pictures per lesson (`coursecreator_max_images`) | 10 (12 at most) | | leave |
| Files per lesson / size (`coursecreator_max_files`, `coursecreator_max_file_mb`) | 5 (10 at most) / 10 MB (50 at most) | | leave |
| Old drafts are deleted after (`coursecreator_draft_days`) | 180 days (0 keeps them) | | leave |
| Call-by-call usage is kept for (`knowledgeassistant_usage_keep_months`) | 13 months (0 keeps it) | The monthly totals stay | leave |
| Admin Insights questions per hour / rows shown (`admininsights_hourly_limit`, `_max_rows`) | 30 / 200 | | leave |

A scheduled task, **AI Maintenance Task** (Administration > Scheduler), deletes what is past its days, once a day. Check it is enabled there.

## 4. Who can do what

| Person | Can |
| --- | --- |
| **Learner enrolled in a course** | Use Course help in that course (web and app). Sees only their own conversations. Cannot use it for courses they are not in. |
| **Administrator** (with the permission to add courses) | Use Course Creator for the courses they may administer; use Admin Insights within the learners and courses they may see. They never see learners' conversations. |
| **Tenant administrator / tenant god administrator** | The same inside their own tenant. They **cannot** change allowances or open AI usage and limits. |
| **Platform super administrator (god administrator on the platform site)** | Everything above, plus the usage screen: allowances, caps, prices, alert addresses, the unanswered-questions setting. |

Course Creator is **not** in the mobile app (administrators work in the LMS); the mobile app has the course help API only.

## 5. A short note per feature, with its limits

**Course help.** Answers only from the course's own lessons; says so when the course does not cover a question. A question is at most 1000 characters. Answers in the language of the question; summaries and quizzes in the language of the course. Never answers, solves or hints at tests, quizzes or exams (and it is paused while the learner has a test in progress, started in the last 4 hours). The last 6 exchanges of the conversation being used go with each new question. Up to 10 conversations per course, 40 messages in each, kept 30 days. A learner can delete any conversation. Messages shown by the app use the same limits and error codes (see `plugins/CourseAssistant/API.md`).

**Course Creator.** The administrator describes a course; the AI plans it (up to 10 modules, up to 8 lessons each), the administrator edits everything, the AI writes lessons one at a time (about 250 to 450 words each), and the administrator creates the course: **closed to enrolment, in preparation**. Also drafts test questions (3 to 15 at a time, never put into a test by itself), FAQ answers from the questions learners could not get answered, a course description and outline, and exports a SCORM package (needs the SCORM Converter). **The lesson editor (2.2):** the lessons are built from blocks (text, lists, pictures, videos, tabs, accordions, flip cards, practice questions and more) in a screen like a course authoring tool, with drag and drop and a preview; the author uploads pictures (PNG, JPEG, WebP), videos (MP4 or WebM, up to `coursecreator_max_video_mb` MB, default 100) or pastes a YouTube or Vimeo link. **Uploading a video needs your server to allow it:** PHP's `upload_max_filesize` and `post_max_size` (and the web server's body limit, for example nginx `client_max_body_size`) must be at least as large as the biggest video you want; the editor tells the author what the server accepts. Pictures made with AI are not in the editor yet (uploads are). Files for learners: PDF, Word, Excel, PowerPoint, OpenDocument, text, CSV, RTF (no macros, no programs), up to 5 per lesson, 10 MB each; they become file lessons in the course. **The AI never reads attached files.** Everything the AI writes is a draft the administrator must read; AI text and pictures can be wrong.

**Admin Insights.** Nine ready-made reports: overdue, due soon, enrolled but not started, completions about to expire, not logged in for N days, never logged in, completions, new enrolments, completion rate. The AI sees only the question and the list of reports, never a learner or a result. It picks the report and its options; if it is not sure it says "none" and shows the list. In tests with two Claude models it picked the right report for 98% to 100% of plain questions and 92% to 98% of tricky ones (see `plugins/AdminInsights/ACCURACY.md`: stand-in models, not yours).

**Knowledge Assistant.** Unchanged in what it does; it now uses the shared key and counts toward the same allowance.

## 6. Before you tell anyone it is on: the people things

- **Agreement with the AI company** and your **privacy page**: lesson text, learners' questions and administrators' questions go to that company. `PRIVACY.md` lists what is sent, what the LMS keeps, who can see it and for how long, a notice to adapt and a checklist for the agreement. Many customers will ask for this.
- **AI-generated pictures** are marked "AI Generated". Ask whoever handles compliance whether that is enough for your customers and your countries.
- **Translations.** Messages from the AI features are in English. The Google Translate widget on the web pages will translate them on screen (not the mobile app, not e-mails). The AI itself answers in the language of the learner's question. If you want the buttons and messages in the LMS's own translation system, tell the developers which languages.
- **Real provider test.** All testing so far used made-up data and a pretend AI. Do the first-week checks below on a test site with a real key before a real customer.

## 7. The first week

**Before day 1**
1. Test site (not production), a real key with a spending limit at the AI company, a picture key if you want pictures.
2. Install and activate the Knowledge AI Assistant, then Course Creator and Admin Insights. Open Administration > Knowledge AI Assistant > Settings and enter the key.
3. On the **Usage and limits** tab set the platform allowance, a default for tenants, alert e-mails, prices, and the privacy link. Run the tests (see section 8) if a developer is available.
4. Check the **AI Maintenance Task** is enabled in the Scheduler.

**Day 1: you.** Create a test course with Course Creator: plan it, write one lesson with AI, then add a picture, a short video, a tab block and a file in the lesson editor, preview it, create the course, and open the lesson as a test learner. Open Admin Insights and ask five questions, one in another language. Open the course as a test learner: ask a question, ask a follow-up, start a second conversation, delete one, ask for a summary and a quiz, ask for a test answer (it must refuse). Look at the usage screen: the numbers and the money estimate should move. Open the audit log: you should see the events and never the words.

**Days 2 and 3: a pilot.** One tenant (or one course) with a few real learners and one or two administrators. Set a small allowance for that tenant. Tell them what it is and give them the privacy link.

**Day 5: look.** On the usage screen: tokens and estimated money per feature, per tenant; did anyone reach 80%? Ask the pilot group what was wrong or odd. Read the audit log for refusals and failures (they carry a reason code).

**Day 7: decide.** Raise or lower the allowances from what you saw; open it to the next tenants one at a time; keep the **master switch** (`knowledgeassistant_ai_enabled`) in mind as the stop button. If a tenant reaches 100%, its AI features pause until the 1st and the platform is told.

## 8. What has and has not been checked

Checked, on MySQL 8 and SQL Server 2022 with made-up data and a pretend AI: the plugins' own tests, the database tests (reports, usage and limits, audit events, cleanup, conversations, pictures, files, SCORM export), the real web screens in a browser (Course help panel, picture making), and a load test (3 million calls in a month; 8 programs at once). `tests/cloud-docker/run_all.sh` runs all of it and says ALL CHECKS PASSED or lists what failed.

**Not checked (needs you or a real site):** a run with a real AI company's key; whether OpenAI accepts the picture request in the form we send it; whether alert e-mails arrive; the mobile app's screens (only the API exists); a lawyer's reading of the privacy text and the agreement; an independent security review. Do these before a customer relies on it.


## Updating from AI Core and Course Assistant

Only a test site can have the old plugins (nothing of this work has been released). To move one over: deploy the new code, update the **Knowledge AI Assistant** to 2.0 in the Plugin Manager, then deactivate and uninstall **AI Core** and **Course Assistant**.

- **Kept as they are:** the usage counters, the monthly totals, the tenant allowances, the unanswered-question list and the stored meaning-search data (tables `aicore_*`), and the course index (`knowledge_course_*`). The update only creates what is missing.
- **Not copied: the settings.** The old plugins' settings (`aicore_*`, `courseassistant_*`) are not carried over. Enter the key, model and the rest once on the Knowledge AI Assistant's Settings tab (a key is never moved from one setting to another without someone entering it).
- **Dropped: the old course conversations** (they were a separate store, `courseassistant_memory` and `courseassistant_threads`). Learners start new chats.
- Course Creator 2.0 hides its old menu entry and keeps its permission, so the same administrators can use it.
- **The "AI Usage And Limits" menu entry (version 2.0.1).** A site that already has 2.0.0 installed: after deploying, open the Plugin Manager and press **Update** on the Knowledge AI Assistant; the entry is added once (pressing Update again does not add it twice). Administrators see it the next time they sign in (the menu is kept for the session).

## Languages

Every text the AI screens show is in the LMS's own **Language management** (Administration > Languages), so it can be translated like the rest of the LMS. The English texts are loaded when each plugin is installed or updated; in the Language management, search for the plugin (Knowledge AI Assistant, Course Creator, Admin Insights) or for a text. A text with a changing part has it in braces, for example `Showing the first {shown} of {total}.`: keep the braces and move them where the sentence needs them. A text that has no translation is shown in English, so a partly translated language still works. The settings labels of the three plugins are in the module "configuration".

What stays in English, and why: the words the AI itself writes (answers, summaries, quizzes, lessons, pictures' captions: the AI answers in the language of the question, and writes lessons in the language the author used), the names of courses and learners, the names of the AI companies, and the dates in the usage report. The screens of the Knowledge Assistant that existed before this work (the dashboard, index, conversations and unanswered-questions tabs) are not translated yet. A developer who adds a text uses `$tr('...')` in a screen (or `Text::t('...')`) and then runs `php plugins/KnowledgeAssistant/tests/texts.php --write`; a test fails if a text is missing from the files.

**Two other places hold texts.** The new look of the **user selector** and of the report builder's **Configure report columns** step is in the LMS itself, not in a plugin: its 39 English texts are added by a migration (`Migrations/Version20261022000001.php`) and show in the Language management like the rest (modules *standard* and *report*, keys starting `_MUS_` and `_REPORT_`). A language that has no text for one of them shows the English. **A site that already had the plugins installed** gets the plugins' new texts by pressing **Update** in the Plugin Manager (Knowledge AI Assistant 2.0.1, Course Creator 2.1.1, Admin Insights 1.1.1); a plugin whose version did not change is not offered an update, which is why the versions were raised.

Changes made in the Language management and in the AI settings are in the audit log: see `AUDIT.md`.

