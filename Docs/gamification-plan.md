# LMS Gamification — New Gamification Plugin for Forma LMS (Tangerine365)

Planning and status document. Branch: `feat/gamification-rebuild`. §1–§39 are the approved architecture; **§0 (Current Implementation Status)**, §40 (roadmap with status), §41 (risks), §45 (production-readiness gaps) and §46 (next phase) §0 reflects the whole-plugin audit of **2026-10-19**; §40, §41 and §45 keep their 2026-09-29 text with later status notes. When the two disagree, §0 describes what exists; §1–§39 describe what is intended.

> **Revision note**: this document originally proposed the plugin name "Elevate". Per explicit direction, the plugin identity has been changed throughout to **display name "LMS Gamification"**, **technical name "Gamification"**. Every identifier below (namespace, class prefix, table prefix, routes, menu key, settings key, CSS/JS prefixes, event names, file storage) has been updated accordingly, and the menu key has been changed from the collision-prone `_GAMIFICATION` to `_LMS_GAMIFICATION` since Tiga already owns `_GAMIFICATION` (§6). No other findings or recommendations changed.

Repositories inspected:
- LMS: `Zercom-Tech-Team/tangerine-mssql` (this repo), on `feat/gamification-rebuild` (tracks `origin/feat/gamification-rebuild`).
- UI prototype (design reference only, not production code, name unrelated to the plugin's own identity and **not to be renamed**): `dsoft02/elevate-gamify-flow`.

---

## 0. Current Implementation Status

*Whole-plugin audit of `plugins/Gamification/` on **2026-10-19** (`feat/gamification-rebuild`, committed HEAD `5a8e0ceb7` plus the uncommitted Streak Tracking S5–S7, Whole-Plugin Completion and Final Release Preparation changes). Every row was checked in code and tests, not judged on appearance: a feature counts as complete only if its server-side behaviour, persistence, read path and tests all exist. This replaces the 2026-09-29 audit, which predated M4–M9, the hardening milestones and Streak Tracking. The milestone sections (§46) hold the detail and evidence; the completion work is in **Whole-Plugin Completion**, the release status, limitations and deployment checklist in **Final Release Preparation** (end of §46).*

### 0.1 Summary

**The plugin is functionally complete.** Every admin screen (14) and learner screen (8) runs on real, tenant-scoped data. Writes are server-side, guarded and audited. Rewards are idempotent. Tests cover MySQL 8.0, MariaDB 10.11 and SQL Server 2022.

**Release-ready (Final Release Preparation).** What remains is optional (the LMS homepage widget, which needs a core placement point) or a product decision; none blocks release, and all are listed in §0.6. No core Forma file was modified.

### 0.2 Status legend

| Status | Meaning |
|---|---|
| COMPLETE | Server behaviour, persistence, read path and automated tests on three engines |
| COMPLETE (LIMIT) | Complete; a documented product limit applies (§0.6) |
| BLOCKED (CORE) | Needs an approved change outside the plugin (core file or new core event) |
| NOT IN SCOPE | Not part of v1 by decision |

### 0.3 Approved UI conventions

| Convention | Learner area | Admin area |
|---|---|---|
| Section navigation | **Underline tabs** (`gmf_section_nav(..., 'tabs')`). **Do not convert to pills.** | **Pills** (`gmf_section_nav(..., 'pills')`) |
| Items | Hub · Achievements · Badges · Challenges · Leaderboard · Polls · Quizzes · Activity. A module's tab is hidden while its module is off (the tenant's real settings). | Overview · Rules · Levels · Badges · Achievements · Challenges · Leaderboards · Polls · Quizzes · Learners · Activity / Transactions · Reports · Event Log · Settings |
| Overflow | One row that scrolls horizontally (chevrons, edge fades); a section selector at ≤ 767px | Same |

Shared UI: `gamification-core.js` (modals, toasts, menus, section nav), `gmf_*` view helpers, the Lucide icon picker, `gmf-` CSS on theme variables, Chart.js on Overview only.

### 0.4 Feature status matrix

| Area | Status | What exists (evidence) |
|---|---|---|
| **XP** | COMPLETE | `RewardEngine` is the single XP mutation path (M4): immutable `xp_ledger`, non-negative balance, idempotent automatic awards (`processed_events` unique key in the reward transaction), manual award / deduct with mandatory reason and audit, one-time reversals (`reversal_of_id` unique). Sources: rules (M6), challenges (5A), polls (5B), quizzes (5C), badges and achievements (M5 / M7), admin adjustments (M8b). Terminology per tenant (M3). |
| **Levels** | COMPLETE | Persisted per-tenant ladder, threshold order, re-projection of learners on every change, level-up computed in the reward transaction (M4 / M5). Shown on Hub, Leaderboards, Learners, reports. |
| **Badges** | COMPLETE | Catalog with artwork (validated, re-encoded), repeatable grants (`grant_seq`), revocation, tenant-aware unique keys (TU), XP via the engine (M5). Awarded by rules, achievements and admins. |
| **Achievements** | COMPLETE | Catalog (M5); runtime evaluation from trusted sources only (M7): course / LO completion, quizzes passed, perfect quizzes, badges, level, lifetime XP, certificates, polls, learning streak (S6). Unlocks are permanent; only an admin revoke removes one and it is never re-earned. Chained unlocks (S7). **Course-Achievement Tenancy: COMPLETE (2026-10-19)** — LMS course, LO, course-test and certificate sources count only the tenant's own courses, tests and certificates (below). `learning_hours` has no trusted source and is never auto-unlocked (§0.6). |
| **Challenges** | COMPLETE | 7-step builder, opt-in join (CSRF POST), progress only from outbox events, race-safe ranked completions and winners, `challenge.completed` → rules + intrinsic reward (5A). |
| **Streaks** | COMPLETE | Streak Tracking S1–S7 (approved): authoritative tenant-aware day records with a category bitmask, actor attribution (learner-caused only; never polls), LMS-timezone day key, rebuildable cached summaries with a freshness marker, qualifying-activity modes, background rebuild after a mode change, learner Hub tile and Seven-Day card, admin directory / profile / leaderboard / reports with database-side effective-streak sorting, learning-streak achievements (longest run) with reconciliation. No scheduler needed: an expired streak is derived at read time (the §41 #8 blocker no longer applies). |
| **Leaderboards** | COMPLETE | `LeaderboardService` (M7): ledger-based ranking per period (all / month / week), portable rank, anonymisation and department options, learner page with search / paging / "you" row, Hub mini board, admin standings. Admin configuration saved per tenant. **Admin export: COMPLETE (2026-10-19)** — the CSV / Excel / PDF menu was a demo toast; it now streams the Leaderboard report for the standings shown. |
| **Events** | COMPLETE | Forma event adapters for the 8 domain events (4A / 4B), persistent outbox in the LMS transaction (4C), worker `tools/process-events.php` (run / status / retry-failed / cleanup) with retries and leases, `RuleEngine` with typed conditions, 5 frequencies, max / cooldown under a rule lock; Event Log screen on real data. |
| **Quizzes** | COMPLETE | Server-scored attempts, no answer key in the browser, attempt limit under the quiz lock, pass reward and perfect bonus through the engine, `quiz.completed` / `quiz.passed` events (5C). |
| **Polls** | COMPLETE | Single, multiple and rating types; one response per learner (database unique key), server validation, participation XP deduplicated, results only when shared (5B). Anonymous participation never exposed (reports apply a threshold of 5). |
| **Notifications** | COMPLETE (2026-10-19) | Celebration outbox written in the reward transaction (M4 / M5). Delivery: `NotificationService` + POST endpoint `lms/gamification/notifications` (learner, CSRF), each row claimed once by a conditional UPDATE (safe across tabs, concurrent requests and lock conflicts), per-kind switches, celebration level, Notifications module and "Show achievement popups", configurable expiry (`notification_expiry_hours`, default 48 h), batches of 8. Toasts on **every LMS learner page** through Forma's existing `lms.layout.selecting` event (plugin listener, no core change), and on the Gamification pages (Final Release Preparation). |
| **Reports** | COMPLETE | All 8 reports on real data (M9B1 + M9B2): SQL filter / sort / page, tenant-scoped, streamed CSV / Excel / PDF; totals reconcile with the ledger; streak columns (S5). |
| **Admin settings** | COMPLETE | 26 typed, validated, audited per-tenant settings (M3) incl. modules, notifications (with expiry hours), leaderboard and streak options; legacy `core_setting` values migrated once; `manage` + CSRF on save. |
| **Learner administration** | COMPLETE | Learners directory and profile on real data (M8a); award / deduct XP, award / revoke badge and achievement with reason, audit and ledger (M8b); Activity / Transactions on the real ledger with server CSV and reversal. |
| **Tenant isolation** | COMPLETE | Every plugin query through `Db` + `TenantScope` (Cloud `tenant_id`, Enterprise `NULL`, never 0); Cross-Tenant Join Hardening (every joined tenant-owned object scoped); Tenant-Aware Grant Uniqueness; Course-Achievement Tenancy (2026-10-19); notifications only for the signed-in learner in their tenant. A/B/Enterprise tests on three engines. |
| **Authorization / CSRF** | COMPLETE | `RequestGuard`: admin writes need `manage` + CSRF + POST; learner writes need sign-in + CSRF + POST and act only on the signed-in learner; no GET side effects. |
| **Database migrations** | COMPLETE | 28 `learning_gamification_*` tables for both drivers from one generator (`tools/gen-schema.py`); `install.sql` = `update.sql`, idempotent and additive (no destructive step); installer verification against `CanonicalSchema`; upgrade paths tested from M4, M5, legacy, TU and XT fixtures, including interrupted upgrades; uninstall keeps data. Manifest `0.7.0`. The completion work adds no migration. |
| **Overview dashboard** | COMPLETE (LIMIT) | KPIs, XP chart, most-triggered rules, most-earned badges, recent activity and top learners on real data. "Active learners" shows "Not tracked yet" (no agreed definition; §0.6). |
| **LMS homepage widget** | BLOCKED (CORE) | No plugin hook on the LMS dashboard (§13). The widget helper is not rendered anywhere. |
| **Forum activity rewards** | NOT IN SCOPE | Needs a new core event (§41 #3). |

### 0.5 Screens

All 14 admin screens (Overview, Rules, Levels, Badges, Achievements, Challenges, Leaderboards, Polls, Quizzes, Learners, Activity / Transactions, Reports, Event Log, Settings) and all 8 learner screens (Hub, Achievements, Badges, Challenges, Leaderboard, Polls, Quizzes, Activity) read real data. No admin action ends in a demo toast; the generic `demoSave` helper in `gamification-admin.js` is no longer reachable from any page. The remaining calls to `GamificationMockData` are pass-throughs to real settings and terminology, plus the Overview card layout and the Hub defaults that real values overwrite. That is naming debt, not mock data.

### 0.6 Open items (none blocks release)

| Item | Kind | Needs |
|---|---|---|
| LMS homepage summary widget | Optional | A placement point in the core dashboard (a small approved core event); the plugin's page feed could inject it by script, but not robustly (§13, Final Release Preparation) |
| Notification feed outside Gamification pages relies on Forma's `lms.layout.selecting` | Dependency | Nothing now; an approved one-line core event if a Forma upgrade stops firing it per page |
| "Active learners" KPI | Product decision | A definition of "active" |
| `learning_hours` achievement type | Product decision | A trusted source of learning time |
| Forum-activity rewards | Out of scope | A new core event (§41 #3) |
| Rule / challenge conditions on a specific course | Note | The course pickers list only the tenant's courses; an "any course" rule still rewards the learner's own completion of a course another tenant owns, if Forma ever enrols a learner across tenants |
| Production deployment | Process | Explicit approval; the deployment checklist is in Final Release Preparation |

---

## 1. Executive Summary

The LMS ("Tangerine365", a fork of Forma LMS/Docebo CE) already ships a gamification plugin, **Tiga**, built on a legacy pattern (procedural table names `learning_tiga_*`, namespace `Plugin\Tiga`, `g-` prefixed CSS). This plan defines a **brand-new plugin — display name "LMS Gamification", technical name "Gamification"** — that:

- Follows the LMS's *modern* plugin conventions (as demonstrated by `KnowledgeAssistant`, `SupportDesk`, `KnowledgeRepository`), not Tiga's.
- Listens to the LMS's real, already-firing events (`Events::trigger`/`Events::listen` in `lib/lib.events.php`) rather than depending on Tiga's `core.tiga.*` events, so it works whether or not Tiga stays installed.
- Uses the LMS's existing multitenancy convention (`multitenancy/TenantContext.php`, `getTenantQuery()`) — nullable `tenant_id`, `NULL` = Enterprise sentinel — rather than inventing a new one.
- Ships plugin-local, per-driver (MySQL/MSSQL) SQL install scripts, the established convention for plugin schema in this codebase (not Doctrine `Migrations/`, which is reserved for core schema).
- Recreates the **visual design and UX** already worked out in the `elevate-gamify-flow` prototype — which is unusually complete (13 prototype admin screens, 8 learner screens — the LMS build has 14 admin sections and 8 learner sections, §0; a working rule builder and a 7-step challenge-builder wizard, a full data model) — using the LMS's own server-rendered PHP + progressive-JS frontend, not React.
- Explicitly excludes team challenges, per requirements.

Tiga may remain installed and active throughout development; no identifiers below collide with anything Tiga already owns (§6, cross-checked against the Tiga integration-points inspection, including the `_GAMIFICATION` menu-key collision that this revision specifically resolves).

---

## 2. Existing LMS Plugin Architecture — Findings

(Full detail in the agent report; key facts below. All paths relative to repo root.)

- **Manifest**: `plugins/<Name>/manifest.xml` (XML, read by `PluginmanagerAdm::readPluginManifest()`), fields `title/author/name/version/description/category/icon`, optional `dependencies`, `forma_version`, `core`. `name` must equal the folder name.
- **Lifecycle**: `PluginManager` (`lib/lib.pluginmanager.php`) + `PluginmanagerAdm` model drive install/uninstall/activate/deactivate/update. Each DB-mutating step first runs `plugins/<Name>/db/<driver>/<step>.sql` (via `importSqlFile()`), then calls the matching static method (`install()`, `activate()`, …) on the plugin's `Plugin.php`, which extends the abstract base `FormaPlugin` (`lib/lib.formaplugin.php`).
- **Directory convention** (from `KnowledgeAssistant`, the most modern example): `manifest.xml`, `Plugin.php`, `<Name>.php` (thin loader `PluginManager::initialize()` includes), `Event.php` (listener registrations, auto-included for every *active* plugin by `PluginManager::hook()`), `db/{mysqli,mssql}/{install,activate,deactivate,update,uninstall}.sql`, `assets/`, `translations/`, `src/` (PSR-4-ish plugin-local classes with a manual `spl_autoload_register()` bootstrap — the root composer autoloader does **not** include plugin folders), `Features/appCore/{controllers,models,views}` (admin/backend MVC) and `Features/appLms/{controllers,models,views}` (learner/backend-in-LMS MVC).
- **Routing**: single `r=app/name/task` query param, resolved by `RequestHandler::run()` → `PluginManager::get_feature($app, $name)` looks up `%adm_requests`, mapping `app` (`adm`/`alms`/`lms`) to `Features/appCore` / `Features/appLms/admin` / `Features/appLms`. Registered via `FormaPlugin::addRequest($app, $name, $controllerClass, $modelClass)`.
- **Menus**: `FormaPlugin::addMenu()` → `CoreMenu::addMenu()`, rows in `%adm_menu`/`%adm_menu_under` tagged `idPlugin`; rendered by the shared core menu templates — plugins don't ship their own menu chrome.
- **Permissions**: `FormaPlugin::addRole()` registers ACL paths (e.g. `/framework/admin/knowledgeassistant/view`); controllers gate with `checkPerm($mode, $return, $moduleName)`.
- **Assets**: no manifest-driven asset pipeline — plugins call `Util::get_css()`/`Util::get_js()` (aliased `FormaPlugin::css()/js()`) directly in controller `init()`, pointed at their own `assets/` folder, cache-busted with `filemtime()`.
- **DB schema**: plugin-local raw SQL, split `db/mysqli/*.sql` + `db/mssql/*.sql` where MSSQL differs (KnowledgeAssistant, KnowledgeRepository, SupportDesk, Proctoring, Marketplace, aichatbot all do this) — **not** the core Doctrine `Migrations/` pipeline.
- **Cross-plugin integration example**: `KnowledgeAssistant/Event.php` listens to `knowledge.repository.changed/deleted`, fired by `KnowledgeRepository` — the established pattern for one plugin reacting to another's domain events.

## 3. Lovable Prototype UI — Findings

Stack: TanStack Start/Router + Vite + Tailwind + a **hand-rolled** gamification UI kit (`src/components/gam/ui.tsx`: Card, Progress, Chip/RarityChip/StatusChip, Stat, EmptyState, Modal, DataTable, Tabs, Toggle, form controls) layered over Tailwind — the shadcn/radix primitives in `src/components/ui/` are present but **not used** by the gamification screens. All state is an in-memory React context (`src/lib/gamification/store.tsx`); nothing persists — explicitly documented as a visual prototype with no backend.

It is unusually complete: **every** screen the task brief asks about already exists, including a visual rule builder and a 7-step challenge-builder wizard — the only gap is a per-learner admin detail view.

## 4. Prototype Screen/Component Inventory

*(Prototype inventory. The LMS build has **14 admin sections**, adding Learners and Reports and folding Analytics into Overview, and **8 learner sections**; see §0.5/§0.6.)*

**Learner routes** (`src/routes/`, tab nav Hub/Challenges/Achievements/Badges/Leaderboard/Polls/Quizzes/Activity): `index.tsx` (Hub/dashboard), `achievements.tsx`, `badges.tsx`, `challenges.tsx`, `leaderboard.tsx`, `polls.tsx`, `quizzes.tsx` (with in-modal `QuizRunner`), `activity.tsx`.

**Admin routes** (grouped nav Overview/Rewards/Engagement/Audit/Configuration): `admin.index.tsx` (overview KPIs + charts), `admin.rules.tsx` (list + rule-builder modal), `admin.badges.tsx`, `admin.levels.tsx`, `admin.achievements.tsx`, `admin.challenges.tsx` (list + 7-step wizard modal), `admin.polls.tsx`, `admin.quizzes.tsx`, `admin.leaderboards.tsx`, `admin.history.tsx` (XP/reward ledger + inspect modal), `admin.events.tsx` (raw LMS event stream — explicitly labeled as a stand-in for the real PHP plugin's event subscriptions), `admin.analytics.tsx`, `admin.settings.tsx` (terminology, notification position/celebration level, per-module toggles).

**Reusable components**: `Shell.tsx` (TopBar, LearnerShell, AdminShell + nav), `Toasts.tsx` (`ToastStack`, the celebration notification renderer), `ui.tsx` (the design-system primitives above).

**Implied data model** (`src/lib/gamification/types.ts`) — directly informs §15: `Rule` (trigger, conditions[], xp, badgeId, frequency, maxPerLearner, cooldownHours), `Badge` (rarity, requirement, progress), `Level`, `Achievement` (target/current progress), `Challenge` (type, trigger, conditions, maxWinners, eligibility), `Poll`, `Quiz` (questions, passScore, perfectBonus), `LeaderboardEntry`, `ActivityItem`, `RewardTransaction` (learner, reward, source, rule, tenant, status: Granted/Skipped/Reversed, conditionsEvaluated[]), `EventLogItem`, `Settings` (pointName/pointAbbrev, per-module toggles, per-kind notification toggles + position + celebration level), `ToastPayload`.

## 5. Prototype-to-LMS UI Mapping

The prototype is a design and data-model reference; the LMS is classic server-rendered PHP + jQuery, not React. Mapping strategy:

| Prototype concept | LMS realization |
|---|---|
| TanStack Router file routes | `r=adm/gamification/<action>` and `r=lms/gamification/<action>` controller actions (§2 routing), one PHP view per screen |
| React Context store (`useGam()`) | Server-side: PHP services (§38) computing state per-request from DB; client-side: small vanilla-JS/fetch modules per interactive widget (no global client store) |
| Custom `ui.tsx` kit (Card/Progress/Chip/Modal/DataTable/Tabs) | A small PHP partial-view + CSS component library under `plugins/Gamification/assets/css/components/` and `Features/*/views/partials/`, styled to match the prototype visually (see §11 component mapping) |
| `ToastStack` (celebration notifications) | Server queues a notification row (or reuses `Notification`/`badge_notify` session pattern, §14/§22) picked up by a small polling/AJAX JS module that renders the same toast visuals |
| Multi-step challenge-builder modal | A PHP form-in-modal with client-side step navigation (vanilla JS, no SPA framework) — same visual steps, same live-summary sentence pattern |
| Rule builder (WHEN/IF/THEN) | Same visual pattern, rendered server-side, powered by `ConditionBuilder`/`RewardSelector` partials (§35) |
| Settings page (terminology, module toggles) | `Features/appCore/views/gamification/settings.php`, backed by `learning_gamification_settings` |

Patterns to **adapt, not copy**: no client-side global state container; no Tailwind (use the LMS's own CSS conventions, matching `templates/standard`/`templates/modern` structure); no shadcn/radix; the prototype's `Settings.modules` toggle list, `Frequency` enum (`once/once_per_course/once_per_day/once_per_achievement/repeatable`), and `Status` enum (`Draft/Scheduled/Active/Completed/Expired/Disabled`) are worth reusing conceptually as-is since they map cleanly onto DB columns.

## 6. Recommended Plugin Identity

**Display name: "LMS Gamification". Technical name: "Gamification".** (No longer "Elevate" — see revision note above. The technical name is unrelated to the prototype repo's name, `elevate-gamify-flow`, which is retained as-is per instruction and carries no naming relationship to the production plugin.)

### 6.1 Identifier table

| Identifier | Value | Collision check against Tiga |
|---|---|---|
| Display title (user-facing, everywhere) | **LMS Gamification** | Tiga's plugin title is "Tiga" — no collision |
| Technical/manifest name | `Gamification` | Distinct from `Tiga` |
| PHP namespace | `Plugin\Gamification` (+ `Plugin\Gamification\*` for `src/`) | Tiga uses `Plugin\Tiga` / `FormaLms\plugins\Tiga\Features\Events` — no collision |
| Class prefix | `Gamification*` (e.g. `GamificationAdmController`, `GamificationLmsController`) | Tiga uses `Tiga*` — no collision |
| Plugin folder | `plugins/Gamification/` | Tiga is `plugins/Tiga/` — no collision |
| Admin route/module key | `gamification` (`r=adm/gamification/...`) | Tiga's module key is `tiga` — no collision |
| Learner route/module key | `gamification` (`r=lms/gamification/...`) | Tiga's module key is `tiga` — no collision |
| DB table prefix | `learning_gamification_*` (e.g. `learning_gamification_xp_ledger`, `learning_gamification_user_state`, `learning_gamification_badges`, `learning_gamification_achievements`, `learning_gamification_challenges`, `learning_gamification_rules`, `learning_gamification_notifications`) | Tiga uses `learning_tiga_*` — no collision |
| **Menu identifier** | **`_LMS_GAMIFICATION`** | **Confirmed collision avoided on purpose**: Tiga's `Plugin.php` already registers menu key `_GAMIFICATION` (idParent `5`, ofPlatform `alms`). Reusing `_GAMIFICATION` for the new plugin would collide directly. `_LMS_GAMIFICATION` is used instead, per explicit instruction. |
| ACL paths | `/framework/admin/gamification/view`, `/framework/admin/gamification/manage`, etc. | Tiga's ACL paths are scoped under its own `tiga` module segment — no collision (module key differs) |
| Global setting/enable flag | `Enable_Gamification` | Tiga uses `Enable_Tiga` — no collision |
| CSS class prefix | `gmf-` (e.g. `.gmf-dashboard`, `.gmf-badge-card`, `.gmf-metric-card`) | Tiga uses `g-` (e.g. `.g-dashboard__container`, `.g-btn`) — `gmf-` shares no common prefix with `g-` at the class-name level, so no selector can match both; confirmed no existing `gmf-`-prefixed class anywhere in the codebase |
| JavaScript identifiers | No global `window.*` object; where module scoping isn't available, functions are prefixed `gamification*` (e.g. `renderGamificationToast()`) | Tiga has no `window.*` global either, but uses unscoped `Tiga*`-prefixed function names (`renderTigaLucideIcons`, `updateTigaPopup`, `closeTigaDialog`) — `gamification*` shares no token with `Tiga*` |
| Internal domain events (plugin-dispatched, for extensibility) | `gamification.*` — specifically `gamification.xp.awarded`, `gamification.badge.awarded`, `gamification.achievement.unlocked`, `gamification.level.up`, `gamification.challenge.completed` | Tiga's are `core.tiga.*` — different root namespace entirely, no collision |
| Badge/asset file storage | `files/gamification/badges/{...}` | Tiga uses `files/tiga/badges/{...}` — no collision |
| Translation keys | Plugin-local `translations/lang_*.xml`, keys prefixed `_LMS_GAMIFICATION_*` (matching the menu constant) | Each plugin ships its own translation file, loaded independently — as long as new keys aren't copied verbatim from Tiga's own lang file, there is no collision; the `_LMS_GAMIFICATION_*` prefix guarantees this |
| Manifest `category` field | `gamification` (for Plugin Manager UI grouping) | Tiga's manifest likely also declares `category=gamification` — this is a **shared grouping label, not a unique technical identifier** (comparable to two unrelated plugins both being categorized "report"), so no functional collision; both plugins would simply appear grouped together in the Plugin Manager's category filter, which is expected and harmless |

### 6.2 Coexistence confirmation

Every identifier above was checked against the Tiga integration-points inspection (event hooks, table names, route/module name, namespace, CSS/JS prefixes, config keys, category). The **only** identifier that would have collided under the original scheme was the menu key (`_GAMIFICATION`, already owned by Tiga) — resolved by using `_LMS_GAMIFICATION` instead. All other proposed identifiers (namespace, class prefix, module key, table prefix, CSS prefix, JS naming, event prefix, file storage, setting flag) were already distinct and remain distinct under the "Gamification" technical name. Tiga can remain installed and active, unmodified, throughout development and testing of the new plugin.

## 7. Scope

XP/points (configurable terminology) · Levels · Badges · Achievements (progress-tracked) · Individual challenges (first-to-complete, milestone, streak, score/count-based) · Learning streaks · Leaderboards (overall/weekly/monthly/course-scoped, privacy-aware, "always show me") · Polls · Lightweight gamification quizzes (distinct from the LMS's formal Test module) · Centralized Reward Engine · Rule Engine (WHEN/IF/THEN, admin-configurable, no-code) · XP ledger (immutable, auditable) · Celebration/toast notifications · Learner dashboard widget + full learner gamification area · Admin area (rules, definitions, challenges, leaderboards, polls, quizzes, per-learner profile, activity/audit, settings, analytics) · Tenant-aware throughout · MySQL + MSSQL compatible · Services structured for future API/mobile reuse.

## 8. Explicit Non-Goals

- Team challenges/events (individual-only, per requirement).
- Reusing Tiga's schema, classes, views, or business logic as a foundation (light inspection only, done — §6, integration-points only).
- Replacing the LMS's formal Test/Assessment module — gamification quizzes are a separate, lightweight, engagement-only feature (§24).
- Embedding the React/TanStack prototype app or its build pipeline into the LMS.
- Implementing REST/mobile API endpoints now (structure for it only, §36).
- Inventing new tenancy or DB-abstraction mechanisms — reuse what exists.
- ~~Migrations, tables, controllers, or models in this phase — planning only.~~ *(Phase 1 only. Controllers and views were built in Phase 2; tables arrive in the next phase, §46.)*
- Exposing the name "Elevate" anywhere in the final plugin (superseded — see revision note).
- Renaming or modifying the `elevate-gamify-flow` prototype repository — it remains a UI/UX reference only, its name unrelated to the production plugin.

---

## 9. Admin Information Architecture

```
LMS Gamification (admin)
├─ Overview                         — dashboard/metrics (§26)
├─ Rewards
│  ├─ Rules                         — rule engine (§35)
│  ├─ Levels
│  ├─ Badges
│  └─ Achievements
├─ Engagement
│  ├─ Challenges                    — challenge builder (§36)
│  ├─ Leaderboards                  — config + standings
│  ├─ Polls
│  └─ Quizzes
├─ Learners                         — NEW vs. prototype: per-learner gamification profile (§27), incl. manual XP adjustment
├─ Audit & Reporting
│  ├─ Activity / Transactions       — XP ledger + badge/achievement grants + reversals (incl. the history of manual adjustments)
│  ├─ Reports                       — centralized report workspace: 8 report types, filters, preview, CSV/Excel/PDF (§11.1)
│  └─ Event Log                     — raw LMS event stream (debug/traceability, dev-facing)
└─ Settings
   ├─ General                        — enable toggle, point terminology (singular/plural/symbol, presets, live preview), learner experience
   ├─ Notifications                  — celebration position/style, per-kind toggles
   └─ Privacy & Leaderboard behavior
```

This mirrors the prototype's Overview/Rewards/Engagement/Audit/Configuration grouping (already well-designed), with one addition — a **Learners** group — to close the one gap the prototype inspection found: no per-user gamification admin detail view existed there (§27, §40 item 44).

**Revision (Phase 2 UI review): no standalone "XP & Points" page.** An earlier revision of this plan listed an *XP & Points* admin page (terminology + a link to manual adjustments). It was removed because both duties already have a better home, and a separate page only duplicated them:
- **Point terminology** (singular/plural name, optional symbol, presets, live preview) is configured in **Settings → General**, the single authoritative place, and saved with the rest of Settings.
- **Manual XP adjustments** are made per learner from **Learners** (award/deduct with a mandatory reason, §27).
- **XP transaction history**, including those adjustments, is read in **Activity / Transactions**.

The old `r=adm/gamification/xppoints` route is kept only as a redirect to Settings for old links/bookmarks. A dedicated XP analytics/economy screen may be designed later, but it is not part of the current plan.

**As built (approved UI):**
- **The grouping above is conceptual.** On screen, the admin area is **one flat pill navigation** in this order: Overview · Rules · Levels · Badges · Achievements · Challenges · Leaderboards · Polls · Quizzes · Learners · Activity / Transactions · Reports · Event Log · Settings. That is **14 sections**.
- **Active state:** the active section is a filled primary-colour pill.
- **Overflow:** when the pills don't fit, the row scrolls horizontally, with chevrons and edge fades. It never wraps or clips. At ≤ 767px it becomes a section selector (§0.3).
- **The prototype's separate Analytics screen is folded into Overview.**
- **Reports is a first-class section.** The contextual exports on Leaderboards, Activity / Transactions and Event Log **stay**: they export what the admin is looking at in that module. Reports is the centralized reporting workspace. It does not replace them.

## 10. Learner Information Architecture

```
LMS Gamification (learner)
├─ Hub          — dashboard/overview (hero XP+level card, streak, featured challenge, mini leaderboard, recent activity, badges)
├─ Achievements — in-progress / unlocked
├─ Badges       — All / Earned / Recently earned / Locked
├─ Challenges   — Active / Upcoming / Completed
├─ Leaderboard  — All time / Month / Week × Global / Department / Course
├─ Polls
├─ Quizzes
└─ Activity     — full XP/reward history, filterable by kind
```

Matches the prototype's 8-tab nav directly. Polls and Quizzes are **separate tabs** (decided; §41 #6 resolved).

**Navigation convention (approved):**
- The learner area uses **lightweight underline tabs**, **not pills**. The active item has a primary-colour underline.
- The aim is for the area to feel like part of the normal LMS learner experience, which is why it differs from the admin pill navigation (§9). Do not unify the two styles.
- Tabs whose module is switched off in Settings → Modules are hidden: Achievements, Challenges, Leaderboard, Polls, Quizzes.
- On narrow widths the tabs scroll. At ≤ 767px they become a section selector (§0.3).

---

## 11. Admin Screen-by-Screen UI Plan

| Screen | Purpose | Key components | Primary actions | Filters | Modal/drawer | Empty state | Responsive |
|---|---|---|---|---|---|---|---|
| Overview | At-a-glance health of the gamification program | 8 KPI cards (Active learners, Total XP awarded, Badges awarded, Achievements unlocked, Active challenges, Challenge completions, Poll participation, Quiz participation). XP awarded over time chart (period selector). Most triggered rules. Most earned badges. Recent gamification activity. Top learners. | — (read-only) | Chart period | — | "No activity yet" placeholder with setup checklist | Stat grid collapses to 2-col → 1-col |
| Rules | Manage reward rules | DataTable (name, trigger, status, times triggered), RuleBuilder | Create rule, edit, disable, delete | Search, status | RuleBuilder modal (WHEN/IF/THEN + live summary sentence, §35) | "No rules yet — create your first rule" + CTA | Table → stacked cards on mobile |
| Levels | Define level ladder | DataTable (number, name, min XP, icon, active), drag-reorder | Create/edit/reorder/deactivate level | — | Level form modal | "Define your first level" | Table stacks |
| Badges | Manage badge catalog | DataTable/grid (rarity chip, category, XP reward), BadgeCard preview | Create/edit/deactivate badge, upload image | Category, rarity, active | Badge form modal (criteria linked to a Rule) | "No badges yet" | Grid reflows |
| Achievements | Manage progress-based achievements | DataTable, AchievementCard w/ target | Create/edit/deactivate | Active/inactive | Achievement form modal | "No achievements yet" | Table stacks |
| Challenges | Manage individual challenges | DataTable (type, status, participants, winner), ChallengeCard | Create (7-step wizard), edit, end early, view participants | Status, type | ChallengeBuilder wizard modal (Details→Trigger→Conditions→Rewards→Eligibility→Schedule→Review, §36) | "No challenges yet — launch one" | Wizard becomes full-screen sheet on mobile |
| Leaderboards | Configure + preview standings | Config panel (toggles: enabled, show department, anonymize, default period/scope), LeaderboardTable preview | Save config | Period, scope | — | — | Config panel stacks above table |
| Polls | Manage polls | DataTable with type chip, status, responses; results drawer with result bars | Create/edit/close/delete poll | Search, status | Poll builder modal (§23): type (Single choice / Multiple answers / Rating scale), question, optional description, dynamic options with drag or keyboard reordering, start/end date, XP reward, anonymous voting, show results to learners, live learner preview | "No polls yet" | Table stacks |
| Quizzes | Manage gamification quizzes | DataTable | Create/edit/close quiz | Status | Quiz form modal (questions, pass score, attempts, XP + perfect bonus) | "No quizzes yet" | Table stacks |
| Learners *(new)* | Per-learner gamification profile — closes prototype gap | Learner search/list; detail view: XP total, level+progress, badges, achievements, challenge progress, current/longest streak, XP ledger, activity feed | Award XP, deduct XP, award/revoke badge, award/revoke achievement — all logged | Search by name/dept | Manual-adjustment modal (amount + reason, mandatory) | "Select a learner to view their profile" | Detail view becomes single-column stack |
| Activity / Transactions | Full auditable XP/reward ledger | DataTable (learner, reward, amount, source, rule, tenant, status, date), Inspect drawer | Filter, export, reverse a transaction (admin) | Search, status (Granted/Skipped/Reversed), reward type | Inspect modal (rule, triggering event, conditions evaluated) | "No transactions yet" | Table → cards |
| Reports *(new vs. prototype)* | Centralized report generation and export, so admins needn't visit several modules (§11.1) | Generate Report form (report type + contextual filter groups), results table | Generate, search, page, export CSV / Excel / PDF | Report type, date range (presets + custom start/end), plus per-report filters (e.g. department, learner, level, event type, transaction type, status) | — | "Choose a report and generate it" / "No records match" | Filter grid 4 → 2 → 1 columns (container queries); custom dates stack when the column is narrow |
| Event Log | Raw LMS event stream the plugin has observed (debug/traceability) | DataTable (event, learner, context, rules triggered, result) | Inspect, contextual CSV export | Search, event type | Inspect drawer | "No events observed yet" | Table stacks |
| Settings | Global/tenant configuration, incl. point terminology (singular/plural/symbol, presets, live `3,750 XP` preview) | Grouped form sections per §39 | Save (one page-level save, no separate terminology save) | — | — | — | Sections stack |

### 11.1 Reports

Reports is the centralized reporting workspace (`r=adm/gamification/reports`). Contextual exports elsewhere remain.

- **Architecture:**
  - `GamificationReports` holds the report definitions and **one query engine**: normalize → dataset → filters → search → sort → page.
  - The preview and every export run through that same engine, so an export contains exactly the rows the preview matched.
  - `GamificationReportExporter` writes:
    - **CSV**: UTF-8 BOM, raw numbers, ISO dates.
    - **Excel**: `.xlsx` via `ZipArchive`, with a sanitised sheet name.
    - **PDF**: TCPDF, capped at 1,000 rows, with a note when truncated.
  - All parameters travel in the URL, validated by `normalize()`. Access is protected by the controller's `view` check. Failures are logged, and the admin is sent back with a friendly message.
- **Report types (8):**
  - Learner Summary
  - XP / Transactions
  - Badges & Achievements
  - Challenge Participation
  - Leaderboard
  - Quiz Performance
  - Poll Participation
  - Gamification Engagement
- **Filters:** Report type and Date range (presets or custom start/end) apply to every report. Each report adds its own groups from this set:
  - Department, Learner, Level, Status
  - Event type, Transaction type, Transaction status (Granted / Skipped / Reversed)
  - Type, Badge / achievement
  - Challenge, Participation status
  - Period, Scope
  - Quiz, Pass / fail
  - Poll
  - Activity type
  - For example, XP / Transactions uses Date, Department, Learner, Event type, Transaction type and Status.
- **Results:** search, record count, sortable columns, pagination, and CSV / Excel / PDF export.

| Capability | Status |
|---|---|
| UI (form, filters, results, paging, export menu) | COMPLETE (approved) |
| Query engine (filter/search/sort/page), export parity | COMPLETE (server-side) |
| CSV / Excel / PDF generation | COMPLETE (server-side) |
| Data source | All eight reports on persisted data via `src/Reports/` providers (M9B1: four; M9B2: Challenge, Quiz, Poll, Engagement). No report reads `GamificationMockData`; the preview markers are gone |
| Tenant scoping, SQL-level paging, streamed large exports | COMPLETE for all eight reports (M9B1 + M9B2) |
| **Overall** | **COMPLETE** |

## 12. Learner Screen-by-Screen UI Plan

| Screen | Purpose | Key components | Actions | Filters | Empty state | Responsive |
|---|---|---|---|---|---|---|
| Hub | Dashboard/entry point | Hero card: current level, XP total, progress to next level. 4 stat tiles: Rank, Learning streak, Badges, Achievements. Featured challenge with progress. Seven-day streak. Mini leaderboard (up to 5 + "you"). Recent activity. Recent badges. Dashboard-widget preview. | "Continue challenge" | — | N/A (always has at least zero-state tiles) | Hero + tiles stack to single column |
| Achievements | Track progress toward achievements | In-progress cards (progress bar, e.g. `7/10`), unlocked history cards | — | — | "No achievements unlocked yet — here's how to start" | Cards stack |
| Badges | Badge gallery | Tabbed grid (All/Earned/Recently earned/Locked), BadgeCard (rarity, requirement, progress or lock icon) | — | Tab | "No badges yet" | Grid reflows 4→2→1 col |
| Challenges | Active/upcoming/completed challenges | Tabbed list, ChallengeCard (progress, winner banner, "opens {date}" for scheduled) | Join challenge (if opt-in type), log progress | Tab | "No active challenges — module disabled" or "check back soon" | Cards stack |
| Leaderboard | Full standings | Period tabs, scope select (+ conditional dept/course sub-select), LeaderboardTable with current-user row always visible (pinned if outside top N) | — | Period, scope | "Leaderboards are disabled" | Table → condensed rows |
| Polls | Vote in active polls | PollCard for single choice, multiple answers (with max selections) and rating scale; result bars / average after voting when "show results" is on | Vote | — | "No active polls" | Cards stack |
| Quizzes | Take gamification quizzes, presented as **engagement cards** rather than formal LMS assessment objects | QuizCard (XP, perfect bonus, pass mark, attempts, best score) → Modal QuizRunner (intro stats → question stepper → results with pass/fail + bonus) | Start quiz, submit answers, view results | — | "No quizzes available" | Modal becomes full-screen |
| Activity | The **learner's own** reward/activity history. This is not the admin Activity / Transactions ledger, which is an audit tool across all learners. | Filters: All · XP · Badges · Achievements · Levels · Challenges · Quizzes · Polls. Search. Entry: icon + title + description/context + reward/XP where applicable + timestamp. "Load more". | Filter, search, load more | Category, search | "No activity yet" / "No matches" | List stacks |

## 13. Learner Dashboard Integration

**Belongs on the main LMS dashboard** (compact): a single **LMS Gamification** summary widget — current level + name, XP progress bar (`3,750 / 5,000 XP`), current streak, leaderboard position, 2–3 recent badges. Everything else (full achievement list, challenge browser, poll/quiz taking, full activity history, leaderboard table) **belongs in the dedicated LMS Gamification learner area** (§10), reached via a "View all" link on the widget.

Integration mechanism — two candidates found in the LMS, to be confirmed during Phase 2 implementation:
1. **Existing "dashboard block" system**: the skeleton shows `appCore/views/dashboard`, `appCore/modules/.../dashboardsettings`, and `widget/lms_block/`, and the tenancy report lists a tenant-scoped `dashboard_layouts` table — this strongly suggests the LMS already has a native, user-configurable dashboard-widget/block registry. **Recommended** approach if confirmed: register the LMS Gamification summary widget as a block in this system.
2. **Event-injected widget** (fallback, proven pattern): `KnowledgeAssistant`/`aichatbot` inject floating widgets via an unconditional page-load event (`knowledge.repository.widget`, `core.ai.widget`, fired from `appLms/index.php`). Workable but was designed for floating chat-style widgets, not dashboard tiles — less ideal fit for a dashboard summary card.

**Action item**: Phase 2 must inspect `appCore/views/dashboard/`, the `dashboardsettings` module, and `widget/lms_block/` before committing to one mechanism (flagged in §41 open questions).

**Status (2026-09-28): BLOCKED, deferred.** Phase 2 found that the dashboard block system could not be confirmed plugin-extensible without a core change. The only page-load hooks are other plugins' events. The compact widget therefore ships only as a labelled **preview** on the learner Hub (`gmf_dashboard_widget_html()`); the rationale is in `plugins/Gamification/Event.php`. Real embedding needs either confirmation that the block system is extensible, or an approved new core event such as `lms.dashboard.widgets`. It is scheduled with notifications (§40, Phase 8), after the widget has real data to show.

## 14. Celebration Notification UX

Modeled directly on the prototype's `ToastStack`, adapted to a stateless page-request model:

- **Position**: admin-configurable, Top Right or Bottom Right (per §37 settings), default Top Right.
- **Trigger types**: XP (`+500 XP`), Badge Unlocked, Achievement Unlocked, Level Up — each with a distinct icon and short title/body, matching the prototype's wording exactly (e.g. "Level Up! You reached Level 4 — Expert").
- **Behavior**: stack up to ~4 concurrent toasts, auto-dismiss after ~6–7s, manual dismiss (✕), non-blocking, `aria-live="polite"` for accessibility, queued (not dropped) if multiple rewards fire from one event, "View" action linking into the relevant LMS Gamification screen (badge detail, achievement detail).
- **Delivery across page requests** — this is the key architectural question, since PHP is stateless per-request unlike the prototype's live React state:
  - The LMS already has **two** relevant mechanisms found in inspection: `lib/lib.notification.php`'s `Notification` class (session-queued toasts, `Notification::success/error/...`, consumed client-side on next render) and Tiga's own `badge_notify` session-flag pattern (set server-side, read + cleared on next `appLms/index.php` load, per the event-system report).
  - **Recommended**: a `learning_gamification_notifications` table (durable, not session-only, so a reward earned via a background/cron-triggered rule — e.g. a streak processed overnight — still surfaces on the learner's next visit) + a lightweight AJAX polling endpoint (`r=lms/gamification/notifications`) the toast JS module calls every N seconds while a learner page is open, marking rows read once shown. This avoids the fragility of session-only queues (lost on session expiry, awkward for cron-originated rewards) while still rendering with the same toast visuals as the prototype.
  - Avoid duplicate display: mark-as-shown is transactional (`UPDATE ... SET shown_at = NOW() WHERE id = ? AND shown_at IS NULL`), so a race between two tabs can't double-show.

---

## 15. Gamification Domain Model

Conceptual schema (no tables created in this phase). All tables carry a nullable `tenant_id INT` following the LMS's existing convention (§31), prefix `learning_gamification_`.

| Table (concept) | Purpose | Key fields |
|---|---|---|
| `settings` | Terminology + module toggles | tenant_id, tab, field, value |
| `levels` | Level ladder | tenant_id, number, name, min_xp, icon (Lucide identifier), image, description (max 255 chars), active, sort_order |
| `user_state` | Cached per-user aggregate (authoritative source is the ledger, §16) | tenant_id, user_id (unique), xp_total (**effective, never < 0**), xp_earned_total, level_id, current_streak, longest_streak, last_activity_date |
| `xp_ledger` | Immutable reward transaction log | tenant_id, user_id, entry_type, reward_type (xp/badge/achievement) + reward_ref_id, status (granted/skipped), **amount (requested) / applied_amount (after the non-negative rule) / balance_after**, source_type, source_ref, rule_id, event_name, event_log_id, processed_event_id, course_id, description, reason, context_json, created_by, created_at, reversal_of_id (unique) |
| `badges` | Badge catalog | tenant_id, name, description (max 255 chars), icon (Lucide identifier, via the shared icon picker), image (optional artwork), category (controlled list), rarity, criteria_rule_id (NULL = manual award only), xp_reward, active, max_obtainable, valid_from/to |
| `user_badges` | Awarded badges | tenant_id, user_id, badge_id, awarded_at, awarded_by, source_event_id, revoked_at, revoked_by |
| `achievements` | Achievement catalog | tenant_id, name, description, icon, target, xp_reward, badge_id, active |
| `user_achievements` | Progress + unlocks | tenant_id, user_id, achievement_id, current_progress, unlocked_at |
| `challenges` | Challenge definitions | tenant_id, title, description, type, trigger_event, conditions_json, target, max_winners, start_date, end_date, reward_xp, reward_badge_id, eligibility_json, status |
| `challenge_participants` | Per-user progress/winners | tenant_id, challenge_id, user_id, progress, joined_at, completed_at, is_winner, winner_rank |
| `rules` | Rule engine definitions | tenant_id, name, trigger_event, conditions_json, actions_json, frequency, max_per_learner, cooldown_hours, status, times_triggered, last_triggered_at |
| `processed_events` | Idempotency ledger (§30) | event_name, source_type, source_id, user_id, dedupe_hash (unique), processed_at |
| `streak_log` | Daily qualifying-activity log | tenant_id, user_id, activity_date, qualifying_event — unique (user_id, activity_date) |
| `leaderboard_cache` | Optional materialized ranks | tenant_id, period_type, period_key, user_id, rank, xp, computed_at |
| `polls` / `poll_options` / `poll_responses` / `poll_response_options` | Poll system (§23) | polls: type (`single_choice`/`multiple_choice`/`rating_scale`), question, description, max_selections, scale_min/max, start/end, xp_reward, anonymous, show_results, status; options: text, sort_order; responses: one per (poll_id, user_id) — unique — with rating; response_options: (response_id, option_id) unique |
| `quizzes` / `quiz_questions` / `quiz_options` / `quiz_attempts` / `quiz_answers` | Gamification quizzes | title, questions, correct options (server-only), pass_score, attempts_allowed, xp_reward, perfect_bonus |
| `notifications` | Durable celebration queue (§14) | tenant_id, user_id, kind, payload_json, shown_at, created_at |
| `event_log` *(added 2026-09-28; backs the admin Event Log screen)* | Normalised LMS events observed + outcome | tenant_id, event_name, user_id, source_type, source_id, context_json, rules_matched, result, created_at — retention/purge policy required |
| `audit_log` | Manual admin actions | tenant_id, actor_admin_id, action, target_type, target_id, before_json, after_json, created_at |

Full table names follow `learning_gamification_<concept>`, e.g. `learning_gamification_xp_ledger`, `learning_gamification_user_state`, `learning_gamification_badges`, `learning_gamification_user_badges`, `learning_gamification_achievements`, `learning_gamification_challenges`, `learning_gamification_rules`, `learning_gamification_notifications`.

## 16. XP Architecture

- **Centralized terminology**: a `TerminologyService` reads `settings` (tab=`terminology`: `singular`, `plural`, `symbol`) and exposes one helper (e.g. `Gamification::pointLabel($amount)`) used by every view/template — never hardcode "XP". Mirrors the prototype's `pointLabel`/`Settings.pointName`/`pointAbbrev` fields exactly.
- **Ledger is authoritative**: every award/deduction is an `xp_ledger` row; `user_state.xp_total` is a cache updated transactionally alongside each ledger insert (same DB transaction), never written independently — never trust an update to the cache column alone.
- **Formatting**: locale-aware thousands separator (`3,750 XP`), centralized in the same service.
- **Admin adjustments**: `created_by` set, `description` required, fully auditable (§39), always appear in the learner's own Activity screen labeled appropriately (e.g. "Admin Adjustment").
- **Reversals**: a reversal is a new ledger row (`reversal_of_id` pointing at the original), never a delete/update of history — preserves the audit trail. A unique index on `reversal_of_id` makes a second reversal of the same row impossible.
- **Non-negative balance (M0 decision 3)**: the effective balance (`user_state.xp_total`) never drops below 0 by default. A deduction or reversal larger than the balance is still recorded with its full requested `amount`; `applied_amount` holds what was actually applied and `balance_after` the resulting effective balance, so the clamp is visible in the audit trail. Levels use the effective balance.

## 17. Level Architecture

Admin-defined ladder (`levels` table): number, name, min_xp, icon, optional image, description, active, sort order. `LevelService::recomputeLevel($userId)` runs after every XP change (within the same transaction that updates `user_state.xp_total`): finds the highest `min_xp <= xp_total` among active levels for the user's tenant, and if it differs from `user_state.level_id`, updates it and emits a level-up reward (celebration notification + optional `gamification.level.up` internal event) via the Reward Engine (§26), never inline in the listener.

## 18. Badge Architecture

Fields per §15. Badges are awarded by the Reward Engine as the *action* side of a Rule (a rule's `actions_json` can include `award_badge: <badge_id>`) or directly by an admin (manual award/revoke, audited). `max_obtainable` and `valid_from/valid_to` are enforced in the Reward Engine before insert, not left to UI validation alone (server-side is authoritative, §33). Revocation sets `revoked_at`/`revoked_by` on the `user_badges` row rather than deleting it — preserves history.

## 19. Achievement Architecture

Distinct from badges: achievements track **progress toward a target** (`current_progress`/`target`, e.g. "Courses Completed 7/10") rather than being a one-shot criteria match. `AchievementService::incrementProgress($userId, $achievementKind, $delta)` is called by relevant listeners (course completion, badge count, level reached, streak length); when `current_progress >= target` and `unlocked_at IS NULL`, the Reward Engine fires (XP + optional linked badge, and an internal `gamification.achievement.unlocked` event).

## 20. Challenge Architecture

Individual only (no team challenges). `type` enum: `first_to_complete`, `milestone` (count-based, e.g. "complete learning activities across N courses"), `streak` (consecutive-day based), `score` (e.g. first 100% quiz score). Flexible engine, not one hardcoded implementation per example in the brief:

- `trigger_event` + `conditions_json` (same shape as Rule conditions, §35) select which LMS events count toward this challenge.
- `ChallengeEngine::onQualifyingEvent()` updates the relevant `challenge_participants.progress` row (creating it on first qualifying activity if the challenge allows open participation, or requiring an explicit "Join" per §12 for opt-in types).
- **First-to-complete concurrency** (critical): when progress reaches `target` for a `max_winners`-limited challenge, winner assignment is an `INSERT` into a row with a **unique constraint** scoped to `(challenge_id, winner_rank)` inside a DB transaction; a second concurrent completion that violates the unique constraint is caught and treated as "not a winner" rather than retried — see §30 for why this is safe across both MySQL and MSSQL.
- `status` lifecycle: `Draft → Scheduled → Active → Completed/Expired`, transitions driven by `start_date`/`end_date` plus a scheduler check (or evaluated lazily on read — decide in Phase 7). Completion emits an internal `gamification.challenge.completed` event.

## 21. Streak Architecture

- **Qualifying activity is admin-configurable**, not hardcoded to login — default candidate set: login, course/LO progress, quiz/test attempt, per §21 of the brief ("should not simply mean logged in unless the admin chooses login").
- `streak_log` has one row per `(user_id, activity_date)` — a unique constraint prevents double-counting multiple qualifying events on the same day.
- **Timezone/daily boundary**: use the tenant's configured timezone (LMS already has regional settings, `appCore/modules/regional_settings`) to compute "activity_date" consistently — flagged for confirmation during Phase 7 (which exact source of truth for tenant timezone to use).
- `StreakService::recompute($userId)` updates `current_streak`/`longest_streak` on `user_state` when a new qualifying day is logged, and a new scheduled task (modeled on the existing `scheduler/Tasks/InactiveUserLockTask.php`) detects streak breaks for users who *didn't* log a qualifying day, since streak breaks can't be detected from an event (absence of activity isn't an event).

## 22. Leaderboard Architecture

- Scopes: overall (all-time), weekly, monthly, course-specific (where feasible — depends on whether XP can be attributed to a course, via `source_type='course'` on ledger rows).
- Computed from `xp_ledger` (sum by period) rather than only from the cached `user_state.xp_total`, so weekly/monthly views are accurate without a separate rollup job — optionally backed by `leaderboard_cache` for performance at scale (§32).
- **"Always show current user"**: two queries — top-N window, plus (if the user isn't in that window) a second query for their own rank, computed via `COUNT(*) WHERE xp > :userXp` + 1 (portable across MySQL and MSSQL without relying on window-function version availability — safer default than `RANK() OVER`, which needs confirming MySQL 8+ is guaranteed across all deployments).
- Privacy: admin toggle to anonymize (initials only, matching the prototype's `anonymise` setting), and a per-tenant enable/disable.

## 23. Poll Architecture

Question, options, start/end date, active status, one-response-per-user unless `multiple` is set, `anonymous` flag (hides identity in results, not in the response record itself — admins can still audit), `showResults` visibility control, optional XP reward for participation (via the same Reward Engine, trigger `gamification.poll.answered` — see §29, this is a **MISSING EVENT** the plugin itself will emit in-process, not depend on core for).

**Poll types (approved UI, supersedes the single-choice-only concept):**

| Type | Learner input | Server rules (to implement) |
|---|---|---|
| `single_choice` — Single choice | exactly one option | one response per learner per poll; option must belong to the poll |
| `multiple_choice` — Multiple answers | one or more options, up to an optional `max_selections` | one *submission* per learner per poll (the response carries N option rows); respondents are counted separately from option votes; validate 1 ≤ n ≤ max and no duplicate options |
| `rating_scale` — Rating scale | one rating on the configured scale (UI today: 1–5 stars) | integer within the configured min/max; results show distribution + average |

**Builder fields (approved UI):**
- type, question, optional description;
- dynamic options (add/remove, minimum enforced), reordered by drag or Alt+↑/↓;
- start date, end date;
- XP reward for participation;
- anonymous voting;
- show results to learners;
- live learner preview.

**Schema implication:** `polls` gains `type`, `description`, `max_selections`, `scale_min`, `scale_max`, `show_results`, `anonymous`. `poll_options` gains `sort_order`. `poll_responses` stores one row per response (`poll_id`, `user_id`, unique per tenant) with its choices in `poll_response_options` (response_id, option_id), plus `rating` for rating scale.

**Integrity rules:**
- A unique `(poll_id, user_id)` on the response table enforces one submission per learner, including for Multiple answers.
- Participation XP goes through the Reward Engine with dedupe key `poll:{id}:user:{id}`.
- Status and date window are validated server-side.

**Status:** all three types and every builder control are **UI COMPLETE / BACKEND PENDING**. Nothing is persisted, and votes are recorded only in the page. The rating scale is fixed at 1–5 in the UI; a configurable scale is a schema option, not yet a UI control.

## 24. Gamification Quiz Architecture

Deliberately lightweight — **not** a reimplementation of the LMS's formal Test/Assessment module (`appLms/modules/test/`, `lms.test.complete` event, `_object_test` content type). Where the boundary sits:

| | LMS formal Test | LMS Gamification quiz |
|---|---|---|
| Purpose | Certifiable assessment, tied to course completion/certificates | Engagement/fun, standalone or bonus |
| Question bank | Full question-bank system (`quest_bank` module) | Simple inline questions authored per-quiz |
| Scoring | Feeds course progress/certificates | Feeds XP + optional badge only |
| Attempts/proctoring | Full LMS proctoring integration possible | Simple attempt-count limit, no proctoring |

Fields: title, description, questions (single/multiple choice), correct answers (server-side only, never sent to client — §33), XP reward, pass threshold, perfect-score bonus, attempts allowed, start/end date, optional badge/achievement reward, optional leaderboard inclusion.

**Learner UI (approved):**
- Quizzes are listed as **engagement cards** (XP, perfect bonus, pass mark, attempts used / allowed, best score), not as LMS course test objects.
- Taking a quiz opens the modal Quiz Runner: intro → question stepper → results.
- The Gamification Quiz / Forma LMS Test distinction in the table above **remains authoritative**.

**Security requirement (non-negotiable):** correct answers must **never** reach the learner browser.
- The runner receives questions and options only.
- Each attempt is started server-side (the attempt row is created and the attempt limit checked in a transaction).
- Answers are submitted to the server, which scores the attempt, decides pass/fail and the perfect-score bonus, and awards XP through the Reward Engine with dedupe key `quiz_attempt:{id}`.
- The response returns only the result, plus per-question feedback if the quiz allows it after submission.

**Current state (audit 2026-09-29): NOT CORRECTED.**
- *Resolved in Phase 5C.* Until then `Features/appLms/views/gamification/quizzes.php` embedded each quiz's full `questions` array, **including `correct`**, in a `<script type="application/json">` block, and `gamification-learner.js` scored in the browser.
- Now the page carries no questions; the runner fetches them on Start without any correctness, and the server scores the submission (see the Phase 5C section).

## 25. Rule Engine Architecture

> **Implemented in M6** (§46, "M6 — Rule Engine Core"): vocabulary pinned in `EventRegistry`, typed AND-only conditions, `actions_json = {xp, badge_id}` (achievement progress is not a rule action), `once_per_source` instead of `once_per_achievement`, entry point `RuleEngine::handle(NormalizedEvent)`. The text below is the Phase 1 design.

`Trigger → Conditions → Actions`, matching the prototype's `Rule` type exactly (`trigger: GamEvent`, `conditions: Condition[]`, actions folded into `xp`/`badgeId` fields in the prototype — generalized here to an `actions_json` array so a rule can award XP **and** a badge **and** progress an achievement in one rule, per the brief's example).

- `trigger_event`: one of the LMS events in the inventory (§27), normalized to a small `GamEvent`-style vocabulary internally (e.g. `course.completed`, `quiz.passed`) mapped from the raw LMS event name — this indirection means adding a new raw LMS event later doesn't change the rule data shape.
- `conditions_json`: array of `{field, operator, value}` (e.g. `course = "Leadership Fundamentals"`, `score >= 90`), evaluated by a `ConditionEvaluator` against the event payload — no PHP required per rule.
- `actions_json`: array of `{type: 'xp'|'badge'|'achievement_progress', ...params}`.
- `frequency`: `once | once_per_course | once_per_day | once_per_achievement | repeatable` (adopted directly from the prototype's `Frequency` type — already the right shape). `max_per_learner` and `cooldown_hours` provide additional guardrails.
- Execution is entirely server-side within the `RuleEngine::evaluate($event)` call, itself invoked only from Services (§33), never from a controller directly.

## 26. Reward Engine Architecture

Single centralized `RewardEngine::grant($userId, $rewardSpec, $context)` service that **all** XP/badge/achievement/level awards pass through — rules, challenges, manual admin actions, and quiz/poll completions alike. Responsibilities: idempotency check (§30), ledger insert, cache update, level recompute, badge/achievement grant, celebration notification enqueue, audit log entry, and emitting the relevant internal `gamification.*` event (`gamification.xp.awarded`, `gamification.badge.awarded`, `gamification.achievement.unlocked`, `gamification.level.up`, `gamification.challenge.completed`) for extensibility. No reward logic exists anywhere else — listeners and controllers only ever call this engine, never write `xp_ledger`/`user_badges` directly.

---

## 27. User Gamification Administration

The one screen the prototype didn't build — new **Learners** section (§9, §11). Per-learner detail view: XP total, level + progress bar, badges (with award date), achievements (with progress), challenge participation/progress, current + longest streak, full XP ledger, full activity feed. Admin actions — award/deduct XP, award/revoke badge, award/revoke achievement — each require a reason, go through the Reward Engine (never bypass it), and produce an `audit_log` row plus an `xp_ledger` row (for XP) so "why does this user have 3,750 XP" (§39) is always answerable by reading the ledger alone.

---

## 28. LMS Event Inventory

Legend: Fit = suitability for gamification triggers.

| Event | Source (file:line) | Payload | Fires when | Fit | Recommended use |
|---|---|---|---|---|---|
| `core.user.logging_in` / `core.user.logged_in` | `lib/lib.authenticationmanager.php:78,86` | `user` (FormaUser) | Successful login | Yes | Daily-login streak, first-login-of-day XP |
| `core.user.registered` *(deprecated)* | `lib/lib.aclmanager.php:624` | `idst` | Registration | Yes | Welcome badge/XP (note: marked deprecated upstream — verify still fires before relying on it) |
| `lms.course_user.creating`/`created` | `appLms/lib/lib.subscribe.php` | `id_user`, `id_course`, subscription data | Enrollment | Yes | "Enrolled" XP/quest step |
| `lms.course_user.updating`/`updated` | `appLms/lib/lib.subscribe.php` (multiple sites), `appLms/lib/lib.stats.php:354` | `id_user`, `id_course`, `old_data`/`new_data` (status incl. `_CUS_END`) | Status/level change, incl. completion | Yes | Course completion XP/badge |
| `lms.lo_user.creating`/`created`/`updating`/`updated` | `appLms/class.module/track.object.php`, `appLms/models/CoursestatsLms.php`, `appLms/modules/scorm/soaplms.php:184` | `id_reference`, `id_user`, `object_type`, `id_track`, `environment` (`course_lo`/`games`), `old_data`/`new_data` | LO/SCORM track change (incl. Learning Games score/attempts, §28 note) | Yes | LO completion XP, "beat your high score" achievement |
| `lms.coursepath_user.completed` | consumed in `eventListeners/listeners.certificate.php:24` | course path completion data | Course path finished | Yes | Learning-path badge |
| `lms.test.complete` | `appLms/modules/test/do.test.php` (4 sites) | `object_test`, `idst`, `acl`, `lang`, `test_score`, `date` | Test/quiz completed | Yes | Quiz-passed XP, perfect-score badge (inspect `test_score`) |
| `lms.certificate_user.assigned` | `appLms/lib/lib.certificate.php:905,1003` | `id_user`, `id_certificate`, `new_data` | Certificate issued | Yes | Certificate badge |
| `core.competence_user.assigned`/`unassigned` | `appCore/models/CompetencesAdm.php` | user/competence ids | Competence (un)assigned | Yes | Skill badge |
| `core.logger.activitylog` | widespread (poll.php, newsletter.php, admin controllers, etc.) | free-form `['action' => ...]` | Any logged action | Maybe | Fallback firehose only — not typed/reliable, avoid as a primary trigger |
| `core.group_member.*`, `core.orgchart_user.*`, `core.orgchart.*`, `core.role.*`, `core.group.*` | admin controllers | admin data | Org-structure CRUD | No | Not learner behavior |
| `lms.catalog.member.assigned`/`unassigned` | catalogue module | ids | Catalogue enrollment | Maybe | Possible catalogue-level tracking |
| `appCore/Events/**`, `appLms/Events/**` (Symfony `Event` classes) + `DispatcherManager::dispatch()` | `appCore/Events/Core/**`, `appLms/Events/**` | typed properties | **Never** — every `dispatch()` call site is commented out | N/A | **Do not use** unless you also un-comment/add the dispatch calls yourself — this is dead scaffolding, not a live system |

**Already-normalized reference (not itself the integration target, but informative)**: `plugins/Tiga/Event.php` listens to `core.tiga.*` — a set of Tiga-specific events fired *directly* from core files (`appLms/index.php`, `lib.authenticationmanager.php`, `track.object.php`, `do.test.php`, `lib.certificate.php`, `public_forum.php`, `CompetencesAdm.php`) that pre-normalize login/course-completion/test-completion/certificate/discussion/competence with `userIdst` present. **The new plugin will not depend on these** (Tiga could be deactivated), listening to the raw events above instead — but it's useful confirmation that these raw events are the right integration points, since Tiga independently arrived at hooking the same core files.

## 29. Proposed Event Listener Mapping

> The event names below were re-verified against the Forma code in M6; see the "Forma event mapping for Phase 4" table in §46 (M6), which supersedes this table where they differ (e.g. `core.user.logged_in` only, `lms.test.complete` pass computed from `point_required`, `certificate_user.assigned` + `tiga.certificate_issued`).

```
LMS Event (Events::trigger)
   → plugins/Gamification/Event.php  (Events::listen — thin, registration only)
      → Gamification\Listeners\<X>Listener::handle($payload)   (thin — payload shaping only)
         → Gamification\Services\RuleEngine::evaluate($normalizedEvent)
            → Gamification\Services\ConditionEvaluator (per rule)
               → Gamification\Services\RewardEngine::grant(...)   (idempotent, §30)
                  → XP ledger + user_state cache + LevelService::recomputeLevel()
                  → BadgeService / AchievementService (as applicable)
                  → NotificationService::enqueue()   (celebration, §14)
                  → AuditService::log()               (§39)
         → Gamification\Services\ChallengeEngine::onQualifyingEvent($normalizedEvent)   (parallel path, §20)
         → Gamification\Services\StreakService::recordQualifyingActivity($normalizedEvent)   (parallel path, §21)
```

| LMS event | Gamification listener | Feeds |
|---|---|---|
| `core.user.logging_in`/`logged_in` | `LoginListener` | Streak, daily-login rule |
| `lms.course_user.updated` (status = `_CUS_END`) | `CourseCompletionListener` | Rule engine, achievements (course count), challenges |
| `lms.lo_user.updated` | `LearningObjectListener` | Rule engine (LO/SCORM completion), games-score achievements |
| `lms.test.complete` | `TestCompletionListener` | Rule engine (score-based), quiz-adjacent achievements |
| `lms.certificate_user.assigned` | `CertificateListener` | Rule engine, achievements |
| `core.competence_user.assigned` | `CompetenceListener` | Rule engine |
| `lms.course_user.created` | `EnrollmentListener` | Rule engine, "Learning Explorer"-style achievements |
| (new, plugin-emitted) `gamification.poll.answered` | — | Reward engine directly (poll module calls it in-process, §29) |
| (new, plugin-emitted) `gamification.quiz.completed` | — | Reward engine directly |
| Scheduler tick (new `StreakBreakTask`) | — | `StreakService::detectBreaks()` |

Listeners stay lightweight (payload normalization only, per the brief's requirement); all business logic lives in Services.

## 30. Idempotency and Duplicate-Reward Strategy

- **Event-level dedupe**: `processed_events.dedupe_hash` = hash of `(event_name, user_id, source_type, source_id, rule_id, [date-bucket for repeatable rules])`, unique constraint. `RewardEngine::grant()` attempts an `INSERT` into `processed_events` first, inside the same DB transaction as the ledger/badge writes; a unique-constraint violation means "already processed" → skip silently (this is the idempotency boundary, not an app-level `SELECT`-then-check, which would race).
- **Repeatable vs non-repeatable**: `frequency` on the rule controls whether the dedupe key includes a date bucket (`once_per_day`), a course id (`once_per_course`), or nothing (`once`, truly single-fire) — `repeatable` rules still dedupe against the *specific* source event id, so the same LMS event can't double-fire the same rule, but distinct events can.
- **First-to-complete challenges**: unique constraint on `(challenge_id, winner_rank)` in `challenge_participants`/a dedicated winners table — two concurrent completions both attempt the `INSERT`, the DB (MySQL or MSSQL, both support unique constraints identically for this purpose) arbitrates which one succeeds; the loser's request catches the constraint violation and is told "not first" without a retry loop.
- **Replayed/duplicate HTTP requests** (e.g. a learner double-submitting a quiz, or a page refresh after a completed action): the same `processed_events` mechanism covers this as long as the source event id is stable across the replay (e.g. the underlying `id_track`/`test` completion row id, not a request-scoped id).
- **Manual admin actions**: not deduped by event hash (each is an intentional, individually-reasoned action) — instead protected by requiring a reason and being fully audited (§39), with no "undo the same click twice" risk since each award is an explicit form submission, not an automatic trigger.

## 31. Tenant-Awareness Strategy

Reuse the existing mechanism entirely — **no new tenant system**:

- Detection: `isCloudInstance()` (`APP_INSTANCE` env var ∈ `cloud/humanmanager/1gov`) and `TenantContext::isTenantInstance()` (`isCloudInstance() && !empty(tenantId)`), exactly as core code does.
- Current tenant: `TenantContext::resolve()`/`id()` (session → cookie → SSO token → subdomain precedence) — Gamification services call this the same way core services do, never re-deriving tenant id themselves.
- **Every Gamification table gets a nullable `tenant_id INT`**, filtered via the existing `getTenantQuery($table, $alias)` helper (`multitenancy/lib.tenant_utils.php`) appended to hand-built SQL — the same pattern every other tenant-scoped table in the LMS uses. `NULL` is the Enterprise/single-tenant sentinel (matching the confirmed convention — **not** `0`).
- Write-side: after inserts, call the existing `updateTenantIdAfterInsert()` counterpart, consistent with core code.
- **Ownership decision — definitions are tenant-owned, not globally shared.** Rules, levels, badges, achievements, challenges, polls, and quizzes are each configured per-tenant (an admin in one tenant never sees or edits another tenant's badge catalog), matching how `learning_course`/`learning_catalogue` etc. already behave. This is the safer default recommended by the tenancy inspection (no cross-tenant definition-sharing mechanism exists elsewhere in the LMS to model a "global with tenant override" approach on) — **confirmed in M0 (2026-09-29, §46)**: definitions are tenant-owned, Cloud rows carry the tenant id, Enterprise rows are `tenant_id IS NULL` (never 0).
- On Enterprise (non-cloud) installs, every query naturally resolves to `tenant_id IS NULL` and the plugin behaves as fully single-tenant with zero special-casing — this is inherent in `getTenantQuery()`'s existing behavior, not something the plugin needs to implement itself.

## 32. MySQL/MSSQL Compatibility Considerations

- Plugin schema ships as `plugins/Gamification/db/mysqli/*.sql` + `plugins/Gamification/db/mssql/*.sql` (install/activate/deactivate/update/uninstall), following the confirmed convention (KnowledgeAssistant, KnowledgeRepository, SupportDesk, Proctoring). **Not** Doctrine `Migrations/` — that pipeline is reserved for core schema changes only (per §2/§B1 of the inspection) and no plugin currently hooks into it.
- Identifier quoting: backticks (MySQL) vs `[...]` (MSSQL) — use the existing `sql_format_column()` helper (`db/DbHelper.php`) rather than hand-writing quoting, for any raw SQL the plugin's services build directly.
- Pagination: `sql_get_limit()` helper (`LIMIT`/`OFFSET` vs `TOP`/`OFFSET...FETCH`) — use it for leaderboard/activity-log pagination rather than hand-rolling per driver.
- Dates: `sql_get_current_date()` (`NOW()` vs `GETDATE()`), `sql_get_date_diff()` (`TIMESTAMPDIFF()` vs `DATEDIFF()`) — needed for streak day-boundary math.
- Booleans: no uniform native boolean — follow the observed pattern of `TINYINT(1)` (MySQL) vs `SMALLINT` (MSSQL), decided per column in the driver-specific SQL files, matching `Migrations/Version20250325000001.php`'s precedent.
- Text/UTF-8: `TEXT CHARACTER SET utf8mb4` (MySQL) vs `NVARCHAR(MAX) COLLATE ... UTF8` (MSSQL) — same precedent file.
- Leaderboard ranking: avoid `RANK() OVER` portability assumptions (§22) — use the `COUNT(*) WHERE xp > :x` approach, which needs no window-function support on either engine.
- Avoid MySQL-only features (`ON DUPLICATE KEY UPDATE`, etc.) in shared service SQL; where behavior must differ, branch on `getDatabaseDriver()`/`isMssql()` exactly as `Migrations/*.php` already does, keeping both branches in the same file for reviewability.

## 33. Permissions/Security Model

- **Admin permissions**: `FormaPlugin::addRole()` registers ACL paths (e.g. `/framework/admin/gamification/manage`, `/framework/admin/gamification/view`); admin controllers gate with `checkPerm('manage', true, 'gamification')`, matching the established pattern.
- **Learner permissions**: standard authenticated-session check on `Features/appLms` controllers, same as any other learner-facing plugin module.
- **Tenant isolation**: enforced at the query layer via `getTenantQuery()` on every read/write (§31) — never trust a request-supplied tenant id; always resolve server-side via `TenantContext`.
- **CSRF**: all admin POST forms (rule/badge/challenge create-edit, manual XP adjustment) and learner action endpoints (vote, quiz submit, challenge join) carry the LMS's existing CSRF token convention (to be confirmed against the specific helper core controllers use — flagged for Phase 5/6 implementation detail, not re-invented).
- **Input validation / output escaping**: server-side validation on every form (rule conditions, challenge dates, badge XP amounts); output escaped per the LMS's existing view-templating convention.
- **File/image upload validation**: badge images validated for type/size server-side before storage under `files/gamification/badges/...`, mirroring the existing Tiga badge-folder pattern but under its own path.
- **Reward manipulation / direct API/DB manipulation**: all XP/badge/level amounts are computed and validated **server-side only** inside the Reward Engine — client payloads (e.g. a quiz submission) never carry a reward amount, only answers; the server looks up the reward from the quiz/rule definition itself.
- **Replayed/concurrent events**: covered by §30.
- **Leaderboard privacy**: admin-controlled anonymize toggle (§22); a learner can never query another tenant's leaderboard (tenant isolation applies identically to leaderboard reads).
- **Audit logging**: §39.

## 34. Audit Strategy

Every state change that isn't a pure automatic reward-grant-from-rule is captured in `audit_log` (§15): manual XP award/deduction, badge/achievement award/revoke, rule create/edit/disable, challenge create/edit/end-early, settings changes. Automatic rule-driven grants are self-documenting via the `xp_ledger`/`user_badges` rows' `rule_id`/`source_event_id` — an admin can always answer "why does this user have 3,750 XP" by reading the ledger for that user, each row already carrying its rule and triggering event (§16, §39 of the brief).

## 35. Performance Strategy

- `user_state.xp_total` cache avoids full-ledger summation on every dashboard read; recomputed transactionally on each ledger write, never drifting from the ledger.
- Indexes: `(tenant_id, user_id)` on `user_state`/`xp_ledger`, `(tenant_id, xp_total DESC)` for leaderboard reads, `dedupe_hash` unique on `processed_events`, `(challenge_id, user_id)` on `challenge_participants`, `(user_id, activity_date)` unique on `streak_log`.
- Leaderboard: optional `leaderboard_cache` materialization (refreshed by a scheduled task) if live aggregation proves too slow at scale — start without it (avoid premature optimization per the brief) and add only if the Phase 8 testing shows a need.
- Pagination via `sql_get_limit()` (§32) on all list views (activity log, event log, transactions).
- Achievement/challenge progress updates are incremental (`+= delta` on the relevant row) rather than recomputed from full history on every event.
- Streak-break detection runs once daily via the scheduler, not on every page load.
- Notification polling (§14) is lightweight (`SELECT ... WHERE shown_at IS NULL LIMIT N`, indexed).

## 36. Mobile/API Readiness

No endpoints implemented now. All gamification logic lives in `Gamification\Services\*` (Rule/Reward/Challenge/Streak/Leaderboard/Poll/Quiz/Notification engines), callable independently of any HTTP controller — the existing `api/lib/api.*.php` convention (an `api.notifications.php` file already exists, per inspection) shows the LMS has a REST layer precedent to slot a future `api.gamification.php`-style endpoint into later (overview, leaderboard, achievements, badges, challenges, XP history, level progress, polls, quizzes, notifications) without touching business logic.

## 37. Proposed Plugin Directory Structure

```
plugins/Gamification/
  manifest.xml
  Plugin.php                     # FormaPlugin subclass: install/uninstall/activate/deactivate/update
  Gamification.php               # thin loader (PluginManager::initialize())
  Event.php                      # Events::listen(...) registrations only (thin, §29)
  composer.json                  # plugin-local PSR-4 autoload target (src/), own vendor/ if needed
  db/
    mysqli/{install,activate,deactivate,update,uninstall}.sql
    mssql/{install,activate,deactivate,update,uninstall}.sql
  src/
    Listeners/                   # thin, payload-shaping only
    Services/
      RuleEngine.php  ConditionEvaluator.php  RewardEngine.php
      XpService.php  LevelService.php  BadgeService.php  AchievementService.php
      ChallengeEngine.php  StreakService.php  LeaderboardService.php
      PollService.php  QuizService.php  NotificationService.php  AuditService.php
      TerminologyService.php  TenantScope.php (thin wrapper over getTenantQuery)
    Repositories/                # query classes per table group
  Features/
    appCore/{controllers,models,views}/gamification/      # admin area (§9)
    appLms/{controllers,models,views}/gamification/        # learner area (§10)
    appLms/admin/{controllers,models,views}/gamification/  # if any admin-in-lms-context screens needed
  assets/
    css/gamification.css (+ components/*.css)
    js/gamification-*.js  (rule-builder.js, challenge-wizard.js, toast.js, leaderboard.js, quiz-runner.js, poll.js)
    img/
  translations/
    lang_en.xml (+ others matching xml_language/ conventions, keys prefixed _LMS_GAMIFICATION_*)
  scheduler-tasks/                # StreakBreakTask.php, wired into scheduler/Tasks/ per existing registration mechanism
```

**Actual structure today (Phase 2):** `src/Support/` only:
- `GamificationMockData.php`: all page data.
- `gamification-view-helpers.php`: `gmf_*` helpers.
- `GamificationReports.php`: report definitions and query engine.
- `GamificationReportExporter.php`: CSV/XLSX/PDF.

Each is `require_once`d from `Plugin.php`, and there is no autoloader. The following don't exist yet:
- `src/Services`, `src/Repositories` and `src/Listeners`
- `composer.json`
- `scheduler-tasks/`

Assets are single files per area rather than the per-widget JS files sketched above:
- `gamification-core.js`
- `gamification-admin.js` (about 4,800 lines)
- `gamification-learner.js`
- `gamification-charts.js`
- `gamification-icon-picker.js` and its registry

Phase 3 introduces the autoloader and the Services/Repositories folders (§46).

## 38. Proposed Components/Services

Backend services — listed in §37. Frontend component mapping (prototype name → LMS realization, per §5):

| Prototype component | LMS realization |
|---|---|
| `MetricCard` / `Stat` | PHP partial `partials/_metric-card.php` + `.gmf-metric-card` |
| `XPBadge` | `partials/_xp-pill.php` + `.gmf-xp-pill`, rendered via `TerminologyService` |
| `LevelBadge` | `partials/_level-badge.php` |
| `UserRank` | `partials/_user-rank.php` |
| `AchievementCard` / `BadgeCard` / `ChallengeCard` | `partials/_achievement-card.php` etc. |
| `ChallengeProgress` / `Progress` | `partials/_progress-bar.php` + `.gmf-progress` |
| `RuleBuilder` | `views/gamification/rules/_builder.php` + `js/rule-builder.js` |
| `RewardSelector` / `ConditionBuilder` | sub-partials within the rule/challenge builders |
| `LeaderboardTable` | `views/gamification/leaderboard/_table.php` |
| `ActivityTimeline` | `views/gamification/activity/_timeline.php` |
| `StreakIndicator` | `partials/_streak.php` |
| `PollCard` / `QuizCard` | `partials/_poll-card.php`, `_quiz-card.php` |
| `Shell.tsx` nav (TopBar / LearnerShell / AdminShell) | `gmf_section_nav($items, $active, $route, $label, $variant)` in `gamification-view-helpers.php` plus `initSectionNav` in `gamification-core.js` and `.gmf-section-nav` CSS. `'tabs'` = **learner underline navigation**; `'pills'` = **admin pill navigation**. Horizontal scroll with chevrons and fades on overflow; a section selector at ≤ 767px (§0.3). Built, approved. |
| `RewardToast` / `ToastStack` | `js/toast.js` (AJAX-polled, §14) + `partials/_toast.php` (server-rendered fallback for no-JS) |
| *(new)* Icon picker | One shared "Choose an icon" modal (`partials/_icon-picker.php`, included once per page by `_page-close.php`) + `gmf_icon_field()` field helper + `js/gamification-icon-picker.js` (`window.Gamification.iconPicker.open({value, title, subtitle, onSelect})`). Used by Levels today; Badges/Achievements/Challenges reuse it rather than typing Lucide names. Stores the Lucide identifier only (e.g. `crown`). The icon list `js/gamification-icon-registry.js` is generated by `tools/build-icon-registry.js` from `lucide-static` at the **same version as the LMS's own `templates/standard/script/lucide.min.js`**, so it only offers icons the LMS can render; re-run it when the LMS upgrades Lucide. Server-side validation (Phase 3+) should check submitted icon names against the same list. |

## 39. Proposed Settings

General: enable gamification (master switch, `Enable_Gamification`), XP terminology (singular/plural/symbol), number formatting, show gamification on learner dashboard, show achievement popups.
Module toggles: leaderboards, challenges, achievements, streaks, polls, gamification quizzes, notifications.
Leaderboard behavior: default period/scope, anonymize, show department.
Streak behavior: qualifying-activity definition, timezone source.
Notifications: position (Top Right/Bottom Right), celebration level (None/Subtle/Standard), per-kind toggles (XP/badge/level/achievement).
Poll/Quiz defaults: default XP reward, default attempts.
Privacy: leaderboard visibility scope.
All settings tenant-aware via the same `tenant_id` convention (§31).

## 40. Recommended Implementation Phases

### 40.1 Revised roadmap and status (re-verified 2026-09-29 at `3f1fc870`)

Phase 2 was widened in practice. Besides the shell, it produced the complete approved UI for all 22 screens, including Reports and the server-side export engine. Some work planned for later phases (Admin analytics UI, Learner admin UI, UX polish) is therefore already done at UI level. The remaining phases are regrouped by **backend dependency** rather than by screen:
- Nothing can persist until schema and a tenant-scoped data layer exist.
- Nothing can be awarded until the Reward Engine exists.
- Rules, challenges, polls and quizzes all award through the Reward Engine.

| Phase | Name | Status | Depends on | Scope summary |
|---|---|---|---|---|
| 1 | Discovery & Architecture | **COMPLETE** | — | This document |
| 2 | Plugin Shell & Approved UI | **COMPLETE** (UI) | 1 | Shell, menus, ACL, settings registration, all 14 admin and 8 learner screens over `GamificationMockData`, Reports engine and exports. Dashboard widget exists as a Hub preview only (§13). |
| **3** | **Backend Foundation — Schema, Tenant-Aware Data Layer, Reward Engine & Rule Engine Core** *(current, §46)* | **IN PROGRESS**: M0 and M1 COMPLETE (`ce840eea6`), M2 COMPLETE (`19cd43a92`), M3 COMPLETE (`fcf5af426`), M4 COMPLETE (`ec19aa114`), M5 COMPLETE (`123d5110e`), M6 COMPLETE (`b38ebfba5`), installer fix COMPLETE (`84f422442`), Phase 4A COMPLETE, Phase 4B (event coverage & reliability hardening) IN PROGRESS, M7–M10 NOT STARTED | 2 | Full schema (both drivers). Autoloader. Tenant-scoped data layer. `manage` + CSRF write guards. Settings/terminology persistence. Reward Engine (immutable ledger, balances, levels, badges, achievements, idempotency, reversals, audit, notification enqueue). Rule repository, `ConditionEvaluator`, `RuleEngine`, frequency/cooldown/max-per-learner. Persisted Levels/Badges/Achievements/Rules admin. Learners manual adjustments. XP/level/badge/achievement read paths and matching Reports on real data. PHPUnit from the first milestone. |
| 4 | LMS Event Integration | NOT STARTED | 3 | Thin `Event.php` listeners → payload normalisation → `RuleEngine` → `RewardEngine`. Event Log capture. Achievement progress from events. Listener failure isolation. Replay/duplicate tests against real LMS actions. |
| 5 | Challenges & Streaks | Challenges **COMPLETE (Phase 5A)**; streak service NOT STARTED, streak job **BLOCKED** (§41 #8) | 3, 4 | Challenge persistence and lifecycle, join/progress, race-safe winners, streak log, streak-break job |
| 6 | Polls & Gamification Quizzes | Polls **COMPLETE (Phase 5B)**; Quizzes **COMPLETE (Phase 5C)** | 3 (4 optional) | Poll and quiz persistence, server-side vote and attempt integrity, server-side scoring (answers never sent to client), participation XP and perfect bonus through the Reward Engine |
| 7 | Leaderboards at scale | **COMPLETE (M7)**: ledger ranking, periods, "always show me", privacy. Department scope unsupported by product decision; course scope not offered; export still a demo | 3 | Period/scope ranking from ledger, "always show me", privacy/anonymise, department and course scope, optional `leaderboard_cache`, load testing, server-side standings export |
| 8 | Notifications delivery & Dashboard Widget | NOT STARTED, widget **BLOCKED** (§13) | 3–6 | Rows are already enqueued by the Phase 3 Reward Engine. This phase adds the polling endpoint, race-safe mark-shown, celebration toasts and the real LMS-homepage widget. |
| 9 | Tenant Verification, Security & Performance Hardening | NOT STARTED | all | Cross-tenant tests, CSRF/permission audit, index review, large-dataset tests, MySQL + MSSQL regression, mock-data retirement, translation strings |
| 10 | Release Readiness | NOT STARTED | 9 | Upgrade path (`update.sql`), uninstall data policy, docs, admin guide, final UX pass |

Mapping from the original numbering (§40.2): old 3+4 (+ parts of 5, 6 and 12) → new 3; old 5 (event wiring) → 4; old 7 → 5; old 9 → 6; old 8 → 7; old 10+11 → 8; old 13+14 → 9; old 15 → 10 (mostly done at UI level).

### 40.2 Original phase plan (Phase 1, kept for reference)

| Phase | Objective | Dependencies | Major files/components | Expected result | Testing | Completion criteria |
|---|---|---|---|---|---|---|
| 1. Discovery & Architecture | This document, approved | — | `Docs/gamification-plan.md` | Shared understanding, no code | Review only | User approval |
| 2. Plugin Shell & Navigation | Scaffolding, no domain logic | Phase 1 | `manifest.xml`, `Plugin.php`, `Gamification.php`, empty `Event.php`, admin+learner shell views/menus; **resolve dashboard-widget mechanism** (§13 open item) | Plugin installs/activates, empty nav visible, no functional screens | Manual install/activate/deactivate/uninstall cycle | Plugin appears in Plugin Manager as "LMS Gamification", menus render under `_LMS_GAMIFICATION`, no errors |
| 3. Core Domain + Database | Schema for XP/levels/settings/tenant scaffolding | Phase 2 | `db/{mysqli,mssql}/install.sql` (subset), `TerminologyService`, `TenantScope` | Tables exist (dev-only), settings page functional | Install on fresh MySQL + MSSQL dev DBs | Schema created cleanly both drivers, terminology change reflects everywhere |
| 4. XP / Levels / Transactions | Ledger + cache + level recompute | Phase 3 | `XpService`, `LevelService`, `RewardEngine` (base) | Manual XP award via admin works end-to-end | Unit tests on ledger math, level thresholds | Admin can award/deduct XP; level auto-updates; ledger is source of truth |
| 5. Rules + LMS Event Listeners | Event-driven core | Phase 4 | `Event.php`, `Listeners/*`, `RuleEngine`, `ConditionEvaluator`, idempotency (`processed_events`) | Real LMS events (course completion, login, test pass) award XP automatically | Trigger real LMS actions in a dev instance, verify single award on refresh/replay | No duplicate awards under refresh/replay; rule builder UI functional |
| 6. Badges + Achievements | Reward types beyond XP | Phase 5 | `BadgeService`, `AchievementService`, badge upload | Badges/achievements awardable via rules and manually | Award/revoke cycles, progress tracking accuracy | Badge gallery + achievement progress correct on learner side |
| 7. Challenges + Streaks | Time-boxed competitive/consistency mechanics | Phase 5 | `ChallengeEngine`, `StreakService`, `StreakBreakTask` (scheduler) | Challenges track progress/winners; streaks track/reset correctly | Concurrency test for first-to-complete (parallel requests); streak break after missed day | Winner assignment race-safe; streak break detected by scheduled task |
| 8. Leaderboards | Ranking views | Phase 4 (XP) | `LeaderboardService`, leaderboard views | Accurate, performant standings incl. "always show me" | Load-test with synthetic large user set | Leaderboard correct across periods/scopes, acceptable query time |
| 9. Polls + Gamification Quizzes | Lightweight engagement content | Phase 4 | `PollService`, `QuizService`, plugin-emitted `gamification.poll.answered`/`gamification.quiz.completed` | Learners can vote/take quizzes, earn XP | Server-side answer validation test (client can't submit a reward amount) | Poll/quiz results correct; no client-trusted scoring |
| 10. Learner Dashboard Integration | Compact widget on main dashboard | Phase 2 decision + Phase 4 | Dashboard block/widget registration | Widget visible, links into full area | Visual check across themes/templates (`standard`/`modern`) | Widget renders correctly, doesn't overload main dashboard |
| 11. Celebration Notifications | Toast delivery | Phase 5+ | `notifications` table, `NotificationService`, `js/toast.js` | Real-time-feeling reward popups | Multi-tab race test (§14), accessibility check | No duplicate/missed toasts, dismiss works, queued when multiple |
| 12. Admin Analytics + Learner Admin | Overview dashboard, per-user profile (the prototype's one gap) | Phases 4–9 | `admin.index`, new Learners screens (§27) | Full admin visibility | Manual QA against real seeded data | Metrics accurate, "why does this user have X XP" answerable from UI |
| 13. Tenant Isolation Verification | Prove no cross-tenant leakage | All prior | — (verification pass, not new code) | Confirmed isolation | Multi-tenant dev setup, attempt cross-tenant reads | Zero cross-tenant data visible in any screen/query |
| 14. Security / Performance / Automated Testing | Hardening | All prior | CSRF audit, upload validation audit, index review | Hardened plugin | Security review pass (`/security-review`), load test | No high/critical findings; leaderboard/dashboard within performance budget |
| 15. Final UX Polish | Visual parity with approved prototype design | All prior | CSS/animation polish | Production-ready UI | Cross-browser/responsive check | Matches approved design intent; "LMS Gamification" displayed consistently, no "Elevate" branding anywhere |

## 41. Risks / Open Questions

1. **Tenant ownership of definitions** — recommended tenant-owned (§31); confirm before Phase 3, since it's a one-line decision baked into every table.
2. **Dashboard widget mechanism** — existing "dashboard block" system (`dashboard_layouts`, `widget/lms_block/`) vs. event-injected widget (§13) — needs code-level confirmation in Phase 2.
3. **Poll-answered and forum-activity events don't exist yet** — the plugin will emit its own `gamification.poll.answered` in-process (no core file change needed, since the poll module can be called by the plugin's own controller action) but a generic forum-activity trigger, if wanted later, would require adding a new `Events::trigger()` call to `appLms/modules/public_forum/public_forum.php` — **this touches a shared core file outside the plugin folder and needs explicit approval** before Phase 5/9 if forum-based rewards are in scope.
4. **CSRF token mechanism specifics** — needs confirmation of the exact helper/pattern core controllers use (not deeply inspected in this pass).
5. **Tenant timezone source for streak day-boundaries** — likely `appCore/modules/regional_settings`, needs confirmation in Phase 7.
6. **Polls vs Quizzes learner nav** — keep separate (recommended, matches prototype) or merge into one tab, per the brief's original suggestion — low-cost either way, confirm preference.
7. **Menu placement** — identifier is now settled as `_LMS_GAMIFICATION` (§6, resolved to avoid the `_GAMIFICATION` collision with Tiga); still open: new top-level menu vs. nesting under an existing parent — cosmetic, confirm during Phase 2.
8. **Scheduler task registration** — exact file (`appCore/tasks.php`/`scheduler/scheduler.php`, not fully traced) needs inspection before Phase 7 wires `StreakBreakTask`.
9. **`core.user.registered` is marked deprecated upstream** — verify it still fires reliably before relying on it for a "welcome" reward, or use `lms.course_user.created`/first-login detection instead.

**Status update (2026-09-28, re-verified 2026-09-29):**
- #2 dashboard widget: **BLOCKED / deferred** to Phase 8 (§13).
- #4 CSRF: core pattern found, `Util::getSignature()` (for example `appCore/controllers/MediagalleryAdmController.php`). Adopt it in Phase 3 for every POST.
- #6 Polls vs Quizzes: **RESOLVED**, separate tabs (built).
- #7 Menu placement: **RESOLVED**, framework top-level under parent 3 and an lms top-level entry (built).
- #8 Scheduler: **CONFIRMED BLOCKER** for the streak-break job. `scheduler/Kernel.php` `require_once`s a fixed list of `scheduler/Tasks/*` with no plugin hook. Options:
  - (a) an approved one-line core registration;
  - (b) lazy break detection on the learner's next qualifying event or page load (no scheduler, but streaks only update when the learner returns);
  - (c) an approved plugin-task hook in `Kernel.php`.
  Decide before Phase 5.
- #1 Tenant ownership: **RESOLVED (M0, 2026-09-29)**. Definitions are tenant-owned. Cloud `tenant_id = current tenant`; Enterprise `tenant_id IS NULL`, never 0 (§46 M0).

New items:

10. **Settings storage — RESOLVED (M0):** dedicated tenant-aware `learning_gamification_settings` table, seeded from the six existing settings (§46 M0). Original note: six settings are already registered as core `%adm_setting` rows via `addSetting()`, which are **not tenant-scoped**. The plan (§15, §39) wants a tenant-scoped `learning_gamification_settings` table. Decide in Phase 3: keep global core settings for install-level switches (`Enable_Gamification`) and move per-tenant configuration to the plugin table. Recommended.
11. **Mock-data retirement strategy.** Screens should switch to repositories feature by feature, with no mixed mock/real data on one screen. A screen that is still mock-backed must keep a visible "Preview data" marker so admins never mistake it for live data.
12. **Quiz answer exposure — RESOLVED in Phase 5C.** The learner Quizzes page no longer ships questions or answers; the runner receives questions without the key and the server scores every attempt (§24, Phase 5C section).
13. **Permission split.** `manage` is registered but never checked. Every Phase 3+ write action must require `manage`; `view` stays read-only.
14. **Rule vocabulary before event wiring.** Phase 3 builds `RuleEngine`/`ConditionEvaluator` against a *normalised* event shape (`name`, `user_id`, `tenant_id`, `source_type`, `source_id`, `occurred_at`, `attributes`). The trigger list and condition fields the Rules builder offers (currently mock `ruleBuilderDefinition()`) must be pinned to that vocabulary in Phase 3, so Phase 4 listeners only have to map raw LMS payloads onto it.
15. **Poll schema covers all three types.** Single choice, Multiple answers and Rating scale (§23) need `type`, `max_selections`, `scale_min`/`scale_max` and a response/choice split. They are created in the Phase 3 schema, even though poll processing is Phase 6.

## 42. Files Likely to Be Created

All under `plugins/Gamification/` per §37 (manifest, Plugin/Event/loader classes, `db/{mysqli,mssql}/*.sql`, `src/{Listeners,Services,Repositories}/*.php`, `Features/appCore/**`, `Features/appLms/**`, `assets/**`, `translations/**`), plus one new scheduler task file (location TBD per §41 item 8).

## 43. Existing LMS Files That May Eventually Require Integration Changes

- None are **required** to be modified for the MVP — the Gamification plugin can listen to already-firing events (§28) without touching core files.
- **Only if** forum-activity rewards are wanted (§41 item 3): `appLms/modules/public_forum/public_forum.php` (add a new `Events::trigger()` call) — explicit approval needed, since this is a shared core file.
- **Only if** the dashboard-block system (§13) is confirmed as the integration point: whatever core dashboard-registration file that system uses (to be identified in Phase 2) — registering a new block is expected to be additive/config-driven, not a core code edit, but needs confirming.
- Scheduler task registration file (§41 item 8) — adding an entry for `StreakBreakTask`, additive. **Confirmed (2026-09-28):** this is `scheduler/Kernel.php`, which hardcodes its task list. Adding a plugin task is a core edit and needs approval.

No deletions, refactors, or behavioral changes to Tiga or any other existing plugin/feature are planned or needed.

## 44. Items Requiring Approval Before Implementation

1. ~~Plugin name/identity~~ — **RESOLVED this revision**: display name **"LMS Gamification"**, technical name **"Gamification"**, and all identifiers in §6, including the `_LMS_GAMIFICATION` menu key chosen specifically to avoid Tiga's existing `_GAMIFICATION` collision. Supersedes the earlier "Elevate" proposal; "Elevate" is not exposed anywhere in the plan or the intended plugin.
2. Frontend approach: server-rendered PHP + vanilla/progressive JS (no SPA framework, no React) recreating the prototype's visuals — confirm this reading of "native to the existing LMS stack."
3. Tenant ownership model: tenant-owned definitions (§31), not globally shared.
4. Dashboard widget integration mechanism once Phase 2 confirms which system exists (§13, §41 item 2).
5. Whether forum-activity is in scope for v1 (determines whether a core file edit is needed, §41 item 3).
6. Notification delivery mechanism: new durable `notifications` table + AJAX polling (§14), vs. reusing the existing session-only `Notification`/`badge_notify` pattern.
7. Learner nav: Polls and Quizzes as separate tabs (recommended) vs. merged.
8. Approval to begin Phase 2 (plugin shell) implementation.

**Status (2026-09-28):**
- #1, #2, #7 and #8 are **resolved**: Phase 2 was built as server-rendered PHP with progressive JS, and Polls and Quizzes are separate tabs.
- #4 is **deferred** (§13).
- #3 tenant ownership: **RESOLVED (M0)**. Still open: #5 forum scope (before Phase 4), #6 notification mechanism (before Phase 8).
- New, required before Phase 3: settings storage (§41 #10).
- New, required before Phase 5: streak scheduler option (§41 #8).
- Re-verified 2026-09-29: unchanged. **Phase 3 is gated only on the M0 decisions (§46)**, chiefly #3 tenant ownership and settings storage.

---

## 45. Production-Readiness Gaps (architectural check)

Nothing in this list is a defect in the current Phase 2 code. The code writes nothing, so it cannot yet corrupt data. Each item is a requirement the backend phases must meet **before any real data is written or before release**. The "When" column is the latest phase in which it must be done.

| Concern | Current state | Requirement | When |
|---|---|---|---|
| Duplicate XP/reward prevention | None | `processed_events` unique `dedupe_hash`, inserted in the same transaction as the ledger row (§30). Never select-then-insert. | Phase 3 (engine), Phase 4 (events) |
| Idempotent event processing | No listeners | Stable source ids (`id_track`, course-user row, test row) in the dedupe key. Replaying an event is a no-op. | Phase 4 |
| Race conditions | n/a | Balance update via `UPDATE … SET xp_total = xp_total + ?` in the ledger transaction, never read-modify-write in PHP. Unique `(challenge_id, winner_rank)`. Unique `(user_id, activity_date)` for streaks. | Phases 3, 5 |
| Challenge progress consistency | Mock | Incremental progress per qualifying event under the dedupe key. Completion and winner in one transaction. | Phase 5 |
| Leaderboard calculation / performance | Sorted mock arrays | Ledger `SUM` by period with `(tenant_id, created_at, user_id)` index. Rank by `COUNT(*) WHERE xp > ?` + 1 (portable). `leaderboard_cache` only if load tests demand it. | Phase 3 (basic), 7 |
| Tenant isolation | None | Every query through one `TenantScope` wrapper over `getTenantQuery()`. Tenant from `TenantContext` only, never from the request. | Phase 3 onward, verified Phase 9 |
| Enterprise `tenant_id = NULL` | n/a | `NULL` = Enterprise sentinel. Unique constraints that include `tenant_id` must not rely on NULL equality: MySQL allows duplicate NULLs, while MSSQL allows only one NULL per unique index unless filtered. Use filtered unique indexes on MSSQL, or exclude `tenant_id` from uniqueness where `user_id` already implies it. | Phase 3 (schema) |
| Authorization | `view` only | Writes require `manage`. Learners can only act on themselves. No admin-only data on learner routes. | Phase 3 |
| CSRF | No POSTs | `Util::getSignature()` on every POST. No GET side effects. | Phase 3 |
| Poll vote integrity | Client-side only (all 3 types) | Unique `(poll_id, user_id)` response, plus unique `(response_id, option_id)` choices. Multiple answers: 1 ≤ n ≤ `max_selections`. Rating within scale. Date and status checked server-side. Participation XP deduped. | Schema: Phase 3. Processing: Phase 6. |
| Quiz attempt integrity | **Done (Phase 5C):** server-side scoring, no answer key in the browser | Server-side scoring. Correct answers never rendered. Attempt count enforced in a transaction. Perfect bonus computed server-side. | Schema: Phase 3. Processing: **Phase 6, before any quiz XP**. |
| Parameterized SQL | **DONE (M2)** | Core `DbConn` has no bound parameters, and its drivers rewrite the whole SQL text, **including string literals**, so escaping is not enough (§46 M2). The plugin `Db` uses typed placeholders rendered as hex / numeric / constructor literals that no rewrite can match. Templates may contain no literals, quotes, comments or rewritten constructs. Identifiers are allow-listed or validated. Transactions go through the driver's `start_transaction` / `commit` / `rollback`, with depth tracking. | Phase 3 (M2) |
| Manual reward auditing | Demo toast | Mandatory reason, `created_by`, `audit_log` row with before/after, visible in Activity. | Phase 3 |
| Transaction reversals | Not wired | Reversal = new ledger row with `reversal_of_id`. Unique on `reversal_of_id` so a row can't be reversed twice. Level recomputed. | Phase 3 |
| Event logging | Mock | Capture normalised events with outcome (matched rules, skipped reason). Retention/purge policy. | Phase 4 |
| Report accuracy | Engine real, data mock | Datasets from repositories. Totals reconcile with the ledger. Date filters in tenant timezone. Tests compare report totals to ledger sums. | Phase 3 (XP/levels/badges/achievements), later phases for the rest |
| Pagination / large datasets | Server-side over arrays | Push filter, sort and paging into SQL (`sql_get_limit()`). Exports stream in chunks rather than loading everything. PDF 1,000-row cap stays. | Phase 3 (ledger/activity), 7, 9 |
| Indexes | n/a | Per §35, plus `(tenant_id, user_id, created_at)` on the ledger and `reversal_of_id` unique. | Phase 3 |
| MySQL/MSSQL compatibility | n/a | Parallel `db/mysqli` and `db/mssql` scripts. `DbHelper` helpers. Tested on both drivers. | Every backend phase |
| Migration safety | Placeholders | Idempotent install (`IF NOT EXISTS`). `update.sql` path for future versions. Uninstall data policy decided (drop vs keep). Bump `manifest.xml` version. | Phase 3, finalised Phase 10 |
| Error handling | Reports only (logged, friendly message) | Same pattern for all writes. Transactions rolled back. Listener failures must never break the LMS action that fired the event (catch and log inside listeners). | Phases 3–4 |
| Empty states | Built in UI | Verify against a genuinely empty database (the mock always has data). | Phase 3 |
| Historical data | n/a | No backfill in v1: gamification starts counting from activation. Any backfill needs a separate, explicit, idempotent import task. | Decision, Phase 4 |
| Automated tests | None | PHPUnit for services (ledger math, levels, idempotency, reversal, tenant scope, permission). Integration tests per driver. Keep manual UI checks. | Phase 3 onward |

**Conclusion (re-verified 2026-09-29):** none of these blocks starting Phase 3. Several (idempotency schema, tenant NULL uniqueness, `manage` permission, CSRF, audit) must be **designed into Phase 3** rather than retrofitted, because they shape the schema and the Reward Engine API. They are listed as explicit Phase 3 acceptance criteria below.

## 46. Next Phase — Phase 3: Backend Foundation — Schema, Tenant-Aware Data Layer, Reward Engine & Rule Engine Core

*Re-derived from the 2026-09-29 audit at `3f1fc870`: the UI is complete and nothing below it exists. This phase contains no UI redesign work.*

### Objective

Replace the mock layer under the XP economy with a real, tenant-aware, database-backed foundation.
- **Admin:** can configure Levels, Badges, Achievements, Rules and Settings, and can award, deduct and reverse rewards manually.
- **Learners and admins:** see correct, persisted, auditable results everywhere XP, levels, badges and achievements appear.
- **Rule engine:** can evaluate normalised events idempotently. Phase 4 then only has to connect real LMS events.

### Why this phase comes next

- Every remaining feature awards through the Reward Engine and reads the ledger: events, challenges, streaks, polls, quizzes, notifications and the dashboard widget. Building any of them first means more mock data or duplicated reward logic.
- The UI is approved. More UI would only widen the mock surface.
- Security and integrity requirements (§45) shape the schema and the engine API: tenant NULL uniqueness, idempotency keys, immutable ledger, `manage` permission, CSRF, typed SQL. They are cheapest to build now, before any production data exists.
- **Real LMS events stay out of this phase** (Phase 4). Listeners must call a finished, tested `RuleEngine` → `RewardEngine` chain. They must never contain reward logic.

### Existing foundation to reuse

- **Plugin plumbing:** `Plugin.php` lifecycle, routes, menus and ACL roles. No new routes are needed except POST/JSON actions on the existing controllers.
- **Approved views, unchanged:** repositories return **the same array shapes** the `GamificationMockData` methods return today.
- **Reports:** `GamificationReports` engine and `GamificationReportExporter`. Only `dataset()`/`filterOptions()` change.
- **Admin JS:** validation, modals and toasts in `gamification-admin.js`. `demoSave()` is replaced by real submissions.
- **Core helpers:**
  - `multitenancy/lib.tenant_utils.php` (`getTenantQuery()`, `updateTenantIdAfterInsert()`) and `TenantContext`;
  - `db/DbHelper.php` (`sql_query`, `sql_limit_query`, `sql_insert_id`, `sql_escape_string`, `sql_start_transaction`/`sql_commit`/`sql_rollback`);
  - `Util::getSignature()` (CSRF);
  - `checkPerm()`.
- **Precedent:** `plugins/KnowledgeAssistant/db/{mysqli,mssql}/*.sql` for plugin schema conventions.

### Major components (files expected)

| Area | Files (under `plugins/Gamification/`) | New / modified |
|---|---|---|
| Schema | `db/mysqli/{install,uninstall,update}.sql`, `db/mssql/{install,uninstall,update}.sql` (activate/deactivate stay no-ops) | Modified |
| Lifecycle | `Plugin.php` (autoloader, seed defaults, `update()`), `manifest.xml` (0.2.0) | Modified |
| Infrastructure | `src/bootstrap.php` (autoloader); `src/Infrastructure/Db.php` (typed placeholders, transactions, unique-violation detection per driver); `src/Infrastructure/TenantScope.php`; `src/Infrastructure/RequestGuard.php` (`manage` + CSRF + JSON errors) | New |
| Repositories | `src/Repositories/{Settings,Level,Badge,Achievement,Rule,Ledger,UserState,UserBadge,UserAchievement,ProcessedEvent,Audit,Notification,LearnerDirectory}Repository.php` | New |
| Services | `src/Services/{TerminologyService,SettingsService,LevelService,BadgeService,AchievementService,AuditService,NotificationService,RewardEngine,ConditionEvaluator,RuleEngine}.php`, `src/Domain/NormalizedEvent.php`, `src/Domain/RewardSpec.php` | New |
| Controllers | `GamificationAdmController.php`: POST/JSON write actions (settings, levels, badges, achievements, rules, learner adjustments, reversal, profile fetch, transactions CSV); read actions switch to services. `GamificationLmsController.php`: read actions switch to services. | Modified |
| Reports | `src/Support/GamificationReports.php`: `dataset()`/`filterOptions()` via repositories for the migrated reports; others marked preview | Modified |
| Views / JS | Only data wiring: `gamification-admin.js` (`demoSave` → fetch with CSRF, server-error display), "Preview data" marker partial, Learners per-profile fetch | Modified |
| Mock data | `GamificationMockData.php`: methods removed as each screen migrates; kept only for Challenges, Polls, Quizzes, Event Log, Leaderboards config until their phases | Modified |
| Tests | `tests/bootstrap.php`, `tests/Unit/*`, `tests/Integration/*` (MySQL + MSSQL), `phpunit.xml.dist` | New |
| Event.php | **Unchanged** (no listeners until Phase 4) | — |

### Backend work

1. **Schema:** the full §15 model, both drivers, created once so later phases need no `ALTER` on live data. That includes the poll/quiz/challenge/streak/notification/event-log tables that are wired later.
2. **Tenant-aware data layer:**
   - Every table has a nullable `tenant_id`.
   - **Cloud → `tenant_id = <current tenant>`, Enterprise → `tenant_id IS NULL`. Never `0`.**
   - The tenant comes only from `TenantContext`, never from the request.
   - Every repository query goes through `TenantScope`.
3. **`Db` wrapper:** typed placeholders only (§45 "Parameterized SQL"), implemented in M2. **Revised in M2:** Forma's `Mssql::query()` swallows the PDO exception, so SQL Server error codes are not available to the plugin. M4 idempotency must not depend on error codes. Instead, a failed insert on a unique key is confirmed by re-reading the key inside the same transaction.
4. **RewardEngine** is the only writer of `xp_ledger`, `user_state`, `user_badges`, `user_achievements` and `notifications`. `grant(userId, RewardSpec, source, dedupeKey)` runs in one transaction:
   1. insert `processed_events`;
   2. insert the ledger row(s);
   3. `UPDATE user_state SET xp_total = xp_total + ?`;
   4. `LevelService::recompute`;
   5. badge/achievement grant;
   6. `NotificationService::enqueue`;
   7. `AuditService` entry for manual actions.

   `reverse(ledgerId, actor, reason)` adds a linked negative row. A unique `reversal_of_id` stops a row being reversed twice. The ledger is **immutable**: no UPDATE or DELETE paths.
5. **Rule Engine core:**
   - `RuleRepository` (CRUD, status).
   - `ConditionEvaluator`: `{field, operator, value}` against `NormalizedEvent->attributes`, whitelisted operators, no `eval`.
   - `RuleEngine::evaluate(NormalizedEvent)`: matching active rules, frequency (`once`/`once_per_course`/`once_per_day`/`once_per_achievement`/`repeatable`), `cooldown_hours`, `max_per_learner`. It builds the dedupe key, calls `RewardEngine::grant`, and updates `times_triggered`/`last_triggered_at`.
   - Tested with synthetic events.
6. **Write endpoints:** each one requires `manage`, a valid CSRF signature, POST, server-side validation (lengths, ranges, icon names against the registry, enums) and a transaction. The response is JSON.
7. **Settings:** `Enable_Gamification` stays a global core setting. Per-tenant configuration goes in `learning_gamification_settings` (pending M0). `TerminologyService` replaces `GamificationMockData::terminology()` everywhere, including `gmf_toast_container()`.

### Frontend work

- Replace `demoSave()` with real POSTs (with CSRF token) for:
  - Settings;
  - Levels, Badges, Achievements, Rules;
  - Learners award/deduct/award/revoke;
  - transaction reversal.

  Server validation errors are shown inline, with real success/error toasts.
- Learners loads one profile per request instead of embedding all of them.
- Activity / Transactions CSV moves to a server export that reuses `GamificationReportExporter`. The contextual export stays in place.
- Screens and report types that are still mock show a visible **"Preview data"** marker.
- **No layout or navigation changes.** Learner underline tabs and admin pills stay exactly as approved (§0.3).

### Database / migration work

- **Tables:**
  - Wired now: `settings`, `levels`, `user_state`, `xp_ledger`, `badges`, `user_badges`, `achievements`, `user_achievements`, `rules`, `processed_events`, `audit_log`, `notifications` (enqueue only).
  - Created now, wired later: `challenges`, `challenge_participants`, `streak_log`, `polls`/`poll_options`/`poll_responses`/`poll_response_options` (all three poll types, §23), `quizzes`/`quiz_questions`/`quiz_options`/`quiz_attempts`/`quiz_answers`, `event_log`, `leaderboard_cache`.
- **Indexes and constraints:** per §35 and §45, including:
  - unique `processed_events.dedupe_hash`;
  - unique `xp_ledger.reversal_of_id`;
  - `(tenant_id, user_id, created_at)` on the ledger;
  - unique `(tenant_id, user_id)` on `user_state` (filtered on MSSQL for NULL tenant);
  - unique `(poll_id, user_id)` on responses.
- **Idempotent DDL:** MySQL `CREATE TABLE IF NOT EXISTS`; MSSQL `IF OBJECT_ID(N'...') IS NULL`.
- **Seeds:** default levels and settings for the Enterprise (NULL) tenant on install. Cloud tenants are seeded lazily on first access.
- **Uninstall:** follows the M0 data-retention decision. `update.sql` is started for future versions, and the manifest is bumped to 0.2.0.

### Event integration work

**None in this phase, by design.** `NormalizedEvent` and `RuleEngine::evaluate()` are the contract that Phase 4 listeners will call:

LMS event → `Event.php` → Listener (normalise only) → `RuleEngine` / `ChallengeEngine` / `StreakService` → `RewardEngine`

`Event.php` stays empty until then.

### API requirements

No public REST API (§36). All logic lives in services callable without HTTP. The JSON actions are internal to the admin UI and protected like every admin action.

### Tenant-awareness requirements

- **Resolving the tenant:** use `TenantContext` only. Cloud writes `tenant_id = TenantContext::id()`. Enterprise writes `NULL` and filters `IS NULL`.
- **Uniqueness:**
  - On MSSQL, unique constraints that involve `tenant_id` use filtered indexes, or leave `tenant_id` out where `user_id` already implies it.
  - `dedupe_hash` includes the tenant.
- **Ownership:** definitions are tenant-owned (**pending §41 #1 confirmation**).
- **Learners:** the directory lists current-tenant users only. An admin in tenant A gets 404/403 for a tenant-B learner, badge or ledger row.

### MySQL / MSSQL considerations

- **Scripts:** separate per driver.
- **Types:** `INT AUTO_INCREMENT` vs `INT IDENTITY`; `utf8mb4` vs `NVARCHAR`; `DATETIME` vs `DATETIME2`; `TINYINT(1)` vs `SMALLINT`.
- **Statements:** no `ON DUPLICATE KEY`, `MERGE` or `LIMIT` in shared SQL. Use `sql_limit_query`/`query_limit` for paging.
- **Unique violations:** one error-code map per driver.
- **Date bucketing:** driver branch inside the repository, for charts and leaderboard periods.
- **Rank:** `COUNT(*) + 1`, portable.
- **Verification:** both drivers run the integration test suite.

### Security and data-integrity requirements (Phase 3 scope, not later cleanup)

- **Tenant isolation:** on every read and write.
- **Authorization:** `manage` on every write; a `view`-only admin gets 403.
- **Requests:** CSRF on every POST; no GET side effects.
- **Validation:** server-side validation of every field, even where the UI already validates.
- **Transactions:** one transaction per reward mutation.
- **Duplicate submissions:** protected by dedupe keys (automatic rewards) and a client submission token plus a disabled button (manual forms).
- **Ledger:** immutable; reversals only.
- **Audit:** manual adjustments and reversals are audited (actor, reason, before/after) and shown in Activity.
- **SQL:** typed-placeholder only.
- **Not in Phase 3, but its schema is:** server-side quiz scoring and poll double-vote protection. Their processing is Phase 6 (§45).

### Testing requirements

Tests are written **alongside each milestone**, using the repo's `phpunit ^6.5`.

- **Unit tests:**
  - XP award and deduction, including the negative-balance policy;
  - reversal, and a second reversal being rejected;
  - duplicate `grant` with the same dedupe key producing one row;
  - rule frequency (`once`, `once_per_day`, `once_per_course`, `repeatable`), cooldown and `max_per_learner`;
  - `ConditionEvaluator` operators;
  - level recalculation up and down;
  - badge award (including `max_obtainable` and validity window) and revoke;
  - achievement progress and unlock;
  - terminology formatting;
  - `TenantScope` SQL for cloud and Enterprise NULL;
  - `RequestGuard`: a `view`-only admin → 403, a missing or invalid signature → rejected.
- **Integration tests** (MySQL **and** MSSQL):
  - install / uninstall / reinstall;
  - concurrent `grant` with the same key → one ledger row;
  - tenant A cannot read tenant B's data;
  - Enterprise NULL works end to end;
  - report totals equal the ledger `SUM`.
- **Schema-level checks (Phase 3), with processing tests in Phase 6:**
  - a duplicate poll response is rejected by the unique constraint;
  - the quiz attempt-limit and server-scoring tests.
- **Manual:** regression of every approved screen at 1440/1024/768/390 on real data, including an empty database.

### Acceptance criteria

1. Install, uninstall and reinstall are clean on MySQL and MSSQL, and all tables, indexes and constraints exist.
2. Levels, Badges, Achievements, Rules and Settings persist per tenant. A `view`-only admin gets 403 on every write, and writes without a valid signature are rejected.
3. Terminology changes show on every learner and admin screen.
4. A manual award or deduction writes exactly one ledger row, updates the balance and level atomically, and is audited. It appears in the learner's Activity and in admin Transactions.
5. The same dedupe key never produces a second reward, including under concurrency.
6. A reversal is linked, audited, recomputes the level, and cannot be applied twice.
7. `RuleEngine` applied to synthetic normalised events awards correctly and respects frequency, cooldown and max-per-learner.
8. The following have no `GamificationMockData` call left on their code paths:
   - learner Hub (XP, level, rank, badges, achievements, recent activity, recent badges), Activity, Badges, Achievements and basic Leaderboard;
   - admin Learners, Transactions and Overview KPIs (XP, badges, achievements, active learners);
   - Reports: Learner Summary, XP / Transactions, Badges & Achievements and Leaderboard.
9. Everything still mock carries a "Preview data" marker.
10. No cross-tenant leakage in any Phase 3 screen, query or export. Enterprise NULL works.
11. All unit and integration tests pass on both drivers.

### Definition of done

- All acceptance criteria are demonstrated on both drivers.
- `Event.php` still has no listeners.
- No core-file changes, and no regressions to the approved UI or navigation.
- §0 of this document is updated with the new statuses.
- The code is reviewed, and the user approves before commit and push.

### M0 decisions (approved 2026-09-29) — COMPLETE

1. **Tenant ownership.** All tenant-configurable definitions are **tenant-owned**: levels, badges, achievements, rules, challenges, polls, quizzes, settings and related configuration.
   - **Cloud:** `tenant_id = current tenant`.
   - **Enterprise:** `tenant_id IS NULL`. **`tenant_id = 0` is never used.**
   - Tenant isolation is foundational: in the schema from M1, and in every query from M2.
2. **Settings storage.** Plugin settings live in the dedicated, tenant-aware `learning_gamification_settings` table (key/value per tenant), so each Cloud tenant configures Gamification independently.
   - The six existing core settings are the starting point: `Enable_Gamification`, `gamification_xp_singular`, `gamification_xp_plural`, `gamification_xp_symbol`, `gamification_notification_position` and `gamification_celebration_level`.
   - They map to the plugin keys `enabled`, `xp_singular`, `xp_plural`, `xp_symbol`, `notification_position` and `celebration_level`.
3. **Negative XP.** A learner's **effective** balance never falls below 0 by default. The immutable ledger still records the actual operation:
   - `amount` is the requested signed change;
   - `applied_amount` is the change actually applied after clamping;
   - `balance_after` is the effective balance.

   `user_state.xp_total` and level calculation use the clamped effective balance. This must be explicit and tested (M4).
4. **Uninstall.** Uninstall and disable **preserve all Gamification data** (XP history, ledger, badges, achievements, rules, configuration). A destructive purge is a separate, explicit admin/developer operation and is not required in Phase 3.
5. **Badge artwork.** Upload is **in Phase 3** (M5). It follows existing Forma LMS upload, storage and security conventions, with type, size and access validation. The schema stores a path in `badges.image_path` alongside the Lucide `icon`.
6. **Normalised event vocabulary.** The vocabulary must be locked before rules are implemented (M6). Initial stable identifiers, checked against real Forma trigger sites in this repo on 2026-09-29:

| Normalised event | Forma source (adapter work in Phase 4) |
|---|---|
| `user.login` | `core.user.logged_in` (1 site) |
| `course.enrolled` | `lms.course_user.created` (1 site) |
| `course.completed` | `lms.course_user.updated` when status becomes completed, `_CUS_END` (7 sites) |
| `lo.completed` | `lms.lo_user.created` / `lms.lo_user.updated` when the tracked status becomes completed (1 + 8 sites) |
| `test.completed` | `lms.test.complete` (4 sites) |
| `test.passed` | `lms.test.complete` when `test_score` meets the test's pass threshold (derived by the adapter) |
| `certificate.earned` | `lms.certificate_user.assigned` (2 sites) |
| `competency.earned` | `core.competence_user.assigned` (1 site) |
| `poll.completed` | plugin-internal, **only** from the server-side poll submission (Phase 6) |
| `quiz.completed` / `quiz.passed` | plugin-internal, **only** from a server-scored attempt (Phase 6) |
| `challenge.completed` | plugin-internal (ChallengeEngine, Phase 5) |
| `manual.adjustment` | plugin-internal (admin action through RewardEngine) |

   - The identifiers are the plugin's own and do not copy Forma names.
   - Adapters are Phase 4. Phase 3 tests `RuleEngine` with synthetic `NormalizedEvent` objects only.
   - `lms.coursepath_user.completed` (2 sites) is a candidate for a later `learningpath.completed`. It is **not** in the locked list without approval.

**Poll / Quiz reward rule (approved).** Poll and quiz schema exists from M1, but **no poll or quiz completion may award real XP** until all of the following are true:
- poll submission is server-side, with duplicate-vote protection;
- quiz attempts are server-side, with attempt limits enforced;
- scoring is server-side;
- correct answers are no longer sent to the browser.

No client-controlled result may ever cause `RewardEngine` to award XP.

All four conditions hold for polls since Phase 5B and for quizzes since Phase 5C.

### M1 — Database schema: COMPLETE (committed `ce840eea6`)

- **Files:**
  - `db/{mysqli,mssql}/install.sql` and `update.sql` (identical, idempotent);
  - `uninstall.sql`, `deactivate.sql`, `activate.sql`, which execute nothing;
  - `Plugin.php` (lifecycle comments only);
  - `manifest.xml` (0.2.0);
  - `phpunit.xml.dist` and `tests/` (bootstrap, `Support/*`, `Schema/*`).
- **Tables:** 26 `learning_gamification_*` tables, as in §15 plus `poll_response_options`:
  - `settings`, `levels`, `rules`, `badges`, `achievements`;
  - `user_state`, `processed_events`, `event_log`, `xp_ledger`, `user_badges`, `user_achievements`, `notifications`, `audit_log`;
  - `challenges`, `challenge_participants`, `streak_log`, `leaderboard_cache`;
  - `polls`, `poll_options`, `poll_responses`, `poll_response_options`;
  - `quizzes`, `quiz_questions`, `quiz_options`, `quiz_attempts`, `quiz_answers`.

  Every table has `tenant_id INT NULL` and a tenant index. Catalog tables carry `created_*`, `updated_*` and `archived_*` for soft deletion (history preserved).
- **Integrity constraints:**
  - `processed_events.dedupe_hash` unique;
  - `xp_ledger.reversal_of_id` unique, plus a self foreign key;
  - `user_state.user_id` unique;
  - `user_achievements (achievement_id, user_id)` unique;
  - `challenge_participants (challenge_id, user_id)` unique, and `(challenge_id, winner_rank)` unique;
  - `streak_log (user_id, activity_date)` unique;
  - `poll_responses (poll_id, user_id)` unique;
  - `poll_response_options (response_id, option_id)` unique;
  - `quiz_attempts (quiz_id, user_id, attempt_number)` unique;
  - `quiz_answers (attempt_id, question_id, option_id)` unique;
  - per-tenant unique `settings.setting_key` and `levels.level_number`.
- **Foreign keys:** plugin-internal, `NO ACTION`. Child rows need their parent, and an awarded badge or achievement cannot be hard-deleted. There are **no foreign keys to core tables**: core users are never blocked from deletion, and core engines vary.
- **NULL handling differs by driver:**
  - MySQL/MariaDB treat NULLs as distinct in UNIQUE indexes, so per-tenant uniqueness uses an index-only generated column `tenant_uq = COALESCE(tenant_id, -1) STORED`. `tenant_id` itself stays NULL for Enterprise.
  - SQL Server treats NULLs as equal, so `UNIQUE (tenant_id, key)` works as is. Nullable single-column uniques (`reversal_of_id`, `winner_rank`) use **filtered** unique indexes.
- **Seeds:** only for Enterprise (`tenant_id IS NULL`), and only where missing:
  - the 6 settings with the current defaults;
  - the 5-level ladder, only if the tenant has no levels.

  Cloud tenants are seeded by the plugin on first use (M3). Values an admin changed in the old core settings are copied into the plugin table in M3, in PHP. Plain SQL cannot safely do it, because `core_setting.tenant_id` exists only on some installs.
- **Importer compatibility:** statements are split exactly as `PluginmanagerAdm::importSqlFile()` splits them. A test asserts that core still uses the same two regexes. There are no end-of-line semicolons inside MSSQL `IF … BEGIN … END` blocks, and none of the MSSQL-driver rewrite or PDO placeholder patterns appear (`ISNULL(`, `WHERE 1`, `NOW()`, `?`, `:name`).
- **Tests and results:** run with PHPUnit 11.5 on PHP 8.4, in throwaway databases on local Docker containers.

| Suite | Result |
|---|---|
| `SchemaFilesTest` (9 static tests: install = update, lifecycle scripts inert, same tables/columns on both drivers, `tenant_id INT NULL` everywhere, importer split, rewrite/placeholder hazards, driver-specific uniqueness) | **9/9 pass** |
| `MysqlSchemaTest` on MySQL 8.0 (fresh install + seeds; idempotent install/update keeping admin changes; uninstall/deactivate/reinstall keep data; per-tenant uniqueness incl. Enterprise NULL; ledger reversal once; dedupe hash; one state row per learner; challenge winner ranks; poll one-vote and no repeated choice; quiz attempt numbers; badge foreign key) | **12/12 pass** |
| Same suite on MariaDB 10.11 | **12/12 pass** |
| `MssqlSchemaTest` on SQL Server 2022 (same 12 tests, via `sqlcmd` with QUOTED_IDENTIFIER/ANSI_NULLS ON, matching PDO sqlsrv) | **12/12 pass** |
| Mutation checks: filtered index removed on MSSQL; plain `(tenant_id, key)` unique on MySQL | Each makes the suite **fail**, as it should |

- **Not verified in M1:**
  - a full Plugin Manager install through a running LMS (no LMS instance in this environment);
  - the real `pdo_sqlsrv` driver (PHP here has no `pdo_sqlsrv`, so the MSSQL tests go through `sqlcmd`).

  Both are covered indirectly: the tests replay the core importer's split exactly and assert that no driver-rewrite patterns are present.

  **Update (M2):** the schema tests now run through Forma's **real** `Mysqli` and `Mssql` drivers (`DbConn::query()`, including `translateQuery` / `correctQuery`, and `pdo_sqlsrv` for SQL Server). They pass on all three engines. Only the Plugin Manager UI step remains untested.
- **Remaining before M2:**
  - commit approval;
  - the runtime PHP data layer (M2);
  - copying customised core settings (M3);
  - a PHPUnit runner for the repo. The repo pins `phpunit ^6.5`, which does not run on PHP 8.x, so the plugin suite needs PHPUnit 10+. How CI provides it is to be decided in M2 without changing core `composer.json`.

### M2 — Infrastructure and test harness: COMPLETE (committed `19cd43a92`)

**Files.**
- **New** (`plugins/Gamification/`):
  - `src/bootstrap.php`;
  - `src/Infrastructure/{Db, DbException, SqlValue, TenantScope, TenantScopeException, TenantEnvironment, FormaTenantEnvironment, RequestGuard, RequestContext, FormaRequestContext, GuardedInput, GuardException}.php`;
  - `tests/{composer.json, composer.lock, .gitignore, README.md, run-matrix.sh}`;
  - `tests/Unit/*` (6 files);
  - `tests/Infrastructure/*` (3 files);
  - `tests/Support/{FormaRuntime, forma-stubs, forma-adapter-stubs, TestConnection, FormaDriverDatabase, FakeTenantEnvironment, FakeRequestContext}.php`.
- **Modified:**
  - `Plugin.php` (requires the autoloader);
  - `phpunit.xml.dist` (three suites);
  - `tests/bootstrap.php`;
  - `tests/Schema/{MysqlSchemaTest, MssqlSchemaTest}.php` and `tests/Support/MssqlDatabase.php` (these now use Forma's real drivers; `sqlcmd` is a fallback only).
- **Removed:** `tests/Support/MysqlDatabase.php`.
- No core files changed.

**Database abstraction (`Db`, `SqlValue`).** `Db` sits on Forma's own `DbConn` driver: the same connection and transactions, with no second connection. SQL is a developer template:

```
SELECT l.id, l.name FROM {levels} l WHERE {tenant:l} AND l.min_xp <= :xp ORDER BY l.min_xp
```

The template tokens are:
- `{levels}`: a table from the allow-list;
- `{tenant}` / `{tenant:alias}`: the scope predicate;
- `:name`: a typed value.

- **Typed values.** `SqlValue` covers int, nullable int, string (with a maximum length), nullable string, bool, date, datetime, NULL, and int/string lists. Values are validated when created: strict integer strings only, valid UTF-8, lengths counted in characters and UTF-16 units, and real calendar dates. Raw PHP int, bool, null, string and DateTime values are inferred; floats and arrays are refused.
- **Why hex literals, not escaping.** Forma's drivers rewrite the whole SQL text, **including string literals**: `Mysqli::translateQuery`, `Mssql::correctQuery` and `DbConn::parse_query`. Values are therefore never embedded as quoted text:
  - strings become `_utf8mb4 X'<hex>'` on MySQL and `CAST(0x<UTF-16LE hex> AS NVARCHAR(n|MAX))` on SQL Server;
  - dates become `'YYYY-MM-DD[ hh:mm:ss]'` on MySQL and `DATEFROMPARTS(...)` / `DATETIMEFROMPARTS(...)` on SQL Server;
  - ints and bools become digits.

  None of these can contain a quote, `%`, `?` or `:`, so injection is structurally impossible and data cannot be rewritten. The tests prove the need: with conventional escaping, the real drivers stored "a bit more, THE END;" as "a TINYINT(1) more, THE ;" and "NOW() … ISNULL(x) … LAST_INSERT_ID()" as "GETDATE() … x IS NOT NULL … @@IDENTITY", and removed `%lms_` tokens (suggested as a separate core task).
- **Template rules.** Templates may not contain:
  - quotes, backslashes, `;`, `?`, `%`, `#`, brackets or comments;
  - `WHERE 1` or a WHERE clause starting with a placeholder (the MSSQL driver deletes `WHERE 1 AND`);
  - functions or keywords the drivers rewrite or that are unsafe (`ISNULL(`, `CONVERT(`, `NOW(`, `LIMIT`, `TOP`, `BIT`, `@@`, …).

  Every placeholder needs a value and every value must be used.
- **Identifiers.** Tables come only from `Db::TABLES`. Columns and aliases are validated with `Db::identifier()`. ORDER BY input goes through `Db::orderBy($key, $allowListMap, $default, $dir)`.
- **API:**
  - `select()`, `selectOne()` and `scalar()` require `{tenant}`;
  - `selectAcrossTenants()` is explicit, for maintenance only;
  - `insert($table, $row)` sets `tenant_id` from the scope, refuses a caller-supplied `id` / `tenant_id`, and returns the id (`OUTPUT INSERTED.id` on SQL Server);
  - `update($table, $set, $where, $params)` appends the tenant predicate and never changes `id` / `tenant_id`;
  - `execute()` runs tenant-scoped DML such as an atomic `xp_total = xp_total + :d`;
  - paging via `select(..., $limit, $offset)` requires ORDER BY (`LIMIT/OFFSET` on MySQL, `OFFSET … FETCH` on SQL Server).
- **Row counts.** On SQL Server they come from the statement's `rowCount()`, because `Mssql::affected_rows()` runs a separate `SELECT @@ROWCOUNT`. On MySQL, `affected_rows()` reports *changed* rows, so a same-value UPDATE reports 0. Callers must not use update counts to test existence.
- **Errors.** Failures raise `DbException`, whose message never contains the SQL or its values.

**Transactions.** `Db::transaction(callable)` uses the driver's `start_transaction` / `commit` / `rollback`.
- **No nesting in the drivers.** MySQL `START TRANSACTION` implicitly commits an open transaction, and PDO sqlsrv refuses a second `beginTransaction`. The plugin therefore tracks depth per connection, and a nested `transaction()` **joins** the outermost one. There are no savepoints.
- **Inner failures.** If an inner block throws, the whole transaction rolls back. Even if the caller catches it, the outer commit is refused with a `DbException`.
- **Rollback failures** are logged and never mask the original error.
- **Constraint.** The plugin must not open a transaction inside one started by core code it does not control.

**TenantScope.**
- **API:**
  - `current()` (per request) and `fromEnvironment(TenantEnvironment)`;
  - `forTenant(?int)` for trusted server code only (rejects 0 and negatives);
  - `tenantId()`, `isEnterprise()`, `insertValue()`;
  - `predicate($alias)` returns `tenant_id = 7` or `tenant_id IS NULL`;
  - `owns($row)` / `assertOwns($row)`: an Enterprise scope never owns tenant rows, and `0` is never Enterprise.
- **Resolution (`FormaTenantEnvironment`)** uses the existing mechanism only: `TenantContext::isCloudInstance()`, `TenantContext::id()` and `FormaUser::getTenantId()` (loaded from `core_user.tenant_id`).
  - **Enterprise:** always `IS NULL`, whatever the request carries.
  - **Cloud, tenant user:** the user's own tenant. If the request's tenant context disagrees, `TenantScopeException` is thrown. Core `TenantContext::resolve()` also trusts a `tenant_data` cookie, so a mismatch is treated as tampering and fails closed.
  - **Cloud, non-tenant (main-instance) user:** `IS NULL`. Acting inside a tenant context is refused.
  - **Cloud, not signed in:** refused.

**RequestGuard.**
- **`adminWrite()`** runs, in order:
  1. method is POST (405);
  2. user is signed in and not anonymous (401);
  3. `manage` permission (403);
  4. CSRF (419).

  It returns `GuardedInput`.
- **`adminRead()`** requires GET or POST, a signed-in user and `view`.
- **Permissions** use `checkPerm($token, true, 'gamification', 'framework')`, i.e. `/framework/admin/gamification/{view,manage}`.
- **CSRF** compares Forma's session signature `mdsign` (the `Util::getSignature()` token) with the `authentic_request` POST field or the `X-Signature` header, using `hash_equals`. `Util::checkSignature()` itself is not used because it lets invalid AJAX requests continue.
- **`GuardedInput`** reads the POST body only, with typed accessors (`int`, `optionalInt`, `string($key, $max)`, `bool`, `enum`, `date`, `intList`) that return 422 errors naming the field. Server-owned fields (`tenant_id`, `created_by`, `actor_id`, …) cannot be read from input at all.
- **`GuardException`** carries the HTTP status and a JSON-ready payload.
- **Testability.** Framework calls live in `FormaRequestContext` behind `RequestContext`, so the guard logic is tested without weakening it.

**Test harness decision.** The plugin has its own development-only `tests/composer.json`, requiring PHPUnit 10.5 with the platform locked to PHP 8.1. `tests/composer.lock` is committed and `tests/vendor/` is ignored. This follows the plugin-local `composer.json` convention of `KnowledgeAssistant`; the root `composer.json` is untouched and nothing is added to production. `tests/.gitignore` un-ignores `run-matrix.sh`, because the root `.gitignore` ignores `*.sh`. Details are in `tests/README.md`.

**Commands** (from the repository root):

```bash
composer install --working-dir=plugins/Gamification/tests
php plugins/Gamification/tests/vendor/bin/phpunit -c plugins/Gamification/phpunit.xml.dist   # unit + static checks
plugins/Gamification/tests/run-matrix.sh                                                      # full DB matrix in Docker
```

Integration tests use `GMF_TEST_MYSQL` / `GMF_TEST_MSSQL` and run through Forma's real drivers. Without them they are reported as skipped.

**Results** (PHPUnit 10.5; the full `run-matrix.sh` passed twice from clean containers):

| Run | Result |
|---|---|
| Unit suite (SqlValue, Db SQL generation for both drivers, TenantScope, RequestGuard, GuardedInput, Forma adapters in a separate process) | **73/73 pass** |
| MySQL 8.0: unit + schema + infrastructure | **123 pass**, 41 skipped (the SQL Server classes) |
| MariaDB 10.11: MySQL-driver schema + infrastructure | **41/41 pass** |
| SQL Server 2022: MSSQL-driver schema + infrastructure (Forma `Mssql` driver over pdo_sqlsrv) | **41/41 pass** |
| Tenant isolation (each engine) | A cannot read or modify B, B cannot read A, Enterprise sees only `IS NULL`, Cloud tenants never see Enterprise rows, insert takes the tenant from the scope (NULL for Enterprise), a scoped atomic increment touches only the tenant's row |
| Security | Missing `manage` → 403; missing or invalid CSRF → 419; wrong method → 405; unauthenticated → 401; forged tenant context → refused; injection-shaped strings stored as data; server-owned fields unreadable |
| Mutation checks (each must fail the suite) | Escaped `'…'` literal on MySQL, `N'…'` on SQL Server, tenant predicate ignored, commit instead of rollback, CSRF check bypassed: **all caught** |

**Not in M2 (by design):** repositories, services, `RewardEngine`, `RuleEngine`, listeners, endpoints and screen conversion. The Infrastructure classes are loaded but unused until M3.

### M3 — Settings and terminology: COMPLETE (committed `fcf5af426`)

**Audit before M3.**
- Before M3, the plugin registered six settings in `core_setting` via `Plugin::install()` / `addSetting()`:

  | Legacy key | Type | Default |
  |---|---|---|
  | `Enable_Gamification` | enum | `on` |
  | `gamification_xp_singular` | text, 40 | `XP` |
  | `gamification_xp_plural` | text, 40 | `XP` |
  | `gamification_xp_symbol` | text, 10 | empty |
  | `gamification_notification_position` | text, 20 | `top-right` |
  | `gamification_celebration_level` | text, 20 | `standard` |

- Only `Enable_Gamification` was read, by the learner controller.
- The Settings page (25 fields), the toast container, the learner nav and all terminology read mock `settingsDefaults()` / `terminology()`, where "XP" was hardcoded.
- Formatters already existed: `GamificationMockData::formatXp()` (PHP) and `Gamification.formatPoints()` (JS). M3 builds on both rather than duplicating them.

**Files.**
- **New:**
  - `src/Settings/{SettingsSchema, SettingsForm, SettingsSaveHandler, LegacySettingsSource}.php`;
  - `src/Repositories/{SettingsRepository, AuditLogRepository}.php`;
  - `src/Services/{SettingsService, SettingsValidationException, TerminologyService}.php`;
  - tests `tests/Unit/{SettingsSchema, SettingsForm, TerminologyService}Test.php` and `tests/Infrastructure/{SettingsIntegrationTestCase, MysqlSettingsTest, MssqlSettingsTest}.php`.
- **Modified:**
  - `Plugin.php`: no longer registers the core settings;
  - admin and learner controllers;
  - `settings.php` view: data attributes and `maxlength` only;
  - `gamification-admin.js`: real Save, server defaults for Reset, the terminology sweep;
  - `gamification-core.js`: `pointLabel`, `formatSignedPoints`, `setTerminology`;
  - `gamification-charts.js`, `gamification-learner.js`;
  - the view helpers, learner `_nav.php` and 13 views (terminology only);
  - `GamificationMockData.php`: settings mock removed, terminology delegated;
  - `GamificationReports.php` and `GamificationReportExporter.php`;
  - `Db.php`: read-only `{core_setting}` token and `columnExists()`;
  - `GuardedInput.php`: `raw()`;
  - `tests/run-matrix.sh`.

**Canonical defaults.** `Settings\SettingsSchema` is the one source for 25 settings: key, type (bool / enum / text), default and rules.
- The six former core settings keep their exact defaults. `SettingsSchemaTest` checks the six-row Enterprise SQL seed from M1 against the schema.
- Booleans are stored as `on` / `off`.
- Terminology presets moved to `SettingsSchema::TERMINOLOGY_PRESETS`.

**SettingsRepository** (tenant-scoped via `Db`, string values):
- `get`, `exists`, `getAll`, `rows` (value + `updated_at`);
- `set` / `setMany` (stamped `updated_at` / `updated_by`, transactional, race-safe upsert);
- `insertIfMissing` (system value, never replaces);
- `replaceSeeded` (replaces only a row with `updated_at IS NULL`).

Unknown keys, including `tenant_id`, are refused.

**SettingsService.**
- **API:** `current()`, `all()`, `get()`, `isEnabled()`, `save($values, $actorId)`, `initialise()`, `flushCache()`.
- **`save()`** validates every value first; nothing is written if any value is invalid. It writes only changed keys, in one transaction, with an `audit_log` row (`settings.update`, before and after).
- **First use per tenant (`initialise()`)** is idempotent and safe to race:
  1. the one-time legacy migration;
  2. every missing key is inserted with its default.

  Cloud tenants are seeded on first use. Enterprise is completed on top of the M1 seed.
- **Cache.** Settings are cached per request, keyed by tenant (`t<id>` or `enterprise`; the two never share an entry). `save()` clears that tenant's entry. There is no persistent cache.

**Legacy `core_setting` migration** (`LegacySettingsSource` plus `SettingsService::initialise()`):
- **When:** once per tenant, marked by the internal `_legacy_migrated` row.
- **Which values are attributed** to the current tenant:
  - with a `core_setting.tenant_id` column: rows with `tenant_id = <tenant>`, or `IS NULL` for Enterprise and the main instance;
  - without that column: install-wide rows go to Enterprise / main instance **only**; Cloud tenants keep their defaults, because ownership cannot be proven and values must not leak;
  - two rows for the same setting in one scope: ambiguous, skipped;
  - invalid values: ignored, and the default applies;
  - unreadable or missing `core_setting`: defaults apply.
- **What the copy may change:**
  - it fills missing rows;
  - it replaces a row that was only ever seeded (`updated_at IS NULL`);
  - it **never** overwrites a value an admin saved. This is guarded in both `SettingsService` and `SettingsRepository`, and each layer is tested.
- **After the migration:** later changes to `core_setting` are not copied again. `Plugin::install()` no longer registers the six core settings, since a second install-wide copy would drift and show in core configuration without effect. Existing rows are left untouched; uninstall removes them as before.
- **Learner access gate:** now the tenant's `enabled` setting, instead of core `Enable_Gamification`.

**TerminologyService.**
- **API:**
  - `xp()` / `xpPlural()` / `symbol()`;
  - `label($n)`: singular for ±1, plural otherwise;
  - `formatXp($n)`: "3,750 XP", "1 Point", "-250 Points";
  - `formatSigned($n)`: "+500 XP", "−250 XP", for history;
  - `formatWithSymbol($n)`: "3,750 pt" / "$3,750";
  - `toArray()`, `fromSettings()`, `current()`, `reset()`.
- **Client side.** The toast container carries the terminology (`data-point-singular/plural/symbol`). JS uses `Gamification.pointLabel()`, `formatPoints()` and `formatSignedPoints()`, and `setTerminology()` updates the page after a save.
- **Mock screens.** `GamificationMockData::terminology()` and `formatXp()` now delegate to `TerminologyService`, so screens that are still mock-backed show the tenant's terminology too.

**How renaming XP works.** An admin sets singular / plural (optionally a symbol) on Settings and saves. Every "XP" used as display text then comes from `TerminologyService`:
- PHP views, the Reports labels and notes (`GamificationReports::points()`), and the CSV/XLSX formula-injection check, which now accepts only the tenant's own unit words;
- JS: charts, previews, the learner-adjustment modal, level validation messages and the quiz runner.

What was classified and left alone:
- **B (data / identifiers):** `xp_total`, `xp_ledger`, `xp_reward`, `xp` column keys, the `XP` filter values in Activity and Reports;
- **C:** comments;
- **D:** event names;
- **E:** CSS (`.gmf-xp-pill`);
- the `'XP'` fallback when a page has no terminology container (it is the canonical default);
- sample text inside mock records, which is replaced by real data in later milestones.

**Settings UI integration.** The approved page is unchanged: the same route and a POST to it, and no redesign.
- **Form:** new data attributes (`data-gmf-csrf`, `data-gmf-settings-defaults`), plus `maxlength` hints that match the server limits. The symbol limit is now 10, the legacy core size, instead of the earlier 8.
- **GET** renders the tenant's saved values.
- **Save** posts the form. The server runs `SettingsSaveHandler`: `RequestGuard::adminWrite()` → `SettingsForm::fromRequest()` (only the page's fields; `tenant_id` and any unknown field give a 422) → `SettingsService::save()` → JSON.
- **Errors** appear inline using the existing `.is-invalid` / `aria-invalid` / `.gmf-field-error` convention, with an error toast. Success uses the existing toast.
- **"Reset to defaults"** fills in the server's schema defaults for review; nothing is saved until Save.

**Validation.**
- **bool:** a checkbox; absent = off; `on/1/true/yes` / `off/0/false/no/''` accepted, anything else rejected.
- **enum:** exact match against the options.
- **text:** trimmed, valid UTF-8, no control characters, and length checked in characters **and** UTF-16 units. Singular and plural are 1–40, symbol 0–10, because MySQL runs non-strict and would otherwise truncate silently.
- **Everything else:** an unknown field or key is rejected. All validation is server-side; the HTML attributes are hints only.

**Tests and results** (PHPUnit 10.5; `tests/run-matrix.sh`):

| Run | Result |
|---|---|
| Unit (88: + SettingsSchema, SettingsForm, TerminologyService) | **88/88 pass** |
| MySQL 8.0, full suite | **159 pass**, 62 skipped (the SQL Server classes) |
| MariaDB 10.11, MySQL-driver suites | **62/62 pass** |
| SQL Server 2022, MSSQL-driver suites (Forma `Mssql` driver) | **62/62 pass** |
| Tenant isolation (every engine) | Enterprise, Tenant A and Tenant B seeded independently. A's update doesn't touch B or Enterprise, and Enterprise's doesn't touch Cloud. The request cache is per tenant. |
| Legacy migration (every engine) | Customised Enterprise value migrates; an admin value is never overwritten; runs once; missing or invalid value → default; `core_setting` with and without `tenant_id`; no Cloud leak of install-wide values; ambiguous rows skipped; missing table → defaults |
| Security | Save without `manage` → 403; bad or missing CSRF → 419; GET → 405; signed out → 401, each with nothing written. A submitted `tenant_id` → 422, and no row is written for either tenant. A forged tenant context is refused. |
| Mutation checks | Install-wide legacy value copied to tenants, a shared cache key, and the repository's admin-value guard removed: each fails the suite. Removing only the service guard is still caught by the repository guard, and removing both fails. |

**Browser verification.** There is **no running LMS** in this environment, so the real LMS page was not tested. Instead, a local harness (not committed) ran the **real** admin controller, views, JS and services against a real MySQL database through Forma's real `Mysqli` driver, with only framework globals stubbed (user, session and CSRF token, `checkPerm`, and `TenantContext` switchable between Enterprise and Cloud tenants 3001 / 3002). Chromium, via Playwright, passed all 21 checks:
- legacy "Point"/"Points" migrated on first load;
- save gives the success toast, the dirty indicator clears, and values survive reload;
- the toast container updates;
- Levels, Overview and Reports show the renamed terminology;
- Tenant A starts from defaults, gets an inline 422 error that clears when typing, and saves its own value;
- Tenant B and Enterprise are unaffected;
- Reset fills the defaults without saving;
- without `manage`: 403, an error toast, and nothing written.

The only console entries were Chromium's network notices for the deliberate 422 and 403 responses; there were no JavaScript errors. **The actual LMS page still needs a manual check** (the real header and session, and the core `Util::checkSignature()` POST check that runs before the plugin).

**Still mock-backed after M3:** every screen's *data* (Overview KPIs, Rules, Levels, Badges, Achievements, Challenges, Leaderboards, Polls, Quizzes, Learners, Activity, Event Log, Reports datasets, and the learner screens). Their *terminology and module switches* are now real.

**Limitations / deviations:**
- The Settings save is the only real write endpoint so far.
- The core `Enable_Gamification` switch is no longer read (the tenant's `enabled` replaces it).
- The symbol `maxlength` changed from 8 to 10 to keep legacy values.
- Sample strings inside mock records may still say "XP" until their milestones.
- The Forma driver string-rewrite issue is untouched (tracked separately, outside the plugin); the plugin's `Db` protection remains.

### M4 — Reward Engine: COMPLETE (`ec19aa114`)

> **INVARIANT: ALL XP MUTATIONS MUST PASS THROUGH REWARD ENGINE.**
> Controllers, the future RuleEngine, ChallengeEngine, poll and quiz services, listeners, and badge and achievement logic call `Services\RewardEngine`. Only its repositories (`XpLedgerRepository`, `UserStateRepository`) write the ledger or balances. `Db` refuses UPDATE and DELETE on `xp_ledger`, and `tests/Unit/RewardInvariantTest` fails if any other plugin file writes XP.

**Schema audit.** No schema change was needed.
- `xp_ledger` already holds `amount` (requested), `applied_amount` and `balance_after`, `processed_event_id` and a unique `reversal_of_id`.
- `processed_events.dedupe_hash` is unique.
- `user_state.user_id` is unique across the install, so a learner's state belongs to one tenant.
- `levels`, `audit_log` and `notifications` cover the rest.

The M0 negative-XP decision and the M4 brief agree:
- the **applied** amount is the clamped one (100 − 250 is recorded as applied −100, with the requested −250 kept in `amount` for audit);
- **SUM(applied_amount) = balance**, always.

**Files.**
- **New:**
  - `src/Services/{RewardEngine, LevelService}.php`;
  - `src/Rewards/{RewardRequest, RewardResult, IdempotencyKey, RewardException}.php`;
  - `src/Repositories/{XpLedgerRepository, UserStateRepository, ProcessedEventRepository, LevelRepository, NotificationRepository, LearnerRepository}.php`;
  - tests `tests/Unit/{RewardRequestTest, RewardInvariantTest}.php`, `tests/Infrastructure/{RewardEngineIntegrationTestCase, MysqlRewardEngineTest, MssqlRewardEngineTest}.php`, `tests/Support/reward-worker.php`.
- **Modified:**
  - `src/Infrastructure/Db.php`: `selectForUpdate()`, `IMMUTABLE_TABLES`, read-only `core_user`;
  - `tests/Support/TestConnection.php`: `attach()`;
  - `tests/Unit/DbSqlGenerationTest.php`: `core_user` is now an allowed read-only table.
- No UI, mock or controller changes.

**RewardEngine API.**
- **Methods:**
  - `award(RewardRequest)` and `deduct(RewardRequest)`, both through `apply()`;
  - `reverse(int $transactionId, int $actorId, string $reason)`;
  - `current()`.

  Each returns a `RewardResult`.
- **`RewardRequest`** is built only through named constructors:
  - `automaticAward` / `automaticDeduction($userId, $amount, IdempotencyKey, $description, $courseId, $context)`;
  - `manualAward` / `manualDeduction($userId, $amount, $actorId, $reason, ?$submissionToken)`.

  It has no tenant field; the tenant always comes from `TenantScope`.
- **Validation:**
  - amounts 1 to 1,000,000;
  - reasons 1–500 characters, descriptions up to 255;
  - context JSON up to 4 KB;
  - sources allow-listed (`rule`, `challenge`, `poll`, `quiz`, `achievement`, `badge`, `event`, `system`, and `manual` for adjustments);
  - event names normalised identifiers;
  - source references and occurrences restricted to identifier characters.
- **`RewardResult`** fields: `transactionId`, `userId`, `requestedAmount`, `appliedAmount`, `previousBalance`, `currentBalance`, `previousLevel`, `currentLevel`, `levelChanged`, `duplicate`, `reversal`, `reversalOf`, `idempotencyKey`, plus `wasClamped()`.

**Repositories** (all through `Db` + `TenantScope`):
- `XpLedgerRepository`: `append`, `appendReversal`, `find`, `findByProcessedEvent`, `reversalOf`, `appliedTotal`, `forUser`, `countForUser`. There is no update or delete.
- `UserStateRepository`: `find`, `ensure` (race-safe; false if the learner belongs to another tenant), `lock` (row lock plus latest committed read), `store` (refuses negatives).
- `ProcessedEventRepository`: `claim` (the unique hash decides; a failed insert is resolved by re-reading) and `findByHash`.
- `LevelRepository`: `activeLadder`, `find`.
- `NotificationRepository`: `enqueue`, `pendingFor`.
- `LearnerRepository`: `belongsToScope` (read-only `core_user` check).
- `AuditLogRepository`: from M3.

**Ledger semantics.**
- Rows are append-only.
- `entry_type` is one of `award`, `deduction`, `manual_award`, `manual_deduction` or `reversal`.
- Each row records source metadata (`source_type`, `source_ref`, `rule_id`, `event_name`, `course_id`, `context_json`, `processed_event_id`), `created_by` for manual actions, and the tenant (NULL for Enterprise).
- A reversal is a new row linked by `reversal_of_id`; the original is never changed.

**Balance and deductions.**
- The balance starts at 0. Awards add; deductions subtract **only down to 0**, so the applied amount is clamped.
- An award that would exceed the INT maximum is refused.
- `xp_earned_total` counts XP earned by awards, and is reduced when an award is reversed.

**Idempotency key contract.**
- Automatic rewards use `IdempotencyKey::forEvent(event, learner, sourceType, sourceRef, ?ruleId, occurrence)`. The parts are trusted domain identity only, never display text or random values.
- The engine stores `sha256("gmf1|<tenant>|event|user|sourceType|sourceRef|rule|occurrence")` as the unique `dedupe_hash`.
- So the same occurrence is rewarded once per tenant. Different learners, tenants, sources, rules, occurrences or events are different rewards.
- Manual adjustments are never merged. The only exception is an optional submission token (one per rendered form), which absorbs a double-submitted form.
- A duplicate returns the **original** result (`duplicate = true`) and writes nothing.

**Concurrency and transaction boundary.**
- **Before the transaction:**
  - the learner must belong to the scope (`core_user`);
  - the state row is ensured (a 0-balance projection row; outside the transaction to avoid duplicate-key lock contention);
  - a quick duplicate check is made.
- **In one `Db::transaction`:**
  1. lock the learner's state row (`SELECT … FOR UPDATE` on MySQL/MariaDB, `WITH (UPDLOCK, ROWLOCK, HOLDLOCK)` on SQL Server; a *current* read, so no stale snapshot);
  2. claim the receipt;
  3. compute the applied amount;
  4. append the ledger row;
  5. update the balance, lifetime earned total and level;
  6. write the audit row (manual actions and reversals);
  7. enqueue outbox rows.
- **Why this order:** locking first serialises all mutations of one learner, and the fixed lock order avoids deadlocks. The database unique indexes are the final authority, not PHP.
- **Failure:** any failure rolls back everything. Inside a caller's transaction the whole caller rolls back, per the M2 semantics.
- **Duplicates** found under the lock return without throwing, so a caller's transaction is not poisoned.

**LevelService.**
- A learner's level is the highest active, non-archived threshold ≤ balance. With a ladder of 0 / 1,000 / 2,500: 999 is level 1, 1,000 is level 2, 2,499 is level 2 and 2,500 is level 3.
- Ties go to the higher level number.
- There is no level when no ladder is configured.
- Levels follow the balance **down** as well as up.
- `progress()` gives the percentage and remaining XP to the next level.
- It reads persistent levels only, never mock data.

**Reversals.**
- A reversal negates the original **applied** amount, again clamped at 0 (for example +500, then −400 spent, then a reversal applies −100).
- Each entry can be reversed once. A second request returns the existing reversal (duplicate), and the unique `reversal_of_id` enforces this even under a race.
- Reversals cannot be reversed.
- An unknown or other-tenant transaction is refused.
- A reversal needs an actor and a reason, is audited (`xp.reversal`), and recalculates the level.

**Manual adjustments** (domain capability only; the Learners modal is wired in M7 through `RequestGuard`):
- the actor, learner, amount and a mandatory reason;
- ledger `entry_type` `manual_*` and `source_type` `manual`;
- an audit row (`xp.manual_award` / `xp.manual_deduction`) with actor, learner, reason, requested and applied amounts, resulting balance, ledger id and tenant.

Automatic rewards are not copied into `audit_log`: the ledger and receipt are their history.

**Notification outbox.** In the same transaction:
- `notifications` rows of kind `xp` (when XP was actually gained) and `level_up` (when the level rises).
- Deductions and reversals enqueue nothing.
- Delivery is not built: no polling endpoint, no UI, and no per-kind settings filter (that is M8 / Phase 8). XP persistence never depends on a toast.

**Tests and results** (PHPUnit 10.5; `tests/run-matrix.sh`):

| Run | Result |
|---|---|
| Unit (94: + RewardRequest, RewardInvariant) | **94/94 pass** |
| MySQL 8.0, full suite | **191 pass**, 88 skipped (the SQL Server classes) |
| MariaDB 10.11, MySQL-driver suites | **88/88 pass** |
| SQL Server 2022, MSSQL-driver suites | **88/88 pass** |
| RewardEngine (26 tests per engine) | Awards, clamped deductions, ledger metadata and immutability, level boundaries, multi-level jumps and moving down, outbox, idempotency (sequential, per learner, rule, source, occurrence, event and tenant), manual non-merging plus submission tokens, audit, reversals (award, deduction, clamped, level, double, reversal-of-reversal, unknown and cross-tenant), tenant isolation, failure injection at every stage, callers' transactions |
| Concurrency (separate PHP processes, separate connections, synchronised start) | 20 identical requests → 1 ledger row, 19 duplicates reporting the same transaction; 20 distinct rewards → 20 rows, balance 210; 10 × −30 from 100 → balance 0 and total applied exactly −100. 9 extra runs (3 × 3 engines): all pass. |
| Mutation / fault checks | Tenant predicate removed, idempotency disabled, negative balance allowed, reversal updating the original, commit after an injected failure, level recalculation skipped, row lock removed (MariaDB **and** SQL Server lose updates), a stray ledger write in a controller: **each caught**. |

**Deviations:**
- No schema change.
- Badge and achievement *grants* are not in M4. The schema supports `reward_type` badge / achievement; they arrive with their catalogs in M5 and still go through this engine.
- The state row is ensured outside the reward transaction (a 0-balance projection row may remain after a failed first reward; it holds no XP).
- The repository names follow the tables (`ProcessedEventRepository`, not `EventReceiptRepository`).

### M5 — Catalog Persistence: COMPLETE (committed `123d5110e`)

Levels, Badges and Achievements are real, tenant-aware catalogs; badges can be granted and achievements unlocked, with any XP paid through `RewardEngine`. Rules, listeners, challenges, polls, quizzes and automatic evaluation are **not** part of M5.

**Architecture invariants (all enforced by code and tests).**
- Catalog and grant repositories are tenant-scoped (`Db` + `TenantScope`); an id from a request is only ever resolved through them, so another tenant's id reads as *not found* (404).
- Controllers never touch catalog or grant tables: `GamificationAdmController` hands POSTs to `Admin\*ActionHandler` (`RequestGuard::adminWrite()` first: POST, signed in, `manage`, CSRF), which calls the services.
- Badge and achievement XP goes through `RewardEngine`, in the same transaction as the grant. `RewardInvariantTest` still fails on any other XP writer; the only other `user_state` writer is the level projection, which may set nothing but `level_id` / `updated_at` (checked by the same test).
- Grant history is never deleted: `user_badges` / `user_achievements` rows are only inserted (plus attaching the ledger id); FKs refuse deleting a definition that has grants.

**Schema (M5, idempotent in `install.sql` = `update.sql`; manifest 0.3.0).**
- `levels`: unique threshold per tenant (`gmf_levels_threshold`: MySQL `(tenant_uq, min_xp)`, SQL Server `(tenant_id, min_xp)`).
- `user_badges`: `grant_seq INT NOT NULL DEFAULT 1` + unique `(badge_id, user_id, grant_seq)` - a learner holds a badge at most `max_obtainable` times; `grant_key CHAR(64) NULL` + unique (SQL Server: filtered `WHERE grant_key IS NOT NULL`) - one row per deterministic grant identity.
- `user_achievements` already had unique `(achievement_id, user_id)`.
- Upgrade path: guarded statements add the columns / indexes to M1–M4 installs (MySQL: `information_schema` check + `PREPARE`/`EXECUTE`; SQL Server: `COL_LENGTH` / `sys.indexes`). SQL Server compiles a whole `IF … BEGIN … END` batch even when the table exists, so indexes on columns added later are created only by these statements, never inside the `CREATE TABLE` block. `SchemaUpgradeTest` installs the committed M4 schema (`tests/Schema/fixtures/m4`), upgrades it and re-runs the update on all three engines.

**Levels.**
- Ordering *is* the threshold. `level_number` is always the 1-based position by `min_xp` (renumbered in two passes so the unique number index never sees a duplicate); the form's number field is read-only and follows the threshold live. "Move up/down" swaps a level's threshold with its neighbour.
- Thresholds are whole numbers ≥ 0, unique per tenant (service check with a readable message + DB index).
- The starting level (0) always exists and is active: it cannot be disabled, moved off 0 or deleted; the first level of an empty ladder must start at 0; a disabled level cannot become the starting level.
- Delete only when safe: never the starting level, never a level an achievement targets ("Level reached"). Learners on a deleted level are re-projected first; levels have no grant history.
- Every change runs in one transaction that locks the ladder, renumbers it and **re-projects every learner's `level_id` from their current balance** (`LevelProjectionRepository`, set-based, one UPDATE per band). XP balances, lifetime totals and the ledger are never touched (tested: ledger count / sums and state sums unchanged).
- Cloud tenants get the default ladder (the Enterprise SQL seed, `LevelCatalogService::DEFAULT_LADDER`) on first use; concurrent seeding is safe.

**Badges.**
- Fields: name, description, icon (Lucide name pattern), category and rarity from `Catalog\BadgeOptions` (controlled lists), criteria (`manual` or a real rule of this tenant - none exist until M6, so the list is "Manual award only"), XP reward 0–100,000, max obtainable 1–100, active. The tile colour follows rarity (the editor has no colour picker).
- Artwork (`BadgeArtworkStorage`), stored the Forma way: under the LMS files folder (`files/appLms/gamification/badges/<t{tenant}|main>/`, PHP disabled by `files/.htaccess`, `index.html` in each folder), path kept in `badges.image_path` like core's `img_course`. Only PNG, JPEG, WebP (no SVG: Forma has no SVG sanitiser). Checks: real HTTP upload, no upload error, ≤ 1 MB, non-empty; client name without separators / NUL / `..`; allowed final extension and no executable / markup extension anywhere in the name; `finfo` content type ∈ {PNG, JPEG, WebP} and equal to the extension's; `getimagesize()` agrees, 16–2048 px; no script / PHP / markup markers anywhere in the bytes; Forma's `Validator::isExecutableOrWebAppFile()` when available. The file is re-encoded with GD (dropping metadata and appended data) under a generated name `badge-<id>-<16 hex>.<ext>`. Replacement deletes the old file after commit; a failed change removes the new file; delete removes the file. A missing / foreign path falls back to the Lucide icon. Forma's global upload whitelist (`file_upload_whitelist`) is not applied: the plugin's own list is stricter, and WebP is not in Forma's default whitelist.
- Delete only when unused: a badge with any grant (revoked included) or used by an achievement is refused (409, "Disable it instead"); its menu item is disabled.
- Grants (`BadgeService`): lock the badge row → duplicate grant key? → disabled? → `max_obtainable` reached? → next `grant_seq` → XP via `RewardEngine` (key `badge.awarded` / `badge:<id>` / `grant:<n>`) → grant row → celebration outbox (and audit for manual grants). Automatic grants are identified by (tenant, badge, learner, source, occurrence), so replaying an event never grants twice; a manual grant needs a reason and is identified only by an optional submission token. Disabled / limit are reported (automatic) or refused with 409 (manual). The learner must belong to the tenant.

**Achievements.**
- Catalog only: progress types and scopes come from `Catalog\AchievementOptions`. Stored: `progress_type`, `target` (1 for "Level reached"), `scope_type` / `scope_ref` (`object type:<key>`, assessment scope + `min_score`, `badge:<id>` / `category:<name>`, `level:<id>`), XP reward, reward badge. Linked badges and levels must be the tenant's own. **Course-specific scopes (a specific course, a course category, objects within a course) are not offered:** the editor only had mock course lists, and storing mock names would be fake data. They arrive with real LMS course pickers alongside evaluation.
- Delete only without learner history (any `user_achievements` row); otherwise disable.
- Unlocks (`AchievementService`): lock the achievement row → already unlocked? → disabled? → reward badge through `BadgeService` → XP through `RewardEngine` (key `achievement.unlocked` / `achievement:<id>`, paid once ever) → learner row → outbox (+ audit for manual). Lock order everywhere is catalog rows, then the learner's state row (the badge is granted before the XP), so concurrent grants cannot deadlock. Nothing computes progress; an unlock records the target as reached.

**Learner screens and Overview (`LearnerCatalogService`, `OverviewMetrics`).**
- Hub: level, XP, progress to next level, badge count (+ this month), recent badges (artwork when present), achievement count (+ this month) are real. Rank, streak, challenges, recent activity and the mini leaderboard (including its "you" row) are still the Phase 2 preview (M8).
- Learner Badges: the learner's grants (×N for repeatable badges, artwork); a disabled badge is shown only to learners who earned it; locked badges show no invented progress. Grid, list, filters, sort and details unchanged.
- Learner Achievements: "Still to unlock" (locked, with the goal; a progress bar only for recorded progress) and "Unlocked" (with the real unlock date).
- Overview: Badges awarded and Achievements unlocked per page period (7d / 30d / 90d / this year) with the change against the previous equal period; no trend when that period had nothing (never an invented percentage); these two cards are never scaled by the mock period multiplier. Most earned badges from real grants (empty state when none).
- Admin summary cards on Badges / Achievements are real (totals, holders, most earned, last 30 days); the Achievements table shows learner counts only (a percentage of "all learners" would need a learner population definition that does not exist yet).

**Reports.** No dataset moved. The only relevant one (Badges & Achievements) is keyed to the mock learner directory (learner ids, departments, the learner filter); mixing real grants into it would produce inconsistent reports. It moves with the learner data (M7 / M9).

**Mock data removed.** `GamificationMockData`: `levelSummary`, `badgeCategories`, `badgeRarities`, `badgeCriteriaOptions`, `badgeEditorConfig`, `badgeSummary`, `learnerBadgeGallery`, `isRecentlyEarned`, `achievementCatalog`, `achievementProgressTypes`, `achievementEditorConfig`, `achievementSummary`, `overviewMostEarnedBadges` and their constants. `levels()`, `badges()`/`badgeCatalog()`, `achievements()` remain only for screens outside M5 (Learners page, Reports datasets, rule / challenge builders, mock learner profiles).

**Manual grants in the UI.** The services support manual badge grants and achievement unlocks (reason, audit, RequestGuard-ready). The Learners page's "Award Badge / Award Achievement" buttons are **not** wired: that page still lists mock learners (mock ids), so a real grant would target the wrong user. They are wired with the real learner directory (M7).

**Tests and results** (PHPUnit 10.5; `tests/run-matrix.sh`): see the table below. Browser verification: a scratchpad harness running the real controllers, views, JS, services and Forma's Mysqli driver on MySQL (framework globals stubbed) - **55/55 checks pass, no JavaScript errors**: Levels create / duplicate-threshold (client and server) / move / disable / delete and persistence; Badges create with artwork (served from `files/`), PHP-renamed-`.png` refused inline, edit + artwork removal, disable, delete, awarded badge not deletable (UI + 409); Achievements create with badge reward and level target, edit round trip, validation, delete; learner Hub / Badges / Achievements from real grants before and after an unlock; Overview real KPIs across a period change; `manage` denied (403), tenant isolation (own ladder, no Enterprise badges, 404 on an Enterprise id), forged `tenant_id` (422), missing CSRF (419); no horizontal scroll at 390 px.

| Run | Result |
|---|---|
| Unit (128: + badge artwork 33, invariant projection check) | **128/128 pass** |
| MySQL 8.0, full suite | **410 tests pass** (274 run, 136 skipped = the SQL Server classes), 2,904 assertions |
| MariaDB 10.11, MySQL-driver suites | **136/136 pass** |
| SQL Server 2022, MSSQL-driver suites | **136/136 pass** |
| New per engine | Levels 11, Badges 16, Achievements 7, handler security 5, learner views + Overview 5, schema constraints 3 + upgrade from M4 1 |
| Security (per page: Levels, Badges, Achievements) | signed out / no user (401), view-only (403), bad / missing / no-session CSRF (419), GET / PUT (405), forged `tenant_id` / `tenant` / `created_by` / `actor_id` (422), another tenant's id for save / toggle / delete / move (404), unknown op / bad ids (422): nothing written or audited |
| Artwork | 4 accepted types; 25 hostile uploads refused with nothing written (PHP / HTML / SVG renamed, GIF, BMP, double extensions, traversal and NUL names, type / extension mismatch, malformed and truncated images, PNG / JPEG polyglots, > 1 MB, < 16 px, > 2048 px, empty); upload errors and non-uploads refused; tenant folders isolated |
| Concurrency (separate processes) | 12 replays of one badge grant → 1 grant, 11 duplicates, XP once; 10 distinct grants of a max-3 badge → exactly grants 1-3, 7 "limit"; 8 simultaneous manual unlocks → 1 unlock, badge and XP once. 9 extra runs (3 × 3 engines): all pass |
| Mutations (20) | Badge limit, replay key, row lock, learner-tenant check, random XP key, awarded-badge delete, renumbering, starting-level guard, re-projection, projection writing the balance, 4 artwork checks, forged `tenant_id`, `manage` check, double unlock, foreign badge link, disabled badges shown to learners, invented trends: **20/20 caught** (2 initially survived - the XP-key and starting-level guards were only indirectly covered - and got dedicated assertions) |

### M6 — Rule Engine Core: COMPLETE (committed `b38ebfba5`)

Rules are a real, tenant-aware catalog, and `RuleEngine` turns a **synthetic** `NormalizedEvent` into rewards through `RewardEngine`. M6 wires **no** LMS listener: `Event.php` and core dispatchers are untouched. Poll, quiz and challenge learner actions are not connected. There is no production "trigger event" control in the admin.

**Architecture invariants (enforced by `RuleArchitectureTest` and `RewardInvariantTest`).**
- `RuleEngine`:
  - never writes XP, balances or the ledger;
  - never runs SQL itself;
  - knows nothing of HTTP input or Forma classes.
- Every reward is one `RewardRequest::automaticAward(...)` with `IdempotencyKey::forEvent(...)`, so RewardEngine's unique receipt (`processed_events.dedupe_hash`) is the final duplicate protection.
- `src/Events` and `src/Rules` do no I/O.
- No controller, admin handler, view or JS builds events or runs rules. Only `RuleEngine` constructs itself.
- The event vocabulary lives in `Events\EventRegistry` only. No other plugin file hardcodes an event name, with two exceptions:
  - the Challenge Builder's mock catalogue (a later milestone);
  - RewardEngine's own `manual.adjustment` key.
- All rule, receipt and event-log SQL carries `{tenant}`. The tenant comes from the `Db` scope, never from a request.

**Event vocabulary (`EventRegistry`, authoritative).** Each event declares:
- label, icon, category, description and phrase;
- its source (`type`, id field);
- its occurrence policy (`required` / `optional` / `none`);
- whether it is a rule trigger;
- its fields, typed `integer | decimal | boolean | enum | identifier | string` (with required flag, min / max / unit / options, and whether a condition may use it).

The same definition drives three things: event validation, the condition fields and operators the builder offers, and server-side condition validation. Operators per type:

| Type | Operators |
|---|---|
| numbers (integer, decimal) | `equals`, `not_equals`, `gt`, `gte`, `lt`, `lte` |
| boolean | `equals` |
| enum, identifier, string | `equals`, `not_equals` |

There is no `contains`, no OR and no free-form metadata.

| Event | Fields (conditions) | Source / occurrence |
|---|---|---|
| `user.login` | — | `login`; occurrence required (the login session) |
| `course.enrolled` | `course_id` | course; none |
| `course.completed` | `course_id` | course; none |
| `lo.completed` | `lo_id`, `course_id`, `lo_type` (enum: scormorg, tincan, test, poll, item, htmlpage, link, video, faq, glossary) | lo; optional |
| `test.completed` / `test.passed` | `test_id`, `course_id`?, `score` (decimal 0–100 %), `attempt`? | test; optional (attempt) |
| `certificate.earned` | `certificate_id`, `course_id`? | certificate; none |
| `competency.earned` | `competency_id` | competency; none |
| `poll.completed` | `poll_id` | poll; none (plugin service, later) |
| `quiz.completed` / `quiz.passed` | `quiz_id`, `score`, `attempt`, `perfect` (boolean) | quiz; optional (plugin service, later) |
| `challenge.completed` | `challenge_id` | challenge; none (plugin service, later) |
| `manual.adjustment` | — | **not a trigger** (RewardEngine manual requests) |

**NormalizedEvent** (value object, no tenant):
- `create(name, userId, occurredAt, fields, occurrence)` refuses:
  - unknown or non-trigger events, and user ids ≤ 0;
  - unknown or missing required fields;
  - mistyped values (no loose casting; numeric strings only when they match strict patterns; booleans must be real booleans);
  - out-of-range values;
  - enum values outside their options;
  - a bad or forbidden occurrence (`[A-Za-z0-9_.:\-/]{1,120}`).
- `sourceRef` is `<type>:<id>`.
- `identity()` is `name|user|sourceRef|occurrence`, stable across redeliveries of the same LMS occurrence.
- The tenant is always the one `RuleEngine`'s `Db` is scoped to.

**Rules.**
- `Rule` is built from the row: `conditions_json` is re-parsed through the registry. A rule whose stored data no longer parses is skipped with a reason, never run loosely.
- `actions_json` is `{"xp": n, "badge_id": id|null}`. Every rule has **exactly one XP reward** (1 – 1,000,000) plus at most one badge of the tenant.
- `RuleRepository` is tenant-scoped:
  - reads: `all`, `findRule`, `lock` (row lock), `activeForEvent` (active only; priority DESC, id);
  - writes: `insert`, `update`, `setActive`, `delete`, `recordTriggered`;
  - reference counts: `options`, `badgeReferences`, `ledgerReferences`.
- `RuleCatalogService` validates everything server-side (field errors: name, description, event, conditions, rewards, frequency, max_per_learner, cooldown_hours) and audits `rule.created / updated / enabled / disabled / deleted`.

**Condition evaluation (`ConditionEvaluator`).** AND only. Comparison is type-strict: integers with `<=>` on ints, decimals rounded to 6 places, booleans and strings with `===`. A missing field fails the condition. At most 10 conditions per rule.

**Frequencies (server-side; `RuleFrequency::identity`)** give the reward identity `(sourceRef, occurrence)` used in the idempotency key:

| Frequency | Identity | Limits allowed |
|---|---|---|
| `once` | `rule:<id>`, `''` — one reward per learner per rule, ever | — |
| `once_per_course` | `course:<id>`, `''` (skipped when the event has no course; only offered for events with a `course_id` field) | max |
| `once_per_source` | event `sourceRef`, `''` — once per learner per item (replaces the prototype's `once_per_achievement`) | max |
| `once_per_day` | `day`, `Y-m-d` of the event time **in the LMS timezone** (calendar day, not a rolling 24 h) | max |
| `repeatable` | event `sourceRef`, occurrence (or `single`) | max, cooldown |

- `max_per_learner` (1–100,000) is a lifetime cap on this rule's rewards for the learner.
- `cooldown_hours` (0–8,760, repeatable only) measures event time against the last rewarded event time.
- Both are checked **under a row lock on the rule**, from RewardEngine receipts: `processed_events.rule_id`, `user_id` and the new `occurred_at`.

**RuleEngine flow.** `handle(NormalizedEvent, ?rawEvent): RuleExecutionResult`. It refuses to run inside a caller's transaction.
1. The event must be a trigger, and the learner must belong to the tenant; otherwise the result is `rejected`.
2. For each active rule of the event, in priority order:
   - invalid stored rule → `skipped`;
   - conditions not met → `no_match`;
   - no frequency identity → `skipped`.
3. Each eligible rule runs in **its own transaction**:
   - if the rule has limits: lock the rule, re-check it is active, check max and cooldown;
   - grant the badge (`BadgeService::grantAutomatic`), then the XP (`RewardEngine::award`, key `(event, learner, 'rule', frequency sourceRef, rule id, frequency occurrence)` + tenant, description `Rule: <name>`, context: rule name, event identity, frequency, `occurred_at`);
   - the result is `duplicate` when the receipt already exists, otherwise `rewarded` and `times_triggered` / `last_triggered_at` are updated.
4. An exception in one rule marks that rule `failed` (detail to `error_log`) and never undoes another rule.
5. The result carries the overall status (rewarded > failed > duplicate > skipped > no_match; `no_rules` / `rejected`), counts, XP applied and a per-rule list (status, reason, xp, ledger id, badge status).
6. One `event_log` row is written per handled event (payload and result detail).

**Editing and deleting.**
- Edits apply to future events only. The ledger keeps the rule id and the description and context of the time (`Rule: <old name>`). Editing never touches `xp_ledger`, receipts or grants (tested).
- Disabling stops future rewards.
- A rule can be deleted only if it has never rewarded anyone (no ledger row and no receipt) and no badge links it as criteria. Otherwise the menu item is disabled with a hint and the server answers 409 ("Disable it instead").
- A badge that a rule awards cannot be deleted (409). The Badge editor's "Criteria (linked rule)" lists the tenant's real rules.

**Admin Rules page (real data; approved UI unchanged).**
- `GamificationAdmController::rules()`:
  - GET renders `RulePresenter` rows, frequency policies and the builder definition from the registry;
  - POST goes to `Admin\RuleActionHandler` (`RequestGuard::adminWrite()`: POST, signed in, `manage`, CSRF; server-owned keys such as `tenant_id` refused) with ops `save / toggle / delete`, returning the re-rendered rows.
- The Rule Builder offers only the registry's trigger events. Each event offers **only its own condition fields**, and each field only the operators and value control of its type:
  - enum and boolean fields get a select;
  - numbers get a number input with min / max / step;
  - identifiers get a positive ID input;
  - an event without fields disables "Add Condition".
- Changing the event keeps the conditions the new event supports and drops the rest.
- Create, Edit (pre-filled from the stored rule), Duplicate, Enable / Disable and Delete all go through the server.
- Client validation mirrors the server's, and server field errors are shown inline.
- Course / test / item ids are entered as numeric ids for now (no LMS entity pickers yet).

**Event Log UI.** The admin Event Log page is **still the Phase 2 preview**: its view needs learner names and rich payloads, and the real table would stay empty until listeners exist. `RuleEngine` already writes the real `event_log` rows (`EventLogRepository`); the page moves to them with Phase 4.

**Schema (idempotent `install.sql` = `update.sql`).** `processed_events.occurred_at DATETIME NULL`, plus index `gmf_processed_rule_time (rule_id, user_id, occurred_at)`. Both are added to older installs by guarded statements; the upgrade from M4 is tested on all three engines. `RewardRequest::withOccurredAt()` carries the event time into the receipt.

**Mock data removed.** `GamificationMockData::rules`, `ruleFrequencyPolicies`, `ruleBuilderDefinition` and `ruleBuilderConfig`. The Challenge Builder's event list moved to a private `challengeEventCatalogue()` (challenges are a later milestone). Still mock:
- the Overview "Most triggered rules" widget (it applies the mock period multiplier);
- the Event Log page;
- the Challenge Builder's events.

**Forma event mapping for Phase 4 (verified in the code, nothing wired).**

| Normalized event | Forma source | Notes for the listener |
|---|---|---|
| `user.login` | `core.user.logged_in` (`lib.authenticationmanager.php`) | No login id: occurrence = login time to the second |
| `course.enrolled` | `lms.course_user.created` (`lib.subscribe.php`) | |
| `course.completed` | `lms.course_user.updated` when the new status is completed (`updateUserStatusInCourse`) | Filter on the status transition |
| `lo.completed` | `lms.lo_user.updated` (`track.object.php`, SCORM `soaplms.php`) | Completed / passed statuses only |
| `test.completed` / `test.passed` | `lms.test.complete` (`modules/test/do.test.php`) | "Passed" = score ≥ the test's `point_required`; occurrence = attempt |
| `certificate.earned` | `lms.certificate_user.assigned` + `core.tiga.certificate_issued` (`lib.certificate.php`) | Deduplicate the two (same identity) |
| `competency.earned` | `core.competence_user.assigned` (`CompetencesAdm.php`) | One call can list several users: one event each |
| `poll.*`, `quiz.*`, `challenge.completed` | Plugin services (Phases 5–6) | Only after server-side vote / attempt integrity |

The class-based `CourseCompletedEvent` / `LoggedInEvent` exist in core but are never dispatched. `LoStatusUpdate` is dispatched only in commented-out code. Listeners must use the string events above.

**Tests and results** (PHPUnit 10.5; `tests/run-matrix.sh`).

| Run | Result |
|---|---|
| Unit | **211/211 pass** (+ NormalizedEvent 5, ConditionEvaluator 6, RuleFrequency 5 test methods with data providers, RuleArchitecture 6) |
| MySQL 8.0, full suite | **521 tests pass** (371 run, 150 skipped = the SQL Server classes), 3,620 assertions |
| MariaDB 10.11, MySQL-driver suites | **150/150 pass** |
| SQL Server 2022, MSSQL-driver suites | **150/150 pass** |
| New per engine | RuleEngine integration 14: registry validation, CRUD for Cloud and Enterprise (NULL) tenants, badge options and delete refusals, ledger / log / receipt details, conditions / inactive / no rules, two rules and redelivery, every frequency boundary on frozen times (including the calendar day in a non-UTC LMS timezone), badge reward, tenant isolation, history safety on edit / disable / delete, failure isolation, in-transaction refusal, concurrency. Handler security matrix + Rules page. |
| Concurrency (separate processes) | 20 simultaneous deliveries of one occurrence to two rules → exactly 2 rewards; 10 distinct occurrences on a max-3 rule → 3 rewarded, 7 skipped; daily rule → 1. Repeated 5 × 3 engines: all pass |
| Mutations (20) | Tenant scope, unknown / non-trigger event, builder accepting non-triggers, arbitrary condition field, unknown event fields, loose integer and string comparison, OR instead of AND, frequency skipped, day boundary in UTC, max off by one, cooldown ignored, idempotency disabled, RewardEngine bypassed, unsafe delete (history, badge link), edit rewriting the ledger, rule lock removed, disabled rules running, learner outside the tenant: **20/20 caught**. One first version survived (the unknown-event check alone is shadowed by the trigger check, an equivalent mutant); removing both checks is caught. |
| Browser (harness) | **48/48 checks, no JavaScript errors**, and the M5 suite still passes 55/55. Covered: empty state; registry-driven event list; per-event fields and per-type operators / controls; condition pruning on event change; client validation (name, unselected enum, out-of-range score); create (XP, XP + badge); forged `tenant_id` and forged conditions / XP / frequency refused; edit pre-fill and save; synthetic events via the harness seeder (rewarded +150, redelivery duplicate, 79.99 < 80 no match, once-per-course XP + badge once, other tenant `no_rules`, disabled rule `no_rules`); ledger / balances / event log verified in the database; times / last triggered; rewarded rule not deletable (UI + 409); duplicate and delete of an unused rule; toggle and persistence; Badge editor lists the real rules; awarded badge not deletable; tenant isolation; no horizontal scroll at 390 px. |

**Deviations from the prototype / plan.**
- `once_per_achievement` is replaced by `once_per_source` ("once per learner per item").
- ~~A rule must award XP.~~ **Superseded by the approved M6 follow-up:** a rule awards XP, a badge, or both (neither is invalid). The rule's execution record (`processed_events`, `source_type = 'rule_run'`) is the authority for idempotency, max per learner and cooldown; no 0-XP ledger row is ever written.
- `contains` and free-text course names are not offered; conditions use typed ids.
- Weekly / monthly frequencies do not exist (not in the approved UI).
- The Event Log page stays the preview (moved to real data in Phase 4A).
- The mock `quiz.perfect`, `streak.day` and `learning_object.completed` events are replaced by `quiz.passed` + `perfect`, a future streak service, and `lo.completed`.

**Blockers / prerequisites for Phase 4 (event integration).**
- Listener registration in `Event.php` needs approval (M6 wires none).
- Poll / quiz / challenge events stay disconnected until their server-side integrity exists (Phases 5–6).
- Course / test / certificate pickers for conditions need tenant-aware LMS lookups.
- The Event Log page needs learner-name joins.
- `competency.earned` fan-out per user.
- Test pass computation (`point_required`) must be done in the listener.

### Installation, upgrade and recovery (installer fix, after M6): RESOLVED (committed `84f422442`)

**Resolved (2026-09-30).** Committed and pushed as `84f422442`. After deployment the plugin was installed successfully through the real Forma Plugin Manager on the development LMS, so the installation blocker is closed; the old failed-install database was not investigated further (no new schema problem appeared). A final check on the locally verified Forma instance: `tools/schema.php check` reports all 26 tables compatible, `verify()` reports nothing, the recorded marker equals this version's fingerprint and the guard is ready. The installer / schema suites pass on MySQL, MariaDB and SQL Server.

**What failed.** A real MySQL install from the Plugin Manager reported, among other errors:
- FK "incompatible" errors for `user_state.level_id`, `user_badges.badge_id`, `user_achievements.achievement_id`, `poll_response_options.response_id` and `quiz_answers.attempt_id`;
- `Unknown column 'setting_value'` and `Unknown column 'level_number'`;
- `Key column 'tenant_uq' doesn't exist`;
- four `user_badges doesn't exist` errors.

Reproduced exactly with Forma's real `PluginmanagerAdm::installPlugin()` (the M6 plugin) over a database that already held `learning_gamification_*` tables from another schema (`tests/Schema/fixtures/legacy`).

**Root cause.**
1. The canonical schema has no FK type mismatch. All 15 FK pairs are exact matches on all three engines (now asserted from the database catalog). The failing parents (levels, badges, achievements, poll_responses, quiz_attempts) already existed with another id type (e.g. `BIGINT UNSIGNED`). `CREATE TABLE IF NOT EXISTS` kept them, so every child FK to them failed.
2. The existing settings / levels tables came from another schema, so the seeds failed:
   - settings has no `setting_value`;
   - levels has no `level_number`, and no `tenant_uq`, which the M5 guarded unique index `(tenant_uq, min_xp)` needs.

   No version of this plugin ever created those structures: `setting_value` and `level_number` have existed since M1 (`ce840eea6`), and no branch of either repository contains another `learning_gamification_*` schema. The tables must come from an earlier prototype or manual work in that database.
3. `PluginmanagerAdm::importSqlFile()` runs every statement even after one fails, so each failure cascaded (`user_badges doesn't exist` ×4). The plugin was left half-installed: 21 of 26 tables, with its `core_plugin` row.

**Convention (unchanged, now enforced).**
- Signed `INT` ids for definitions and per-learner rows.
- Signed `BIGINT` ids for the high-volume append tables: xp_ledger, processed_events, event_log, notifications, audit_log, streak_log, leaderboard_cache, quiz_answers.
- Every FK column has exactly its parent's type; never `UNSIGNED`.
- The same widths on MySQL and SQL Server.

**How install / update work now.**
- `db/<driver>/install.sql` and `update.sql` execute nothing.
- The schema is `db/<driver>/schema.sql`, generated with `src/Install/CanonicalSchema.php` by `tools/gen-schema.py` from one spec. The statements are byte-identical to the M6 install.sql.
- `Plugin::install()` / `Plugin::update()` run `src/Install/SchemaInstaller`:
  1. **Pre-check.** Every `learning_gamification_*` table that already exists must be a version of this schema: same column types (signed `INT` / `BIGINT`), every column except those later versions add (`user_badges.grant_seq`, `grant_key`; `processed_events.occurred_at`), and on MySQL `tenant_uq`. Otherwise nothing runs, and the Plugin Manager shows one line per table with its differences.
  2. **Statements.** Split exactly like the core importer, sent through Forma's driver, stopping at the first failure.
  3. **Verification.** Every table, column, type, FK and index exists; the six Enterprise settings and a starting level are seeded.
- On any failure `install()` returns false, so the Plugin Manager reports failure. Routes, menus and roles are registered only after the schema is in place.
- `Plugin::activate()` refuses (with the reason) when the schema is incomplete.

**Runtime invariant: no operation on an unverified schema.** No Gamification controller, repository, service, listener, scheduled process or learner page may operate when the installed schema has not passed verification for this plugin version.
- *Marker.* After a successful install / update / activation check, SchemaInstaller records the fingerprint of the schema statements as the internal Enterprise settings row `_schema_verified` (not a setting, never shown or posted; same convention as `_legacy_migrated`).
- *Guard.* `SchemaGuard` compares the marker with the fingerprint of the installed `schema.sql`: one indexed query, cached per request, no introspection.
- *Enforcement.* `Db::current()` is the only way runtime code obtains the database, so it throws `SchemaNotReadyException` when the guard fails. The admin and learner controllers check the guard first and answer HTTP 503 with a clear message (the learner sees a neutral one).
- *Blocked cases:*
  - a failed or partial install;
  - a foreign schema;
  - plugin files deployed with a changed schema before the Plugin Manager "update" ran.
- *Enforced by* `SchemaGuardArchitectureTest` (no other path to the database; controllers check first; install / update / activate verify) and by the guard behaviour tests on all three engines.
- *Verified in the real LMS:* a failed install that Forma marked active (see below) answers 503 on every Gamification page and writes nothing. After recovery the pages work again.

**Known Forma limitation (not patched in core).** `PluginmanagerAdm::installPlugin()` inserts the plugin's `core_plugin` row before calling `Plugin::install()` and keeps it when installation fails. `setupPlugin()` sets `active = 1` even when `Plugin::activate()` returns false. The plugin compensates without core changes:
- install / activate report the failure and its reason;
- the runtime guard refuses all operation until the schema is verified.

The recovery is always: uninstall (removes the row; data is kept), fix the cause, install.

**Inspecting an existing database.** Run `php plugins/Gamification/tools/schema.php describe` from the LMS root. It is read-only and prints:
- every `learning_gamification_*` table with its row count, verdict and differences;
- its definition (`SHOW CREATE TABLE` on MySQL / MariaDB, the column list on SQL Server) and up to 5 sample rows;
- the plugin's Plugin Manager row and the recorded schema marker;
- the quarantine plan.

`quarantine` without `--confirm` prints the exact renames (row counts, generated names, tables left untouched) and changes nothing.

**Fresh install / upgrade / reinstall.**
- An empty database gets all 26 tables, 15 FKs, all indexes, 6 settings and 5 levels.
- An earlier version of this plugin (M1–M4 share one schema; M5) is upgraded in place with its data kept.
- Uninstall keeps all data (M0 decision 4). A reinstall or a later update is a no-op for existing data: admin changes and seeds are not overwritten.

**Recovery.**
- *A foreign / legacy schema (the failed real install).* Run `php plugins/Gamification/tools/schema.php check` from the LMS root. It lists every Gamification table with its row count and differences and changes nothing. On a database where that data is not needed, run `php plugins/Gamification/tools/schema.php quarantine --confirm`. It renames (never drops) each incompatible table to `gmf_legacy_<yyyymmddhhmmss>_<name>`, keeping its data for inspection, a manual migration, or a later drop by a DBA. Then, in the Plugin Manager: Uninstall (the failed attempt left a `core_plugin` row), then Install.
- *A genuinely older plugin schema.* No action needed: install / update upgrade it.
- *An interrupted install.* Uninstall and install again. Whatever exists is this schema, so the installer continues and completes it.
- *Data in the legacy tables that must be kept.* It needs a mapping written from the real structure (`SHOW CREATE TABLE` of each quarantined table); none can be guessed.

**Verification.**
- **Tests (PHPUnit, 3 engines):**
  - catalog-level FK test (type-identical, none `UNSIGNED`) and cross-driver width and FK test;
  - canonical model vs. schema files;
  - fresh install, idempotent re-runs, uninstall / reinstall;
  - upgrades from M1–M4 and M5;
  - foreign schema refused before any statement, then quarantine → install with the old data still readable;
  - quarantine input guard; interrupted-install completion; stop at the first failing statement;
  - `verify()` reports a missing FK / index / seed, and a second run reports failure rather than success;
  - `INT` vs `INT UNSIGNED` is refused.
- **Matrix:** MySQL 8.0 (549 tests, 161 SQL Server-only skipped), MariaDB 10.11 (161) and SQL Server 2022 (161, one MySQL-only signedness test skipped): all pass.
- **Installer and guard mutations:** 16/16 caught, each by named failing tests against a clean baseline. The 10 installer defects, plus 6 guard defects: `Db::current()` without the guard, a marker trusted without matching this version, a marker recorded after failed verification, either controller not checking, and a service opening its own connection.
- **Real Forma (MySQL 8, PHP 8.1, unmodified LMS code on a local database):**
  - `PluginmanagerAdm::installPlugin()` / `uninstallPlugin()` / `updatePlugin()` / `setupPlugin()`: the M6 plugin reproduces the reported errors; the fixed plugin refuses cleanly, recovers through `schema.php`, and installs (26 tables, 15 FKs, seeds, 2 requests, 2 roles, 2 menus);
  - uninstall → reinstall keeps data; update and activation succeed;
  - after login, Overview, Settings, Levels, Badges, Achievements, Rules and the learner Hub render with no PHP / SQL / JS errors.
- **Local-only workarounds (not committed; core issues):**
  - PHP 8.1: the vendored Twig does not run on PHP 8.4;
  - the core base schema was built from Forma's first 14 migrations: a fresh core database cannot be built from this repository's migrations (MySQL 8 reserved words and T-SQL in 42 of 83; the `db/installation` scripts named in `Docs/installation.md` are not in the repository);
  - an administrator was created with the installer's own statements, and `DISABLE_2FA` / the privacy-policy settings were used for the test user.

  The same limit leaves the Plugin Manager path on SQL Server unverified; the installer itself is tested on SQL Server.

### Phase 4A — Real LMS event integration: COMPLETE (approved 2026-10-02)

**Approved decisions.**
1. `lms.certificate_user.assigned` is the authoritative Gamification certificate source. `core.tiga.certificate_issued` is an equivalent twin source: it fires at the same two `lib.certificate.php` sites for the same assignment. It stays **unregistered**; the adapter maps it to the same occurrence only so that equivalence is tested.
2. **No persistent outbox in this phase.**
   - Direct processing at the Forma dispatch is the normal path.
   - Deferral happens only while Forma owns an active database transaction on the shared connection.
   - The deferred queue is in memory and best effort: if the process is terminated, a deferred event can be lost.
   - The bridge is **not** guaranteed delivery. A persistent outbox with retry processing is a production-hardening candidate (Phase 4B assesses it).


**Pipeline.** `Event.php` registers one thin listener per Forma event, each calling `FormaEventBridge::receive()`:

```
Forma event (Events::trigger, Symfony GenericEvent)
  → FormaEventBridge      never throws; adapter capture; TenantScope of the request
  → adapter capture()     payload only, no database: scalars per learner, or nothing
  → LmsEventDispatcher    one request-local FIFO (DeferredEventQueue)
       direct    — no transaction open on the LMS connection (the normal case)
       deferred  — a transaction is open (bulk enrolment paths): next safe event, or end of request
  → adapter normalize()   reads the PERSISTED Forma state (LmsSourceRepository, read-only)
  → NormalizedEvent       deterministic occurrence identity
  → RuleEngine            → RewardEngine / BadgeService → ledger, grants, execution record, event_log
```

Adapters (`src/Integration/Forma/`) only build `NormalizedEvent`s. They never touch RuleEngine, RewardEngine, BadgeService, the ledger, balances, rules, SQL, request input or the tenant. `LmsEventDispatcher` is the only caller of `RuleEngine::handle()`; the bridge is the only place that wires it (and the only `register_shutdown_function`). `LmsIntegrationArchitectureTest` enforces this.

**Connected events.**

| Normalized | Forma event (source) | Captured when | Normalized from (persisted) | Occurrence |
|---|---|---|---|---|
| `user.login` | `core.user.logged_in` (`lib.authenticationmanager.php` `login()`, after `saveUser()`) | not anonymous, no second factor pending | `core_user.lastenter` | `login:<YmdHis>` |
| `course.enrolled` | `lms.course_user.created` (`lib.subscribe.php` `subscribeUserToCourse()`) | level 3 (student), not waiting | `learning_courseuser` row: level 3, not waiting, course exists | `enrolled:<date_inscr>` |
| `course.completed` | `lms.course_user.updated` (`lib.stats.php` / `lib.subscribe.php`) | `new_data.status` = 2 and, where reported, previous status ≠ 2; `id_user` lists fan out | row status 2 | `completed:<date_complete>` (empty when none) |
| `lo.completed` | `lms.lo_user.created` + `lms.lo_user.updated` (`Track_Object::createTrack()` / `update()`) | `course_lo`, status `completed` / `passed` | `learning_commontrack` row (same learner / LO, completion status) + `learning_organization` course | `track:<idTrack>` |
| `test.completed` / `test.passed` | `lms.test.complete` (`do.test.php`) | test object + learner | latest ENDED `learning_testtrack` attempt + `learning_test` pass mark | `track:<idTrack>:attempt:<n>` |
| `certificate.earned` | `lms.certificate_user.assigned` (`lib.certificate.php`) | issue date present | `learning_certificate_assign` (course) or `learning_aggregated_cert_assign` (course path) | `course:<id>` / `association:<id>` |
| `competency.earned` | `core.competence_user.assigned` (`CompetencesAdm::assignCompetenceUsers()`) | one capture per learner with score > 0 | `learning_competence_user` row, score > 0 | none (once per learner and competency) |

Still disconnected: `poll.completed`, `quiz.completed`, `quiz.passed`, `challenge.completed` (Phases 5–6). `manual.adjustment` is not a trigger.

**Transaction findings (why most events run directly).** Classification per event: (A) fires outside a database transaction, (B) inside one before commit, (C) after the reported persistence.

- `core.user.logged_in`: A + C (`lastenter` written by autocommit before the trigger).
- `lms.course_user.created`: C, and **B** in `SubscriptionAlmsController` (bulk subscribe), `CourseSubscriptionService`, `EnrollrulesAlms` and course paths (`lib.coursepath.php`), which wrap `subscribeUser()` in `start_transaction` / `commit`. Elsewhere A.
- `lms.course_user.updated`, `lms.lo_user.created` / `.updated`, `lms.certificate_user.assigned`, `core.competence_user.assigned`: A + C.
- `lms.test.complete`: A, but the first dispatch of an attempt fires **before** the attempt is saved (the row still says `doing`). The adapter only resolves ENDED attempts, so that dispatch yields nothing; the later dispatch after `updateTrack()` yields the attempt.

So events are processed **at dispatch** unless `Db::connectionInTransaction()` says the LMS connection has a transaction open. It checks `@@TRANCOUNT` on SQL Server and `@@in_transaction` on MariaDB. MySQL has no such variable: re-declaring the session's isolation level is refused (error 1568) inside a transaction. Only then is the event queued. Normalization happens when the event is processed, so a deferred event reads committed data, and a rolled-back enrolment yields nothing.

**End of request.** `Boot::finalize()` closes Forma's connection *before* PHP runs shutdown functions. The dispatcher's single shutdown function therefore calls `Db::reopenLmsConnection()`:
- It reconnects Forma's own `DbConn` singleton through its own driver `connect()`, using Forma's `db_*` configuration. That is the call `DbConn::getConnection()` makes at boot, and it re-applies Forma's charset, `sql_mode` and timezone. There is no second connection architecture.
- It verifies the database name (`DATABASE()` / `DB_NAME()`).
- It resets the plugin's transaction bookkeeping. A closed connection holds no transaction, and READ COMMITTED is applied per plugin transaction as always.
- It closes the connection again afterwards.

If a transaction is still open at shutdown (the request died between `start_transaction` and `commit`), nothing is processed: the events are dropped and logged, never joined.

**Delivery guarantees (honest limits).** The deferred queue is **in memory and best effort**.
- Covered: normal ends, `exit` / redirects, uncaught exceptions and PHP fatal errors after the commit (shutdown functions still run).
- Lost: a process that is killed, or that crashes before shutdown functions run.
- Dropped: an LMS transaction that never commits.

Guaranteed post-commit delivery would need a persistent outbox written in the LMS transaction. That is a **future hardening item**, not part of Phase 4A. Events processed directly (the normal case) are not affected.

**Duplicates and order.** The bridge merges nothing. One FIFO keeps insertion order across direct and deferred events. Within one request, an identity RuleEngine already handled is not handed to it again (the trivially same answer). Across requests, reloads and concurrent deliveries, the NormalizedEvent identity is the only protection: RuleEngine → RewardEngine receipt / BadgeService grant → unique execution record.

**Course completion.** `course.completed` is not emitted because a row "is completed". It is emitted only when the update set status 2 and, where Forma reports it, the previous status was not 2, and then only if the persisted row is completed. The occurrence is the persisted completion date. Every later update of the same completion resolves to the same identity; a genuine re-completion after a reset has a new date. No previous status is inferred where Forma does not send one.

**LO completion.** Forma's own completion definition is used: `completed` / `passed` (`_setCourseCompleted`, the SCORM runtime). A first visit that completes at once (link, FAQ, glossary, file, HTML page) creates the tracking row as completed, which fires `lms.lo_user.created`, so both events are mapped. `old_data.status` in `update()` is unusable: it always equals the new status, because `get_class()` is a string and the re-read never happens. `lo_type` is set only for registry types; unfamiliar types still emit.

**Tests.** `score` is set only for percentage tests. `test.passed` comes only from the saved attempt: `score_status = 'passed'`, or `'valid'` with score ≥ `point_required`. `not_checked`, `not_passed`, a missing pass mark or a missing score give `test.completed` only.

**Certificates.** `lms.certificate_user.assigned` and Tiga's `core.tiga.certificate_issued` fire at the same two sites for the same assignment. The adapter maps both to the same occurrence (proven by a test delivering both: one execution). Only the `lms.*` event is registered; `core.tiga.*` is Tiga's namespace.

**Tenant.** The TenantScope is resolved by `TenantScope::current()` when the Forma event fires, never from request input, and carried with the queued event. It is not re-resolved at shutdown. RuleEngine rejects learners outside it (fail closed): for example, a main-instance administrator acting on a tenant's learner gets `rejected`, not a cross-tenant reward. LMS course / tracking tables have no tenant column; the learner's `core_user` tenant decides.

**Event Log / Overview.**
- The Event Log page shows the tenant's last 500 `event_log` rows (`EventLogPresenter`), with names from `core_user` (`LearnerRepository::profiles`). Result statuses: Granted, Already rewarded, Skipped, Conditions not met, No matching rule, Failed, Rejected. Rewards include `+N XP` and the badge (the summary now marks a granted badge).
- Overview "Most triggered rules" = rules by `times_triggered` (successful executions only).

**Also fixed while integrating.** The restored M6 follow-up read `@@TRANCOUNT` / `@@in_transaction` through `compile()`, whose template rules forbid `@@`. Every plugin transaction failed on SQL Server (5 `MssqlDbTest` errors). They now go through a fixed, allow-listed `serverVariable()`. MariaDB is detected once from `@@version`, so MySQL never runs a failing query.

**Coverage gaps (no Forma event, documented, not patched).** *Closed or re-assessed in Phase 4B (below): enrolment paths, OTP, correction and competencies.*
- Enrolments that INSERT `learning_courseuser` directly (catalogue self-enrolment, e-commerce, editions, imports).
- Sign-ins completed after an OTP second factor.
- Manual test correction (`not_checked` → `valid`).
- `assignCourseCompetencesToUser` (course-completion competences).
- Attempts ended with `show_review` posted until the test page is reopened.

**Verification (2026-10-01).**

| Check | Result |
|---|---|
| Matrix (`run-matrix.sh`) | MySQL 8.0: 599 tests OK (184 SQL Server tests skipped). MariaDB 10.11: 184 OK. SQL Server 2022: 184 OK (1 known skip). |
| Phase 4A suite (`LmsEventIntegrationTestCase`, per engine) | 19 tests: every event (valid, wrong status, unknown learner, other tenant, stable identity, redelivery); deferral and order; rollback; open transaction never joined; end-of-request reopen with the captured tenant; reopen safety (no leaked transaction, READ COMMITTED, wrong database refused); failure isolation; certificate twin events → one execution; 20-learner competency fan-out; badge-only through the LMS path; Event Log / most triggered; Forma's real `lib/lib.events.php` + `Event.php`. |
| Concurrency | 4 simultaneous deliveries of the same `course.completed` / `test.completed` / `certificate.earned`: exactly one reward each; repeated 3 × 3 engines, all pass. |
| Mutations | 27/27 caught. The 10 required ones (request tenant, completion rewarded twice, LO progress as completion, pass boundary, certificate duplicate, competency batch → one learner, listener awards XP, bypasses RuleEngine, exception reaches the LMS, event log without tenant scope) plus deferral, order, reopen, MySQL transaction detection, Tiga registration, 2FA, waiting enrolment, unsaved attempt, badge marker. |
| Unit / architecture | 222 tests, including `LmsIntegrationArchitectureTest` and `DbReopenTest` |
| Browser harness | M5 55/55 and M6 48/48 (harness setup moved to `schema.sql` + the guard marker); badge-only rule created in the builder, "no reward" refused; no JavaScript errors |
| Local real Forma (unmodified core, plugin installed through the Plugin Manager) | See the Phase 4A report: real login form, bulk enrolment in Forma's own transaction (deferred, flushed after `Boot::finalize()`), `saveTrackStatusChange`, link LO, test end, certificate generation, competency assignment. Event Log / Overview checked in the browser. |

**Known Forma behaviour.** Forma writes some dates with MySQL `NOW()` (database timezone) and others with PHP `date()` (PHP timezone). With `set_mysql_tz` off, those event times can differ by the timezone offset (seen locally: 1 h).

### Phase 4B — Event coverage & reliability hardening: COMPLETE (approved 2026-10-02)

**Committed:** `2932fde71` ("feat(gamification): harden LMS event coverage"), pushed to `feat/gamification-rebuild`.

**Decisions at approval.** Mobile REST / API authentication does not count as `user.login` (below). A persistent outbox is built before the Poll / Quiz / Challenge runtimes (Phase 4C). The pre-existing Forma bugs below stay documented and unfixed.

Phase 4B closes the coverage gaps listed at the end of Phase 4A. It does so by making Forma raise its own domain events consistently, not by adding Gamification-specific hooks. Poll, quiz and challenge runtimes remain disconnected. There is no Rules expansion and no UI redesign.

#### Coverage matrix (every write path, not only `Events::trigger`)

Each path was traced by searching for the underlying writes: the INSERTs and UPDATEs on `learning_courseuser`, `learning_commontrack`, `learning_testtrack`, `learning_certificate_assign` / `learning_aggregated_cert_assign`, `learning_competence_user` and `core_user.lastenter`.

**`course.enrolled`**

| Workflow | Write | Before 4B | After 4B |
|---|---|---|---|
| Subscription admin (single, bulk, CSV), editions / classrooms, catalogue self-enrolment, cart (waiting), API `api.course` subscribe, pre-assessment | `CourseSubscribe_Manager::subscribeUserToCourse` | `lms.course_user.created` | unchanged |
| Course paths (`coursepath.php`, catalogue course path), enrolment rules (inside a core transaction) | `CourseSubscribe_Management::multipleSubscribe` → `subscribeUsers` | none | C1 |
| Self-registration codes, course auto-registration codes, API `api.course` (`subscribeUser`), `lib.course` | `CourseSubscribe_Management::subscribeUser` → `subscribeUsers` | none | C1 |
| Assessment rules | `CourseSubscribe_Management::multipleUserSubscribe` | none | C1 |
| Connector import (`connector.formacourseuser`) | `subscribeUserWithConnection` | none | C1 |
| Legacy catalogue block | `CourseSubscribe_Management::subscribeToCourse` | none | C1 (method fatals before the write; pre-existing bug) |
| Legacy catalogue module (`coursecatalogue.php` function `subscribeToCourse`) | direct INSERT ×2 | none | C2 |
| Course admin auto-registration (level 7, not a learner) | direct INSERT | none | C2 (consistency; the adapter ignores level ≠ 3) |
| Edition users (`subscribeEditionUsers`) | INSERT | none | C1 (consistency; no live caller) |
| Waiting-list approval (`SubscriptionAlmsController::approveusers`) | UPDATE `waiting = 0` | `lms.course_user.approved` **before** the UPDATE | C3: raised after the UPDATE succeeds |
| E-commerce activation (`TransactionAlms::saveTransaction`: PayPal IPN, admin) | UPDATE `waiting = 0` | none | C4: `lms.course_user.approved` |
| Overbooking promotion, deleted-user restore, `updateForNewDateSubscribe` | UPDATE / restore | none | not an enrolment (documented) |
| Legacy `lib.transaction` / `lib.ecom_product` | INSERT / UPDATE | none | dead code: no callers (documented) |

**Other events**

| Event | Writers | Status |
|---|---|---|
| `course.completed` | Every status-2 write goes through `saveTrackStatusChange` (LO auto-completion, organization, classroom attendance, admin stats) or `updateUserStatusInCourse` (admin bulk), and both raise `lms.course_user.updated`. The connector's completion import is commented out in Forma. | covered, no change |
| `lo.completed` | Only `Track_Object::createTrack` / `update`, which every LO family uses (test, SCORM, file, HTML page, link, FAQ, glossary, poll, admin status change). Other UPDATEs touch dates only. | covered, no change |
| `test.completed` / `test.passed` | Learner attempt end: `do.test.php` (`lms.test.complete`). Teacher corrections: `TestManagement::saveTestUsersScores` / `roundTestScore` → `Track_Test::update` → `lms.lo_user.updated` (object type `test`). | corrections were a gap; now an adapter change (no core change) |
| `certificate.earned` | `lib.certificate.php` `send_certificate` and template generation, each raising `lms.certificate_user.assigned` (plus the Tiga twin). `releaseNewCertificate` is an eligibility row, not an issue. | covered, no change |
| `competency.earned` | `CompetencesAdm::assignCompetenceUsers`, used by admin, import, assessment rules and `assignCourseCompetencesToUser` for a NEW competency. `addScoreToUsers` / `updateCompetenceUser` only change an existing relationship's score. Phase 4A's "course-completion competences gap" was wrong. | covered, no change |
| `user.login` | Password / social (`AuthenticationManager::login`), OTP verification, token SSO | OTP and SSO were gaps: C6, C7, C8 |

**Login paths not counted, by decision:**
- REST token authentication on every request: re-validation, not a sign-in.
- API `authenticateUserById`: impersonation during LO operations.
- Kerberos auto-authentication: it runs at `BOOT_USER`, before plugin listeners register at `BOOT_HOOKS`. This is a known gap.
- Mobile REST / API authentication (token validation, token refresh, API request authentication): **does not count as `user.login`** (decided 2026-10-02). `user.login` means a genuine interactive, successful LMS authentication: a password login, a completed OTP authentication, or an SSO login that establishes a new authenticated session. Rewarding mobile logins would first need an explicit definition of a genuine mobile session; token validation is never rewarded.

#### Forma core event changes (register)

All changes are generic Forma events. No core file names Gamification, and `CoreEventContractTest` enforces this.

| # | File / method | Event | Reason | Payload | Listener impact | Tests |
|---|---|---|---|---|---|---|
| C1 | `appLms/lib/lib.subscribe.php`: new `CourseSubscribe_Manager::triggerCourseUserCreated()`, called after each successful INSERT in `CourseSubscribe_Management::multipleUserSubscribe`, `subscribeUsers`, `subscribeEditionUsers`, `subscribeUserWithConnection`, `subscribeToCourse` (2 INSERTs) | `lms.course_user.created` | These paths inserted enrolments silently: course paths, enrolment rules, codes, API, assessment rules, import. | Same keys as `subscribeUserToCourse`: `id_user, id_course, level, waiting, date_begin_validity, date_expire_validity` | Existing `lms.course_user.created` listeners now also see these enrolments, once per INSERT and never for an existing row. No listener outside Gamification in the repo. | `CoreEventContractTest::testEveryCourseUserInsertRaisesTheCreatedEvent`, `testTheCreatedPayloadIsTheCanonicalOne`; real LMS (rules, code, assessment, import) |
| C2 | `appLms/modules/coursecatalogue/coursecatalogue.php` function `subscribeToCourse` (2 INSERTs); `appLms/admin/models/CourseAlms.php::autoUserRegister` | `lms.course_user.created` | Direct INSERTs | as C1 | as C1 | same; real LMS (legacy module) |
| C3 | `appLms/admin/controllers/SubscriptionAlmsController.php::approveusers` | `lms.course_user.approved` (moved) | It fired before the UPDATE, so a listener read a still-waiting row (or a failed approval). | unchanged (`id_user, id_course, approved_by`) | Listeners now observe the persisted approval. Forma's own notifications are unaffected. | `testApprovalIsAnnouncedAfterItIsSaved`; browser approval |
| C4 | `appLms/admin/models/TransactionAlms.php::saveTransaction` | `lms.course_user.approved` (new) | Paid activation turned a waiting enrolment active without any event. | `id_user, id_course, approved_by` | `approved` listeners now also see e-commerce activations. | same; real LMS (cart → activation) |
| C6 | `appCore/controllers/HomepageAdmController.php::validateotp` (setup and validate success branches) | `core.user.logged_in` | The sign-in completes only when the OTP is verified. Before, OTP users never produced a complete sign-in event. | `user, authenticated => true, method => 'otp'` | One event per verified OTP. Failed / resend / cancel branches raise nothing. | `testOneSignInEventPerCompleteAuthentication`; browser OTP |
| C7 | `HomepageAdmController::sso` | `core.user.logged_in` | Token SSO created a session without any event. | `user, authenticated => true, method => 'sso'` | Raised only when no user was signed in before the token was validated, so re-validation in a live session is not a sign-in. | same; browser SSO (first and second) |
| C8 | `lib/lib.authenticationmanager.php::login` | `core.user.logged_in` (payload extended) | Listeners could not tell a complete sign-in from one still waiting for its second factor. `required2FA()` stays true even after OTP. | adds `authenticated => !required2FA()` and `method` (plugin name or `'password'`) | Additive keys. Existing listeners are unaffected. | same; `LmsEventIntegrationTestCase::testOnlyCompleteAuthenticationIsASignIn` |

The canonical sign-in payload is `['user' => FormaUser, 'authenticated' => bool, 'method' => string]`. The Gamification login adapter honours `authenticated === true` when present, and otherwise falls back to `!required2FA()`.

#### Decisions

- **Waiting enrolment.** A subscription created while waiting is not an enrolment. `lms.course_user.approved` is resolved from the persisted row and must be level 3 and not waiting. The occurrence `enrolled:<date_inscr>` is the same for creation and approval, and e-commerce activation keeps `date_inscr`, so a learner is enrolled once.
- **Manual test correction.** A correction is neither a new attempt nor a new completion. On `lms.lo_user.updated` for a `test` object with status `passed`, the adapter re-reads the corrected testtrack row:
  - It emits `test.passed` only, with the **same** identity `track:<id>:attempt:<n>`, and only when the corrected attempt now passes.
  - `test.completed` is never emitted again.
  - Saving the same correction again is a duplicate.
  - The pass decision uses Forma's **effective score** `score + bonus_score`, which is how `lib.test.php` and the reports compute it (Phase 4A ignored `bonus_score`).
  - A manual question review (`saveManualUserReport`) keeps `not_checked`, so it is not a pass.
- **Certificates.** `lms.certificate_user.assigned` stays canonical. `core.tiga.certificate_issued` stays unregistered (an equivalent twin source).
- **Timestamps.**
  - `NormalizedEvent.occurredAt` is the moment of dispatch (`observedAt`), taken by the bridge's injectable clock in UTC.
  - RuleEngine converts it to the LMS timezone for day boundaries (once-per-day login, cooldown), the ledger and `event_log`. This is DST-aware.
  - Persisted Forma dates (`date_inscr`, `date_complete`, `lastenter`, `on_date`…) are used **only for identity**, verbatim: `Payload::stamp` keeps the digits, with no timezone conversion.
  - Reason: Forma mixes PHP `date()` with database `NOW()`, which differ when `set_mysql_tz` is off. Converting them would change identities between requests or servers.
  - For deferred events, `observedAt` is the time of the Forma dispatch, not the time of the flush.
  - Test: `testTimestampsAreTheApplicationClockInTheLmsTimezoneAndIdentitiesAreVerbatim` covers Europe/Rome across the 29 March 2026 DST change, a DB timestamp, a PHP timestamp and once-per-day.
- **Event Log duplicates.** Every processing attempt stays in `event_log`, and nothing is deleted.
  - The page collapses repeated "Already rewarded" deliveries of one occurrence (same event, learner, source and occurrence) onto the newest row.
  - That row's note reads "Already rewarded - delivered N times since …", and its raw data carries `duplicate_deliveries` / `first_delivery_at`.
  - The granted row of the occurrence is never collapsed.
  - The presenter scans the newest 2,000 rows and shows at most 500.

#### Event Log retention (recommendation only, not implemented)

- **Growth.** About one `event_log` row per normalized event, duplicates included: sign-ins (at most one rewarded per day by rule, but every complete sign-in is logged), LO revisits, test page reopenings.
- **Audit value.**
  - `rewarded`, `failed` and `rejected` rows are audit-critical. The ledger, receipts and execution records are the authority and never depend on `event_log`.
  - `duplicate`, `no_rules` and `no_match` rows are diagnostic.
- **Suggested policy:** a future scheduled cleanup, tenant-scoped and batched, that deletes:
  - `duplicate` / `no_rules` / `no_match` rows after 90 days;
  - other rows after 1–2 years (configurable).
- Before that ships, it needs an index review on `(tenant_id, occurred_at)`.

#### Performance (measured)

`LmsEventPerformanceTestCase`, run with `GMF_PERF=1`. It counts Gamification's statements only, through a counting proxy around Forma's driver, with two active rules per normalized event.

| Event | Queries / writes | MySQL / MariaDB | SQL Server (Docker) |
|---|---|---|---|
| Sign-in, enrolment, LO completion (first delivery) | ~37 / 13 | 15–40 ms | 70–140 ms |
| Test end (`test.completed` + `test.passed`) | 71 / 26 | 35–50 ms | ~210 ms |
| Redelivery (duplicate) | ~20 / 1 | — | — |
| Event that does not normalize (LO progress) | 0 / 0 | — | — |

**Bulk: 1,000 enrolments in one LMS transaction**

| Measure | Result |
|---|---|
| Deferral checks during the transaction | 0.25–0.9 s in total |
| In-memory queue | ~1 MB |
| Flush cost | 36 queries and 14 writes per event |
| Flush time | MySQL 25 s, MariaDB 17 s, SQL Server 98 s |
| Peak memory | ~10 MB |

**Real Forma bulk.** 1,000 users via `multipleSubscribe` inside Forma's transaction:
- Forma's own work took 2.2 s.
- The request took 25.7 s in total, and 1,000 learners were rewarded after the `Boot::finalize()` → reopen flush.
- Peak memory was 13.2 MB.

**Conclusion.** Per-event cost is bounded, with no N+1. A large bulk flush is linear, however, and can approach `max_execution_time` (see the outbox recommendation).

#### Failure isolation (new paths)

| Mode | Scope | Result |
|---|---|---|
| Schema not ready (guard marker broken) | Real LMS: enrolment, connector import, course completion + competency, test end, test correction | The LMS action completes. Gamification writes nothing and logs one "Skipped" line per event; nothing is queued. |
| Ledger table renamed | Real LMS: enrolment rules (deferred), browser self-enrolment (Forma returned its normal success JSON), OTP sign-in | The LMS action completes, and `event_log` records `failed`. |
| Any adapter / engine exception | Harness, every event (`LmsEventDispatcherTest`, Phase 4A isolation tests) | Swallowed and logged; never reaches Forma. |

Exceptions never reach Forma. Deferral is logged once per request, and the flush logs "Processed N LMS events deferred…".

#### Pre-existing Forma bugs found (documented, not fixed: outside Gamification scope, decided 2026-10-02)

- `CourseSubscribe_Management::subscribeToCourse` calls the undefined `getCourseLevel()` and fatals before its INSERT.
- The legacy catalogue module's `subscribeToCourse` fatals *after* its INSERT, on the undefined `addUserToTimeTable()`. The enrolment event was already processed directly.
- `deleteUserReport` decrements `number_of_attempt`, so the next attempt reuses the same number. That attempt resolves to an existing identity, which under-rewards rather than over-rewards.

#### Delivery limitations (unchanged by 4B)

- Direct processing at dispatch is the normal path.
- Deferral happens only while Forma owns an open transaction on the shared connection.
- The deferred queue is in memory and **best effort**:
  - a killed process, or a crash before shutdown functions run, loses deferred events;
  - a never-committed transaction drops them.
- The bridge is not guaranteed delivery.
- Attempts ended with `show_review` posted are rewarded when the test page is next opened (Phase 4A behaviour).

#### Outbox recommendation (production hardening, not implemented)

A persistent outbox (`gmf_lms_outbox`):
- written by the bridge **inside** Forma's transaction for deferred events (and optionally for all events);
- with a unique key on the event identity;
- drained by a batch worker (cron / CLI) with retry and back-off.

It would:
- remove the in-memory loss window;
- move large bulk flushes out of the web request (the 1,000-event flush is 17–98 s);
- give a retry path for `failed` events.

Idempotency is already guaranteed downstream by the NormalizedEvent identity, so an outbox needs at-least-once delivery only.

#### Verification (2026-10-02)

| Check | Result |
|---|---|
| Matrix (`run-matrix.sh`) | MySQL 8.0: 624 tests OK (193 skipped: SQL Server suites + 2 perf). MariaDB 10.11: 191 OK (2 perf skipped). SQL Server 2022: 191 OK (1 known skip + 2 perf). |
| Unit / architecture | 230 tests, including `CoreEventContractTest` (static checks on the core source) and `LmsEventDispatcherTest` |
| New integration tests (per engine) | waiting → approved enrolled once; only complete authentication is a sign-in; correction → `test.passed` once, same attempt; timestamps / DST / verbatim identities; Event Log grouping; deferral logged once |
| Mutations | 26/26 killed (`p4b`): every core emitter removed, doubled, or moved before persistence; OTP failure, SSO re-validation, a missing / truthy `authenticated`; waiting approval; correction re-emitting `test.completed` or ignoring `bonus_score`; LO revisit; timestamp / clock / identity conversion; Event Log grouping; deferral log; schema-not-ready queued; bridge running only the first adapter; LO created status; `approved` not mapped |
| Real Forma (local) | All paths in the coverage matrix: rewarded once, repeats are duplicates or raise no event; browser self-enrolment → waiting → admin approval; OTP wrong / right / reload; SSO first / second; 1,000-learner bulk |
| Concurrency | The Phase 4A concurrent-duplicate tests, in the matrix on all three engines. New paths reuse the same identity protection. |

### Phase 4C — Persistent event outbox: COMPLETE (approved 2026-10-03, committed `7d36ba511`)

**Decisions at approval.**
1. Duplicates rejected at the outbox boundary stay out of the Event Log. The outbox is delivery infrastructure; the Event Log is the rule-processing audit. A duplicate that reaches RuleEngine is still logged as "Already rewarded".
2. The cron worker is kept. `scheduler/Kernel.php` is not modified; a generic plugin scheduler hook is a possible later Forma platform improvement.
3. Mobile REST / API authentication stays disconnected from `user.login` (4B).
4. Kerberos stays a documented, unsupported login source.
5. Follow-up before the commit: the SQL Server hash-key types (below).

Phase 4C replaces the request-local, in-memory deferred delivery of Phase 4A/4B with a durable outbox. It is infrastructure only: Poll, Quiz and Challenge are still disconnected, and the rules, the adapters and the Forma core are unchanged.

#### Architecture

```
Forma domain action ─ Forma domain event ─ FormaEventBridge ─ adapter capture()
  → LmsEventDispatcher (in the Forma dispatch, on Forma's connection)
      normalize()                      read the persisted LMS state - inside the LMS
                                       transaction when one is open (sees exactly what
                                       it wrote; nothing if it later rolls back)
      OutboxRepository::enqueue()      1 SELECT + 1 INSERT on the SAME connection, in the
                                       SAME transaction: committed or rolled back with
                                       the LMS work. No rule, reward, badge or learner work.
  → no LMS transaction open:  the request processes its own new rows at once (inline,
                              at most 25 per request) through OutboxProcessor
  → LMS transaction open, or over the inline budget, or a failure:
                              left to the event worker (cron)
OutboxProcessor (inline or worker):
  claim (short transaction: lock rows, mark processing + lease, commit)
  → per row, no lock held: rebuild the NormalizedEvent, under the row's own TenantScope
  → RuleEngine::handle() → RewardEngine / BadgeService → ledger, grants, event_log
  → mark processed / retry later / failed (one short UPDATE, only while still the owner)
```

Delivery is **at least once**; the reward **effects** are exactly once through the existing RuleEngine / RewardEngine idempotency (execution records, receipts, grant keys). There is no exactly-once message delivery.

**Removed:** the in-memory `DeferredEventQueue`, the end-of-request shutdown flush and the `Db::reopenLmsConnection()` machinery (with their tests). Nothing is held in memory, and nothing runs at PHP shutdown.

#### Delivery policy: unified (outbox-first) with inline processing

| | Hybrid (immediate + outbox only in transactions) | **Unified (every automatic LMS event → outbox)** |
|---|---|---|
| Consistency | Two paths: in-memory for most events, durable for some | One path: every event is persisted before processing |
| Durability | A crash during direct processing loses the event | A queued event survives any crash; retry is built in |
| XP latency | Immediate | Immediate as well: the request processes its own rows inline when no LMS transaction is open |
| Failure isolation | A failure is logged and the event is lost | A failure leaves the row pending with backoff; the worker retries |
| Complexity | Two code paths, plus deferral, shutdown and reopen | One processor; deferral, shutdown and reopen removed |
| Testability | Path-dependent behaviour | The same claim, process and mark code inline and in the worker |
| Bulk | Must still special-case transactions | Transactions only enqueue; the inline budget caps non-transactional bursts |
| Cost | — | +1 SELECT and +1 INSERT per event, +1 claim transaction and +1 UPDATE when processed inline (~4–8 statements on ~40) |

**Decision: unified.** Every automatic LMS event is written to the outbox. Processing happens inline only for rows the request itself queued outside an LMS transaction, capped at `LmsEventDispatcher::INLINE_LIMIT` = 25 rows per request. A redelivery of an occurrence that is already in the outbox is not queued again, so RuleEngine does not see it.

#### Schema: `learning_gamification_event_outbox`

| Column | Purpose |
|---|---|
| `id` BIGINT PK | claim order tie-break |
| `tenant_id` INT NULL | the trusted TenantScope captured when the LMS event fired; Enterprise = NULL |
| `dedupe_hash` CHAR(64) UNIQUE | `sha256("gmf-outbox1\|<tenant>\|<event identity>")` |
| `event_name`, `user_id`, `source_ref`, `occurrence` | the NormalizedEvent identity, readable for diagnostics |
| `raw_event` | the Forma event name (Event Log "LMS event") |
| `fields_json` VARCHAR/NVARCHAR(2000) | the event's typed fields only (bounded JSON, validated on enqueue and again on rebuild) |
| `occurred_at` | the instant Forma raised the event (UTC); never the processing time |
| `status` | `pending` / `processing` / `processed` / `failed` |
| `attempts` | claims so far |
| `available_at` | pending: when it may be claimed (backoff); processing: when the lease expires |
| `lock_token` | the claim's owner token (32 hex characters) |
| `last_attempt_at`, `processed_at` | last claim; the time it reached `processed` or `failed` |
| `last_error` | bounded, one-line operator text (no SQL, no stack) |
| `created_at` | when it was queued (UTC) |

Indexes:
- `gmf_outbox_hash` (dedupe_hash) UNIQUE.
- `gmf_outbox_queue` (status, occurred_at): claims (pending in event order; expired leases) and the oldest-pending health check.
- `gmf_outbox_done` (status, processed_at): retention cleanup.
- `gmf_event_outbox_tenant` (tenant_id): the plugin convention.

All times in the table are UTC.

The table is installed through the canonical `SchemaInstaller` (`tools/gen-schema.py` → `db/{mysqli,mssql}/schema.sql`, `CanonicalSchema.php`). The schema fingerprint changed, and the manifest version is now 0.4.0. Existing installations get the table from the Plugin Manager update; the runtime guard refuses to work until that update has run. Verified on the local real Forma: 0.3.0 → 0.4.0, table created, marker refreshed, 2,030 ledger rows untouched.

#### Status model

| Status | Meaning | Next |
|---|---|---|
| `pending` | queued; claimable once `available_at` ≤ now (now, or after a retry backoff) | claimed → `processing` |
| `processing` | claimed by `lock_token`, leased until `available_at` | `processed` / `pending` (retry) / `failed`; claimable again once the lease has expired |
| `processed` | RuleEngine handled it, whatever the rules decided (rewarded, duplicate, no match, skipped, no rules) | deleted by retention |
| `failed` | terminal: invalid row, rejected by RuleEngine, or out of attempts | `retry-failed` → `pending` (same row); deleted by retention |

#### Unique identity and the Enterprise NULL tenant

- Uniqueness is one CHAR(64) column: the SHA-256 of the tenant key and the NormalizedEvent identity. The tenant key is `enterprise` for `tenant_id IS NULL` and `t<id>` otherwise. The identity is `name|learner|sourceRef|occurrence`.
- No nullable column is part of the unique index, so the result is identical on MySQL 8, MariaDB 10.11 and SQL Server 2022.
  - Two Enterprise rows for one identity collide (tested by inserting one directly: refused).
  - `test.completed` and `test.passed` of one attempt are two rows.
  - Another learner, attempt or tenant gives another row.
- `processed_events.dedupe_hash` uses the same strategy (`IdempotencyKey`).

#### Enqueue in the LMS transaction

- `Db::insertIfAbsent()` runs plain statements with no transaction control.
  - Inside a Forma transaction, the row commits or rolls back with Forma's work.
  - Outside one, it autocommits.
- The plugin never opens another connection, never commits Forma's transaction, and never writes after the commit or at shutdown.
- **Rollback test** (all three engines):
  - enrol + enqueue + ROLLBACK leaves no outbox row, no reward and no Event Log record;
  - repeat + COMMIT leaves one row, which the worker rewards once.
- **Duplicates.** A consistent pre-check (SELECT by hash) avoids the duplicate-key error in the normal case.
  - A lost race surfaces as a duplicate-key error.
  - That error is statement-level on every engine: MySQL / MariaDB roll back the statement only, and SQL Server 2627 is statement-terminating (XACT_ABORT is off).
  - It is recognised from the error message or by re-reading.
  - Tested: a duplicate-key error inside an LMS transaction, then COMMIT keeps the LMS work.
- **Caveat.** Forma's drivers log every failed statement (`logError`). A lost race therefore leaves one Forma SQL error-log line (rare: two concurrent requests with one occurrence).

#### Claiming, leases and recovery

| Engine | Claim |
|---|---|
| MySQL 8 / MariaDB 10.6+ | `SELECT … WHERE status = ? AND available_at <= ? ORDER BY occurred_at, id LIMIT n FOR UPDATE SKIP LOCKED` |
| SQL Server 2022 | `SELECT … FROM outbox o WITH (UPDLOCK, READPAST, ROWLOCK) … ORDER BY occurred_at, id OFFSET 0 ROWS FETCH NEXT n ROWS ONLY` |

- Each claim runs in one short plugin transaction (READ COMMITTED):
  1. lock expired leases first, then due pending rows (an equality on `status`, so the `(status, occurred_at)` index gives the order and the scan stops at `n`);
  2. `UPDATE … SET status = processing, lock_token, available_at = now + lease, attempts + 1`;
  3. commit.
- Rows another worker holds are skipped, not waited for.
- No lock is held while RuleEngine, RewardEngine or BadgeService run: each rule keeps its own short transaction, as before.
- Marking (`processed` / retry / `failed`) is `UPDATE … WHERE id AND lock_token AND status = processing`. A worker whose lease expired and whose row was re-claimed changes nothing; it counts the row as `lost`, and the new owner decides.
- The lease is 300 s by default. A worker that dies leaves its rows `processing` until the lease expires; the next claim then takes them, so no row is stranded.
- Batches are 25 rows, processed sequentially within the lease (25 × ~0.2 s worst case on SQL Server).
- **Ordering:** by `occurred_at`, then `id`, within a claim. It is best effort across concurrent workers and across retries. Rule correctness never depends on global order: frequency uses each event's own time, and identities make results order-independent.
- Plans: the claim uses `gmf_outbox_queue` on MySQL 8 (`ref`, no filesort) and MariaDB (`range`, index condition) with 10,000 rows due. The first version (`status IN (…)`) did a full scan with a filesort and was replaced.

#### Retry policy and failure classes

| Outcome | Classification | Result |
|---|---|---|
| RuleEngine handled it, no rule failed | success | `processed` |
| RuleEngine threw (deadlock, connection, timeout…) or a rule `failed` | transient | `pending`, with backoff after attempt 1, 2, 3, 4, 5+ of 1 min, 5 min, 15 min, 1 h, 6 h; `failed` once `attempts` ≥ max (default 8, `max_attempts` option) |
| The row no longer rebuilds into the event of its stored identity (unknown event, invalid fields, bad tenant / learner / time, hash mismatch) | permanent | `failed` at once ("Invalid event: …") |
| RuleEngine `rejected` (learner not in the row's tenant, not a rule event) | permanent | `failed` at once ("Rejected: …") |

- Rules that already paid on an earlier attempt become duplicates on the retry.
- One row's failure never stops the batch. Tested with 30 events:
  - #20 poisoned (tampered learner) → failed;
  - #5 transient → retried at +1 min, then +5 min, then failed after 3 attempts;
  - the other 28 processed.

#### Worker and cron

`php plugins/Gamification/tools/process-events.php [run|status|retry-failed|cleanup]` boots Forma (BOOT_UTILITY) and uses `Db::system()`, which applies the same schema guard.

| Command | What it does |
|---|---|
| `run [--limit=500] [--max-runtime=50] [--batch=25] [--tenant=<id>\|enterprise]` | Claims and processes due rows until the limit, the runtime or an empty queue. Then cleans up at most 1,000 rows past retention. Prints one JSON line. |
| `status` | Rows per status, oldest pending, expired leases |
| `retry-failed [--id=N]` | Resets terminal failures to `pending` with a fresh attempt budget: the same row and the same identity |
| `cleanup [--processed-days=14] [--failed-days=90]` | Explicit retention run |

Cron: `* * * * * cd /path/to/lms && php plugins/Gamification/tools/process-events.php run >> /var/log/gamification-events.log 2>&1`.
- It is bounded, so it is safe to start every minute.
- Several workers may run at once.
- There is no daemon.

**Forma scheduler.** `scheduler/Kernel.php` hard-codes its task list and has no plugin hook (§41 #8). Registering a plugin task there is a core change that still needs approval, so the worker is a plain CLI with the documented cron line. A generic plugin-task hook in `Kernel.php` remains the recommended later integration.

**Security.**
- Only rows already validated and stored in the outbox are executable. Each is re-validated and bound to its hash.
- No option injects an event, a learner, XP or a badge.
- `--tenant` only narrows the claims to stored rows.
- The architecture test checks these rules.

#### Tenant context

- The TenantScope is resolved when the Forma event fires (`TenantScope::current()`, never request input) and is stored in `tenant_id`.
- The processor builds `TenantScope::forTenant(row.tenant_id)` for each row and gives RuleEngine `db->withScope()` of that scope. Nothing carries over from the previous row, so mixed-tenant batches are safe (tested: A, Enterprise and B in one queue, batches of 2).
- RuleEngine still fails closed. A row whose learner is not in its tenant is `rejected` and becomes `failed` (tested with a forged row).

#### Event Log relationship

- The outbox is delivery state; `event_log` remains what RuleEngine decided. They are separate tables, and the worker writes `event_log` only through RuleEngine.
- Consequences:
  - a redelivery of an occurrence still in the outbox creates no Event Log row (it is not rule processing);
  - each processing attempt is logged, so a transient failure shows a `failed` row and later the retry's outcome;
  - after retention removed a processed row, a redelivery reaches RuleEngine again and is logged as a duplicate, which the 4B grouping still collapses.

#### Retention and observability

- **Defaults:**
  - `processed` rows are kept 14 days;
  - `failed` rows are kept 90 days (`--failed-days=0` keeps them indefinitely);
  - `pending` and `processing` rows are never deleted.
- Cleanup is batched (1,000 rows per run, ids first, then `DELETE … WHERE id IN (…) AND status = ?`). It is driven by `gmf_outbox_done`, and it is tenant-neutral: only status and time decide.
- **Observability:**
  - CLI `status` (JSON);
  - one line in the existing Event Log information banner, for the current tenant only: "Delivery queue: N events waiting for the event worker (oldest X min), M failed". The line is shown only when something is waiting or failed. There is no new page and nothing changes for learners.

#### Performance

The figures below are Gamification's own statements, counted through a proxy around Forma's driver, with two rules per event (`GMF_PERF=1`).

**Per event, inline**

| Event | MySQL 8 | MariaDB 10.11 | SQL Server 2022 |
|---|---|---|---|
| Sign-in / enrolment / LO, first delivery | ~47 q / 16 w, 33–48 ms | ~46 q / 16 w, 18–28 ms | ~46 q / 16 w, 100–160 ms |
| Test end (completed + passed) | 84 q / 31 w, 63 ms | 83 q / 31 w, 33 ms | 83 q / 31 w, 182 ms |
| Redelivery (already queued) | 4 q / 0 w, ~3 ms | 3 q / 0 w, ~1–3 ms | 3 q / 0 w, ~3 ms |

Compared with Phase 4B: about +10 statements for a first delivery, and a redelivery drops from ~20 statements and 1 write to 3–5 statements and no write.

**1,000-learner enrolment in one LMS transaction**

| | MySQL 8 | MariaDB 10.11 | SQL Server 2022 |
|---|---|---|---|
| Phase 4B: end-of-request flush inside the web request | 25 s | 17 s | 98 s |
| **Phase 4C: LMS request (normalize + enqueue)** | **1.9 s** (5 q/event, +69 KB) | **1.4 s** (4 q/event, +68 KB) | ****7.3 s** (4 q/event, +68 KB)** |
| Phase 4C: event worker drain (2 runs of 500, outside any request) | 24.3 s | 16.9 s | 86.7 s |

**10,000 events queued**

| | MySQL 8 | MariaDB 10.11 | SQL Server 2022 |
|---|---|---|---|
| Claim 25 (7 statements, 1 write) | 10 ms | 4 ms | 70 ms |
| Health (4 statements) | 25 ms | 11 ms | 11 ms |
| One worker run (limit 500) | 12.7 s, 39 events/s, +0 MB | 9.1 s, 55 events/s, +0 MB | 45.5 s, 11 events/s, +0 MB |

A run claims 500 rows and leaves 9,475 pending. Runs are bounded, and memory stays flat. Filling 10,000 rows took 8.8 s on MySQL, 7.1 s on MariaDB and 40 s on SQL Server.

**SQL Server note.** The plugin renders strings as `NVARCHAR` literals. A `CHAR(64)` hash column is therefore converted for the comparison, and under the default `SQL_Latin1_General` collation the unique index is scanned instead of sought. The first measurement showed 13 ms per enqueue, growing with the table. The outbox's `dedupe_hash` and `lock_token` are `NVARCHAR` on SQL Server (`VARCHAR` on MySQL), which brought 1,000 enqueues from 13.0 s to 7.3 s and filling 10,000 rows from 138 s to 40 s. **Follow-up (approved with 4C): the existing hash keys.** The same scan affected two existing keys:
- `processed_events.dedupe_hash` (`CHAR(64) NOT NULL`, unique `gmf_processed_hash`), read by `ProcessedEventRepository::findByHash()`. That is RewardEngine's duplicate path and the claim race.
- `user_badges.grant_key` (`CHAR(64) NULL`, filtered unique `gmf_user_badges_key … WHERE grant_key IS NOT NULL`), read by `UserBadgeRepository::findByKey()` on every keyed (automatic) badge grant.

Both values are 64-character SHA-256 hex strings, sent as `CAST(0x… AS NVARCHAR(64))`.

**The fix.**
- A `hash64` type in `tools/gen-schema.py`: `CHAR(64)` on MySQL / MariaDB (unchanged) and `NVARCHAR(64)` on SQL Server. Both keys and the outbox hash use it.
- Existing SQL Server installations are converted by a guarded upgrade statement in `schema.sql`, which runs only while the column is still `char`. It drops the unique index, runs `ALTER COLUMN … NVARCHAR(64)` with the same nullability, and recreates the index with its filter. The data is kept.
- `CanonicalSchema` lists the released type (`retyped`), so the installer's pre-check accepts a `CHAR` column before the update, and verification requires `NVARCHAR` after it.
- No uninstall is needed.

**Plan on SQL Server 2022** (20,000 rows; the driver's literal):

| Column | Plan | Logical reads |
|---|---|---|
| Before: `CHAR(64)` | `Index Scan … WHERE CONVERT_IMPLICIT(nchar(64), dedupe_hash) = CONVERT(nvarchar(64), @1)` | 189 |
| After: `NVARCHAR(64)` | `Index Seek … SEEK: dedupe_hash = CONVERT(nvarchar(64), @1)` | 3 |

**Tests.** `SchemaUpgradeTestCase::testHashKeysReleasedAsCharSeekOnSqlServerAfterTheUpdateAndKeepTheirData` upgrades the released M5 schema. It checks:
- SQL Server becomes `NVARCHAR(64)` with nullability kept; MySQL stays `CHAR(64)`;
- receipts and grant keys are kept;
- both unique indexes are still enforced, and several keyless grants are still allowed;
- a second update is a no-op.

`SchemaFilesTest` checks that no `CHAR(64)` is left on SQL Server and that both conversions are guarded. The local real Forma (MySQL) Plugin Manager update kept the ledger (4,047 rows / 41,030 XP), the processed events (8,094), the balances and the outbox; a new XP reward and a badge grant (with its duplicate) worked afterwards.

#### Real Forma verification (local `forma_real`, MySQL 8, unmodified core + Phase 4B events)

The plugin was upgraded through the real Plugin Manager (`PluginmanagerAdm::updatePlugin`) from 0.3.0 to 0.4.0, which created the outbox table. Each path below was then driven through Forma's own code:

| Path | Outbox | Result |
|---|---|---|
| Registration code enrolment (`CourseSubscribe_Management::subscribeUser`, no transaction) | queued + processed inline (attempt 1) | `course.enrolled` rewarded (+20) |
| Enrolment rules (`multipleSubscribe` in a core transaction) | `pending` after the request; `process-events.php run` → processed | rewarded once, by the worker |
| Same path, transaction **rolled back** | row visible inside the transaction (1), **none after rollback** | nothing |
| Admin enrolment + `saveTrackStatusChange` (course competence assigned by Forma) | 3 rows, processed inline | `course.enrolled`, `competency.earned`, `course.completed` rewarded |
| Test ended at 50 (fail), then teacher correction to 75 (`saveTestUsersScores`) | 3 rows | `test.completed` (attempt end); correction → `lo.completed` + `test.passed`, same attempt identity |
| Link LO, competency bulk (learners rewarded in 4A/4B) | queued (the outbox is new) + processed | RuleEngine `duplicate`: no second reward |
| Certificate generated for a new learner (`send_certificate`) | processed inline | `certificate.earned` rewarded |
| Browser sign-in (`gmf4c_a`), then reloads | 1 row; reloads add nothing | `user.login` rewarded once |
| **1,000 learners via `multipleSubscribe` in one core transaction** | request **3.5–3.7 s** total (Forma's own ~2.2 s + enqueue), 1,000 `pending`, 0 Event Log rows, peak 11.3 MB | cron worker: 2 runs × 500 in **23.7 s**; 1,000 rewarded (2,000 ledger rows, 20,000 XP) |
| Ledger table renamed during an enrolment | the LMS action completed; row `pending`, attempt 1, "A rule could not be applied"; Event Log `failed` | table restored; worker skipped it until the 1-minute backoff, then processed it (attempt 2) → rewarded |
| Admin Event Log with 1,000 events waiting | — | banner: "Delivery queue: 1,000 events waiting for the event worker (oldest 0 min)"; no page errors |

In Phase 4B the same bulk request took 25.7 s, because all rewards ran inside the request. Now the request only queues.

A repeated bulk into the course the same learners were enrolled in during Phase 4B was processed and logged as `duplicate`. That is correct: the rules are `once_per_course`.

When the schema is not ready (code deployed, Plugin Manager update not yet run), events are skipped, not queued. There may be no outbox table yet, and the guard refuses every Gamification write. This is the same behaviour as Phase 4B.


#### Tests, crash scenarios and the database matrix

New and changed tests:

**`LmsEventIntegrationTestCase`** (per engine), plus the existing coverage tests:
- queued in the LMS transaction, processed by the worker;
- rollback → nothing, commit → one reward;
- duplicate-key error inside an LMS transaction;
- uniqueness incl. Enterprise NULL and `test.completed` / `test.passed`;
- crash before processing → lease recovery → one reward;
- **crash after the reward, before `markProcessed`** → retry is a duplicate. XP only, badge only, and XP + badge are each paid exactly once, with 3 execution records;
- transient backoff (1 min, 5 min), max attempts, permanent poison, rejection, manual retry (same row, same hash);
- **Monday 23:59 event processed Tuesday 00:05**: Monday's once-per-day window, stored as UTC, Event Log in local time;
- mixed tenants in one batch, plus a forged cross-tenant row;
- **1, 2 and 4 concurrent worker processes** on 40 rows: every row claimed exactly once, no lost / retried / failed rows, 40 rewards;
- cleanup never touches pending or processing rows;
- failure isolation through the outbox.

All existing redelivery assertions now expect `already-queued`.

**`LmsEventDispatcherTest`:** schema-not-ready skip, failures never throw, row rebuild refuses tampered rows (tenant, Enterprise, learner, event, course, occurrence, unknown field, bad JSON, tenant 0, bad time).

**`DbSqlGenerationTest`:** cross-tenant writes only on maintenance tables; claim SQL per engine (`FOR UPDATE SKIP LOCKED` / `UPDLOCK, READPAST, ROWLOCK`).

**`LmsIntegrationArchitectureTest`:**
- only `OutboxProcessor` calls RuleEngine for LMS events;
- no `register_shutdown_function` anywhere;
- the dispatcher queues and never processes inside a transaction;
- the processor gets the tenant only from the row;
- the worker has no injection options.

**Matrix** (`run-matrix.sh`, 2026-10-03, including the hash-key follow-up):

| Engine | Result |
|---|---|
| MySQL 8.0 | 647 tests OK (205 skipped: the SQL Server suites and 3 performance tests) |
| MariaDB 10.11 | 202 OK (3 performance tests skipped) |
| SQL Server 2022 | 202 OK (1 known skip, 3 performance tests skipped) |

Unit / architecture: 230 tests. The LMS event suite has 33 tests per engine, and every test above passes on each engine. The SQL Server claim (`READPAST`) and the concurrent-worker test pass there too.

**Mutations** (`p4c`): 20/20 killed. Each mutant was caught by at least one named test failing; crashes do not count:
- the outbox insert in a separate (plugin) transaction;
- a rollback leaving the event behind (processing inside the LMS transaction);
- Enterprise NULL uniqueness broken (unique on `tenant_id` + hash);
- the same occurrence queued twice;
- two workers claiming the same row (no row lock / skip);
- the lease never recovering;
- `occurred_at` replaced with the queueing time;
- manual retry creating a new identity;
- the worker bypassing RuleEngine;
- reward + crash paying twice (a retry as a new occurrence);
- a poison event stopping the batch;
- cleanup deleting pending events;
- the row tenant ignored;
- `mark*` ignoring the claim token;
- no backoff;
- no max attempts;
- rejected events retried;
- rule failures counted as processed;
- the inline limit ignored;
- maintenance writes allowed on any table.

The first run left 3 survivors (the stale worker, a failed rule, the inline limit). Each now has a dedicated test.

#### Remaining limitations

- **Cron is required** for events queued inside LMS transactions, beyond the inline budget, or awaiting retry. Without it they stay pending, which is visible in the Event Log banner and in `status`. The Forma scheduler cannot register plugin tasks without an approved core hook.
- **At-least-once delivery.** Effects are exactly once by identity. An occurrence whose processed row was removed by retention is re-queued if Forma redelivers it, and RuleEngine then logs a duplicate.
- **Ordering** is best effort across concurrent workers and retries.
- **Lost enqueue races** produce one Forma SQL error-log line.
- **MariaDB older than 10.6** has no `SKIP LOCKED`: the claim would fail. The supported matrix is MySQL 8, MariaDB 10.11 and SQL Server 2022.
- **Events raised before `BOOT_HOOKS`** (Kerberos auto-login) are still not seen (4B).
- **Clock skew.** The lease and backoff use the PHP clock in UTC, so web servers and the cron host need synchronised clocks (NTP).

### Phase 5A — Challenge runtime & persistence: COMPLETE (approved 2026-10-03, committed `240688273`)

Challenges run on real data end to end. Admins build and manage them in the approved Challenge Builder and table. Learners join, progress and complete them from trusted LMS events delivered by the Phase 4C outbox. The intrinsic reward and any rules on `challenge.completed` pay through RewardEngine / BadgeService. Poll and Quiz runtimes are **not** started.

#### Audit (before 5A)

Everything was mock:
- the catalog (`GamificationMockData::challengeCatalog`) and summary cards;
- the 7-step builder: a demo save, with mock triggers (`learning_object.completed`, `quiz.*`, `streak.day`, `poll.completed`) and mock fields (department…);
- the participants list (a fixed mock pool);
- the learner board, Join, and the Hub's featured / resume cards.

The builder also had no target field. The `challenges` and `challenge_participants` tables existed (M1) but nothing used them. `challenge.completed` was registered but never emitted.

#### Model

| Type (builder) | Counts | Completes when | Winners | Join |
|---|---|---|---|---|
| First to Complete | distinct units of the trigger | `target` units | the first `max_winners` (≥ 1, required) | opt-in or automatic |
| Milestone | distinct units of the trigger | `target` units | everyone (0) or the first N | opt-in or automatic |
| Score | distinct tests (`test.completed` / `test.passed` only) meeting a required score condition (at least / greater than / equals) | `target` tests | 0 or N | opt-in or automatic |
| Streak | local calendar days with a qualifying event | `target` consecutive days | 0 or N | opt-in or automatic |

**Unit.** A unit is the event's source (`course:12`, `test:5`, `lo:…`), so completing the same course twice counts once. `user.login` and every Streak count per local day (`day:Y-m-d`).

**Triggers.** Only the connected registry events: `course.completed`, `course.enrolled`, `lo.completed`, `test.completed`, `test.passed`, `certificate.earned`, `competency.earned`, `user.login`. Conditions are the registry's condition fields, ANDed, validated by `ConditionEvaluator`. The course picker lists real courses.

**Participation.**
- Opt-in ("Join required"): only events that happen at or after `joined_at` count. Earlier activity never counts, even when it is delivered later.
- Automatic: the participant row is created by the first qualifying event.

**Completing is winning.** Completions are ranked (`winner_rank` = completed count + 1, unique per challenge) and capped at `max_winners` when it is set. When all slots are taken the challenge is "closed": nothing more counts, and the remaining learners see View Details.

**State.** The stored fields are `status` (`active` / `disabled`) and `ended_at` (ended early); every other state is derived (`ChallengeState`):

| Derived state | Meaning | Admin label |
|---|---|---|
| active | running | Active |
| scheduled | before `start_date` | Scheduled |
| ended | past `end_date`, or ended early | Completed |
| closed | all winner slots taken | Completed |
| disabled | disabled by an admin | Disabled |

**Window.** `start_date 00:00:00` to `end_date 23:59:59`, inclusive, in the LMS timezone. It is stored as a local DATETIME, like the Event Log. An event's time is its `occurredAt` converted to the LMS timezone, so DST is handled by the zone conversion.

#### Runtime

```
LMS event → adapter → outbox → OutboxProcessor
   ├─ RuleEngine (rules on the event)
   └─ subscribers (Phase 5A):
        ChallengeEngine          progress + completion
        ChallengeRewardService   intrinsic reward on challenge.completed
```

`ChallengeEngine::onEvent` handles each enabled challenge whose trigger, window and conditions match. For each one it runs **one short transaction holding the challenge row lock**:
1. Re-check the state under the lock (disabled, ended or closed meanwhile).
2. Resolve the participant:
   - opt-in: the learner must have joined before the event;
   - automatic: create the participant.
3. Insert the occurrence into `challenge_progress`. `progress_key = sha256(tenant | challenge | event identity)` is unique, so a redelivery or retry counts once.
4. Derive progress: distinct `unit_key`, or the longest / current run of `activity_date` for a streak.
5. If the target is reached and a winner slot is left:
   - set `completed_at` (the **qualifying event's time**, not the processing time) and `winner_rank`;
   - enqueue `challenge.completed` (`raw_event = gamification.challenge`, source `challenge:<id>`, occurrence none) **in the same transaction**.

Exactly one completion is recorded per tenant, challenge and learner. The new outbox row is processed immediately (inline), or by the worker if anything fails.

`challenge.completed` then goes through RuleEngine like any event (rules on it can pay XP, badges, or both). After that, `ChallengeRewardService` pays the challenge's own reward:
- XP: `RewardEngine::award`, key `challenge.completed | learner | challenge:<id>`;
- badge: `BadgeService::grantAutomatic(learner, badge, 'challenge', 'challenge:<id>')`.

It pays **only if the participant row is completed**; a forged or foreign `challenge.completed` pays nothing.

**Failures.**
- A subscriber failure retries the outbox row with the 4C backoff. The completion stays committed.
- On the retry RuleEngine sees the same occurrence again and answers "Already rewarded", so a rule on `challenge.completed` is never paid twice.
- The reward is paid exactly once when the retry succeeds.

No controller, view or script writes XP, progress or completion (`ChallengeArchitectureTest`, `RewardInvariantTest`).

#### Admin

- **Builder.** Registry-driven: types, triggers and condition fields from `EventRegistry`; courses from the LMS; badges are the tenant's active badges. There is a **Target** field (required count, consecutive days, or tests to pass).
- **Server validation.** Field by field (422 with per-field messages):
  - type, title (≤ 100), icon, description (≤ 255);
  - trigger (Score: test triggers only), conditions (Score: a score condition), target 1–1000;
  - XP 0–RewardEngine max, active badge;
  - max winners (First to Complete ≥ 1), eligibility;
  - real dates, end ≥ start, and the end not already past on create.
- **Writes.** Operations are `save` (create / edit / duplicate), `enable`, `disable` and `end` (Active only, confirmed). Every write is an authorised, CSRF-checked POST, and each is audited (`challenge.*`). **There is no delete:** a challenge with history is disabled or ended, and its participation and rewards stay.
- **Edit policy.** Once a learner takes part (a participant or a counted event), these fields are locked: type, trigger, conditions, target, join setting, XP, badge, max winners, eligibility and start date. The builder disables them and the server refuses them. Title, description and icon stay editable. The end date may move, but not into the past. Progress is never reset.
- **Participants.** Real list, completed first (Winner #n / Completed / In progress · x / y / Did not finish), up to 200.
- **Summary cards.** Real values: total, active, unique participants, completion rate ("—" when there is none).
- **Overview KPIs.** Active challenges (running now) and Challenge completions (per period, with real trends).

#### Learner and Hub

`ChallengeLearnerService` builds every card server-side:
- **Sections:** Active, Upcoming and Completed. Disabled challenges, and ended ones the learner did not complete, are hidden.
- **Card content:** progress, percentage, goal wording, reward, dates, participants, and the action (Join Challenge / View Progress / View Details).
- **Streaks:** a streak whose last active day is before yesterday shows 0.
- **Join:** a CSRF-checked POST. It is refused when the challenge is scheduled, ended, closed, automatic or ineligible (409), or disabled / unknown / another tenant's (404). Joining twice is the same participation.
- **Hub:** the featured / resume cards use the same service. Eligibility is "All learners" (the builder's only audience).

#### Schema (manifest 0.5.0)

New table `learning_gamification_challenge_progress`:

| Column / key | Definition |
|---|---|
| `id` | bigint |
| `tenant_id` | — |
| `challenge_id` | FK → `challenges` |
| `user_id` | — |
| `progress_key` | hash64, **unique** |
| `event_name` | — |
| `unit_key` | — |
| `activity_date` | — |
| `occurred_at` | — |
| `created_at` | — |
| index `(challenge_id, user_id, activity_date)` | — |

This adds the 28th table and the 16th FK. The existing `challenge_participants` uniques do the race-safety:
- `(challenge_id, user_id)`;
- `(challenge_id, winner_rank)` WHERE `winner_rank IS NOT NULL`.

#### Mock data removed

Removed:
- `challenges`, `learnerChallengeBoard`, `challengeTypeIcon`, `CHALLENGE_PARTICIPANTS`, `challengeTypes`, `challengeStatuses`, `challengeSummary`, `CHALLENGE_DESCRIPTION_MAX`;
- `challengeBuilderDefinition`, `challengeCourseOptions`, `challengeBuilderConfig`, `challengeEventCatalogue`;
- the Hub mock challenge fields.

`challengeCatalog()` stays **only** as the preview data of the mock Reports page (Challenge participation report) until Reports move to real data (M9). The Poll / Quiz mocks are unchanged.

#### Deviations from the Phase 2 UI (data-driven, no redesign)

- The builder's trigger list and condition fields come from the event registry. The mock events (`learning_object.completed`, `quiz.*`, `streak.day`, `poll.completed`) and mock fields (department…) are gone.
- A **Target** field was added to the Trigger step: the UI had no way to say "5 courses".
- Streak = a real trigger + consecutive local days (no `streak.day` event).
- No early join: Upcoming shows View Details. Joining opens with the challenge.
- The badge select stores the badge id. The course condition offers the tenant's real courses by id.
- The learner card's "winner" name is not shown (privacy; no setting exists for it).
- Completing a challenge is winning it (ranked, capped by `max_winners`).
- The Event Log labels a plugin-raised event "Raised by: gamification.challenge" instead of "LMS event".

#### Concurrency

- **One challenge at a time.** All counting, completion and Join for a challenge run under its row lock: `SELECT … FOR UPDATE` on MySQL / MariaDB, `UPDLOCK, ROWLOCK` on SQL Server. So the winner rank (completed count + 1) and the "a slot is left" check are decided by one transaction at a time.
- **Backstops in the database.** These hold even if the lock were lost:
  - unique `(challenge_id, user_id)`;
  - unique `(challenge_id, winner_rank)`;
  - unique `progress_key`;
  - the unique outbox identity of `challenge.completed`;
  - RewardEngine's idempotency key.
- **Tested with independent processes** (`grant-worker.php`, overlapping transactions):
  - 4 simultaneous qualifying events of one learner: one completion, one reward, no retries;
  - 4 learners racing for 1 winner slot: one winner, one reward, no retries;
  - 4 learners completing an unlimited challenge: ranks 1–4, no retries;
  - 4 simultaneous Joins: one participation.

#### Real Forma verification (local `forma_real`, MySQL 8, unmodified core)

- **Upgrade.** A Plugin Manager update 0.4.0 → 0.5.0 created `challenge_progress`. Existing data was kept: 4,049 ledger rows and 2,018 outbox rows.
- **Admin, in the browser.** Created a Milestone "Complete 1 course, Join required, 150 XP" and an automatic 2-day sign-in Streak, both through the real 7-step builder. Each save was a 200: the rows and summary cards re-rendered in place and persisted after a reload.
- **Learner Join.** A learner joined the Milestone in the browser (200, "View Progress"; persisted after a reload). Their real sign-in had already counted 1/2 days toward the automatic Streak.
- **Forged requests.** Forged or tokenless POSTs were redirected by Forma's own CSRF layer before reaching the controller. A valid token with an unknown op got a JSON 422; a valid token with an unknown id got a 404, and the posted `progress` field was ignored. Nothing was written.
- **The LMS activity.** Forma's real enrolment + `saveTrackStatusChange` for that learner produced these outbox rows:
  - `course.enrolled`, `competency.earned` and `course.completed`, all processed inline;
  - then `challenge.completed` (`raw_event gamification.challenge`), processed inline.

  The participant completed with rank 1 at the course-completion time (joined 14:36:25, completed 14:37:23). The ledger got one `challenge:1` row: "+150 Challenge completed: Real Forma Course Sprint". A worker run found nothing pending (0 failed).
- **Learner screens afterwards.** The Challenges page shows the Milestone under Completed and the Streak still Active; the Hub resumes the Streak.
- **Admin screens afterwards.**
  - Participants modal: real data, Completed.
  - Event Log: `challenge.completed`, "Raised by: gamification.challenge", no matching rule.
  - Overview: Active challenges 2 ("Running now") and Challenge completions 1.
- **No JavaScript errors.** All 14 admin pages and all 8 learner pages loaded with no JavaScript errors.
- **Recheck after the final cleanup.**
  - The restored icon picker loads (registry and picker scripts) and opens with 1,800 icons; the chosen "rocket" is saved and shown in the row.
  - Editing the challenge that has participants shows the locked notice: the type is disabled, the title is editable, and the rename is saved.
  - A second learner joined the opt-in sprint and completed the course. They became winner #2 on the sprint and #1 on the automatic challenges, and each challenge paid once.
  - Every outbox row was processed; none failed.
  - Overview shows Active challenges 3 and Challenge completions 1.

#### Remaining limitations

- **Eligibility** is "All learners" only, the builder's only option. Department, group or course audiences need a later UI change.
- **No early join.** Joining opens with the challenge.
- **No replay.** Events from before a challenge was created are not replayed. Automatic challenges start counting from the first event after creation.
- **Learner activity feed.** The learner Activity feed, the Overview "Recent gamification activity" and the Reports "Challenge participation" dataset still show Phase 2 preview data (M8 / M9). `GamificationMockData::challengeCatalog()` remains only for that Reports preview.
- **Streak display.** A Streak shows 0 once a day is missed. Its progress row keeps the longest run reached; completion uses the longest run inside the window.
- **Time precision.** Challenge times are LMS-local wall time with second precision. Ties within the same second are ranked by lock order.

#### Poll / Quiz blockers (for the next phase, not started)

- Poll and Quiz have no runtime: no persisted votes or attempts, and quiz answers are exposed client-side (§0).
- Neither has a registry event yet: `poll.completed` and `quiz.*` are not connected. Challenges cannot count them until Poll / Quiz emit normalized events through the outbox like the LMS adapters do.

#### Tests, mutations and the database matrix (final)

**Matrix** (`tests/run-matrix.sh`, final clean run):

| Engine | Tests | Assertions | Failures | Skipped |
|---|---|---|---|---|
| MySQL 8.0 (unit + schema + infrastructure) | 712 | 6,377 | 0 | 231: the SQL Server classes (run in their own leg) and the opt-in `GMF_PERF` measurements |
| MariaDB 10.11 | 228 | 2,059 | 0 | 3 (`GMF_PERF`) |
| SQL Server 2022 | 228 | 2,018 | 0 | 4 (`GMF_PERF` and "no unsigned integers") |

**Unit suite:** 243 tests. It includes:
- `ChallengeTypesTest`;
- `ChallengeArchitectureTest`, with the check that every `init*()` called on load is defined;
- the schema expectations: 28 tables, 16 FKs.

**`ChallengeIntegrationTestCase`:** 26 tests per engine. See `tests/README.md`.

**Mutations** (`p5a-mutate.py`: unit + MySQL challenge suite, final run): **26 / 26 killed.**

| # | Mutant | # | Mutant |
|---|---|---|---|
| 1 | tenant scope removed | 14 | Hub on mock data |
| 2 | Join accepts an inactive challenge | 15 | Overview KPI hardcoded |
| 3 | Join duplicated | 16 | opt-in counts pre-join activity |
| 4 | client progress trusted | 17 | streak counts days, not runs |
| 5 | completion uniqueness removed | 18 | winner cap ignored |
| 6 | `challenge.completed` not emitted | 19 | reward without a recorded completion |
| 7 | controller awards XP | 20 | completion time = processing time |
| 8 | outbox bypassed | 21 | LMS timezone ignored |
| 9 | expired challenge completable | 22 | plugin-domain failure swallowed |
| 10 | no lock and no unique winner rank: pays twice | 23 | disabled challenge counts |
| 11 | challenge lock removed only | 24 | reward key per delivery |
| 12 | editing resets history | 25 | count subqueries unscoped |
| 13 | edit policy bypassed | 26 | Join skips eligibility / learner tenant |

Mutant 11 was first killed only by the source check. Without the lock, the unique winner-rank index still prevents a second winner, but racing completions then hit the constraint and are retried later. The race tests now assert that every racing event is processed first time with distinct ranks, so the mutant is killed by three concurrency tests.

**Found during verification:**
- An edit had removed the Polls table actions, `initReports`, `initPollEditor` and part of `initQuizzesTable` from `gamification-admin.js` in the working tree (never committed). They were restored verbatim from `7d36ba511` and are byte-identical to it; `testEveryInitialiserCalledOnLoadIsDefined` now guards against this.
- `useIconPicker()` had been dropped from the admin Challenges action; it is restored and verified in real Forma.

### Phase 5B — Poll runtime & persistence: COMPLETE (approved 2026-10-03, committed `dc4231f27`)

Phase 5A was committed as `240688273` ("feat(gamification): implement persistent challenge runtime").

Polls are now persistent and server-authoritative. Admins create, edit, close and delete them in the approved Poll Builder. Learners vote once per poll, and the server validates every answer against the poll's own options or scale. Results are aggregated by the database. A stored response emits `poll.completed` through the Phase 4C outbox, which feeds RuleEngine, the poll participation reward and Challenges. Quiz runtime is **not** started, and Reports keep their preview data (see below).

#### Audit (before 5B)

| Piece | State |
|---|---|
| Schema (`polls`, `poll_options`, `poll_responses`, `poll_response_options`) | **Persistent since M1**, unused. One question per poll; unique `(poll_id, user_id)` and `(response_id, option_id)`. Missing: the rating scale's end labels. |
| Admin Polls list, Builder, Close, Delete, results dialog | **Mock** (`pollCatalog`, demo toasts) |
| Learner Polls page, voting, results | **Mock** (`learnerPolls`); votes changed the page only |
| `poll.completed` | Registered but **never emitted** ("not emitted yet") |
| Overview "Poll participation" KPI | **Mock** value |
| Challenges | `poll.completed` deliberately **not** a trigger (disconnected) |
| Reports (Poll participation report, participation dataset) | **Mock**, reads `pollCatalog()` |
| Hub | Shows no poll data |

#### Model (from the approved UI)

- **One question per poll.** The builder edits one question.
- **Builder fields:**
  - question (≤ 255) and an optional description (≤ 500);
  - type;
  - for choice polls: 2–6 options (≤ 100 characters, unique ignoring case, in display order) and, for Multiple answers, "Maximum selections" (no limit, or 2 up to the number of options);
  - for rating polls: optional low / high labels (≤ 40);
  - start and end date (the end must be after the start, and not already past on create);
  - XP reward for participation (≥ 0);
  - anonymous;
  - show results to learners.
- **Window.** Start date 00:00:00 to end date 23:59:59, inclusive, in the LMS timezone. It is stored as local DATETIME, like Challenges.
- **States** (`PollState`):

  | State | Meaning | Admin label | Learner card |
  |---|---|---|---|
  | active | open | Active | Active |
  | scheduled | before the start | Scheduled | Upcoming |
  | ended | past the end | Completed | Closed |
  | closed | closed early by an admin | Closed | Closed |
  | archived | deleted with history | hidden | hidden |

| Type | Answer | Server rules |
|---|---|---|
| Single choice | exactly one option | refused: zero, two or more, duplicates, unknown ids, another poll's / another tenant's option, non-numeric values, a rating |
| Multiple answers | one or more options | at least one; at most `max_selections` when set, otherwise up to the number of options. Refused: duplicates, unknown / foreign options, a rating. Stored in ascending option order. |
| Rating scale | one whole number from 1 to 5 | the builder's fixed 1–5 star scale (`scale_min` 1, `scale_max` 5). Refused: 0, 6, "3.5", text, options. Stored in `poll_responses.rating`; **no fake options**. |

#### Availability and one response per learner

`PollResponseService::respond()` runs **one transaction holding the poll row lock**:
1. Re-check the poll's state: active only. A scheduled, ended or closed poll gives 409; an archived or unknown poll, or another tenant's, gives 404.
2. Check the learner belongs to this tenant (409 otherwise).
3. Look for an earlier response. If there is one, return it as **"already"**: the first response stands and nothing changes.
4. Validate the answer against **this** poll's options or scale.
5. Store the response and its options.
6. Queue `poll.completed` in the event outbox.

The guarantees:
- **Atomicity.** A rollback leaves no event, and a commit always has one. A test makes the outbox insert fail through a database trigger: the response is not stored either.
- **One response.** The unique `(poll_id, user_id)` index is the backstop. If a concurrent request ever lost the race on it, the request reads the stored response back as "already"; no error reaches the learner.
- **Repeat submissions.** A double click, a replay, a refresh or a concurrent request gets one response, one `poll.completed` and one reward.
- **Close race.** An admin closing a poll takes the same row lock, so closing and voting are serialised. Votes committed before the close stand; later ones get 409.

The button is disabled while the request runs (UX only).

#### poll.completed

| Property | Value |
|---|---|
| Emitted | only from a stored response, in its transaction (`raw_event gamification.poll`) |
| Not emitted | on opening, selecting, viewing results, refreshing, or a repeat |
| Identity | `poll.completed | learner | poll:<id> | response:<response id>` (the registry now requires the occurrence) |
| `occurred_at` | the response time, not the processing time: a response at 23:59:59 processed after midnight counts for its own day |
| Fields | `poll_id` and `poll_type` (a condition field for rules); **no answer content** |
| Delivery | processed inline right after the commit (`InlineDelivery`, the same `OutboxProcessor` as LMS events), otherwise by the event worker |
| Event Log | written when RuleEngine processes it. Outbox-level duplicates are still not Event Log rows (4C). |

#### Rewards (decision)

The approved builder has a **participation XP reward** (`xp_reward`), so polls have an intrinsic reward:
- `PollRewardService`, an outbox subscriber like `ChallengeRewardService`, pays it through **RewardEngine** with the key `poll.completed | learner | poll:<id>` (the plan's one reward per poll and learner).
- It pays only for a response that exists in this tenant for that learner and poll.
- Rules on `poll.completed` (XP, badge, or both) run through RuleEngine as for any event.
- No controller pays anything.
- A failure in reward processing never undoes the response: the outbox retries, and the reward is paid once.

#### Challenges

`poll.completed` is now a Challenge trigger. A unit is a poll, so answering the same poll twice counts once. The flow is: response → `poll.completed` → outbox → `ChallengeEngine` → `challenge.completed`. There is no Poll-specific Challenge hook.

#### Results (database aggregates)

The denominator is always the number of **respondents**:
- **Single choice:** each option's share of the responses.
- **Multiple answers:** the share of respondents who chose the option. Shares can total over 100%, as the existing "Share of participants" labels say.
- **Rating:** the share of responses per score (5 → 1) and the average, to one decimal (none without responses).

Counts come from `GROUP BY` on the `poll_id`-led indexes; responses are never loaded into PHP. A new index `poll_responses (poll_id, rating)` covers the rating distribution.

#### Visibility and privacy

- **Learners** see results only when the poll shows results, and then only after they voted or once the poll is closed. The server omits them otherwise.
- **"Show results" off** keeps results to programme owners ("Results are shared with programme owners only").
- **Respondent identity** is never on a learner view model. The admin page shows totals only, never who answered.
- **Anonymity.** "Anonymous" hides identity in results, as the plan says. The learner id is still stored, for one-response enforcement and the reward audit.

#### Admin: edit, close, delete

- **Writes.** Save (create / edit / duplicate), Close (active or scheduled) and Delete are authorised, CSRF-checked POSTs. The tenant comes only from `TenantScope`. Every write is audited (`poll.*`).
- **Edit policy after the first response.** These fields are locked: type, question, options (text **and** order), maximum selections, rating labels, start date, XP reward and anonymous. The builder disables them and shows a notice; the server refuses them. Description, "show results" and the end date stay editable (the end date not into the past).
- **Before any response,** saving replaces the options.
- **Delete.**
  - A poll **without** responses is removed with its options.
  - A poll **with** responses is **archived**: hidden from the admin list and from learners, while its responses, events and rewards stay for audit. The confirmation text says so.
  - Responses are never updated or deleted.

#### Hub, Overview, Reports

- **Overview:** "Poll participation" is now real (responses per period, with real trends).
- **Hub:** shows no poll data, so nothing to change.
- **Reports:** a later milestone. Their Poll participation report and participation dataset still read the Phase 2 preview through `pollDefinitions()` / `pollCatalog()` / `pollResults()` / `pollType()` / `pollParticipants()` / `POLL_TYPES`, kept **only** for Reports and documented as such until M9.

#### Schema (manifest 0.6.0)

Added with guarded upgrades on existing installs:
- `polls.rating_low_label` and `polls.rating_high_label` (`NVARCHAR(64)` / `VARCHAR(64)`);
- index `gmf_poll_responses_rating (poll_id, rating)`.

The existing tables and constraints are reused unchanged: one question per poll, unique response per learner, unique option per response, and foreign keys to the poll and option.

#### Mocks removed

- `learnerPolls()`, `pollStatuses()`, `pollFilters()` (moved to `PollPresenter`) and `POLL_RATING_MAX`.
- The mock Overview value.
- The admin and learner pages' mock data and client-side tallies.

#### Request boundary fix (found in real Forma)

Forma's `FilterInput` runs `addslashes()` on every POST value. `FormaRequestContext::body()` returned `$_POST` as it was, so the Poll Builder's JSON options could not be decoded in real Forma, which the unit and integration tests, built on `FakeRequestContext`, could not see.

The same issue affected rule and challenge conditions with values and any text with an apostrophe. No earlier real-UI write had contained a quote: those rules and challenges were saved with `[]`.

`body()` now reverses Forma's escaping exactly once, using Forma's own behaviour as the contract:
- **When.** Only when Forma's input step actually ran for the request. `Boot` logs "Sanitize the input.", and every web entry point boots with `CHECK_SYSTEM_STATUS`, which includes `BOOT_INPUT`.
- **How.** `stripslashes()` is the exact inverse of `addslashes()`, so a backslash the user typed (escaped to two by Forma) comes back as one.
- **Otherwise.** If a request did not pass through the input step, the values are left as they are, so no genuine backslash is lost.

The plugin binds every value as a parameter, so this changes nothing else.

`FormaRequestContextTest` runs Forma's real `FilterInput::sanitize()` on these values, all restored exactly:
- `John's Poll`;
- `The "Best" Course`;
- `C:\Training\Course`;
- a JSON condition with `John's \"Course\"`;
- `Learning & Development`;
- `Ẹ̀kọ́ & Training`;
- a trailing backslash, a double backslash, nested arrays.

The same test proves nothing is stripped without Forma's escaping.

Verified in real Forma through the admin endpoint: a poll titled `John's Poll — The "Best" Course at C:\Training\Course`, with that JSON as its description and options `Learning & Development`, `Ẹ̀kọ́ & Training` and `C:\Training\Course`, was stored byte-for-byte. So were the browser-created polls and the rule `Multiple-answers bonus (learners' pick)`.

#### Tests, mutations, performance and the database matrix

- **Unit:** `PollTypesTest`, `PollArchitectureTest` and `FormaRequestContextTest`, plus the updated registry and challenge tests.
- **Integration:** `PollIntegrationTestCase`, 24 tests per engine. See `tests/README.md`. Concurrency, with independent processes:
  - 4 simultaneous submissions from one learner: one response with the winning request's option, one `poll.completed`, one reward. The others got "already", with no error.
  - An admin closing the poll while 5 learners vote: every accepted vote is stored with its event, every refused vote gets 409, and a later vote gets 409.
- **Mutations:** `p5b-mutate.py` (unit + MySQL poll suite): **23 / 23 killed**.

  | # | Mutant | # | Mutant |
  |---|---|---|---|
  | 1 | tenant scope removed | 13 | Challenge not fed |
  | 2 | foreign option accepted | 14 | wrong denominator |
  | 3 | two options on single choice | 15 | Enterprise NULL isolation broken |
  | 4 | rating bounds bypassed | 16 | options editable after responses |
  | 5 | uniqueness removed (service + index) | 17 | `initPolls` removed |
  | 6 | concurrent duplicate escapes (no lock, no recovery) | 18 | results before voting |
  | 7 | `poll.completed` not emitted | 19 | reward without a stored response |
  | 8 | event written outside the response transaction | 20 | hard delete with responses |
  | 9 | controller awards XP | 21 | event time = processing time |
  | 10 | retry pays twice | 22 | learner of another tenant votes |
  | 11 | closed poll accepts | 23 | options query unscoped |
  | 12 | end-date boundary wrong | | |

- **Performance** (`GMF_PERF=1`), 10,000 responses per poll:

  | Engine | Option counts | Rating distribution | Respondents | Admin rows with results |
  |---|---|---|---|---|
  | MySQL 8 | 9.0 ms | 8.5 ms | 6.3 ms | 29.9 ms |
  | MariaDB 10.11 | 19.3 ms | 8.2 ms | 2.7 ms | 33.4 ms |
  | SQL Server 2022 | 3.7 ms | 4.4 ms | 2.8 ms | 14.0 ms |

  All of it is database aggregation.
- **Matrix** (final pre-commit run after the request-boundary fix, `tests/run-matrix.sh`), 0 failures and 0 errors on every engine:

  | Engine | Tests | Assertions | Skipped |
  |---|---|---|---|
  | MySQL 8.0 (unit + schema + infrastructure) | 772 | 7,122 | 257: the SQL Server classes, which run in their own leg, and the opt-in `GMF_PERF` measurements |
  | MariaDB 10.11 | 253 | 2,294 | 4 (`GMF_PERF`) |
  | SQL Server 2022 | 253 | 2,249 | 5 (`GMF_PERF` and "no unsigned integers") |

#### Real Forma verification (local `forma_real`, MySQL 8, unmodified core)

- **Upgrade.** A Plugin Manager update 0.5.0 → 0.6.0 added the two columns and the index. Existing data was kept: 4,064 ledger rows and 2,053 outbox rows.
- **Admin, in the browser.**
  - Created a Single choice poll (with an apostrophe, quotes and `&`), a Multiple answers poll (max 2) and an anonymous Rating scale poll with labels; the rows re-rendered in place.
  - An end date in the past is refused on the field.
  - Edited a description.
  - Created a Challenge "Real Forma Poll Fan" (trigger **Poll Completed**, 2 polls) in the real Challenge Builder.
- **Learner, in the browser.** Voted in all three: one option; two options (the third box disables at the limit); 4 stars.
  - Each card came back from the server with "Your vote", the results and the participation XP.
  - Replays with a valid token (an unknown option, a rating) got "already": the first response stands.
  - A tokenless POST is redirected by Forma's CSRF layer.
- **Database.**
  - three responses with the right options or rating;
  - three `poll.completed` rows (`response:<id>`, `raw_event gamification.poll`), processed inline;
  - participation XP 20 / 15 / 10, each once;
  - `challenge.completed` for the poll challenge (+45 XP);
  - the worker found nothing pending, 0 failed.
- **A rule on `poll.completed`.** Created through the real Rules endpoint ("Multiple-answers bonus (learners' pick)", condition poll type = multiple choice, +5 XP + badge). A second learner's vote was rewarded by the rule (+5 and the badge) and by the participation XP (+15). The Event Log shows "#10 rewarded +5 +badge".
- **Results.** The admin list shows real results: 50% / 50% / 50% for two respondents choosing two options each, and an average of 4.0.
- **Overview.** Poll participation 4.
- **No JavaScript errors.** All 14 admin pages and all 8 learner pages loaded with no JavaScript errors.

#### Remaining limitations

- **Eligibility** is all learners of the tenant, the builder's only audience ("Open to all learners").
- **Anonymity** hides identity in results only: the learner id is stored for integrity and audit, as planned. There is no per-respondent admin view.
- **Reports** still show the Poll preview data until M9.
- **HTML Purifier.** For non-god admins, Forma's HTML Purifier may still encode markup characters in submitted text before the plugin sees it. Plain text is unaffected.
- **Dates.** Polls have dates only; there is no time-of-day window, as in the builder.

#### Quiz runtime: what blocks or shapes it (as of 5B; addressed in Phase 5C below)

- The quiz schema exists (M1). The builder and runner are mock, and quiz answers and correct answers are sent to the browser (§0). Server-side scoring, attempt limits and hiding correct answers are prerequisites (the approved Poll / Quiz reward rule).
- `quiz.completed` / `quiz.passed` are not connected. Once emitted from stored attempts, the same pieces are ready to reuse: the outbox, `InlineDelivery`, the subscriber pattern (perfect bonus), the Challenge trigger list and the request-boundary fix.

### Phase 5C — Quiz runtime & persistence: COMPLETE (approved 2026-10-03)

Phase 5B was committed as `dc4231f27` ("feat(gamification): implement persistent poll runtime") and pushed to `feat/gamification-rebuild`.

Quizzes are now persistent and server-authoritative. Admins create, edit, duplicate, close, activate and delete them in the approved Quiz Builder. Learners take them in the approved Quiz Runner, but the **answer key never reaches the browser**. The runner receives the questions without any correctness when the learner starts, and sends back only the option picked per question. The server scores the attempt, decides pass / fail and perfect, and stores the attempt and its answers. It queues `quiz.completed` (and `quiz.passed` for a pass) through the Phase 4C outbox, in the same transaction. Those events feed RuleEngine, the quiz's own reward and Challenges, including Score challenges. Reports keep their preview data (see below).

#### Audit (before 5C)

| Piece | State |
|---|---|
| Schema (`quizzes`, `quiz_questions`, `quiz_options.is_correct`, `quiz_attempts`, `quiz_answers`) | **Persistent since M1**, unused. Unique `(quiz_id, user_id, attempt_number)` and `(attempt_id, question_id, option_id)`. `quizzes.title` was VARCHAR(150) while the builder allows 255. There was no column for the score in points or the maximum score. |
| Admin Quizzes list, Builder, Close / Activate / Delete, View | **Mock** (`quizCatalog`, `quizSummary`, demo toasts). The builder's badge list was hardcoded ("First Steps", "Quiz Champion"). |
| Learner Quizzes page and runner | **Mock** (`learnerQuizzes`). **Security-sensitive:** each available quiz's `questions`, **including the `correct` option index**, were embedded in a `<script type="application/json" data-gmf-quiz-data>` block. `runQuiz()` scored in the browser (`answers[i] === q.correct`) and computed the XP and perfect bonus there. Nothing was stored. |
| `quiz.completed` / `quiz.passed` | Registered but **never emitted** |
| Challenges | Quiz events deliberately **not** triggers; Score challenges limited to `test.*` |
| Overview "Quiz participation" | **Mock** value (512) |
| Reports (Quiz Performance, participation) | **Mock**, reads `quizCatalog()` / `reportParticipation()` |
| Hub | No quiz data (only an empty-state sentence) |
| Achievements "Quiz / assessment passed", "Perfect quiz score" | Editor options only; achievement evaluation is not implemented (M7), so unchanged |

#### Model (from the approved UI)

- **Builder fields:**
  - title (≤ 255) and an optional description (≤ 500);
  - 2–10 questions, each with a prompt (≤ 255) and 2–4 options (≤ 120, unique ignoring case) with **exactly one correct option**;
  - pass score (1–100 %) and attempts allowed (1–100);
  - time limit (1–180 min, or Unlimited);
  - pass reward and perfect-score bonus (0 to the reward maximum);
  - start and end date (end on or after start, not already past on create);
  - an optional badge, chosen from the tenant's **active badges**;
  - "include in leaderboard".
- **Question type.** One type only, single choice, the builder's (`question_type` "single"). Every question is worth one point: `quiz_questions.points` stays 1, and the builder sets no weights.
- **Not added:** categories (the learner category filter stays hidden), explanations and per-question feedback (not in the UI).
- **Window.** Start date 00:00:00 to end date 23:59:59, inclusive, in the LMS timezone. It is stored as local DATETIME, like polls and challenges.
- **States** (`QuizState`): stored status `active` / `closed` / `draft`, plus `archived_at` and the window.

  | State | Admin label | Learner |
  |---|---|---|
  | active, inside the window | Active | open |
  | active, before the start | Scheduled | upcoming |
  | active, past the end | Closed | closed |
  | closed by an admin | Closed | closed |
  | draft | Draft | hidden |
  | archived | hidden | hidden |

  New quizzes are active. Close (Active / Scheduled) sets "closed". Activate (Closed / Draft) sets "active", but is refused when the end date has passed or the quiz has fewer than 2 questions.

#### Answer-key security

- `quiz_options.is_correct` is read in only two places:
  - **admin editing**: the admin rows' JSON, on an admin-only page;
  - **scoring**: `QuizAttemptService::record()`, inside the submission transaction.
- `QuizRepository::questions($quiz, false)` does not even select the column. Learner-facing code always uses it.
- **Before submission** the learner receives:
  - the cards: no questions at all; title, description, counts, rules and rewards only;
  - on **Start** (POST `op=start`): each question's id and prompt, and each option's id and label. No correctness, no explanation, no ordering hint (options keep the admin's order, which is not linked to correctness).
- **After submission** the learner receives:
  - score, maximum score, percentage, passed, perfect and the XP actually earned;
  - never which answers were right (see the review policy).
- **Tests:**
  - `QuizArchitectureTest` scans the learner view, card partial, controller action and the learner quiz script. It fails on `is_correct`, `correct`, `answer_key`, `data-gmf-quiz-data`, a `questions(` call, any score / pass arithmetic in the browser, or an attempt number sent by the browser.
  - The integration test JSON-encodes the board, the start payload, the submit payload and the board afterwards, and asserts none of them carries `is_correct`, `"correct"` or the key, and that option rows are exactly `{id, label}`.
- **Real Forma.** In the real browser the page HTML, the start response and the runner DOM carried no answer key (see below).

#### Attempts, start vs submit, attempt limit

- **Start vs submit.** The approved runner has an intro screen with **Start Quiz**.
  - **Start** checks the learner may take an attempt and returns the questions without the key. It creates a **`QuizRun`**, bound to:
    - the learner, the tenant (`null` for Enterprise) and the quiz;
    - the attempt number (attempts so far + 1);
    - the **trusted start time** (the server clock, Unix seconds);
    - the fingerprint of the quiz's scoring configuration.
  - **Nothing is stored in the database**: an abandoned run uses no attempt.
  - The controller keeps the run in the learner's **server-side session**. The browser never sends an attempt number, start time, elapsed or remaining time, deadline or time limit; any such field in a request is not read.
- **Submit.** `QuizAttemptService::submit()` first checks that the run is this learner's run of this quiz in this tenant: another learner, quiz or tenant, a missing run or a malformed session value gives 409 "This quiz run is no longer valid", and a foreign quiz gives 404. It then runs **one transaction holding the quiz row lock**, the same lock every admin write takes, and reads the **submission time after taking the lock**:
  1. 404 for an unknown, archived or draft quiz.
  2. If attempt *n* is already stored, return it as **"already"**: nothing changes.
  3. Otherwise *n* must be exactly attempts + 1 (409).
  4. The quiz must be active (409); the learner must belong to the tenant (409), must not have passed already (409), and must have attempts left (409).
  5. The quiz's scoring configuration must still be the one the run started on (see "Admin edits during a run"); otherwise 409 "This quiz has been updated. Start it again."
  6. A timed quiz must be inside its deadline (see "Time limit"); otherwise 409 **"Quiz time has expired."**
  7. The answers are validated against the stored key and scored.
  8. The attempt and its answers are stored as `completed`.
  9. The events are queued.
- **Identity.** An attempt is `(quiz, learner, attempt number)`, unique in the database. A double click, refresh, network retry, POST replay or concurrent request of the same run returns the stored result ("already"). If a concurrent insert ever lost the unique race, the request reads the stored attempt back; **no raw database error reaches the learner**.
- **Immutable.** `quiz_attempts` and `quiz_answers` are in `Db::IMMUTABLE_TABLES`: no UPDATE or DELETE through the plugin's Db.
- **Attempt limit.** It is checked under the quiz lock, with the unique index as the backstop. Tabs started at the same time share attempt *n*: one is recorded and the others get "already" (its result). A forged later number gets 409.
- **A pass ends the quiz for the learner.** This is the approved card: a passed quiz shows "View Results", never "Retry". A further Start or Submit gets 409.
- **Time taken** is the submission time minus the trusted start, never negative.

#### Time limit (server-enforced)

- **Deadline.** For a timed quiz the deadline is **trusted start + the quiz's persisted time limit** (`time_limit_seconds`), computed on the server in absolute time (Unix seconds). It is therefore unaffected by DST: a run started at 01:58 Rome on 29 March ends at 03:03 Rome, five real minutes later. The deadline is never computed in JavaScript.
- **Unlimited** quizzes have no deadline.
- **Exact boundary.** A submission is accepted when `submission second ≤ deadline second` and has expired when it is later. Tested at start + 0, deadline − 1 s, exactly the deadline (accepted), and deadline + 1 s (refused).
- **The submission time** is the server clock read inside the submission transaction, after the quiz lock. The lock order is therefore the time order. Of several requests of one run, the first to get the lock decides:
  - in time: it is recorded, and the rest get "already" with its result;
  - late: every later request is late too.
  So one run can never end up both expired and recorded.
- **Expired run.**
  - The late answers are **not scored**. Nothing is stored: no attempt, no answers, no `quiz.completed` / `quiz.passed`, so no XP, badge, rule reward or Challenge progress.
  - The learner gets 409 "Quiz time has expired.". The controller drops the run from the session and answers `expired: true`; the runner shows the message and returns to its intro.
  - The card still shows the attempt as unused.
- **Attempt-consumption policy (decided).** An expired run does **not** consume an attempt. The schema has no incomplete-attempt state, and attempts are rows created only by a successful, scored submission. The same holds for an abandoned run or an expired session. The learner may Start again while attempts remain: a new run, a new start and a new deadline.
- **Client tampering.** Disabling JavaScript, changing the countdown, keeping the page open, replaying an old request or adding `started_at`, `deadline`, `remaining`, `elapsed`, `seconds_left`, `time_limit` or `attempt` fields changes nothing: none of them is read, and the start and limit come from the session run and the persisted quiz.
- **Countdown (UX only).** For a timed quiz, Start also returns `seconds_left` (the persisted limit) for display. The runner shows "Time remaining: m:ss" in the question header's existing, previously empty label slot, and "Time is up" at zero. Unlimited quizzes show nothing. No layout change.

#### Admin edits during a run

Runs live only in sessions, so the admin side cannot see them. The smallest safe solution is a **fingerprint** of everything that decides or promises a result, taken at Start:
- the questions and options (ids, text, order) and the answer key;
- the pass score, attempts allowed, time limit and start date;
- the pass reward, perfect bonus and badge.

At Submit, under the quiz lock, the current fingerprint must equal the run's. If an admin changed any of these meanwhile (still possible before the quiz's first attempt; afterwards they are locked anyway), the submission gets 409 "This quiz has been updated. Start it again.": no attempt is used and nothing is scored. A learner is therefore never scored against an answer key, pass score, time limit or reward that changed during the run. Title, description, end date and the leaderboard flag are not in the fingerprint and do not invalidate a run.

#### Answer validation and scoring (`QuizScoring`)

- **Valid submission:** exactly one option id for **every** question of the quiz, each option one of that question's own options.
- **Refused (422):**
  - a missing answer, an unknown question, a question of another quiz;
  - an option of another question, another quiz or another tenant, or an unknown one;
  - a list where one id is expected;
  - non-numeric, zero or negative ids;
  - any extra key such as `score`, `pct`, `passed`, `correct` or `points`.
- **A run of an earlier version.** If the admin rewrote the questions after the run started, the submission is refused with 409 "This quiz has been updated", never scored against a mixed key.
- **Nothing in the request but the answers is read.** The controller passes only `answers`; attempt number and start come from the session.
- **Score:** the points of the correct answers (1 each). **Maximum:** all questions' points. **Percentage:** `floor(100 × score / maximum)`, so 2 of 3 is 66% and never rounds up to a 67% pass. **Passed:** percentage ≥ pass score. **Perfect:** score = maximum.
- **Stored per attempt:** `score`, `max_score`, `score_pct`, `passed`, `is_perfect`, `correct_count`, `question_count`, `started_at`, `submitted_at`. Per answer: option and `is_correct`.

#### Review / results policy

The approved UI defines what learners see after an attempt:
- the runner's result: score / maximum and %, pass or fail, the perfect-score note, the XP earned;
- the card;
- View Results: result, best score, attempts used, reward earned, and per attempt the date, score, time and pass / fail.

It defines **no answer review**, so the default applies: score and pass / fail only. Correct answers, the learner's own per-question answers and explanations are not shown (limitation, documented). The `show_feedback` column stays unused.

#### Events

| Event | When | Occurrence | Fields | `occurred_at` |
|---|---|---|---|---|
| `quiz.completed` | every stored attempt | `attempt:<id>` | quiz_id, score (%), attempt, perfect, passed | the submission time |
| `quiz.passed` | a stored attempt whose **server** score passes | `attempt:<id>` (same attempt) | quiz_id, score (%), attempt, perfect | the submission time |

- Source `quiz:<id>`, raw event `gamification.quiz`. No answers or keys appear in the payload.
- A passing attempt emits both events.
- Both are queued **in the attempt's transaction** in the existing Phase 4C outbox; no other queue. A rollback leaves neither. A test makes the outbox refuse `quiz.passed` with a database trigger: the attempt and its `quiz.completed` are not stored either.
- After the commit they are delivered inline (`InlineDelivery`). If that fails, the event worker retries; the attempt is never reopened or erased.
- RuleEngine processing appears in the Event Log. Outbox duplicate rejection stays separate.

#### Rewards

- **The quiz's own reward follows the approved UI**:
  - the pass reward;
  - the perfect-score bonus for 100%;
  - the optional badge;
  - "a quiz pays out once — for the learner's passing attempt".
- `QuizRewardService` (an outbox subscriber, the Challenges / Polls pattern) pays them on a delivered `quiz.passed`, through RewardEngine / BadgeService only, with per-quiz keys:
  - `quiz.passed | learner | quiz:<id>`;
  - `… | perfect`;
  - the badge grant `quiz | quiz:<id>`.
- So a redelivery, retry or later passing attempt pays nothing more. It pays only for an attempt stored in this tenant, for this learner and quiz, and passed (perfect for the bonus) **by the stored score**, whatever the event says.
- `quiz.completed` pays no intrinsic reward: a failed attempt earns nothing, as the UI shows ("None — a pass is needed").
- **Rules** on `quiz.completed` / `quiz.passed` follow their own frequency, using the attempt occurrence:
  - "repeatable" pays per attempt;
  - "once" pays once per learner and quiz;
  - daily frequency uses the submission day.
- **Fail then pass:** two `quiz.completed`, one `quiz.passed`, the pass reward once.
- **Pass then pass:** the approved UI ends a quiz at its first pass, so the service refuses a second attempt. If two passing attempts exist anyway (seeded in a test), both emit both events; a repeatable rule pays twice; the quiz reward and bonus stay once. Nothing suppresses the normalized events.
- The Quiz Builder's help texts ("Points awarded for completion", "Award a badge when completed") use the card's wording: a passed quiz is "Completed".

#### Challenge integration

- `quiz.completed` and `quiz.passed` are now Challenge triggers. The unit is the quiz: two attempts of one quiz count once.
- They are also **Score challenge** triggers, next to `test.completed` / `test.passed`. The score condition reads the event's `score`, the server's percentage, never a browser value.
- The Challenge Builder offers the quiz fields: the quiz id, score, attempt, and the Yes/No perfect / passed flags.

#### Admin CRUD, edit lock, delete

- Every write is validated server-side (`QuizCatalogService`), tenant-scoped, audited (`quiz.created` / `updated` / `closed` / `activated` / `deleted` / `archived`) and holds the quiz lock.
- **Locked once a quiz has an attempt** (`LOCKED_AFTER_ATTEMPTS`): the questions, their text, options, order and correct answers, plus the pass score, attempts allowed, time limit, start date, pass reward, perfect bonus and badge. The builder disables them and shows a note; the server refuses them per field.
- **Still editable:** title, description, the end date (not into the past) and the leaderboard flag.
- **Delete:**
  - without attempts: removes the quiz, its questions and options;
  - with attempts: **archives** it, hidden everywhere, keeping attempts, answers, the key, events and rewards.
- The rows carry the answer key for Edit / Duplicate. This page is admin-only, and Duplicate never copies the lock.

#### Admin results, Overview, Hub

- **Admin results.** Participants (distinct learners) and the average score of scored attempts come from database aggregation. A quiz without attempts shows "—".
- **Summary cards:** total, active, unique participants, overall average.
- **Overview.** "Quiz participation" counts scored attempts per period, with trends.
- **Hub.** It shows no quiz data; nothing to change.

#### Tenant isolation

- Quizzes, questions, options, attempts, answers and the ledger lookup are all `{tenant}`-scoped. Questions, options and answers resolve only through the owning tenant's quiz.
- Tested for tenant A / B / Enterprise (`tenant_id IS NULL`, never 0): another tenant cannot read, edit, close, delete, start, submit, see on the board, or read questions / attempts / answers / stats.

#### Concurrency (independent processes, real servers)

| Test | Result |
|---|---|
| Five concurrent submissions of the same attempt (mixed answers) | One recorded, four "already" (all see the stored score). One attempt, one answer set, one `quiz.completed`, at most one `quiz.passed`, one reward. No error. |
| Attempt limit 1, six concurrent requests (attempt numbers 1, 1, 2, 2, 1, 3) | Exactly one attempt. The rest get "already" or 409. |
| Admin edit of the answer key vs four submissions | Deterministic. Either the edit wins (every old-version submission refused, nothing scored on a mixed key), or a submission wins (the edit refused, and the stored attempts match the key they were scored against). |
| Admin close vs five submissions | Every accepted submission is stored with its event; every refused one gets 409 and nothing. |

#### Date / DST and midnight

- **Window in Europe/Rome across the 29 March DST change.** One second before the start: 409. Exactly the start: open. Across the jump: open. Exactly the end: open. One second after: 409. Stored in LMS-local time.
- **Midnight.** Submissions at 23:59:59 and 00:00:00, processed by the worker later: a daily rule paid on both days. RuleEngine and Challenges use `occurred_at`, the submission time.

#### Schema (0.7.0)

Added only what the runtime needs, with guarded upgrades:
- `quiz_attempts.score` and `max_score`;
- index `gmf_quiz_attempts_score (quiz_id, status, score_pct)`;
- `quizzes.title` widened from 150 to 255. The new `WIDENED` generator list emits a guarded `MODIFY` on MySQL / MariaDB and a guarded `ALTER COLUMN` on SQL Server that runs only while the column is narrower.

`SchemaUpgradeTestCase` upgrades the M5-era schema on all three engines: a quiz and an attempt survive, the title is widened, the columns and index appear, and a second update is a no-op.

#### Results

- **Mutations (after the time-limit follow-up): 38 of 38 killed.** The 29 below, re-run on the follow-up code, plus nine more: time-limit check removed, deadline comparison reversed, exact deadline rejected, client timing trusted, Unlimited treated as timed, expired run emits an event, expired run consumes an attempt, run binding removed, and the admin-change fingerprint check removed.
  - First run: **29 of 29 killed** (`tests/Unit` + `MysqlQuizTest`; sources restored and checked against their pre-run hash, no residue). The first run killed 28; the survivor ("a learner of another tenant may take the quiz") had no test calling the service with a learner of another tenant in this tenant's scope. `testALearnerOfAnotherTenantCannotTakeThisTenantsQuiz` was added and the mutant re-run: killed.

  The mutants:
  - answer key exposed to the learner (runner questions with `is_correct`)
  - answer key on the learner card
  - browser score trusted
  - browser `passed` flag trusted
  - foreign option accepted
  - attempt limit bypassed
  - duplicate submission scores twice (attempt identity ignored)
  - `quiz.completed` omitted
  - `quiz.passed` emitted on failure
  - `quiz.passed` omitted on pass
  - outbox written outside the attempt transaction
  - controller pays XP directly
  - retry pays twice (a reward key per delivery)
  - quiz reward paid per attempt, not per quiz
  - quiz reward paid without a stored passing attempt
  - tenant scope removed
  - Enterprise NULL isolation broken
  - a learner of another tenant may take the quiz
  - closed quiz accepts attempts
  - admin edit changes the answer key after attempts
  - delete removes a quiz with attempts
  - retake after a pass
  - submission without the quiz lock
  - Challenge ignores `quiz.completed`
  - Challenge ignores `quiz.passed`
  - Score challenge trusts a client score
  - midnight uses worker time
  - percentage rounds up to a pass
  - JS init function removed (`initQuizzes`)
- **Performance** (`GMF_PERF=1`, 10,000 attempts / 5,000 learners / 30,000 answers):

  | Engine | Admin results | Score / pass totals | Learner attempt lookup | Learner board | Admin rows | One submission | Overview |
  |---|---|---|---|---|---|---|---|
  | MySQL 8.0 | 12.6 ms | 12.6 ms | 0.8 ms | 21.5 ms | 22.5 ms | 18.2 ms | 6.3 ms |
  | MariaDB 10.11 | 12.5 ms | 11.5 ms | 0.6 ms | 22.2 ms | 25.1 ms | 12.4 ms | 3.0 ms |
  | SQL Server 2022 | 10.1 ms | 15.2 ms | 1.4 ms | 14.6 ms | 22.9 ms | 84.4 ms | 2.8 ms |

  All aggregates run in the database; nothing loads attempts into PHP.
- **Matrix** (clean run, `tests/run-matrix.sh`), 0 failures and 0 errors:

  | Engine | Tests | Assertions | Skipped |
  |---|---|---|---|
  | MySQL 8.0 (unit + schema + infrastructure) | 881 | 8,654 | 300: the SQL Server classes, which run in their own leg, and the opt-in `GMF_PERF` measurements |
  | MariaDB 10.11 | 295 | 2,833 | 5 (`GMF_PERF`) |
  | SQL Server 2022 | 295 | 2,769 | 6 (`GMF_PERF` and "no unsigned integers") |

- **JavaScript regression.** Byte-compared against `dc4231f27`:
  - admin: 31 of 33 functions identical (changed: `initQuizzesTable`, `initQuizBuilder`);
  - learner: 5 of 7 identical (changed: `initQuizzes`, `runQuiz`);
  - Poll, Challenge and Reports JS are unchanged; CSS, core, charts and icon scripts are unchanged.
  - The init-function guard test still passes.

#### Real Forma verification (local `forma_real`, MySQL 8, unmodified core)

- **Upgrade.** A real Plugin Manager update 0.6.0 → 0.7.0 widened the title, added the two columns and the index, and kept the data: 4,070 ledger rows, 2,072 outbox rows, 4 polls.
- **Admin, in the browser.**
  - Created `Real Forma: John's "Best" Quiz` with a JSON / `&` description and 3 questions: one with 3 options, one with 2, one with 4 (prompts with `C:\Training\Course` and `Ẹ̀kọ́ & Training`). The correct answers were set with the builder's radios. Pass 60%, 2 attempts, 5 min, +30 XP, +10 perfect bonus, badge from the real list. The key was stored byte-exact.
  - A forged pass score of 101 was refused on the field.
  - Edited the description.
  - Created rules on `quiz.completed` (+2) and `quiz.passed` (score ≥ 60: +5 + badge) through the real Rules endpoint.
  - Created a Challenge "Real Forma Quiz Starter" (trigger **Quiz Completed**) in the real wizard, and a Score challenge "Real Forma Quiz Ace (90%+)" on `quiz.passed`.
- **Learner, in the browser.**
  - The page HTML, the start response and the runner DOM contained **no** `is_correct` / `correct` / question data.
  - A failing attempt (1 / 3, 33%), then a retake with a perfect pass (100%).
  - A same-session replay of the submission, even with all-correct answers, returned "already" with the stored 66% for a third learner.
  - From a new session, a submit is refused ("run expired"), Start says "already passed", and forged `attempt` / `score` / `passed` fields are ignored.
  - A tokenless POST was blocked by Forma's CSRF layer.
  - A second learner failed twice; the card shows "Not passed", and a third Start got 409 "no attempts left".
  - View Results shows both attempts and "+40 XP earned".
- **Database.**
  - 5 attempts with the server's score, maximum, percentage, pass and perfect flags, and their 15 answers with `is_correct`;
  - 5 `quiz.completed` and 2 `quiz.passed` (`attempt:<id>`, submission time), all processed;
  - Event Log: 5 `quiz.completed` and 2 `quiz.passed` rows, rewarded;
  - ledger: rule +2 per attempt, rule +5 + badge on the pass, quiz +30 and the +10 perfect bonus once, challenge +25 (Quiz Starter, all three learners), Score challenge +35 (only the 100% learner).
- **Admin after attempts.**
  - The rows show 3 participants and a 40% average; the summary shows 3 unique participants and 40%.
  - The builder shows the lock note with the questions and scoring fields disabled.
  - A forged answer-key change was refused (422, "questions").
- **Overview.** Quiz participation 5.
- **Time limit (follow-up).**
  - Created "Real Forma Timed Quiz (1 min)" and "Real Forma Unlimited Quiz".
  - Start answered `seconds_left` 60, and the runner showed "Time remaining: 0:59" in the question header. An on-time submission was recorded (+12 XP, rules, events).
  - A second learner started, tampered with the countdown text, waited 65 s and submitted through the UI: 409 "Quiz time has expired.", and the runner returned to the intro.
  - Another run, also 65 s late, sent forged `started_at`, `deadline=2099-01-01`, `remaining=600`, `elapsed`, `seconds_left`, `time_limit=999` and `attempt` fields with all-correct answers: still 409 expired.
  - The database had no attempt, no outbox row and no ledger row for those runs, and the card still showed the attempt as unused.
  - The Unlimited quiz returned no `seconds_left`, showed no countdown and submitted normally.
  - No JavaScript errors.
- **No JavaScript errors** on the admin Overview, Quizzes, Polls, Challenges, Rules, Reports and Event Log pages, or on the learner Hub, Quizzes, Polls and Challenges pages.

#### Remaining quiz mocks (Reports compatibility only)

- `GamificationMockData::quizCatalog()`, `quizAttempts()` and `quizAttemptXp()` are kept **only** for the mock Reports page: its quiz filter, Quiz Performance and the participation preview via `reportParticipation()`. They are labelled "REPORTS COMPATIBILITY ONLY" and carry no questions or answers.
- Their consumers are `GamificationReports.php` (lines 259 and 637) and `reportParticipation()`. Reports output is unchanged.
- **Removed:** `learnerQuizzes`, `quizQuestionSets`, `quizQuestionBank`, `quizQuestions`, `quizStatuses`, `quizFilters`, `quizSummary` and `QUIZ_PARTICIPANTS`.
- Other mock rows that merely *mention* quizzes remain unchanged in unrelated previews: the Activity / Event Log / Leaderboard samples and the badge and achievement catalog samples.

#### Remaining limitations

- **No answer review.** Learners see score and pass / fail only.
- **No retake after a pass**, per the approved card.
- **Runs live in the learner's session.** A session that expires, or a session change between Start and Submit, gives "Start the quiz again", and no attempt is used.
- **Admin edits during a run.** Because an admin cannot see open runs, an admin change to a not-yet-taken quiz makes open runs restart rather than blocking the admin.
- **The countdown is approximate:** it runs on the browser clock from Start. The server decides.
- **Include in leaderboard** is stored and editable but has no effect: its ranking semantics are undefined (M7, unresolved).
- **Reports** still show the quiz preview data until M9.
- **Achievement types** "Quiz / assessment passed" and "Perfect quiz score" are evaluated since M7, from the stored server-scored attempts.
- **HTML Purifier** may encode markup characters for non-god admins (as in 5B).

### M7 — Achievements & Leaderboards runtime: COMPLETE (approved 2026-10-04)

Phase 5C was committed as `993254265` ("feat(gamification): implement persistent quiz runtime") and pushed to `feat/gamification-rebuild`.

Achievements now make progress and unlock by themselves, from trusted data only. Leaderboards are real: ranked, counted and paged in the database for the tenant. The learner Achievements page, the Hub (rank, mini leaderboard, achievement counters), the learner Leaderboard, the admin Leaderboards page and the Overview's "Top learners" read this data. Reports and Activity are untouched (still preview data).

#### Audit (before M7)

| Piece | State before M7 |
|---|---|
| Achievement catalog, admin CRUD, unlock (`AchievementService`: unique `(achievement_id, user_id)`, XP key `achievement.unlocked / achievement:<id>`, badge via BadgeService, celebration row) | **Persistent (M5)** |
| Achievement progress | **Missing**: nothing computed progress or unlocked automatically; the learner card showed "locked" unless an admin unlocked it |
| Learner Achievements page, Hub achievement counters | **Real (M5)**, on the unlock rows only |
| Learner Leaderboard, Hub rank and mini leaderboard | **Mock** (`learnerLeaderboard`, `learnerHub`, `leaderboard()`) |
| Admin Leaderboards (configuration + standings) | **Mock**: standings `leaderboardStandings()` (124 learners), Save = demo toast; the period / scope lists did not match the real settings |
| Overview "Top learners" | **Mock** (`leaderboard()`) |
| Leaderboard settings (`module_leaderboards`, `leaderboard_default_period / _scope / _anonymize / _show_department`, `leaderboard_visibility`) | **Persistent (M3)**, saved on the Settings page, but nothing read them |
| `leaderboard_cache` | Table exists (M1), unused (still unused: not needed, see Performance) |
| Streaks (`user_state.current_streak / longest_streak`) | Columns exist, **never maintained** (streak service not started) |
| Department | **No source**: Forma has no department field; its org chart allows several memberships and is empty in the test LMS |
| Quiz "Include in leaderboard" | Stored since 5C, no effect |

#### Badges vs achievements

There is still **one badge system** (BadgeService). An achievement may *reward* a badge (granted through BadgeService with source `achievement:<id>`, once), and the type "Badge earned" *counts* held badges. Neither creates a second badge store. Overlaps:
- an achievement whose reward badge is also counted by a "Badge earned" achievement unlocks both, in one evaluation (chained, below);
- a badge granted by a rule and an achievement with the same badge reward hold it once (BadgeService's grant key and `max_obtainable` decide);
- revoking a badge does not revoke an achievement that counted it (historical, below).

#### Types, sources and evaluation

Every type is **derived**: its progress is re-counted from its source on every evaluation, so a duplicate, late or reordered delivery cannot add progress. The event only says *when* to look and *when it happened*.

| Type | Trusted source (`AchievementSourceRepository`) | Event that usually completes it |
|---|---|---|
| `course_completion` | Forma enrolments with status 2 (`learning_courseuser`); scope "All courses" | `course.completed` |
| `lo_completion` | Forma LO tracking rows `completed` / `passed` in a course (`learning_commontrack` + `learning_organization`). Object type scope: video → `video`, SCORM → `scormorg`, document → `item` + `htmlpage`, test → `test`, poll → `poll` | `lo.completed` |
| `quiz_passed` | Gamification: distinct quizzes with a server-scored passing attempt (`quiz_attempts.passed`, `score_pct` ≥ min score). Course tests: distinct Forma tests passed by Forma's own rule (as the `test.passed` adapter: `passed`, or `valid` with score + bonus ≥ required). With a minimum score, only percentage tests (`point_type` 1) can show it; a points test's percentage is not stored, so it does not count. "Any" = both | `quiz.passed`, `test.passed` |
| `perfect_quiz` | Distinct gamification quizzes with a server-scored 100 % attempt (`quiz_attempts.is_perfect`); a retake of the same quiz does not add one. Course tests are not counted (the type has no scope) | `quiz.passed` |
| `badge_earned` | Held (not revoked) badges: distinct badges (any / category), or the grants of one specific badge (a repeatable badge counts each grant) | any rewarded event |
| `level_reached` | 1 once the learner's level (LevelService on the balance) is at or above the target level | any rewarded event |
| `xp_earned` | Lifetime earned, `user_state.xp_earned_total` (a deduction does not lower it; a reversal of an award does) | any rewarded event |
| `certificate_earned` | Forma course + aggregated certificate assignments | `certificate.earned` |
| `poll_answered` | Stored poll responses | `poll.completed` |
| `learning_streak`, `learning_hours` | **No trusted source** (streaks are not maintained; learning time has no agreed source). Never evaluated: learners see them locked; the admin row says "not tracked yet" | — |

**When it runs** (`AchievementEvaluator`, an `EventSubscriber`):
- For every event the outbox delivers, **last** in `EventSubscribers::for`, so it sees the rule, challenge, poll and quiz rewards of that same event.
- From trusted server code through `evaluate($userId, $at)`.
- **Never on a page view.** A learner whose data already meets a target, for example an achievement created after they completed the course, unlocks on their next delivered event (even a sign-in). Until then the card shows the last recorded progress.

**Every current XP-changing path, and whether it triggers evaluation** (all `RewardEngine` / `BadgeService` callers in `src` and `Features`):

| Path | How it is reached | Evaluation |
|---|---|---|
| RuleEngine rule rewards (XP, badge) | an LMS / plugin event through the outbox | yes: the evaluator runs after the rules for the same event |
| ChallengeRewardService (completion reward, badge) | `challenge.completed`, queued by ChallengeEngine and delivered right after | yes, for that event |
| PollRewardService (participation XP) | `poll.completed` | yes |
| QuizRewardService (pass reward, perfect bonus, badge) | `quiz.passed` | yes |
| AchievementService unlock rewards (XP, badge) | inside an evaluation | yes: the evaluation's next pass |
| Manual award / deduction, reversal (`RewardEngine::award/deduct/reverse` with an actor), manual badge grant, manual achievement unlock | **no UI calls them yet** (the admin Learners page is still a preview) | not triggered. **Integration requirement:** the future manual-adjustment UI calls `AchievementEvaluator::evaluate($user, now)` after its commit. The leaderboard needs nothing: it reads the balance. |
| Level ladder edit (`LevelCatalogService` re-projection) | admin Levels page | changes levels, not XP; "Level reached" re-evaluates on the learner's next event |

**One evaluation of a learner:**
1. If nothing is open, it stops without writing.
2. `RewardEngine::prepare()` makes sure the learner's state row exists.
3. In one transaction holding that row's lock, it counts each open achievement. Progress below the target is recorded in `user_achievements.current_progress`; the lock means a slower run cannot overwrite newer progress. Achievements at or above the target are collected.
4. Each collected achievement, not yet unlocked in this run, is unlocked through `AchievementService::unlockAutomatic($user, $id, $eventTime)`: the achievement row lock plus the unique row, so it unlocks once. Its XP and badge go through RewardEngine and BadgeService with the existing per-achievement keys.
5. An unlock can complete another achievement (its badge or XP: "Badge earned", "XP earned", "Level reached"), so it repeats until a pass unlocks nothing. Each achievement unlocks at most once per run, so this terminates even if storage disagreed. Together with the unique row, that is the reward-loop protection.

**Identity.** `(tenant, learner, achievement)` is protected by the database: achievement ids belong to one tenant, and `user_achievements` is unique on `(achievement_id, user_id)`. A manual and an automatic unlock share it. Replays, retries and concurrent runs find the row and return `duplicate`. The XP key carries no attempt or time, so a reward is paid at most once even if a row were re-created.

**Earned time (one canonical basis).**
- `unlocked_at` is the delivered event's occurrence instant (UTC in the outbox), converted with PHP's `DateTimeZone` to the LMS time zone, PHP's default zone, which Forma sets from its regional settings. That is the basis of every PHP-written plugin timestamp (badge `awarded_at`, quiz and poll times).
- It is DST-aware: there is no fixed-hour arithmetic. Tested in Europe/Rome: 00:30 UTC on 2026-03-29 → 01:30 CET, 01:30 UTC → 03:30 CEST.
- The page shows the date with PHP's `date()` in the same zone.
- A replay never moves it, and the outbox's processing time is not used.
- **Real Forma:** PHP is Africa/Lagos (+1) and the database is UTC. gmf_learner signed in at 20:45:17 UTC, and `unlocked_at` = 21:45:17 = the Lagos sign-in time, which is correct. The reward's ledger `created_at` shows 20:45:17 because the ledger's `created_at` is the database clock (next item), not an offset error in `unlocked_at`.

**Revocation is historical** (no product rule defines automatic revocation, so none is invented).
- An unlocked achievement stays unlocked when its source goes down (a badge revoked, XP deducted or reversed, a level lost, a course reset).
- An unlock an admin revoked is history and is not re-earned automatically.
- **Unearned** achievements follow the current authoritative value at the next evaluation:
  - "XP earned" counts lifetime earned (`xp_earned_total`): a deduction does not lower it, a reversal of an award does (RewardEngine's M4 rule; a reversal applied when the balance is already 0 takes back nothing);
  - "Level reached" uses the current level from the balance, so a deduction can take an unearned level target back to 0;
  - progress can therefore go down.
- Tested: `testDeductionsAndReversalsAgainstXpAndLevelAchievements`, `testRevocationIsHistoricalAndRevokedUnlocksAreNotReEarned`.

**Card state** (`LearnerCatalogService::achievements`, server-side): `earned` (unlock row), `in_progress` (recorded progress > 0, shown as `current / target`), or `locked` (goal only). Untracked types are always `locked`. The Hub counters read the same rows.

**Admin.** The catalog rows show real unlock counts (revoked unlocks excluded) and "not tracked yet" for untracked types. Summary cards were already real (M5).

#### Leaderboards

**Metric (plan §22, the XP the learner sees):**
- **All time:** the effective balance `user_state.xp_total`. RewardEngine keeps it equal to `SUM(xp_ledger.applied_amount)` in the same transaction as every ledger row, so manual adjustments, deductions and reversals are in it at once.
- **This month / This week:** `SUM(applied_amount)` of the ledger rows created in the calendar month or ISO week (Monday 00:00), in server local time. Deductions and reversals made in the period lower it. A learner whose period sum is 0 or less is not on that board.
- **Lifetime earned is not ranked**: it would ignore deductions and reversals.

**Board.** A learner is on the board when they are a Forma user of the tenant (`core_user`, matched on its tenant column where Forma has one), active (`core_user.valid = 1`), and their metric is above 0. A deleted user has no `core_user` row and is not ranked. A learner with no XP sees "not on the leaderboard yet".

**Ranking (identical on MySQL, MariaDB and SQL Server).**
- Competition ranking: 1 + the number of board learners with a strictly higher metric. Equal metrics share a rank (1, 2, 2, 4).
- Order: metric descending, then learner id ascending. This is a fixed, engine-independent order inside a tie; ranks do not depend on it.
- No window functions (`RANK() OVER`): the rank of any metric value is one `COUNT`.

**Paging (database).**
- The page is fetched with `LIMIT` / `OFFSET-FETCH` in that order.
- The first row's rank is counted on the whole board, so a page starting inside a tie keeps the tie's rank; each later new value's rank is its position.
- A search narrows the rows but keeps global ranks: each value is counted on the whole board.

**Current learner.**
- Matched by the signed-in user id, server-side, and flagged `is_you`.
- On the full board, when they are not on the shown page and no search is active, their row (with its global rank) is pinned under the page.
- **Hub mini leaderboard:** exactly five entries including the learner when ranked. That is the top five, or the top four plus the learner's own row (pinned, with the real rank), even inside a tie that pushes them below 5th. The Hub rank and mini leaderboard are **all time**, to match the balance the Hub shows.

**Tie and rank tests** (all three engines): equal XP shares a rank and the next rank skips (1, 2, 2, 4); the order inside a tie is the learner id; a page starting inside a tie keeps the tie rank; a search keeps global ranks; the pinned row keeps the global rank; the Hub mini leaderboard stays at exactly five with the learner pinned, even when tied at rank 4 but 7th in order.

**Filters.** The existing ones only: period (All time / This month / This week, default from Settings), name search (first, last or "first last"; `LIKE` wildcards escaped; usernames are not searchable) and page (10 rows). The scope select shows only "Global": there is no department source (see Unresolved).

**Privacy.**
- Rows carry the display name, initials, level, XP, badge count and streak. Never the user id, username or e-mail. The privacy is enforced in the server DTO, not the view: a test JSON-encodes the anonymized page and Hub and asserts that no other learner's first, last or full name, username, e-mail or internal id appears, and that no `id` / `user_id` / `email` / `username` key exists.
- **Anonymize:** other learners show as initials ("J. D."), the viewer keeps their name, on the full board and the Hub. A name search then finds only the viewer's own row, since searching others' real names would reveal them.
- **Visibility:**
  - "Admins only" and Leaderboards module off: learners get no standings (an empty state; the Hub rank and mini card are hidden);
  - "Learner and their own row only": learners see only their own row, with its real rank.
- Admins see real names on the admin page (it already showed both).

**Levels and badges in rows.** The level is the stored projection (`user_state.level_id`, kept by RewardEngine / LevelService); no level maths is repeated. The badge count is distinct held badges. The streak column shows the stored `current_streak`, which is 0 for everyone until a streak service exists.

**Clocks (period windows).**
- Ledger `created_at` is the database's `CURRENT_TIMESTAMP`. That is the server's zone, or, with Forma's `set_mysql_tz`, the fixed UTC offset PHP had when the connection opened. Real Forma here: database UTC, PHP Africa/Lagos.
- `LeaderboardService::window()` builds the boundaries as DST-aware dates in the LMS time zone (month: the 1st at 00:00; week: Monday at 00:00, so a DST week is 167 or 169 hours).
- `LeaderboardRepository::databaseClock()` converts each boundary instant to the database's wall clock, using the database's offset from UTC (measured once per request from `CURRENT_TIMESTAMP`, rounded to 15 minutes). No hard-coded hour.
- Tested on all three engines (Europe/Rome, database UTC): exact month and week starts, one second before, the last second before Monday midnight, and both sides of the 2026-03-29 DST change. On MySQL / MariaDB the same instants are also tested with the database session at UTC+05:00.
- **Limit:** with `set_mysql_tz` on and a DST change, rows written before the change carry the older offset. That is a property of the stored data.

**Admin Leaderboards.**
- The configuration panel shows and **saves** the tenant's real settings (POST `op=config`, `LeaderboardConfigHandler`: manage permission, CSRF, SettingsService validation and audit): enabled, show department, anonymize, default period (all-time / month / week) and default scope (global / department / course), the Settings page's options.
- The switches still preview their effect on the table.
- The standings are the real board for the default period, with real names, searched and paged on the server (GET links).
- Export stays a demo (server-side standings export is a later milestone).

**Overview.**
- "Top learners" is the all-time top five from the same service.
- **Total XP Awarded** is now real: `SUM(applied_amount)` of the ledger's **award** entries (automatic and manual awards) created in the period, for this tenant only (Cloud `tenant_id = tenant`, Enterprise `tenant_id IS NULL`), with the same per-period values and trend as the other real KPIs and the same database-clock window conversion.
  - **Gross, not net.** The plan does not define gross or net explicitly, but the existing UI separates the two: Reports call the net figure "XP earned" ("Net XP … recorded in the ledger"), while this card says "XP **awarded**", the ledger's own word for award entries.
  - Deductions and reversals are therefore not subtracted; net XP stays the Reports' "XP earned".
- **Active learners** has no agreed meaning ("active" how?), so it no longer shows a fabricated number: the card shows "— Not tracked yet". No definition was invented.

**Concurrency.**
- A ranking read is one query per page (plus one COUNT for the first rank), so a read racing reward writes sees each learner's committed balance.
- A concurrency test runs six reward writers and two readers making 15 reads each. Every read was internally consistent (non-increasing XP, ranks following competition ranking), and the final board equals the balances.

**Performance** (`LeaderboardPerformanceTestCase`, `GMF_PERF=1`: one tenant, 10,000 ranked learners, 100,000 ledger rows over three months; ranks checked against a PHP recomputation):

| ms (warm), final run | MySQL 8.0 | MariaDB 10.11 | SQL Server 2022 |
|---|---|---|---|
| All time, page 1 / page 500 | 102 / 123 | 43 / 68 | 27 / 45 |
| **This month**, page 1 / page 500 | **390 / 422** | **533 / 577** | 157 / 214 |
| **This week**, page 1 / page 500 | **296 / 315** | **498 / 499** | 133 / 155 |
| Current-user rank (own row + COUNT) | 31 | 8 | 7 |
| Hub (rank + mini top 5 + board size) | 103 | 45 | 27 |
| Name search | 42 | 83 | 73 |
| Admin standings page 250 / Overview top 5 | 103 / 66 | 51 / 16 | 36 / 13 |
| One achievement evaluation (10 open achievements) | 8 | 5 | 19 |

The period boards are the slowest reads: about 0.3–0.6 s on MySQL / MariaDB, against about 0.15–0.2 s on SQL Server. Every read re-aggregates the period's ledger rows (index `gmf_ledger_created (tenant_id, created_at)`); in this test every one of the 100,000 rows falls in the month. That is acceptable at this size. `leaderboard_cache` stays unused and is the option if a tenant's period grows far beyond it.

Period boards aggregate the period's ledger rows on every read (index `gmf_ledger_created (tenant_id, created_at)`). `leaderboard_cache` was not needed at this size; it remains the option if a tenant's period grows far beyond 100,000 rows.

#### Final product decisions (approved 2026-10-04)

1. **Total XP Awarded (canonical definition):** the sum of the applied amounts of **positive award ledger entries** (automatic and manual awards), for the selected period and the trusted tenant. Deductions and reversals are **not** subtracted. Net XP metrics belong to Reports where appropriate (for example "XP earned").
2. **Department: unsupported for now.**
   - Forma has no canonical department field, and a user may belong to several org-chart nodes.
   - The plugin does not map org-chart nodes to departments. Department filters, columns and the "My department" scope are hidden rather than showing fabricated or ambiguous values.
   - A future organisation / department mapping decision is required before any department feature.
3. **Quiz "Include in leaderboard": reserved / unresolved.**
   - The flag stays persisted with **no runtime effect**, and no semantics are invented.
   - It remains reserved until product requirements say whether it means a quiz-specific score leaderboard, control of the quiz's XP contribution, leaderboard eligibility, or something else.
   - This did not block M7.

#### Quiz "Include in leaderboard": UNRESOLVED (stop condition)

The plan defines it only as "optional leaderboard inclusion", and the builder's help text says "Best score contributes to overall standing". The leaderboard metric, set by the plan and the approved UI, is **XP**: a quiz's XP already counts like all XP, through the ledger. Two readings are possible:
1. a quiz's *score* adds to an XP standing (what unit? how combined with XP?);
2. the flag *excludes* that quiz's XP from the standing (which then no longer equals the balance the learner sees, against §22).

Neither is defined, so **the flag is stored and editable but has no effect**, and no semantics were invented. The two mutants for it (flag ignored / wrong scope) do not apply. Product decision needed.

#### Other unresolved / limitations

- **Department** (column, "My department" scope, default scope "department"): Forma has no department field and the plugin has no agreed org-chart mapping (a learner can belong to several nodes). The column and the scope are not shown; a saved "department" or "course" default scope falls back to Global.
- **Streak column / Hub streak card:** no streak data yet (the streak service is a later phase); the column shows 0, and the Hub's streak card is still the preview.
- **`learning_streak` / `learning_hours` achievements:** not evaluated (no trusted source).
- **Retroactive qualification** unlocks on the learner's next delivered event, never on a page view.
- **Manual adjustments** (no UI yet) must call `AchievementEvaluator::evaluate()` when the Learners admin lands. The leaderboard needs nothing: it reads the balance.
- **Active learners** (Overview): no agreed definition; shown as "— Not tracked yet", not a number.

#### Mock removal

- **Removed:**
  - `learnerLeaderboard()`, `leaderboard()`, `LEADERBOARD_PERIODS`, `LEADERBOARD_PER_PAGE`;
  - the Hub mock's ranking (`rank`, `rankedTotal`, `leaders`, `you` now come from LeaderboardService).
- **Kept for Reports only (M9)**, relabelled: `leaderboardStandings()`, `leaderboardConfig()`, `leaderboardDepartments()`. Consumers: `GamificationReports.php` (lines 237, 615, 617).
- **Still preview, outside M7:**
  - Hub streak and recent activity (`learnerHub`);
  - Activity pages;
  - Learners admin (`learnerDirectory`, `learnerProfiles`, …);
  - Overview charts, analytics, recent activity and "Active learners";
  - Reports datasets.

#### Files

- **New:**
  - `src/Services/AchievementEvaluator.php`, `src/Repositories/AchievementSourceRepository.php`;
  - `src/Repositories/LeaderboardRepository.php`, `src/Services/LeaderboardService.php`;
  - `src/Admin/LeaderboardConfigHandler.php`;
  - tests: `tests/Infrastructure/{M7IntegrationTestCase, AchievementRuntimeIntegrationTestCase, LeaderboardIntegrationTestCase, LeaderboardPerformanceTestCase}` + MySQL / SQL Server classes, `tests/Unit/M7ArchitectureTest.php`.
- **Changed:**
  - `AchievementService` (trusted earned time, race-safe unlock write), `AchievementRepository` (progress, open achievements, learner lock), `EventSubscribers`, `LearnerCatalogService` (card state);
  - `AchievementPresenter` ("not tracked yet");
  - `OverviewMetrics` (Total XP Awarded) and the Overview view (Active learners "Not tracked yet");
  - both controllers;
  - learner Achievements / Hub / Leaderboard views, admin Leaderboards / Overview views;
  - `gamification-admin.js` (`initLeaderboardAdmin` only);
  - `GamificationMockData`;
  - `grant-worker.php` (`evaluate` / `award` / `rank`).
- No schema change, no Forma core change.

#### Verification

- **Final matrix** (after every change; the code hash was unchanged during the run; `tests/run-matrix.sh`):
  - MySQL 8.0 (unit, architecture, schema, infrastructure): 941 tests, 9,570 assertions, 328 skipped (SQL Server and opt-in performance tests);
  - MariaDB 10.11: 322 tests, 3,446 assertions, 6 skipped;
  - SQL Server 2022: 322 tests, 3,383 assertions, 7 skipped;
  - 0 failures, 0 errors.
  - The M7 suites are included: achievement runtime 12, leaderboards 14, M7 architecture 6.
- **Performance:** above, run on the three engines after the final matrix.
- **Mutation testing** (`p7-mutate.py`, suites: Unit + MySQL achievement runtime, leaderboard, learner catalog):
  - **40 generated, 39 killed, 1 equivalent (#10), 1 replacement (#11, killed), 0 surviving non-equivalent.** Every killed mutant failed a named test; no kill is a crash.
  - Restoration verified: the tracked diff hash matched before and after the run, all 33 changed or new plugin files matched their checksums, and the residue search was clean (no test-only bypass, `getenv`, request superglobals or randomness in production code).
  - **#10, equivalent:** "Admin-revoked unlock re-earned", with the guard removed only in `AchievementRepository::openFor()`. The revoked achievement is collected again, but `AchievementService`'s own check still answers `duplicate`, and the progress update is a no-op on an unlocked row, so nothing observable changes.
  - **#11, replacement:** the authoritative check in `AchievementService::unlock()` (plus the open set, so it is reached) now treats a revoked unlock as open. Killed behaviorally by `testRevocationIsHistoricalAndRevokedUnlocksAreNotReEarned`, which saw the achievement re-earned.
  - Its first run hung: the evaluator looped because the unlock wrote nothing yet reported "granted". So the evaluator now never re-unlocks an id within one run, which also hardens production against inconsistent storage.
  - **Mutants:**
    - achievements: scope; duplicate protection; client progress; client earned flag; perfect from the browser / not the server flag; retry double earn; reward paid twice; stale XP; earned time = processing time; revoked re-earned (#10 equivalent, #11 replacement); evaluator not registered; evaluator before rewards; achievement concurrency (locks removed); course-test bonus; page view evaluates; earned time stored in UTC;
    - leaderboards: tenant filter; Enterprise as 0; rank order; ties; tie order; current learner omitted; mini top 5 losing the learner; manual XP not changing rank; pagination resetting rank; inactive / deleted eligible; period ignored; period not converted to the database clock / DST; anonymize ignored; anonymized search; own-row visibility; wildcard escaping; rows exposing ids; Hub back on mock ranking;
    - KPIs: Total XP Awarded netting deductions; Total XP Awarded tenant filter; Active learners fabricated;
    - JS: init removed.
  - The two Quiz-flag mutants (ignored / wrong scope) do not apply: the flag has no implemented semantics.
- **JavaScript:** byte-compared against `993254265`. Only `initLeaderboardAdmin` changed (32 other functions identical); the learner, core, charts and icon scripts and the CSS are byte-identical.
- **Real Forma, final recheck after every source change:**
  - gmf_learner signed in again (duplicate evaluation): the achievement ledger rows stayed at 2 per learner and `unlocked_at` unchanged; the cards were locked "Steady", in-progress "Three courses 1 / 3", and earned "First course", "Perfectionist" and the chained "XP 385", "Earned Oct 3, 2026".
  - gmf4c_a's first sign-in since M7 recorded "XP 385" 102 / 385 (26 %) with the others locked. The Hub showed "Rank #6 of 1,022" and four leaders plus "#6 You".
  - A deduction moved gmf5a_b from 483 to 40, into the 40-XP tie at rank 8. The full board pinned "8 … · You" under page 1; the Hub showed four leaders plus "#8 You".
  - The other-tenant learner (tenant 99, 99,999 XP) stayed invisible on the board, the Hub and the Overview top five.
  - Anonymize, saved through the admin button (200), showed "G. F." … to gmf_learner, who kept their own name; it was then saved off.
  - Overview: Total XP Awarded 42,233 = the SQL sum of the Enterprise award entries of the last 30 days; the deduction and the other tenant's row did not change it. Active learners showed "— Not tracked yet". Top learners were real.
  - Clean-up: the deduction was reversed (483 again), the tenant-99 rows were removed (0 left), and anonymize is off. The five "M7 …" achievements and their real unlocks stay as product data (unlock rows are history).
- **Real Forma, first pass** (MySQL 8, Enterprise, plugin 0.7.0, 1,022 ranked learners):
  - **Achievements.** Five achievements were created through the admin page's real endpoint. Before any sign-in, nothing was unlocked: a page view never evaluates.
    - gmf_learner's sign-in (a real `user.login` event, delivered inline) unlocked "First course" (+20 XP) and "Perfectionist" (from the 5C perfect attempt). In the same run, it unlocked "XP 385" (+5 XP, chained: 369 + 20 ≥ 385).
    - "Three courses" recorded 1 / 3 and showed "1 / 3, 33 %". "Steady" (streak) stayed "Locked, Goal: 7"; the admin row says "7 days · not tracked yet".
    - The Achievements page showed "Earned Oct 3, 2026". `unlocked_at` = the sign-in time (server local).
    - The Hub showed "Achievements 3, +3 this month". The admin rows showed "2 learners" after a second learner's sign-in.
  - **Leaderboard and Hub.**
    - gmf_learner: Hub "Rank #3, Out of 1,022 learners". The mini leaderboard had five rows including "3 You 394".
    - Ties: 1,000+ learners at 40 XP all showed rank 9 (then 8).
    - Page 2: rows at the tie rank, then the pinned "3 Lena Learner · You" row.
  - **Manual adjustments** (RewardEngine `manualDeduction`, no UI exists):
    - gmf5a_b dropped from rank 2 (458) to rank 8 (65, after its own +25 achievement unlocks at sign-in), at once;
    - a second deduction to 40 put the learner inside the 40-XP tie, after 1,000 lower ids: the full board pinned "8 … · You" below page 1, and the Hub showed four leaders plus "#8 You";
    - both deductions were reversed afterwards (balance back to 483 = 458 + 25).
  - **Admin.**
    - The Leaderboards standings were real (1,022 learners). A server search for "bulk" showed page 2 as "Showing 11–20 of 1,000".
    - Saving "Anonymize" through the page's button returned 200 and was stored. The learner board and Hub then showed "G. F.", "O. S." … and the viewer's own name, and the setting was reverted.
    - The Overview showed the real top five.
  - **Tenant isolation:** a state + ledger row of another tenant (tenant 99, 99,999 XP) for a real user never appeared on the Enterprise board (the top stayed 504, the total 1,022). It was removed afterwards.
  - No JavaScript errors on any page visited.

### M8a — Gamification read models: COMPLETE (approved 2026-10-04)

M7 was committed as `47371c28f` ("feat(gamification): implement achievements and leaderboards runtime") and pushed to `feat/gamification-rebuild`. Its final product decisions:
1. **Total XP Awarded** is the gross positive award ledger entries (automatic and manual) of the period and tenant. Deductions and reversals are not subtracted.
2. **Department is unsupported.** Org-chart nodes are not mapped, and department filters and columns are hidden; mapping one needs a separate decision.
3. The quiz **"Include in leaderboard"** flag is reserved and has no runtime effect.

M8a moves the remaining **read** surfaces to persisted data: the admin Learners directory and profile, admin Activity / Transactions, the learner Activity page, the Hub's Recent Activity and the Overview's recent activity and XP chart. Nothing in M8a writes. The manual adjustments (M8b), streaks, Reports (M9), notification delivery and the dashboard widget are not started.

#### Final product decisions (approval)

1. **Anonymous polls (canonical behaviour):**
   - General admin activity surfaces mask the respondent as "Anonymous".
   - The learner's private Activity shows their own participation.
   - The privileged reward audit surfaces (Transactions, Inspect, CSV) may identify the learner of an XP / reward ledger entry.
   - No surface ever exposes the poll answer, selected option, rating or response content.
2. **Export display names:** membership, status and order are snapshotted at the start; learner and rule display names are resolved as chunks are written. This is accepted. There is no historical-name snapshotting.
3. **Transaction performance:** accepted as measured. No caching or denormalisation.
4. **Reports:** untouched. Their query-link bug and the missing "Preview data" marker belong to the Reports milestone.

#### Product decisions applied

- **Department:** removed from the Learners directory (filter and sub-line) and from Transactions (column, Inspect). Reports are unchanged.
- **Tenant filter:** removed from Transactions (column, filter, Inspect, CSV). The tenant is always the Db scope's.
- **"Skipped":** not a transaction status. Rule outcomes that paid nothing belong to the Event Log. Transaction statuses are Granted, Reversed and Revoked.
- **Activity:** the gamification activity history only, with no processing noise (outbox, rule internals) and no raw database ids.

#### Architecture

| Layer | Pieces |
|---|---|
| Repositories (SQL, tenant-scoped, read-only) | `LearnerDirectoryRepository`, `TransactionRepository`, `ActivityRepository`, `DatabaseClock` |
| Services (DTOs, request normalisation, presentation) | `LearnerDirectoryService`, `TransactionService`, `ActivityService`, `XpChartService` |
| Controllers | orchestrate only: normalise GET input through the service, call it, render or answer JSON / CSV |
| Views | render DTOs; every control is a GET form or link (search, filters, sort, pages), as on the M7 admin Leaderboards |
| JS | interaction only: re-submit a filter form, fetch a learner profile (`op=profile`) or a transaction's details (`op=inspect`), copy a reference; it never filters, sorts, pages, exports or decides anything |

#### Learners

- **Eligibility rule (explicit):** a learner is listed when they have a `core_user` row in the Db tenant (`tenant_id` = tenant on Cloud installs; `tenant_id IS NULL` for Enterprise; never 0) and `userid <> '/Anonymous'`.
  - **Included:**
    - **zero-XP learners** (no `user_state` row: 0 XP, the 0-balance level);
    - **suspended (inactive) users**;
    - **administrators**: a Forma admin is an ordinary `core_user` row (for example `/admin`) and can earn gamification rewards.
  - **Excluded:** only the **system account** `/Anonymous` (idst 270 in the test LMS, `valid = 0`), Forma's guest user.
  - **Deleted users:** Forma's `deleteUser()` (`lib.aclmanager.php:1196`) **deletes the `core_user` row** (with `register_deleted_user` on, a copy goes to `core_deleted_user` first), so a deleted user is simply absent. Their past ledger rows stay; Transactions shows them as "Unknown learner" without a profile link.
  - Without a `core_user.tenant_id` column, only the Enterprise scope lists users: a tenant scope cannot be verified there.
- **Status (Forma core evidence):**
  - `lib.aclmanager.php:703` `suspendUser()` sets `core_user.valid = '0'`; `:716` `recoverUser()` sets `'1'`.
  - `FormaUser.php:895` and `:924`: a sign-in returns `ACCOUNT_SUSPENDED` when `ACL_INFO_VALID != "1"`.
  - So **`valid = 1` → Active** (sign-in permitted) and **`valid != 1` → Inactive** (Forma's "suspended", sign-in refused).
  - Forma's UserManagement "inactive" filter (no sign-in for 30 days) is a different concept and is not used.
- **Last active:** `core_user.lastenter` (LMS-local), "Never" when empty.
- **Directory:** search on first name, last name, "first last", e-mail and username, with escaped LIKE wildcards. The level filter is a level id of the tenant's ladder. Order is name, then id. Pages are 10 rows. Search, filter, order and paging all run in the database; an oversized page clamps to the last page.
- **Level:** `user_state.level_id`, as on the leaderboard. A learner without a state row has the level of a 0 balance.
- **Summary cards:**
  - Total learners and Average level are real; Average level excludes learners without a level.
  - Active learners and Engagement rate show "—, Not tracked yet": there is no agreed definition.
- **Profile** (`op=profile&id=`), from persisted data:
  - identity, status, level progress (LevelService), badges (earned, of available), achievement progress (M7's recorded progress);
  - challenges (joined / completed, progress) and quizzes (attempts, best server-scored score, passed) from the stored rows;
  - the latest 20 transactions and their total.
- **Streak:** shown as "—, Not tracked yet", never a fabricated 0.
- **Profile security:** an id that is not an eligible learner of this tenant (another tenant's user, `/Anonymous`, unknown) answers 404 "This learner could not be found." On the page it shows a "Learner not found" notice.
- **Still preview:** the six manual-adjustment actions (demo toast) until M8b. Their pickers now list the tenant's real badge and achievement names.

#### Transactions

- **Model:** one stream of persisted reward records:
  - every XP ledger row (awards, deductions, manual adjustments, reversals);
  - every badge grant;
  - every achievement unlock.

  It matches the page's own copy ("Track all XP, badge and achievement activity").

| Type | Source | Time | Reference | Status |
|---|---|---|---|---|
| XP | `xp_ledger` | `created_at`, database clock | `TX-<ledger id>` | Reversed when a reversal row points at it (unique `reversal_of_id`), else Granted |
| Badge | `user_badges` | `awarded_at`, LMS-local | `BDG-<grant id>` | Revoked when `revoked_at` is set, else Granted |
| Achievement | `user_achievements` with `unlocked_at` | `unlocked_at`, LMS-local | `ACH-<unlock id>` | Revoked when `revoked_at` is set, else Granted |

- **Display:**
  - **Reward:** "+50 XP" / "−50 XP" with the tenant terminology and a true minus sign, "Badge: X" or "Achievement: X".
  - **Source:** the event label ("Course Completed"), or Badge reward, Achievement reward, Challenge, Quiz, Poll, Manual adjustment, Deduction or Reversal; for badges and achievements, the grant source.
  - **Rule:** the rule's name, or "—".
  - **Reversals** are their own rows: Source "Reversal", a negative amount, and Inspect shows "Reverses TX-n". The reversed original shows "Reversed by TX-m · date · reason".
  - There is **no Reverse button** (M8b).
- **Search** covers learner first, last and full name, the reward or description text, the rule name, the raw event name and the event *label*: a search that matches a label finds its events. LIKE wildcards are escaped.
- **Filters:**
  - Status: Granted, Reversed, Revoked.
  - Type: XP, Badge, Achievement.
  - Date range: LMS-local **days**, `[from 00:00, the day after to 00:00)` in PHP's timezone, DST-aware. It is converted per clock: database-clock rows are compared with the bounds converted to the database clock, and LMS-local rows with the bounds as they are. A from date later than the to date is swapped.
- **Sort:** a whitelist (Newest, Oldest, Highest reward, Lowest reward) with fixed tie-breakers (kind, id). Anything else, an injection string included, is "Newest".
- **Paging:** 8 rows per page, in the database, with no cap on the number of reachable rows.
- **Query shape:** two steps, so the database never sorts wide rows. A narrow stream (kind, id, time, amount, status; plus the searched texts only while searching) is filtered, sorted and paged. Then the full records of just those keys are read.
- **Inspect** (`op=inspect&key=xp:12`) is a dedicated server DTO:
  - facts: reward, type, source, requested vs applied (when the balance floor cut it), balance after, event, rule, description, recorded / granted by, reason, reverses / reversed by, status, revoke reason, date, reference;
  - a malformed or foreign key answers 404;
  - **"Conditions evaluated" is hidden.** No authoritative persisted relationship exists between a ledger row and the conditions a rule evaluated: `xp_ledger.event_log_id` is never populated, and the Event Log keeps only a rule summary per *event*. It is not reconstructed from Event Log rows that merely share a learner or event; a test plants such a row and checks it is not used. **Future work:** persist the event-log id (or the evaluated conditions) with the ledger row in RuleEngine; Inspect can then show them.
- **CSV export** (`op=export` with the page's filters):
  - The server streams **the whole filtered set** in the chosen order: a BOM, a header, then one line per transaction (Reference, Learner, Reward, Reward type, Amount, Source, Rule, Status, Date).
  - **Formula-safe:** a text cell starting with `= + - @`, tab or CR gets a leading apostrophe. Rewards use the true minus sign, so a negative reward is not a formula.
  - **Tenant-safe:** the snapshot is the tenant-scoped stream, and details are re-read with the tenant predicate.
- **Export membership snapshot** (stable membership for one export; it captures lightweight membership, order and status at the start, while the full DTOs are read in bounded chunks):
  - **When it starts,** ONE statement (`TransactionRepository::snapshot`) reads the keys of every transaction matching **tenant, search, type, status, date range and sort**. For each it records the kind, the id and **the status it has at that moment**, in the export's order.
  - It is streamed row by row (`Db::selectEach`; nothing accumulated by the plugin) into a packed string of 10 bytes per transaction. Measured on the 110,000-row dataset on all three engines: 1,100,000 bytes, +1,076 KB of PHP memory while built; the full export ran under `memory_limit=128M`.
  - **Rows:** the CSV is written from that snapshot, 500 at a time (`details()` reads just those keys), and each line shows the **status recorded in the snapshot**.
  - **Consistency:**
    - A transaction **created** while the file streams is not in the snapshot.
    - One **reversed or revoked** while it streams neither leaves a status-filtered export nor changes its line.
    - No row is repeated or skipped and the order cannot drift, because nothing is re-queried between chunks.
  - **No locks, no writes, no snapshot table.** The one statement is a single consistent read on InnoDB; on SQL Server (READ COMMITTED) it waits only for rows being written at that instant, and decides each row once.
  - **Portable:** the same code on MySQL, MariaDB and SQL Server. On SQL Server the statement is fully read before any detail query runs (no MARS needed).
  - **What the export means:** "the transactions matching the filters when the export started, as they were then". The *details* (names, rule names) are read as the chunks are written.
#### Activity

- **One normalized item per domain action**, from persisted records only. The item id is `<kind>-<id>`: deterministic and unique, and never a bare database id on screen.

| Kind | Source | XP shown with it |
|---|---|---|
| xp | ledger rows not attached below (rule rewards, manual awards and deductions, reversals) | its applied amount |
| badge / badge revoked | `user_badges.awarded_at` / `revoked_at` | the grant's own ledger row (`ledger_id`) |
| achievement / achievement revoked | `user_achievements.unlocked_at` / `revoked_at` | its own ledger row |
| level | the `level_up` notification RewardEngine writes in the reward transaction (`level_number`, `name`) | — (the XP is its own item) |
| challenge joined / completed | `challenge_participants.joined_at` / `completed_at` | the challenge's award rows (`source_ref challenge:<id>`) |
| quiz | completed attempts (`quiz_attempts`, server-scored; passed or completed, score %) | the quiz's award rows, on a passing attempt only |
| poll | `poll_responses.submitted_at` | the poll's award rows |

- **Deduplication — the canonical rule (for Reports / M8b to reuse):** XP paid **for** a domain item (`entry_type = award` with `source_type` badge / achievement / challenge / quiz / poll) is shown **on that item**. Every other ledger row (rule rewards, manual awards and deductions, reversals) is its own XP item. The XP shown across a learner's items equals their ledger total (tested): nothing is counted twice or hidden.

| Pair | The learner sees | Why |
|---|---|---|
| Quiz + XP (pass reward + perfect bonus) | **one** item "Quiz passed · +XP" (the passing attempt); failed attempts are separate items without XP | the XP is the quiz's reward |
| Poll + XP | **one** item "Poll answered · +XP" | the participation reward |
| Challenge + XP | **one** item "Challenge completed · +XP"; "Joined a challenge" is a **separate, deliberate** item (a distinct earlier action) | |
| Badge + XP (the badge's own reward) | **one** item "Badge earned · +XP" | |
| Achievement + XP | **one** item "Achievement unlocked · +XP" | |
| Level-up + XP | **two deliberate items**: the reward that crossed the threshold (with its XP) and "Level up!" (no XP) | a level-up is a consequence, not a reward; showing the XP on both would double it |
| Achievement / challenge / quiz that grants a badge | **two deliberate items**: the achievement / challenge / quiz, and "Badge earned" | a badge is its own earned item wherever it came from |
| Rule paying XP and a badge | **two items**: the rule's XP item and "Badge earned" | two separate rewards |
| Reversal / deduction / manual adjustment | **always its own item** | a correction must stay visible |

- **Order:** newest first on the LMS-local basis (database-clock times shifted by the current offset), then kind, then id.
- **Categories** (decided on the server):
  - All;
  - XP: items with XP, deductions included;
  - Badges: earned and revoked;
  - Achievements: unlocked and revoked;
  - Levels; Challenges: joined and completed; Quizzes; Polls.

  An unknown filter is All.
- **Search** covers the item's name or description, with escaped wildcards.
- **Learner page:** "Load more" in steps of 10, up to 500, all paged in the database.
- **Privacy:** the learner Activity page and the Hub read the **signed-in learner's own** items; the controller passes the session user, never a request value.
- **Anonymous polls** (plan §23 and the 5B decision: "anonymous" hides identity in results; the response record and the reward audit keep the learner):

| Surface | Learner identity | Answer / option / rating |
|---|---|---|
| Learner's private Activity (and Hub) | the learner sees that **they** participated | never shown |
| Admin Overview / general activity feed | **masked**: "Anonymous", initials "?", neutral avatar; the item id carries no user id | never shown |
| Administrative reward audit: Transactions, Inspect, CSV | **may identify the learner** of the poll's XP ledger entry: these are administrative audit records, and the reward ledger itself is not anonymous | **never shown**: no selected option, response content, rating or other response data is part of any read model |

  Tests: `testAnonymousPollPrivacyAcrossTheReadModels` (Overview masked; ledger keeps the learner; the answer, option label and rating appear in none of the Activity, Overview, page, Inspect or CSV outputs) and `testAnonymousPollIdentityStaysOutOfTheOverview`.
- **Hub Recent Activity:** the same service, the latest 5 (quiz and poll icons added).
- **Overview recent activity:** the tenant's latest 5 (bounded per-source windows merged in PHP, not a sort of the whole history), with the learner's name, the item, the result (signed XP or the outcome) and its tone. It is not period-sensitive.

#### Overview XP chart

- **Value:** each bar is the same figure as the Total XP Awarded KPI (`LeaderboardRepository::awardedBetween`: gross award and manual award entries of the tenant) over an LMS-local bucket, converted to the ledger's database clock per bucket.
- **Buckets:**
  - This week and Last week: Monday to Sunday, daily;
  - Last 30 days: ten 3-day buckets ending today;
  - This month: weekly buckets ("Week 1"…).
- A bucket still running ends a second after now, as the KPI windows do; days after today are 0.
- **Overview period bug (fixed in M8a):** the page-period menu's JavaScript multiplied every element carrying `data-gmf-kpi-value`, `data-gmf-kpi-trend`, `data-gmf-rule-count` or `data-gmf-learner-xp` by a fake factor. That included the real Top learners XP and Most triggered rules counts.
  - The two attributes were removed from those server-derived values; `gamification-charts.js` is unchanged.
  - The KPI markers remain only in the view's branch for a KPI that is neither real nor "not tracked", and no KPI reaches it.
  - **Regression test** (`M8aArchitectureTest::testThePeriodMenuNeverRescalesServerDerivedValues`): pins the exact markers the menu multiplies, asserts no server-derived value carries one, and checks every Overview KPI card is real or "not tracked". Real Forma: switching the period left the Top learners XP unchanged.

#### Bounded M7 regression fix discovered during M8a Real Forma verification

- **Bug:** Forma sets PHP's `arg_separator.output` to `&amp;`, so a link built with a bare `http_build_query()` and escaped for the `href` became `&amp;amp;`. The browser then sent `amp;q` / `amp;page`, and the search and paging were silently lost. This hit the admin Leaderboards page committed in M7 and the new M8a pages.
- **Fix:** one view helper, `gmf_query_url($route, $query)`, joins parameters with an explicit `&`. It is used by:
  - the **admin Leaderboards** and **learner Leaderboard** views (M7): one line each, the link builder only; no ranking, service, pinned-row or JS change;
  - the admin **Learners** and **Transactions** views;
  - the learner **Activity** view.
- **Regression test:** `QueryLinkTest` (7 tests) runs each of these views' own URL builders (learner Leaderboard period / scope / search / pagination included) under `arg_separator.output = &amp;`. It checks search, filter, pagination, profile and export links: no `&amp;amp;`, no `amp;` parameter names, and the exact decoded parameters. It also checks that none of these views calls `http_build_query()` itself.
- **Other views, read-only audit** (same pattern, not changed in M8a):

| View | State |
|---|---|
| admin Leaderboards (M7), learner Leaderboard (M7; before the fix real Forma links read `&period=month&amp;q=a`), admin Learners, admin Transactions, learner Activity | affected → **fixed** (learner Leaderboard fixed on the reviewer's instruction after the audit) |
| Reports view (`reports.php:19-20`, export links) and its export-error redirect (`GamificationAdmController::reportexport`) | **affected, outside scope** (Reports excluded): export links read `&amp;format=csv&amp;report=…` |
| every other Gamification view (rules, levels, badges, achievements, challenges, polls, quizzes, event log, settings, overview, hub, badges / achievements / challenges / polls / quizzes learner pages) | **not affected**: no query building; links are fixed strings or a single parameter |

#### Tenant isolation and date / time semantics

- **Tenant:**
  - Every read is the Db scope's: Cloud `tenant_id = tenant`; Enterprise `tenant_id IS NULL`, never 0. Plugin tables carry `{tenant}` / `{tenant:alias}`; `core_user` gets its tenant predicate where Forma has the column.
  - Nothing in a request selects a tenant: a forged `tenant` parameter is ignored (tested; real Forma).
  - A foreign learner id, transaction key or Activity user reads as not found / empty. The export snapshot and its details are both tenant-scoped.
  - The only cross-tenant statements are `SELECT CURRENT_TIMESTAMP` (the database clock) and `core_user` reads in the Enterprise scope on installs without a tenant column.
- **Two clocks** (`DatabaseClock`):
  - PHP-written times are LMS-local (PHP's default timezone, DST-aware): badge `awarded_at` / `revoked_at`, achievement `unlocked_at` / `revoked_at`, challenge `joined_at` / `completed_at`, quiz `submitted_at`, poll `submitted_at`, `core_user.lastenter`.
  - `xp_ledger.created_at` and `notifications.created_at` are the database clock: a fixed offset, measured once and rounded to 15 minutes.
- **Display:** every time is shown in LMS-local time; database-clock values are converted per value.
- **Filters:**
  - Transactions date filters are LMS-local days `[from 00:00, the day after to 00:00)`, converted per clock;
  - the XP chart's buckets are LMS-local days or weeks, converted per bucket;
  - both are tested across the Europe/London DST change and verified on real Forma (DB UTC, PHP Africa/Lagos).
- **Ordering:** cross-source Activity / Transactions ordering puts database-clock rows on the LMS-local basis with the current offset. A row on the other side of a DST change can sort up to the DST difference off; this never affects filters or displayed times.

#### Boundaries

- **Event Log vs Transactions vs Activity:**
  - The Event Log is the diagnostic record of observed events and rule evaluation (skipped and failed included).
  - Transactions are the persisted reward records.
  - Activity is the learner-facing history of domain actions.
  - There is no ledger → event-log link (`event_log_id` is never populated); none is invented.
- **Audit log:** still write-only, with no page. M8a reads nothing from it; Inspect shows the ledger's own `created_by` and `reason`.
- **Notifications:** only `level_up` rows are *read* (as the level-up source). Nothing is delivered and `shown_at` is never set.

#### Mock-data retirement

- **Removed** (replaced by M8a):
  - `GamificationMockData::learnerSummary`, `LEARNER_TOTAL`;
  - `learnerActivity`, `activityEvents`, `activity()`, `ACTIVITY_FILTERS`, `ACTIVITY_PAGE_SIZE`, `ACTIVITY_MAX_LIMIT`;
  - `overviewXpChartData`, `overviewRecentActivity`;
  - the `activity` data of `learnerHub` (now `[]`; the controller sets the real items).
- **Removed code:**
  - the client-side directory, filter, department and mock pager logic in `initLearnersAdmin`, and `data-profiles` (every mock profile in the page);
  - the client-side filter, sort, pager, tenant filter and CSV export in `initTransactionsLedger`;
  - the per-row transaction JSON;
  - the department and tenant columns and filters;
  - the "Skipped" status option.
- **Kept, relabelled "mock Reports page only (M9)":** `learnerDirectory`, `learnerProfiles`, `transactionLedger`, `transactions()`. `learners()` also still feeds the Hub's streak preview.
- **"Preview data" marker** (`gmf_preview_marker()`): the Hub's Seven-Day Streak card and its stat card, the only remaining learner-facing sample data. The Streak preview stays until the Streak milestone.
- **Required Reports task (M9 / M10):** Reports still show mock data and have **no** "Preview data" marker; Reports were excluded from M8a. Add the marker (or move Reports to real data) there. Fix the Reports query-link bug above in the same milestone.

#### Verification (final, on the final source)

- **Final clean matrix** (`tests/run-matrix.sh`, after every change; the code hash was unchanged during the run): 
  - MySQL 8.0 (unit, architecture, schema, infrastructure): **1,014 tests, 10,081 assertions, 358 skipped** (SQL Server and opt-in performance tests);
  - MariaDB 10.11: **351 tests, 3,674 assertions, 7 skipped**;
  - SQL Server 2022: **351 tests, 3,610 assertions, 8 skipped**;
  - **0 failures, 0 errors.**
- **New tests:**
  - `ReadModelIntegrationTestCase` (MySQL / MSSQL, 28 tests);
  - `ReadModelPerformanceTestCase` (opt-in, `GMF_PERF=1`);
  - `M8aArchitectureTest` (8);
  - `QueryLinkTest` (7);
  - workers `tests/Support/read-worker.php` (committed reads) and `tests/Support/export-worker.php` (export concurrency).
- **Test coverage:**
  - **Directory:** eligibility (zero-XP included, `/Anonymous` excluded); tenant isolation (A, B, Enterprise) of directory, profile and counts; status mapping; literal-wildcard search; level filter, including the 0-balance level; database paging and an oversized page; profile from persisted data.
  - **Transactions:**
    - the unified stream with statuses; tenant isolation of pages, Inspect and export; search, including event labels and literal wildcards;
    - LMS-local days across the Europe/London DST change, with an exact-midnight boundary;
    - whitelisted sorts and injection strings; no paging cap (521 rows, 66 pages);
    - export across chunks with formula neutralisation; the membership snapshot (order and status recorded once);
    - Inspect facts, malformed keys and "no conditions without a persisted record"; forged and oversized values; the `selectEach` tenant guard.
  - **Export concurrency** (`testAnExportKeepsItsMembershipWhileTransactionsChange`, all three engines):
    - Setup: a 1,203-row "Granted" export (3 chunks).
    - A **separate process** acts after the first 100 lines are written:
      - creates a new transaction;
      - reverses the last ledger row of the export;
      - revokes the last badge grant and the last achievement unlock;
      - adds another tenant's row.
    - Result:
      - exactly the starting membership, in its order: no duplicate, no omission, no new row;
      - every line keeps "Granted";
      - the other tenant's row is absent;
      - the live set has moved on afterwards (1,202).
  - **Activity:** own rows only; the **deduplication matrix** (ledger total = XP shown); server-side categories; level-up, challenge, quiz and poll items; anonymous-poll privacy; Hub / Overview / learner page from one service; paging and search in the database.
  - **XP chart:** gross awards per local day, excluding other tenants, deductions and reversals, across DST.
  - **Committed reads:** an uncommitted reward held by another process is never read; on SQL Server the read waits for the rollback, as READ COMMITTED does.
  - **Overview period regression** and **query links**, as above.
- **Final performance** (10,000 learners, 100,000 ledger rows + 10,000 badge grants + 2,000 level-ups = 110,000 transactions; final source; one warm run each, ms; PHP `memory_limit=128M`):

| Surface | MySQL 8.0 | MariaDB 10.11 | SQL Server 2022 |
|---|---|---|---|
| Learners page (1 / 1000) | 63 / 69 | 35 / 63 | 23 / 39 |
| Learners search | 23 | 29 | 107 |
| Learners level filter / summary | 63 / 25 | 23 / 25 | 27 / 12 |
| Learner profile | 21 | 17 | 31 |
| Transactions page (1 / last) | 697 / 769 | 477 / 526 | 24 / 174 |
| Transactions search (learner) | 1,085 | 977 | 1,430 |
| Transactions date range / highest | 189 / 648 | 291 / 460 | 10 / 65 |
| Transactions count | 375 | 222 | 13 |
| Transactions Inspect | 2 | 1 | 4 |
| CSV export, all 110,000 rows (snapshot + chunked details) | 2,469 | 2,366 | 3,554 |
| Export snapshot | 1,100,000 bytes, +1,076 KB | same | same |
| Learner Activity page / XP filter | 4 / 6 | 5 / 7 | 5 / 7 |
| Hub recent activity | 3 | 2 | 3 |
| Overview recent activity | 31 | 32 | 27 |
| Overview XP chart (4 periods, 28 buckets) | 337 | 292 | 206 |

  - On MySQL / MariaDB the transactions page and count sort or scan the union of three tables (no single index covers it); SQL Server's plans are far cheaper there. Every page read stays under 1.5 s at this size.
  - Text search scans descriptions (no full-text index) and is the slowest read.
- **Mutation testing** (final source; suites: Unit, MySQL read models, MySQL leaderboards):
  - `m8a-mutate2.py`: **42 generated, 42 killed, 0 equivalent, 0 surviving, 0 crashes or timeouts.**
    - The original M8a set was re-run on the final code (the "export not pinned" mutant was replaced by the snapshot mutants).
    - Plus: export snapshot removed (live keys per chunk); export re-snapshotted per chunk (no upper bound); mutable status re-evaluated between chunks; tenant condition removed from the snapshot; cross-tenant export (snapshot + details unscoped); streamed-select tenant guard removed; query separator regression (helper, admin Leaderboards view); level-up carrying the XP; Inspect reconstructing conditions from the Event Log; the Overview scaling marker reintroduced.
  - After the learner Leaderboard fix, the specific regression mutant (its old link builder restored) was **killed** by `QueryLinkTest` (2 named tests), and the file checksum was restored.
  - **Restoration:** the tracked-diff + untracked-file hash matched before and after the run; no residue (`getenv`, request superglobals, randomness) in the mutated files.
  - The first run (`m8a-mutate.py`, 33/33 killed) was on the pre-snapshot code and is superseded.
- **JavaScript:** byte-compared against `47371c28f`. Only `gamification-admin.js` changed, and only inside `initTransactionsLedger` and `initLearnersAdmin`. The core, learner, charts and icon scripts are byte-identical. The Leaderboard link fixes needed no JS change. The CSS gained the revoked chip and the preview marker.
- **Real Forma, final pass** (MySQL 8, Enterprise, PHP Africa/Lagos, DB UTC, 1,029 learners; final source):
  - **Learners:**
    - cards: 1,029 / "— Not tracked yet" ×2 / Average level 1.0;
    - rows with status, "— Not tracked yet" streak and Last active;
    - searching "gmf" (username `/gmf_bulk_N` matches) found 1,028;
    - selecting a learner fetched the profile and set a clean `…&q=gmf&id=11883` URL (no `&amp;`);
    - page 99999 clamped to "1,021–1,029";
    - `op=profile` for ids 999999 / 1 / 0 / abc → 404, and the page showed "Learner not found".
  - **Transactions:**
    - 4,127 = the SQL count; no Tenant column or filter; statuses offered: All / Granted / Reversed / Revoked (no Skipped);
    - Type Badge 5; Reversed 3; "Course Completed" 5; Oct 3 = 69 (SQL: 58 + 5 + 6);
    - forged sort / tenant / page → "Newest", clamped to the last page, Enterprise scope kept;
    - Inspect facts with the conditions block hidden; bad keys → 404;
    - CSV: 4,127 lines + header, "'+40 XP" neutralised; the reversed-only CSV had 3 lines.
  - **Leaderboards (bounded M7 regression fix):**
    - admin: search "bulk" sent `q=bulk`, the page-2 link sent `q=bulk&page=2` ("Showing 11–20 of 1,000"), and the pager hrefs were clean;
    - learner: the period link sent `period=month`, search + period + page 2 sent `period=month&q=bulk&page=2` ("11–20 of 1,000"), and no href on the page contained `amp;`;
    - the month board had 1,022 learners = the SQL count of learners rewarded this month;
    - ranking unchanged (579 / 483 / 444), with the current learner pinned "3 … · You" on page 2.
  - **Overview:**
    - recent activity real; the anonymous poll response shown as "Anonymous" (others named);
    - the XP chart's month Week 1 = 42,408 = the SQL gross award sum for local Oct 1–7;
    - switching the period left the Top learners XP unchanged (no fake scaling).
  - **Learners' own views:**
    - gmf_learner: Activity 25 items = SQL (14 XP + 1 badge + 3 unlocks + 3 joins + 3 completions + 1 quiz);
    - categories correct; forged `user` / `tenant` parameters ignored; Load more worked;
    - the Hub showed the same latest 5 and the "Preview data" streak card;
    - gmf5a_a saw their level-up and 3 poll answers.
  - **Isolation:** a synthetic tenant-99 ledger row (77,777 XP) for gmf_learner appeared on no page, Activity or export. It was removed afterwards (0 tenant-99 rows left).
  - No JavaScript errors.

#### Remaining known limitations (M8a)

- **Not tracked:** Active learners, Engagement rate and streaks show "— Not tracked yet" (no definition / the Streak milestone). The Hub streak card is preview data, marked as such.
- **Inspect:** no "Conditions evaluated" (no persisted ledger → evaluation link; future RuleEngine work).
- **Search:** Transactions search scans descriptions (no full-text index): about 1–1.5 s at 110,000 rows. The MySQL / MariaDB Transactions page is about 0.5–0.8 s at that size.
- **Export details:** the snapshot fixes membership, order and status. Learner and rule *names* are read when each chunk is written, so a rename during an export can show the new name.
- **Reports:** still mock, with no "Preview data" marker, and their export links have the same `&amp;` bug. A required Reports (M9 / M10) task, explicitly out of M8a.
- **Still preview:** the manual adjustments on the Learners page (M8b).
- **Department:** unsupported, by decision.

### M8b — Administrative gamification operations: COMPLETE (approved 2026-10-05)

M8a was committed as `6c103953a` ("feat(gamification): implement learner and activity read models") and pushed to `feat/gamification-rebuild`. M8b replaces the six demo actions of the admin Learners profile with real, server-authoritative operations. The UI is unchanged: same buttons, same dialog, same fields. Only the warning callout lost its "In this preview nothing is changed" sentence.

#### Six-action audit (before implementation)

| UI action | Before M8b | Domain path | M8b |
|---|---|---|---|
| Award XP | demo toast | `RewardEngine::award(RewardRequest::manualAward)` | implemented |
| Deduct XP | demo toast | `RewardEngine::deduct(RewardRequest::manualDeduction)` | implemented |
| Award badge | demo toast | `BadgeService::grantManual` | implemented |
| Revoke badge | demo toast | `BadgeService::revokeManual` (new) | implemented |
| Award achievement | demo toast | `AchievementService::unlockManual` | implemented |
| Revoke achievement | demo toast | `AchievementService::revokeManual` (new) | implemented: the action exists in the approved UI |

**Deferred:** XP reversal. `RewardEngine::reverse` exists (M4) and is tested, but the approved UI has no reversal action. No speculative action was added.

#### Write path

```
POST index.php?r=adm/gamification/learners
  GamificationAdmController::learners()  (isPost branch, JSON only)
    LearnerActionHandler (extends CatalogActionHandler)
      RequestGuard::adminWrite()   POST 405 · signed in 401 · "manage" 403 · CSRF 419
      server-owned fields refused  tenant_id, tenant, actor_id, created_by, ... → 422
      op allow-list                award_xp, deduct_xp, award_badge, revoke_badge, award_achievement, revoke_achievement → else 422
      actor = RequestGuard::actorId() (the session user; never a request value)
    LearnerAdministrationService   resolve learner → domain service → AchievementEvaluator
  → {ok, message, profile}  (the refreshed profile from LearnerDirectoryService)
```

- Nothing on the path writes a table directly. `M8bArchitectureTest` checks this on the source.
- A GET with operation parameters only renders the page.
- A request without the CSRF token gets 419 from the plugin. On real Forma, Forma's own front controller rejects it first (an HTML page; nothing written).

#### Permissions and tenant security

- **Permission:** the Gamification `manage` permission (the same as every catalog write). `view` alone gets 403.
- **Tenant:** always the Db scope (Cloud: `tenant_id = tenant`; Enterprise: `tenant_id IS NULL`, never 0). It never comes from the request.
- **Learner eligibility for writes:** a `core_user` of the trusted tenant that is not `/Anonymous`. This is the M8a directory rule, resolved with `LearnerDirectoryRepository::find`.
  - Suspended learners and admins are eligible, as for RewardEngine.
  - An unknown learner, another tenant's learner or `/Anonymous` → 404, with nothing written.
- **Catalog items:** another tenant's badge or achievement → 404 (resolved in the tenant scope).

#### Semantics

- **Award XP:** a `manual_award` ledger entry (source `manual`) with the reason and `created_by` = admin.
  - The balance, lifetime earned and level are updated in the same transaction.
  - Audit `xp.manual_award`. Level-up notification as for any award.
  - Amount 1..1,000,000, a whole number; a reason is required (≤ 500 characters).
- **Deduct XP:** a `manual_deduction` entry. The balance never goes below 0 (M0 policy).
  - A deduction larger than the balance is applied only down to 0. The ledger keeps `amount` (requested) and `applied_amount`, and the message says "requested N XP; the balance cannot go below 0".
  - Lifetime earned is not lowered.
  - Audit `xp.manual_deduction`.
- **Levels:** follow the balance both ways (LevelService). A deduction can lower the level. Only a level-up writes a notification.
- **Achievements:** `AchievementEvaluator::evaluate` runs after every operation, once the change is committed.
  - XP-earned and level-reached achievements unlock at once; progress reflects the new authoritative value.
  - A deduction never un-earns (M7: unlocks are historical).
  - An evaluation failure is logged and does not undo the committed change.
- **Leaderboard:** reads `user_state.xp_total`, so it changes at once. No cache.
- **Badge award:** a new grant row, its XP paid via RewardEngine (key `badge:<id>` / `grant:<n>`) and audit `badge.granted`.
  - It respects `active` and the **historical** `max_obtainable`, revoked grants included (409, "The maximum number of awards … has already been reached, including revoked awards"). See "Badge grant history" below.
- **Badge revoke:** the latest active grant is marked revoked (`revoked_at`, `revoked_by`, `revoke_reason`). The row stays as history.
  - The XP it paid is **not** taken back: a revoke is not a reversal.
  - Achievements it helped unlock stay unlocked.
  - Audit `badge.revoked` with `xp_kept`.
  - Revoking a badge the learner does not hold (or a second revoke) → 409.
  - A revoke does **not** reopen a `max_obtainable` slot: the revoked grant still counts. A max-1 badge cannot be awarded again after a revoke, so a revoke / re-award cycle cannot pay the badge XP again. (Found during M8b review; fixed. See "Badge grant history" below.)
- **Achievement manual unlock:** one row per learner and achievement (unique).
  - The XP reward is paid once (key `achievement:<id>`); a badge reward goes through BadgeService.
  - Audit `achievement.unlocked`.
  - An achievement already unlocked → 409.
- **Achievement revoke (approved: it is one of the six UI actions):** the unlock row is marked revoked and stays as history. Its rewards are kept.
  - Audit `achievement.revoked` with `rewards_kept`.
  - A revoked achievement is **not awarded again**, manually (409) or automatically (M7).
  - The learner's Achievements page shows it locked, with no progress.
- **Reason / admin note:** required for all six operations and persisted:
  - ledger `reason` for XP;
  - the audit row's reason for all six;
  - `revoke_reason` on the revoked badge or unlock row.
  - It is shown on admin Transactions / Inspect / CSV and never to the learner.
- **Admin identity:** from the session, recorded as `created_by`, `awarded_by`, `unlocked_by`, `revoked_by` and the audit `actor_user_id`. Extra request fields such as `admin` are ignored; `actor_id` and the other server-owned fields → 422.

#### Idempotency and concurrency

- **Submission tokens:** each opened dialog gets a random token (`crypto.getRandomValues`). The confirm button is disabled while a request is pending.
  - XP: the server stores a resubmitted award or deduction once (`IdempotencyKey::manualSubmission`) and answers "Already recorded: …".
  - Badge: the token becomes the grant key, so a resubmitted award is recorded once.
- **Achievement unlock and the revokes** are naturally idempotent: a repeat is a 409.
- **Concurrency** (separate PHP processes on separate connections, all three engines):
  - concurrent XP adjustments all apply, with no lost update (serialised on the learner's state row);
  - identical concurrent submissions → one entry;
  - concurrent badge awards (max 1) → one grant;
  - concurrent achievement awards → one unlock and one reward;
  - concurrent revokes → one revoke, the others 409.
- **Reversal:** not exposed in M8b. M4's tests cover a second reversal returning the first and reversals not being reversible.

#### Read-model integration

- **Transactions:** manual XP shows as "Manual adjustment" with the reason.
  - Badge and achievement rewards show as before. A revoked badge or unlock has the Revoked status.
  - **Inspect** adds "Recorded by" / "Granted by", and for a revoke "Revoked" (date · admin) and "Revoke reason".
  - **CSV** includes every manual entry.
- **Activity:**
  - the learner sees "XP awarded / deducted", badge earned / removed, achievement unlocked / revoked and level-ups;
  - never the reason or the admin;
  - a same-second revoke is listed after (above) its grant, by the new `stage` sort column.
- **Overview:** Total XP Awarded stays gross. Manual awards count; deductions are not subtracted (M7 decision). Recent activity shows the operations.
- **Learner profile** (admin): refreshed from the server's answer after each operation. The directory row's Level and XP are updated too.

#### Schema / index changes

None. The revoke columns (`revoked_at`, `revoked_by`, `revoke_reason`) already exist on `user_badges` and `user_achievements` (M1).

#### Files

- **New:**
  - `src/Services/LearnerAdministrationService.php`
  - `src/Admin/LearnerActionHandler.php`
  - `tests/Infrastructure/LearnerAdministrationIntegrationTestCase.php`, with `MysqlLearnerAdministrationTest.php` and `MssqlLearnerAdministrationTest.php`
  - `tests/Support/admin-worker.php`
  - `tests/Unit/M8bArchitectureTest.php`
- **Changed:**
  - `BadgeService` and `AchievementService` (`revokeManual`, the strict re-award message)
  - `UserBadgeRepository` (`latestActive`, `revoke`) and `AchievementRepository` (`revokeUnlock`, the `revoked` flag)
  - `LearnerCatalogService` (a revoked achievement shows locked)
  - `LearnerDirectoryService` (ids on profile badges and achievements, the adjustment options)
  - `ActivityRepository` (the stage ordering)
  - `TransactionRepository` / `TransactionService` (revoke facts)
  - `GamificationAdmController::learners()` (the POST branch and the CSRF token)
  - `views/gamification/learners.php` (endpoint and CSRF attributes, callout sentence)
  - `assets/js/gamification-admin.js` (`initLearnersAdmin` only)

#### Verification

- **Tests:**
  - `LearnerAdministrationIntegrationTestCase` has 19 tests on MySQL, MariaDB and SQL Server (16, plus 3 for the badge grant-history fix):
    - guard and permissions (401 / 403 / 405 / 419), forged fields, an unknown operation with otherwise valid fields, and the actor taken from the session even when the request carries `admin`;
    - validation, with each amount error reported on the amount field;
    - tenant targets (Tenant A, Tenant B, Enterprise, unknown, `/Anonymous`, a suspended learner);
    - foreign catalog items;
    - award XP across the ledger, audit, level, leaderboard, Activity, Transactions, Inspect, CSV and Overview;
    - the deduction floor, levels going down, and the leaderboard re-ranked after a deduction;
    - achievement evaluation, resubmission, badge award / revoke / re-award, a disabled badge, achievement award / revoke / no re-award;
    - five concurrency tests.
  - `M8bArchitectureTest` has 5 source tests:
    - the guarded, delegated write path;
    - exactly the six operations, each an explicit case, and an unknown operation refused rather than routed;
    - domain services only, with evaluation after every operation;
    - revokes keep history and never take rewards;
    - learner Activity never reads admin internals;
    - the dialog's one-request guard and submission token.
- **Mutation testing** (`m8b-mutate.py`; suites: Unit plus MySQL LearnerAdministration, RewardEngine, Badge, Achievement, LearnerCatalog, ReadModel and Leaderboard):
  - **48 generated, 48 killed, 0 equivalent, 0 surviving, 0 crashes or timeouts.**
  - It covers the 26 required mutants: permission, tenant target, client tenant, client admin id, amount sign, upper bound, direct balance update, evaluator removed, leaderboard not updated, level recalculation, reversal duplicate guard, original ledger row edited, badge tenant / duplicate / delete-on-revoke, achievement direct insert / duplicate / paid twice, audit omitted, reason omitted, GET allowed, CSRF bypass, Activity leak, Overview gross awards, export type, JS submit guard.
  - It adds 22 more: badge submission key; revoke tenant; revoke of any grant; achievement re-revoke; revokes taking XP back (badge and achievement); four more audit omissions; revoke reason; reason optional; balance floor; lifetime lowered by a deduction; XP token ignored; revoked achievement re-awarded; the revoked card showing progress; Activity same-second order; Inspect revoke facts; the allow-list widened; the unknown-op fall-through; JS fake success.
  - **The first run had one survivor, and it found a real defect:** `LearnerActionHandler::perform()` sent any operation other than the first five to *revoke achievement* through its `default:` branch.
    - It was only unreachable because of the allow-list.
    - It is fixed: `revoke_achievement` is now an explicit case, and `default` refuses with a 422.
    - The tests now send an unknown op with otherwise valid fields and assert exactly the six operations.
    - Two required mutants (amount sign, upper bound) were first killed only by the source test, because `RewardRequest` refuses them as a second layer. The validation test now asserts the error is on the amount field, so both are killed by behaviour too.
    - Mutants 5, 6, the allow-list one and the restored fall-through (48) were re-run after the fix: all killed.
  - **Static-only kills:**
    - the JS submit guard and the JS fake success: there is no JS runtime suite; the real-Forma double-click sent 1 request;
    - the widened allow-list: with the refusing `default`, widening it alone changes no behaviour.
  - **Restoration:** the hash of the tracked diff and untracked files matched before and after both runs.
- **Matrix** (`tests/run-matrix.sh`, final source, exit 0):

  | Engine | Tests | Assertions | Skipped | Change from M8a |
  |---|---|---|---|---|
  | MySQL 8.0 (unit, schema, infrastructure) | 1,059 | 10,425 | 378 | +45 tests: 20 M8b MySQL (19 administration, 1 badge history); 20 SQL Server counterparts skipped in this phase; 5 architecture |
  | MariaDB 10.11 | 371 | 3,916 | 7 | +20 |
  | SQL Server 2022 (Forma Mssql driver over pdo_sqlsrv) | 371 | 3,852 | 8 | +20 |

  The MariaDB and SQL Server skips are the performance measurements gated behind `GMF_PERF=1`, unchanged from M8a. The M8b suite ran in full on all three engines.
- **JavaScript:** byte-compared against `6c103953a`.
  - Only `gamification-admin.js` changed: inside `initLearnersAdmin`, plus its own header comment ("demo toast" → "saved by the server").
  - Everything before that comment and everything from `pagerPages` on is identical.
  - The core, learner, charts, icon-picker and icon-registry scripts are byte-identical.
  - The permanent JS init-function protection (M8a) still holds.
- **Real Forma** (MySQL 8, Enterprise; learner gmf5a_b, idst 12897; a synthetic badge "M8b check badge" +15 XP and achievement "M8b check goal" +25 XP):
  - **All six operations through the UI dialog**, each one request (a double-click on Award XP still sent one). The dialog closed and the profile updated from the server's answer: 483 → 533 → 503 → 518 → 518 → 543.
  - **Client validation:** an amount of 0 sent nothing.
  - **Server refusals:**
    - 422: amount 0 / 1,000,001 / "abc", no reason, forged `tenant_id` or `actor_id`, an unknown op;
    - 404: an unknown learner, `/Anonymous`;
    - 409: an already-revoked badge or achievement, or awarding a revoked achievement.
  - **No writes from bad requests:** a GET with operation parameters changed nothing; a request without the CSRF token was refused by Forma's own front controller with nothing written.
  - **Writes:** exactly 4 ledger rows for the learner (manual award, manual deduction, badge reward, achievement reward) and 6 operation audit rows.
  - **Read surfaces:**
    - Transactions, Inspect ("Granted by", "Revoked … · Admin User", "Revoke reason"), CSV, Overview recent activity and the leaderboard (543, rank 2, level 2) were all correct;
    - the learner's Activity was correct with no admin reason;
    - the Badges page showed "Locked";
    - the Achievements page showed the revoked goal "Locked, Goal: 100,000" (fixed during M8b: it had shown 99,999 / 100,000);
    - the Hub counts were correct, and the Streak "Preview data" marker is still shown.
  - **After the handler fix:** three unknown ops (`reverse_everything`, `reverse`, empty) → 422 on `op`, with nothing written.
  - **Clean-up:** the synthetic data was removed back to the recorded baseline (ledger max 4116 plus the admin's real sign-in rows; user_badges 5; user_achievements 14; audit 45; badges 1; achievements 5), and gmf5a_b is back to 483 / 483 / level 1. The learner's sign-in reward earned during the check (ledger 4123, its receipts, outbox and event-log rows) was removed with it, because its `balance_after` included the synthetic changes.

#### Product decisions (approved for M8b; canonical)

**A. Suspended learners (approved: option 1).**
- **Canonical:** all six administrative operations may be performed on a suspended learner (`core_user.valid = 0`). Suspension is an account access / sign-in state, not the deletion of the learner or of their Gamification history.
- **Why it holds for all six:** no check filters on `valid`. The directory resolver and `LearnerRepository::belongsToScope` (used by RewardEngine, BadgeService and AchievementService) accept suspended users.
- **Verified:** all six succeeded on a suspended learner of a fresh test tenant (ad-hoc probe; the suite tests Award XP).
- **Still refused (404):** `/Anonymous`, missing or deleted learners, and other tenants' learners.
- **Background:** in Forma, `suspendUser` / `recoverUser` only flip `valid`, and the M4 engine already accepts rewards for any user of the tenant.

**B. XP deduction floor (approved).**
- **Floor:** a manual deduction never takes the balance below 0. With 420 XP, a request for 1,000 removes 420.
- **Ledger:** `amount` −1000 (requested), `applied_amount` −420 (removed), `balance_after` 0.
- **Audit:** `xp.manual_deduction`, before `{balance: 420}`, after `{requested: −1000, applied: −420, balance: 0, ledger_id}`. The message says "requested 1,000 XP; the balance cannot go below 0".
- **Lifetime earned:** not lowered.
- **Level:** recalculated from the new balance; it can go down, and no notification is written.
- **Leaderboard:** the all-time board ranks on the balance, so it re-ranks at once (tested).
- **Achievements:**
  - xp_earned reads lifetime earned, so a deduction does not change its progress;
  - level_reached reads the balance's level, so an unearned one can lose progress;
  - an unlocked achievement is never un-earned (M7: unlocks are historical).

**C. Revoked achievement progress (defect found on real Forma and fixed; approved).**
- **Defect:** a revoked unlock kept its stored `current_progress`, so the learner card showed it nearly complete (99,999 / 100,000).
- **Canonical learner-facing behaviour now:**
  - state **Locked**;
  - progress **0** (no bar);
  - **no earned date**;
  - **no revoke details** on the card (reason and admin are admin-only);
  - not counted in the Hub's Achievements count.
- **Learner Activity:** keeps the original "Achievement unlocked" item and adds an "Achievement revoked" item, without reason or admin.
- **Re-award:** a manual award is refused (409, "A revoked achievement is not awarded again").

**D. Achievement revocation** (one of the six approved actions; permanent-revocation semantics approved).
- **History:**
  - the unlock row is kept, with `unlocked_at` unchanged;
  - `revoked_at`, `revoked_by` and `revoke_reason` are set by a guarded update; nothing is deleted.
- **Rewards:**
  - the XP already paid is **not** taken back;
  - a badge granted by the achievement is **not** revoked automatically.
- **Activity:** the learner sees "Achievement revoked" after the unlock.
- **Transactions:** the unlock row's status becomes **Revoked**, and Inspect shows the revoke date, admin and reason. The XP ledger entry it paid stays **Granted**.
- **Automatic re-earning: refused.**
  - `AchievementRepository::openFor` skips any learner row with `unlocked_at` set, revoked or not, so the evaluator never re-evaluates it.
  - `unlock()` treats such a row as already handled.
  - There is one row per (achievement, learner), so "earned once, revoked once" is permanent.
- **Manual re-award: refused** (409).

**E. Badge revocation.**
- **History:** the latest active grant row is kept and marked revoked (`revoked_at`, `revoked_by`, `revoke_reason`); nothing is deleted.
- **Rewards:** the XP paid is **not** taken back, and achievements it helped unlock stay unlocked.
- **Activity:** the learner sees "Badge revoked" after the original "Badge earned".
- **Transactions:** the grant row becomes **Revoked**, with Inspect facts. The XP ledger entry stays **Granted**.
- **Earned again:** only while the learner's **historical** grant count (revoked grants included) is below `max_obtainable`. See "Badge grant history" below.
  - **max 1:** never, after a revoke.
  - **Repeatable:** a genuinely new occurrence, manual or automatic, may create the next grant within the maximum.
  - A replay of the same event or submission stays a duplicate.
- **badge_earned achievements:** they count active (currently held) grants, so an unearned one can lose progress; an earned one stays earned.

**F. XP transaction reversal (deferred).** Not implemented in M8b: it is not one of the six approved Learner-profile actions, and no seventh action was added. `RewardEngine::reverse` and its tests are unchanged.

#### Badge grant history (final canonical semantics)

Found during M8b review: a revoke freed a `max_obtainable` slot, because the limit counted active grants only. A max-1 badge could therefore be awarded, revoked and awarded again, and each new grant paid the badge XP (+5, revoke keeps 5, re-award → 10). Fixed before commit.

- **Definition.** `max_obtainable` (an integer 1–100, default 1) is "how many times a learner can **earn** this badge", the wording of the admin form. It limits **historical grant occurrences** for that (learner, badge), revoked grants included.
  - **No unlimited value exists.** The catalog accepts 1–100 (`BadgeCatalogService::MAX_OBTAINABLE`), and the column is `NOT NULL DEFAULT 1`. A "repeatable" badge is one with `max_obtainable > 1`.
- **Revocation** means "the learner no longer holds this grant", not "this grant never happened". The grant row stays, and it keeps its grant number, its `grant_key` and its ledger entry.
- **Grant occurrences:**
  - Each grant row has a `grant_seq` (`MAX + 1` over all of the learner's grants of the badge, revoked included), so numbers are **never reused**.
  - The database enforces unique `(badge_id, user_id, grant_seq)`.
  - With the historical limit, `grant_seq` never exceeds `max_obtainable` for new data.
- **Reward per occurrence:** the XP of occurrence *n* uses the key `badge.awarded` / `badge:<id>` / `grant:<n>` in RewardEngine. Each occurrence pays at most once, and since grant numbers are never reused, a revoke can never make an old occurrence's reward payable again. The key is built on the server from the persisted grant number, never from browser input.
- **Idempotency:**
  - An automatic grant is identified by (tenant, badge, learner, source, occurrence).
  - A manual grant is identified by its form's submission token, when one is sent.
  - `grant_key` lookups match any row, revoked or not, so replaying the revoked grant's event or form is still "already recorded" and creates nothing.
- **Manual award:** past the historical maximum, a 409 ("The maximum number of awards of "X" for this learner (N) has already been reached, including revoked awards"). Nothing is written: no grant, no XP, no audit row, no Activity item. The earlier revoke stays visible.
- **Automatic award:**
  - a replay stays a duplicate;
  - a genuinely new qualifying occurrence is granted only while the historical count is below `max_obtainable`; otherwise the result is "limit" and nothing is written.
- **Repeatable badge example (max 3):** occurrences a and b are granted (#1, #2); #2 is revoked; c is granted as #3; d is refused (limit); replaying a is a duplicate. That is three grants, three rewards, one revoked.
- **Concurrency:** every grant and revoke of a badge locks the badge row first, so the historical count is read under the lock. The unique `(badge_id, user_id, grant_seq)` index backs this up.
  - A revoke racing re-awards on a max-1 badge never creates a second grant.
  - On a max-2 badge with one grant revoked, exactly one of several concurrent awards succeeds.
- **Tenant scope:** the historical count and the grant numbers are tenant-scoped, so another tenant's rows never use up a tenant's maximum.
- **Display:**
  - *Currently held* (learner Badges page "×N", Hub badge count, badge_earned achievement progress, Overview "badges awarded") counts active grants.
  - *Historically earned* (admin Transactions with Granted / Revoked, Inspect, CSV, learner Activity "earned" / "revoked" / "earned again") shows every grant, including revoked ones.
- **Existing data:**
  - Before M8b, no code ever set `user_badges.revoked_at`, and the legacy migration does not copy grants. So revoked grants can only exist from M8b itself (uncommitted until now) or from direct SQL.
  - Any such history is kept as it is. Nothing is deleted or rewritten, and no migration is needed.
  - After the fix, those rows count towards the learner's maximum. A learner who already has grant → revoke → re-grant on a max-1 badge keeps the current grant and both rows, and receives no further grant.
- **Schema:** unchanged. The existing grant rows (`grant_seq`, `revoked_at`) carry everything the rule needs.
- **Code:**
  - `UserBadgeRepository::grantCount` (all grants, revoked included) replaces `activeCount`;
  - `BadgeService::grant` checks it under the badge-row lock, with a new 409 message;
  - comments are updated in `BadgeService`, `UserBadgeRepository` and `GrantResult`.
- **Tests:**
  - `BadgeIntegrationTestCase::testAutomaticGrantsCountRevokedGrantsAndReplaysStayDuplicates` (automatic: max 1, and max 3 with replay, distinct occurrences and a revoke);
  - `LearnerAdministrationIntegrationTestCase`:
    - `testBadgeAwardAndRevoke` now ends with the refused max-1 re-award (no grant, XP, audit or Activity item; the original form's replay stays "already recorded");
    - `testARepeatableBadgeCountsRevokedAwardsTowardsItsMaximum` (max 2: #1, revoke, #2, #3 refused; Activity, Transactions and the learner card);
    - `testConcurrentReawardsAroundARevokeRespectTheHistoricalMaximum` (a revoke racing 10 awards across a max-1 and a max-2 badge);
    - `testHistoricalGrantCountsAreTenantScoped`.
  - The existing replay, repeatable and concurrent-grant tests still pass.
- **Mutation testing** (`m8b-badge-mutate.py`; suites: Unit plus MySQL Badge, LearnerAdministration, AchievementRuntime and RuleEngine): **10 generated, 10 killed, 0 surviving, 0 equivalent**, source restored (hash identical). The mutants:
  - revoked grants excluded from the count (repository);
  - the historical count replaced with the active count (service);
  - the reward key reused (a constant grant number);
  - grant numbers over active grants only, so a revoke would reopen an old occurrence's key;
  - the manual bypass;
  - the automatic bypass;
  - concurrent re-award without the badge-row lock;
  - an unscoped (cross-tenant) count;
  - the replay check limited to active grants;
  - the limit removed.
- **Real Forma:**
  - **Max-1 badge (+5 XP):** award → revoke → re-award was refused with 409 and the new message. One historical grant (revoked), one revoke, one XP reward. No grant, XP or audit row for the refusal.
  - **Max-2 badge:** #1 → revoke → #2 (+5, a second legitimate reward) → #3 refused.
  - **Totals:** 3 grant rows, 3 reward ledger rows; audit 3 × `badge.granted` and 2 × `badge.revoked`.
  - **Read surfaces:**
    - Transactions and the CSV show Revoked / Revoked / Granted;
    - the learner's Activity showed earned, revoked and earned again, without the reason;
    - the learner's Badges page showed the max-2 badge Earned and the max-1 badge Locked.
  - **Clean-up:** the synthetic data was removed afterwards. Real Forma is back to its baseline, and gmf5a_b is at 483 / 483 / level 1.
- **Matrix:** the final clean run after the fix (`tests/run-matrix.sh`, exit 0, 0 failures, 0 errors): MySQL 8.0 1,059 tests / 10,425 assertions / 378 skipped; MariaDB 10.11 371 / 3,916 / 7; SQL Server 2022 371 / 3,852 / 8. That is +4 tests on each engine for the fix; the skips are unchanged (performance tests, and the SQL Server classes in the MySQL phase). The table in the M8b Verification section shows the same final numbers.

#### Remaining limitations (M8b)

- **XP reversal:** no UI action, so deferred (the engine supports it).
- **Revokes keep rewards:** by design. Taking XP back would be a separate, explicit reversal.
- **Evaluation after a change:** if it fails, it is logged; the next event for that learner evaluates again.
- **Notifications:** XP, level-up, badge and achievement notification rows are written as before; delivery is still a later milestone.
- **Streak, Reports, Department, the quiz leaderboard flag, the dashboard widget:** not started.

### M9B1 — Reports on real data (first four reports): COMPLETE (approved 2026-10-06)

M8b was committed as `dbe1ec939` ("feat(gamification): implement admin learner operations") and pushed. The M9A audit was approved with the product decisions below and a split of M9 in two:

- **M9B1 (this milestone):** Learner Summary, XP / Transactions, Badges & Achievements and Leaderboard on persisted data, plus the shared report engine changes (validation, learner lookup, exports, link fix, preview markers).
- **M9B2: COMPLETE** (see the M9B2 section below). Challenge Participation, Quiz Performance, Poll Participation and Gamification Engagement. At M9B1 they still showed sample data, marked "Preview data"; M9B2 replaced it.

The approved Reports UI is unchanged, with four exceptions that M9A required: the Department and Scope filters are gone; the Learner filter is a lookup; the Transactions status filter offers Granted / Reversed / Revoked (no "Skipped"); and the M9B2 reports carry the preview marker.

#### M9A product decisions (approved)

| # | Decision |
|---|---|
| A | **Badges.** Learner Summary "Badges earned" = historical grants, revoked included. Leaderboard "Badges held" = badges currently held (distinct, not revoked). |
| B | **Achievements.** "Achievements earned" = historical unlocks, revoked included. An active count, if ever shown, must be labelled as such. |
| C | **XP.** Learner Summary = current balance (`user_state.xp_total`). Leaderboard all time = current balance; this month / this week = net applied XP of the period. Transactions = signed applied amount. Badge / achievement XP reward = what was actually paid (its own ledger entry). Challenge / quiz / poll XP = actually attributed (M9B2). Engagement "XP earned" becomes "Net XP" (M9B2). |
| D | **Leaderboard:** current standings only (All time, This month, This week). No historical snapshots, no reconstruction. |
| E | **Anonymous polls:** identity never exposed in poll response or participation reporting; aggregates only, suppressed below 5 respondents ("Suppressed for privacy") on screen and in every export; filters, search, paging and export cannot get round it (M9B2). Named polls may stay learner-level. **Final clarification (2026-10-06):** responses are anonymous, reward transactions stay auditable — see "Anonymous poll privacy" below. |
| F | **Level:** current level only; no highest-ever level. |
| G | **Rules:** no success / matched / skipped analytics. |
| H | **Exports:** the full filtered and sorted dataset. |
| K | **Learner filter:** a server-backed lookup, not a select with every learner. |
| L | **Engagement courses:** Forma's authoritative completion source (M9B2; stop and report if ambiguous). |
| M | **Unranked learners** (zero XP, suspended) show Rank "—". |
| N | **Challenge statuses:** Completed / Winner #n / In progress / Did not finish (M9B2). |
| O | **Badges & Achievements** lists revoked rows, with a Status column (Earned / Revoked). |
| P | **Quiz:** attempts aggregated within the range (M9B2). |
| R | **Permission:** viewing and exporting both need the existing `view` permission; the direct export endpoint passes the same permission and TenantScope checks. |

#### Architecture

```
GET adm/gamification/reports            GET adm/gamification/reportexport
  GamificationAdmController::init()       view permission, TenantScope (trusted), schema ready
  ReportCatalog(Db::current(), Terminology)          - the tenant comes only from the Db scope
  GamificationReports::normalize($input, $catalog)  - strict validation, errors[] (never widened)
  ├─ errors → callout, nothing runs                 └─ errors → redirect back (gmf_query_url), no file
  GamificationReports::run($p, $catalog[, all rows])
    REAL     → ReportCatalog::provider()  →  ReportProvider: count / page (SQL LIMIT/OFFSET) / export (iterable)
                 LearnerSummaryReport · TransactionsReport · AwardsReport · LeaderboardReport
    PREVIEW  → dataset() over GamificationMockData (M9B2 reports only), flagged 'preview'
  view: renders the rows (DTOs)          GamificationReportExporter: CSV (streamed) / Excel (temp file) / PDF (≤ 1,000)
```

- **Controllers orchestrate, providers query, the view renders.** Providers return display-ready rows (plain arrays); the view only formats them. The script only toggles fields, drives the lookup and shows busy states (`M9B1ArchitectureTest` checks that no figure is computed in the browser).
- **SQL does the work.** Filtering, search, sort and paging run in the database. Every figure is set-based: grouped derived tables joined to the base rows. There are no per-learner queries and no window functions (plan §22: competition ranks are "1 + learners strictly above", read for all values at once by `LeaderboardRepository::rankMap()`, one grouped query per page or export).
- **Shared sources, not copies.** The Learner Summary population and search are M8a's Learners directory (`LearnerDirectoryRepository::reportQuery`). Transactions is M8a's Transactions stream (`TransactionRepository` + `TransactionService`, extended with a source filter). The Leaderboard is M7's board (`LeaderboardRepository::boardTable` / `rankMap`), so ranks match the Leaderboards page.
- **New code:** `src/Reports/` holds `ReportProvider`, `ReportCatalog` (tenant-validated options, learner lookup, display names), `ReportRange`, `KeySnapshot` and the four providers. `GamificationReports` keeps the definitions, validation and the preview path; its mock builders for the four real reports were deleted.

#### Metric definitions

**Learner Summary.** One row per eligible learner: every `core_user` of the tenant except `/Anonymous`, suspended and zero-XP learners included (the M8a directory rule).

| Column | Definition |
|---|---|
| Rank | M7 competition rank on the all-time board (current XP; ties share: 1, 2, 2, 4). Learners not on the board (0 XP, suspended) show "—". |
| Level | Current level (`user_state.level_id`; no state row = the level of a 0 balance). Never a highest-ever level. |
| Current XP | `user_state.xp_total`, the current balance. |
| Badges earned | Historical grants, revoked included (all time). |
| Achievements earned | Historical unlocks, revoked included (all time). |
| Challenges | Challenges completed in the date range. |
| Quizzes | Distinct quizzes with a completed, passed attempt in the range. |
| Polls | **Named** polls answered in the range. Anonymous-poll participation is never attributed to a learner (decision E). |
| Streak | "— Not tracked yet" (see below). |

Filters: date range (Challenges / Quizzes / Polls only), learner, level, status (Active / Inactive = `core_user.valid`). Default order: rank, then the unranked by id.

**XP / Transactions.** The M8a Transactions stream: XP ledger rows, badge grants and achievement unlocks, with M8a's references (`TX-` / `BDG-` / `ACH-`), sources and statuses (Granted, Reversed, Revoked). Amount = the signed applied amount; manual awards and deductions are included. Filters: date (ledger rows on the database clock, grants and unlocks LMS-local, the same LMS days), learner, source (event type), transaction type, status. Sorts: date and XP (M8a's whitelist).

**Badges & Achievements.** One row per grant and per unlock, revoked ones included, with Status Earned / Revoked. XP reward = the applied amount of that grant's or unlock's own ledger entry (none when nothing was paid), never the definition's current value. Filters: date (awarded / unlocked), learner, type, item (any badge or achievement of the tenant, archived ones included).

**Leaderboard.** The current M7 standings: all time ranks on the balance; this month / this week on the net applied XP created in the period. Eligibility as M7 (active learners with a metric above 0). Badges = currently held. A search narrows the rows without renumbering them.

#### Streak limitation

Streaks are not implemented (no streak rows are written, and break detection is blocked by the scheduler, §41). Learner Summary and Leaderboard keep the approved Streak column, but it shows "— Not tracked yet": no value, not sortable, "Not tracked yet" in exports. It never shows a fake 0. The architecture test and a mutant guard this.

#### Validation and filters

- **Dates:** strict `Y-m-d` (`2026-02-30` is refused). A custom range needs both days; nothing silently falls back. A reversed range is swapped. The range is `[from 00:00, the day after "to" 00:00)` in the LMS timezone. Ledger rows are compared on the database clock (`DatabaseClock`), PHP-written columns as LMS-local times.
- **Ids, not names:** learner, level, badge and achievement filters carry ids, validated against the tenant. An unknown or foreign id, an unknown option, report or preset gives a controlled notice and the report does not run. It is never widened to "all".
- **Sort, direction, page:** whitelisted columns and `asc` / `desc` only; the page is clamped to 1..1,000,000. Anything else falls back to the default.
- **Search:** `LIKE … ESCAPE`, so `%`, `_` and `!` are literal.
- **Learner lookup** (`?op=learners&q=`): at least 2 characters; at most 10 results; the tenant from the trusted scope; `/Anonymous` excluded; the response is `{id, name}` only (no e-mail, no username); wildcards escaped. It is keyboard accessible (combobox, Arrow keys, Enter, Escape). The chosen id is validated on the server again when the report runs.
- **Links:** every report, sort, page, export and reset link goes through `gmf_query_url()`, which fixes the M8a `&amp;` bug in three places. `QueryLinkTest` covers the Reports view and controller.

#### Exports

- **Same data as the screen** (decision H): the full filtered and sorted dataset, all pages.
- **Snapshot:** a real report export first reads the ordered keys of the matching rows into a compact binary `KeySnapshot` (4–5 bytes per row). It then hydrates them in chunks of 500, so rows that change or appear while the file is written cannot shift, duplicate or drop rows. Transactions uses M8a's own export snapshot.
- **CSV** is streamed row by row (UTF-8 BOM). Text cells go through M8a's formula guard (`TransactionService::safe`: a leading `= + - @`, TAB or CR gets an apostrophe). Delimiters, quotes and newlines are quoted by `fputcsv`.
- **Excel** writes the sheet XML to a temporary file row by row and adds it to the zip. The whole sheet is never built in memory. Cells are inline strings, stored as shown, with no apostrophe.
- **PDF** keeps the 1,000-row cap, with the note when truncated.
- **Metadata:** "Generated" uses the LMS time policy (PHP default timezone). Preview reports get `-preview-data` in the file name and a "Data: Preview data (sample records, not real results)" line.
- **Permission:** the direct export URL runs `init()` like the page (view permission, trusted TenantScope) and refuses invalid parameters with a redirect. There is no file without valid parameters.

#### Privacy and security

- The tenant is never read from the request. Every table in every query carries its own tenant predicate. Another tenant's rows on the same learner id stay out even when they point at this tenant's definitions (tested).
- Display data only: names (or "Unnamed learner" / "Unknown learner"), never e-mails or usernames.
- Anonymous polls are not attributed to anyone in Learner Summary. The M9B2 Poll report implements the full decision E (aggregates, threshold 5).
- **Anonymous polls:** see "Anonymous poll privacy" below. Learner Summary never counts anonymous-poll participation; the XP / Transactions ledger keeps the learner of a poll reward (auditable), and no report carries a response.

#### Anonymous poll privacy (final decision, approved 2026-10-06)

**Anonymous poll responses are anonymous. Gamification reward transactions remain auditable.**

The XP ledger is the administrative accounting and audit source. It is not the poll response dataset, and it is not anonymized. The two are kept apart:

| Surface | May identify the learner? | May show the response (answer, selected options, rating, content)? |
|---|---|---|
| Poll Participation / poll results reporting (M9B2), screen and every export | **Never** for an anonymous poll: aggregates only, minimum disclosure threshold 5 respondents ("Suppressed for privacy" below it); no filter, search, sort, paging or export may get round it | **Never** linked to a learner |
| Learner Summary "Polls" | Named polls only; anonymous-poll participation is never counted per learner | Never |
| XP / Transactions (report, admin Transactions page, Inspect, exports) | **Yes**: the learner who received or lost XP for answering an anonymous poll is shown, so the source of every XP change can be audited (e.g. "John Doe · Anonymous Employee Survey · +50 XP") | **Never** (e.g. "John Doe · Anonymous Employee Survey · Answer: Strongly disagree" is never acceptable) |
| Administrative Activity / audit views | Yes, where needed to explain a reward transaction (the Overview's browsing feed stays masked, as since M8a) | Never |
| The learner's own Activity | Their own participation | Never the answer text in any read model |

Rules for M9B2 and any later surface:
1. Poll Participation reporting never identifies individual respondents of an anonymous poll.
2. Poll results never associate answers, selected options, ratings or response content with a learner.
3. The threshold of 5 applies to anonymous poll response and participation reporting, on screen and in every export.
4. Transactions may identify the learner who received XP for an anonymous poll.
5. Administrative Activity / audit views may keep the learner identity to explain a reward transaction, never the response.
6. The XP ledger itself is not anonymized.

Tests: `ReportIntegrationTestCase::testAnonymousPollRewardsStayAuditableButAnswersNeverAppear` (the poll reward is listed under the learner in XP / Transactions; the option label and rating appear in none of the four reports' screen, CSV or Excel output; Learner Summary Polls stays 0), with M8a's `testAnonymousPollPrivacyAcrossTheReadModels` and `testAnonymousPollIdentityStaysOutOfTheOverview`.

#### Verification

**Tests added**
- `M9B1ArchitectureTest` (unit, 5 tests): no `GamificationMockData` in `src/Reports/` and no mock builder for a real report; the approved columns (no Department or Scope, Streak untracked, no "Skipped"); both actions behind `view` and the trusted TenantScope; invalid exports and unknown formats refused and sent back with the input as sent; links via `gmf_query_url()`; M8a's CSV guard; no `safe()` in Excel; the lookup minimum; no figure computed in the browser.
- `QueryLinkTest` (extended): the report, sort, page, export and reset links, and a controller with no bare query building.
- `ReportIntegrationTestCase` (13 tests, MySQL / MariaDB / SQL Server):
  - canonical Learner Summary figures (ranks with "—", current XP after a deduction, current level, historical badge and achievement counts);
  - leaderboard held badges, ties (1, 2, 2, 4), search without renumbering, period boards;
  - revoked history with the XP actually paid; Transactions (manual, deducted, revoked, sources, types);
  - date edges at the first and last second in both clocks; anonymous polls not attributed;
  - anonymous-poll XP rewards listed under the learner in XP / Transactions, the response in no report output (screen, CSV, Excel);
  - tenant isolation for two Cloud tenants and Enterprise, including another tenant's rows on the same learner id (and a grant pointing at this tenant's badge);
  - foreign learner, level, badge or achievement refused; strict and impossible dates; missing custom day; arbitrary sort, direction and oversized page; LIKE wildcards;
  - the learner lookup (minimum length, bounded, `/Anonymous` and other tenants excluded, wildcards literal);
  - exports equal to the screen, CSV injection, newlines and delimiters, Excel without apostrophes; the export snapshot stable while rows change; the preview markers.
- `ReportPerformanceTestCase` (opt-in, `GMF_PERF=1`; MySQL / MariaDB / SQL Server): see Performance.

**Three-engine matrix** (`tests/run-matrix.sh`, exit 0, 0 failures, 0 errors):

| Engine | Tests | Assertions | Skipped |
|---|---|---|---|
| MySQL 8.0 | 1,092 | 10,904 | 392 |
| MariaDB 10.11 | 384 | 4,202 | 8 |
| SQL Server 2022 | 384 | 4,138 | 9 |

The extra skips compared with M8b are the opt-in performance classes and, in the MySQL phase, the SQL Server report classes. The anonymous-poll test was added after this matrix run, with the final privacy decision; it passes on all three engines in the targeted pre-commit run (report suite plus the M8a anonymous-poll read-model tests: MySQL 13 + 2 tests, MariaDB 15 tests / 341 assertions, SQL Server 15 tests / 341 assertions; unit 311 tests).

**Mutation testing** (`m9b1-mutate.py`; suites: Unit plus MySQL Report, ReadModel, Leaderboard and LearnerAdministration): **34 generated, 34 killed, 0 surviving, 0 equivalent.** Clean baseline first; afterwards every mutated pattern was present exactly once and no mutant text remained. The run's whole-tree hash differs only because the plan document was edited during the run. The mutants:
- tenant predicate removed (Learner Summary badges, Badges & Achievements grant branch, Leaderboard held badges, Badges & Achievements learner names);
- Enterprise NULL broken (`= 0`);
- historical badge count → active; leaderboard held count → historical; historical achievement count → active;
- current XP → lifetime XP; period leaderboard → current balance; manual transactions excluded;
- revoked history excluded (badges, achievements); Revoked status lost;
- an unknown option or a foreign learner silently accepted;
- inclusive upper date bound; the last day dropped; strict date validation removed; a missing custom day silently filled;
- export permission bypass; an invalid export not refused; an unknown format served as CSV; an invalid export redirected with corrected parameters; invalid parameters run anyway;
- CSV guard removed; CSV guard without TAB / CR;
- query-link helper removed (report links, export links);
- mock fallback in a real report;
- Streak fake zero restored (Learner Summary, Leaderboard);
- unranked learners given a rank;
- LIKE wildcards not escaped.

The first run had four survivors, all killed by strengthening the tests rather than by changing the code:
- three tenant-predicate mutants: no test had another tenant's rows on the same learner id. The Badges & Achievements branch also needed a grant pointing at this tenant's badge, because the badge join's own predicate otherwise hides it;
- current XP → lifetime XP: the canonical fixture had no deduction.

**Performance** (one tenant: 10,009 learners, 110,000 ledger rows, 10,000 badge grants of which 1,000 revoked, 5,000 unlocks, 2,000 each of challenge completions, passed quiz attempts and named poll answers; a page is 10 rows; warm timings in ms):

| Measure | MySQL 8.0 | MariaDB 10.11 | SQL Server 2022 |
|---|---|---|---|
| Learner Summary page 1 / page 1,001 | 181 / 183 | 211 / 245 | 137 / 112 |
| Learner Summary search / sort by badges / status filter | 89 / 209 / 106 | 72 / 222 / 64 | 174 / 114 / 53 |
| Leaderboard page 1 / page 980 / search | 202 / 209 / 147 | 189 / 194 / 219 | 46 / 108 / 95 |
| Badges & Achievements page 1 / page 1,500 / search | 90 / 107 / 133 | 81 / 100 / 139 | 19 / 54 / 240 |
| Transactions page 1 / page 12,500 / search | 1,066 / 1,355 / 1,553 | 1,009 / 773 / 1,436 | 35 / 155 / 1,927 |
| CSV: Learner Summary / Leaderboard / B&A / Transactions (125,000 rows) | 1,049 / 509 / 465 / 5,431 | 611 / 414 / 342 / 4,698 | 9,278 / 3,011 / 2,391 / 18,855 |
| Excel: Learner Summary | 1,403 | 1,203 | 1,591 |

- Export memory (peak growth during the export, measured after `memory_reset_peak_usage()`): 0.7–1.9 MB for the first three reports and about 6 MB for 125,000 transactions, so memory stays bounded and does not grow with the row count the way building a whole file would.
- **SQL Server first export:** the slow SQL Server CSV figures are the first run against freshly loaded data. The same export run again took 892 ms (Learner Summary) and 6,658 ms (Transactions), so it is plan compilation and statistics creation, not the query shape.
- **No per-learner queries:** each page or export is a fixed number of statements (count, rank map, page; or key snapshot plus one statement per 500 rows).
- **Indexes:** none added. Every page stays well under the 5 s budget. The slowest path (Transactions on MySQL, about 1–1.5 s) is M8a's existing stream, which already uses the M8a indexes; no measurement pointed at a missing index.

**Real Forma** (Forma on MySQL 8, `forma_real`, PHP 8.1; Enterprise, because that Forma has no `core_user.tenant_id`):
- **Synthetic data:** four learners (Alpha, Bravo, Charlie, Delta). Normal XP through RewardEngine. Through the real Learners dialog: Alpha +50 / −22, badge awarded and revoked, achievement awarded and revoked; Bravo badge awarded. Charlie has 0 XP; Delta is suspended with 300 XP. Two of Bravo's ledger rows straddle local midnight on 1 October; the LMS runs at UTC+1 and the database clock at UTC. Another tenant's (77) state and ledger rows were placed on Alpha.
- **Learner Summary:** Alpha and Bravo tie at 160 with rank 5; Charlie and Delta show "—"; Alpha's badges and achievements earned are 1 and 1 (both revoked); Streak shows "— Not tracked yet". Also checked: search, page 2 of 1,033, sort by XP, status Inactive (Delta only).
- **Learner lookup:** "Mnine Al" via the keyboard returns Alpha; the endpoint returns `{id, name}` only, nothing for 1 character, nothing for `%%`.
- **Transactions:** Alpha's 7 rows (rule +120, manual +50 / −22, rewards +5 / +7, the badge and achievement grants as Revoked). Bravo on 1–5 October shows only the 00:00:00 row; on 30 September only the 23:59:59 row. The manual source filter works. The foreign 9,999 XP row appears nowhere.
- **Badges & Achievements:** three rows: Bravo Earned (5 XP); Alpha's achievement (7 XP) and badge (5 XP), both Revoked. The type filter works.
- **Leaderboard:** all time, Alpha and Bravo share rank 5 with held badges 0 and 1; this month, Bravo has 60 (100 fell in September) and rank 11; Delta is absent.
- **Exports:**
  - CSV and PDF downloaded for all four reports, with the correct file names and contents and the `'+5 XP` formula guard.
  - Excel returns the "export could not be created" notice: that container's PHP has no `ext-zip` (`ZipArchive` is missing; also true before M9B1). Excel is verified by the integration tests on all three engines.
- **Validation:** an impossible date, a missing end date, `/Anonymous` as the learner and an unknown badge each show their notice and run nothing. An arbitrary sort, direction and page fall back. A direct export with invalid input returns to the page with the same notice; an unknown format returns with the export-error notice.
- **Permission:** a learner without `view` gets 403 for both the page and the direct export.
- **Preview:** the Challenge report shows the marker, and its CSV is named `…-preview-data-…`.
- **Layout:** no horizontal overflow at 390 px. No page errors.
- **Clean-up:** the synthetic rows were removed, and the side effects of the verification logins (`user.login` events and one +10 XP login reward for `/gmf_learner`) were reverted. Every table count, the XP sum and the user count match the recorded baseline.

**Fixes made during verification**
- An export with invalid input was sent back with *normalized* parameters, so the page showed a corrected range instead of the notice. It now returns the input as sent.
- An unknown format was served as CSV; it is now refused.
- Dead code was removed (`ReportRange::localFrom` / `localTo`).
- Two tests were strengthened after mutants survived: another tenant's rows on the same learner id, and current XP after a deduction.

#### Decisions and deviations (approved 2026-10-06)

1. **Anonymous polls in Learner Summary:** excluded from the Polls count (decision E). Named polls only.
2. **Transactions sort:** limited to date and XP, M8a's whitelist; the other columns are not sortable.
3. **M9B2 preview reports:** their Department and Learner filters were removed (sample data cannot match real ids), but their sample Department column stays until M9B2 replaces them.
4. **Transactions and anonymous polls:** resolved — M8a's behaviour is kept: the poll-reward ledger row names the learner (auditable XP), never the response. See "Anonymous poll privacy".
6. **Unknown export formats:** refused (the page's export-error notice), never served as CSV.
5. **Excel on the real Forma container:** blocked by the missing `ext-zip` (environment). Forma's own plugin manager needs it too.

#### Remaining work (M9B2): done in M9B2, below

- Challenge Participation, Quiz Performance, Poll Participation and Gamification Engagement on real data (decisions C, E, L, N, P). Remove the remaining `GamificationMockData` report datasets and their mock filter options. Then remove the preview flag.
- The Poll report's privacy threshold (5) on screen and in every export, and Engagement "Net XP" and course completion from Forma's authoritative source.
- Not in M9: Streak, notification delivery, the dashboard widget, Department, historical leaderboards, highest-ever level, rule analytics.

### M9B2 — Reports on real data (remaining four reports): COMPLETE (approved 2026-10-07, committed `0a223bbab`)

M9B1 was committed as `90d599a21` ("feat(gamification): implement real admin reports") and pushed. M9B2 moves the last four reports to persisted data: Challenge Participation, Quiz Performance, Poll Participation and Gamification Engagement. **All eight Reports are now real.** The preview flag, the "Preview data" markers, the `-preview-data` file names, the preview metadata line and every Reports mock dataset are gone. The approved UI is unchanged; within it:
- Department is removed from these four reports;
- their Learner filter is the M9B1 lookup again;
- Challenge statuses use the canonical wording;
- Engagement's "XP earned" is now "Net XP", and its Streak shows "— Not tracked yet".

#### Architecture (extends M9B1)

- **Four new providers** in `src/Reports`, behind the same `ReportProvider` interface, `ReportCatalog`, `ReportRange`, `KeySnapshot`, `GamificationReports` and `GamificationReportExporter`: `ChallengeParticipationReport`, `QuizPerformanceReport`, `PollParticipationReport` and `EngagementReport`. There is no second framework.
- **`Figures`** holds one definition per per-learner figure: grouped derived tables, each carrying its own tenant predicate. Learner Summary now uses it too, so the two learner-level reports count the same things the same way.
- **Shared domain logic, not copies:**
  - `ChallengePresenter::outcome()`, extracted from the admin participants dialog, which now uses it too;
  - `ChallengeState` decides whether a challenge has ended;
  - `ActivityRepository::latestPerLearner()` defines "Last activity" with M8a's Activity sources;
  - the paid reward of an item comes from `Figures::paidReward()`, the item's own ledger rows.
- **`GamificationReports::run()`** has a single path, the provider. The sample-data builders, `dataset()`, `isPreview()` and the preview option builders were deleted.
- **Performance shape:** every page or export is a fixed number of grouped, set-based queries: no per-learner or per-row queries and no window functions (architecture test).

#### Challenge Participation

- **Population:** one row per persisted participation (`challenge_participants`) of the tenant's challenges. Rows are never generated for every learner × challenge combination, and eligibility alone never creates a row.
- **Status:** `ChallengePresenter::outcome()`, the canonical wording of the admin participants dialog:
  - completed: "Winner #n" for a challenge with winner slots (from the persisted `winner_rank`), otherwise "Completed";
  - not completed: "Did not finish" once the challenge has ended (`ChallengeState::ENDED`: ended early or past its end date), otherwise "In progress".

  A disabled challenge keeps its participants "In progress", exactly as the dialog shows them. The old preview words "Joined" and "Expired" are gone.
- **Progress:** the persisted progress against the target, e.g. "3 / 5 courses" or "4 / 7 days".
- **Date range:** applies to `joined_at` (LMS-local), the approved M9A rule ("the date the learner joined"). The approved UI note says the same.
- **XP reward:** the challenge reward actually paid to that learner, net of reversals. That is the ledger rows `source_type = challenge`, `source_ref = challenge:<id>`, written by `ChallengeRewardService` through RewardEngine. It is never the challenge's configured `reward_xp`. Rule XP on `challenge.completed` and unrelated manual XP are not challenge reward. "—" when nothing was paid.

  `challenge_participants.reward_ledger_id` exists in the schema but nothing writes it, so it is not used.
- **Filters:**
  - date; learner (lookup);
  - challenge (every challenge of the tenant; challenges are never deleted, and disabled or ended ones keep their history);
  - participation status: Completed / Winner, In progress, Did not finish. Applied in SQL, with the set of ended challenges decided by `ChallengeState`.
- **Search:** learner name or challenge title.

#### Quiz Performance

- **In-range aggregation (decision P):** one row per learner and quiz, built only from completed attempts submitted in the range. A row is never placed by the learner's last-ever attempt: five September attempts stay in the September report whatever happens in October (regression-tested).
  - **Attempts:** the completed attempts in the range.
  - **Best score:** the highest server-stored `score_pct` among them.
  - **Status:** Passed if any of them passed (the stored `passed` flag), otherwise Failed.
  - **Last attempt:** the latest `submitted_at` among them.
  - **Pass score:** the quiz's pass mark, which is locked once the quiz is taken.
- **Score authority:** only what the server stored. Answers, options, correct-answer ids and question content are never read.
- **XP earned:** the quiz's own reward created in the range (database clock), net of reversals: the pass reward plus the perfect bonus, ledger `source_ref = quiz:<id>`.
  - A quiz pays a learner once (QuizRewardService identities carry no attempt), so attempts never multiply it.
  - The configured `xp_reward` is never used.
  - The reward is dated by its ledger row, like every period XP figure (Net XP, the leaderboard periods); a reward paid in September belongs to September.
  - `quiz_attempts.xp_awarded` / `ledger_id` exist in the schema but are not written, so they are not used.
- **Archived quizzes** keep their history, labelled "(archived)" in the rows and in the Quiz filter.
- **Filters:** date; quiz (the tenant's non-draft quizzes, archived included); learner; Pass / fail (in-range semantics).

#### Poll Participation and anonymous poll privacy

Poll Participation is a response reporting surface, governed by the approved rule: anonymous poll responses are anonymous; reward transactions remain auditable.

- **Named polls:** one row per response in the range, showing learner, poll, "Answered", the submission date and the reward actually paid (ledger `poll:<id>`, net of reversals). No answer content, not even for named polls.
- **Anonymous polls:** exactly **one aggregate row per anonymous poll in scope**. No learner row, name, username, e-mail, user id, response id, option, rating or text is ever produced.
  - **Threshold (`DISCLOSURE_MIN = 5`):**
    - from 5 respondents in the range, the row shows "N respondents", the latest submission date and the total reward XP;
    - below 5 (0–4), it shows "Suppressed for privacy", and the count, date and XP are all empty.

    No sub-threshold count ever leaves the database: SQL returns NULL for the three values.
  - **Which anonymous rows exist** is decided by poll metadata only: an anonymous, non-draft poll whose schedule overlaps the range. Responses never decide it, so 0 and 4 respondents look the same, and neither the record count nor the pages move with hidden respondents.
- **Suppression resistance** (each case is tested; each attack is checked against the screen, CSV, Excel and PDF):
  - **Learner filter:** a learner-filtered report has no anonymous rows, whoever the learner is.
  - **Search:** matches an anonymous row by its poll question only, never by respondents' names.
  - **Sort:** suppressed values are empty and sort last, with ties broken by poll id.
  - **Narrow ranges and deep pages:** a one-day range can only disclose a cohort of 5 or more, and a deep page can't reach hidden rows because there are none.
  - **Poll filter and invalid or foreign ids:** a poll filter returns that poll's single row, still suppressed below 5; invalid or foreign ids are refused.
  - **Direct export URL:** runs the same provider as the page.
- **Exports:**
  - CSV, Excel and PDF render the same rows, and the suppression is applied before rendering; nothing is rendered and then masked.
  - The anonymous rows' values are read once, in the export's snapshot pass, and reused. A cohort crossing from 4 to 5 respondents mid-export cannot disclose anything partially; the next export shows the new total.
- **XP audit distinction:**
  - The XP / Transactions report and page still name who received XP for an anonymous poll (the audit ledger), never the answer.
  - Poll Participation never uses that ledger relationship to identify a respondent: anonymous reward XP appears only as a total from 5 respondents.
  - Learner Summary and Engagement never count anonymous participation per learner.
  - Engagement's Last activity is never dated by an anonymous answer.
- **No answer analytics:** the approved Reports UI has no option or rating distributions and no free text, so none were added.
- **Filters:** date, poll, learner (the approved set; there is no poll-type filter in the approved UI).

#### Gamification Engagement

One row per eligible learner of the tenant (the Learners directory population, as in Learner Summary). Every column comes from its own source, in the date range:

| Column | Definition |
|---|---|
| Net XP | `SUM(applied_amount)` of every ledger row created in the range (database clock): awards, manual awards, deductions and reversals. It can be negative. It is never the balance, lifetime XP or gross awards. |
| Courses | Forma course completions in the range (below), rewarded or not. |
| Badges | Badge grants awarded in the range, revoked ones included (historical activity). |
| Achievements | Achievement unlocks in the range, revoked ones included. |
| Challenges | Challenges completed in the range (`completed_at`). |
| Quizzes | Distinct quizzes with a completed, passed attempt in the range. |
| Polls | **Named** polls answered in the range. Anonymous participation is never counted per learner, as the privacy rule requires. |
| Last activity | The learner's latest M8a Activity item in the range: unattached ledger rows, badge grants and revokes, achievement unlocks and revokes, level-ups, challenge joins and completions, completed quiz attempts, and named poll responses. Each item is checked against its own tenant-scoped definition. Anonymous poll responses are excluded. |
| Streak | "— Not tracked yet". |

No column is derived from another domain's rows. A reward ledger row alone is XP, never a challenge, quiz or course; this is tested. Activity filter: gained XP (net above 0), earned a badge, completed a challenge, passed a quiz, answered a named poll.

#### Forma course completion

- **Source:** `learning_courseuser` (Forma's enrolment, `{lms_courseuser}`).
  - **Completed:** `status = 2`, Forma's `_CUS_END` (`appLms/lib/lib.subscribe.php`), the same rule the Phase 4B `CourseCompletionEventAdapter` uses.
  - **Completion time:** `date_complete`.
- **Date semantics:**
  - Counted when `date_complete` falls in the range.
  - Forma writes it with `NOW()` (LMS completion paths) or an admin-supplied date, so it is compared on the database clock, like the ledger (`DatabaseClock`).
  - A completed enrolment without a `date_complete` cannot be placed in a range and is not counted. This is documented, not guessed.
  - Last access, enrolment date and reward dates are never used.
- **Counted once:** one enrolment row per (learner, course). A re-completion after a reset updates that row.
- **Tenant:** the enrolment has no tenant column.
  - The learner must be a learner of the tenant (the directory's `core_user` rule).
  - Where Forma has `learning_course.tenant_id`, the course must be the tenant's, which is core's own `getTenantQuery('learning_course')` rule: a Cloud tenant matches `tenant_id = tenant`, Enterprise matches `tenant_id IS NULL`.

  Both paths are tested: a Cloud schema with the column in the M9B2 suite, the column-less Enterprise schema in the M9B1 suite.
- **Independence:** a course reward in the ledger never counts as a completion, and a completion without any reward counts.

#### Dates, filters, lookup

- **Dates:** M9B1's `ReportRange` and validation, unchanged: strict `Y-m-d`, both custom days required, reversed ranges swapped, `[from 00:00, the day after "to" 00:00)` in the LMS timezone. Ledger and `date_complete` are on the database clock; plugin columns are LMS-local.
- **Ids validated against the trusted tenant:** challenge, quiz and poll ids, plus the M9B1 learner, level, badge and achievement ids. Unknown or foreign ids, and unknown statuses or activity types, give the controlled notice; the report does not run and is never widened.
- **Learner filter:** the M9B1 server-backed lookup. There is no new autocomplete and no preload.

#### Exports

- **Same exporter:**
  - CSV streamed, with M8a's formula guard;
  - Excel written row by row to a temporary file, inline strings;
  - PDF capped at 1,000 rows.
- **Snapshots:**
  - Challenge, Quiz and Engagement snapshot their ordered keys, then hydrate them in chunks of 500. The Quiz key is (quiz, learner).
  - Poll Participation snapshots named response ids and fixes its anonymous rows at export start.
  - A participation added mid-export is not in that export (tested).
- **Without `ext-zip`** (the local real-Forma container), Excel shows the controlled export-error notice. The integration tests verify real Excel output on all three engines.

#### Mock removal

- **`GamificationMockData` (1,020 → 418 lines):** 20 Reports-only methods were deleted after a call-graph search proved no runtime consumer outside Reports:
  - `reportParticipation`, `learnerProfiles`, `learnerDirectory`, `transactionLedger`, `transactions`;
  - `challengeCatalog`;
  - `quizCatalog`, `quizAttempts`, `quizAttemptXp`;
  - `pollCatalog`, `pollDefinitions`, `pollParticipants`, `pollResults`, `pollType`;
  - `badgeCatalog`, `badgeCatalogByName`, `achievements`;
  - `leaderboardStandings`, `leaderboardConfig`, `leaderboardDepartments`.

  The `POLL_TYPES` constant ("Reports preview only") went too.
- **Kept:**
  - Hub, Overview and the Streak preview: `learnerHub`, `learners`, `currentLearner`, `learner`, `streakWeek`, `levels`, `levelForXp`, `nextLevel`, `badges`, `learnerBadges`, `overviewKpis`, `overviewPeriods`, `analytics`, `eventLog`, `eventCategory`, `formatXp`, `terminology`.
  - Three methods with no current caller and no Reports use, left for a later clean-up: `achievementScopeOptions`, `celebrationDemoQueue`, `courseOptions`.
- **Tests:** `QuizArchitectureTest` now asserts the quiz compatibility catalog is gone. `M9B1ArchitectureTest` asserts that no Reports file, controller action or view reads `GamificationMockData` and that nothing references preview.

#### Tenant hardening: referenced objects (security finding, M9B2)

**Finding.** Several read queries scoped the activity or participation row by tenant (its own `tenant_id`), but not the object it references. A malformed or inconsistent row (tenant A's row pointing at tenant B's badge, achievement, challenge, quiz, poll or reward ledger entry, for the same learner id) could therefore resolve tenant B's metadata inside tenant A. Normal domain writes never create such rows; read models must not rely on that.

**Reproduced before the fix** (`ReadModelIntegrationTestCase::testActivityNeverResolvesAnotherTenantsObjects`, failing on the unfixed code): tenant A's learner Activity showed tenant B's badge, achievement, challenge, quiz and poll names, and tenant B's +4,321 XP reward amount on the badge and achievement rows.

**Fix** (the smallest consistent one: no change to categories, wording or semantics). Every joined tenant-owned object now carries its own TenantScope predicate in its `ON` clause:

| Where | Branch / figure | Predicate added |
|---|---|---|
| `ActivityRepository::branches()` (M8a Activity: learner Activity, Hub, Overview) | badge granted | `{tenant:b}` on `{badges}`, `{tenant:lb}` on its reward `{xp_ledger}` |
| | badge revoked | `{tenant:b}` |
| | achievement unlocked | `{tenant:a}`, `{tenant:la}` on its reward `{xp_ledger}` |
| | achievement revoked | `{tenant:a}` |
| | challenge joined / completed | `{tenant:c}` on `{challenges}` (both) |
| | quiz attempt | `{tenant:q}` on `{quizzes}` |
| | poll response | `{tenant:po}` on `{polls}` |
| `ActivityRepository::latestPerLearner()` (Engagement Last activity) | badge grant / revoke, achievement unlock / revoke, challenge join / completion, quiz attempt, poll response | each joins its definition with that definition's own predicate |
| `Figures` (Learner Summary, Engagement) | challenges completed, quizzes passed, badges awarded, achievements unlocked | joins `{challenges}` / `{quizzes}` / `{badges}` / `{achievements}` with their own predicate (named polls already joined `{polls}`) |
| `LearnerSummaryReport` | badges earned, achievements earned | joins `{badges}` / `{achievements}` with their own predicate |
| `LeaderboardReport` | badges held | joins `{badges}` with its own predicate |
| `TransactionRepository::query()` (M8a Transactions page + report) | badge and achievement branches | the definition join (`{tenant:b}` / `{tenant:a}`) is now unconditional. Before, it was applied only while searching, so the record count and pages counted rows that hydration (already scoped) then dropped. No metadata leaked there. |

The learner side (C) was already scoped: `LearnerRepository::profiles` and the directory apply the `core_user` tenant rule. The rows themselves (A) were already scoped.

**Deferred from M9B2 (outside the Activity / Reports scope), then confirmed and fixed by the Cross-Tenant Join Hardening Audit (below):** the same pattern existed in five queries:
1. `AchievementRepository::openFor`: `src/Repositories/AchievementRepository.php:149`, `LEFT JOIN {user_achievements} u` carries no `{tenant:u}`.
2. `AchievementRepository::stats`: `src/Repositories/AchievementRepository.php:178`, `JOIN {user_achievements} u` carries no `{tenant:u}`.
3. `AchievementSourceRepository::badges`: `src/Repositories/AchievementSourceRepository.php:134`, the badge category count; `JOIN {badges} b` carries no `{tenant:b}`.
4. `BadgeRepository::stats`: `src/Repositories/BadgeRepository.php:100`, `JOIN {user_badges} g` carries no `{tenant:g}`.
5. `LeaderboardRepository::page`: `src/Repositories/LeaderboardRepository.php:58`, the M7 Leaderboards page level; `LEFT JOIN {levels} lv` carries no `{tenant:lv}`.

**Tests:**
- `testActivityNeverResolvesAnotherTenantsObjects`: tenant A ↔ tenant B and Enterprise ↔ tenant A, both directions, same learner ids. It checks every object type and the reward amount in Activity `page`, `recent`, `forLearner` and the Transactions page.
- The M9B2 tenant test: a tenant A learner whose activity points only at tenant B's objects gets no counts and no Last activity.
- The M9B1 tenant test: tenant A grants and unlocks pointing at tenant B's definitions; the Transactions record count equals its rows.
- `M9B2ArchitectureTest`: every `JOIN` of a badge, achievement, challenge, quiz, poll, rule or ledger table in `ActivityRepository` / `TransactionRepository` carries its own `{tenant:alias}` in its `ON` clause.

**Mutants:** 26 new, one per added predicate (listed under Mutation testing).

#### Verification

- **New tests (M9B2):**
  - `ReportM9B2IntegrationTestCase` (10 tests, MySQL / MariaDB and SQL Server):
    - canonical Challenge statuses and paid rewards (including the April 1 00:00 range edge);
    - Challenge export membership while participation changes;
    - Quiz in-range aggregation across periods;
    - named polls; the anonymous threshold of 5;
    - every privacy bypass attempt against the screen, CSV, Excel and PDF (counts, "Showing X–Y of Z", paging, export metadata and file names, empty state);
    - the export freezing the anonymous disclosure;
    - Engagement columns from their own sources, including Cloud course completions with `learning_course.tenant_id`;
    - foreign-tenant rows on the same learner id;
    - arbitrary sort and direction.
  - `M9B2ArchitectureTest` (5 tests): providers set-based (no window functions, no per-row queries), no mock or preview reads, and the `ON`-clause tenant predicate of every object join in `ActivityRepository` / `TransactionRepository`.
  - Extended:
    - `ReadModelIntegrationTestCase::testActivityNeverResolvesAnotherTenantsObjects`;
    - the M9B1 tenant test (A rows pointing at B badges / goals; Transactions count = rows);
    - the M9B1 Enterprise course test (no `learning_course.tenant_id`; a reset enrolment, status 1 with a date, is not counted);
    - `M9B1ArchitectureTest`, `QuizArchitectureTest`.
- **Matrix (final, clean, after all fixes):**
  | Engine | Tests | Assertions | Skipped | Failures | Errors | Warnings |
  |---|---|---|---|---|---|---|
  | MySQL 8.0 (unit + schema + infrastructure) | 1,123 | 12,166 | 405 | 0 | 0 | 0 |
  | MariaDB 10.11 (MySQL-driver suites) | 387 | 4,383 | 8 | 0 | 0 | 0 |
  | SQL Server 2022 (MSSQL-driver suites) | 387 | 4,319 | 9 | 0 | 0 | 0 |

  - MySQL skips: 397 SQL Server-only tests plus the 8 `GMF_PERF` measurements (run separately, below).
  - MariaDB: the 8 `GMF_PERF` measurements.
  - SQL Server: those 8 plus "SQL Server has no unsigned integers".
  - No failures, errors or warnings on any engine.
  - Regression suites reconciled in the same run: M7 Leaderboards, M8a Transactions / Activity, M8b, M9B1, M9B2, `QueryLinkTest` and the export tests, all green.
  - **Test fix outside M9B2:** `LmsEventIntegrationTestCase::testDelayedProcessingKeepsTheEventsTimeForFrequencyWindows` (Phase 4C) started failing on all three engines once real time passed 2026-10-05 22:05 UTC, also at the committed HEAD `90d599a21`. It injected the application clock but not the outbox delivery clock, so the queued row's `available_at` was the wall clock and the worker's fixed 22:05 clock never saw it as due. The test now passes the same fixed instant as the delivery clock (test-only; production enqueue and worker share the real clock).
- **Mutation testing:** 81 mutants over the four providers, `Figures`, `ReportCatalog`, `ChallengePresenter`, `ActivityRepository`, `LearnerSummaryReport`, `LeaderboardReport`, `TransactionRepository` and the exporter, including one per tenant predicate added by the hardening (26). Final run from a clean baseline (all tests green first): **81 / 81 killed, 0 survivors**.
  - Two earlier survivors were test gaps, closed and re-run KILLED:
    - mutant 7 (Challenge upper date bound inclusive), by the April 1 00:00 edge;
    - mutant 46 (course status ignored), by a reset enrolment (status 1 with `date_complete` in range).
  - **Restoration:** the source digest after equals the digest before (`bf93ae95a9bfc4eb`), and `sha256sum -c` of all 208 production files against the pre-mutation manifest passes.
- **Performance** (10,000 learners, 110,000 ledger rows; `memory_limit` 512M, Forma's value):

  | Engine | New report pages | Challenge / Quiz / Poll CSV | Engagement CSV | Engagement Excel | Engagement PDF (1,000-row cap) |
  |---|---|---|---|---|---|
  | MySQL 8.0 | 16–528 ms | 60–128 ms | 3.0 s | 3.4 s | 3.9 s, +81 MB peak |
  | MariaDB 10.11 | 22–787 ms | 78–92 ms | 1.8 s | 2.3 s | 3.2 s, +81 MB peak |
  | SQL Server 2022 | 17–362 ms | 0.6–1.0 s | 39.7 s cold / 3.9 s warm | 4.4 s | 5.3 s, +81 MB peak |

  CSV / Excel peak memory growth stays at 0.8–1.5 MB (streamed); the PDF is the only large figure (see limitations).
- **Real Forma (Enterprise, `http://127.0.0.1:8901`), against the unmutated sources, from a recorded baseline:**
  - **Challenge:** Winner #1 / #2, Completed, In progress and Did not finish; progress; reward XP 100 / 100 / 50, paid only; the joined-at filter (a September range is empty); search, sort and pagination; CSV and PDF correct; Excel shows the controlled export-error (no `ext-zip`).
  - **Quiz:** September row of 3 attempts, best 80, Passed, 40 XP, last attempt Sep 20; the October attempts form a separate row.
  - **Polls:** anonymous Poll A (4 respondents) stays "Suppressed for privacy" under every attack: poll filter, one-day range, sort, page size, deep page, empty range, and learner filters (respondent and non-respondent outputs are byte-identical). The counts, "Showing X–Y of Z", paging, export metadata, file names and empty state disclose nothing. Anonymous Poll B (5) shows "5 respondents" with no identity. Exports leak nothing. Transactions name the rewarded learner and the XP, never the answer.
  - **Engagement:** every column checked independently (Net XP 170 / 90 / 70 / 22; revoked badges and achievements still counted; a Forma course completion counted; anonymous polls neither counted nor dating Last activity).
  - **Course completion:** core references checked: `appLms/lib/lib.subscribe.php` `_CUS_END = 2` and `saveTrackStatusChange` (`date_complete = NOW()`), `appLms/lib/lib.stats.php` `saveTrackStatusChange`, and `multitenancy/lib.tenant_utils.php` `getTenantQuery`. The real install is Enterprise with no `learning_course.tenant_id`, which exercises the column-less path; the foreign-tenant course case is covered by the Cloud schema in the M9B2 suite.
  - **Access:** unknown ids are refused; a non-permitted user gets 403; no preview marker and no Department column; 390 px layout fine.
  - **Cleanup:** the synthetic data was removed and the login side effects were reverted (ledger, notifications, processed events, event log, outbox, `user_state`); every table matches the baseline.

#### Known M9 limitations

- **Streak:** not tracked. Learner Summary, Leaderboard and Engagement show "— Not tracked yet", never 0.
- **Courses:** completions without a recorded `date_complete` are not counted.
- **Quiz XP:** dated by the reward's ledger time; a reward paid just after midnight belongs to the next day's range.
- **PDF memory:** the 1,000-row PDF builds one HTML table in TCPDF, about 80 MB for Engagement. That is within Forma's 512 MB limit, but above PHP's 128 MB default.
- **Excel on the real Forma container:** blocked by the missing `ext-zip` (environment).
- **SQL Server cold start:** the first large export after loading data is slow (Engagement CSV: 39.7 s cold, 3.9 s warm in the final run).
- **Same tenant pattern outside Activity / Reports:** the five deferred M5 / M7 queries listed under Tenant hardening were left unchanged in M9B2 and fixed by the Cross-Tenant Join Hardening Audit (below).

### Cross-Tenant Join Hardening Audit: COMPLETE (approved 2026-10-10)

The security milestone after M9B2, on `feat/gamification-rebuild` from `0a223bbab` ("feat(gamification): complete real admin reports"). It hardens query paths only: no schema change, no new index, no write-path change, and no change to product semantics (XP, badge history, achievement revocation, Challenge statuses, Quiz calculations, Poll anonymity, Leaderboard ranking, course completion, Reports columns).

#### Scope

- **Code audited:** all production PHP of `plugins/Gamification/` (`src/`, `Features/` controllers and views, the plugin root files): repositories, services, reports, admin presenters and handlers, Forma event adapters, the outbox processor, exporters, controllers.
- **What was inventoried:** every `FROM` / `JOIN` (`LEFT`, `INNER`), subquery, `UNION` branch, `EXISTS` / `NOT EXISTS`, aggregate, count, lookup and export query. Statements were rebuilt from the PHP string concatenations with the tokenizer, then every reference was reviewed by hand.
  - 319 table references in 34 files: 254 to Gamification tables (196 `FROM`, 58 `JOIN`), 36 to core / LMS tables, 29 derived or dynamic tables built by scoped builders (`Figures`, `paidReward`, `rankMap`).
  - Write templates (`execute()`, `update()`, `insert()`), deliberate cross-tenant reads (`*AcrossTenants`), and every write and event entry point that takes ids.
- **Tenant model applied (M9B2):** for a row (A) that references a Gamification object (B) for a learner (C), each tenant-owned relation is scoped independently. A scoped does not make B safe; C scoped does not make B safe. Read models fail closed.

#### Tenancy inventory

| Tables | Tenancy |
|---|---|
| All 28 Gamification tables (`settings`, `levels`, `rules`, `badges`, `achievements`, `user_state`, `processed_events`, `event_log`, `event_outbox`, `xp_ledger`, `user_badges`, `user_achievements`, `notifications`, `audit_log`, `challenges`, `challenge_participants`, `challenge_progress`, `streak_log`, `leaderboard_cache`, `polls`, `poll_options`, `poll_responses`, `poll_response_options`, `quizzes`, `quiz_questions`, `quiz_options`, `quiz_attempts`, `quiz_answers`) | Tenant-owned: `tenant_id INT NULL`. Cloud is `tenant_id = tenant`; Enterprise is `tenant_id IS NULL`, never 0. |
| Foreign keys (16) | **Id-only** (`badge_id → badges.id`, ...), not composite with the tenant: the database allows a row of one tenant to reference another tenant's object. Hence the read side must scope every referenced object itself. |
| `event_outbox` | Different semantics by design: a maintenance table that the outbox worker reads and claims ACROSS tenants (`*AcrossTenants` helpers only), processing each row under its own tenant. |
| `settings`, `levels` | Uniqueness per tenant through `tenant_uq` (`COALESCE(tenant_id, -1)`). |
| `user_state` | `UNIQUE (user_id)`: one state row per learner globally (a learner belongs to one tenant). |
| `user_achievements`, `user_badges` | `UNIQUE (achievement_id, user_id)` / `(badge_id, user_id, grant_seq)`: not tenant-aware (see Remaining concerns). |
| `core_user` | Forma's; tenant-scoped through its own `tenant_id` column where Forma has one (Cloud), every user on the Enterprise main instance. |
| `core_setting`, LMS tables (`learning_course`, `learning_courseuser`, tracking, tests, certificates, competences) | Forma's; read by learner id. `learning_course.tenant_id`, where it exists, is applied by Engagement and the course picker. |

#### Original five findings (deferred from M9B2)

Each was reproduced before fixing in all four directions (Cloud A → B, Cloud B → A, Enterprise → Cloud, Cloud → Enterprise) with inconsistent rows on the same learner and object ids. **All five were confirmed; none was a false positive.**

| # | Query | Aliases and predicates before | Joined table tenant-owned | Reproduced leak (before the fix) | Fix |
|---|---|---|---|---|---|
| 1 | `AchievementRepository::openFor` (`:148`) | `{achievements} a` scoped; `LEFT JOIN {user_achievements} u` unscoped | yes | Another tenant's unlock row (same learner, same achievement id) **hid this tenant's achievement** from the open list, so the evaluator never awarded it; another tenant's progress (888) became this learner's "recorded" progress. | `{tenant:u}` in the `ON` clause (keeps the LEFT JOIN) |
| 2 | `AchievementRepository::stats` (`:178`) | `a` scoped; `JOIN {user_achievements} u` unscoped | yes | Three foreign unlocks made this tenant's achievement the "most unlocked" with **3 unlocks** on the admin Achievements cards. | `{tenant:u}` in `ON` |
| 3 | `AchievementSourceRepository::badges` (`:134`) | `{user_badges} ub` scoped; `JOIN {badges} b` unscoped | yes | A grant row of this tenant pointing at another tenant's badge **credited a category achievement from that badge's category** (1 instead of 0) and counted as a held badge (2 instead of 1). | `{tenant:b}` in `ON` |
| 4 | `BadgeRepository::stats` (`:100`) | `{badges} b` scoped; `JOIN {user_badges} g` unscoped | yes | Three foreign grants made this tenant's badge a **top badge with 3 holders** on the admin Badges cards. | `{tenant:g}` in `ON` |
| 5 | `LeaderboardRepository::page` (`:58`) | `{user_state} s` scoped; `LEFT JOIN {levels} lv` unscoped | yes | A state row pointing at another tenant's level showed **that level's name and number** (e.g. "FOREIGN LEVEL", 900) on the learner Leaderboard, the Hub and the admin Leaderboards page. | `{tenant:lv}` in `ON` (the learner stays on the board: LEFT JOIN semantics kept) |

#### Additional findings (full scan)

Four more confirmed, same root cause (correlated count subqueries):

| Query | Reproduced leak | Fix |
|---|---|---|
| `AchievementRepository::all()` (`:28`) | `unlocked_count` 3 from another tenant's unlock rows (admin Achievements list) | `{tenant:u}` in the subquery |
| `AchievementRepository::find()` (`:34`) | the same on one achievement (admin edit, learner detail) | `{tenant:u}` |
| `BadgeRepository::all()` (`:31`) | `earned_count` 3 from another tenant's grants (admin Badges list) | `{tenant:g}` |
| `BadgeRepository::find()` (`:37`) | the same on one badge | `{tenant:g}` |

**Aggregate class (full scan, proven on the test servers and on the real Forma install).** Fourteen aggregates span every definition and counted this tenant's OWN rows even when those rows point at another tenant's definition: the row was scoped, the referenced definition was not. This is the same rule M9B2 applied to `Figures`, Learner Summary and Transactions. No foreign metadata was disclosed, but counts were inflated and the surfaces disagreed with one another. For example, the Hub showed 2 badges while the learner's Badges page and the Learner Summary report showed 1.

| Query | Surface | Fix |
|---|---|---|
| `BadgeRepository::stats` holders | admin Badges cards | join `{badges}` with `{tenant:b}` |
| `BadgeRepository::awardedBetween` | admin Badges cards, Overview "Badges awarded" | the same |
| `AchievementRepository::stats` learners | admin Achievements cards | join `{achievements}` with `{tenant:a}` |
| `AchievementRepository::unlockedBetween` | Achievements cards, Overview "Achievements unlocked" | the same |
| `AchievementRepository::rowsForLearner` | Hub counters, learner Achievements state | the same |
| `UserBadgeRepository::heldBy` | Hub counters, learner Badges state | join `{badges}` with `{tenant:b}` |
| `ChallengeRepository::totals` | admin Challenges summary | join `{challenges}` with `{tenant:c}` |
| `ChallengeRepository::completionsBetween` | Overview "Challenge completions" | the same |
| `PollRepository::responsesBetween` | Overview "Poll participation" | join `{polls}` with `{tenant:p}` |
| `QuizRepository::attemptsBetween` | Overview "Quiz participation" | join `{quizzes}` with `{tenant:z}` |
| `LeaderboardRepository::page` badges column | learner Leaderboard, Hub, admin Leaderboards | join `{badges}` with `{tenant:bb}` |
| `AchievementSourceRepository` `perfect_quiz`, `quiz_passed`, `poll_answered` | achievement progress / unlocks | join `{quizzes}` / `{polls}` with their predicate |

No archived or active filter was added, so archived definitions keep their history. Counts keyed to one already-scoped definition id (for example "attempts of quiz :q" or "participants of challenge :c") need no join: the id is this tenant's.

Everything else is scoped: after the fix every one of the 58 Gamification-table `JOIN`s carries its own predicate in its `ON` clause, and every Gamification-table `FROM` carries its own predicate in its statement, with 13 reviewed exceptions:
- 4 whose predicate is built in a separate `$where` variable: `QuizPerformanceReport` (`qa`), `AwardsReport` (`ub`, `ua`) and `ChallengeParticipationReport` (`p`);
- 9 outbox worker queries, deliberately cross-tenant (maintenance table).

Deliberate cross-tenant reads (`*AcrossTenants`) touch only core / LMS tables or the database clock, never a Gamification table.

#### Root cause and fix strategy

- **Root cause:** the `Db` guard requires at least one `{tenant}` token per statement, not one per tenant-owned table. A statement could scope its driving table and still resolve or count a referenced row of another tenant through an id-only relationship. Writes were never affected, because every write path resolves its objects first through a scoped `find()` / `lock()`.
- **Fix strategy:** the smallest change with the existing template, `{tenant:alias}`, on the referenced table: in the `ON` clause for joins (so a `LEFT JOIN` stays a `LEFT JOIN`), in the subquery's `WHERE` for correlated counts. No ad-hoc tenant SQL, no request-derived tenant, no new helper. 9 predicates for the five findings and their four companions (4 files), plus 14 scoped definition joins for the aggregate class (8 files). In total, 23 query changes in 8 repositories.

#### Surfaces audited

- **Count / page / hydration:** every server-side paginated model builds its count and its page from the same query: Activity, Transactions (aligned in M9B2), the Learners directory, the Leaderboard, and the eight Reports, whose exports snapshot from that query. Behaviour test: with rows pointing at every kind of foreign object, each model's count equals its returned rows, with and without a search.
- **Search- and filter-dependent joins:**
  - Transactions' search-only joins are `LEFT JOIN`s that carry their own predicates (`{tenant:ru}`, the `core_user` rule), and its definition joins are unconditional since M9B2.
  - Learner Summary's base-level join is scoped in both variants.
  - No ownership boundary depends on a search, filter or sort value.
- **Sort-dependent joins:** none. Report and list sorts order columns already selected; no join is added for a sort.
- **Exports:** CSV, Excel and PDF run the providers' own `count` / `page` / `export` queries (Reports) or the repository query (Transactions CSV). The Event Log CSV is built from the scoped rows on the page. Screen and export share one boundary.
- **Write paths:**
  - Badge grants, achievement unlocks, challenge joins, poll responses and quiz attempts resolve every referenced id through a scoped `find()` / `lock()` and the learner through `belongsToScope`.
  - Another tenant's id is refused as not found, and a rule cannot be saved with another tenant's badge.
  - No write-path change was needed (tested).
- **Event paths:**
  - Forma events and outbox rows run under the trusted tenant (the request scope, or the row's own tenant in the worker).
  - Rules, challenges, quizzes, polls, badges and achievements are loaded through scoped repositories.
  - A tenant's rule whose stored badge id was edited to another tenant's badge fails in isolation ("That badge no longer exists") and writes nothing (tested).
- **Repository API:** every Gamification-table lookup by raw id (`find`, `lock`, `get`, `stats`, `openFor`, `page`, `badges`, `level`, ...) carries the tenant predicate itself. Tenant safety is guaranteed at the repository boundary, not assumed from the caller.

#### Tests

- **`TenantJoinIntegrationTestCase`** (MySQL / MariaDB and SQL Server, 10 tests). Every case runs in four directions: Cloud A → B, Cloud B → A, Enterprise → Cloud, Cloud → Enterprise. Each asserts the concrete leaked value and that legitimate same-tenant data stays visible.
  - Open achievements (#1).
  - Achievement counts: `stats`, `all`, `find` (#2, +2).
  - Badge achievement source (#3).
  - Badge holder counts: `stats`, `all`, `find` (#4, +2).
  - Leaderboard level, on the repository, the learner standings and the admin standings (#5).
  - Count / page parity across Leaderboard, Activity, Learners directory and Transactions, with and without search.
  - Write and event paths.
  - The aggregate class: every cross-definition aggregate ignores this tenant's rows pointing at another tenant's badge, achievement, challenge, poll or quiz, and still counts legitimate rows.
  - Two M9B2 gaps the behaviour-only mutation run exposed:
    - an Activity reward entry whose `ledger_id` points at another tenant's ledger row;
    - Learner Summary achievements pointing at another tenant's achievement.

    The M9B2 fixtures had made the definition foreign too, or used an achievement id that did not exist, so only the architecture test killed those three mutants.

  Every finding's test fails on the pre-fix code and passes after.
- **`TenantJoinArchitectureTest`** (unit, 4 tests). It rebuilds statements with the tokenizer (it is not a SQL parser) and checks:
  - every Gamification-table `JOIN` in the plugin carries `{tenant:alias}` in its `ON` clause;
  - every Gamification-table `FROM` carries one predicate per declared alias;
  - the 13 exceptions are asserted individually;
  - the deferred five and the 14 aggregate-class joins are pinned by targeted assertions.

  It fails on the pre-fix code.
- **M9B2 regression:** the Activity branch, `latestPerLearner`, `Figures`, Learner Summary, Leaderboard-report, Transactions and Engagement tenant tests all pass unchanged.

#### Verification

- **Reproduction before fixing:** every finding was reproduced with the concrete leaked value (another tenant's level name and number, unlock state, progress, badge category, holder / unlock counts, reward XP) in all four directions, on the pre-fix code, before any change. Every behavioural test fails on the pre-fix code and passes after.
- **Mutation testing (security):** 51 mutants, each removing exactly one tenant predicate.
  - 23 are new: the five findings, their four companions, and the 14 aggregate-class joins.
  - 28 are the M9B2 hardening predicates, re-run as a regression check.
  - They were run against the BEHAVIOURAL suites only: 8 integration suites; the architecture test was deliberately excluded.
  - **Final run from a clean baseline: 51 / 51 killed, 0 survivors.**
  - An intermediate run exposed three M9B2 predicates that only the architecture test had killed: the Activity badge and achievement reward-ledger joins, and Learner Summary achievements. They were closed with behavioural tests, then re-run KILLED.
  - **Restoration:** the source digest is identical before and after (`46e76c2f9792965d`), and `sha256sum -c` passes for all 230 production files.
- **Matrix:**

  | Engine | Tests | Assertions | Skipped | Failures | Errors | Warnings |
  |---|---|---|---|---|---|---|
  | MySQL 8.0 (unit + schema + infrastructure) | 1,148 | 12,888 | 415 | 0 | 0 | 0 |
  | MariaDB 10.11 (MySQL-driver suites) | 397 | 4,639 | 8 | 0 | 0 | 0 |
  | SQL Server 2022 (MSSQL-driver suites) | 397 | 4,575 | 9 | 0 | 0 | 0 |

  - MySQL skips: 407 SQL Server-only tests and the 8 `GMF_PERF` measurements (run separately, below).
  - MariaDB: the 8 measurements.
  - SQL Server: the 8 measurements and "SQL Server has no unsigned integers".
  - Regression suites in the same run: the M9B2 hardening (Activity branches, `latestPerLearner`, `Figures`, Learner Summary, Leaderboard report, Transactions, Engagement polls), M7 Leaderboards and Achievements, M8a, M8b, M9B1, M9B2 and the export tests, all green.
- **Performance** (median of 7–9 runs, HEAD `0a223bbab` against the final sources, measured twice where noisy):
  - **Leaderboard** (10,000 learners, 100,000 ledger rows): every page, search, Hub and admin page within run-to-run noise on MySQL, MariaDB and SQL Server (for example, SQL Server admin page 250: 47.8 / 33.9 ms before, 39.3 / 34.1 ms after).
  - **Catalog** `all` / `find` / `stats` / `openFor` (200,000 grant and unlock rows): within noise on all three engines.
  - **Overview and Hub aggregates** (80,000 rows per table): within noise on MySQL and SQL Server. MariaDB pays about +25 ms per date-window KPI, for example poll responses 11.6 → 40.5 ms and quiz attempts 16.6 → 40.8 ms: one definition lookup per counted row.

  A semi-join form (`IN (SELECT id ... WHERE {tenant})`) was measured and is not faster, so the plain join was kept. No index was added: none removes the per-row definition check, and nothing measured needs one.
- **Real Forma** (Enterprise install, `http://127.0.0.1:8901`, one login per user, from a checksum baseline of every Gamification table plus `core_user`, `learning_course`, `learning_courseuser`):
  - **Legitimate data:** 14 pages captured with the HEAD sources and with the final sources: admin Badges, Achievements, Leaderboards, Overview, Activity, and the Learner Summary, Leaderboard, Badges & Achievements and Engagement reports; learner Hub, Achievements, Badges, Leaderboard and Activity. **Identical, so no legitimate data disappears.** All pages returned 200, with no browser errors.
  - **Inconsistent data**, seeded for a ghost Cloud tenant (99901):
    - its badge, achievement, level, challenge, poll and quiz;
    - its grants and unlocks on Enterprise definitions;
    - the Enterprise learner's state pointing at its level;
    - Enterprise rows pointing at its badge, achievement, challenge, poll and quiz.

    With the HEAD sources the admin Overview and the Leaderboards pages showed "9 — XT FOREIGN LEVEL", and every surface was inflated: badge cards 5 → 8, achievement cards 3 → 6, Overview KPIs (badges 5 → 6, achievements 9 → 10, challenge completions 15 → 16, polls 4 → 5, quizzes 7 → 8), Hub badges 1 → 2 and achievements 3 → 4, leaderboard badges 1 → 2. **With the final sources no foreign name and no inflated figure appears anywhere.** The only change is fail-closed: the learner whose state points at the foreign level shows no level ("—" / 0).
  - **Cleanup:**
    - every synthetic row was removed (0 left);
    - the login side effects (2 ledger awards, notifications, processed events, event log and outbox rows, the login rule's counter, `user_state`) were reverted;
    - **30 of 31 tables are checksum-identical to the baseline**, Gamification tables included.
    - `core_user` differs only in `lastenter` / `updated_at` of the two test accounts (admin, gmf_learner). The baseline held values written by the M9B2 verification logins, which M9B2 never recorded, so they cannot be restored byte-for-byte; they are set to the last M9B2 login time.
- **Schema:** unchanged. No migration and no index.

#### Remaining tenant-isolation concerns (not changed here; recorded)

1. **Uniqueness keys are not tenant-aware** (schema): `user_achievements UNIQUE (achievement_id, user_id)` and `user_badges UNIQUE (badge_id, user_id, grant_seq)`. A corrupt foreign row with the same (object, learner) pair can make a legitimate insert of the owning tenant fail (availability, not disclosure). Reads now ignore such a row. Fixing the constraint is a schema change, out of scope here: a read-only audit reproduced the collision on all three engines, and it is fixed by the separate **Tenant-Aware Grant Uniqueness** milestone (below, COMPLETE).
2. **Achievement course and LMS sources** (`AchievementSourceRepository`: course completion, LO tracking, course tests, certificates) count the learner's own Forma records by learner id, as designed in M7. They do not apply `learning_course.tenant_id` (Engagement and the course picker do). This is a learner's own LMS activity, not another tenant's Gamification data. Aligning it would change course-completion achievement semantics. **Course-Achievement Tenancy: DEFERRED — PRODUCT/DOMAIN DECISION**; the source semantics are not modified. *(Resolved 2026-10-19: see Whole-Plugin Completion.)*
3. **MariaDB Overview KPIs** cost about 25 ms more each at 40,000 rows per tenant per table (measured above); acceptable now, and to be watched at larger volumes.
4. **Real-Forma verification hygiene:** snapshot full `core_user` rows (not only checksums) before any verification login, so that login bookkeeping can always be restored byte-for-byte.

### Tenant-Aware Grant Uniqueness: COMPLETE — APPROVED (2026-10-14)

Implemented as approved (candidate C). The audit and the approved design are kept below, followed by the implementation, migration, verification and operational notes.

**Problem (reproduced in the audit).**
- `user_badges` has `UNIQUE (badge_id, user_id, grant_seq)` and `user_achievements` has `UNIQUE (achievement_id, user_id)`. Neither includes the tenant.
- An inconsistent row of one tenant therefore blocks the legitimate insert of another. This was reproduced A → B, B → A, Enterprise → Cloud and Cloud → Enterprise, on both tables and all three engines:
  - MySQL / MariaDB: `1062 Duplicate entry ... for key gmf_user_badges_seq` and `... gmf_user_ach_unique`;
  - SQL Server: `2601 Cannot insert duplicate key row ... unique index gmf_user_badges_seq` and `... gmf_user_ach_unique`.
- The grant or unlock is then never awarded. This is availability, not disclosure.

**Domain invariants.**
- **Badge grant:** one occurrence per (tenant, badge, learner, `grant_seq`):
  - `grant_seq` is never reused;
  - revoked grants stay as history and count toward `max_obtainable`;
  - repeatable badges have one row per occurrence.
- **Achievement:** exactly one row per (tenant, achievement, learner), holding progress and then the unlock. A revocation is history and is never re-earned or re-awarded.
- **`grant_key`** is a SHA-256 identity that already embeds the tenant. It stays globally unique and unchanged.

**Approved design (candidate C).** It follows the existing `settings` / `levels` convention, with the foreign-key column kept first because these unique keys also back the foreign keys on MySQL / MariaDB.

- **MySQL / MariaDB:**
  - Add a generated `tenant_uq = COALESCE(tenant_id, -1)` to `user_badges` and `user_achievements`. It is used only by the unique keys; `tenant_id` itself stays NULL for Enterprise, never 0 and never -1.
  - Badge unique index: `(badge_id, user_id, grant_seq, tenant_uq)`.
  - Achievement unique index: `(achievement_id, user_id, tenant_uq)`.
  - `grant_key` uniqueness is preserved.
- **SQL Server:**
  - Badge unique index: `(badge_id, user_id, grant_seq, tenant_id)`.
  - Achievement unique index: `(achievement_id, user_id, tenant_id)`.
  - SQL Server treats NULLs as equal in a unique index, so Enterprise uniqueness is enforced without a generated column (verified).
- **Enterprise** remains `tenant_id IS NULL`. Its uniqueness is still enforced: a duplicate Enterprise row is rejected on all three engines (verified).

**Rejected candidates.**
- Plain `tenant_id` on MySQL / MariaDB (A): NULLs are distinct there, so it allows duplicate Enterprise rows.
- A functional key part (B): MariaDB 10.11 does not support it.
- Separate Cloud and Enterprise keys (D): they work, but need two keys and an extra column per table.

**Deployment order (no data rewrite).**
1. Add `tenant_uq`. A VIRTUAL column is `ALGORITHM=INSTANT`; a STORED one needs a table copy. SQL Server needs no column.
2. Create the new unique indexes. `ALGORITHM=INPLACE, LOCK=NONE` succeeds on MySQL / MariaDB. On SQL Server `ONLINE = ON` succeeds on Enterprise / Developer; Standard / Express build offline under a short lock.
3. **Verify the new indexes are installed** (the schema guard).
4. **Only then drop the old indexes.** On MySQL / MariaDB this is only possible once a new index leading with the foreign-key column exists. It is in place / metadata-only.

The steps are idempotent (`schema.sql` runs on every update), and an interrupted deployment is safe: while both keys exist the rules are only stricter. The existing data has no duplicates under either key and no cross-tenant collisions.

**Rollback limitation.**
- Before the old indexes are dropped, rollback is trivial: drop the new index and the column.
- After they are dropped, the old keys can be recreated only if no cross-tenant pairs were written in the meantime (the very rows the new keys allow). Rollback after step 4 is therefore forward-fix only.

**Impact.**
- **Concurrency:** unchanged within a tenant. The badge row lock, the tenant-scoped `nextSeq` and the achievement insert-first / re-read path keep their guarantees, and a same-tenant duplicate is still rejected.
- **Production PHP logic:** no change.
- **To change:** `db/{mysqli,mssql}/schema.sql`, `tools/gen-schema.py` (FK-leading `tenant_uq` variant), `CanonicalSchema` / `SchemaInstaller` verification, and the schema, upgrade and FK tests.
- **New tests:** a behavioural collision test and its mutants.

#### Implementation

**Keys (both fresh install and upgrade end in exactly this schema).**

| Table | MySQL / MariaDB | SQL Server | Replaces (dropped) |
|---|---|---|---|
| `user_badges` | `UNIQUE gmf_user_badges_tenant_seq (badge_id, user_id, grant_seq, tenant_uq)` | `UNIQUE gmf_user_badges_tenant_seq (badge_id, user_id, grant_seq, tenant_id)` | `gmf_user_badges_seq (badge_id, user_id, grant_seq)` |
| `user_achievements` | `UNIQUE gmf_user_ach_tenant_unique (achievement_id, user_id, tenant_uq)` | `UNIQUE gmf_user_ach_tenant_unique (achievement_id, user_id, tenant_id)` | `gmf_user_ach_unique (achievement_id, user_id)` |

- MySQL / MariaDB: `tenant_uq INT AS (COALESCE(tenant_id, -1)) VIRTUAL` on both tables. `tenant_id` is never written as a sentinel; Enterprise stays `tenant_id IS NULL`.
- The foreign-key column leads each new key, so on InnoDB the new key backs the FK (the old key could not be dropped otherwise, error 1553).
- `grant_key` stays globally unique (`gmf_user_badges_key`), unchanged.
- No production PHP changed: the XP ledger, reward idempotency, `BadgeService::grant` (badge row lock, tenant-scoped `nextSeq`) and `AchievementService::unlock` (insert, duplicate-key catch, scoped re-read) are untouched. They catch any `DbException` and never depend on an index name.

**Files.**
- `tools/gen-schema.py`: `TENANT_KEYS` (new key, columns, retired key) and `TENANT_UQ_VIRTUAL`. Generates the fresh-install keys (MySQL inside `CREATE TABLE`; SQL Server through the guarded statement only), the guarded upgrade statements, and the `CanonicalSchema` model (`tenant_uq_added`, `unique_keys`, `retired_indexes`).
- `db/mysqli/schema.sql`, `db/mssql/schema.sql`, `src/Install/CanonicalSchema.php`: regenerated. The FK-compatible table order is unchanged.
- `src/Install/SchemaInstaller.php`:
  - `check()` accepts a released table without `tenant_uq` (the update adds it).
  - `verify()` additionally requires each new key to be UNIQUE, unfiltered and to have exactly the canonical columns in order; it reports a retired key that is still present, and (MySQL / MariaDB) a `tenant_uq` whose expression is not `COALESCE(tenant_id, -1)`. MySQL reports the expression as `coalesce(`tenant_id`,-(1))` and MariaDB as `coalesce(`tenant_id`,-1)`; both are normalised.

**Migration (`schema.sql` runs on every install and update; every step is guarded and idempotent).**
1. *Inspect / check:* the installer's preflight compares the existing schema with the canonical model (the released schema is accepted).
2. *Data:* nothing is rewritten. The released data has no duplicate under the new keys (they are strictly finer than the old ones), so creation cannot fail on existing rows.
3. *Add the column* (MySQL / MariaDB) if missing: `ALTER TABLE … ADD COLUMN tenant_uq … VIRTUAL`.
4. *Create the new unique key* if missing.
5. *Verify, then drop:* the released key is dropped only when the new key exists and is UNIQUE, not filtered, and has exactly the canonical columns in the canonical order (MySQL: `information_schema.statistics`; SQL Server: `sys.indexes` / `index_columns`). Otherwise it is left in place.
6. *Verify:* `SchemaInstaller::verify()` fails the install (stage VERIFY, the old key kept, the reason reported) on any deviation.

While both keys exist the rules are only stricter, so an update interrupted at any step is safe, and the next update completes it (tested after every step).

**Verification.**
- **Behavioral collision tests**, in four directions (A → B, B → A, Enterprise → Cloud, Cloud → Enterprise; `TenantJoinIntegrationTestCase::testAnotherTenantsStrayRowNeverBlocksALegitimateGrantOrUnlock`):
  - a stray row of another tenant no longer blocks `grantManual`, `grantAutomatic` (repeatable, grants 1 and 2) or `unlockManual`;
  - `max_obtainable` still refuses (409);
  - the stray rows are untouched;
  - same-tenant duplicates are refused by the keys.
- **Schema tests** (`SchemaIntegrationTestCase`):
  - per-tenant uniqueness including Enterprise NULL: duplicate Enterprise and duplicate same-tenant rows are rejected, and tenants 31 / 32 / NULL coexist;
  - a revoked grant's number is never reused;
  - the next `grant_seq` is accepted;
  - one achievement row per (tenant, achievement, learner);
  - `grant_key` stays global;
  - foreign keys are enforced.
- **Upgrade tests** (`SchemaUpgradeTestCase`; fixture `tests/Schema/fixtures/xt/*` = the committed `9597331b1` `schema.sql`):
  - the defect is reproduced on the released schema;
  - the update then leaves every grant and unlock identical: Enterprise and tenants 31 / 32, repeatable seq 1–3, revoked grant, progress, unlock and revoked unlock;
  - the collision is fixed, and duplicates, the global `grant_key` and both foreign keys are still enforced;
  - reruns are no-ops;
  - an interruption after each step (6 on MySQL / MariaDB, 4 on SQL Server) never leaves a table without a unique key, and the next update completes it with the data kept;
  - a wrong replacement (non-unique, or without the tenant) never causes the released key to be dropped: the install fails at VERIFY with the reason, and the other table is still upgraded;
  - a wrong column order and a wrong `tenant_uq` expression are reported exactly.
- **Concurrency:** the existing badge and achievement concurrency tests (concurrent replays award once, distinct grants stop at the maximum, concurrent unlocks and evaluations unlock once) pass on the new keys on three engines.
- **Matrix (final verification, 2026-10-14, `tests/run-matrix.sh`, exit 0)**, including every new test (also the wrong-expression test) and the M7, M8a, M8b, M9B1, M9B2 and Cross-Tenant regressions:

  | Engine | Tests | Assertions | Skipped | Failures | Errors | Warnings |
  |---|---|---|---|---|---|---|
  | MySQL 8.0 (unit + schema + infrastructure) | 1,165 | 14,758 | 423 | 0 | 0 | 0 |
  | MariaDB 10.11 (MySQL-driver suites) | 405 | 6,285 | 8 | 0 | 0 | 0 |
  | SQL Server 2022 (MSSQL-driver suites) | 405 | 5,331 | 10 | 0 | 0 | 0 |

  Skips:
  - MySQL: the SQL Server-only suites and the 8 `GMF_PERF` measurements;
  - MariaDB: the 8 `GMF_PERF` measurements;
  - SQL Server: the 8 `GMF_PERF` measurements, the unsigned-integer test, and the wrong-`tenant_uq`-expression test (MySQL / MariaDB only: SQL Server keys use `tenant_id` itself).

  An earlier final run showed 2 MySQL upgrade failures (`Cannot drop index 'gmf_user_badges_seq'`). The cause: an isolated mutant re-check (drop-before-create) rewrote `schema.sql` on disk while that run was in progress. The files were verified byte-identical afterwards, the failures did not reproduce in 44 targeted reruns, and a clean run without concurrent activity passed. Lesson: never run mutants concurrently with a matrix.
- **Final migration checks:**
  - the generator regenerates `schema.sql` (both engines) and `CanonicalSchema.php` byte-identically;
  - fresh install, upgrade from the previous committed schema, interrupted-step resume, rejection of a conflicting replacement, wrong column order and wrong expression, no early drop of the old key, foreign keys enforced and idempotent reruns are all covered by the passing suites above on three engines (expression: MySQL / MariaDB).
- **Mutants:** 12 / 12 killed, each by a behavioral assertion, not by an unrelated setup failure. The first, incoherent version of the sentinel mutant failed at install; it was rewritten and then killed behaviorally. Drop-before-create is refused by InnoDB itself (FK 1553), which fails the update. Implementation and tests are unchanged since the mutant runs. Generator mutants are coherent (schema and canonical model regenerated, so the installer's own verification agrees with them); an unmutated baseline passes every targeted suite. Sources were restored byte-for-byte (SHA-256 checked).

  | Mutant | Killed by |
  |---|---|
  | Keys without the tenant | stray-row test (duplicate key), per-tenant schema tests, upgrade tests — three engines |
  | MySQL keys on nullable `tenant_id` | duplicate Enterprise rows accepted (MySQL / MariaDB) |
  | Non-unique new key (installer check also weakened) | same-tenant duplicates accepted (three engines). The concurrency tests do **not** kill it: the services serialize on their own, so the key is a second line of defense |
  | Released key kept | stray-row test (MySQL / MariaDB), upgrade tests (three engines) |
  | Released key dropped first | interrupted-upgrade test: a table without a unique key |
  | Drop guard weakened | wrong-replacement test: the released key dropped behind a non-unique key (three engines) |
  | Sentinel that collides (`COALESCE(tenant_id, 31)`) | Enterprise row blocked by tenant 31 |
  | Installer: retired-key check, unique-key check, `tenant_uq_added`, expression check or column-order check removed | the corresponding upgrade / verify test |

#### Performance and production impact

Measured on the isolated test servers. Each case starts from the released schema, uses Enterprise + three tenants, and runs the whole new `schema.sql` while a second connection inserts a grant every 20 ms.

| Engine | Rows (grants / achievement rows) | add `tenant_uq` | new badge key | drop old badge key | new achievement key | drop old achievement key | whole update | concurrent insert, max wait |
|---|---|---|---|---|---|---|---|---|
| MySQL 8.0 | 100k / 50k | 0.09 s | 0.33 s | 0.01 s | 0.14 s | < 0.01 s | 0.69 s | 76 ms |
| MySQL 8.0 | 1M / 500k | 0.03 s | 3.44 s | 0.01 s | 1.30 s | < 0.01 s | 4.98 s | 75 ms |
| MariaDB 10.11 | 100k / 50k | 0.01 s | 0.13 s | 0.02 s | 0.06 s | < 0.01 s | 0.27 s | 12 ms |
| MariaDB 10.11 | 1M / 500k | 0.04 s | 2.17 s | 0.03 s | 0.68 s | < 0.01 s | 2.97 s | 30 ms |
| SQL Server 2022 (Developer) | 100k / 50k | — | 0.18 s | 0.10 s | 0.06 s | 0.06 s | 0.45 s | 184 ms |
| SQL Server 2022 (Developer) | 1M / 500k | — | 0.70 s | 0.12 s | 0.37 s | 0.06 s | 1.31 s | 701 ms |

- **MySQL / MariaDB locking:**
  - the VIRTUAL column is added `INSTANT` (metadata only, no table copy);
  - the unique key is built `INPLACE` with concurrent DML allowed (`LOCK=NONE` is the default for a secondary index): writes continued throughout, with only short metadata locks at the start and end;
  - dropping the old key is in place / metadata-only.
- **SQL Server locking:**
  - the statements build the index **offline** (no `ONLINE` option, so that one script works on every edition); writes to that table wait for the build, which is the 701 ms measured at 1M rows;
  - `ONLINE = ON` is available only on Enterprise / Developer (and Azure SQL), not on Standard / Express / Web, so it is not used, and it is not claimed that all editions support online builds;
  - dropping a non-clustered index is metadata-only but takes a short schema-modification lock.
- **Recommendation:** run the update in a normal maintenance window, or at low traffic. Expect seconds per million grant rows; on SQL Server Standard / Express, grant writes pause for the duration of the build. Cross-tenant data is never rewritten.
- **Rollback limitation:**
  - before the old keys are dropped, rolling back means dropping the new key and the column;
  - after they are dropped, the old keys can be recreated only if no cross-tenant (object, learner) pair has been written since — exactly what the new keys allow. Rollback is therefore forward-fix only;
  - the plugin keeps no down-migration.
- **Canonical comparison:** a fresh install and an upgraded install both pass `verify()` against the same `CanonicalSchema`. On MySQL / MariaDB, `tenant_uq` is in a different column position after an upgrade (appended); position is not part of the schema contract.

**Course-Achievement Tenancy: DEFERRED — PRODUCT/DOMAIN DECISION.** It is not part of this milestone, and course-achievement source semantics are not modified. *(Resolved 2026-10-19: see Whole-Plugin Completion.)*

### Streak Tracking: S1–S7 APPROVED (S7 approved 2026-10-19); NOT COMMITTED

Approved architecture: option C — authoritative day records, plus a cached learner summary that is always rebuildable. Phases S1–S7, each stops for review. Approved product decisions:
- Course completions count only when learner-initiated (actor attribution, S2).
- Polls never count.
- Activity is recorded even while the module is off.
- No automatic backfill.
- At-risk indicator shown.
- Streak achievements use the longest streak.
- Lists can be sorted by the effective current streak.
- Day history is kept.

**S1 — domain, calculator and persistence (approved, not committed).**
- **Day records** (`streak_log`):
  - One row per tenant, learner and LMS-timezone calendar day.
  - New `categories INT NOT NULL DEFAULT 0`, a bit set of the activity kinds seen that day (`Streaks\StreakCategory`):
    - `PROGRESS = 1`: `lo.completed`, `course.completed`.
    - `ASSESSMENT = 2`: `test.completed`, `quiz.completed`; passes are not listed, so an attempt never counts twice.
    - `LOGIN = 4`: `user.login`.
  - Qualifying-activity mode to mask: `course_progress` → 1, `quiz_attempt` → 2, `login` → 4, `any` → 7.
  - `poll.completed` and every other event can never be recorded (the repository refuses them).
- **Tenant-aware key:**
  - `UNIQUE gmf_streak_tenant_day (user_id, activity_date, tenant)`: MySQL / MariaDB use the VIRTUAL `tenant_uq`, SQL Server uses `tenant_id` (NULLs compare equal).
  - It replaces the tenant-blind `gmf_streak_day` by the Tenant-Aware Grant Uniqueness mechanism (`TENANT_KEYS`), with the same guarded order: add column, create key, verify the exact definition, then drop the old key.
  - Released rows are kept unchanged with `categories = 0`: never counted, no activity kind invented. The table is not assumed empty.
- **Summary** (`user_state`):
  - `current_streak` is the run of consecutive days **ending on** `last_activity_date`, not the streak as of today. `longest_streak` is the longest run.
  - The effective current streak is `StreakSummary::current($today)`: the run while the last day is today or yesterday (grace day), otherwise 0.
  - `atRisk($today)` means the last qualifying day was yesterday.
  - An untracked learner shows "No streak yet", never a verified 0.
- **One algorithm:** `StreakCalculator`.
  - A day is the event's `occurredAt` converted to the installation's LMS timezone.
  - Calendar-date arithmetic, so daylight saving never merges or splits days.
  - Order- and duplicate-independent.
  - Streak challenges now use the same calculator.
- **Writes:**
  - `StreakRepository::record()` is idempotent and safe to race; a concurrent insert of the same day is turned into a category update.
  - `StreakService::recalculate()` checks tenant membership via `RewardEngine::prepare()`, locks the learner's `user_state` row (the lock balance mutations take), and rebuilds and stores the summary only when it changed.
  - The rebuild is deterministic, idempotent and awards nothing.
  - `StreakRepository` is the only code allowed to set the three streak columns of `user_state`, enforced by `RewardInvariantTest`.
- **Verification** (final run, `tests/run-matrix.sh`, exit 0):

  | Engine | Tests | Assertions | Skipped | Failures / errors / warnings |
  |---|---|---|---|---|
  | MySQL 8.0 | 1,213 | 16,225 | 438 | 0 |
  | MariaDB 10.11 | 420 | 7,381 | 8 | 0 |
  | SQL Server 2022 | 420 | 5,875 | 10 | 0 |

  - New tests:
    - calculator (midnight, UTC versus Lagos, New York daylight saving, leap and year boundaries, grace and expiry, order independence);
    - categories (registry events only, polls and passes never);
    - schema (Enterprise / Cloud uniqueness);
    - upgrade (from the previous release with populated rows; interruption after each of 9 / 6 tenant-key steps; reruns);
    - repository and service, four isolation directions;
    - concurrency (10 overlapping same-day records; 8 overlapping rebuilds).
  - Mutants: 16 / 16 killed, including two that bypass the `{tenant}` guard. The generator and sources were restored byte-for-byte (SHA-256).
- **Performance:**
  - The calculator takes about 4 ms per learner-rebuild for three years of days (13 ms for ten).
  - One learner's day query on a 3-million-row table: median 1.8 ms, 95th percentile 3.5 ms, using `gmf_streak_tenant_day`.
  - Tenant-wide rebuild benchmarks belong to S3 / S7.

**S2 — actor attribution and event recording (approved, not committed).**
- **Actor** (`Events\Actor`): who caused an event, as opposed to its subject learner.
  - Captured on the server when the event is raised (`Infrastructure\FormaActor::current()`), never from the request:
    - a web request with an authenticated, non-anonymous `FormaUser` is that user;
    - the command line (imports, scheduled tasks, the event worker) is `system`;
    - anything else is `unknown`.
  - Relative to the subject it is learner, administrator (another authenticated user: admin, instructor, manager), system or unknown.
  - Only "learner" qualifies; everything else fails closed.
  - Not part of the event identity, so deduplication, receipts, the XP ledger and rule rewards are unchanged.
- **Where the actor is captured:**
  - `FormaEventBridge::handle()` captures it with the tenant scope and time, `PendingEvent` carries it, and `LmsEventDispatcher` attaches it with `NormalizedEvent::withActor()`.
  - The learner quiz controller passes it to `QuizAttemptService::submit()`. With no actor, the submission is unknown.
  - Polls are unchanged and never qualify.
- **Outbox:**
  - New nullable `event_outbox.actor_kind` and `actor_id` columns (guarded upgrade). The claim and rebuild paths restore the actor.
  - NULL means unknown: every row queued before attribution existed, never a guessed learner.
  - A redelivery keeps the first row's actor.
- **`StreakTracker`** (an `EventSubscriber`, after `ChallengeEngine`, before `AchievementEvaluator`):
  - Records an approved event (`StreakCategory`) caused by its learner, on the event's own LMS-timezone day.
  - All approved categories are recorded whatever the mode and while the Streaks module is off; the mode only selects what the summary counts.
  - `StreakService::recordDay()` locks the learner's `user_state` row, writes the day and updates the summary in **one transaction**, after a tenant-membership check. It awards nothing.
- **Verification** (`tests/run-matrix.sh`, exit 0; 0 failures, errors and warnings):

  | Engine | Tests | Assertions | Skipped |
  |---|---|---|---|
  | MySQL 8.0 | 1,250 | 16,781 | 454 |
  | MariaDB 10.11 | 436 | 7,759 | 8 |
  | SQL Server 2022 | 436 | 6,133 | 10 |

  - Pipeline tests (outbox → `RuleEngine` → subscribers, three engines) cover:
    - every approved kind qualifies for the learner;
    - administrator, other-user, system, unknown and legacy (no actor) events never qualify, while their rules still pay;
    - Polls, passes, enrolments, certificates and competencies never qualify;
    - complete category history in every mode;
    - recording while the module is off;
    - delayed and out-of-order events keep their original day;
    - midnight in Lagos;
    - duplicates and retries;
    - 11 overlapping events from separate connections;
    - Cloud and Enterprise isolation in four directions;
    - the direct membership check;
    - nothing awarded.
  - End-to-end tests through the real Forma adapters: learner versus administrator, system and unknown for LO and course completions, plus login.
  - Quiz attribution and the outbox actor columns on upgrade are also tested.
  - Mutants: 14 / 14 killed, with sources restored byte-for-byte.
- **Fixed during S2:** the outbox claim query listed its columns explicitly, so the actor would not have reached the subscribers. The pipeline tests caught it.
- **Known limits:**
  - An administrator's completion of an LO the learner later completes is the same occurrence (Forma keeps one tracking row), so the learner's own completion is deduplicated away.
  - The actor of a real browser sign-in still has to be confirmed on real Forma (S7).
  - REST calls without a user session are unknown and never qualify.

**S3 — rebuild and controlled backfill (approved, not committed).**
- **Command** (`tools/streaks.php`, command line only):

  ```
  php plugins/Gamification/tools/streaks.php rebuild --tenant=<id>|enterprise [--user=<id>]
      [--after=<cursor>] [--batch=200] [--limit=0] [--max-runtime=0] [--scan-days]
  php plugins/Gamification/tools/streaks.php backfill --tenant=<id>|enterprise
  ```

  - `rebuild --user=N` rebuilds one learner and prints the summary, with the effective current streak and at-risk flag as of today.
  - `rebuild` with no `--user` rebuilds the whole tenant in batches (`--batch`, at most 1,000).
  - `--limit` (learners) and `--max-runtime` (seconds) stop at a batch boundary and print the cursor `next`. `--after=<next>` resumes from it.
  - `--scan-days` is the opt-in repair pass; see Rebuild semantics.
  - Output is one JSON line per batch (`"progress"`) plus a final line with counts, `failed` learner ids, `complete`, `next`, seconds and peak memory.
  - Exit codes: 0 done; 1 failure, including learners that could not be rebuilt (listed, so a rerun retries them); 2 usage error; 3 backfill unsupported (nothing written).
  - Examples: `rebuild --tenant=enterprise`; `rebuild --tenant=42 --batch=500 --max-runtime=300`; `rebuild --tenant=42 --after=181200`; `rebuild --tenant=enterprise --user=11849`.
- **Trusted tenant selection** (`TenantScope::forCommandLine`, `TenantRegistry`):
  - `--tenant` is required; there is no default and no inference from a session or request.
  - `enterprise` is always `tenant_id IS NULL`, never 0.
  - A numeric id must be canonical: positive, at most INT max, no leading zero, no expression or list. Malformed input is refused before any database work.
  - A numeric id is accepted only on a Cloud instance (`TenantContext::isCloudInstance()`, `APP_INSTANCE`). It must also name a tenant the LMS has provisioned, meaning `core_domain_configs.orgId`, the same record `TenantContext::getTenantByOrgId()` uses.
  - `FormaTenantRegistry` reads that record through the plugin's read-only, allow-listed connection. The command-line boot does not load core's `sql_query()`; the first real run caught this.
  - Every learner is then checked against `core_user` for that tenant before anything is written.
- **Rebuild semantics** (`StreakRebuildService`, reusing `StreakService` / `StreakRepository`):
  - The summary is recomputed from the stored day records only, under the tenant's current qualifying-activity setting, with the same `StreakCalculator` as live recording.
  - It recomputes the stored run (ending on the last qualifying day), the longest run and the last qualifying day. The today / yesterday grace rule stays a read-time rule (`StreakSummary::current($today)`).
  - An unreadable setting is refused rather than defaulted.
  - Day rows and their categories are never changed: a mode change is just a rebuild from the same rows, and switching back restores the previous result.
  - A summary with no days behind it is reset.
  - A corrupt stored summary is detected by raw comparison and rewritten. Corruptions covered include a negative run, longest below the run, a wrong, future or missing day, an unreadable date and INT max.
  - **Batch:** keyset over the tenant's `user_state` rows by row id, a pure range read of the `(tenant_id)` index on every engine. Then:
    1. one `core_user` membership query (a deleted learner, or one now in another tenant, is skipped);
    2. one short transaction that locks the batch's `user_state` rows (the lock every live streak and balance update takes), reads their days in one streamed statement, and writes only the changed summaries in one `UPDATE … CASE` statement.
  - Live recording creates the state row before the first day and state rows are never deleted, so the batches reach every recorded day.
  - `--scan-days` additionally finds day rows without a state row (written outside the plugin). It reads the tenant's whole day history, so it is opt-in.
  - The learner-attribution and membership decisions of S2 are unchanged.
- **Concurrency and recovery:**
  - **Recording during a rebuild:** an event recorded concurrently waits for, or is waited on by, the batch's row locks. Either order ends with the summary matching the days.
  - **Overlapping rebuilds:** the batches serialise on the same locks and compute the same result. The second one writes nothing.
  - **Failed batch transaction** (deadlock, timeout, error): the whole batch rolls back, then is retried learner by learner (`StreakService::rebuild`, one short transaction each). A learner that still fails is reported and the run goes on; a rerun repairs it.
  - **Interrupted run:** the transaction size is one batch, so nothing is half-written. A rerun from `--after=<next>`, or from 0, is idempotent.
  - **Late days:** an older day arriving after newer activity merges runs, and live recording and a rebuild agree.
  - No transaction spans more than one batch.
- **No reward side effects.** A rebuild changes only the four streak summary columns of `user_state`, and creates a state row (XP 0, no level) for a learner with days and none. A test compares every other Gamification table, and the non-streak `user_state` columns, before and after a rebuild that crosses a streak-achievement threshold. Nothing else changes:
  - no XP awarded or deducted;
  - no ledger entry, receipt, badge, achievement or notification;
  - no rule execution, event-log or outbox row.

  S6 will unlock streak achievements; S3 does not.
  - Reading a Cloud tenant's settings for the first time creates its default settings rows, as any first page view does (existing `SettingsService` behaviour).
- **Backfill: not supported, explicit no-op** (`StreakBackfillService`, `backfill` exits 3).
  - A historical day may only come from a record that proves all of: event type; trusted tenant; subject learner; occurrence time; learner actor; accepted processing; a deduplicated occurrence identity. The stored history cannot prove all of these.

  | Source | Missing |
  |---|---|
  | `event_log` | No actor column, so no row can be shown learner-initiated, and pre-S2 events must not be assumed so. One row per processing attempt (`rewarded`, `duplicate`, `no_match`, `skipped`, `failed`, `rejected`) with no occurrence identity, so redeliveries cannot be deduplicated. Written best-effort, and only since installation. |
  | `event_outbox` | Has the identity and, since S2, the actor. But every learner-attributed row was already delivered to `StreakTracker`, so it adds no day. Older rows are unknown, and processed rows are deleted after 14 days. |

  - The command writes nothing. It reports what it examined, read-only: qualifying `event_log` rows by result and outbox rows by actor (learner, other or unknown). Polls are not even counted.
  - On the real Forma data (clone) it found 130 qualifying `event_log` rows, 92 of them `duplicate`, and 106 outbox rows, all with an unknown actor.
  - Streak history therefore starts with live recording (S2).
- **Performance.** `GMF_PERF=1` uses `StreakRebuildPerformanceTestCase`.
  - Fixture: two Cloud tenants with interleaved learner ids, each learner with 30 qualifying days in mixed categories and a stale summary. The SQL and write counts come from a counting proxy around Forma's driver.
  - Results for 10,000 learners per tenant (600,000 day rows):

    | Engine | First rebuild (batch 200) | Repeat (all current) | Mode change (batch 1000) | One learner |
    |---|---|---|---|---|
    | MySQL 8.0 | 3.2 s, 3,111/s | 2.5 s, 0 writes | 3.3 s | 9 ms |
    | MariaDB 10.11 | 2.4 s, 4,145/s | 1.8 s, 0 writes | 3.0 s | 7 ms |
    | SQL Server 2022 | 11.0 s, 912/s | 3.8 s, 0 writes | 11.7 s | 22 ms |

  - Every engine: 8 statements and 1 `UPDATE` per batch (402 statements and 50 writes for 10,000 learners). About 201,000 day rows were read, only the batch's own. Peak memory was +0.6 MB at batch 200 and +2.5 MB at batch 1000.
  - At 50,000 learners per tenant (3 million day rows, MySQL), throughput stays roughly linear:
    - first rebuild 23.1 s (2,168/s); repeat 31.2 s;
    - keyset page 2.2 ms; one batch about 50–240 ms;
    - the `--scan-days` pass alone 28.5 s.
  - Plans (MySQL): keyset on a range of `gmf_user_state_tenant` or `PRIMARY`; batch days on a range of `gmf_streak_tenant_day`.
  - Changes made because of these measurements:
    - The first keyset (`DISTINCT user_id` over `streak_log`) scanned the tenant's day rows on every batch: 33 s for a repeat rebuild at 10,000 learners.
    - A `user_id` keyset over `user_state` still sorted per batch.
    - One `UPDATE` per learner cost about 3.5 ms each on SQL Server.

    The design moved to the state-row-id keyset and set-based writes. **No index was added.**
- **Real Forma** (a throwaway clone of `forma_real`, upgraded with the Plugin Manager; `forma_real` itself was never written):
  - Single-learner, batched (2 batches) and repeated (0 writes) rebuilds were correct.
  - A mode change to `any` and back changed the summaries as expected, with the day rows unchanged.
  - Backfill exited 3 with nothing written. Checksums of every Gamification table except `user_state`, and the non-streak `user_state` columns, were unchanged.
  - In Cloud mode: an unknown tenant was refused (exit 2); a provisioned tenant was accepted and its non-member learner skipped; an Enterprise install refused a numeric tenant.
  - `forma_real` itself (pre-S1 schema) fails closed with exit 1, and its checksums were unchanged.
- **Verification** (`tests/run-matrix.sh`, exit 0; 0 failures, errors and warnings):

  | Engine | Tests | Assertions | Skipped |
  |---|---|---|---|
  | MySQL 8.0 | 1,299 | 17,129 | 472 |
  | MariaDB 10.11 | 453 | 7,992 | 9 |
  | SQL Server 2022 | 453 | 6,366 | 11 |

  - The one extra skip per engine is the S3 performance test (`GMF_PERF=1`).
  - New tests: 16 integration tests per engine (`StreakRebuildIntegrationTestCase`) and 15 unit tests (`StreakRebuildCommandTest`). They cover:
    - single-learner, Cloud-tenant and Enterprise rebuilds;
    - cross-tenant isolation in three directions;
    - every qualifying mode, from the same days;
    - empty history;
    - seven kinds of corrupted summary;
    - an interrupted run resumed from its cursor;
    - failed batch transactions, both before and after the write;
    - deleted and moved learners;
    - an older day arriving late;
    - live recording concurrent with two overlapping rebuilds (separate connections);
    - no reward or notification side effects;
    - the backfill no-op, including duplicate event-log rows, unattributed outbox rows and Poll exclusion;
    - the tenant registry against `core_domain_configs`;
    - command-line tenant validation and the command's safety rules.
  - Mutants (run after the matrix, never during it): **25 / 25 killed**, every source restored byte-for-byte (SHA-256). They cover:
    - tenant option and registry bypasses;
    - dropped tenant predicates in the keyset, batch days, `--scan-days` and membership;
    - a skipped membership check;
    - an ignored mode and an ignored limit;
    - a non-idempotent write;
    - hidden corruption;
    - no retry;
    - XP and notification side effects;
    - the backfill claiming support, counting Polls, reading other tenants' outbox rows, or trusting unattributed rows;
    - the command bypassing the registry. This last one is killed by a static check only, because the command needs a Forma boot.
- **Known limits:**
  - Backfill is unsupported (above).
  - Actor attribution covers events raised since S2 only. An administrator's completion that precedes the learner's own is still deduplicated away (S2 limit).
  - A rebuild reflects the current setting. After a mode change, run `rebuild` for the tenant; until then, live recording updates each learner's summary on their next activity. An admin trigger is S5's.
  - `--scan-days` reads the whole day history. It is not needed in normal operation.

**S4 — learner UI (APPROVED).**
- **Source of truth.** Every streak a learner sees is derived from the authoritative day records (`streak_log`), never from the cached summary on `user_state`.
  - The derivation uses the tenant's current qualifying-activity mode and the LMS-timezone "today" (`StreakCalculator::dayOf(now, date_default_timezone_get())`).
  - The read is tenant-scoped and limited to the signed-in learner (`FormaUser`, server-side).
  - The cached summary can be expired, because it holds the run ending on its last day, or stale after a mode change (S3). So the learner UI never shows it.
  - Reads write nothing.
- **Hub streak tile** (`StreakService::learnerView` + `Streaks\StreakPresenter`):
  - Shows the effective current streak under the grace rule. An expired run shows 0 days, never the old run.
  - The note is the at-risk warning ("At risk: learn today to keep it going") when the last qualifying day was yesterday and nothing has qualified today.
  - Otherwise the note is "Longest: N days".
  - A learner without any qualifying day gets a mode-specific way to start a streak (for example "Complete a lesson or course to start one").
  - The "Preview data" marker is gone.
- **Seven-Day Streak card:**
  - It now shows the last seven LMS calendar days, oldest first, with today last. The old mock showed a Monday–Sunday week with "upcoming" days.
  - Each day is **done** (a qualifying day under the current mode), **missed** (a muted dash) or **pending** (today, with nothing yet).
  - Day names come from calendar dates, so midnight, month and year ends, and leap days are exact.
  - The at-risk or start note sits under the heading. Screen-reader text names every day's state.
  - Days after today (clock skew) are not counted.
  - It uses one query: the learner's qualifying days, which also gives the longest streak.
- **Learner leaderboard** (`LeaderboardService`):
  - Each row, the pinned viewer and the Hub mini leaderboard carry the learner's effective current streak.
  - The value comes from `StreakRepository::currentRuns`. It reads the page's learners' recent days only: one query over 32 days for the whole page and the pinned row together.
  - A learner whose run reaches that window's edge is read further, one learner per query, taking only older days, in windows of 256 and 2,048 days, then unbounded.
  - Why per learner: a wide multi-learner date range made SQL Server scan the whole table, because the unique key does not cover `categories`. It measured 92 ms at 1.8M rows; a per-learner equality seek costs about 1–2 ms on every engine. No index was added.
  - Cost: one query per page, plus up to three per learner whose current run is longer than a month, bounded by the page size.
  - Ranking stays XP-based. Competition ranks, ties in user-id order, paging, pinning and anonymisation are unchanged; a test compares rows with streaks on and off.
  - Admin standings (an admin page, not redesigned) also get the effective value instead of the raw cache.
- **Module visibility:** with `module_streaks` off:
  - the Hub has no streak tile or card (as before);
  - the leaderboard has no Streak column or "N-day streak" text, and rows carry `streak = null`;
  - activity is still recorded and the history kept (S2, tested);
  - nothing is awarded.
- **Stale summaries after a mode change:**
  - **Protection:** because the learner UI derives from the day records under the current mode, a mode change shows up immediately on the Hub and leaderboard, with no rebuild and no per-request tenant-wide work.
  - **Dependency for S5:** the cached summary itself is still stale until `tools/streaks.php rebuild` runs. Anything that reads the cache (streak sorting, reports, achievements, S5 / S6) needs S5's settings-change workflow to trigger or require that rebuild.
- **Not changed:** the LMS shell, header, sidebar and dashboard layout, and the card designs. The only additions are the missed-day dash and the note line, styled with existing tokens and theme-aware. The unused Phase 2 `gmf_dashboard_widget_html` mock helper is untouched.
- **Real Forma** (a throwaway clone of `forma_real` upgraded with the Plugin Manager, a separate web container, Playwright at 1440 and 390 px; the clone was removed afterwards and `forma_real` was not written):
  - At-risk learner: tile "5 days", at-risk note, longest 12 days, week pattern missed / five done / today pending.
  - New learner: "0 days" plus the start hint, and a week with nothing invented.
  - Leaderboard: an expired learner whose cache was set to 30 showed "0 days".
  - Switching the mode to `any` immediately counted the learner's real sign-in that day, recorded live by S2 (6 days, today done).
  - Module off removed the tile, the card and the Streak column.
  - XP ranks with ties (7, 7, 9) were unchanged.
  - No plugin resource failed to load.
- **Performance** (`GMF_PERF=1`, `StreakLearnerViewPerformanceTestCase`):
  - Fixture: two tenants of 5,000 learners each, every learner with XP and a run of 180 qualifying days ending today, plus one learner with 1,095 days. Figures are medians.
  - Results:

    | Engine | Leaderboard page, streaks off → on | Deep page + pinned, off → on | Hub mini leaderboard | Hub view (180 days) | Hub view (1,095 days) |
    |---|---|---|---|---|---|
    | MySQL 8.0 | 25 → 49 ms | 37 → 56 ms | 48 ms | 1.9 ms | 9.6 ms |
    | MariaDB 10.11 | 34 → 56 ms | 53 → 72 ms | 44 ms | 3.2 ms | 9.0 ms |
    | SQL Server 2022 | 16 → 59 ms | 32 → 90 ms | 39 ms | 2.9 ms | 17.3 ms |

  - The fixture is the worst case: every row and the pinned viewer has a 180-day run. Streaks then add 12 statements (1 page query plus 11 long runs) and about 2,000 rows read. With runs under a month they add exactly one statement; this is tested.
  - Before the per-learner change SQL Server took 145 ms per page, and before reading only older days on wider passes, 98 ms.
  - The Hub view is always one query. Nothing writes.
- **Verification** (`tests/run-matrix.sh` on the final code, exit 0; 0 failures, errors and warnings):

  | Engine | Tests | Assertions | Skipped |
  |---|---|---|---|
  | MySQL 8.0 | 1,332 | 17,242 | 488 |
  | MariaDB 10.11 | 468 | 8,075 | 10 |
  | SQL Server 2022 | 468 | 6,449 | 12 |

  - Two of the skips are performance tests, which run only with `GMF_PERF=1`.
  - New tests: 14 integration tests per engine (`StreakLearnerViewIntegrationTestCase`) and 3 presenter unit tests. `M8aArchitectureTest` was updated because the Hub no longer has a preview marker. The integration tests cover:
    - a new learner;
    - a current streak including today;
    - the grace day and at-risk flag;
    - an expired run never shown as active, despite a cache saying 5;
    - the longest run from older history;
    - seven-day boundaries across a year end and a leap day, with a future day ignored;
    - all four qualifying modes on the Hub and the leaderboard;
    - stale and corrupt caches never shown;
    - the XP ranking identical with streaks on and off (ranks 1, 2, 2, 4, …), with no double pin;
    - a 45-learner board: one extra query per page, the pinned viewer's streak, stable tie order;
    - the bounded read equal to the full calculator at every window edge (31, 32, 33, 256, 257 and 2,100 days, long history, future day);
    - the module off: recording kept, history kept, nothing shown;
    - isolation for Cloud A→B, Enterprise→Cloud and Cloud→Enterprise;
    - reads writing nothing in any table.
  - Mutants (run after the matrix): **20 / 20 killed**, every source restored byte-for-byte (SHA-256). They cover:
    - the mode, the grace rule, today pending, at risk, the seven-day window and future days on the Hub;
    - tenant predicates on the Hub and the leaderboard;
    - the leaderboard's grace day, window widening, mode and future days;
    - showing the cached streak;
    - the module switch on the leaderboard and the Hub mini leaderboard;
    - double pinning and order changes;
    - three presenter mutants.
- **Known limits:**
  - Leaderboard cost grows with the length of the current runs shown (about 2,000 rows for eleven 180-day runs) and adds up to three queries per learner with a run longer than a month.
  - The mini leaderboard shows no streak (unchanged design).
  - Streak sorting and admin streak screens are S5's.

**S5 — admin UI, reports and sorting (APPROVED).**
- **Two sources, one rule.** Every admin streak figure is the *effective current streak*: the run ending on the last qualifying day under the tenant's current mode. It counts only while that day is today or yesterday (LMS timezone); otherwise it is 0. The longest streak and the last qualifying day are shown beside it.
  - **Per-learner screens** (the directory rows, the learner profile) derive from the day records, like S4: `StreakService::adminViews` uses one tenant-scoped, batched query per page (`StreakRepository::summaries(ids, mask, today)`), counts no day after today, and writes nothing. So they follow a mode change at once.
  - **Lists sorted or paged across the whole tenant** (the three reports) cannot derive per learner before paging. They read the cached summary on `user_state` through one SQL expression (`Streaks\StreakSql::effective`: `CASE WHEN last_activity_date BETWEEN yesterday AND today THEN current_streak ELSE 0 END`). They use it **only while the summaries are current** for the tenant's mode (below). Otherwise the cell says "Updating" and the column cannot be sorted. A stale or expired cached value is never shown or used to order.
- **Admin learner directory** (`LearnerDirectoryService`): a Streak column with "N days", an "At risk" chip (last day yesterday, nothing today), and "Longest N · Last <date>" or "No streak yet". Same table design; theme tokens only (`.gmf-learners-risk`). Mobile cards get a labelled Streak row.
- **Admin learner profile** (the JSON profile endpoint and its card): current streak, at risk, longest and last qualifying day, replacing "Not tracked yet". The learner is read under the trusted tenant scope (`Db::current()` from Forma's session, never a request parameter). A learner of another tenant returns no profile, and no other tenant's days are read (tested in both directions and for Enterprise).
- **Admin leaderboard** (`LeaderboardService::adminStandings`): S4's effective current streak per row from the day records. Ranking stays XP-based, ties and paging are unchanged. The admin standings page has no sort controls, so streak sorting is offered where the interface already sorts: the reports.
- **Reports** (no ninth report):
  - **Learner Summary:** Current streak (days) and Longest streak (days), both sortable.
  - **Leaderboard:** Current streak (days), sortable; ranks stay the XP board's.
  - **Engagement:** Current streak (days), sortable.
  - The notes say the streak is today's effective value under the current mode and is **not limited by the report's date range**. The date range keeps filtering the period figures (XP, challenges, quizzes, polls) and the learner set exactly as before.
  - Poll privacy is unchanged: the streak columns read only day records and summaries. Polls never count toward a streak (S2), so a streak reveals nothing about anonymous poll participation.
  - **Exports:** CSV, Excel and PDF use the same definitions, query, order and cell formatting as the page. Streak values are exported as numbers. While updating, every format says "Updating" (the CSV wrote a blank before the real-Forma check found it; fixed and tested).
- **Effective-streak sorting:**
  - Sorting is part of the provider's `ORDER BY`, before `LIMIT` / `OFFSET` (or the export's chunked snapshot), never PHP after paging.
  - Expired streaks sort as 0. Ties are stable: by name, then id (Learner Summary, Engagement), or in board order (Leaderboard). Exports use the same order.
  - Every join is tenant-scoped (`{tenant:s}` on `user_state`), and the expression's dates are bound parameters.
  - A streak sort that is unavailable (module off, or summaries updating, e.g. an old bookmark) falls back to the report's default order and direction. Before the real-Forma check it kept the requested direction, i.e. rank reversed; fixed and tested.
- **Mode-change workflow** (`Services\StreakSummaryStatus`, `Repositories\StreakSummaryStateRepository`):
  - **Freshness marker:** an internal settings row `_streak_summaries` per tenant: mode, state (`current` | `rebuilding`), token, cursor, done / total, failed, retry count, since (UTC). It is never shown or posted as a setting (`SettingsSchema::isInternal`). Every change is a compare-and-set on the stored value, scoped to the tenant.
  - **Saving a new qualifying mode** marks the summaries `rebuilding` for that mode **in the same transaction** as the setting: 8 statements, 3 writes, about 7–20 ms at 20,000 learners. No rebuild runs in the web request. The save message says reports are updating in the background.
  - **The event worker** (`tools/process-events.php run`, the existing scheduled job) advances every rebuilding tenant in bounded slices: up to 5,000 learners or 20 s per run, each tenant in its own scope (`withScope(TenantScope::forTenant(...))`). It uses the S3 rebuild (`StreakRebuildService::rebuildTenant` with the S3 per-learner locking, its calculator and its "writes only what changed"), resuming from the stored cursor.
  - **Completion:** only when a full pass finishes **with no failed learner** does the marker become `current`. A failed learner schedules another full pass (counted in `retried`) for the **next** worker run. A permanently failing learner therefore costs one pass per run, not a retry loop. This came from the mutation round: the first version looped until the run's budget was spent. A newer mode change replaces the token and restarts the rebuild for the newest mode; a run that finishes an old token cannot mark the new mode current.
  - **`tools/streaks.php rebuild`** (S3 CLI): a complete, failure-free, tenant-wide run for the current mode marks the summaries current, by compare-and-set against the marker read before it started. A change made meanwhile is never overwritten.
  - **Safe default:** a missing marker (a tenant upgraded from before S5) or an unreadable one means "not current". Reports show "Updating" until the worker's first pass. A tenant whose settings are created fresh starts `current`, since it has no cached summaries yet.
  - **Feedback:** Settings shows "Streak values in reports are updating for this setting (done of total learners) … learner screens are already up to date", plus failures to retry. The report notes say "Updating: … (done of total learners)".
  - **History:** day records are never touched. Only `user_state` summaries are rewritten, and only where they changed.
  - **Guarantee for S6:** a reader of cached summaries must check `StreakSummaryStatus::isCurrent()` (current state *and* the tenant's current mode). The marker cannot read current while any learner's summary may still reflect another mode.
- **Hub mini leaderboard audit:** the approved Hub redesign shows rank, avatar, name and XP only, with no streak. This is intentional and left unchanged. `LeaderboardService::hub()` still attaches the S4 effective streak (one bounded query) that the view does not display; it is kept so the S4 contract and tests stay unchanged.
- **Module off** (`module_streaks`):
  - the directory, profile and admin leaderboard show no streak element;
  - the three reports have no streak column, note or sort;
  - activity is still recorded (S2) and history is kept;
  - the marker workflow keeps running so the summaries are current when the module returns;
  - nothing is awarded.
- **Security:**
  - All reads and writes use the request's trusted tenant scope.
  - The only cross-tenant read is the worker's tenant discovery: one `selectAcrossTenants` over two setting keys. It is an asserted exemption in `TenantJoinArchitectureTest`, and each tenant is then advanced in its own scope.
  - Admin pages and exports keep the existing `view` / `manage` + CSRF guards.
  - Nothing writes XP, badges, achievements or notifications (tested on all tables).
  - Directory, profile and admin leaderboard streaks are batched per page (no N+1; statement counts asserted).
- **Real Forma** (a throwaway clone of `forma_real`, upgraded with the Plugin Manager, on a separate web container; the clone, container and config override were removed afterwards, and `forma_real` was verified unchanged by table checksums):
  - **Fixture:** day records seeded on the clone only, for four existing users:
    - current 5 (today included);
    - current 3 at risk, with a 7-day older run;
    - expired, with an 8-day run that ended Oct 8;
    - login-only for 6 days.
  - **Upgraded tenant, no marker yet:**
    - Settings showed "updating".
    - All three reports showed "Updating" in the streak columns, offered no streak sort, and said so in CSV and PDF.
    - The directory, profile and admin leaderboard already showed 5 / 3 (at risk) / 0 / 0 from the day records.
  - **After one real worker run** (`process-events.php run`: 1,023 learners, 3 summaries updated):
    - The reports sorted by streak gave 5, 3, then 0s. The expired learner, whose cache reads 8, sorted as 0.
    - Longest-streak sorting gave 8, 7, 5. Ascending order and name ties were stable.
    - CSV and PDF matched the page.
  - **Mode change through the Settings UI** (`course_progress` → `any`):
    - The save message reported updating; Settings showed "(0 of 1,023 learners)".
    - Reports showed "Updating" at once, and an old "sort by streak" link fell back to rank ascending.
    - The profile showed the login-only learner's 6 days immediately.
    - After the next worker run, the reports put that learner first (6) and counted the admin's real sign-in that day (recorded live by S2) as 1.
  - **Module off:** no streak column in the directory, leaderboard or any report; no profile stat; 30 day records kept.
  - **Rewards:** the only rows written during the run came from the clone's existing daily login rule on the admin's real sign-in (+10 XP and its toast). No badge, achievement or streak-caused write.
  - **Screens:** checked at 1440 and 390 px. No page errors.
  - **Excel:** not checked on this container, which has no `ext-zip` (environment, as since M9B1; the controlled export-error notice was shown). Excel output is verified by the integration tests on all three engines.
- **Performance** (`GMF_PERF=1`, `StreakAdminPerformanceTestCase`: a 20,000-learner Cloud tenant beside an equally large neighbour with interleaved ids; every learner with XP and a cached summary, one third current, one third expired, one third none; 10 day records each for two thirds; medians):

  | | MySQL 8.0 | MariaDB 10.11 | SQL Server 2022 |
  |---|---|---|---|
  | Learner Summary by streak, page 1 / page 1,999 | 299 / 424 ms | 310 / 314 ms | 87 / 249 ms |
  | Leaderboard by streak, page 1 / page 1,999 | 275 / 296 ms | 311 / 325 ms | 154 / 152 ms |
  | Engagement by streak, page 1 / page 1,999 | 208 / 310 ms | 187 / 202 ms | 73 / 126 ms |
  | Default order, page 1 (LS / LB / EN) | 294 / 267 / 195 ms | 290 / 205 / 180 ms | 253 / 117 / 122 ms |
  | CSV export by streak (LS / LB / EN) | 1.10 / 0.59 / 1.83 s | 0.79 / 0.68 / 1.07 s | 2.34 / 1.38 / 1.54 s |
  | Settings save with a mode change | 13 ms | 7 ms | 20 ms |
  | Background rebuild, 20,000 learners (5 worker runs) | 1.7 s (11,540 / s) | 1.3 s (14,916 / s) | 9.2 s (2,184 / s) |

  - Statements and rows read are the same on page 1 and page 1,999 (paging happens in the database), and streak sorting costs about the same as the report's default order.
  - Exports stream in chunks (peak under 2 MB) and write nothing.
  - The neighbour tenant was never written.
- **Verification:**
  - `tests/run-matrix.sh` on the final code: exit 0; 0 failures, errors and warnings.

    | Engine | Tests | Assertions | Skipped |
    |---|---|---|---|
    | MySQL 8.0 | 1,363 | 18,281 | 503 |
    | MariaDB 10.11 | 482 | 9,027 | 11 |
    | SQL Server 2022 | 482 | 7,401 | 13 |

    The skips are the other engines' suites in each run plus the `GMF_PERF` performance tests.
  - **New tests:**
    - 13 integration tests per engine (`StreakAdminIntegrationTestCase`);
    - 3 unit tests (`StreakAdminReportTest`);
    - a performance test (`StreakAdminPerformanceTestCase`).
  - **They cover:**
    - a new learner, active, grace / at risk, expired, and longest from older history;
    - sign-in days not counted under `course_progress`, and a day after today ignored;
    - mode changes, a superseding change, and a bounded, resumable rebuild;
    - a missing marker (pre-S5), a marker for another mode, and corrupted caches;
    - the CLI compare-and-set, including a change and change-back made while it ran;
    - a failed learner keeping "Updating";
    - sorting before paging, expired as 0, and ties;
    - CSV, Excel and PDF equal to the screen ("Updating" included);
    - report date filters vs the current streak;
    - module off;
    - Cloud A→B, Enterprise→Cloud and Cloud→Enterprise isolation, including marker writes;
    - the worker scoping each tenant;
    - no rewards or notifications (every table compared);
    - one batched query per directory page (no N+1).
  - **Updated tests:** the architecture tests (columns, sortability, the asserted cross-tenant exemption for tenant discovery), and the existing Report, ReadModel, Settings and M9B2 report tests (real streak values instead of "Not tracked yet").
  - The shared test base now flushes the per-request settings cache between tests. Each class has its own database, so a reused tenant id could otherwise see another class's settings.
  - **Mutants** (run after the matrix, never concurrently): **23 / 23 killed**, every source restored byte-for-byte (SHA-256 over the whole plugin). They cover:
    - the expired-as-0 rule;
    - trusting the summaries always, or for another mode;
    - a save that does not invalidate;
    - current despite a failed learner;
    - the CLI without compare-and-set;
    - the worker without per-tenant scope;
    - an unscoped marker update;
    - an unscoped `user_state` join in the reports;
    - the module switch in report SQL, report columns, the directory and the admin leaderboard;
    - streak sorting not applied in SQL (all three reports), and unstable ties;
    - the CSV blank instead of "Updating";
    - a reversed fallback direction;
    - the mode, future days, the expired run and at risk in the directory / profile.
    - The first round killed 17 / 23. The six survivors exposed test gaps (marker of another mode, CLI compare-and-set with the same mode, the failed-learner rule, the tenant-scoped marker write, mode and future days in the directory). Those tests were added, which also led to the one-failed-pass-per-run fix above, and the matrix and mutants were re-run.
- **Known limits:**
  - Report streak values between a mode change and the end of the background rebuild show "Updating". The worker is the existing scheduled job, so completion depends on its schedule; at 20,000 learners per run slice it takes seconds per run.
  - The admin leaderboard page has no sort controls, so streak sorting there is not offered (the Leaderboard report sorts).
  - Excel was not exercised on the real-Forma container (no `ext-zip`).

**S6 — streak achievements (APPROVED).**
- **One system.** The existing "Learning streak" achievement type is now evaluated by the established engine: `AchievementEvaluator` → `AchievementService::unlockAutomatic`. That engine already guarantees one unlock row per (achievement, learner), takes the per-achievement lock, pays XP under the idempotency key `achievement.unlocked / achievement:<id>`, grants the badge once and queues one notification. There is no new grant path, no new table and no daily streak XP.
- **The condition** (`AchievementSourceRepository::count`, type `learning_streak`):
  - It is the learner's **longest** run of consecutive qualifying days, derived from the authoritative day records (`streak_log`) under the tenant's qualifying-activity mode.
  - It is never the current streak, so an expired current streak keeps what was earned.
  - It is never the cached `user_state` summary, so a stale, corrupt, other-mode or "updating" cache can never award anything.
  - The mode and the `module_streaks` switch are read from storage at decision time (`SettingsService::fresh`), not from the request cache. A worker run that outlives a settings save decides on the setting as it is now.
  - Days after today (clock skew) are ignored.
  - Day records exist only for learner-caused, allowlisted events (S2). A Poll, an administrator's or the system's event, or an unknown actor never makes a learner qualify.
  - The type is no longer listed as "not tracked yet" (`UNTRACKED`): the admin list shows "N days" and learners see their progress.
- **Thresholds** are the achievement's existing `target`, validated by the catalog as a whole number from 1 to 1,000,000. 3, 7, 14 and 30 are accepted; 0, negatives, decimals, text and empty values are refused (422). The editor's condition text now reads "Learner must reach a N-day learning streak (consecutive qualifying days; kept once earned)".
- **Permanent and revocable — the existing policy, unchanged.** The achievement model has **no** permanent / revocable setting. Its approved semantics (M7, M8b "permanent-revocation") are:
  - **Every automatic unlock is permanent history.** It stays when its source later drops. For streaks, that covers a current streak expiring, a qualifying-mode change that shortens the longest run, the Streaks module being switched off, and an admin deleting or editing the achievement afterwards (the unlock row stays).
  - **The only revocation is an administrator's audited manual revoke** (Learners → Revoke achievement). It keeps the XP and badge already granted, and the unlock is **never re-earned automatically**: no live event, reconciliation, mode change or module toggle earns it again (`openFor` skips any unlocked row, revoked or not). A manual re-award is refused (409).
  - **Mode changes therefore** can create new unlocks for learners who now qualify (live, or by reconciliation), and can lower the *recorded progress* of open achievements. They never revoke an unlock, whether earned before or after the change.
  - No new revocation policy was introduced.
- **Live evaluation.**
  - The event worker delivers each event to `StreakTracker` (which records the day atomically with the summary, S2) **before** `AchievementEvaluator` (last subscriber, unchanged order). The day of the event is therefore stored when the condition is evaluated.
  - **Reaching a threshold today:** the delivery that completes the run unlocks it, timed at that event.
  - **Several events a day:** one day.
  - **Late or out-of-order events** join historical runs: the longest run is recomputed from all days, and the unlock is timed at the joining event.
  - **Duplicates:** an identity already queued is not queued again.
  - **Retries:** the unlock row and the idempotent XP key are already there, so nothing more is paid.
  - **Concurrent workers:** the learner's state-row lock and the per-achievement lock serialise them; exactly one unlock.
  - **Mode changes:** decided under the mode stored at that moment.
  - **Cost:** one tenant-scoped read of the learner's qualifying days per evaluation pass, shared by all of the learner's streak achievements.
- **Freshness.** Decisions never use cached values, so live evaluation needs no freshness gate and works during a pending rebuild. A learner's activity during a rebuild is recorded (S2) and decided from the day records at once; nothing is lost or deferred. S5's `StreakSummaryStatus` freshness is enforced where cached values *are* used: the reconciliation's candidate selection (below). It runs only while the marker is `current` for the tenant's current mode; a missing, corrupt, rebuilding or other-mode marker means "wait". This replaces the S5 note "S6 must gate on `isCurrent()`": S6 gates the one place that reads the cache, and decides everything else from the authoritative records.
- **Reconciliation** (`StreakSummaryStatus::reconcile`, run by the event worker after `advance()` in `advanceAll`, within the same 5,000-learner / 20 s budget). It catches up learners who qualify without a new event of their own.
  - **When it is owed** (two marker fields, `reconcile` = a pending job with token / keyset cursor / done / unlocked, and `reconciled`):
    - **a rebuild completed:** S5's `advance()` or a full, successful `tools/streaks.php rebuild` marks the summaries current *and* owes a reconciliation;
    - **the Streaks module was switched back on** (settings save);
    - **a learning-streak achievement was created, edited or enabled** (catalog save);
    - **a tenant from before S6** owes one once (no `reconciled` flag).
    The request handlers only set the flag inside their existing transaction. There is no tenant-wide evaluation in a web request.
  - **Candidates:** a keyset page of the tenant's `user_state` rows by user id (one tenant-scoped query with `EXISTS`, every join tenant-scoped). A learner is a candidate when the cached longest streak reaches an active, open learning-streak achievement, or differs from recorded progress on one. Learners who already unlocked everything are not selected again, so a rerun is a constant-cost no-op.
  - **Decision:** each candidate is re-evaluated by the established evaluator, restricted to `learning_streak` (`evaluate($u, $at, ['learning_streak'])`). It decides from the day records under the mode stored now, unlocks through `AchievementService`, and records progress. An unlock this causes that completes another type (a badge achievement, for example) is picked up at the learner's next event, like any other source.
  - **Unlock time:** the reconciliation's time.
  - **Bounded and resumable:** batches of 100 learners, the cursor saved by compare-and-set after each batch.
  - **Idempotent:** the engine's unique unlock and idempotent XP; reruns find no candidate.
  - **Safe alongside live events:** the same per-learner lock and unique keys.
  - **Mode changes:** a newer mode change replaces the marker, so the running reconciliation's next compare-and-set fails and it stops; the rebuild's completion starts a new one from the start. Unlocks already made are never wrong, because each was decided from the day records under the mode stored at that moment.
  - **Failed or interrupted rebuild:** the marker stays `rebuilding`, the reconciliation waits, and nothing is decided from partial results.
  - **The S3 CLI grants nothing itself:** a full successful CLI rebuild only marks current and owes a reconciliation that the worker performs through the engine. A single-learner CLI rebuild does neither.
  - **No automatic backfill** of historical events (S3 rule unchanged).
- **Module off:**
  - activity is still recorded (S2) and history is kept;
  - the condition is not evaluated: no new streak unlock, reward or progress change;
  - existing unlocks are kept (permanent policy);
  - reconciliation reports `module_off` and leaves its job pending.
  **Switched back on:** the save requests a reconciliation, which grants each eligible learner exactly once.
- **Security:**
  - Every read and write uses the event's or request's trusted tenant scope; the worker scopes each tenant (`withScope`).
  - Learner membership is checked by the evaluator (`belongsToScope`) and by recording (S2).
  - Actor attribution comes from S2, so administrator and system events cannot fabricate a streak. Tested: an admin's, the system's and an unknown actor's completions plus Polls record no day and unlock nothing.
  - There are no cross-tenant candidates, grants or revocations (tested A→B, Cloud→Enterprise, Enterprise→Cloud; Enterprise stays NULL).
  - Concurrent workers produce one grant.
  - Achievement configuration still goes through the existing admin guard (manage permission + CSRF).
- **Real Forma** (a throwaway clone of `forma_real`, upgraded with the Plugin Manager, on a separate web container; the clone, container and config override were removed afterwards, and `forma_real` was verified unchanged by table checksums):
  1. **First worker run on the upgraded clone** (no marker): rebuilt 1,023 learners, marked current, completed the one-time reconciliation (no candidate). A second run did nothing.
  2. **Creating an achievement:** the admin created "S6 Three-day streak" (3 days, 15 XP) through the real controller. A target of 0 was refused (422). The list shows "3 days" (no "not tracked yet"). The request only set the reconciliation flag.
  3. **Mode change** to "login" in the Settings UI: rebuild and reconciliation on the next worker run. The admin's own real sign-in that day was recorded live.
  4. **A learner earning it:** with two earlier sign-in days seeded on the clone, `gmf_learner`'s **real browser sign-in** unlocked it in that request:
     - 1 unlock, 1 XP entry, 1 notification;
     - "M7 Steady" (7 days) at 3/7;
     - learner Achievements page: "Unlocked · Earned Oct 17, 2026 · +15 XP" at 1440 and 390 px.
  5. **Duplicates:** three more real sign-ins and two worker reruns changed nothing.
  6. **Mode change back** to course progress, with seeded course days for two learners:
     - nothing was unlocked before the worker ran;
     - one worker run rebuilt and reconciled 4 learners: 3 unlocks, including the pre-existing 7-day "M7 Steady", and out-of-date progress rewritten to 0;
     - `gmf_learner` kept the login-based unlock (permanent).
  7. **Revocation:** the admin revoked one learner's unlock (real endpoint, audited). It was never re-earned.
  8. **Module off and on** (Settings UI): nothing unlocked while off.
  9. **The S3 CLI:** a single-learner rebuild granted nothing. A full rebuild marked current and requested reconciliation; the next worker run unlocked that learner exactly once, and a further run did nothing.
  10. **Totals:** 4 unlocks, 4 XP entries (60 XP), 4 notifications. The audit log recorded the create, 4 settings saves and 1 revoke. No PHP errors.
  The days before "today" were seeded fixtures on the clone. The live days came from real Forma sign-ins (actor = the learner); CLI-driven LMS completions are system events and correctly never count.
- **Performance** (`GMF_PERF=1`, `StreakAchievementPerformanceTestCase`):
  - **Fixture:** a 5,000-learner Cloud tenant beside an equally large neighbour; a third with a 10-day run, a third with 4 days, a third none, plus one learner with 365 days; achievements at 3, 7 and 14 days with XP; worker runs bounded like the real worker (5,000 learners / 20 s).

  | | MySQL 8.0 | MariaDB 10.11 | SQL Server 2022 |
  |---|---|---|---|
  | Reconciliation: 3,335 qualifying learners, 5,004 unlocks with XP | 95 s, 5 runs (35 / s) | 69 s, 4 runs (49 / s) | 322 s, 14 runs (10 / s) |
  | Statements per reconciled learner | 41.6 | 41.6 | 41.6 |
  | Peak memory during reconciliation | +0.54 MB | +0.54 MB | +0.55 MB |
  | Idle worker run once reconciled | 7 statements, 85 ms | 7, 78 ms | 7, 86 ms |
  | Live evaluation, 365-day learner (all unlocked) | 3 statements, 2.7 ms | 3, 2.1 ms | 3, 3.7 ms |
  | Live evaluation, open achievements (progress) | 11 statements, 8.4 ms | 11, 4.7 ms | 11, 20 ms |

  - The cost is the established unlock path (XP ledger, state, notification, each in its own short transaction), constant per learner. There is no N+1 across learners, and memory does not grow with the tenant.
  - Reruns select nobody, and the neighbour tenant was never written.
- **Verification:**
  - `tests/run-matrix.sh` on the final code: exit 0; 0 failures, errors and warnings.

    | Engine | Tests | Assertions | Skipped |
    |---|---|---|---|
    | MySQL 8.0 | 1,401 | 18,461 | 523 |
    | MariaDB 10.11 | 501 | 9,197 | 12 |
    | SQL Server 2022 | 501 | 7,570 | 14 |

    The skips are the other engines' suites in each run plus the `GMF_PERF` performance tests.
  - **New tests:** 18 integration tests per engine (`StreakAchievementIntegrationTestCase`) and a performance test. They cover:
    - thresholds (3/7/14/30; invalid ones refused);
    - longest vs current, an expired current streak, a corrupt cache never trusted, days after today, Polls;
    - the stored (not request-cached) mode and module switch;
    - a live threshold unlock with XP, badge and notification exactly once;
    - several events a day, duplicates and retries (a failure after the unlock);
    - late and out-of-order joins;
    - admin, system and unknown-actor events;
    - permanence across expiry, mode change and module off; revoked never re-earned;
    - a mode change reconciled only after the rebuild, with a live event during the rebuild;
    - a bounded, resumable, idempotent reconciliation;
    - failed and interrupted rebuilds; a mode change during reconciliation;
    - missing, corrupt and other-mode markers;
    - module off and on;
    - achievements created or enabled later;
    - progress following the mode;
    - reconciliation restricted to streak achievements;
    - concurrent live events and reconcilers (separate processes);
    - isolation A→B, Cloud→Enterprise, Enterprise→Cloud.
  - **Updated tests:**
    - M7 `AchievementRuntimeIntegrationTestCase`: a learning streak is now a tracked source;
    - S5 worker test: a current tenant gains only its one-time reconciliation flag.
  - **Mutants** (run after the matrix, never concurrently): **21 / 21 killed**, every source restored byte-for-byte (SHA-256 over the whole plugin). They cover:
    - the source: run or current instead of longest, the cached summary trusted, module ignored, request-cached module or mode, mode ignored, future days, still "untracked";
    - the evaluator's type restriction;
    - reconciliation: never owed, from non-current summaries, while the module is off;
    - candidates: progress clause dropped, unlocked learners re-selected, not tenant-scoped;
    - a cursor that does not advance;
    - a wrong unlock time;
    - the worker never reconciling;
    - re-enabling the module or saving an achievement not requesting reconciliation.
    The first round killed 20 / 21: the "future days" test could not tell the difference (a 3-day run under an old 5). The test was strengthened, and the matrix and every mutant re-run.
- **Known limits:**
  - **Reconciliation cost:** on SQL Server, a reconciliation that unlocks thousands of learners at once (e.g. a new 3-day achievement in a large tenant) takes several worker runs (about 10 learners/s here). Learners' own next events unlock them sooner.
  - **Candidate selection** uses the cached summary while current. Day records written outside the trusted recorders (direct database edits) need a `tools/streaks.php rebuild` before a reconciliation sees them.
  - **Unlock time:** the reconciliation's time, not the day the run was reached.
  - **Chained unlocks:** an unlock by reconciliation that completes another achievement type waits for the learner's next event.

**S7 — final verification, security and release readiness (implemented, awaiting approval, not committed).**

*Changes made in S7* (every change is inside the plugin; no Forma core, Tiga or other plugin file was touched):
- **Chained achievements.** The reconciliation's evaluation is limited to `learning_streak`. Once it unlocks something in a run, it now also evaluates `AchievementEvaluator::CHAINED_TYPES` (`badge_earned`, `xp_earned`, `level_reached`): the types whose source an unlock itself changes. An achievement completed by a streak unlock's badge or XP is therefore unlocked in the same run instead of waiting for unrelated learner activity.
  - **Bounded:** an achievement unlocks at most once per run, so the existing pass loop ends.
  - **Idempotent:** the unlock goes through the same engine and keys as any unlock.
  - **Live delivery:** already evaluated every type, and still does.
  - **Admin manual actions:** already re-evaluated every type, and still do.
  Verified live on real Forma ("S7 Badge holder" unlocked in the same request as the streak that granted its badge) and by reconciliation tests.
- **Reconciliation failure isolation.** A learner whose evaluation throws no longer aborts the batch. The exception is caught, the learner is recorded in the job, and the others continue. Once everyone has been looked at, a new pass is scheduled for the **next** worker run (`retried` + 1, never a loop within one run). Learners already unlocked are no longer candidates, so a retry pass costs only what is still owed. The log line names the learner id and exception class only, never the message.
- **Admin progress indicator.** While a reconciliation is owed, Settings shows "Learning-streak achievements are being checked in the background (N learners checked so far[; some will be retried])". `StreakSummaryStatus::state()` exposes `reconciling`, `reconciled_learners` and `reconcile_failed`.
- **SQL Server reconciliation cost** (profiled per statement shape on SQL Server 2022):
  - **Profile:** 1,001 learners and 1,503 unlocks took 94 s, of which 73.5 s was database time. The bottleneck is per-statement latency (~1.8 ms average; inserts and updates 2.6–5 ms) of the Forma SQL Server driver, which sends literal SQL so most statements compile ad hoc. It is multiplied by the established engine's per-learner, per-unlock transactional path: XP ledger insert, `processed_events` idempotency row, `user_state` update, two notifications (XP toast + achievement toast), unlock and progress rows, membership checks and commits.
  - **Safe improvement made:** the learner's streak source (one read of the qualifying days, plus the two fresh settings reads) is now read once per evaluation run (`AchievementSourceRepository::startRun`) instead of on each pass. An unlock never changes recorded days, and a new run reads afresh, so the "decide on the data as stored now" guarantee holds. Result: 41.6 → 38.6 statements per learner and 94 s → 82 s (about 13%) on the same fixture.
  - **Not done (deliberately):** batching grants across learners would bypass per-learner transactions, idempotency keys and locks.
  - **Operational knob:** `tools/process-events.php run --streak-learners=N --streak-seconds=S` (defaults 5,000 / 20, capped at 100,000 / 3,600) lets an operator finish a large catch-up in fewer runs. Every run resumes from the stored cursor.
  - **Lock contention measured:** live unlocks of learners that a background reconciliation of the same achievement was also processing took a median 14 ms (max 24 ms) on MySQL, with no duplicate unlock or XP.

*Verification summary*
- **Scope audit:**
  - all uncommitted changes (61 modified, 55+ new files) are under `plugins/Gamification/` plus this document;
  - no Tiga, Forma core or other plugin file changed;
  - no merge or stash in progress;
  - no credentials, tokens or keys in the diff or the new files;
  - the 11 local-only files are unchanged (SHA-256);
  - HEAD `5a8e0ceb7` equals the remote.
- **End-to-end lifecycle** (`StreakReleaseIntegrationTestCase`, three engines, and real Forma):
  - **Sources:** genuine learner activity of every approved kind (course object completion, course test, gamification quiz, sign-in).
  - **Pipeline:** actor attribution → outbox → RuleEngine → StreakTracker (the calendar day in the LMS timezone) → the summary → the learner Hub, Seven-Day card and leaderboard → the admin directory, profile and reports → achievement thresholds → exactly-once XP, badge and notification.
  - **Never counted:** Polls, administrators' and system events.
  - **Corruption-proof:** duplicate, retried and delayed deliveries leave the result unchanged.
  - **Real Forma confirmed** with real browser sessions:
    - a course link object completion (`lo.completed` + `course.completed`, actor = the learner);
    - a gamification quiz (`quiz.completed`, actor = the learner);
    - a sign-in (`user.login`, actor = the learner).
    Each completed a 3-day run under its own mode and unlocked once.
- **Security audit:**
  - **Tenant scope:** every new query is tenant-scoped (`{tenant}` / `{tenant:alias}`) and the architecture test enforces it. Cross-tenant reads are limited to membership checks by learner id, the outbox worker and the worker's tenant discovery (an asserted exemption); each tenant is then processed under its own scope.
  - **Request inputs:** all are typed `Get::req` values, validated by allow-lists. No request supplies a tenant, actor or learner to streak code.
  - **Admin writes:** go through `RequestGuard` (manage + CSRF + POST).
  - **Forged requests:** adversarial tests show refused or forged settings requests (no manage 403, forged or missing CSRF 419, signed out 401, GET 405, a posted internal marker 422, a posted tenant id 422) change neither the mode, the module nor the marker.
  - **Real Forma, learner probing admin endpoints:** a learner's GETs to admin settings, reports, export and profile are refused (403); their forged POSTs are redirected away by Forma before the controller and change nothing.
  - **Logs and exports:** new log lines carry no data; exports carry only figures.
- **UI and reports** (real Forma, 1440 and 390 px):
  - **Screens checked:** learner Hub, Seven-Day card, leaderboard, achievements and activity; admin directory, profile, leaderboard, settings and the three reports.
  - **States checked:** sorting by streak; the stale-summary "Updating" state; module off; expired and empty states.
  - **Exports:** CSV, **Excel** and PDF agree with the screen. Excel used an isolated web image with `ext-zip` copied from a same-API PHP 8.1 build; the image was removed afterwards. Excel streak values match the screen and CSV (3, 1, 1, 1, 0) for all three reports.
- **Installation and upgrade:**
  - **Fresh install** through the Plugin Manager on a clone with the plugin removed: 28 tables, `tools/schema.php check` clean, tenant-aware unique keys present, re-run idempotent.
  - **Upgrade** of a populated clone: identical row counts in every table, an identical XP ledger checksum, and identical data over every original `user_achievements` column; only the approved `tenant_uq` column was added.
  - **Three engines:** fresh installs, legacy and TU upgrades, and interrupted / re-run migrations are covered by the schema suites in the matrix.
- **Performance and load** (full `GMF_PERF=1` suite on the final code, all 12 performance tests passing on every engine; medians):

  | | MySQL 8.0 | MariaDB 10.11 | SQL Server 2022 |
  |---|---|---|---|
  | Learner Hub streak view (180 / 1,095 days of history) | 2.0 / 11.0 ms, 1 statement | 3.5 / 11.6 ms | 3.7 / 20.4 ms |
  | Learner leaderboard page with streaks (5,000-learner tenant) | 59 ms | 63 ms | 65 ms |
  | Report sorted by streak, page 1 (20,000-learner tenant) | 327–395 ms | 207–326 ms | 81–162 ms |
  | Report deep page (page 1,999) | same statements and rows as page 1 | same | same |
  | CSV export by streak (20,000 rows) | 0.8–2.0 s, under 2 MB | 0.8–1.1 s | 1.6–3.3 s, under 2 MB |
  | Settings save with a mode change | 11 ms, 8 statements | 7 ms | 19 ms |
  | Summary rebuild, 20,000 learners (worker runs of 5,000) | 1.9 s (10,404 / s) | 1.6 s (12,869 / s) | ~9.6 s (2,093 / s) |
  | CLI first rebuild, 10,000 learners × 30 days | 3.4 s (2,910 / s) | 2.5 s (3,938 / s) | 11.3 s (882 / s) |
  | Achievement reconciliation, 3,335 qualifying learners / 5,004 unlocks with XP | 86 s, 5 runs (39 / s) | 62 s, 4 runs (54 / s) | 290 s, 12 runs (12 / s) |
  | Statements per reconciled learner; peak memory | 38.6; +0.1 MB | 38.6; +0.15 MB | 38.6; +0.1 MB |
  | Idle worker run once reconciled | 7 statements, 92 ms | 7, 72 ms | 7, 95 ms |
  | Live evaluation per event | 3–11 statements, 2.5–7.4 ms | 1.9–5.2 ms | 2.6–18.5 ms |
  | Live unlocks while a background reconciliation unlocks the same achievement (lock contention) | median 17 ms, max 23 ms | median 14 ms, max 17 ms | median 65 ms, max 134 ms |

  - **Concurrency:** concurrent learner events (separate processes) are covered by the S2, S6 and S7 integration tests: one unlock, one XP entry, one notification.
  - **Worker recovery:**
    - a crashed run leaves the cursor where it was, so the next run re-evaluates that batch harmlessly (tested);
    - a failing learner is retried on the next pass (tested);
    - rebuilds resume from their cursor (S3 / S5).
  - **Practical limits:**
    - one worker run (default 5,000 learners / 20 s) completes a summary rebuild for about 5,000 learners on every engine.
    - Achievement reconciliation is bound by the unlock path: roughly 2,000–5,000 unlocks per minute on MySQL / MariaDB and ~700 on SQL Server, on these test containers.
    - A one-off catch-up of tens of thousands of unlocks on SQL Server takes several minutes of worker time; use a larger `--streak-seconds` or more frequent runs.
    - Everything learner- or request-facing is constant-cost per page.
  - **Memory:** the existing PDF report export benchmark (TCPDF, 1,000 rows) needs more than PHP's 128 MB CLI default; the suite ran with `memory_limit=512M`, which is what the Forma web configuration in this environment uses. That export is not part of streak tracking.
- **Final verification** (on the final source tree):
  - `tests/run-matrix.sh`: exit 0; 0 failures, errors, warnings and deprecations.

    | Engine | Tests | Assertions | Skipped |
    |---|---|---|---|
    | MySQL 8.0 | 1,413 | 18,522 | 529 |
    | MariaDB 10.11 | 507 | 9,259 | 12 |
    | SQL Server 2022 | 507 | 7,632 | 14 |

    The skips are the other engines' suites in each run plus the `GMF_PERF` performance tests, which ran separately and passed (12 / 12 per engine).
  - **New S7 tests:** `StreakReleaseIntegrationTestCase`, 6 per engine:
    - the end-to-end lifecycle;
    - LMS calendar days in a non-UTC timezone;
    - chained unlocks through reconciliation;
    - a failing learner retried and a crashed run resumed;
    - refused and forged settings requests;
    - a brand-new tenant starting current.
  - **Updated:** the S6 performance test (profiling + lock contention) and the concurrency worker (reconciliation time budget).
  - **Fixed during S7 verification:** the performance suite found that S6's fresh-mode read had stopped a brand-new tenant's settings from initialising its "current" marker. It failed safe ("Updating" until the first worker run) but regressed S5's guarantee; fixed and covered by a test and a mutant.
  - **Mutation tests** (run after the matrix, never concurrently): 25 behavioural security / correctness mutants across S1–S7. Every source was restored byte-for-byte (SHA-256 over the whole plugin).
    - **Strict accounting:**
      - a clean baseline run must pass first (364 unit + 126 MySQL integration tests);
      - a mutant counts as killed only if the run completed the same number of tests and a named test failed;
      - an invalid file (`php -l`), a crash or skipped tests never counts as killed.
    - **Result: 23 / 25 killed.** They cover:
      - actor attribution, Poll exclusion, the LMS calendar day, tenant-scoped day records, the grace day, expired as current;
      - the rebuild marked current despite failures, stale summaries trusted, a mode change not invalidating;
      - unscoped report and candidate queries, expired-not-0 in reports, the worker without tenant scope;
      - current-instead-of-longest, the cached summary trusted, rewards while disabled, mode ignored, future days, reconciliation from stale summaries;
      - no chaining, one failing learner aborting the batch, failed learners never retried, a brand-new tenant never current.
    - **2 equivalent mutants**, each guarding a property enforced by a second, independent layer:
      - "unlocked / revoked achievements re-evaluated": `AchievementService::unlock()` still refuses an already-unlocked row;
      - "per-run cache shared between learners": `startRun()` clears the cache on every one-learner run.
      Companion mutants removing **both** layers were each killed (2 / 2):
      - by the revocation tests (S6 and M7);
      - by the bounded reconciliation test.

*Operations guide (Streak Tracking)*
- **Install / upgrade:** use the Forma Plugin Manager (install or update), as for any release. The installer creates or upgrades every table in place, verifies the canonical schema, keeps existing data and never deletes history. After upgrading:
  - run the event worker once: it rebuilds each tenant's cached summaries (tenants from before S5 have no marker) and performs the one-time S6 achievement reconciliation;
  - check `tools/schema.php check`.
- **Worker scheduling:** `php plugins/Gamification/tools/process-events.php run` must run regularly, for example every minute via cron or the Forma scheduler task. It:
  - delivers queued events;
  - cleans old outbox rows;
  - advances summary rebuilds after a qualifying-mode change;
  - reconciles streak achievements.
  It is bounded and safe to run concurrently. Without it, events stay queued, reports keep showing "Updating" after a mode change, and reconciliations wait. A large catch-up can use `--streak-learners` / `--streak-seconds`.
- **CLI:**
  - **Rebuild a tenant or a learner:** `php plugins/Gamification/tools/streaks.php rebuild --tenant=<id>|enterprise [--user=<id>] [--batch=200] [--max-runtime=0]`.
    - It recomputes cached summaries from the day records under the current mode.
    - It never grants anything. A full, failure-free run marks the summaries current and owes a reconciliation that the worker performs through the achievement engine.
    - Use it after direct database edits to day records.
  - **Backfill:** `streaks.php backfill` is a no-op by design. There is no reliable actor evidence for historical activity.
- **Tenant-specific settings:** each tenant (Cloud tenant id, Enterprise NULL) has its own qualifying mode, `module_streaks` and freshness marker.
  - **Changing the mode:** learner screens and the admin directory / profile update at once. Reports show "Updating" until the worker's rebuild completes, then the worker reconciles achievements.
  - **Switching the module off:** hides streak UI and stops new streak unlocks. Recording continues and history is kept.
  - **Switching it on:** requests a reconciliation.
- **Achievement and revocation policy:**
  - "Learning streak" achievements use the **longest** run of consecutive qualifying days under the current mode, with the threshold as the target (1–1,000,000).
  - Unlocks are permanent. Expiry, mode changes and module off never revoke.
  - Only an administrator's audited manual revoke does; it keeps paid rewards and is never re-earned automatically.
- **Monitoring and troubleshooting:**
  - **Health:** `process-events.php status` gives queue health. The worker's `streak_summaries` output reports `tenants`, `learners`, `updated`, `failed`, `pending`, `reconciled`, `unlocked` and `reconcile_failed`.
  - **Settings indicators:** "updating" (with done / total) and "being checked".
  - **Reports stuck on "Updating":** check the worker runs. Persistent `failed` or `reconcile_failed` means a learner keeps failing; see the PHP error log line "[Gamification] Streak achievement reconciliation: learner N failed (Class)", then fix the cause. The next run retries automatically.
  - **A learner believed to qualify but not unlocked:**
    - check the module is on and the mode is right;
    - check the learner's day records;
    - check the unlock was not revoked;
    - the learner's next event re-evaluates them, as does a reconciliation (re-save the achievement or re-enable the module).
- **Rollback:**
  - **Recommended:** take a database backup before upgrading production. To roll back, restore that backup **together with** the previous plugin code.
  - **Why:** the schema changes are additive (new columns such as the outbox actor columns and `streak_log` categories, tenant-aware keys, an internal settings row). The plugin keeps no down-migration, by design (S1 / TU).
  - **Code-only rollback is untested:** leaving the upgraded database in place keeps earned achievements, XP and day history. The previous runtime does not use the new columns. However, the previous version's installer verification may report the newer schema as unexpected, so do not run the previous version's Plugin Manager update against an upgraded database without testing it first.
  - **Never** drop tables to roll back: that deletes learner history.
- **Capacity guidance** (from the benchmarks above): a single worker handles, per run, ~5,000 learners of summary rebuild in seconds on every engine. A reconciliation that unlocks with XP at about 35–49 learners per second on MySQL / MariaDB and about 10–11 per second on SQL Server (the established unlock path). Plan a one-off large catch-up on SQL Server (for example a new low-threshold achievement in a tenant of tens of thousands of learners) as several worker runs, or one run with a larger `--streak-seconds`. Learner reads and report pages stay constant-cost per page; exports stream.


### Whole-Plugin Completion (2026-10-19): ACCEPTED FOR RELEASE PREPARATION; NOT COMMITTED

Started after the S7 approval, with the instruction to complete the plugin within the accelerated sprint. The audit of this document against the code and tests is in §0; it found three release-relevant gaps, all inside the plugin, and fixed them. No migration, no core or Tiga file, no change to XP ledger semantics or to badge / achievement revocation.

#### 1. Course-Achievement Tenancy (was DEFERRED)

- **Gap:** `AchievementSourceRepository` counted a learner's Forma course completions, LO completions, course tests and certificates by learner id only. Where Forma multitenancy has added `tenant_id` to `learning_course` / `learning_test` / `learning_certificate`, another tenant's (or the main instance's) course could unlock a tenant's achievement. The Engagement report and the course pickers already applied the tenant.
- **Decision (inferred, reversible):** the plugin follows Forma's own rule, core `getTenantQuery()`: `= tenant` on a Cloud tenant, `IS NULL` on the main instance, and no filter where the column does not exist (an install without multitenancy behaves exactly as before). This matches the Engagement report, so a report's "courses completed" and the achievement count agree.
- **Change:** `lmsTenant()` / `hasTenantColumn()` (column read once per repository instance):
  - course completions: `lms_course` is scoped;
  - LO completions: the LO's course is scoped;
  - course tests: `lms_test.tenant_id` is scoped;
  - course certificates: the certificate's course is scoped;
  - aggregated certificates: `lms_certificate.tenant_id` is scoped (`lms_certificate` added to the read-only LMS allow-list).
- **Existing unlocks:** stay unlocked, because unlocks are permanent. No data is rewritten.
- **Tests:** `CourseAchievementTenancyIntegrationTestCase` (2 tests, three engines):
  - A, B and main-instance rows for every source;
  - an unlock that needed foreign courses no longer happens;
  - the existing `AchievementRuntimeIntegrationTestCase` proves the no-column case is unchanged.

#### 2. Notifications delivery (was NOT STARTED)

- **Gap:** rewards queued `learning_gamification_notifications` rows (M4 / M5), but nothing ever delivered them. The toast UI was used only by the Settings preview.
- **Change:**
  - `NotificationService::deliver()` plus `NotificationRepository::pending()`, `claim()` and `expire()`.
  - POST endpoint `lms/gamification/notifications`, guarded by `RequestGuard::learnerWrite()` (sign-in, CSRF, POST). It returns only the signed-in learner's rows in their tenant.
  - Each row is claimed by a conditional `UPDATE … WHERE shown_at IS NULL` before it is returned, so it is delivered at most once, also across tabs. A claim that fails on a lock conflict leaves the row for the next poll.
  - Rows that must not be displayed are claimed with `dismissed_at` set: their kind is switched off, Achievements is off, or the celebration level is "none".
  - Nothing is claimed while the Notifications module or Gamification is off.
  - Rows older than 48 hours expire unseen, so a long backlog never floods a learner (the real clone held 4,123 such rows).
  - At most 8 toasts per call.
  - Toast text comes from the stored payload and the tenant's terminology. It is escaped by the renderer, and icons are validated as Lucide names.
  - `gamification-learner.js` polls on page load, every 30 s while the page is visible, on refocus, and after a vote or quiz submission.
  - Rows are never deleted: the learner Activity feed reads `level_up` rows.
- **Limit:** toasts appear on the Gamification learner pages only. Elsewhere in the LMS they need a core page hook (§0.6).
- **Tests:** `NotificationIntegrationTestCase` (6 tests, three engines):
  - delivery once to the own learner;
  - A / B / Enterprise isolation;
  - every setting;
  - backlog expiry and batch bound;
  - a deterministic double-claim race;
  - 4 concurrent requests (each row delivered exactly once).

#### 3. Admin Leaderboards export (was a demo toast)

- **Change:** the CSV / Excel / PDF menu still showed "Demo only — no file was generated". It now downloads the Leaderboard report (M9B1) for the standings shown: the default period and the search. It uses the existing server-side export, so the file's content is unchanged.

#### Verification

- **Matrix:**
  - Completion tree (before the final hardening): MySQL 1,427 tests / 18,590 assertions; MariaDB 514 / 9,310; SQL Server 514 / 7,684. Exit 0.
  - **Final tree:** MySQL 1,429 tests / 18,595 assertions / 537 skipped; MariaDB 515 / 9,315 / 12; SQL Server 515 / 7,689 / 14. Exit 0. The skips are the GMF_PERF benchmarks and the other driver's classes.
- **Performance:** `GMF_PERF=1` MySQL, 12 / 12.
- **Mutants:** 21, all restored by SHA-256:
  - 19 killed, 2 equivalent (#9 and #10, below);
  - Course-Achievement Tenancy: 7 of 7 killed;
  - Notifications: 12 of 15 killed on the first run, plus 2 of 2 on the rerun.

  Details:
  - #8 (claim not conditional) **survived** the first run: on MySQL a same-second double update changes no row, so the parallel test could not tell the difference. The deterministic double-claim test was added; the rerun **killed** it, along with a companion (claim not limited to the learner).
  - #9 (pending rows of all learners) is **equivalent**: the claim re-checks the learner.
  - #10 (pending rows of all tenants) is **equivalent**: `Db::update` always applies the tenant scope.
- **Real Forma:** an isolated `forma_rc` clone of `forma_real`.
  - The plugin update succeeded, with no schema change.
  - An admin awarded +120 XP. On the next Hub visit the learner saw "+10 XP", "Level Up! … Level 2 — Explorer" and "+120 XP" exactly once. The 24 older backlog rows expired unseen, and navigating to another page showed nothing.
  - The endpoint: a valid POST returns JSON; a GET returns 405; a forged CSRF POST is refused by Forma core, which ends the session.
  - With XP toasts switched off, two new XP rows were claimed as not displayed.
  - A 390 px toast fits with no page overflow.
  - The Leaderboards export downloaded real CSV and PDF files. The streak column showed "Updating" until one worker run made the summaries current, which is S5 behaviour.
  - All 14 admin and 8 learner pages returned 200, with no browser errors.
  - The clone and its config were removed; `forma_real` is checksum-identical to its baseline.

#### GO / NO-GO (whole plugin)

**GO for release readiness** of the Gamification plugin on this source tree, subject to:
1. review and approval of the uncommitted changes (S5–S7 and this completion);
2. an explicit commit and deployment decision.

This is **not** authorization to deploy to production.

Evidence:
- every §0.4 area is COMPLETE or COMPLETE (LIMIT);
- three-engine matrix green on the final tree;
- mutants killed or proven equivalent;
- real-Forma acceptance of the new behaviour on an isolated clone;
- no destructive migration;
- tenant isolation, authorization, CSRF and reward idempotency unchanged or strengthened.

Not blocking, carried as known limits (§0.6):
- toasts and the homepage widget outside the Gamification area need an approved core hook;
- "Active learners" and `learning_hours` need product definitions;
- forum rewards are out of scope.

**Before production:**
- a staging run of `tools/process-events.php` from cron, as in the S7 operations guide;
- the plugin update in a maintenance window, as in Tenant-Aware Grant Uniqueness;
- a backup.

### Final Release Preparation (2026-10-19): RELEASE-READY — AWAITING COMMIT / DEPLOYMENT APPROVAL; NOT COMMITTED

The Whole-Plugin Completion report was accepted for release preparation, subject to the adjustments below. Course-Achievement Tenancy is kept exactly as implemented, following Forma's own tenant ownership (core `getTenantQuery()`).

#### 1. Configurable notification expiry

- **New setting:** `notification_expiry_hours` (integer, default **48**, valid 1–720), per tenant.
  - On the Settings page under Notifications, as "Show rewards earned in the last (hours)".
  - Audited and validated like every other setting.
  - "Reset to defaults" returns it to 48.
- **No migration:** the row is added on first use like every other setting.
- `NotificationService` expires a learner's undelivered rows older than the tenant's own value; another tenant's setting never applies. Tenant isolation and once-only delivery are unchanged.
- **Defect fixed:** the existing "Show achievement popups" switch (`show_popups`, "Show celebration toasts when learners earn rewards") was ignored by delivery. Delivery now runs only while Gamification, the Notifications module and that switch are all on. While any is off, nothing is claimed and rows wait; on re-enable only rows inside the expiry window are shown.

#### 2. Notifications on the whole LMS learner experience: no core change needed

- **Investigation:**
  - The only per-page hooks in `appLms/index.php` named for features are other plugins' events (`core.tiga.*`, `core.ai.widget`, `knowledge.repository.widget`), which were ruled out earlier (§13) to avoid coupling.
  - Forma core also fires a generic event, **`lms.layout.selecting`**, from `LMSTemplateModel::selectLayout()`. It runs in `LMSTemplateController`'s constructor, i.e. at `LMSTemplateController::getInstance()->show()` (`appLms/index.php`, the only caller), **once per full learner page**:
    - after the plugins' `Event.php` listeners are registered and the request's controller has run;
    - before `Layout::render()` writes the page head;
    - AJAX / JSON actions exit earlier and never reach it.

  Core already listens to it (`ProfileLmsController`). Both LMS layouts (`lms_user`, `lms`) render the `page_head` and `scripts` zones and load Lucide.
- **Implementation** (plugin only): `Event.php` registers one listener that calls `Integration\NotificationFeed::inject()`. It never changes the layout. On a learner page it adds:
  - the toast stylesheet (`gamification-toast.css`, 6 KB, split out of `gamification.css`, every selector `gmf-` prefixed);
  - `gamification-core.js` and `gamification-notify.js` (the poller, split out of `gamification-learner.js`);
  - the toast container, through Forma's own `Util::get_css` / `get_js` / `cout()`.

  The reward and notification logic stays in the plugin. The container points at `lms/gamification/notifications` (own learner, own tenant, CSRF, once-only).
- **No feed when:**
  - the user is a guest or lacks the Gamification `view` role;
  - the schema is not ready or the tenant context does not match;
  - celebrations are off;
  - the page is a Gamification page (which renders its own container).
- **Never breaks a page:** any failure is logged and the page renders as if the plugin were absent.
- **Permission fix found by the real-Forma check:** inside a course, Forma's LMS `checkPerm()` asks for the course-private role (`/lms/course/private/<id>/gamification/view`), which learners do not hold. So the feed, and the Gamification learner controller with its notifications endpoint, refused inside courses. Both now check the public role (`checkPerm(..., 'gamification', true)`, `/lms/course/public/gamification/view`), the same role the learner already holds outside a course.
- **Core change considered and not needed:** a dedicated `Events::trigger('lms.page.widgets')` in `appLms/index.php` would be the cleaner long-term hook. If Forma ever stops firing `lms.layout.selecting` per page, the feed silently disappears (delivery on Gamification pages is unaffected); that one-line core event would then be the fallback. **No core Forma file was modified.**

#### 3. Delivery safety

| Case | How it is safe | Evidence |
|---|---|---|
| Multiple tabs | Each row is claimed by `UPDATE … WHERE id AND user AND shown_at IS NULL` before it is returned | Deterministic double-claim test; 4 concurrent requests deliver each row exactly once; real Forma: two tabs of one session loading after an award showed the toast in exactly one |
| Expired messages | Rows older than the tenant's expiry are claimed with `dismissed_at` before any delivery; a failed expiry delivers nothing in that call | Default 48 h and per-tenant setting tests (A uses 2 h, B keeps 48 h); real Forma: with 1 h, a 2-hour-old row was dropped and newer rows shown |
| Disabled types | Per-kind switches, Achievements off, celebration level "none": claimed as not displayed | Settings test for every switch; real Forma: XP toasts off |
| Module / popups / Gamification off | Nothing claimed, no feed on the page; rows wait inside the expiry window | Tests and real Forma (no assets, no container, row pending; delivered later once re-enabled) |
| Concurrent requests | Conditional claim; `Db::update` always tenant-scoped | Concurrency test (4 processes), three engines |
| Database deadlocks / lock timeouts | A failed expiry returns no toasts; a failed claim leaves the row for the next poll; the endpoint never errors | MySQL / MariaDB: another session holds the learner's rows, 1 s lock wait timeout. The call returns nothing without error, nothing is claimed or lost, and the row is delivered once after release. SQL Server (lock waits are unbounded by default): another process holds the rows for 2 s while a delivery runs. The delivery waits, then delivers once, and the expired row is dropped unseen. |
| Forged requests | POST + Forma CSRF signature + sign-in; GET is 405 | Real Forma: valid POST JSON, GET 405, forged POST ends the session (Forma core) |

Delivery is at most once: a toast claimed by a page that is closed within a second may not be seen. This is the trade-off for never showing one twice.

#### 4. Verification

- **Matrix finding (test harness, not product code):** the first SQL Server run showed the lock-conflict test had not held a lock: SQL Server refuses a bare `BEGIN TRANSACTION` in a prepared statement, and the test's raw helper reports errors as a return value, which was ignored. The test now asserts every setup statement and uses the driver's own transaction API. SQL Server also does not keep a `SET LOCK_TIMEOUT` sent this way, so there it uses a holding process instead.
- **Focused tests:** unit 368 (incl. `NotificationFeedTest` and the updated `Event.php` architecture test); `NotificationIntegrationTestCase` 8 on three engines; settings and streak-release fixtures updated for the new field.
- **Final three-engine matrix** (final source tree): MySQL 1,437 tests / 18,652 assertions / 539 skipped; MariaDB 517 / 9,330 / 12; SQL Server 517 / 7,701 / 14. Exit 0. The skips are the GMF_PERF benchmarks and the other driver's classes.
- **Mutants for the new code:** 7 / 7 killed, all restored by SHA-256:
  - popups switch ignored;
  - expiry setting ignored;
  - expiry range not validated;
  - a second container on Gamification pages;
  - feed without the view permission;
  - feed for guests;
  - feed while celebrations are off.

  The controller and feed permission check (`checkPerm`'s public flag) has no PHPUnit seam; it was verified on real Forma inside a course.
- **Real Forma** (isolated `forma_rel` clone of `forma_real`):
  - **Feed placement:** the plugin update succeeded. The feed appeared once on My Courses (the landing page), Catalogue, Certificates, a course page as the admin and as a learner, and the Gamification Hub (its own container, no duplicate). It loads only the 6 KB toast stylesheet, not `gamification.css`.
  - **Pages without the feed:** admin pages, and every learner page while popups are off.
  - **Delivery:** rewards were shown on non-Gamification pages; the two-tab, expiry-setting and popups checks are in the table above.
  - **Settings page:** shows the expiry field (48, 1–720); the toast preview renders with the split stylesheet.
  - **Screens:** all 14 admin and 8 learner screens return 200, with no browser errors and no mobile overflow.
  - **Clean-up:** the clone was removed; `forma_real` is unchanged and the 11 local-only files are intact.

#### Release status

**RELEASE-READY.** Every §0.4 area is COMPLETE, and the remaining items are product decisions or optional (below). This is not authorization to commit, merge or deploy; each needs your explicit approval.

#### Remaining limitations

| Item | Kind | Notes |
|---|---|---|
| LMS homepage summary widget | Optional / core hook | The dashboard content has no plugin placement point. The `lms.layout.selecting` feed could add it by script, but positioning it inside core dashboard markup is fragile. A small core event in the dashboard template is the clean route. |
| Feed depends on `lms.layout.selecting` | Dependency | A Forma upgrade that stops firing it per page would remove toasts outside the Gamification area only. Fallback: an approved one-line core event. |
| At-most-once toasts | Design | See §3 above. |
| "Active learners" KPI, `learning_hours` type | Product decisions | Need definitions. |
| Forum-activity rewards | Out of scope | Needs a core event. |

#### Deployment checklist

1. **Approve and commit** the uncommitted work (S5–S7, Whole-Plugin Completion, Final Release Preparation) on `feat/gamification-rebuild`, then review / merge per the team's process. The 11 local-only files are not part of it.
2. **Back up** the production database (all `learning_gamification_*` tables at least) and the plugin folder.
3. **Maintenance window:** run the plugin update (Plugin Manager or `files/tmp/gmf-plugin.php update` equivalent).
   - It is additive and idempotent, with no destructive step; the manifest is unchanged at `0.7.0`.
   - On SQL Server Standard / Express the Tenant-Aware Grant Uniqueness index build pauses grant writes for its duration (see that section).
   - Confirm the installer's schema verification passes.
4. **Event worker:** schedule `php plugins/Gamification/tools/process-events.php run` every minute from cron (S7 operations guide). Run it once by hand and check `status`.
5. **Settings per tenant:** review Notifications (expiry hours, per-kind switches, celebration level, position) and "Show achievement popups". Also review streak mode, leaderboard defaults and modules.
6. **Smoke test as a learner:** earn a reward (or award XP as an admin) and see the toast once on My Courses and inside a course. Then open each Gamification learner page.
7. **Smoke test as an admin:** open all 14 admin pages, a report export (CSV / Excel / PDF), and the Leaderboards export.
8. **Monitor:**
   - the PHP error log for `[Gamification]` lines (feed, delivery, worker);
   - `process-events.php status` for failed events;
   - the Settings page streak status.
9. **Rollback:**
   - Turning off "Show achievement popups" or the Notifications module stops all toasts at once, with no data change.
   - Deactivating the plugin keeps all data (§46 M0).
   - Schema rollback is forward-fix only (Tenant-Aware Grant Uniqueness).

### Default Configuration Seeder (2026-10-19): IMPLEMENTED — AWAITING REVIEW; NOT COMMITTED

Approved design: `Docs/gamification-default-seeder-proposal.md` (Revision 2). §19 there is the as-built reference: catalogue, marker states, CLI and verification.

#### Architecture

- **What.** A fresh installation, and every Cloud tenant created afterwards, gets a ready-to-use configuration:
  - 7 XP rules (6 active), 8 levels, 13 badges, 11 achievements and 4 **disabled** challenge templates (`DefaultCatalogue`, version 1);
  - each record validated by its catalog service, inserted through its repository with a system actor, and audited ("Default configuration");
  - no learner data of any kind.
- **When — only these three triggers write a `pending` marker** (`_defaults_seed`, one settings row per scope):
  1. `Plugin::install()` when `SchemaInstaller::isFirstInstallation()`, evaluated **before** the schema runs, is true. Enterprise scope, `tenant_id NULL`.
  2. `core.tenant.created`, through `TenantDefaultsListener`, inside core's tenant transaction. The new tenant's scope; marker only.
  3. `tools/defaults.php seed --confirm`, explicitly, for a scope with no Gamification data.
- **Never.**
  - `Plugin::update()`, schema checks, reinstalling over preserved data, an empty catalogue, a missing marker, an existing tenant, or a page request.
- **Who completes it.** `DefaultDataSeeder::run()`, one transaction per scope, from:
  - `install()` (first installation);
  - `activate()` (Enterprise, pending only);
  - the event worker (`process-events.php run` → `DefaultsBootstrap::processPending()`, up to 50 scopes per run, each in its own tenant scope).

#### Tenant behaviour

- Enterprise rows always carry `tenant_id NULL`, never 0. Each Cloud tenant's rows carry its own id, and achievements link only that tenant's badges and levels.
- The worker's discovery of pending scopes is the only cross-tenant read (`DefaultsMarkerRepository::pendingScopes()`, exempted and pinned in `TenantJoinArchitectureTest`).
- The listener refuses a tenant that already has any Gamification row, and never throws into tenant creation. A rolled-back tenant takes its marker with it.

#### Worker requirement

New Cloud tenants receive their defaults on the event worker's next pass. **The cron entry for `process-events.php run` (S7 operations guide) is therefore required on Cloud.** Until it runs, the admin Overview and Settings pages say the configuration is being prepared.

#### Recovery

- **Rollback.** Any failure rolls the whole scope back; the marker records `pending:<n>` and the worker retries.
- **Failure stop.** After 5 failures the marker becomes `failed:5:<utc>`, the admin pages show a warning with the retry command, and nothing retries automatically. To retry:
  ```
  php plugins/Gamification/tools/defaults.php retry --tenant=<id>|enterprise --confirm
  ```
- **Interrupted process.** A killed process leaves no partial rows: the transaction is rolled back, the marker stays pending, and the next pass completes it.
- **Data found at seed time.** A pending scope that holds data by the time it is seeded is marked `skipped:populated`, and nothing is merged.
- **Manual seeding.** `status` / `preview` (`--dry-run`) / `seed` / `retry`, with strict emptiness, explicit scope and confirmation. The tool never deletes, truncates, overwrites or resets data.

#### Existing installations (explicit initialisation, `--allow-activity`)

An installation that predates the seeder, or was updated or reinstalled over preserved tables, is **never** seeded automatically. If its catalogue was never configured and it holds only reward-free activity (e.g. an administrator's sign-in), an administrator initialises it explicitly:
```
php plugins/Gamification/tools/defaults.php preview --tenant=enterprise --allow-activity
php plugins/Gamification/tools/defaults.php seed    --tenant=enterprise --allow-activity --confirm
```
- **Eligibility.** `DefaultDataSeeder::activityBlockers()` classifies every table.
  - Refused: any catalogue, ledger, grant, unlock, challenge, quiz, poll, participation or notification row; any learner with XP; any rewarded event; a customised or edited level ladder; any event still to be processed or retried.
  - Kept: zero-XP learner state, streak days, processed-event records and event-log entries.
- **Running it.** The command checks eligibility, and the seeding transaction checks it again. The history is never changed and no reward is granted.
- **Failures.** A failure records `failed:<n>` (never `pending`), so the worker never resumes it.
- **Scope.** The installer, the tenant listener and the worker never use this path.
- **After initialisation.** Rules apply to new events only. Achievements count trusted history (M7), so a learner's next event can unlock achievements their past accomplishments already meet.

Full rules: proposal §19.9.

#### Historical completion protection (approved 2026-10-19; implemented, not committed)

- **Rule.** Rules and achievements reward and count only activity whose **original** completion time (`event_outbox.completed_at`, from the persisted Forma record) is on or after their own activation (`rules.active_since`, `achievements.active_since`). An unknown original time fails closed. Challenges require the original time inside their window.
- **Activation:**
  - set on creation when enabled;
  - set (reset) on enabling;
  - unchanged by edits and by disabling;
  - set at seeding time for the defaults: fresh install, new Cloud tenant, and `--allow-activity`.
- **Upgrades.** Every existing rule and achievement stays NULL (legacy, unchanged behaviour) until opted in, through the audited Settings action or `tools/historical-protection.php apply --confirm`.
- **Sources:** learning objects `first_complete` (never `last_complete`), courses `date_complete`, tests `date_end_attempt`, certificates `on_date`, competencies `last_assign_date`, enrolments `date_inscr`, sign-ins `lastenter`.
- **Learning objects.** The first completion is emitted from Forma's status event: a track with neither completion date is being completed now. Forma's status-less first-completion record is not used, because Forma's `_setCourseCompleted` mixes up tracks of different types that share an idTrack (a Forma core defect found on a real clone; not patched). Remaining effects are listed in the proposal §20.7.
- **Migration.** Three nullable columns, added by the existing guarded installer on MySQL, MariaDB and SQL Server. Rollback-safe.
- Full design, limitations and administrator guidance: `Docs/gamification-default-seeder-proposal.md` §20.

#### Local acceptance procedure

Use an isolated copy of the database only; see proposal §18. In outline:
1. Back up the database and restore it as `<db>_seedtest`.
2. Point a test instance at the copy.
3. Rename that copy's `learning_gamification_*` tables aside.
4. Uninstall, then install, through the Plugin Manager.
5. Verify the counts in §19.6 and that every learner table is empty.
6. Run the worker and `defaults.php status --tenant=enterprise`.
7. Optionally reinstall and confirm nothing is seeded again.

Never run it against the working database.

#### Verification (this round)

- `DefaultSeederIntegrationTestCase`: 17 tests on each of MySQL 8.0, MariaDB 10.11 and SQL Server 2022, including the settings verification (26 lazy defaults; not seeded).
- Final full matrix: MySQL 1,475, MariaDB 534, SQL Server 534 tests; 0 failures, 0 errors; exit 0.
- 17 mutants: 15 killed, 2 equivalent (proposal §19.8).
- `DefaultsLifecycleArchitectureTest`: install order, `update()` free of defaults, entry points, listener behaviour, and the core admin and API tenant paths.
- Full three-engine matrix.
- Real-Forma clones: upgrade, reinstall and fresh install, the CLI, and the admin status UI.
- `forma_real` is unchanged and the 11 local-only files are intact.

### Milestones (in order; each ends in a reviewable, tested state)

| # | Milestone | Deliverable | Exit check |
|---|---|---|---|
| M0 | Decisions — **COMPLETE** | Tenant ownership, settings storage, negative-balance policy, uninstall data policy, badge artwork in Phase 3, event vocabulary (below) | Answers recorded below |
| M1 | Schema — **COMPLETE** (`ce840eea6`) | Full schema for both drivers, seeds, uninstall/update scripts, manifest 0.2.0 | Install/uninstall/reinstall on MySQL and MSSQL. Passed (below). |
| M2 | Infrastructure + test harness — **COMPLETE** (`19cd43a92`) | Autoloader, `Db` + `SqlValue` (typed placeholders, transactions), `TenantScope`, `RequestGuard` + `GuardedInput`, plugin-local PHPUnit, matrix runner | All suites pass on MySQL 8.0, MariaDB 10.11 and SQL Server 2022 (below) |
| M3 | Settings & terminology — **COMPLETE** (`fcf5af426`) | `SettingsSchema`, `SettingsRepository`, `SettingsService` (+ legacy migration), `TerminologyService`, Settings page persisted, mock settings removed | Terminology change visible everywhere; tenant-scoped; all suites pass on three engines (below) |
| M4 | Reward Engine — **COMPLETE** (`ec19aa114`) | Ledger, `user_state`, `processed_events`, `RewardEngine` (award / deduct / reverse), `LevelService`, audit, notification outbox. Badge and achievement grants move to M5 (with their catalogs). | Award, deduct, reverse, duplicate, concurrency and level tests on three engines (below) |
| M5 | Catalog persistence — **COMPLETE** (`123d5110e`) | Levels (threshold order, recalculation), Badges (+ artwork), Achievements, badge grants and achievement unlocks (XP via RewardEngine), learner Hub/Badges/Achievements and Overview badge/achievement widgets on real data | CRUD, grants, security, concurrency and artwork tests on three engines; browser verification (below) |
| M6 | Rule Engine core — **COMPLETE** (`b38ebfba5`) | Event registry + `NormalizedEvent`, Rules CRUD persisted, `ConditionEvaluator`, `RuleEngine` (via RewardEngine), frequency/cooldown/max under a rule lock, event-log writes, Rules admin on real data | Rule tests with synthetic events on three engines; concurrency, mutations, browser verification (above) |
| M7 | Learner administration | Tenant-scoped, paged Learners directory from core users; profile endpoint; manual adjustments and reversal via the engine | Adjustment visible in ledger, audit, learner Activity |
| M8 | Read paths → real data | Learner Hub (rank, streak, activity, mini leaderboard), Activity, Leaderboard (basic); admin Transactions (server CSV), the remaining Overview KPIs; "Preview data" markers. (Levels, badges and achievements on the Hub, learner Badges / Achievements and the Overview badge / achievement widgets are real since M5.) | No mock calls on those paths; empty-database check |
| M9 | Reports on real data — **COMPLETE** (M9B1 + M9B2) | M9B1: Learner Summary, XP / Transactions, Badges & Achievements, Leaderboard via providers with SQL-level filter, sort and page. M9B2: Challenge, Quiz, Poll (privacy threshold), Engagement | Report totals match the ledger; exports match the page (met, see M9B1 and M9B2) |
| — | Cross-Tenant Join Hardening Audit — **COMPLETE** | Every tenant-owned referenced object in all read-model joins and cross-definition aggregates scoped by its own predicate; the five deferred M9B2 findings, 4 companions and a 14-query aggregate class fixed | Met: leaks reproduced then fixed; Cloud A/B and Enterprise tests; 51 / 51 behavioural security mutants killed; plugin-wide scan |
| — | Tenant-Aware Grant Uniqueness — **COMPLETE — APPROVED** | Tenant-aware unique keys on `user_badges` / `user_achievements` (design and implementation above) | Met: collision fixed on three engines (behavioral, four directions); Enterprise uniqueness kept; new key verified before the old one is dropped; interrupted / rerun upgrades tested; 12 / 12 mutants killed |
| — | Streak Tracking — **S1–S7 APPROVED** | Authoritative day records + cached summary (design above), actor attribution, rebuild, learner / admin UI, reports, streak achievements | S1: tenant-aware day key, calculator, repository, 16 / 16 mutants. S2: actor attribution, StreakTracker, three-engine tests, 14 / 14 mutants. S3: rebuild CLI, backfill no-op, benchmarks, three-engine tests, 25 / 25 mutants. S4: learner Hub, Seven-Day card and leaderboard from the day records, 20 / 20 mutants. S5: admin directory / profile / leaderboard, three reports with database-side effective-streak sorting, summary freshness marker and background rebuild after a mode change, 23 / 23 mutants. S6: learning-streak achievements through the established engine (longest run from the day records), live and reconciled after rebuilds / re-enabling / catalog changes, 21 / 21 mutants. S7: final verification, chained unlocks, failure isolation, SQL Server profiling, operations guide; 23 / 25 mutants + 2 equivalent (companions 2 / 2) (above) |
| — | Whole-Plugin Completion — **IMPLEMENTED — AWAITING APPROVAL** | Course-Achievement Tenancy, Notifications delivery, admin Leaderboards export, §0 re-audit | Met: three-engine matrix on the final tree; 19 / 21 mutants killed + 2 equivalent; real Forma clone acceptance; GO for release readiness (above) |
| — | Final Release Preparation — **RELEASE-READY — AWAITING COMMIT / DEPLOYMENT APPROVAL** | Configurable notification expiry, "Show achievement popups" honoured, LMS-wide toasts through Forma's existing `lms.layout.selecting` event (no core change), delivery-safety tests, deployment checklist | Met: final three-engine matrix green; 7 / 7 mutants; real Forma clone acceptance (above) |
| M10 | Verification | Tenant isolation pass, both-driver regression, responsive UI regression, §0 updated | All acceptance criteria met |

---

**STATUS (2026-10-19): ALL PHASES M0–M9, 4A–4C, 5A–5C, XT, TU AND STREAK TRACKING S1–S7 COMPLETE AND APPROVED; WHOLE-PLUGIN COMPLETION ACCEPTED; FINAL RELEASE PREPARATION DONE — RELEASE-READY. S5–S7, COMPLETION AND RELEASE PREPARATION NOT COMMITTED; NOT DEPLOYED. Commit, merge and deployment each await explicit approval (see Final Release Preparation: deployment checklist).**
