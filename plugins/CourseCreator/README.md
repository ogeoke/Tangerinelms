# Course Creator

An AI helper for **course authors**. From the text of a course (or text the author pastes) it drafts:

- **Test questions**: multiple choice, four options, one correct, with a one-line explanation. 3 to 15 at a time, at an easy, medium or hard level.
- **A course description, learning objectives and an outline**, for the course catalogue.

Everything is a **draft**. The author reads it, then downloads it, uses it, or discards it. The plugin never puts a question into a test, and never changes a course by itself. The one thing it can change is the course description, and only when the author clicks *Use as the course description* on a draft they have open (the old and new description are written to the audit log).

It is its own plugin. It **requires AiCore** (the provider, key, model, usage count and file reader) and nothing else: it does not need the Knowledge Assistant or the Course Assistant, and uses no code from them (a test checks this).

## Where it is

Administration, in the same menu as Course Recommender: **Course Creator (AI)**. Administrators and god administrators see it. An administrator sees only the courses they are allowed to administer (the same list as the course administration, inside their tenant).

## How a draft is made

1. The author picks a course and ticks lessons, and/or pastes text (up to 20,000 characters; the pasted text is used for that draft and is **not kept**).
2. The plugin reads the lessons: HTML pages, lesson files (docx, pdf, txt, csv) and, for SCORM packages, the lesson titles only. Hidden and not yet published lessons can be used, because authors draft before publishing. Tests, polls, FAQs and glossaries are never read.
3. The text is shared fairly between the lessons inside `coursecreator_max_material_chars` and given to the AI as **data**, with the instruction to use only that text and to ignore any instructions inside it.
4. The reply is checked before the author sees it. A question is dropped if it does not have exactly four different options and one correct one, repeats another question, or has an option such as "all of the above", "none of the above" or "both A and B". The correct letter is spread over A to D, because models tend to put it in the same place. A description is refused if it is too short or has fewer than 3 learning objectives.
5. The draft is saved in `coursecreator_drafts` (tenant, course, who made it, status, the content, which lessons were used).

If the AI is off, not configured, over the site's monthly allowance, or the reply is not usable, the author gets a plain message and nothing is saved.

## Safety

- **Permission**: the screen needs the Course Creator menu permission; every course id and draft id from the request is checked against the administrator's own course list and tenant before anything is read or changed.
- **Tenants**: drafts carry the tenant; every read and write is limited to the current tenant, whatever id is asked for. The platform site sees only its own drafts.
- **Changes**: only by POST with a per-session token. Used and discarded drafts are audited (`course_creator.questions_drafted`, `outline_drafted`, `description_applied`, `draft_discarded`, `error`).
- **Output**: everything the AI wrote is shown escaped. In the CSV export a cell that starts with `=`, `+`, `-` or `@` is prefixed so a spreadsheet shows it as text.
- **Cost**: every call is counted by AiCore under `coursecreator` and respects the site's monthly allowance. Each administrator is limited to `coursecreator_hourly_limit` drafts an hour.
- Questions and answers are never written to a log.

## Settings

| Setting | Default | Meaning |
| --- | --- | --- |
| `coursecreator_enabled` | on | switch of this plugin |
| `coursecreator_max_material_chars` | 12000 | most characters of course text given to the AI for one draft |
| `coursecreator_max_questions` | 15 | most questions in one draft |
| `coursecreator_hourly_limit` | 30 | drafts one administrator can ask for in an hour |

The provider, key and model are AiCore's.

## Install

1. AiCore must be installed and active (the Plugin Manager enforces it).
2. Install and activate **CourseCreator** in the Plugin Manager. It makes one table, `coursecreator_drafts` (scripts for MySQL and MSSQL in `db/`).

## Not in this version

- Putting the questions into a test directly. The Forma test tables have several question types and scoring options; for now the author downloads the CSV or text and adds the questions they keep.
- Drafting from the questions learners ask the Course Assistant that have no answer. That would tie the two plugins together; it will come through AiCore.
- Pictures, video and audio.

## Tests

Without a database or an AI provider:

    php plugins/CourseCreator/tests/course_creator.php

The checks cover the text helpers, the checks on what the AI writes, the exports, the tenant separation of the draft table, the service (who may use a course, what the AI is given, what is changed) and the escaping of the screens. They were also run against 21 deliberate breaks of the code, and each break made them fail.
