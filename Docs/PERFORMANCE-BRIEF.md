# Brief for the developer: make the LMS faster

Prepared 4 November 2026 for the developer who will own this work. Read it all before starting; section 9 lists what needs a decision from the business.

## 1. The goal

Make everyday actions in Tangerine365 LMS faster for learners, administrators and the mobile app, without changing what the LMS does. "Faster" is measured, not felt: every change is judged by numbers taken before and after (section 4).

Proposed targets (to confirm, see section 9). The figures are on a production-sized copy of the data:

| What | Target |
|---|---|
| Server time of the 10 most used screens (the slowest 5 % of requests, "p95") | under 1 second |
| Server time of any list screen (courses, users, enrolments) with paging | under 1.5 seconds |
| Reports (course report, user report) | open in under 5 seconds, or run in the background and be ready on a later visit |
| Mobile API calls (`/api/user/...`, `/api/gamification/...`) | p95 under 500 ms |
| Database queries per page | no page above 100 queries; no query above 200 ms in normal use |
| Concurrent users | the agreed number of simultaneous users (section 9) with no error and the same targets |

## 2. What this system is (so you do not have to guess)

- **Base:** a fork of Forma LMS 4.0.5 (November 2023), heavily extended. The upstream project is now at 4.1.43. Entry points are `appLms` (learners), `appCore` (administration), `api` (REST, used by the mobile app).
- **PHP:** `composer.json` requires `>=8.0`; development runs 8.3. Apache on Laragon for development; the demo `Dockerfile` already installs `opcache`.
- **Databases:** **MySQL** (`mysqli` driver) and **SQL Server** (`mssql` driver). Both must keep working: every database change needs a SQL Server answer too, even if it is "not needed".
- **Multi-tenant:** one installation can serve many tenants (clients). Code and caches must never mix tenants (`getCurrentTenantId()`, `TenantContext`, the `tenant_id` columns).
- **Plugins:** more than 20 in `plugins/` (AdminInsights, CourseCreator, Gamification, KnowledgeAssistant, Marketplace, SupportDesk, Tiga, and more). Each one can add code that runs on every request (`Event.php` listeners, menus, roles).
- **Sessions:** the default is files on disk. `lib/Session/Handlers/` already has handlers for Redis, Memcached, PDO (database) and MongoDB, chosen in `config.php` (`$cfg['session']['handler']`, a commented example is in `config.dist.php`). The team repository has an unmerged branch `feat/redis-implementation` (remote `mssql`).
- **Background work:** `cron/` has `cron.php`, `cron.report_queue.php`, `cron.task.php`, `cron.iotasks.php`, `cron.dbbackup.php`. The `EmailQueue` plugin queues e-mail. The Gamification plugin has an event outbox with a worker.
- **Repositories and branches:** your repository (`origin`) and the team repository `Zercom-Tech-Team/tangerine-mssql` (remote `mssql`, branch `lms-prod`). `lms-prod` has renamed core classes (`Tangerine365\lib\...` instead of `FormaLms\lib\...`); `master` has not. Read `Docs/CHANGES.md` first: it is the history of what was changed and why.
- **House rules** (also in `CLAUDE.md`): every platform change adds an entry at the top of `Docs/CHANGES.md` (what, where, database, audit events, go-live steps, what was and was not tested); anything an administrator may later ask "who did this?" about writes an audit log event; visible texts go through `Lang::t`/`Text::t`; every new screen must work on a phone; commit and push only when asked.

## 3. What already exists (do not redo it)

1. **Database indexes from Forma 4.1** are on the branch `forma-upstream-fixes` (pushed to `origin`, not yet merged): `Migrations/Version20261103000100.php` adds up to 35 indexes (course, enrolment, learning object, category, user, session tables), each only if missing. Tested on copies of the tables, **MySQL only; SQL Server is skipped**. It also holds the SCORM path repair migrations, the certificate unique key, and other Forma fixes (see its `Docs/CHANGES.md` entry of 2026-11-03). Do not merge it blindly: review the SCORM path migrations, they rename folders on disk (back up `files/appLms` first).
2. **Forma's own speed work**, not ported because the patches do not apply to our changed files (checked: none of the four applies). Study them in the Forma repository (github.com/formalms/formalms) and rebuild by hand what measurement shows to be worth it:
   - `04a38cdb` (Sep 2025): user management, "about 5.6 times faster" (`appCore/models/UsermanagementAdm.php`, `UsermanagementAdmController.php`, `lib/Selectors/Multiuserselector/MultiUserSelector.php`).
   - `f9693447` (Sep 2025): course report loading, `while` loops replaced by `foreach`, ACL manager (`lib/lib.aclmanager.php` has 321 changed lines), orgchart, `lib.coursereport.php`, `CoursereportLms.php`, `class.report_user.php`.
   - `b884fbb0` (Jan 2026): report performance with preloaded data and caching (`class.report.php`, `class.report_user.php`, `plugins/report_user/Report.php`, `db/DbHelper.php`).
   - `2cc3e2bf` (Jul 2024) and `5fb18845` (May 2025): course report; `ElearningLms` "find all" (the catalogue list).
   - Index commits `8956b546`, `3e2c5f54`, `f449d5f1` (the migrations mix indexes with column changes and table drops: take only the indexes, as `Version20261103000100` does).
   - Forma's `changelog.txt` (4.1.x sections) lists more: language cache, session handling in reports, "replace a lot of while cycles with foreach", "UTF-8 normalisation".
3. **Language cache:** `i18n/lib.lang.php` already has a language cache; check it is actually used and warm.

## 4. How to work: measure first, change one thing, measure again

### Phase 0 — Baseline (do this before any change)

1. **A realistic copy of the data.** Ask for an anonymised copy of a large client database (section 9). The local development database is small (for example 300 SCORM packages) and will not show the problems.
2. **The list of screens to measure.** At least: login; learner dashboard (all blocks); course catalogue; "my courses"; opening a course and the SCORM/lesson player (and the tracking calls it makes while running); admin Courses list; admin Users list and the user selector; enrolments / subscriptions; Reports (course report, user report); certificate list and generation; the Gamification hub; the AI assistant pages; and the mobile API calls the app makes most (courses, profile, `/api/gamification/overview`, `rewards`, `standings`).
3. **Tools.**
   - MySQL: slow query log (`long_query_time=0.2`), `performance_schema` / `sys.statement_analysis`, `EXPLAIN ANALYZE`. SQL Server: Query Store and the missing-index DMVs.
   - PHP: a profiler (SPX, Xdebug profile, Tideways or Blackfire) on the slowest screens; count queries per request (a debug counter in the DB layer is enough).
   - Browser: DevTools / Lighthouse for page weight, number of requests, and render time.
   - Load: k6 or JMeter scripts for the main flows, at the concurrency in section 9.
4. **Deliverable of Phase 0:** a table "screen / server time / number of queries / slowest query / page weight", the 20 slowest queries with their `EXPLAIN`, and the current server settings (PHP, OPcache, MySQL, web server). Commit it to `Docs/` so every later change can be compared with it.

### Phase 1 — Server and configuration (no code change, biggest quick wins)

Check each and record the "before" value:

- **OPcache** on and large enough (`opcache.memory_consumption` 256 MB or more, `opcache.max_accelerated_files` 20000 or more, `opcache.validate_timestamps=0` in production with a reset on deploy, `opcache.interned_strings_buffer` 16 or more). Consider JIT and preload only if measured gains.
- **PHP-FPM** pool size and `realpath_cache_size`; a PHP version that is current.
- **MySQL:** `innodb_buffer_pool_size` about 60–70 % of the database server's RAM, sensible `innodb_log_file_size`, `innodb_flush_log_at_trx_commit`, slow log on. **SQL Server:** memory and `max degree of parallelism` settings, up-to-date statistics and an index-maintenance job.
- **Web server:** HTTP/2, gzip or brotli for text, `Cache-Control` / `ETag` on static files (`templates/`, `files/`), keep-alive. A CDN in front of static files if clients are far from the server.
- **Sessions:** move from files to Redis (`$cfg['session']['handler']`); reuse the `feat/redis-implementation` branch. Check **session locking**: a page that keeps the session open serialises that user's parallel requests (many ajax calls on one screen); release the session as early as possible in ajax and API calls.
- **Cron:** make sure the cron jobs run, do not overlap, and that nothing heavy runs in the web request that could run in the background.

### Phase 2 — Database

1. Review, test and merge the indexes (section 3). For each one, show a real query that uses it (`EXPLAIN`) and the gain; **write the SQL Server equivalent** (`CREATE INDEX` with `IF NOT EXISTS (SELECT ... FROM sys.indexes ...)`, no prefix lengths) or record why it is not needed.
2. Work down the 20 slowest queries from Phase 0: missing indexes, `SELECT *`, `LIKE '%x%'` that cannot use an index, functions on indexed columns, counts over whole tables, N+1 loops (a query inside a loop), unbounded lists without paging.
3. Watch the tables that only grow: `learning_tracksession`, `learning_trackingeneral`, `learning_commontrack`, `learning_testtrack_answer`, `learning_courseuser`, `core_user`, `learning_organization`, the audit log and event log tables, `core_rest_authentication`, plugin event/outbox tables. Propose a retention or archiving rule for logs (a decision for the business, section 9).
4. Every migration must be idempotent (check before adding), work on MySQL and SQL Server (or skip with a message), and be tested twice on a scratch copy. Follow the pattern of `Migrations/Version20261103000100.php`.

### Phase 3 — Application hot spots

Profile the Phase 0 screens and fix what the profiler shows. Likely candidates (hypotheses to verify, not findings):

- **Work done on every request:** loading all plugins and their `Event.php` listeners, building menus and permissions, reading settings (`Get::sett`) and tenant data, writing audit rows synchronously. Cache what does not change per request; load plugins lazily where possible.
- **User management and the user selector** (Forma: 5.6 times faster): custom-field loading, group/ACL membership loops (`lib/lib.aclmanager.php`).
- **Reports** (`class.report_user.php`, `CoursereportLms.php`, `lib.coursereport.php`): preload data in bulk instead of per-row queries; run heavy reports through `cron.report_queue.php`.
- **Course catalogue and "my courses"** (`ElearningLms`), **dashboard blocks** (each block queries on its own: cache for a short time or load lazily).
- **Certificate** lists and generation; **SCORM** tracking writes (the player calls the server often: check the cost per call).
- **Plugins you own:** the Gamification mobile API calls (`MobileApi::overview` runs several services: measure queries per call), AdminInsights, KnowledgeAssistant (calls to AI providers must have timeouts and never block a page).

Rules: no change of behaviour; keep the old result and prove the new code gives the same result (a test or a comparison on the copy of the data); prefer fewer, bigger queries over many small ones; paginate in the database, not in PHP.

### Phase 4 — Caching

- A shared cache (Redis; APCu for per-server data) for settings, language texts, menus/permissions, tenant data and short-lived dashboard figures.
- **Keys must include the tenant** (and the user or role where the data depends on them). A cache that mixes tenants is a security incident, not a bug.
- Define how each entry is invalidated (on settings save, on enrolment change, on a time limit) and what happens when the cache is down (the page still works, only slower).
- For the mobile API: `ETag` / `Cache-Control` on GET calls that rarely change (guide, levels, badge list).

### Phase 5 — Work that should not make a user wait

Reports, imports/exports, bulk e-mail, certificate batches and AI calls run in the background with a visible status. The queues already exist (`cron.report_queue.php`, `EmailQueue`, the Gamification outbox): extend them rather than invent new ones. Check that the workers run and do not pile up.

### Phase 6 — Front end and the mobile app

Page weight and number of requests (minified and combined CSS/JS, images resized and in WebP, lazy loading, fonts), no blocking scripts, fewer ajax calls per screen. For the mobile app: paging on every list, compressed JSON, and combined calls instead of many small ones (the Gamification `overview` is one call for the home card on purpose).

### Phase 7 — Scale

Only if the load test at the target concurrency needs it: PHP-FPM workers, a database read replica for reports, shared file storage for `files/` (needed for more than one web server), the session store already in Redis (Phase 1). Write down the numbers: how many users one server carried, and where it broke.

## 5. Rules for every change

1. **One change, one commit, one entry** in `Docs/CHANGES.md` with the numbers before and after, on the same data, same machine.
2. **No loss of function:** MySQL and SQL Server, all tenants, mobile and desktop.
3. **Back-out plan** written in the entry (how to switch the cache off, how to drop an index).
4. **Tenant isolation** checked for every cache key and every query that is changed.
5. **Tests:** run the plugin test suites where you touch a plugin (Gamification: `plugins/Gamification/tests/vendor/bin/phpunit -c plugins/Gamification/phpunit.xml.dist`, needs `GMF_TEST_MYSQL`; the baseline has known failures that are not new, see `Docs/CHANGES.md`), and add a test for new behaviour.
6. **Staged release:** test site, then one client, then the rest; watch error logs and the slow query log after each step.
7. **Do not touch** in this work: authentication and security settings, audit log contents, payment code, tenant data separation.

## 6. Deliverables

1. Phase 0 baseline report (table, 20 slow queries with plans, settings) in `Docs/`.
2. A prioritised list ("what we will fix and the expected gain"), agreed with the business before Phase 1 ends.
3. The changes, each with its `Docs/CHANGES.md` entry and before/after numbers.
4. A server configuration document (OPcache, PHP-FPM, MySQL, SQL Server, web server, Redis) with the values used, for the people who run production.
5. A monitoring setup that stays: slow query alerts, page timing for the top screens, cache hit rate, queue length.
6. A final report: targets from section 1, reached or not, and what remains.

## 7. Suggested order and effort (estimates, to be confirmed after Phase 0)

| Phase | Effort |
|---|---|
| 0 Baseline | 3–5 days |
| 1 Server and configuration | 3–5 days |
| 2 Database | 5–8 days |
| 3 Application hot spots | 10–20 days (depends on what Phase 0 finds) |
| 4 Caching | 5–8 days |
| 5 Background work | 3–5 days |
| 6 Front end and mobile API | 5–8 days |
| 7 Scale | only if needed |

Phases 1 and 2 usually give the largest gain for the least risk: do them first.

## 8. Risks

| Risk | What to do |
|---|---|
| A cache shows one tenant's or one user's data to another | Tenant and user in every key; a test that reads as two tenants |
| An index or setting helps MySQL and harms SQL Server | Test both, or limit to one and say so |
| The SCORM path migrations (from the Forma sync) rename folders | Back up `files/appLms`; run on a copy first |
| Changed query returns different rows | Compare old and new results on the copy of the data |
| Gains measured on a small database do not appear in production | Always measure on a production-sized copy |
| A change is not reversible | Every entry names its back-out |

## 9. Decisions and information needed from the business

1. **Real numbers:** the biggest client's users, courses, enrolments, tracking rows, concurrent users at peak (a typical day and the worst day), and growth expected this year.
2. **Hosting:** where production runs (cloud or own servers, Linux or Windows, one web server or several), who controls the server settings, and whether Redis can be installed.
3. **Which database each client uses** (MySQL or SQL Server) and whether SQL Server clients are in scope for every change.
4. **The complaints:** which screens users say are slow, and when (for example Monday morning, end of month reports).
5. **An anonymised copy of production data** for testing, and who approves it.
6. **Retention:** how long audit and event logs must be kept online.
7. **Budget** for tools (profiler or APM, load testing, CDN, Redis hosting) and a test environment sized like production.
8. **Targets:** confirm or change section 1.

## 10. First week, step by step

1. Read this brief, `Docs/CHANGES.md` (top 15 entries), and the two branches: `forma-upstream-fixes` and `feat/redis-implementation`.
2. Get the data copy and a test server like production. Install the tools in 4/Phase 0.
3. Take the baseline; write the table and the 20 slow queries.
4. Meet the business with the list and the expected gains; agree the order.
5. Start Phase 1 on the test server; record every setting before and after.
