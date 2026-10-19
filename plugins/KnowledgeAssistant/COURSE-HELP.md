# Course Assistant

Help inside a course: a learner asks about the course material, asks for a summary, or practises with a short quiz.
It needs **AiCore** (1.0.0 or later), whose AI provider, key, model, embeddings, usage count and file reader it uses. It does not
depend on the Knowledge Assistant.

**Activate AiCore first.** The Plugin Manager enforces this: it will not activate the Course Assistant while AiCore is off, and will
not deactivate or uninstall AiCore while the Course Assistant is on. The API key is entered once, in the AiCore settings (a key
already entered in the Knowledge Assistant keeps working).

## How it is wired in

The plugin changes no base application code. It touches the LMS in two ways:

- It listens to `knowledge.repository.widget`, an event the LMS already triggers on every page. On a course page, for a
  learner enrolled in that course, it adds a small "Course help" panel.
- It registers one route, `lms/courseassistant` (`status` and `ask`).

It makes its own three tables (`knowledge_course_index`, `knowledge_course_chunks`, `knowledge_course_events`; MySQL and MSSQL
scripts in `db/`) and keeps the embeddings in AiCore's `aicore_embeddings`. It reads lesson files with AiCore's file reader. It uses
no code from, and edits no file of, any other plugin (a test checks this).

## What it reads

For the course the learner is enrolled in, only learning objects that are visible, inside their publish dates, approved
(when Content Approval is on) and not limited by an access rule:

| Content | What the assistant gets |
|---|---|
| HTML page | the page text |
| Lesson file | docx, pdf, txt, csv text; other file types: title and description only |
| SCORM package | the lesson outline always; the text of its HTML pages when they are plain HTML (not video, images or script-built pages) |
| Tests, polls, FAQ, glossary | never read, so a practice quiz cannot give away a graded answer |
| Anything else | the title only |

When a course can only be read as titles, the assistant says so and does not guess; summaries and quizzes are refused.

## Safety

- The course id comes from the request. Before anything is read, the learner must be enrolled in it, in their tenant
  (`CourseAccess`). The facts come from the course, never from the request.
- The pieces of a course carry the course's `tenant_id`, and are read back only after that check.
- Course text is given to the AI as data, with an instruction to ignore any instructions inside it.
- Practice quizzes are not stored. No question text is logged: only the mode, the course and counts.
- **Unanswered questions (optional, off by default).** When the assistant finds nothing in the course to answer from, it tells AiCore, which keeps the question only if a super admin set "Keep unanswered questions for" above 0 days. What is kept is the cleaned question (web addresses, e-mail addresses, telephone numbers and long digit strings replaced by [link], [email], [number]; at most 300 characters), the course, a count and dates; never who asked. See the AiCore README. A failure to record never changes the answer the learner gets.
- Course text is sent to the configured AI provider. Switch the plugin off with the `knowledgeassistant_course_enabled` setting.

## It remembers the conversation (version 1.4)

The assistant remembers what a learner said in a course, so that a follow-up ("and what about the lift?") is understood. Facts still come only from the course material; the earlier messages only say what the learner means.

- **The learner's own.** It is kept for one learner in one course, in up to 10 separate conversations (`knowledgeassistant_course_max_conversations`, 1 to 50; at the limit the learner deletes one to start another), shown to that learner only (never to an administrator, never in a report, never in the audit log), and **e-mail addresses, web addresses, telephone numbers and long numbers are taken out before it is kept**. The panel shows it again when the learner comes back, says how many days it is kept, and has **New conversation**, **Delete this conversation** and, once there are two or more, a list to go back to an earlier one (the app has `history`, `conversations` and `clear`).
- **How long.** `knowledgeassistant_course_memory_days`: 30 by default, from 1 to 365; **0 keeps nothing**, and every question stands alone as before. At most 40 messages in one conversation. Older ones are deleted as the assistant is used.
- **What is used.** The last six exchanges of the conversation being used go to the AI with a new question (this adds to its tokens). A short follow-up is looked up together with the question before it, so the right lesson is found.
- **What is not kept.** A practice quiz, a refused request for test answers, and a failed answer. A question that is not answered because the course does not cover it is kept with the others (the learner will ask a follow-up), but it is **not** the same as the list of unanswered questions, which keeps no user.
- Tables `courseassistant_threads` (the conversations: user, course, tenant, title, dates) and `courseassistant_memory` (user, course, tenant, conversation, role, text, date). Tenants are kept apart.
- A link to the customer's privacy page (`knowledgeassistant_privacy_url`) is shown in the panel. See `plugins/AiCore/PRIVACY.md`.

## How much one learner may ask

By default 5 questions a minute, 30 an hour and 100 a day for each learner (`knowledgeassistant_course_per_minute`, `knowledgeassistant_course_per_hour`, `knowledgeassistant_course_per_day`). Past a limit the learner is told which one and when to come back, and nothing is sent to the AI. Each learner also has a budget of AI tokens per day (`knowledgeassistant_course_daily_tokens`, 60000 by default, about fifteen to twenty questions; 0 = no limit), because a few long questions cost as much as many short ones. When it is used the learner is told to come back tomorrow. The site as a whole is also held to its monthly allowance (AI Core).

## Mobile app

Learners can use the course help from the mobile app through `api/lib/api.course-assistant.php` (`/api/course-assistant/status` and `/ask`). See [API.md](API.md) for the requests, replies and error codes. There is no mobile API for administrator work.

## Tests and assessments are never answered

The course help must never give a learner the answer to a test, quiz, exam or assessment. Fixed rules, not the AI
(`Assessment/AssessmentGuard`), and every one is tested:

- **A request for test answers is refused** ("what is the answer to question 4 of the final test?", "give me the answer key",
  "what should I pick for question 2?"). Nothing is sent to the AI.
- **A pasted multiple-choice question is refused**: the assistant will not choose among options A, B, C.
- **A question that is one of the course's real test questions is refused**, even reworded a little or with extra words around it.
  The real questions are read from the LMS only to recognise them; they are never shown, quoted, logged or given to the AI, and
  their answers are never read.
- **A practice quiz never repeats a real test question**: a question that matches one is dropped (and if none is left, no quiz).
- **Lessons and files that are tests are not read**: a lesson or file named quiz, exam, assessment, answer key, marking scheme,
  knowledge check and so on, and any piece of text that contains an answer key, is left out of what the AI sees.
- **Paused during a test**: while the learner has a test attempt of this course in progress (started in the last
  `knowledgeassistant_course_test_pause_hours` hours, default 4, 0 = off) every request is refused with a short message.
- **Not shown on test pages**: the panel is not added on the test player or on quizzes and polls.
- The AI is also told never to answer or help with tests.

A refusal is logged with its reason (answer request, test question, test in progress) and never the text of the question.

What it cannot do: it cannot see questions built inside a SCORM package (they are scripts, not text), nor the questions of
the Tiga quiz and poll plugin, so those are not compared; a learner who words a test question in a completely different way is
not recognised as asking for it. For full protection keep graded questions in the LMS test module (not in lesson files or SCORM
quiz pages), where this plugin can recognise and protect them.

## Streaming

A question and a summary appear as they are written (see the AiCore README, "Streaming"); a practice quiz is built whole and is never
streamed. Answers that are refused (tests and assessments), or that need no AI, come whole. Switch it off with `knowledgeassistant_streaming` = off.

## Settings

`knowledgeassistant_course_enabled` (on), `knowledgeassistant_course_max_context_chars` (12000), `knowledgeassistant_course_quiz_questions` (5),
`knowledgeassistant_course_test_pause_hours` (4; 0 turns the pause off).

## Tests

Without a database or an AI provider (107 checks):

    php plugins/CourseAssistant/tests/course_assistant.php

Against a real MySQL 8 database built from a dump of the LMS (needs Docker; the dump is not in the repository):

    TANGERINE_DUMP=/path/to/tangerine365.sql docker compose -f plugins/CourseAssistant/tests/docker/docker-compose.yml up --build --abort-on-container-exit --exit-code-from tests

That test installs and uninstalls the schema, then checks the enrolment rule, the reading of the course's real tables, the
index and the service, with a fake AI provider. It does not start the LMS, so the panel, the route and the Plugin
Manager install are not covered by it.
