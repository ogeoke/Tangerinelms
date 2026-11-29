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

| Id | Who | What is tried on client B |
|---|---|---|
| R1 | admin of A | open B's course in the course editor |
| R2 | admin of A | list the members of B's group |
| R3 | learner of A | switch to B with a forged `tenant_data` cookie |
| W8 | learner of A | enrol in B's course |
| W1 | admin of A | suspend B's user (bulk action) |
| W2 | admin of A | reset the password of B's user (bulk action) |
| W3 | admin of A | rename B's group |
| W4 | admin of A | remove B's learner from B's course |
| W5 | admin of A | copy B's course |
| W6 | admin of A | delete B's course |
| W7 | admin of A | delete B's group |

Not covered yet (see `Docs/MULTITENANCY-AUDIT.md`): org chart nodes, dashboard layouts, reports, certificates, mail
templates, messages, the REST API and SSO tokens, the scheduler URL, subdomain sign-in, plugins.
