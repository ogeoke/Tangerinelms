# Switching on the AI features: an administrator's guide

For the person who runs the platform. No programming needed. Everything here is a setting in the Plugin Manager or on one screen, **AI usage and limits**.

## 1. What you are switching on

| Feature | Who uses it | What it does | Where |
| --- | --- | --- | --- |
| **AI Core** | nobody directly | The shared base: your AI company's key, the model, the spending counters and limits, the privacy link. Everything else needs it. | Plugin Manager; the screen **AI usage and limits** (super administrator only) |
| **Knowledge Assistant** | learners, administrators | Answers questions from your knowledge base (already in use). It now takes its key from AI Core. | as before |
| **Course Assistant** | learners (web and the mobile app) | A help panel inside a course: answers questions from that course, summarises it, writes a practice quiz, remembers the conversation. Never helps with tests. | a "Course help" button on course pages |
| **Course Creator** | administrators who may add courses | Drafts a whole course (plan, lessons, pictures, files, test questions, FAQ answers, SCORM export). Nothing goes live: the new course is closed and in preparation. | Administration > Course Creator (AI) |
| **Admin Insights** | administrators | Ask a question about your learners in plain words; the AI only chooses one of nine ready-made reports. | Administration > Admin Insights (AI) |

Order to install and activate in the Plugin Manager: **AI Core first**, then the others (it will not let you do it the other way round). Versions this guide is for: AI Core 1.8, Course Assistant 1.5, Course Creator 1.9, Admin Insights 1.1, Knowledge Assistant 1.6, SCORM Converter 1.2 (optional).

## 2. The keys and the settings to set before anyone uses it

All of these are in the Plugin Manager under **AI Core** unless it says otherwise.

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

Then, on the screen **AI usage and limits** (Administration, settings group; only the platform's super administrator can open it):

1. **The platform's monthly allowance**: how many tokens the platform's own site may use per month (0 = no limit). **Do not leave it at 0 on a live platform.**
2. **A default allowance for every tenant** and, in the table, a **cap for each tenant** that needs a different one. Only you can change these; a tenant's administrator cannot raise their own.
3. **Unanswered learner questions** (`knowledgeassistant_unanswered_days`): leave at 0 (nothing kept) until you decide you want it, then up to 365 days.

## 3. The default switches (what is on when you install)

| Switch | Default | What it means | Suggested for the first week |
| --- | --- | --- | --- |
| All AI features (`knowledgeassistant_ai_enabled`) | on | One master switch for everything | on; this is also your "stop everything" button |
| Course Assistant (`knowledgeassistant_course_enabled`) | on | The Course help button appears for enrolled learners | on for a pilot course/tenant first |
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

Course Creator is **not** in the mobile app (administrators work in the LMS); the mobile app has the Course Assistant API only.

## 5. A short note per feature, with its limits

**Course Assistant.** Answers only from the course's own lessons; says so when the course does not cover a question. A question is at most 1000 characters. Answers in the language of the question; summaries and quizzes in the language of the course. Never answers, solves or hints at tests, quizzes or exams (and it is paused while the learner has a test in progress, started in the last 4 hours). The last 6 exchanges of the conversation being used go with each new question. Up to 10 conversations per course, 40 messages in each, kept 30 days. A learner can delete any conversation. Messages shown by the app use the same limits and error codes (see `plugins/CourseAssistant/API.md`).

**Course Creator.** The administrator describes a course; the AI plans it (up to 10 modules, up to 8 lessons each), the administrator edits everything, the AI writes lessons one at a time (about 250 to 450 words each), and the administrator creates the course: **closed to enrolment, in preparation**. Also drafts test questions (3 to 15 at a time, never put into a test by itself), FAQ answers from the questions learners could not get answered, a course description and outline, and exports a SCORM package (needs the SCORM Converter). Pictures: up to 10 per lesson, made one after the other with a progress count and a Stop button, every AI picture carries the words "AI Generated" in its corner, uploads are allowed. Files for learners: PDF, Word, Excel, PowerPoint, OpenDocument, text, CSV, RTF (no macros, no programs), up to 5 per lesson, 10 MB each; they become file lessons in the course. **The AI never reads attached files.** Everything the AI writes is a draft the administrator must read; AI text and pictures can be wrong.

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
2. Install and activate AI Core, then Course Assistant, Course Creator, Admin Insights. Open the Plugin Manager card of AI Core and enter the key.
3. On **AI usage and limits** set the platform allowance, a default for tenants, alert e-mails, prices, and the privacy link. Run the tests (see section 8) if a developer is available.
4. Check the **AI Maintenance Task** is enabled in the Scheduler.

**Day 1: you.** Create a test course with Course Creator: plan it, write one lesson, add pictures and a file, create it. Open Admin Insights and ask five questions, one in another language. Open the course as a test learner: ask a question, ask a follow-up, start a second conversation, delete one, ask for a summary and a quiz, ask for a test answer (it must refuse). Look at the usage screen: the numbers and the money estimate should move. Open the audit log: you should see the events and never the words.

**Days 2 and 3: a pilot.** One tenant (or one course) with a few real learners and one or two administrators. Set a small allowance for that tenant. Tell them what it is and give them the privacy link.

**Day 5: look.** On the usage screen: tokens and estimated money per feature, per tenant; did anyone reach 80%? Ask the pilot group what was wrong or odd. Read the audit log for refusals and failures (they carry a reason code).

**Day 7: decide.** Raise or lower the allowances from what you saw; open it to the next tenants one at a time; keep the **master switch** (`knowledgeassistant_ai_enabled`) in mind as the stop button. If a tenant reaches 100%, its AI features pause until the 1st and the platform is told.

## 8. What has and has not been checked

Checked, on MySQL 8 and SQL Server 2022 with made-up data and a pretend AI: the plugins' own tests, the database tests (reports, usage and limits, audit events, cleanup, conversations, pictures, files, SCORM export), the real web screens in a browser (Course help panel, picture making), and a load test (3 million calls in a month; 8 programs at once). `tests/cloud-docker/run_all.sh` runs all of it and says ALL CHECKS PASSED or lists what failed.

**Not checked (needs you or a real site):** a run with a real AI company's key; whether OpenAI accepts the picture request in the form we send it; whether alert e-mails arrive; the mobile app's screens (only the API exists); a lawyer's reading of the privacy text and the agreement; an independent security review. Do these before a customer relies on it.
