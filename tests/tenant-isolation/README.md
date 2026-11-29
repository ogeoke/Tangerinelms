# Tenant isolation tests

People of one invented client (tenant A) try to read or change the records of another invented client (tenant B) by id,
through the real web pages of the local site, signed in the way a person signs in. Each test ends as:

- **BLOCKED**: the action worked on A's own record (the control) and was refused on B's record. This is the good result.
- **LEAK**: B's data was shown or changed. The test puts the record back where it can.
- **UNCLEAR**: the control failed (A could not do the action on its own record either), so the test proves nothing.

## Run (Laragon PHP, it has mysqli)

    C:/laragon/bin/php/php-8.3.36-Win32-vs16-x64/php.exe tests/tenant-isolation/setup.php
    C:/laragon/bin/php/php-8.3.36-Win32-vs16-x64/php.exe tests/tenant-isolation/run.php
    C:/laragon/bin/php/php-8.3.36-Win32-vs16-x64/php.exe tests/tenant-isolation/cleanup.php

`run.php` writes `out/report.md` and `out/report.json` and exits with 1 when a test leaks. `out/` is not committed: it also
holds `fixture.json` with the generated test passwords.

## What the scripts do to the local site

- **Multi-client mode during the run.** The LMS reads `APP_INSTANCE` only from `.env`. The scripts set it to `cloud` and put
  the old value back at the end, also after a crash: the old value waits in `out/.app_instance_before_test` until it is restored.
- **Test clients.** `setup.php` makes two tenants with the LMS's own `TenantHelper::createTenantViaApi()`. Each gets a tenant
  admin, a learner, a second user, a course and a group. The course and the group are linked to the admin, as the admin
  screens do. All names start with `zz`/`zztenanttest`. `cleanup.php` removes them with the LMS's own tenant deletion.
- **Sign-in lock.** After a few failed sign-ins the LMS locks sign-ins from one address for 10 minutes (`core_rate_limit`).
  The runner clears that counter for 127.0.0.1 before each sign-in and at the end.

## Tests

39 tests in `run.php` (users, groups, courses, enrolments, cookie), `run_more.php` (user lists, org chart, dashboards,
reports, certificates, e-mail templates, AI chat, settings, catalogue, messages, API sign-in links, plugins outside the plan)
and `run_subdomain.php` (sign-in on a client's own web address). The full list, the results of 29 Nov 2026 and what was
not tested: `Docs/TENANT-ISOLATION-TEST-REPORT.md`.

Verdicts: BLOCKED (good), LEAK, NO ACCESS (client admins may not use the screen at all, HTTP 403 on their own record),
UNCLEAR (the control failed).

Test-only adjustments (no LMS code is changed): the two test admins get the wrongly named course rights the LMS course
screens ask for (`/lms/course/public/course/*`, see the report, 6.1); for the AI-chat tests both clients get the LMS's own
`tenant_unmanaged` flag for the duration of those tests; `run_subdomain.php` sets `USE_SINGLE_DOMAIN=false` and
`APP_ENV=production` in `.env` for those tests only and puts them back.
