# Merging the AI work into lms-prod: the plan

Nothing has been merged, and no pull request has been opened. Every step below is yours to start. Written for someone who does not read code.

## What there is

- **One straight line of 16 branches.** Each one contains the one before it, so they can be merged one after the other without conflicts (checked: every branch is built on the previous, and the last one merges into the current lms-prod with no conflicts). **The last one, `feature/ai-load-and-limits`, contains all the others.**
- **What it changes outside the AI plugins: 6 files, no more.** `scheduler/Kernel.php`, `scheduler/AbstractTask.php` and a new scheduler task `scheduler/Tasks/AiMaintenanceTask.php`; a new database migration `Migrations/Version20261018000001.php`; `api/lib/api.course-assistant.php` (new, the mobile API) and `api/lib/api.knowledge-ai.php` (small). Everything else is inside `plugins/` (AiCore, CourseAssistant, CourseCreator, AdminInsights, KnowledgeAssistant).
- **Other branches that matter** (not AI branches, but the AI work needs them or works better with them):

| Branch | Whose | Why it matters | When |
| --- | --- | --- | --- |
| `fix/courseAlms-and-0-mssql` | yours (made earlier) | SQL Server refuses two kinds of SQL in the LMS code (`AND 0` conditions and some GROUP BY). Without it **Admin Insights reports, the Course Creator's course list and dashboard charts fail on SQL Server.** | **before** the AI work |
| `fix/reports-and-compliance` | yours | **Not needed for the AI work** (checked: the AI checks pass with `fix/courseAlms-and-0-mssql` alone). It adds report exports and compliance dashboards and a scheduler task. Merged together with the AI work it combines cleanly (checked). | your call |
| `fix/scheduler-task-runs-mssql` | mine, 1 file | On SQL Server the scheduler never recorded when a task last ran, so **every task ran at every tick** (database backup, e-mail queue...). My daily cleanup task needs this. It is already inside the last AI branch, so you only need it separately if you want it earlier. | any time |
| `feature/scorm-converter` then `feature/scorm-converter-lesson-pictures` | yours, then mine | Pictures in an exported SCORM package (ScormConverter 1.2.0). Without them the export still works but has no pictures. | before step 14 |
| `feature/better-recommendations` | someone else's | Not part of the AI work. Merges cleanly on top of it (checked); the recommendations test only runs once it is merged. | any time |
| `fix/reports-tenants` | someone else's | **Not needed for AI, and it does not merge into lms-prod as it is** (4 conflicting files in the reports code, with or without the AI work). Its owner needs to bring it up to date. | not mine |

## Two ways to do it

**A. Slowly (recommended if you want to read every change).** Merge steps 1 to 16 in this order, one pull request each; after each, run the check in the last column. About 16 small reviews instead of one huge one.
**B. In one go.** Merge `fix/courseAlms-and-0-mssql`, then `feature/ai-load-and-limits` once. The same result as A, one pull request of about 240 files (21,979 lines added).

Either way the result is identical; the line of branches was built so that A is possible.

## The order

"Run" means a script of the test kit (`tests/cloud-docker/`, branch `test/cloud-docker-harness`); `run_all.sh` runs all of them at once and is the check for step 16.

| # | Branch | What it adds, in plain words | Run after merging |
| --- | --- | --- | --- |
| 0 | `fix/courseAlms-and-0-mssql` | Fixes the LMS's own SQL Server problems the AI tests found | `run_and0_fixes`, `run_group_by_fixes` |
| 1 | `feature/ai-core` | The base of everything: AI Core (key, model, counting); Knowledge Assistant 1.6 (personal answers, search by meaning); Course Assistant 1.1 (help inside a course, never helps with tests); Course Creator 1.0 to 1.3 (drafts a whole course, test questions, SCORM export); Admin Insights 1.0 (ask about learners in plain words) | the four plugins' own tests; `run_ai_repositories`, `run_admin_insights`, `run_admin_insights_window` |
| 2 | `feature/ai-providers` | Claude, Gemini and Azure OpenAI as AI providers | `run_ai_providers` |
| 3 | `feature/ai-compatible-local` | Other OpenAI-style services and models you run yourself (with a guard against reaching private addresses) | `run_ai_providers` |
| 4 | `feature/ai-streaming` | Answers appear as they are written | `run_ai_streaming` |
| 5 | `feature/ai-streaming-course-creator` | Course Creator 1.4: a lesson shows as it is written, with a Stop button | `run_ai_streaming` |
| 6 | `feature/admin-insights-speed` | Faster Overdue and Due soon reports | `run_admin_insights` |
| 7 | `feature/ai-usage-screen` | AI Core 1.4: the screen AI usage and limits (platform super administrator only) | `run_ai_usage` |
| 8 | `feature/course-creator-test` | Course Creator 1.5: put drafted questions into a new test of the course | `run_course_creator_test` |
| 9 | `feature/course-creator-faq` | Draft FAQ answers from questions learners asked and the Course Assistant could not answer (off until a super admin sets days) | `run_course_creator_faq` |
| 10 | `feature/course-creator-images` | AI pictures in new courses (OpenAI picture key) | `run_course_creator_images` |
| 11 | `feature/course-assistant-api` | The Course Assistant for the mobile app (learners only) | `run_course_assistant_api` |
| 12 | `feature/ai-audit-log` | Refusals, failures and deletions go to the audit log, with a list of events (AUDIT.md); versions and dependencies made consistent | `run_ai_audit` |
| 13 | `feature/ai-spending-controls` | An allowance for each tenant set only by the platform, a default for tenants, money estimate, 80% and 100% alerts, learner limits | `run_ai_usage` |
| 14 | `feature/course-creator-pictures-v2` | As many pictures as a lesson needs, each where the author wants it, marked "AI Generated"; pictures in SCORM export (needs ScormConverter 1.2.0, see above) | `run_course_creator_images` |
| 15 | `feature/course-assistant-memory` | The Course Assistant remembers the conversation; a link to your privacy page; a privacy document | `run_course_assistant_api` |
| 16 | `feature/ai-load-and-limits` | Counting that stays fast at any volume; a daily token limit per learner; several conversations per learner per course; a daily cleanup task; pictures made one after the other with progress; files learners can download; AI answers in the learner's language; the Admin Insights measurement; the administrator's guide | **`bash tests/cloud-docker/run_all.sh`** |

## After the last merge

1. **Database and plugins.** Run the LMS migrations (adds the scheduler task). In the Plugin Manager update the plugins **in this order: AI Core, Knowledge Assistant, Course Assistant, Course Creator, Admin Insights** (the Plugin Manager runs each plugin's own database updates). Details of what to set are in `plugins/AiCore/ROLLOUT.md`.
2. **Automatic checks.** Copy `tests/cloud-docker/ci/ai-checks.yml` to `.github/workflows/ai-checks.yml` on lms-prod. From then on every pull request that touches the AI plugins runs every check on both databases and fails if one does. (It takes the test kit from the branch `test/cloud-docker-harness`, so the kit does not have to be merged into the product.) It could not be run here (no GitHub in this environment): the first run on GitHub may need small fixes.
3. **The checks that need a person**: see the last section of `ROLLOUT.md` (a real key, the picture request, e-mail alerts, a lawyer, a security review).

## What was checked for this plan (and what was not)

- Every branch is built on the one before it (checked one by one); the last merges into the current lms-prod (570a493b1) with no conflicts; with the SQL Server fix branch (and `fix/reports-and-compliance`), the SCORM Converter branches and `better-recommendations` added it also merges with no conflicts.
- **On that combined result (last AI branch + `fix/courseAlms-and-0-mssql`, `fix/reports-and-compliance`, both SCORM Converter branches and `better-recommendations`), `run_all.sh` on MySQL 8 and SQL Server 2022: every database check passed (49 of 49 scripts runs, including the recommendations test, 48 checks on each database), and every unit and PHPUnit test passed except one that was then fixed (the audit-event list, missing two new events) and re-run green.** The last AI branch with only `fix/courseAlms-and-0-mssql` added also passes the four checks the fix concerns on both databases.
- **Not checked:** each of steps 1 to 15 on its own was checked when it was made (and the earliest ones in earlier sessions); this week the full set was run on the last branch only. If you merge slowly, the "Run" column is what to run at each step; if one fails at step N it will show up there.
- **Not checked, whatever the way:** any real AI company's service, OpenAI's acceptance of the picture request, e-mail delivery, the mobile app, legal text, an independent security review.
