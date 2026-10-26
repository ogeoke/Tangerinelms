# Talent Marketplace

Internal vacancies for the employees of one company (tenant). HR publishes a vacancy for an **existing company role**; employees see how well they match, which courses close the gaps, apply and follow their application.

## What it does

| Who | Where | What |
| --- | --- | --- |
| HR administrator | Admin > Users > Talent Marketplace | creates, edits, publishes, closes vacancies; reviews applications; approves skill links; settings |
| Employee | Learner area > Talent Marketplace | sees open vacancies (matched, once they allow it), applies, withdraws, follows applications, keeps a development plan |

* **Company roles are chosen, never created here.** The role list is the Company Roles of the tenant (read only, with the LMS's own `getTenantQuery`). A missing role is created in Company Roles first; the vacancy form links there. Choosing a role copies its competences as the starting requirements; the role is never changed, and a published vacancy keeps its own copy (HR sees a notice when the role changed).
* **Selecting a candidate changes only the application.** It never touches a company role, a group or a permission (tested).
* **No manager role.** Access is by the administrator profile permissions `view`, `manage`, `review` (Admin > Users > Administrators).

## Matching (no AI)

For every requirement of a vacancy, the employee is in exactly one state:

* `met_verified`: the LMS holds the competence (`learning_competence_user`) at or above the level asked, and it has not expired
* `met_self`: the employee listed a skill linked to the competence (`core_user_skill`, by exact name or an approved link) at a level of at least the threshold (default 60 = intermediate)
* `gap`: there is evidence but it falls short (lower verified score, expired, or self-declared level too low)
* `unknown`: nothing is known. **Never counted as a gap.**

The match is a range: `confirmed` (unknown earns 0) and `potential` (unknown earns 50%). Required items weigh 2, preferred 1. Ranking only orders the list (60% confirmed, 10% headroom, 20% career interest, 10% deadline soon); a low match never hides a vacancy. An employee cannot make a skill verified by typing it. Code: `src/Matching/` (pure, tested without a database).

## AI

AI is optional and only does three things; it never scores or decides anything about a person:

1. words the facts of a match as a short paragraph (`AiAssist::explain`; cached; a text with a percentage the rules did not produce, a web address, or the wrong length is discarded for the plain text)
2. suggests which competence a typed skill stands for (`SkillMapService`; stays `suggested` until an HR administrator approves it)
3. drafts a vacancy description from a short brief (HR reads and edits before saving)

All calls go through `ProviderFactory('talentmarketplace')` of the Knowledge AI Assistant, so the provider, key, model, usage count, monthly allowance, 80% and 100% alerts, and the main switch are the engine's: only the platform's super administrator sets them (AI Usage and Limits). When AI is off, not set up or over its allowance, every screen falls back to plain text. Per-employee rate limit: `RateLimiter('talentmarketplace')` (setting: explanations per hour). The usage screen lists the feature as "Talent Marketplace" (one label added to `UsageReport`).

What is sent to the provider: role, vacancy and competence names, skill names, the facts as sentences. Never a name, e-mail, id or CV text.

## Data and privacy

* Tables (all with `tenant_id`, 0 = main site): `tm_opportunity`, `tm_opportunity_competence`, `tm_application`, `tm_application_event`, `tm_skill_map`, `tm_plan_item`, `tm_explanation`, `tm_consent`.
* The tenant is the **signed-in user's** (`core_user.tenant_id`), never a cookie or a request field (`Support/TenantScope`). Every query, including a lookup by id, is filtered, so an id from another company is "not found". Roles, competences, courses and users are read with the LMS's own tenant rule.
* Employees must **opt in** (`tm_consent`) before their skills and interests are used; they can withdraw at any time (explanations are deleted; applications stay).
* Reviewers see: name, the match at the time of applying (requirement names and states only), the employee's note, and career interests only if the employee ticked "share". Never the CV file, e-mail or phone.
* Cached AI explanations are deleted by the AI Maintenance Task after `talentmarketplace_explain_days` (0 = not kept). Applications and their history are business records and are kept.
* Audit events: `talent.vacancy_*`, `talent.application_*`, `talent.consent`, `talent.skills_suggested` (what and which, never the words).

## Requirements

* the **Knowledge AI Assistant** plugin 2.0.0 or later (declared in `manifest.xml`)
* the **CV import** tables `core_user_skill` and `core_user_career_pref` (migration `Version20261008000001`); the plugin refuses to serve its pages without them

## Install

1. Deploy the code, in the Plugin Manager install and activate **Talent Marketplace** (after the Knowledge AI Assistant).
2. Give an administrator profile the permissions `view`, `manage`, `review` of "Talent Marketplace".
3. Under Settings, check the values and switch it **on** (it is off until then).

## Tests

```
php plugins/TalentMarketplace/tests/matching.php
TM_DB_HOST=127.0.0.1 TM_DB_PORT=3306 TM_DB_USER=root TM_DB_PASS= TM_DB_NAME=tm_test php plugins/TalentMarketplace/tests/integration_mysql.php
```

`matching.php` needs nothing. `integration_mysql.php` needs a MySQL database it may overwrite (the tables it makes are dropped first) and a PHP with `mysqli`: it runs the real install script, the repositories, services, controllers and views with stand-ins for the LMS classes (`tests/lms_stubs.php`), including two tenants, forged ids and escaping.

## Known limits

* Tested on MySQL only. The MSSQL install script follows the other plugins' scripts but has not been run on SQL Server.
* Not run inside a live LMS yet: the controllers, views, menus and permissions were exercised with stand-ins, not through the real framework.
* Texts are English in code (`Support/Text::t`); only the menu and setting labels are in `translations/`. Moving the screen texts to the language management is still to do.
* Status changes are e-mailed; there is no in-app notification.
* Settings are saved with the LMS's `core_setting` row for the current tenant; a tenant that has no row for a setting yet needs it created by the plugin's update.
