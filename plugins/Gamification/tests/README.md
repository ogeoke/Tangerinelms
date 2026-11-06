# LMS Gamification — tests

Development-only. Nothing in `tests/` is loaded by the plugin at runtime, and
its dependencies are not part of Tangerine365's dependency graph.

## Why a plugin-local PHPUnit

The repository's root `composer.json` pins `phpunit/phpunit ^6.5` (dev), which
cannot run on PHP 8.x. Instead of changing core dependencies, the plugin keeps
its test tooling in `tests/composer.json` (PHPUnit 10.5, locked with the PHP 8.1
platform so it installs on every PHP the LMS supports), following the
plugin-local `composer.json` convention of `plugins/KnowledgeAssistant`.
`tests/vendor/` is git-ignored; `tests/composer.lock` is committed.

```bash
composer install --working-dir=plugins/Gamification/tests
```

## Running

From the repository root:

```bash
# Unit + static schema tests (no database needed)
php plugins/Gamification/tests/vendor/bin/phpunit -c plugins/Gamification/phpunit.xml.dist

# The full database matrix in Docker (MySQL 8.0, MariaDB 10.11, SQL Server 2022)
plugins/Gamification/tests/run-matrix.sh
```

Suites (`--testsuite unit|schema|infrastructure`):

| Suite | Needs | Covers |
|---|---|---|
| `unit` | nothing (GD for the artwork tests) | `SqlValue`, `Db` SQL generation and template rules, `TenantScope`, `RequestGuard`, `GuardedInput`, the Tangerine365 adapters (against recording stubs, in a separate process), settings / terminology, reward requests, the XP invariant scan, and badge artwork uploads (valid images and hostile files) |
| `schema` | database for the integration part | `db/*/schema.sql` applied the way `Plugin::install()` does (`src/Install/SchemaInstaller`: pre-check, statements split like the core importer, verification): FK types read back from the catalog, install/update/uninstall, constraints, per-tenant uniqueness; upgrades of M1–M4 (`fixtures/m4`) and M5 (`fixtures/m5`) installs (verbatim copies of the committed `install.sql`); a foreign pre-existing schema (`fixtures/legacy`) refused before anything runs, then quarantined and installed; interrupted and failing installs |
| `infrastructure` | database | `Db` on a real server (typed round-trips, injection-shaped input, tenant isolation, transactions), Settings, RewardEngine, and the M5 catalogs: levels, badges (+ artwork lifecycle), achievements, grants / unlocks, the admin write handlers (security matrix), learner views and Overview metrics, the M6 rules (RuleEngine) and the Phase 4A LMS events (`LmsEventIntegrationTestCase`: every Tangerine365 event through adapter → dispatcher → RuleEngine on real `learning_*` / `core_user` fixture tables, deferral inside an LMS transaction, end-of-request reopen, failure isolation, concurrent duplicate delivery, Event Log rows, and Tangerine365's real `lib/lib.events.php` + `Event.php` via `Support/tangerine365-events-worker.php`) |

`unit` also holds `CoreEventContractTest`. It checks on the Tangerine365 core source that every `learning_courseuser` INSERT raises `lms.course_user.created`, that approvals are announced after they are saved, and that `core.user.logged_in` fires once per complete authentication (password, verified OTP, new SSO session). It also checks that core never names Gamification.

Since Phase 4C the LMS events go through the event outbox. `LmsEventIntegrationTestCase` also covers:
- the enqueue joining the LMS transaction (rollback leaves no row, commit is rewarded once);
- uniqueness (incl. Enterprise NULL);
- the worker's lease recovery after a crash before processing;
- a crash after the reward (retried as a duplicate: XP only, badge only, XP + badge paid once);
- transient backoff, max attempts, poison and rejected rows, manual retry;
- a stale worker, a failed rule, the inline budget;
- frequency windows with delayed processing (Monday 23:59 processed Tuesday 00:05);
- mixed tenants in one batch;
- 1, 2 and 4 concurrent worker processes (`Support/grant-worker.php`, operation `outbox`);
- retention cleanup.

Phase 5A (challenges) adds:
- `unit`:
  - `ChallengeTypesTest`: types, triggers, units, consecutive-day runs, window boundaries and DST;
  - `ChallengeArchitectureTest`: no controller / view / script awards XP or writes progress; the engine pays nothing and queues `challenge.completed` in the outbox; the reward goes through RewardEngine / BadgeService with a deterministic key; tenant-scoped SQL, no delete; learner screens use the service; every `init*()` the admin and learner scripts call on load is defined.
- `infrastructure` (`ChallengeIntegrationTestCase`, MySQL / MariaDB / SQL Server):
  - Challenge Builder persistence and field-by-field validation, and the admin handler security matrix (no delete, another tenant's id is 404);
  - edit policy after participation (locked fields, progress kept), disable / enable / end early;
  - Join (idempotent; scheduled / ended / expired / closed / automatic / disabled / foreign refused) and opt-in counting only after joining;
  - progress via the real outbox → RuleEngine → ChallengeEngine; one completion at the event's time;
  - conditions, Score, Streak (late-delivered day), first-to-complete and winner slots;
  - rewards: XP-only, badge-only, XP + badge, none, and rules on `challenge.completed`; a forged `challenge.completed` pays nothing;
  - a failing reward or counting stage retried and paid once;
  - window boundaries in Europe/Rome across DST, and the learner board over the window;
  - Hub, Overview and admin figures from the domain; tenant isolation;
  - concurrency (`Support/grant-worker.php`, operations `challenge` and `join`): one learner's simultaneous qualifying events, four learners racing for one winner slot, and simultaneous joins.

Phase 5B (polls) adds:
- `unit`:
  - `PollTypesTest`: types, the results arithmetic (respondents as the denominator; no figures without responses), state at the window boundaries;
  - `PollArchitectureTest`: no controller / view / script pays XP or stores responses; the response and `poll.completed` share one locked transaction; the participation reward goes through RewardEngine with a deterministic key; tenant-scoped SQL, responses never changed, results aggregated in the database; the Polls pages use the poll services.
- `infrastructure` (`PollIntegrationTestCase`, MySQL / MariaDB / SQL Server):
  - Poll Builder persistence for each type, field-by-field validation, the admin handler security matrix (another tenant's id is 404);
  - edit before responses (options replaced) and after (locked fields refused, options untouched), delete vs archive;
  - single choice / multiple answers / rating validation against the poll's own options and scale, including another poll's and another tenant's options;
  - one response per learner (repeat = "already"), the response and its event committing or rolling back together (a database trigger makes the outbox insert fail);
  - availability at the window boundaries in Europe/Rome across DST, closed / scheduled polls, learners of another tenant;
  - results and their visibility rules; rewards (participation XP, rule XP / badge / both, none), forged events, a failing reward retried and paid once;
  - frequency by response time (23:59:59 processed after midnight); a Challenge on `poll.completed`;
  - tenants and Enterprise (`tenant_id IS NULL`) isolation; the Overview participation KPI;
  - concurrency (`Support/grant-worker.php`, operations `poll_vote` and `poll_close`): four simultaneous submissions of one learner, and an admin closing the poll while five learners vote.
- `PollPerformanceTestCase` (`GMF_PERF=1`): results over 10,000 responses per poll.

Phase 5C (quizzes) adds:
- `unit`:
  - `QuizScoringTest`: scoring from the stored key only, the percentage never rounding up to a pass, invalid answer shapes (missing, unknown, foreign, lists, claimed scores), quiz states at the window boundaries;
  - `QuizArchitectureTest`: no learner view, partial, controller action or script carries the answer key or scores; the learner service reads the key only inside the submission; no controller / view / script pays XP or stores attempts; the attempt and its events share one locked transaction; the quiz reward goes through RewardEngine with per-quiz keys; tenant-scoped SQL, attempts and answers append-only; the Quizzes pages use the quiz services, and the remaining quiz mocks are the Reports compatibility layer only.
- `infrastructure` (`QuizIntegrationTestCase`, MySQL / MariaDB / SQL Server):
  - Quiz Builder persistence with its answer key (admin only), field-by-field validation, the admin handler security matrix, the edit lock after attempts, delete vs archive, close / activate;
  - the learner never receiving the key (board, start, submit, board afterwards); server scoring and refused request claims; answer validation against the quiz's own questions and options (another quiz's, another tenant's);
  - the attempt limit, a pass ending the quiz, forged attempt numbers, replays ("already"), immutable attempts, learners of another tenant;
  - attempt + answers + `quiz.completed` / `quiz.passed` in one transaction (including an outbox failure via a database trigger), event identity / payload / time, the Event Log;
  - rewards: quiz reward only, rule XP only, rule badge only, XP + badge, quiz badge, none; fail then pass; two passing attempts; forged events; a failed reward retried and paid once; midnight frequency by submission time;
  - Challenges on `quiz.completed` / `quiz.passed` and a Score challenge on the server score;
  - availability at the window boundaries in Europe/Rome across DST, server-side time taken, learner card states, tenants and Enterprise NULL, admin results and the Overview;
  - concurrency (`Support/grant-worker.php`, operations `quiz_submit`, `quiz_close`, `quiz_edit`): five submissions of the same attempt, six requests against a one-attempt limit, an answer-key edit and a close racing submissions.
- Time limit (Phase 5C follow-up, `QuizIntegrationTestCase` + `QuizScoringTest`): Unlimited has no deadline; a timed quiz accepts at start, deadline − 1 s and exactly the deadline, and refuses deadline + 1 s; a late submission stores, emits and pays nothing (no rule, badge or Challenge progress) and uses no attempt; forged timing fields are not read; the deadline in absolute time across DST; a run bound to its learner, quiz and tenant; an admin change during a run is never scored against; concurrent requests at the deadline (real clock, worker `delay_ms`) never both expire and record.
- `QuizPerformanceTestCase` (`GMF_PERF=1`): 10,000 attempts (admin results, score / pass totals, learner lookup, board, a submission, the Overview).
- `SchemaUpgradeTestCase::testUpgradeWidensTheQuizTitleAndAddsTheAttemptScoresKeepingData`: the 0.7.0 upgrade from the M5-era schema.

Performance measurement (`MysqlLmsEventPerformanceTest`, `MssqlLmsEventPerformanceTest`) is skipped unless `GMF_PERF=1`. It prints the queries, writes and time Gamification adds per LMS event. It also measures 1,000 enrolments in one LMS transaction (what the request pays to queue them, and what the worker pays to drain them) and a 10,000-event queue (claim, health, one bounded worker run):

```bash
GMF_PERF=1 GMF_TEST_MYSQL=... php plugins/Gamification/tests/vendor/bin/phpunit -c plugins/Gamification/phpunit.xml.dist plugins/Gamification/tests/Infrastructure/MysqlLmsEventPerformanceTest.php
```

Concurrency tests start separate PHP processes with their own connections
(`Support/reward-worker.php`, `Support/grant-worker.php`, which also delivers one
Tangerine365 event through the Phase 4A bridge) that begin at the same
instant, so their transactions really overlap.

## Database configuration

Integration tests run through **Tangerine365's real database drivers**
(`Tangerine365\db\DbConn` with `drivers/Mysqli` or `drivers/Mssql`, including their
query rewriting). Each run uses a throwaway database that is dropped afterwards.

| Variable | Example | Needs |
|---|---|---|
| `GMF_TEST_MYSQL` | `host=127.0.0.1;port=3306;user=root;password=secret` | `ext-mysqli` |
| `GMF_TEST_MSSQL` | `host=mssql,1433;user=sa;password=secret` | `ext-pdo_sqlsrv` |
| `GMF_TEST_MSSQL_SQLCMD` | `docker exec -i mssql /opt/mssql-tools18/bin/sqlcmd -S localhost -U sa -P secret -C` | schema tests only, when `pdo_sqlsrv` is unavailable (does not exercise Tangerine365's driver) |

Without a variable, the matching tests are reported as **skipped**, never as
passed. `run-matrix.sh` runs SQL Server tests inside a PHP image with
`pdo_sqlsrv` (`namoshek/php-mssql:8.4-cli`, override with `GMF_MSSQL_PHP_IMAGE`).

## CI

1. `composer install --working-dir=plugins/Gamification/tests`
2. Start MySQL 8.0, MariaDB 10.11 and SQL Server 2022 services.
3. Run `phpunit -c plugins/Gamification/phpunit.xml.dist` once per database with
   the variables above (or run `tests/run-matrix.sh` on a Docker-capable runner).
