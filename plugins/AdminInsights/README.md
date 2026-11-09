# Admin Insights

Ask questions about your own learning data in plain words, such as **"who is overdue on compliance?"**, and get a table back. For administrators.

It is its own plugin. It **requires the Knowledge AI Assistant** (its provider, key, model and usage count, entered once on that plugin's Settings tab) and nothing else: it uses only that plugin's AI engine and no other code from any plugin (a test checks this).

## How it works, and why it is safe

The AI **never writes a database query and never sees any data**.

1. The administrator types a question (up to 300 characters).
2. The AI is given the question and the list of ready-made reports (`src/Report/Catalogue.php`). It answers with one report and its options (a course name, a number of days, a period) as JSON. It is told to ignore instructions inside the question. It gets no learner, no course list and no result.
3. The answer is checked: the report must be in the list, numbers are kept inside the limits of that report, and a course must be **found in the administrator's own course list** (`src/Plan/CourseResolver.php`). If several courses fit ("safety"), the administrator is asked to choose. The AI never gives a course id.
4. The report runs: a fixed, read-only query written in `src/Report/Reports.php`. **Every query of every report carries the administrator's scope** (below).
5. The administrator gets a table, a one-line summary in words, and "how this was worked out". The table can be downloaded as a CSV (a cell that starts with `=`, `+`, `-` or `@` is made text, so a spreadsheet cannot run it as a formula).

A question that no report covers (or that asks about a single named person, or asks to change something) gets "I cannot answer that yet" and the list of reports. Every report can also be run from the list on the screen **without the AI**, so the screen is useful before a key is entered.

## The scope: permissions and tenants

`src/Scope/AdminScope.php`, from the LMS's own rules:

- **God administrator**: every learner and course, **inside the current tenant**.
- **Administrator**: only the learners of their org chart branches and groups (`AdminPreference::getAdminUsersQuery`, the same rule the subscription screens use) and only the courses of their course administration list (`CourseAlms::loadCourse`, which already holds their courses, catalogues, course paths and tenant).
- **Tenant**: `getTenantQuery()` on every table a report reads.
- If the lists cannot be read, or nobody is signed in, the scope is empty and the report is empty (it fails closed).
- The screen needs the menu permission (`view` on `admininsights`), given to administrators and god administrators when the plugin is installed.

The scope is put into every query by the report, not decided by the AI, so a question cannot widen it. A test sends every report through a fake scope and checks that every query contains the learner, course and tenant conditions.

## The reports

| Report | Answers |
| --- | --- |
| `overdue` | Learners who have not completed a course by its due date (compliance), optionally by at least N days |
| `due_soon` | Learners whose course is due within N days |
| `not_started` | Enrolled at least N days ago and never started |
| `expiring` | Completed courses whose completion expires within N days |
| `inactive` | Learners with no login for N days |
| `never_logged_in` | Learners who never logged in |
| `completions` | Completions per course in a period |
| `enrolments` | New enrolments per course in a period |
| `completion_rate` | Per course: enrolled, completed, percentage (lowest first) |
| `learner_progress` | Per learner: enrolled, completed, in progress, not started, percentage (least progress first) |
| `long_in_progress` | Enrolments started at least N days ago and not completed |
| `new_learners` | Learners who registered in a period |
| `active_learners` | Learners whose last login was in a period |
| `unused_courses` | Open courses with no learner enrolled |
| `test_results` | Per test: learners, finished attempts, average score, pass mark, attempts that reached it |
| `question_difficulty` | Per test question: attempts and the share that got points (hardest first) |
| `certificates_issued` | Certificates generated per course in a period |
| `no_certificate` | Completed a course that has a certificate and has not generated it |
| `group_progress` | Per group: learners, enrolments, completed, percentage (lowest first) |

**Overdue** uses the rule of Report > Compliance, written out in `src/Report/Compliance.php` so this plugin does not depend on that code: the due date is the earliest of the enrolment expiry date, the course end date, and the first access plus the course's "days to complete". A course with none of them has no due date and is never overdue. Waiting lists, assessments, courses in preparation or cancelled, and suspended learners are left out.

To add a report: add it to `Catalogue::REPORTS`, add its query to `Reports::run()` with the scope, and add tests. The AI learns about it from the catalogue.

## Limits

| Setting | Default | Meaning |
| --- | --- | --- |
| `admininsights_enabled` | on | switch of this plugin |
| `admininsights_max_rows` | 200 | rows shown on the screen (a CSV has up to 5000) |
| `admininsights_hourly_limit` | 30 | questions one administrator can ask the AI in an hour |

Running a report (from the list or after a question) is limited to 300 an hour per administrator. Overdue and due soon let the database leave out the enrolments that cannot be in the answer (the part of the due date rule the database can decide: see `Reports::dueWindow()`), then apply the whole rule to every enrolment that is left; they look at up to 20,000 of those and say so when a site has more (choose a course to narrow it). Before this, the first 20,000 enrolments of any kind were looked at, in course order, so on a big site learners in later courses were missed: on a test site of 120,000 enrolments the answer was 10,026 overdue when the true number was 19,130. Every AI call is counted by the Knowledge AI Assistant under `admininsights` and respects the site's monthly allowance.

## Audit

Each run is recorded in the audit log as `admin_insights.report_run` (report, whether it came from the AI or the list, the course name or "All", the options, the number of rows), `report_downloaded`, and `declined` (only the length of the question). **The question, the learners' names and the results are never written to the audit log or any other log.**

## Install

1. The Knowledge AI Assistant (2.0 or later) must be installed and active (the Plugin Manager enforces it).
2. Install and activate **AdminInsights**. It makes no tables. It adds the menu entry **Admin Insights (AI)** under the administration menu, for administrators and god administrators.

## Not in this version

- Questions about one named person, or about groups or org chart branches by name (the reports are about courses and all your learners).
- Changing anything (sending reminders, enrolling): this plugin only reads.
- Charts, saved questions and scheduled reports.
- Languages other than English for the screen. The AI reads questions in other languages, but the reports and summaries are in English.

## What has not been run

The tests use no database, no browser and no AI provider. The queries have been checked as text (every one starts with `SELECT`, carries the scope, uses `sql_get_limit()` for paging) but **not run on a real LMS, on MySQL or on MSSQL, and the AI has not been tried with a real key**. The first run on a test site should check, with an administrator who has a limited org chart and a god administrator: that each sees only their own learners and courses, that "who is overdue on compliance?" matches Report > Compliance, and that a tenant sees no other tenant's learners.

## Tests

    php plugins/AdminInsights/tests/admin_insights.php

They cover the options and periods, the due-date rule, the course matching, the AI's answer (including hostile ones: SQL in a course or in the days, a report that does not exist, instructions in the question), the scope (god administrator, administrator, nobody, no courses), every report's output and its SQL, the service (limits, audit without data, refusing a course that is not allowed), the CSV, the screen's escaping, the controller's checks and the independence of the plugin. They were also run against 74 deliberate breaks of the code; each break made them fail.

**Audit log.** Every event this plugin writes, including refusals and failures (with a reason code, never the words), is listed in `plugins/KnowledgeAssistant/AUDIT.md`; a test keeps that list and the code the same.
