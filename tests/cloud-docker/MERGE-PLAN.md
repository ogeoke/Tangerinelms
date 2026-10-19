# Merging the AI work: the plan

Nothing has been merged into the original LMS, and no pull request is open. Every step below is yours to start. Written for someone who does not read code.

## What there is now

The AI work is **one branch**, `feature/ai-in-knowledge-assistant`, in your own copy of the LMS (`ogeoke/Tangerinelms`). It contains everything before it (including the SCORM converter, now part of the Course Creator) (the older chain of 16 branches, `fix/courseAlms-and-0-mssql`, `fix/scheduler-task-runs-mssql`, `fix/ai-forms-signature`), so **you merge this one branch**. The older `feature/ai-*` and `feature/course-*` branches stay in the copy as history; do not merge them one by one any more.

Compared with the original LMS (`master`), it changes **231 files**, 22,100 lines added. **23 of them are outside `plugins/`:**

- the SQL Server fixes of `fix/courseAlms-and-0-mssql` (about 14 small files in `lib/`, `appCore/`, `appLms/`);
- the scheduler: `scheduler/Kernel.php`, `scheduler/AbstractTask.php`, new `scheduler/Tasks/AiMaintenanceTask.php`;
- the mobile API: `api/lib/api.course-assistant.php` (new), `api/lib/api.knowledge-ai.php`;
- **four small hooks that put the AI help where the work is done** (new in this version): `appLms/controllers/LomanagerLmsController.php`, `appLms/views/lomanager/container.html.twig`, `appLms/views/lomanager/create_new_item.html.twig` (the "Create new" list in a course's content can show entries added by a plugin) and `appLms/admin/views/course/show.php` (the course list can show actions added by a plugin). Without the plugin they change nothing on screen.

Everything else is inside `plugins/`:

| Plugin | What it is now |
| --- | --- |
| `KnowledgeAssistant` 2.0 | One plugin for: the AI settings (provider, key, model ...), the usage counters and limits, the knowledge chat, and **the learner's course help** (it used to be the plugins "AI Core" and "Course Assistant", which no longer exist) |
| `CourseCreator` 2.1 | In the course content (Create new, including "SCORM from files": the former SCORM Converter plugin is now part of it) and on the course list (an AI action); no menu entry of its own |
| `AdminInsights` | Unchanged place (Administration), uses the Knowledge Assistant's AI settings |

## Order

1. Merge `feature/ai-in-knowledge-assistant` into the branch you release from (one pull request of about 230 files, or review it in the plugin folders one at a time).
2. In the Plugin Manager: install and activate Knowledge Repository (if you use the knowledge chat), Knowledge AI Assistant, then Course Creator and Admin Insights. Enter the AI key once on the Knowledge AI Assistant's Settings tab.
3. Follow `plugins/KnowledgeAssistant/ROLLOUT.md` section 7 (the first week).

## Checks (the test kit, branch `test/cloud-docker-harness`)

`SKIP_DOCKER=1 bash tests/cloud-docker/run_all.sh` runs the unit tests of the plugins and every database script on MySQL 8 and SQL Server 2022 (it expects the two databases running, see `tests/cloud-docker/README.md`). `node demo/check_demo.js <address>` (branch `test/railway-demo`) tries the screens in a real browser on the demo site.

Last run (this version): all unit tests, and all database scripts on both databases, passed; the browser check on a freshly built demo site passed (17 checks).

## Other branches

- `test/railway-demo`: the demo site on Railway (the AI branch plus `Dockerfile` and `demo/`). Never merge it.
- `test/cloud-docker-harness`: the test kit. Not meant to be merged into the product.
- `fix/reports-and-compliance`, `fix/reports-tenants`, `feature/better-recommendations`: not AI work; see the notes of the earlier plan in the history of this file.
