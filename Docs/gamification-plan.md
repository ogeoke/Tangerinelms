# LMS Gamification — New Gamification Plugin for Forma LMS (Tangerine365)

Planning document. Branch: `feat/gamification-rebuild`. No production code, migrations, or database tables are created by this document — it is a functional/technical plan awaiting approval before any implementation begins.

> **Revision note**: this document originally proposed the plugin name "Elevate". Per explicit direction, the plugin identity has been changed throughout to **display name "LMS Gamification"**, **technical name "Gamification"**. Every identifier below (namespace, class prefix, table prefix, routes, menu key, settings key, CSS/JS prefixes, event names, file storage) has been updated accordingly, and the menu key has been changed from the collision-prone `_GAMIFICATION` to `_LMS_GAMIFICATION` since Tiga already owns `_GAMIFICATION` (§6). No other findings or recommendations changed.

Repositories inspected:
- LMS: `Zercom-Tech-Team/tangerine-mssql` (this repo), on `feat/gamification-rebuild` (tracks `origin/feat/gamification-rebuild`).
- UI prototype (design reference only, not production code, name unrelated to the plugin's own identity and **not to be renamed**): `dsoft02/elevate-gamify-flow`.

---

## 1. Executive Summary

The LMS ("Tangerine365", a fork of Forma LMS/Docebo CE) already ships a gamification plugin, **Tiga**, built on a legacy pattern (procedural table names `learning_tiga_*`, namespace `Plugin\Tiga`, `g-` prefixed CSS). This plan defines a **brand-new plugin — display name "LMS Gamification", technical name "Gamification"** — that:

- Follows the LMS's *modern* plugin conventions (as demonstrated by `KnowledgeAssistant`, `SupportDesk`, `KnowledgeRepository`), not Tiga's.
- Listens to the LMS's real, already-firing events (`Events::trigger`/`Events::listen` in `lib/lib.events.php`) rather than depending on Tiga's `core.tiga.*` events, so it works whether or not Tiga stays installed.
- Uses the LMS's existing multitenancy convention (`multitenancy/TenantContext.php`, `getTenantQuery()`) — nullable `tenant_id`, `NULL` = Enterprise sentinel — rather than inventing a new one.
- Ships plugin-local, per-driver (MySQL/MSSQL) SQL install scripts, the established convention for plugin schema in this codebase (not Doctrine `Migrations/`, which is reserved for core schema).
- Recreates the **visual design and UX** already worked out in the `elevate-gamify-flow` prototype — which is unusually complete (13 admin screens, 8 learner screens, a working rule builder and a 7-step challenge-builder wizard, a full data model) — using the LMS's own server-rendered PHP + progressive-JS frontend, not React.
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
- Migrations, tables, controllers, or models in this phase — planning only.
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
├─ Audit
│  ├─ Activity / Transactions       — XP ledger + badge/achievement grants + reversals (incl. the history of manual adjustments)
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

Matches the prototype's 8-tab nav directly — it's a clean, well-tested IA. (Polls and Quizzes could be merged into one "Polls & Quizzes" tab per the original brief's suggestion; recommend keeping them separate, as the prototype does, since both have enough content to warrant their own screen — flagged as an open question in §41.)

---

## 11. Admin Screen-by-Screen UI Plan

| Screen | Purpose | Key components | Primary actions | Filters | Modal/drawer | Empty state | Responsive |
|---|---|---|---|---|---|---|---|
| Overview | At-a-glance health of the gamification program | 8 MetricCards, XP-over-time chart, "most triggered rules" list, "most earned badges" chips, recent activity table | — (read-only) | Date range | — | "No activity yet" placeholder with setup checklist | Stat grid collapses to 2-col → 1-col |
| Rules | Manage reward rules | DataTable (name, trigger, status, times triggered), RuleBuilder | Create rule, edit, disable, delete | Search, status | RuleBuilder modal (WHEN/IF/THEN + live summary sentence, §35) | "No rules yet — create your first rule" + CTA | Table → stacked cards on mobile |
| Levels | Define level ladder | DataTable (number, name, min XP, icon, active), drag-reorder | Create/edit/reorder/deactivate level | — | Level form modal | "Define your first level" | Table stacks |
| Badges | Manage badge catalog | DataTable/grid (rarity chip, category, XP reward), BadgeCard preview | Create/edit/deactivate badge, upload image | Category, rarity, active | Badge form modal (criteria linked to a Rule) | "No badges yet" | Grid reflows |
| Achievements | Manage progress-based achievements | DataTable, AchievementCard w/ target | Create/edit/deactivate | Active/inactive | Achievement form modal | "No achievements yet" | Table stacks |
| Challenges | Manage individual challenges | DataTable (type, status, participants, winner), ChallengeCard | Create (7-step wizard), edit, end early, view participants | Status, type | ChallengeBuilder wizard modal (Details→Trigger→Conditions→Rewards→Eligibility→Schedule→Review, §36) | "No challenges yet — launch one" | Wizard becomes full-screen sheet on mobile |
| Leaderboards | Configure + preview standings | Config panel (toggles: enabled, show department, anonymize, default period/scope), LeaderboardTable preview | Save config | Period, scope | — | — | Config panel stacks above table |
| Polls | Manage polls | DataTable w/ live result bars | Create/edit/close poll | Status | Poll form modal (question + options + XP reward) | "No polls yet" | Table stacks |
| Quizzes | Manage gamification quizzes | DataTable | Create/edit/close quiz | Status | Quiz form modal (questions, pass score, attempts, XP + perfect bonus) | "No quizzes yet" | Table stacks |
| Learners *(new)* | Per-learner gamification profile — closes prototype gap | Learner search/list; detail view: XP total, level+progress, badges, achievements, challenge progress, current/longest streak, XP ledger, activity feed | Award XP, deduct XP, award/revoke badge, award/revoke achievement — all logged | Search by name/dept | Manual-adjustment modal (amount + reason, mandatory) | "Select a learner to view their profile" | Detail view becomes single-column stack |
| Activity / Transactions | Full auditable XP/reward ledger | DataTable (learner, reward, amount, source, rule, tenant, status, date), Inspect drawer | Filter, export, reverse a transaction (admin) | Search, status (Granted/Skipped/Reversed), reward type | Inspect modal (rule, triggering event, conditions evaluated) | "No transactions yet" | Table → cards |
| Event Log | Raw LMS event stream the plugin has observed (debug/traceability) | DataTable (event, learner, context, rules triggered, result) | — (read-only, dev-facing) | Search, event type | — | "No events observed yet" | Table stacks |
| Settings | Global/tenant configuration, incl. point terminology (singular/plural/symbol, presets, live `3,750 XP` preview) | Grouped form sections per §39 | Save (one page-level save, no separate terminology save) | — | — | — | Sections stack |

## 12. Learner Screen-by-Screen UI Plan

| Screen | Purpose | Key components | Actions | Filters | Empty state | Responsive |
|---|---|---|---|---|---|---|
| Hub | Dashboard/entry point | Hero card (level, XP total, progress bar), 4 stat tiles (rank/streak/badges/challenges), featured-challenge card, 7-day streak tracker, mini leaderboard (top 3 + "you"), recent activity list, badge preview strip | "Continue challenge", "Log today's learning" | — | N/A (always has at least zero-state tiles) | Hero + tiles stack to single column |
| Achievements | Track progress toward achievements | In-progress cards (progress bar, e.g. `7/10`), unlocked history cards | — | — | "No achievements unlocked yet — here's how to start" | Cards stack |
| Badges | Badge gallery | Tabbed grid (All/Earned/Recently earned/Locked), BadgeCard (rarity, requirement, progress or lock icon) | — | Tab | "No badges yet" | Grid reflows 4→2→1 col |
| Challenges | Active/upcoming/completed challenges | Tabbed list, ChallengeCard (progress, winner banner, "opens {date}" for scheduled) | Join challenge (if opt-in type), log progress | Tab | "No active challenges — module disabled" or "check back soon" | Cards stack |
| Leaderboard | Full standings | Period tabs, scope select (+ conditional dept/course sub-select), LeaderboardTable with current-user row always visible (pinned if outside top N) | — | Period, scope | "Leaderboards are disabled" | Table → condensed rows |
| Polls | Vote in active polls | PollCard, single/multi-choice, animated result bars after vote | Vote | — | "No active polls" | Cards stack |
| Quizzes | Take gamification quizzes | QuizCard → Modal QuizRunner (intro stats → question stepper → results w/ pass/fail + bonus) | Start quiz, submit answers | — | "No quizzes available" | Modal becomes full-screen |
| Activity | Full XP/reward history | Filterable list by kind (XP/badge/level/achievement/challenge), icon + title + detail + XP chip + timestamp | Filter | Kind | "No activity yet" | List stacks |

## 13. Learner Dashboard Integration

**Belongs on the main LMS dashboard** (compact): a single **LMS Gamification** summary widget — current level + name, XP progress bar (`3,750 / 5,000 XP`), current streak, leaderboard position, 2–3 recent badges. Everything else (full achievement list, challenge browser, poll/quiz taking, full activity history, leaderboard table) **belongs in the dedicated LMS Gamification learner area** (§10), reached via a "View all" link on the widget.

Integration mechanism — two candidates found in the LMS, to be confirmed during Phase 2 implementation:
1. **Existing "dashboard block" system**: the skeleton shows `appCore/views/dashboard`, `appCore/modules/.../dashboardsettings`, and `widget/lms_block/`, and the tenancy report lists a tenant-scoped `dashboard_layouts` table — this strongly suggests the LMS already has a native, user-configurable dashboard-widget/block registry. **Recommended** approach if confirmed: register the LMS Gamification summary widget as a block in this system.
2. **Event-injected widget** (fallback, proven pattern): `KnowledgeAssistant`/`aichatbot` inject floating widgets via an unconditional page-load event (`knowledge.repository.widget`, `core.ai.widget`, fired from `appLms/index.php`). Workable but was designed for floating chat-style widgets, not dashboard tiles — less ideal fit for a dashboard summary card.

**Action item**: Phase 2 must inspect `appCore/views/dashboard/`, the `dashboardsettings` module, and `widget/lms_block/` before committing to one mechanism (flagged in §41 open questions).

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
| `user_state` | Cached per-user aggregate (authoritative source is the ledger, §16) | tenant_id, user_id, xp_total, level_id, current_streak, longest_streak, last_qualifying_activity_at |
| `xp_ledger` | Immutable transaction log | tenant_id, user_id, amount, source_type, source_id, rule_id, event_name, description, created_by (nullable, admin adjustments), created_at, reversal_of_id |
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
| `polls` / `poll_options` / `poll_responses` | Poll system | question, options, dates, xp_reward, anonymous, multiple; responses unique (poll_id, user_id) unless multiple |
| `quizzes` / `quiz_questions` / `quiz_options` / `quiz_attempts` / `quiz_answers` | Gamification quizzes | title, questions, correct options (server-only), pass_score, attempts_allowed, xp_reward, perfect_bonus |
| `notifications` | Durable celebration queue (§14) | tenant_id, user_id, kind, payload_json, shown_at, created_at |
| `audit_log` | Manual admin actions | tenant_id, actor_admin_id, action, target_type, target_id, before_json, after_json, created_at |

Full table names follow `learning_gamification_<concept>`, e.g. `learning_gamification_xp_ledger`, `learning_gamification_user_state`, `learning_gamification_badges`, `learning_gamification_user_badges`, `learning_gamification_achievements`, `learning_gamification_challenges`, `learning_gamification_rules`, `learning_gamification_notifications`.

## 16. XP Architecture

- **Centralized terminology**: a `TerminologyService` reads `settings` (tab=`terminology`: `singular`, `plural`, `symbol`) and exposes one helper (e.g. `Gamification::pointLabel($amount)`) used by every view/template — never hardcode "XP". Mirrors the prototype's `pointLabel`/`Settings.pointName`/`pointAbbrev` fields exactly.
- **Ledger is authoritative**: every award/deduction is an `xp_ledger` row; `user_state.xp_total` is a cache updated transactionally alongside each ledger insert (same DB transaction), never written independently — never trust an update to the cache column alone.
- **Formatting**: locale-aware thousands separator (`3,750 XP`), centralized in the same service.
- **Admin adjustments**: `created_by` set, `description` required, fully auditable (§39), always appear in the learner's own Activity screen labeled appropriately (e.g. "Admin Adjustment").
- **Reversals**: a reversal is a new ledger row (`reversal_of_id` pointing at the original), never a delete/update of history — preserves the audit trail.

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

## 24. Gamification Quiz Architecture

Deliberately lightweight — **not** a reimplementation of the LMS's formal Test/Assessment module (`appLms/modules/test/`, `lms.test.complete` event, `_object_test` content type). Where the boundary sits:

| | LMS formal Test | LMS Gamification quiz |
|---|---|---|
| Purpose | Certifiable assessment, tied to course completion/certificates | Engagement/fun, standalone or bonus |
| Question bank | Full question-bank system (`quest_bank` module) | Simple inline questions authored per-quiz |
| Scoring | Feeds course progress/certificates | Feeds XP + optional badge only |
| Attempts/proctoring | Full LMS proctoring integration possible | Simple attempt-count limit, no proctoring |

Fields: title, description, questions (single/multiple choice), correct answers (server-side only, never sent to client — §33), XP reward, pass threshold, perfect-score bonus, attempts allowed, start/end date, optional badge/achievement reward, optional leaderboard inclusion.

## 25. Rule Engine Architecture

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
- **Ownership decision — definitions are tenant-owned, not globally shared.** Rules, levels, badges, achievements, challenges, polls, and quizzes are each configured per-tenant (an admin in one tenant never sees or edits another tenant's badge catalog), matching how `learning_course`/`learning_catalogue` etc. already behave. This is the safer default recommended by the tenancy inspection (no cross-tenant definition-sharing mechanism exists elsewhere in the LMS to model a "global with tenant override" approach on) — **flagged for explicit confirmation in §41**, since "globally shared definitions" was raised as an option in the brief and is a one-line decision that ripples through every table's `tenant_id` semantics.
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

## 42. Files Likely to Be Created

All under `plugins/Gamification/` per §37 (manifest, Plugin/Event/loader classes, `db/{mysqli,mssql}/*.sql`, `src/{Listeners,Services,Repositories}/*.php`, `Features/appCore/**`, `Features/appLms/**`, `assets/**`, `translations/**`), plus one new scheduler task file (location TBD per §41 item 8).

## 43. Existing LMS Files That May Eventually Require Integration Changes

- None are **required** to be modified for the MVP — the Gamification plugin can listen to already-firing events (§28) without touching core files.
- **Only if** forum-activity rewards are wanted (§41 item 3): `appLms/modules/public_forum/public_forum.php` (add a new `Events::trigger()` call) — explicit approval needed, since this is a shared core file.
- **Only if** the dashboard-block system (§13) is confirmed as the integration point: whatever core dashboard-registration file that system uses (to be identified in Phase 2) — registering a new block is expected to be additive/config-driven, not a core code edit, but needs confirming.
- Scheduler task registration file (§41 item 8) — adding an entry for `StreakBreakTask`, additive.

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

---

**PLANNING COMPLETE — AWAITING APPROVAL FOR UI STRUCTURE / IMPLEMENTATION**
