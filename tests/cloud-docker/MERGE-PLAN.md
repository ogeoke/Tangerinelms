# Merging the AI work: the plan

Nothing has been merged into the original LMS, and no pull request is open. Every step below is yours to start. Written for someone who does not read code.

## What there is now

The AI work is **one branch**, in your own copy of the LMS (`ogeoke/Tangerinelms`): `feature/ai-in-knowledge-assistant`, or, with the new lesson editor of the Course Creator (a block editor like a course authoring tool, version 2.2), **`feature/course-creator-blocks`**, which is the first branch plus the editor and nothing else (it can be fast-forwarded into the first when you decide). Merge the one you want released. It contains everything before it (the older chain of 16 branches, `fix/courseAlms-and-0-mssql`, `fix/scheduler-task-runs-mssql`, `fix/ai-forms-signature`), so **you merge this one branch**. The older `feature/ai-*` and `feature/course-*` branches stay in the copy as history; do not merge them one by one any more.

Compared with the original LMS (`master`), it changes **279 files**, about 31,000 lines added. **30 of them are outside `plugins/`** (the rest, about 250, are inside the three plugin folders):

- the SQL Server fixes of `fix/courseAlms-and-0-mssql` (13 small files in `lib/`, `appCore/`, `appLms/`);
- the scheduler: `scheduler/Kernel.php`, `scheduler/AbstractTask.php`, new `scheduler/Tasks/AiMaintenanceTask.php`, and one new migration, `Migrations/Version20261018000001.php`, that adds the "AI Maintenance Task" to the scheduler (once a day; it deletes what the AI features keep for a number of days);
- a second new migration, `Migrations/Version20261022000001.php`: the 39 English texts of the new user selector and report columns screens, so they can be translated in the Language management (works on MySQL and SQL Server, safe to run twice);
- the mobile API: `api/lib/api.course-assistant.php` (new), `api/lib/api.knowledge-ai.php`;
- **small hooks that put the AI help inside screens the LMS already has**: `appLms/modules/test/test.php` + `templates/standard/layout/appLms/test/test_questions_list.html.twig` (button in the question list of a test), `appLms/modules/faq/faq.php` (link in the FAQ list), `appLms/modules/scorm/scorm.php` (button on the SCORM upload) and `appLms/admin/views/course/maskcourse.php` (the New course form). Without the plugin they change nothing on screen.
- **new designs of three existing screens (presentation only; no field, route or saved value changed)**: the user selector (`appCore/views/multiuserselector/show.html.twig`, `widget/userselector/views/userselector.php` for the older selector, and a one-word safety default in `appCore/controllers/UserselectorAdmController.php` for a new selection with the Everyone choice) and the columns step of the report builder (`appLms/admin/modules/report/report.php`, new `report_columns_design.php`).

Everything else is inside `plugins/`:

| Plugin | What it is now |
| --- | --- |
| `KnowledgeAssistant` 2.0.2 | One plugin for: the AI settings (provider, key, model ...), the usage counters and limits, the knowledge chat, and **the learner's course help** (it used to be the plugins "AI Core" and "Course Assistant", which no longer exist) |
| `CourseCreator` 2.2.0 | An AI symbol inside the existing test, FAQ and SCORM upload screens and on the New course form; no menu entry of its own. It also holds the SCORM Converter (the former separate plugin) |
| `AdminInsights` 1.1.1 | Admin Area > E-learning > Admin Insights (AI); uses the Knowledge Assistant's AI settings |

## Order

1. Merge `feature/ai-in-knowledge-assistant` into the branch you release from (one pull request of about 230 files, or review it in the plugin folders one at a time).
2. In the Plugin Manager: install and activate Knowledge Repository (if you use the knowledge chat), Knowledge AI Assistant, then Course Creator and Admin Insights. Enter the AI key once on the Knowledge AI Assistant's Settings tab. The usage and limits screen has its own entry, **Admin Area > Contents > AI Usage And Limits** (super administrator only). A site that already had version 2.0.0 gets that entry by pressing **Update** on the Knowledge AI Assistant in the Plugin Manager; administrators see it the next time they sign in.
3. Follow `plugins/KnowledgeAssistant/ROLLOUT.md` section 7 (the first week).

## Checks (the test kit, branch `test/cloud-docker-harness`)

`SKIP_DOCKER=1 bash tests/cloud-docker/run_all.sh` runs the unit tests of the plugins and every database script on MySQL 8 and SQL Server 2022 (it expects the two databases running, see `tests/cloud-docker/README.md`). `node demo/check_demo.js <address>` (branch `test/railway-demo`) tries the screens in a real browser on the demo site.

Last full run: all unit tests, and all database scripts on both databases, passed; the browser check on a freshly built demo site passed (22 checks). After that, only the usage-screen menu entry (version 2.0.1) was added: the unit tests and the texts check were run again and pass, and the entry was tried in the demo LMS with the real Plugin Manager (Update adds it once, three updates in a row do not add it twice; it opens the usage screen). The database scripts were not run again for that change.

**Nothing real was used:** the demo and every test use invented data and a pretend AI; no real key was ever entered. If you keep the demo on Railway, give it no real keys (see the Railway security notice of 22 October).

## Other branches

- `feature/course-creator-blocks`: the lesson editor (see `plugins/CourseCreator/README.md`, "The lesson editor"). It retires the old lesson form of the course draft (its page and two scripts are gone; the controller actions of the AI picture buttons are kept for when they come back as a block) and adds a database test and five unit tests. It also fixes a defect found by running the course creation in a real LMS: the lessons were not added to the new course's tree.
- `test/railway-demo`: the demo site on Railway (the AI branch plus `Dockerfile` and `demo/`). Never merge it.
- `test/cloud-docker-harness`: the test kit. Not meant to be merged into the product.
- `fix/reports-and-compliance`, `fix/reports-tenants`, `feature/better-recommendations`: not AI work; see the notes of the earlier plan in the history of this file.
