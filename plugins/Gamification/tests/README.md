# LMS Gamification — tests

Development-only. Nothing in `tests/` is loaded by the plugin at runtime, and
its dependencies are not part of Forma's dependency graph.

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
| `unit` | nothing (GD for the artwork tests) | `SqlValue`, `Db` SQL generation and template rules, `TenantScope`, `RequestGuard`, `GuardedInput`, the Forma adapters (against recording stubs, in a separate process), settings / terminology, reward requests, the XP invariant scan, and badge artwork uploads (valid images and hostile files) |
| `schema` | database for the integration part | `db/*/schema.sql` applied the way `Plugin::install()` does (`src/Install/SchemaInstaller`: pre-check, statements split like the core importer, verification): FK types read back from the catalog, install/update/uninstall, constraints, per-tenant uniqueness; upgrades of M1–M4 (`fixtures/m4`) and M5 (`fixtures/m5`) installs (verbatim copies of the committed `install.sql`); a foreign pre-existing schema (`fixtures/legacy`) refused before anything runs, then quarantined and installed; interrupted and failing installs |
| `infrastructure` | database | `Db` on a real server (typed round-trips, injection-shaped input, tenant isolation, transactions), Settings, RewardEngine, and the M5 catalogs: levels, badges (+ artwork lifecycle), achievements, grants / unlocks, the admin write handlers (security matrix), learner views and Overview metrics, the M6 rules (RuleEngine) and the Phase 4A LMS events (`LmsEventIntegrationTestCase`: every Forma event through adapter → dispatcher → RuleEngine on real `learning_*` / `core_user` fixture tables, deferral inside an LMS transaction, end-of-request reopen, failure isolation, concurrent duplicate delivery, Event Log rows, and Forma's real `lib/lib.events.php` + `Event.php` via `Support/forma-events-worker.php`) |

`unit` also holds `CoreEventContractTest`. It checks on the Forma core source that every `learning_courseuser` INSERT raises `lms.course_user.created`, that approvals are announced after they are saved, and that `core.user.logged_in` fires once per complete authentication (password, verified OTP, new SSO session). It also checks that core never names Gamification.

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

Performance measurement (`MysqlLmsEventPerformanceTest`, `MssqlLmsEventPerformanceTest`) is skipped unless `GMF_PERF=1`. It prints the queries, writes and time Gamification adds per LMS event. It also measures 1,000 enrolments in one LMS transaction (what the request pays to queue them, and what the worker pays to drain them) and a 10,000-event queue (claim, health, one bounded worker run):

```bash
GMF_PERF=1 GMF_TEST_MYSQL=... php plugins/Gamification/tests/vendor/bin/phpunit -c plugins/Gamification/phpunit.xml.dist plugins/Gamification/tests/Infrastructure/MysqlLmsEventPerformanceTest.php
```

Concurrency tests start separate PHP processes with their own connections
(`Support/reward-worker.php`, `Support/grant-worker.php`, which also delivers one
Forma event through the Phase 4A bridge) that begin at the same
instant, so their transactions really overlap.

## Database configuration

Integration tests run through **Forma's real database drivers**
(`FormaLms\db\DbConn` with `drivers/Mysqli` or `drivers/Mssql`, including their
query rewriting). Each run uses a throwaway database that is dropped afterwards.

| Variable | Example | Needs |
|---|---|---|
| `GMF_TEST_MYSQL` | `host=127.0.0.1;port=3306;user=root;password=secret` | `ext-mysqli` |
| `GMF_TEST_MSSQL` | `host=mssql,1433;user=sa;password=secret` | `ext-pdo_sqlsrv` |
| `GMF_TEST_MSSQL_SQLCMD` | `docker exec -i mssql /opt/mssql-tools18/bin/sqlcmd -S localhost -U sa -P secret -C` | schema tests only, when `pdo_sqlsrv` is unavailable (does not exercise Forma's driver) |

Without a variable, the matching tests are reported as **skipped**, never as
passed. `run-matrix.sh` runs SQL Server tests inside a PHP image with
`pdo_sqlsrv` (`namoshek/php-mssql:8.4-cli`, override with `GMF_MSSQL_PHP_IMAGE`).

## CI

1. `composer install --working-dir=plugins/Gamification/tests`
2. Start MySQL 8.0, MariaDB 10.11 and SQL Server 2022 services.
3. Run `phpunit -c plugins/Gamification/phpunit.xml.dist` once per database with
   the variables above (or run `tests/run-matrix.sh` on a Docker-capable runner).
