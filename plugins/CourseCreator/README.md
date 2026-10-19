# Course Creator

An AI helper for **course authors**. It can:

- **Create a whole new course.** The author describes the course; the AI plans it (title, description, learning objectives, modules and lessons); the author edits the plan; the AI writes the lessons one at a time; the author edits every text; then the author creates the course in the LMS. (Version 1.1.)
- **Draft test questions** for an existing course: multiple choice, four options, one correct, with a one-line explanation. 3 to 15 at a time, at an easy, medium or hard level.
- **Draft a course description, learning objectives and an outline** for an existing course.

Everything the AI writes is a **draft**. The author reads it and changes it. The plugin never puts a question into a test. The only things it puts into the LMS are a **new course** and the **description of an existing course**, and only when the author clicks the button for that on a draft they have open.

It is its own plugin. It **requires the Knowledge AI Assistant** (its provider, key, model, usage count and file reader: the AI settings are entered once, on that plugin's Settings tab) and nothing else: it uses only the AI engine of that plugin (`Plugin\KnowledgeAssistant\Core`), never its chat or its course help, and nothing from the Knowledge Repository or Admin Insights (a test checks this).

## Where it is

There is **no menu entry** (version 2.0; the old Administration > Course Creator entry is hidden, and its permission is kept, so the same administrators can use it). It is offered where the work is done:

- **Inside a course**, in *Learning object management* (the course's content), at the end of the **Create new** list: **Test questions (AI)**, **Outline (AI)** (a description, objectives and an outline) and **FAQ (AI)** (answers to the questions learners asked that the course could not answer). Each opens the AI help page of that course (`alms/coursecreator/show&course_id=...`).
- **On the course list**, next to **New**: an **AI** action that plans a **whole new course** (`alms/coursecreator/show`).

An administrator sees only the courses they are allowed to administer (the same list as the course administration, inside their tenant). **Creating a new course also needs the permission to add courses** (the same as adding a course by hand).

The two places are filled through two small events that the course pages trigger, `lms.lomanager.create_menu` and `lms.course.list.actions`; this plugin's `Event.php` answers them. Without the plugin the pages are as they always were.

## Creating a whole course

1. **Describe it.** What the course is about and what people should be able to do after it; who it is for; the level; how many modules (1 to 10) and lessons in each (1 to 5). Optionally paste your own material (up to 20,000 characters): the course then follows it and does not add facts from outside. With no material the AI writes from general knowledge and the page says so, because the facts must be checked.
2. **The plan.** The AI returns a title, a description, 3 to 8 objectives, and the modules with lesson titles and a one-line summary each. You land on the edit page.
3. **Edit.** Every title, the description, the objectives, each lesson's summary and text are text boxes. Tick *Remove* on a module or lesson, type a title in an empty box to add a lesson, or type a name to add a module. *Save my changes* keeps the edits in the draft.
4. **Write the lessons.** Each lesson has a *Write this lesson with AI* button (250 to 450 words, in plain text with `## heading`, `- item` and `**bold**`). Your other edits are saved first. You can write it again, or write it yourself. A lesson can also be left empty.

   **Streaming (version 1.4).** When the site has streaming on (Knowledge AI Assistant setting `knowledgeassistant_streaming`), the button shows the lesson in its box as it is written, and turns into **Stop** while it works. Stopping keeps the draft as it was: a lesson that was not finished is not saved, and the text on screen stays in the box so the author can press *Save* if they want to keep it. If the author closes the page, the writing stops and nothing half-written is saved. The tokens used are counted either way, once, against the site's monthly allowance, and a stopped lesson is audited as `course_creator.lesson_stopped` (the title only). With streaming off, or without the script, the button submits the form and the page reloads with the finished lesson, as before. Only lesson writing is streamed: the plan, the outline and the test questions are data that is checked as a whole before the author sees it, so they still arrive whole.
5. **Create the course.** The LMS's own course code makes the course: **closed to enrolment and in preparation status**, so no learner sees it; the tenant, your course list, the course menu, roles, the "course created" event and the audit entry all happen as for a course made by hand. Each module becomes a folder and each lesson an HTML page object in it (an empty lesson gets the note "This lesson has not been written yet"). The draft then links to the course, and the author goes on in the normal course administration: add tests, set dates, open it.

If some lessons cannot be added, the course is still made and the page lists them. If the LMS refuses to make the course, nothing is left half done in the draft and it can be tried again. A second click or a second tab cannot make a second course.

## Exporting a course as a SCORM package (optional)

If the **SCORM Converter** plugin is installed and switched on, a course draft shows an **Export as a SCORM package** button, on the edit page (the edits are saved first) and on a draft that has already become a course. The converter makes one package of the course: an "About this course" lesson (the description and the objectives), then each module as a heading with its lessons, each lesson completed by reaching its end. Lessons with no text yet are left out and listed. You are taken to the converter's page, where the package can be downloaded or added to a course. Nothing is created in the LMS by the export, and the source material never goes into the package.

This is a soft link, not a requirement: the manifest lists the converter as an **optional** dependency, so the plugin manager shows it on the card ("Optional") but never blocks installing, activating or removing anything because of it; only the Knowledge AI Assistant is required. The plugin works the same without the converter (the button is simply not shown), and the one file that knows about it is `src/Export/ScormExport.php`, which uses only the converter's public door (`Plugin\ScormConverter\Api`, arrays and strings). The administrator also needs the converter's own menu permission.

## Drafts for an existing course

1. The author picks a course and ticks lessons, and/or pastes text (the pasted text is used for that draft and is **not kept**).
2. The plugin reads the lessons: HTML pages, lesson files (docx, pdf, txt, csv) and, for SCORM packages, the lesson titles only. Hidden and not yet published lessons can be used, because authors draft before publishing. Tests, polls, FAQs and glossaries are never read.
3. The text is shared fairly between the lessons inside `coursecreator_max_material_chars` and given to the AI as **data**, with the instruction to use only that text and to ignore any instructions inside it.
4. The reply is checked before the author sees it. A question is dropped if it does not have exactly four different options and one correct one, repeats another question, or has an option such as "all of the above", "none of the above" or "both A and B". The correct letter is spread over A to D. A description is refused if it is too short or has fewer than 3 learning objectives.

If the AI is off, not configured, over the site's monthly allowance, or the reply is not usable, the author gets a plain message and nothing is saved.

## Putting questions into a test (version 1.5)

A draft of test questions has a **Make a new test with the ticked questions** button (for an administrator who may change courses). Tick the questions to keep, give the test a title, press the button:

- A **new** test is made in the draft's course. A test that exists is never opened, changed or added to.
- It is made the way the LMS makes any test, with the LMS's own code: the test row as the "new test" form saves it (title and description), every question through the LMS's own question class (the same as a question imported from a GIFT file with one right answer: a **single answer** question, four answers, the right one scoring 1 and the others 0, no penalty, on one page, in the order of the draft, no question-bank category), and the test as a learning object of the course. The explanation the AI wrote is the comment of the right answer.
- **The AI sets no option.** Time, points, how the questions are shown, shuffling, feedback, pages, who sees the result: all stay as the LMS creates a new test, for the administrator to set. The question types that need more thought (several right answers, free text, matching) are not made.
- The test is added to the course **hidden**, so no learner sees it until the administrator has opened it in the course, set its options and made it visible.
- The text is stored the way the editor stores it (markup characters as entities), whatever the AI wrote.
- If anything fails, or the LMS's own object code ends the request, the test and its questions are taken away: nothing half made is left. Two clicks cannot make two tests at once; a draft that was used is marked on its page ("Already put in a test") and asks before making another.
- Audit: `course_creator.test_created`, with the draft, the test's title and number, and the count of questions; never the questions.
- No AI call is made and nothing counts against the hourly limit.

**What was checked and what was not.** The unit tests, and `tests/cloud-docker/run_course_creator_test.php` (kept on the `test/cloud-docker-harness` branch) on MySQL 8 and SQL Server 2022: what is written, that an existing test is unchanged, that a failure leaves nothing, and the real controller over HTTP. It has **not** been run on a real LMS or with the LMS's own test screens: open the new test in the course and check how it reads and plays before relying on it. On MySQL columns that hold only 3-byte characters (the `utf8` character set), an emoji in a question cannot be stored: that is a limit of the LMS's tables, not of this plugin.

## FAQs from questions the course help could not answer (version 1.6)

When the course help cannot answer a learner from the course, the AI engine can keep that question (see `AI.md` of the Knowledge AI Assistant, "Unanswered learner questions"). **This is off until a super admin switches it on**; with it off the course page says so and nothing is kept. The two never call each other: the course help writes to the engine's list, this plugin reads from it.

On the course page, **Questions learners asked that the course could not answer** lists the waiting questions (cleaned, with how many times each was asked; never who asked). Tick up to 12 and press **Draft FAQ answers**, or **Set aside** the ones that are not useful.

- The AI is given the questions and the lessons of the course, and nothing about the learners. It answers **only from the lessons**; if the material does not answer a question it says so and writes no answer, and the question is listed for a person to answer. The questions and the material are given as data: instructions inside them are ignored.
- An answer is offered only if it is long enough, names a lesson that was given to the AI, and holds no web address or e-mail address. Anything else becomes "a person has to answer".
- **Make a new FAQ with the ticked answers**: only answers found in the material can be ticked. A **new** FAQ (the LMS's own category and questions, added to the course as a learning object with the LMS's own code) is made and is **hidden** until the administrator reads it and makes it visible. An FAQ that exists is never opened or changed. Nothing half made is left if something fails; two clicks cannot make two FAQs at once.
- Throwing the draft away puts its questions back in the waiting list.
- Audit: `faqs_drafted`, `questions_dismissed`, `faq_created`, with counts and titles; never question or answer text.
- Drafting is one AI call and counts against the hourly limit; making the FAQ makes no call.

## Pictures in a new course (versions 1.7 to 1.9)

A lesson can have **as many pictures as it needs** (up to `coursecreator_max_images`, 10 by default, never more than 12), each put **where the author wants it in the lesson**: at the top, or after any heading, list or paragraph. On the edit page of a course draft, each lesson has a **Pictures for this lesson** box.

- **Add a picture** adds a place for one (free; nothing is made yet). **Add a picture for each section** adds a place at the top and one after each heading, each named after its section (a lesson with no headings gets one after every fourth block). **Make the empty pictures with AI** makes the empty places **one after the other**: each picture appears on the page as soon as it is ready ("Making picture 2 of 5…"), the page is not reloaded, and **Stop after this picture** keeps what was made and leaves the rest for later. A refusal or an error stops the rest, says why in plain words and keeps what was made before it. **Make this picture with AI** makes one in place, and **Make another** replaces it. (Without the script, or in a browser that cannot run it, the same buttons work as before: the page reloads, up to 4 pictures at a time.)
- **The AI picture** is made from the words the author gives for that picture (otherwise the lesson summary, then the title) and the lesson title only. **The lesson text, the source material and anything about learners are never sent.** The picture service is told to put no text in the picture and to show no logos and no real people. **Every picture the AI makes carries the words "AI Generated" in its bottom right corner, burned into the picture** (white letters on a dark strip), so nobody takes it for a photograph and the label goes wherever the picture goes. Pictures the author uploads are not marked: they are the author's own.
- **Change it.** Making another replaces the picture only when the new one is ready, so a refusal or an error keeps the old one. The author can **upload their own** PNG, JPEG or WebP into a place, **move** a picture (the place list), edit its **alt text** (what a person who cannot see it reads), or **remove** the picture and its place.
- **What is kept.** Every picture is read as a picture and drawn again as a JPEG at most 1280 pixels wide (anything else a file can carry is dropped; a file that only has a picture's name, a GIF, an SVG or a PHP file is refused). It is kept for the draft in `files/appLms/coursecreator/<draft>/` under a random name, and shown to the author through the plugin, which checks the draft is theirs (not at a public address). When the course is created, each is copied to `files/common/users/ai-<course>-<name>.jpg`, where the LMS's own editor keeps page pictures, and the lesson page gets `<img src="/files/common/users/..." alt="...">` at its place. The draft's own copies are deleted when the course is created or the draft is thrown away; a picture of a lesson that was removed is deleted when the draft is saved. A place that was never filled makes no hole in the page.
- **SCORM export of a draft** (needs ScormConverter 1.2): the pictures are in the package, at their places, as files of each lesson. With an older converter the export has no pictures (it never shows a place as text).
- **Cost.** A picture is counted in the the Knowledge AI Assistant monthly allowance, in tokens, as "Course Creator" (what the picture service reports; 4000 when it does not say). Each administrator is limited to `coursecreator_hourly_image_limit` pictures an hour (default 20). No picture is made unless the author presses a button.
- **Switching off.** `coursecreator_images` = off hides the AI picture buttons (places and uploads still work). Without a picture key in the Knowledge AI Assistant the box says AI pictures are not available.
- Audit: `course_creator.image_made`, `image_uploaded`, `image_removed` (draft, lesson and picture number only, never the words) and the course audit counts the pictures.
- Drafts made when a lesson could have only one picture read the same way: the one picture is the first, at the top.

AI pictures can show odd or wrong things: the author must look at each one. The picture service decides what it will draw; if it refuses a description the author gets a plain message and changes the words.

## Safety

- **Permission**: the screen needs the Course Creator menu permission; every course id and draft id from the request is checked against the administrator's own course list and tenant before anything is read or changed. A draft of a course that does not exist yet can only be opened by the one who made it.
- **Tenants**: drafts carry the tenant; every read and write is limited to the current tenant, whatever id is asked for. The platform site sees only its own drafts.
- **Changes**: only by POST with a per-session token. Everything is audited without the text: `course_creator.questions_drafted`, `outline_drafted`, `course_planned`, `lesson_drafted`, `lesson_stopped`, `test_created`, `faqs_drafted`, `questions_dismissed`, `faq_created`, `image_made`, `image_uploaded`, `image_removed`, `course_created` (with the counts), `description_applied` (with the old and new description), `draft_discarded`, `error`.
- **What reaches the LMS**: titles have quotes, backslashes and tags removed (the LMS course code puts some fields into SQL without escaping them), and lesson text is escaped before it becomes a page; only headings, lists and bold are made.
- **Source material** of a new course is kept in the draft only until the course is created or the draft is discarded. Text pasted for an existing course is never kept.
- **Output**: everything the AI wrote is shown escaped. In the CSV export a cell that starts with `=`, `+`, `-` or `@` is prefixed so a spreadsheet shows it as text.
- **Cost**: every call is counted by the Knowledge AI Assistant under `coursecreator` and respects the site's monthly allowance. Each administrator is limited to `coursecreator_hourly_limit` AI calls an hour (a plan, a lesson, a set of questions each count as one). A whole course of 3 modules of 3 lessons is 1 plan plus up to 9 lessons.
- Questions, answers and lesson text are never written to a log.

**Audit log.** Every event this plugin writes, including refusals and failures (with a reason code, never the words), is listed in `plugins/KnowledgeAssistant/AUDIT.md`; a test keeps that list and the code the same.

## Settings

| Setting | Default | Meaning |
| --- | --- | --- |
| `coursecreator_enabled` | on | switch of this plugin |
| `coursecreator_max_material_chars` | 12000 | most characters of course text given to the AI for one draft |
| `coursecreator_max_questions` | 15 | most questions in one draft |
| `coursecreator_hourly_limit` | 30 | AI calls one administrator can make in an hour |
| `coursecreator_images` | on | off hides the AI picture button (uploads still work) |
| `coursecreator_hourly_image_limit` | 20 | AI pictures one administrator can make in an hour |
| `coursecreator_max_images` | 10 | most pictures in one lesson (never over 12) |

The provider, key and model are the Knowledge AI Assistant's.

## Install

1. The Knowledge AI Assistant 2.0 or later must be installed and active (the Plugin Manager enforces it).
2. Install and activate **CourseCreator** in the Plugin Manager. It makes one table, `coursecreator_drafts` (scripts for MySQL and MSSQL in `db/`). Updating from 1.0.0 needs no change to the table.

## Not in this version

- Video and files inside a created course. The created course has text lessons with an optional picture each; the author adds the rest in the course administration.
- Writing all the lessons in one click (each lesson is one call, so the author controls the cost and the time).

## What has not been run

The tests below use no database and no AI provider. The step that creates the course calls the LMS's own `CourseAlms::insCourse()` and its learning object code (`OrgDirDb`); it has been checked against the source (every value `insCourse()` reads is set, a test fails if a new one appears) but **not run on a real LMS, on MSSQL or on MySQL, or with a real AI key**. The first run on a test site should create one small course and check: the course exists in preparation status, the lessons are in folders in the right order, the text reads well, and the course shows in the author's course list.

**FAQs (1.6)** have been checked only by the unit tests so far (below); see the harness notes in the commit for the database and HTTP runs. Not run on a real LMS: open the new FAQ in the course administration and read it before making it visible.

## Tests

    php plugins/CourseCreator/tests/course_creator.php

The streaming of a lesson (the pieces, a stop, the saved text, the page and its script) was also run over real HTTP, with the real controller and a real browser, on MySQL and MSSQL, by `tests/cloud-docker/stream_cc_smoke.php` (kept on the `test/cloud-docker-harness` branch).

The checks cover the text helpers, the checks on what the AI writes, the exports, the tenant separation of the draft table, the service (who may use a course or a draft, what the AI is given, what is changed), the values handed to the LMS course code, and the escaping of the screens. They were also run against deliberate breaks of the code (about 70 in all), and each break made them fail except one that cannot change the result.

## Old drafts (version 1.9)

A draft is a working copy: it holds the text the author gave the AI and the pictures made for it. The scheduled cleanup (the Knowledge AI Assistant's "AI Maintenance Task") deletes a draft, with its pictures, that has not been touched for `coursecreator_draft_days` (180 by default; 0 keeps them), except one that is being turned into a course. The course itself and the pictures published with it are not affected.

## Files for learners (version 1.9)

A lesson can have **files learners download**: a handout, a worksheet, a template. On the edit page of a course draft each lesson has a **Files for learners** box: choose a file and press **Attach this file**; the name learners see can be changed, a file can be downloaded again by the author, and **Remove this file** takes it off. When the course is created each file becomes a **file lesson** (the LMS's own "file" learning object) right after its lesson, stored in the LMS's lesson files folder, so it is downloaded, tracked and removed like any file added by hand.

- **Allowed:** PDF, Word (.docx), Excel (.xlsx), PowerPoint (.pptx), OpenDocument (.odt, .ods, .odp), text, CSV and RTF, up to `coursecreator_max_file_mb` MB each (10 by default, 50 at most) and `coursecreator_max_files` per lesson (5 by default, 10 at most). The site's own list of accepted upload types (`file_upload_whitelist`) is honoured as well.
- **Checked, not trusted by name.** Every file is opened and looked at. **Refused:** programs, scripts, web pages and archives; the old binary Office formats (.doc, .xls, .ppt) and macro-enabled ones (.docm and the like), because a macro cannot be told from outside; Word, Excel, PowerPoint and OpenDocument files that hold macros, embedded programs or embedded objects; a PDF that holds scripts, launches programs, embeds files or uses forms scripting (even when the names are hidden with #-codes); a file that is not what its name says. The refusal says so in plain words and keeps nothing.
- **The AI never reads these files and they are never sent to it.** They are kept for the draft, under random names in `files/appLms/coursecreator/<draft>/`, shown to the author only through the plugin (a download, never inside the page, which checks the draft is theirs), and deleted when the course is created, the draft is thrown away or the scheduled cleanup removes an old draft.
- **Not in a SCORM export** of a draft (the page says so when the converter is installed); the course made from the draft has them.
- Audit: `course_creator.file_attached` (kind and size only) and `file_removed`; never the name or the content. If a file cannot be added when the course is created, the course is still made and the message says how many files to add by hand.
