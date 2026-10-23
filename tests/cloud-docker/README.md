# Database tests in Docker (MySQL 8 and SQL Server 2022)

Runs the new reports, recommendation queries and AI-plugin repositories against real throwaway databases, with invented data only.
Nothing here talks to a production or staging server, and no AI call is made.

    bash tests/cloud-docker/run_all.sh        # from the repo root, with the three feature branches merged locally

Needs: docker, PHP 8.3 (mysqli, pdo_odbc), Microsoft ODBC Driver 18, and `composer require doctrine/orm:2.17.1 doctrine/dbal:3.7.2`
in an empty folder (set `DOCTRINE_AUTOLOAD` to its `vendor/autoload.php`; the `vendor/doctrine/orm` committed in the repo is missing a class).

How it works
- `gen_schema.php` builds the CREATE TABLE statements from `Entity/` (no dump). `build_db.php` runs them, adds the `tenant_id` columns with the LMS's own
  `getTenantIdColumnQuery()`, then runs the plugins' `install` / `activate` / `update` SQL the way the plugin manager does.
- `bootstrap.php` loads the LMS's own `db/DbHelper.php` and database drivers, so every query goes through the same translation as in production.
- `fixture.php` builds three invented worlds (main site, tenant 1, tenant 2) with the answers worked out by hand.
- `run_admin_insights.php`, `run_recommendations.php`, `run_ai_repositories.php` write `out/*.json` and print only what is not ok.

Known differences from production (read before trusting a result)
- Tables come from the Doctrine entities, not the production schema. On MSSQL the entities' `boolean` (BIT) is generated as TINYINT and `enum` as NVARCHAR(50),
  because `can_subscribe` holds 0, 1 or 2.
- This PHP has no `pdo_sqlsrv`, so MSSQL goes through PDO_ODBC: the real `Mssql` driver class is extended, only `connect()` and `insert_id()` are replaced.
- The tenant is switched through the LMS's own `.env` reader and the `tenant_data` cookie; the harness writes and deletes a throwaway `.env` in the site root.
