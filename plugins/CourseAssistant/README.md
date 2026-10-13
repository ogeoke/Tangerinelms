# Course Assistant

Help inside a course: a learner asks about the course material, asks for a summary, or practises with a short quiz.
It needs the Knowledge Assistant (1.5.1 or later), whose AI provider, key and model it uses.

**Activate in this order:** KnowledgeRepository, KnowledgeAssistant, CourseAssistant (deactivate in the reverse order). The Plugin
Manager enforces this: it will not activate the Course Assistant while the Knowledge Assistant is off, and will not deactivate
or uninstall the Knowledge Assistant while the Course Assistant is on. The API key is entered once, in Knowledge AI Assistant,
Settings.

## How it is wired in

The plugin changes no base application code. It touches the LMS in two ways:

- It listens to `knowledge.repository.widget`, an event the LMS already triggers on every page. On a course page, for a
  learner enrolled in that course, it adds a small "Course help" panel.
- It registers one route, `lms/courseassistant` (`status` and `ask`).

It makes its own two tables (`courseassistant_index`, `courseassistant_chunks`; MySQL and MSSQL scripts in `db/`) and
keeps the embeddings in the Knowledge Assistant's `knowledge_chat_embeddings`. It reads lesson files with the Knowledge
Assistant's file reader, which since Knowledge Assistant 1.5.1 can be given a folder to read from. This plugin does not edit any
file of the Knowledge Assistant.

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
- Course text is sent to the configured AI provider. Switch the plugin off with the `courseassistant_enabled` setting.

## Settings

`courseassistant_enabled` (on), `courseassistant_max_context_chars` (12000), `courseassistant_quiz_questions` (5).

## Tests

Without a database or an AI provider (51 checks):

    php plugins/CourseAssistant/tests/course_assistant.php

Against a real MySQL 8 database built from a dump of the LMS (needs Docker; the dump is not in the repository):

    TANGERINE_DUMP=/path/to/tangerine365.sql docker compose -f plugins/CourseAssistant/tests/docker/docker-compose.yml up --build --abort-on-container-exit --exit-code-from tests

That test installs and uninstalls the schema, then checks the enrolment rule, the reading of the course's real tables, the
index and the service, with a fake AI provider. It does not start the LMS, so the panel, the route and the Plugin
Manager install are not covered by it.
