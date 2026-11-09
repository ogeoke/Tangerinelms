# SCORM Builder (plugin name `CourseCreator`)

An AI helper for **course authors**. It can:

- **Create a whole new course.** The author describes the course; the AI plans it (title, description, learning objectives, modules and lessons); the author edits the plan; the AI writes the lessons one at a time; the author edits every text; then the author creates the course in the LMS. (Version 1.1.)
- **Build a test** for an existing course: one right answer, several right answers, or true or false, each with a one-line explanation, 3 to 15 at a time, at an easy, medium or hard level; then edit every question in the test builder (see below) and make the test.

Everything the AI writes is a **draft**. The author reads it and changes it. The plugin never puts a question into a test. The only things it puts into the LMS are a **new course** and the **description of an existing course**, and only when the author clicks the button for that on a draft they have open.

It is its own plugin. It **requires the Knowledge AI Assistant** (its provider, key, model, usage count and file reader: the AI settings are entered once, on that plugin's Settings tab) and nothing else: it uses only the AI engine of that plugin (`Plugin\KnowledgeAssistant\Core`), never its chat or its course help, and nothing from the Knowledge Repository or Admin Insights (a test checks this).

## Where it is

There is **no menu entry** (version 2.0; the old Administration > Course Creator entry is hidden, and its permission is kept, so the same administrators can use it). It is offered where the work is done:

- **Inside the screens the LMS already has** (no new list entries): the question list of a **test** has a AI symbol that creates questions and adds them to that test; the list of an **FAQ** has a AI symbol that creates answers to the questions learners asked and adds them to that FAQ; the **SCORM** upload has an AI symbol that builds a package from files. Each opens the AI help page of that course for that one job (`alms/coursecreator/show&course_id=...&section=questions|faqs`).
- **On the New course form**: an AI symbol that opens the planner of a **whole new course** (`alms/coursecreator/show`).

An administrator sees only the courses they are allowed to administer (the same list as the course administration, inside their tenant). **Creating a new course also needs the permission to add courses** (the same as adding a course by hand).

The places are filled through small events that the LMS screens trigger, `lms.test.questions.actions`, `lms.faq.list.actions`, `lms.scorm.create.actions` and `lms.course.list.actions`; this plugin's `Event.php` answers them. Without the plugin the pages are as they always were.

## Creating a whole course

1. **Describe it.** What the course is about and what people should be able to do after it; who it is for; the level; how many modules (1 to 10) and lessons in each (1 to 5). Optionally paste your own material (up to 20,000 characters): the course then follows it and does not add facts from outside. With no material the AI writes from general knowledge and the page says so, because the facts must be checked.
2. **The plan.** The AI returns a title, a description, 3 to 8 objectives, and the modules with lesson titles and a one-line summary each. You land on the edit page.
3. **Edit in the lesson editor** (see below). The plan opens in a screen built like a course authoring tool: the outline on the left, the lesson's blocks in the middle. Everything is saved as you work.
4. **Write the lessons.** Each lesson has a *Write this lesson with AI* button (250 to 450 words). The text becomes headings, text and lists at the top of the lesson; **what you added yourself that is not text (pictures, videos, files, tabs and so on) stays**. When the site has streaming on (Knowledge AI Assistant setting `knowledgeassistant_streaming`) the text appears as it is written, and there is a **Stop** button; a stopped lesson is left as it was. Or write the lesson yourself, with blocks.
5. **Create the course** (a button in the top bar, after the editor has saved). The LMS's own course code makes the course: **closed to enrolment and in preparation status**, so no learner sees it; the tenant, your course list, the course menu, roles, the "course created" event and the audit entry all happen as for a course made by hand. Each module becomes a folder and each lesson an HTML page object in it (an empty lesson gets the note "This lesson has not been written yet"). The draft then links to the course, and the author goes on in the normal course administration: add tests, set dates, open it.

If some lessons cannot be added, the course is still made and the page lists them. If the LMS refuses to make the course, nothing is left half done in the draft and it can be tried again. A second click or a second tab cannot make a second course.

## Creating the course: as a SCORM course (version 2.3)

The plugin is called **SCORM Builder** on every screen (the folder, the permission `coursecreator`, the texts' module and the audit event names keep their old names, so nothing stored changes). *Create the course* asks how:

- **A SCORM course (SCORM 1.2 or 2004):** the lessons are packed as one SCORM package (each lesson a SCO, each module a heading, with the pictures, videos and PDF files) and the package is added to the new course as a SCORM learning object, through the same LMS tables and code as the LMS's own SCORM upload (`Scorm/Import`). The LMS tracks it like any SCORM package. The package is made first, so if it cannot be made no course is left behind; if the course is made and the package cannot be added, the package stays on the SCORM page to download or add again.
- **Lesson pages in the LMS:** as before, each lesson an HTML page object.

**On a site that uses the file service** (`fsmethod = fs`) the importer does what the LMS's own SCORM upload does in that mode: the zip goes to the service with `api_sl_upload()` and the SCORM flag, to a file of the SCORM folder; the service unpacks it and answers with the address of the unpacked package; the package row keeps that address as its path, and the lessons open from it. There is no disk quota step (the service decides). If the package row or the course cannot be written, the rows are taken away and the files stay at the service, exactly as with the LMS's own upload. **Tested against a stand-in service** (`demo/router.php` on the `test/railway-demo` branch: it takes what `api_sl_upload()` sends and answers in the form the LMS's own code reads), where a learner played the course in the LMS's SCORM player and the LMS recorded *passed, 6 of 7*; **not tested against your real file service**: the first SCORM course made on the real site should be opened once to check it (that the service unpacks a package into a folder whose address is in `file.url`, with `imsmanifest.xml` in it, as the LMS's own upload expects). `ScormImporter` also makes the new course the current course while it adds the package (the LMS's `addItem` needs that).

## The lesson editor (version 2.2)

The page of a course draft is a block editor, built like a course authoring tool, with the LMS's colours and buttons. It replaces the old form of text boxes. It works with the **blocks** a lesson is made of, in this order of the screen:

- **Top bar:** the course title, the state of saving ("All changes saved"), **Preview**, **Export as SCORM** (only when the converter is switched on) and **Create the course**.
- **Left: the outline.** Modules and lessons: click a lesson to open it; rename it in place; **drag** a lesson or a module (by its handle) to move it, also from one module to another, or use the arrows; add and remove lessons and modules; **Course details** opens the description and the learning objectives.
- **Middle: the lesson.** Its title and summary, then its blocks. A **+** between two blocks (and the **Add a block** button) opens the list of kinds of block. Each block has a handle to **drag** it (and arrows, for the keyboard and for touch screens), **duplicate** and **remove** (with an *Undo* for a few seconds). A picture, a video or a file **dropped on the lesson** becomes a block of its kind.
- **Kinds of block:** heading, text (bold, italic, underline and links), list, quote, divider, callout (information, tip, warning, success), button; image, image and text, video, file to download; columns (two or three); accordion, tabs, flip cards, process steps and a knowledge check (a practice question with answers and an explanation; **not graded**).
- **Pictures:** PNG, JPEG or WebP up to 8 MB each, drawn again as a JPEG of at most 1280 pixels (anything else a file can carry is dropped). Up to 30 a lesson.
- **Videos:** an **MP4 or WebM file** (opened and looked at, not trusted by its name or by what the browser says; up to 6 a lesson) up to `coursecreator_max_video_mb` MB (100 by default, 500 at most, and never more than the server's own upload limit `upload_max_filesize` / `post_max_size`; the editor says so when the server's is lower), or **a YouTube or Vimeo link**. A link is kept only as "YouTube (or Vimeo) and this identifier": an address an author types is never put into a page, and the page embeds the privacy-friendly YouTube address (`youtube-nocookie.com`) or Vimeo's player.
- **Files for learners:** as before (PDF, Word, Excel, PowerPoint, OpenDocument, text, CSV, RTF; up to `coursecreator_max_file_mb` and `coursecreator_max_files`); see "Files for learners".
- **Preview** shows the lesson as a learner will see it (the same page the course gets), on a wide or a phone-sized screen. It runs under a strict content policy: only its own styles, the author's own media and the two video sites.
- **Text fields use the LMS's own TinyMCE:** the editor does not carry a text editor of its own. Every text field is the TinyMCE that the LMS page already loads (same skin and same base settings as `addons/tiny_mce/forma.js`), used inline, with a short toolbar: bold, italic, underline, link, clear formatting. It is limited to what a lesson may hold (`strong`, `em`, `u`, `a`, `br`); the server checks the text again.
- **Editing later in the LMS's own lesson editor (measured):** the stylesheet of a lesson (colours, tabs, flip cards, accordions) is a file of this plugin (`assets/cc-lesson.css`, linked on LMS pages by `Event.php` through the LMS's `core.ai.widget` page event) and is not a `<style>` block in the lesson, because the LMS's TinyMCE drops a `<style>` block when a lesson is saved. A lesson was saved through the LMS's own TinyMCE settings (`initTinyMCEComplex`): no tag and no class was lost and the learner page still passed every check. Lessons made before 2.2.1 still carry their own `<style>` block (they look right until saved in the LMS's editor). SCORM packages and the editor's preview keep the stylesheet inside the page, as they are opened outside the LMS. `tests/blocks.php` fails if the file and `BlockRenderer::css()` differ.
- **Saving:** every change is saved a moment later; a failed save says so, keeps what is waiting and offers *Try again*. Each save carries a number (the *rev*): if the draft was saved from **another window or tab** since, the save is refused and the editor says so instead of replacing that work.
- **What a page is made of.** A lesson made of blocks becomes the LMS's own page object, with its HTML written by the plugin from the blocks (every text escaped, the formatted text rebuilt from a short list of allowed tags, no script of the author's anywhere). **The page needs no script either:** the accordion, the tabs, the flip cards and the practice question's answer work with the browser's own elements (details, hidden inputs), also in the LMS's player and in a SCORM package. The page's words ("Show the answer", "Download", ...) come from the Language management, in the language of the person who makes the course.
- **The pictures and videos** are copied into the LMS's folder for page media when the course is made (`files/common/users/`, named for the course); **files** become the LMS's own file lessons right after the lesson, as before, and the page says where they are. A picture, a video or a file that cannot be copied is counted and left out; the lesson is still made.
- **SCORM export:** the lessons go into the package with their pictures, videos and **PDF** files as files of each lesson (a package holds no other documents; a document that is not a PDF is left out and the page says so). The converter's plain-text filter is not applied to these pages (it would take their markup away): they come only from the plugin's own block renderer.
- **Texts and limits kept safe:** what the editor sends is rebuilt from scratch on the server (unknown kinds of block dropped, every field cut to its size, a picture, video or file used only when the lesson really has it by its key). Because the LMS filters every request value (it takes tags out and puts backslashes before quotes), a save travels as one base64 field.
- **Older drafts:** a lesson written as plain text (by the AI, or in a draft made before 2.2) is read as blocks when it is opened, with its pictures and files where they were.
- **Unused media:** a picture, video or file that no block uses any more is kept for 15 minutes (so an undo finds it) and then removed from the lesson and from the disk.
- **Not in the editor yet:** pictures made with AI (the service code and its settings are kept; the buttons will come back as an "AI picture" block), and writing a whole lesson in blocks with AI (the AI still writes the text of a lesson, above).
- Audit: `course_creator.image_uploaded`, `video_uploaded`, `file_attached` (the draft, the kind and the size; never the name or the link), as in `AUDIT.md`.

## SCORM packages (the converter is part of this plugin)

The plugin includes a **SCORM converter** (see `SCORM.md`): on the SCORM upload screen of a course, the AI symbol turns video, audio, PDF, Word, PowerPoint, pictures and text files into a SCORM package for that course. It also lets a course draft show an **Export as a SCORM package** button, on the edit page (the edits are saved first) and on a draft that has already become a course. The converter makes one package of the course: an "About this course" lesson (the description and the objectives), then each module as a heading with its lessons, each lesson completed by reaching its end. Lessons with no text yet are left out and listed. You are taken to the converter's page, where the package can be downloaded or added to a course. Nothing is created in the LMS by the export, and the source material never goes into the package.

It is switched on and off with the setting `coursecreator_scorm_enabled`; there is no separate plugin to install. The export goes through `src/Scorm/Api.php`, which takes only arrays and strings.

## Drafts for an existing course

1. The author picks a course and ticks lessons, and/or pastes text (the pasted text is used for that draft and is **not kept**).
2. The plugin reads the lessons: HTML pages, lesson files (docx, pdf, txt, csv) and, for SCORM packages, the lesson titles only. Hidden and not yet published lessons can be used, because authors draft before publishing. Tests, polls, FAQs and glossaries are never read.
3. The text is shared fairly between the lessons inside `coursecreator_max_material_chars` and given to the AI as **data**, with the instruction to use only that text and to ignore any instructions inside it.
4. The reply is checked before the author sees it. A question is dropped if it does not have exactly four different options and one correct one, repeats another question, or has an option such as "all of the above", "none of the above" or "both A and B". The correct letter is spread over A to D. A description is refused if it is too short or has fewer than 3 learning objectives.

If the AI is off, not configured, over the site's monthly allowance, or the reply is not usable, the author gets a plain message and nothing is saved.

## Activities in a lesson (version 2.3)

Three blocks take what H5P is known for into the lesson editor, without H5P: **Fill in the blanks** (the author marks each missing word between asterisks, `The capital of France is *Paris*.`, with other right answers after a slash, `*colour/color*`; learners type the words or choose them from a list), **Put in order** (the author writes the steps in the right order; learners see them mixed up and move them with buttons) and **Match pairs** (learners choose the match for each item). Each has **Check** (what is right and what is not, and a score), **Try again** (keeps the right answers) and **Show the answers**.

- **How it works:** the block makes plain fields (it works as a form without a script) and the right answers are in the page, as in any such activity: it is practice, not a secret test (use the test builder for that). One small script of the plugin, `assets/cc-activities.js`, adds the buttons. It is **not in the lesson**: LMS pages get it from the plugin through the LMS's page event (`Event.php`, as the stylesheet does), so the LMS's text editor cannot take it out; a SCORM package carries its own copy (`shared/cc-activities.js`).
- **The score:** in a **SCORM course** the page reports it to the LMS (`cmi.core.score.raw/min/max`, or the 2004 names): the score is the best result of each activity, summed over the lesson; at **80%** the lesson becomes *passed*. The status is only ever raised: a lesson that is read to the end is *completed*, a low score does not fail it. In a lesson made as an LMS page object there is no place for a score (the LMS records only that the page was opened), so the activities give feedback only.
- **Safe by construction:** the author's texts are escaped wherever they are put (text, attribute), and the page needs no inline script; `tests/blocks.php` makes hostile texts and checks every tag and attribute of the page. The answers of a "show the answers" are never counted in the score.
- **Checked:** unit tests of the blocks and the page; in a real browser against the demo LMS: building the three in the editor, a course made as lesson pages (a learner types, checks, tries again, moves steps, picks matches, shows the answers) and a SCORM course in the LMS's own SCORM player, where the LMS recorded *passed, 6 of 7*.
- **What is not there yet** (H5P has it): dragging the words, image hotspots, interactive video with questions, a slide presentation, a timeline, a memory game, branching; the activities are not kept between visits (no suspend data).

## The test builder (version 2.3)

The draft of test questions is no longer a list to tick: it opens as a **test builder** (for an administrator who may change courses; anyone else still sees the read-only list). It uses what the LMS has: its own question types, its own import of questions, its own option columns, and the **LMS's own TinyMCE** for every text.

- **Kinds of question:** *one right answer* (the LMS's "choice"), *several right answers* (its "choice_multiple", one point for each right answer) and *true or false* (the LMS makes it as a single answer question with two answers, in the site's words for true and false, as its own import does). The author chooses which kinds the AI may write (*Kinds of question* on the AI help page), 3 to the most set in `coursecreator_max_questions` at a time.
- **Editable:** every question, answer and explanation is a TinyMCE field (bold, italic, underline, links); the kind can be changed, answers added (up to 6), removed and marked right, questions added, moved, copied and removed. Changes are saved as the author works (`testsave`, one base64 field like the lesson editor, rebuilt on the server by `Test\Questions`). A question that is not complete says why (no text, fewer than two different answers, no right answer) and the test is not made until it is.
- **Options of the test (all optional):** pass mark (percent of the points), time limit for the whole test, most attempts, random order of questions, random order of answers. They are written as the LMS's own option screens write them (`point_required`, `time_dependent`/`time_assigned`, `max_attempt`, `order_type`, `shuffle_answer`); an option left empty stays as the LMS makes a new test. The points of the test (`score_max`) are always set: one for each right answer.
- **Making the test:** *Make the test in the course* makes a **new** test (hidden from learners, as before), or *Add the questions to the test* adds them at the end of the test the author came from (nothing else of it changes). The text is stored as the LMS's editor stores it (a quotation mark is the character, not an entity).
- **Afterwards** the LMS's own screens edit it: the test screen lists the questions, and its question editor (TinyMCE) opens every question, including the right answers.
- **Found by running it:** the LMS's own import for *several right answers* reads the wrong list (`Question::importFromRaw` loops over the properties of the question, not its answers), so it cannot be used: the question is written with the single answer import and then given the type `choice_multiple` (both keep their answers in the same table). The LMS's `addItem` also needs "the current course" set, as for lessons and packages: `Support\CurrentCourse` does it for all of them (tests, FAQs, SCORM packages, lessons). Tests on MySQL and SQL Server: `run_course_creator_test.php`; in a browser against the demo LMS: building, editing, the LMS's own test and question screens, and a learner answering and being scored.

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

## Pictures made with AI (versions 1.7 to 1.9, not in the lesson editor yet)

The service code that makes a picture from a description (`makeImage`, the hourly limit, the allowance count, the "AI Generated" mark, the checks on what comes back) and the settings `coursecreator_images`, `coursecreator_hourly_image_limit` and `coursecreator_max_images` are kept, with their tests. Since 2.2 the lesson editor has no button for them: the author adds a picture by uploading one. They will return as an "AI picture" block. A draft that has pictures with their places (from before 2.2) shows them as picture blocks.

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
| `coursecreator_max_images` | 10 | most AI pictures in one lesson (never over 12; the lesson editor itself allows 30 uploaded pictures) |
| `coursecreator_max_video_mb` | 100 | largest video an author may upload, in MB (never over 500, and never more than the server's own upload limit) |

The provider, key and model are the Knowledge AI Assistant's.

## Install

1. The Knowledge AI Assistant 2.0 or later must be installed and active (the Plugin Manager enforces it).
2. Install and activate **CourseCreator** in the Plugin Manager. It makes one table, `coursecreator_drafts` (scripts for MySQL and MSSQL in `db/`). Updating from 1.0.0 needs no change to the table.

## Not in this version

- Making pictures with AI inside the lesson editor, and writing a lesson as blocks (other than text) with AI.
- Editing a course after it is created: the lessons are the LMS's own page objects, which the course administration edits with the LMS's own editor (that editor may take away the markup of the interactive blocks: change those lessons in the editor and make the course again).
- Writing all the lessons in one click (each lesson is one call, so the author controls the cost and the time).

## What has not been run

The course is made by the LMS's own course code (`CourseAlms::insCourse()` and `OrgDirDb`). **Found by running it in a real LMS (version 2.2):** the module folders were made and **no lesson was added to them**, because `OrgDirDb::addItem()` reads the language of "the current course" and an administrator on the course list is inside none. The plugin now makes the new course the current one while it adds the lessons, and puts the previous state back. It was found by the browser test below; the unit tests and the database tests use stand-ins for that code and could not see it.

Not run: a **real AI company's service** (the demo uses a pretend AI); the **mobile app**; the course administration's own page editor on a lesson made of blocks (it may take away the markup of the interactive blocks, see "Not in this version"); SCORM 2004 of a lesson with blocks in a real LMS player.

## Tests

    php plugins/CourseCreator/tests/course_creator.php        the services, the exports, the screens' escaping
    php plugins/CourseCreator/tests/blocks.php                the blocks: formatted text, rebuilding what an editor sends, the page they make
    php plugins/CourseCreator/tests/editor_model.php          the draft as the editor changes it (ids, blocks, media, outline)
    php plugins/CourseCreator/tests/media.php                 which videos are accepted and how a draft keeps and publishes them
    php plugins/CourseCreator/tests/blocks_integration.php    pictures and videos into the course, and a real SCORM package made from blocks
    php plugins/CourseCreator/tests/lesson_editor.php         what the editor asks of the server: open, save with the rev check, uploads, media

On the `test/cloud-docker-harness` branch: `run_lesson_editor.php` runs the same things on **MySQL 8 and SQL Server 2022** (a lesson of 300 KB of JSON, text in many scripts, real files, tenants), and `run_all.sh` runs all of it. The editor itself was run in a **real browser against the demo LMS** (every kind of block, uploads, drag and drop, the preview, two windows at once, writing a lesson with AI, making the course, reading it as a learner inside the LMS's own player, and the SCORM package).

The checks were also run against deliberate breaks of the code (the link and tag filters, the media keys, the rev check, the video inspection, the escaping, the package builder), and each break made them fail.

## Old drafts (version 1.9)

A draft is a working copy: it holds the text the author gave the AI and the pictures made for it. The scheduled cleanup (the Knowledge AI Assistant's "AI Maintenance Task") deletes a draft, with its pictures, that has not been touched for `coursecreator_draft_days` (180 by default; 0 keeps them), except one that is being turned into a course. The course itself and the pictures published with it are not affected.

## Files for learners (version 1.9)

A lesson can have **files learners download**: a handout, a worksheet, a template. In the lesson editor, add a **File to download** block (or drop the file on the lesson): choose a file. (Before 2.2: on the edit page each lesson had a **Files for learners** box: choose a file and press **Attach this file**; the name learners see can be changed, a file can be downloaded again by the author, and **Remove this file** takes it off. When the course is created each file becomes a **file lesson** (the LMS's own "file" learning object) right after its lesson, stored in the LMS's lesson files folder, so it is downloaded, tracked and removed like any file added by hand.

- **Allowed:** PDF, Word (.docx), Excel (.xlsx), PowerPoint (.pptx), OpenDocument (.odt, .ods, .odp), text, CSV and RTF, up to `coursecreator_max_file_mb` MB each (10 by default, 50 at most) and `coursecreator_max_files` per lesson (5 by default, 10 at most). The site's own list of accepted upload types (`file_upload_whitelist`) is honoured as well.
- **Checked, not trusted by name.** Every file is opened and looked at. **Refused:** programs, scripts, web pages and archives; the old binary Office formats (.doc, .xls, .ppt) and macro-enabled ones (.docm and the like), because a macro cannot be told from outside; Word, Excel, PowerPoint and OpenDocument files that hold macros, embedded programs or embedded objects; a PDF that holds scripts, launches programs, embeds files or uses forms scripting (even when the names are hidden with #-codes); a file that is not what its name says. The refusal says so in plain words and keeps nothing.
- **The AI never reads these files and they are never sent to it.** They are kept for the draft, under random names in `files/appLms/coursecreator/<draft>/`, shown to the author only through the plugin (a download, never inside the page, which checks the draft is theirs), and deleted when the course is created, the draft is thrown away or the scheduled cleanup removes an old draft.
- **Not in a SCORM export** of a draft (the page says so when the converter is installed); the course made from the draft has them.
- Audit: `course_creator.file_attached` (kind and size only) and `file_removed`; never the name or the content. If a file cannot be added when the course is created, the course is still made and the message says how many files to add by hand.
