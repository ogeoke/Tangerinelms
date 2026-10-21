# Gamification Default Seeder — Proposed Installation Catalogue

**Status:** Revision 2 approved; **Phase B implemented and verified (2026-10-19), awaiting review. Not committed.** §19 records the implementation as built and where it differs from the plan in §16. Catalogue decisions D1 and D3–D8, D2 (Enterprise plus new Cloud tenants) and R1 (a), R2 (b), R3 (a), R4 (1)–(4) are approved.
**Plugin:** `plugins/Gamification` on `feat/gamification-rebuild` (audited at `d573a38db`).
**Purpose:** on a **fresh** installation, give the administrator a complete, professional, ready-to-use Gamification configuration without fabricating any learner activity.

Every record below was checked against the code that will store and evaluate it (§12 lists the evidence). "Existing" means the plugin already ships it today; "Proposed" means the seeder would add it.

---

## 1. Installation architecture findings

| Finding | Evidence | Consequence for the seeder |
|---|---|---|
| The Plugin Manager calls `Plugin::install()` for an install and `Plugin::update()` for an update. **Both** run the same idempotent `SchemaInstaller::install()` (`db/<driver>/schema.sql`, `install.sql` = `update.sql`). | `plugins/Gamification/Plugin.php` | The seeder must be called from `install()` only, never from the shared schema routine, so an update can never reach it. |
| `Plugin::uninstall()` **keeps all Gamification data** by design: tables, ledger, rules, badges, achievements and settings stay, and a reinstall picks them up again. | `Plugin.php` (`uninstall()`), plan §46 M0 decision 4 | Uninstall + reinstall is **not** a data-fresh install. A reinstall calls `install()` over tables that already hold the old configuration. A safe seeder must **not** seed there (see §11, and §15 decision D1). |
| `schema.sql` already seeds, for the Enterprise (`tenant_id IS NULL`) scope only and only when absent: 6 settings rows (`enabled`, `xp_singular`, `xp_plural`, `xp_symbol`, `notification_position`, `celebration_level`) and the 5-level ladder (Beginner … Master). It runs on install **and** update. | `db/mysqli/schema.sql`, `db/mssql/schema.sql` (end of file) | These existing defaults stay as they are. The seeder does not touch `schema.sql`, whose statements are hashed into the verified-schema fingerprint. |
| Cloud tenants get their defaults **lazily**: all settings on first use (`SettingsService::initialise()`), and the 5-level ladder when the tenant has no level (`LevelCatalogService::ensureDefaults()`). | `src/Services/SettingsService.php`, `src/Services/LevelCatalogService.php` | That behaviour is preserved. Newly created Cloud tenants also get the seeded catalogue (D2, Revision 2, §10). |
| Forma core fires **`core.tenant.created`** (`['tenantId' => <orgId>]`) inside `TenantHelper::createTenant()`'s database transaction, immediately before commit. It is used by both the admin UI and the REST API, and Tiga already listens to it. | `multitenancy/TenantHelper.php`, `lib/lib.transaction_manager.php`, `plugins/Tiga/Event.php` | This is the existing, reliable signal for a newly created Cloud tenant (§10). |
| The schema tool's `quarantine` command renames only **incompatible** tables. | `tools/schema.php` | It cannot set aside a compatible local schema; the local test uses an isolated copy (§18). |
| No other default data exists today. A new installation has **no** XP rules, badges, achievements, challenges, quizzes or polls; learners earn nothing until an admin builds rules. | `RuleRepository`, `BadgeRepository`, `AchievementRepository`, `ChallengeRepository` | This is the gap the seeder fills. |
| Internal per-tenant markers already live in the settings table as `_`-prefixed keys (`_legacy_migrated`, `_streak_summaries`). | `SettingsSchema::LEGACY_MIGRATED`, `StreakSummaryStateRepository` | The seeder's own marker uses the same pattern (`_defaults_seed`). No schema change is needed. |
| Every catalogue has a validating service: `RuleCatalogService::validate()`, `BadgeCatalogService::validate()`, `AchievementCatalogService::validate()`, `ChallengeCatalogService::validate()`, `LevelCatalogService::validate()`. | `src/Services/*CatalogService.php` | Every seeded record passes through the **same** validation as the admin forms. No parallel engine is needed. |
| Admin lists show the **newest first** (rules, badges, achievements, challenges: `ORDER BY id DESC`). Levels sort by threshold. The learner Achievements page shows the **oldest first**. | Repositories | Records are inserted in learner-journey order. Admin lists therefore show them in reverse; §14 shows both orders. |

---

## 2. Default plugin settings

All 26 settings already exist in `SettingsSchema` with these defaults. **The seeder changes none of them** (recommendation: keep every existing default). They are listed so you can approve the starting configuration as a whole. "Existing" = current application default.

| Module | Setting (key) | Default | Source | Explanation |
|---|---|---|---|---|
| General | Enable Gamification (`enabled`) | On | Existing | The whole feature is on after install. |
| General / XP | Points name, singular (`xp_singular`) | `XP` | Existing | Terminology shown everywhere. Admins can rename it (e.g. "Point"). |
| General / XP | Points name, plural (`xp_plural`) | `XP` | Existing | |
| General / XP | Points symbol (`xp_symbol`) | *(empty)* | Existing | Optional suffix / prefix. |
| Learner experience | Show on learner dashboard (`show_on_dashboard`) | On | Existing | **Currently no effect**: the LMS homepage widget is blocked on a core hook (plan §0.6). |
| Learner experience | Show achievement popups (`show_popups`) | On | Existing | Reward toasts on every LMS learner page. |
| Modules | Leaderboards (`module_leaderboards`) | On | Existing | |
| Modules | Challenges (`module_challenges`) | On | Existing | The seeded challenges are **disabled** templates (§7), so nothing is live until an admin enables one. |
| Modules | Achievements (`module_achievements`) | On | Existing | |
| Modules | Streaks (`module_streaks`) | On | Existing | |
| Modules | Polls (`module_polls`) | On | Existing | No polls are seeded (§12). |
| Modules | Quizzes (`module_quizzes`) | On | Existing | No quizzes are seeded (§12). |
| Modules | Notifications (`module_notifications`) | On | Existing | |
| Notifications | Position (`notification_position`) | Top right | Existing | |
| Notifications | Celebration level (`celebration_level`) | Standard | Existing | `none` hides celebration toasts. |
| Notifications | XP notifications (`notify_xp`) | On | Existing | |
| Notifications | Badge notifications (`notify_badge`) | On | Existing | |
| Notifications | Achievement notifications (`notify_achievement`) | On | Existing | |
| Notifications | Level-up notifications (`notify_level_up`) | On | Existing | |
| Notifications | Expiry (`notification_expiry_hours`) | **48 hours** | Existing (approved) | An unseen toast older than this is dropped. |
| Leaderboards | Default period (`leaderboard_default_period`) | All time | Existing | Options: all time / this month / this week. |
| Leaderboards | Default scope (`leaderboard_default_scope`) | Global | Existing | Department / course scopes **have no effect** (no department source in Forma). |
| Leaderboards | Anonymize (`leaderboard_anonymize`) | Off | Existing | When on, others show as initials. |
| Leaderboards | Show department (`leaderboard_show_department`) | On | Existing | **Currently no effect** (no department data). |
| Leaderboards / privacy | Visibility (`leaderboard_visibility`) | Everyone | Existing | Options: everyone / admins only / own row only. |
| Streaks | Qualifying activity (`streak_qualifying_activity`) | Course / learning-object progress | Existing | Options: course progress / quiz attempt / login / any. |

**New settings: none.** XP amounts, level thresholds and rewards are not settings in this plugin; they live in the rules, levels, badges, achievements and challenges below.
**One new internal marker** (not shown on the Settings page): `_defaults_seed`, which records the seeder's state (§11).

---

## 3. Default XP earning rules (7, of which 6 enabled)

Engine: `RuleEngine` → `RewardEngine` (idempotent receipts per frequency, rule lock for limits). Every event below is a registered trigger in `Events\EventRegistry`, fed by Forma adapters through the event outbox.

| # | Event (identifier) | Display name | XP | Frequency / limit | Enabled | Explanation |
|---|---|---|---|---|---|---|
| R1 | `user.login` | Daily Sign-In | 5 | Once per day (LMS calendar day) | Yes | Small reward for showing up; at most 5 XP a day, so it cannot be farmed by signing in repeatedly. |
| R2 | `course.completed` | Course Completed | 100 | Once per learner per course | Yes | The main reward. Re-completing or resetting the same course pays nothing more. |
| R3 | `lo.completed` | Learning Object Completed | 10 | Once per learner per item (learning object) | Yes | Rewards steady progress inside courses. Each object pays once ever. |
| R4 | `test.passed` | Course Test Passed | 50 | Once per learner per item (test) | Yes | First pass only. Retakes and further passes of the same test pay nothing. |
| R5 | `test.passed` + condition *Score (%) is at least 100* | Perfect Course Test | 25 | Once per learner per item (test) | Yes | Bonus on top of R4 for a 100 % result. Score is Forma's effective score and exists only for **percentage** tests, so points-based tests never trigger it. |
| R6 | `certificate.earned` | Certificate Earned | 75 | Repeatable (one per certificate per course or path; the same issue is never paid twice) | Yes | "Once per item" would pay a certificate **template** only once ever, even when it is issued for a different course. "Repeatable" pays once per (certificate, course / path) occurrence, and the occurrence key deduplicates re-issues. |
| R7 | `competency.earned` | Competency Earned | 50 | Once per learner per item (competency) | **No** | Competencies are assigned by administrators, not earned by learner action. Provided ready to enable. |

**Deliberately not seeded** (supported events, excluded by design):

| Event | Why excluded |
|---|---|
| `course.enrolled` | Enrolment is usually done by an administrator or in bulk, not learner effort, and it invites farming via re-enrolment. |
| `test.completed` | Would pay for failed attempts and duplicate R4 on passes. |
| `poll.completed` | Excluded by policy (no rewards for Poll participation). Polls carry their own optional participation XP set per poll. |
| `quiz.completed`, `quiz.passed` | Gamification quizzes pay their own pass reward and perfect bonus (`QuizRewardService`); a rule would pay twice. |
| `challenge.completed` | Challenges pay their own reward (`ChallengeRewardService`); a rule would pay twice. |

**Overlap check:** completing a course typically produces R3 for each object, R4 for its test, R2 for the course and often R6 for a certificate. These are different achievements of effort, each paid once. No event pays twice under two rules except R4 + R5, which is an intentional bonus.

---

## 4. Default level progression (8 levels; levels 1–5 unchanged)

Engine: `LevelService::levelFor()` on the learner's balance; thresholds are ordered, gap-free, and the first is 0. Levels 1–5 are **exactly** the existing seeded ladder; the seeder **adds** levels 6–8 (decision D3 offers keeping 5).

| Level | Name | Min. cumulative XP | XP to next level | Icon / tone | Description | Source |
|---|---|---|---|---|---|---|
| 1 | Beginner | 0 | 500 | sprout / slate | Just getting started. | Existing |
| 2 | Explorer | 500 | 1,000 | compass / blue | Building momentum across courses. | Existing |
| 3 | Achiever | 1,500 | 2,000 | target / purple | Consistently finishing what you start. | Existing |
| 4 | Expert | 3,500 | 4,000 | award / orange | Deep, demonstrated mastery. | Existing |
| 5 | Master | 7,500 | 4,500 | crown / yellow | The top of the learning curve. | Existing |
| 6 | Mentor | 12,000 | 6,000 | graduation-cap / green | A role model for continuous learning. | **Proposed** |
| 7 | Champion | 18,000 | 7,000 | medal / cyan | Sustained excellence over the long term. | **Proposed** |
| 8 | Luminary | 25,000 | — (top level) | sparkles / pink | Among the most accomplished learners in the organisation. | **Proposed** |

**Pace with the proposed rules** (one-off achievement XP excluded):

| Learner profile | Typical month | XP / month | Level 2 | Level 3 | Level 4 | Level 5 | Level 8 |
|---|---|---|---|---|---|---|---|
| Light (1 course a quarter, signs in ~8 days a month) | ⅓ course (100), ~3 objects (30), ⅓ test (17), ⅓ certificate (25), 8 sign-ins (40) | ≈ 210 | ~2–3 months | ~7 months | ~1.5 years | ~3 years | not expected |
| Regular (1 course a month, ~15 sign-in days) | 1 course (100), 8 objects (80), 1 test (50), 1 certificate (75), 15 sign-ins (75) | ≈ 380 | 1–2 months | ~4 months | ~9 months | ~1.6 years | ~5 years |
| Very active (2 courses a month, ~20 sign-in days) | 200 + 160 + 100 + 150 + 100 | ≈ 710 | < 1 month | ~2 months | ~5 months | ~10 months | ~3 years |

The first levels come quickly enough to motivate new learners. Master stays a real achievement after a year or more of steady learning, and levels 6–8 give long-term learners somewhere to go.

---

## 5. Default badge catalogue (13 badges)

Engine: `BadgeService` grants. A badge is earned **automatically** when an achievement (or a rule) that links it is reached, or **manually** when an admin awards it (Learners page, with a mandatory reason). No grants are seeded. Allowed categories: Onboarding, Learning, Engagement, Consistency, Special. Rarities: Common → Legendary.

Automatic badges carry **0 XP**: the linked achievement carries the XP, so nothing is paid twice. Manual recognition badges carry XP.

| # | Badge | Description | Category / rarity | Earning criteria | Repeatable | Reward | How earned |
|---|---|---|---|---|---|---|---|
| B1 | First Steps | Completed your first course. | Onboarding / Common | Unlock achievement A1 (1 course completed) | No (1) | 0 XP | Automatic |
| B2 | Course Finisher | Completed five courses. | Learning / Uncommon | Unlock A2 (5 courses) | No | 0 XP | Automatic |
| B3 | Dedicated Learner | Completed fifteen courses. | Learning / Rare | Unlock A3 (15 courses) | No | 0 XP | Automatic |
| B4 | Knowledge Builder | Completed 25 learning objects. | Learning / Uncommon | Unlock A4 (25 learning objects) | No | 0 XP | Automatic |
| B5 | Assessment Ace | Passed five quizzes or course tests. | Learning / Uncommon | Unlock A5 (5 assessments passed) | No | 0 XP | Automatic |
| B6 | Flawless | Scored 100 % on a Gamification quiz. | Learning / Rare | Unlock A6 (1 perfect quiz) | No | 0 XP | Automatic |
| B7 | Certified Professional | Earned three certificates. | Learning / Rare | Unlock A7 (3 certificates) | No | 0 XP | Automatic |
| B8 | Consistent Learner | Learned on seven days in a row. | Consistency / Uncommon | Unlock A8 (7-day longest streak) | No | 0 XP | Automatic |
| B9 | Unstoppable | Learned on thirty days in a row. | Consistency / Epic | Unlock A9 (30-day longest streak) | No | 0 XP | Automatic |
| B10 | Rising Star | Reached the Achiever level. | Engagement / Rare | Unlock A10 (level 3 reached) | No | 0 XP | Automatic |
| B11 | Team Mentor | Recognised for helping colleagues learn. | Special / Epic | Awarded by an administrator | Yes, up to 5 times | 100 XP | Manual |
| B12 | Compliance Champion | Recognised for exemplary completion of mandatory training. | Special / Rare | Awarded by an administrator | No | 100 XP | Manual |
| B13 | Excellence Award | Exceptional contribution to learning in the organisation. | Special / Legendary | Awarded by an administrator | Yes, up to 3 times | 250 XP | Manual |

**Display gap (D4: approved, option (a)):** the badge "criteria" field only knows *manual* or *a rule*. A badge awarded through an achievement is therefore described on badge tiles and in the learner gallery as **"Awarded manually by an administrator"**, which is wrong for B1–B10. Options:
- **(a, recommended)** a small display-only change in Phase B: `BadgeCatalogService::criteriaText()` says *Earned by unlocking "&lt;achievement&gt;"* when an active achievement links the badge. No reward logic changes.
- **(b)** no code change: the badge description carries the text above, and the tile keeps the misleading line.

---

## 6. Default achievement catalogue (11 achievements)

Engine: `AchievementEvaluator`, run on every delivered event and re-counted from trusted sources (`AchievementSourceRepository`).
- **Permanent unlocks:** an unlock happens once and pays once (key `achievement.unlocked` / `achievement:<id>`). It is never re-earned after an admin revoke.
- **Chained unlocks** (badge, XP, level) repeat until a pass unlocks nothing, so they terminate.
- **Tenant scope:** course sources count only the tenant's own courses (Course-Achievement Tenancy).

| # | Achievement | Description | Condition type (scope) | Target | XP | Badge | Enabled |
|---|---|---|---|---|---|---|---|
| A1 | First Course Completed | Complete your first course. | `course_completion` (all courses) | 1 | 50 | B1 First Steps | Yes |
| A2 | Course Finisher | Complete five courses. | `course_completion` (all courses) | 5 | 150 | B2 Course Finisher | Yes |
| A3 | Dedicated Learner | Complete fifteen courses. | `course_completion` (all courses) | 15 | 400 | B3 Dedicated Learner | Yes |
| A4 | Knowledge Builder | Complete 25 learning objects. | `lo_completion` (any object) | 25 | 100 | B4 Knowledge Builder | Yes |
| A5 | Assessment Ace | Pass five quizzes or course tests. | `quiz_passed` (any: Gamification quizzes and course tests) | 5 | 150 | B5 Assessment Ace | Yes |
| A6 | Flawless Performance | Score 100 % on a Gamification quiz. | `perfect_quiz` | 1 | 100 | B6 Flawless | Yes |
| A7 | Certified Professional | Earn three certificates. | `certificate_earned` | 3 | 200 | B7 Certified Professional | Yes |
| A8 | One-Week Streak | Learn on seven consecutive days. | `learning_streak` (longest qualifying run) | 7 | 100 | B8 Consistent Learner | Yes |
| A9 | One-Month Streak | Learn on thirty consecutive days. | `learning_streak` (longest qualifying run) | 30 | 400 | B9 Unstoppable | Yes |
| A10 | Rising Star | Reach the Achiever level. | `level_reached` (level 3 — Achiever) | level 3 | 0 | B10 Rising Star | Yes |
| A11 | Badge Collector | Earn five different badges. | `badge_earned` (any badge, distinct) | 5 | 150 | — | Yes |

**How achievement rewards interact with rules and badges:**
- Achievement XP is **on top of** rule XP, paid **once** per learner per achievement. For example, a learner's fifth course pays R2 (100) plus A2 (150).
- Linked badges carry 0 XP, so an achievement never pays twice through its badge.
- **No loops:**
  - A10 pays 0 XP, so reaching a level cannot generate XP.
  - A11 grants no badge, so collecting badges cannot generate more badges.
  - Every unlock happens once, so chains (an achievement's badge counting towards A11, its XP towards a level) always terminate.
- **Streak achievements** (A8, A9) use the approved longest-run calculation under the tenant's qualifying-activity mode (default: course / learning-object progress). They are permanent once unlocked, and are evaluated while the Streaks module is on, then reconciled after a rebuild, a re-enable or a catalogue change.
- **A6 is dormant until an admin creates a Gamification quiz.** `perfect_quiz` counts server-scored Gamification quizzes only, and no quiz is seeded. A5 works from day one through course tests.

**Excluded achievement types:**

| Type | Status |
|---|---|
| `learning_hours` | **UNSUPPORTED — EXCLUDED**: no trusted learning-time source; the evaluator never unlocks it. |
| `xp_earned` | Excluded by design: redundant with levels, and an XP reward on an XP milestone feeds itself. |
| `poll_answered` | Excluded by policy (no Poll participation incentives). |

---

## 7. Default challenges (4 templates, seeded **disabled**)

Engine: `ChallengeEngine` (progress from outbox events inside the window, ranked completions) and `ChallengeRewardService` (the challenge's own XP / badge).
- **Fixed dates:** every challenge must have a start date and an end date; there is no rolling or recurring schedule. `ChallengeCatalogService::create()` refuses an end date in the past.
- **Eligibility:** the only option is "All learners".

| # | Challenge | Description | Type | Trigger / target | Window | Reward | Activation |
|---|---|---|---|---|---|---|---|
| C1 | Monthly Course Sprint | Complete three courses within the challenge period. | Milestone (unlimited winners) | `course.completed` × 3 courses | 30 days | 150 XP | Disabled template |
| C2 | Seven-Day Learning Streak | Complete at least one learning object on seven consecutive days. | Streak | `lo.completed`, 7 consecutive days | 30 days | 100 XP | Disabled template |
| C3 | Assessment Excellence | Pass three course tests with a score of 90 % or higher. | Score | `test.passed`, condition *Score ≥ 90*, × 3 tests | 60 days | 150 XP | Disabled template |
| C4 | First to Certify | Be among the first ten learners to earn a certificate. | First to Complete (10 winners) | `certificate.earned` × 1 | 30 days | 200 XP | Disabled template |

All four are participate-automatically (no opt-in), award no badge, and are seeded **disabled**.

**Activation (decision D5):**
- **(a, recommended)** Seed the four as **disabled** templates, dated from the install day (start = install date, end = install date + window).
  - Learners never see a disabled challenge, and none starts by itself.
  - To run one, the admin edits the dates (allowed because nobody has taken part yet) and enables it.
  - If an admin enables a template without changing dates after its window has passed, it simply shows as Ended and pays nothing.
- **(b)** Seed **no** challenges. This avoids any dated record entirely; admins build challenges from scratch in the 7-step builder.
- **(c)** Seed them **active** from the install day. **Not recommended**: they would start immediately and expire on fixed dates, which is against your stated preference.

C3 counts only percentage tests (the score exists only for them); C2 is independent of the Streaks module.

---

## 8. Streak defaults

| Item | Default | Source |
|---|---|---|
| Module | On (`module_streaks`) | Existing |
| Qualifying activity | Course / learning-object progress (`course_progress`): a learner-caused course or LO completion. Other modes: quiz attempt, login, any. | Existing |
| Calendar day | The LMS timezone (PHP default zone, DST-aware); one day record per learner per tenant per day | Existing (S1/S2) |
| Grace | A streak stays "current" through the day after the last qualifying day (at-risk indicator shown) | Existing (S4) |
| What never counts | Polls; administrator or system actions | Existing (approved policy) |
| Backfill | None: history starts when Gamification is active | Existing (approved policy) |
| Display | Hub streak tile and Seven-Day card, leaderboard streak column, admin directory / profile, three reports | Existing |
| Streak achievements | A8 One-Week Streak (7), A9 One-Month Streak (30), on the longest run | **Proposed** (§6) |
| Daily streak XP | **None.** The engine has no per-day streak reward, and none is proposed. Streaks pay only through A8 / A9 and, if enabled, challenge C2. | — |

---

## 9. Notification and leaderboard defaults

Everything below is an existing setting; no change is proposed.

| Area | Configuration |
|---|---|
| Reward pop-ups | On (`show_popups`); Notifications module on; shown on every LMS learner page and the Gamification pages |
| Position / style | Top right; celebration level Standard |
| Notification types | XP on, Badge on, Achievement on, Level-up on |
| Expiry | 48 hours (`notification_expiry_hours`, 1–720) |
| Dashboard visibility | `show_on_dashboard` on, but **no effect** until the homepage widget hook exists |
| Leaderboard visibility | Everyone (alternatives: admins only, own row only) |
| Ranking | XP balance from the ledger, ranked in the database; ties share a rank |
| Privacy | Anonymize off (others show by name); department column off in practice (no data) |
| Periods | All time (default), this month, this week |

---

## 10. Tenant-scoping strategy (Revision 2)

Approved requirement: Enterprise **and** newly created Cloud tenants receive defaults; existing tenants never change; tenant 0 is never used; nothing leaks between tenants; no duplicates; updates never seed.

### 10.1 The tenant initialisation signal: an existing Forma lifecycle event

Forma core already has a reliable tenant-creation lifecycle:

- `TenantHelper::createTenant()` (`multitenancy/TenantHelper.php`) is the single path for new tenants. It is used both by the admin UI (`HomepageAdmController`) and by the REST API (`api/lib/api.tenant.php`).
- Inside its database transaction (`TransactionManager`, a real `start_transaction` / `commit` / `rollback` on Forma's shared connection), it fires **`core.tenant.created`** with `['tenantId' => <orgId>]` immediately before `commit`.
- If any later step fails, the whole transaction, including anything written by listeners on the same connection, is rolled back.
- Tiga already uses this event (`plugins/Tiga/Event.php`, default Tiga badges per tenant); it is a supported extension point. Tiga is not touched.
- Plugin `Event.php` files are loaded at boot for every entry point (`PluginManager::hook()`, `BOOT_HOOKS`, including the API), as long as the plugin is active.

So **no core change is needed**.

The plugin's own rule forbids starting, joining or ending a transaction it does not own (`Db::transaction()` refuses on SQL Server when a foreign transaction is open). The listener therefore does **not** seed. It does one thing only, following the event outbox's established pattern of writing inside the LMS's own transaction:

1. **Listener** (`Event.php`, `core.tenant.created`, handled by `Install\TenantDefaultsListener::onTenantCreated()`). It runs only when the Gamification schema is ready, the tenant id is a positive integer and that tenant has **no** row in any `learning_gamification_*` table. It then inserts **one** row for that tenant: `_defaults_seed = pending`, in tenant scope `TenantScope::forTenant(<orgId>)`.
   - The row commits or rolls back with the tenant itself: a tenant that was never created leaves no marker.
   - The tenant-aware unique key `(tenant_id, setting_key)` makes a repeated event a no-op.
   - Any error is caught and logged, and **never** breaks tenant creation.
2. **Seeding** happens afterwards, in a plugin-owned transaction, the first time any of these runs for that tenant:
   - the event worker (`tools/process-events.php run`, every minute);
   - the tenant's first Gamification admin or learner request.

   Each checks for a `pending` marker first; with no marker it does nothing.

### 10.2 Guarantees

| Requirement | How |
|---|---|
| Fresh Enterprise install gets Enterprise defaults with `tenant_id NULL` | §11: `Plugin::install()` writes the Enterprise marker and seeds in `TenantScope::forTenant(null)` |
| A newly created Cloud tenant gets its own defaults | `core.tenant.created` → tenant-scoped `pending` marker → seeded in `TenantScope::forTenant(<orgId>)` |
| Existing Cloud tenants unchanged | They never receive `core.tenant.created` again, so they never get a marker. Seeding requires an explicit `pending` marker; an empty catalogue alone never triggers it. |
| Tenant 0 never used | The listener rejects a tenant id ≤ 0. `Db::insert()` sets `tenant_id` from the scope (NULL or the positive id), never 0. Tests assert no row has `tenant_id = 0`. |
| No leakage | Every seeded row is inserted by `Db` in one tenant's scope. Cross-references (badge ids, level id) are resolved inside that same transaction from rows of that tenant only. Catalogue validation already rejects another tenant's badge or level. |
| No duplicates | Compare-and-set on the marker (`pending` → `seeding:<token>`), atomic with all inserts in one transaction, ending in `done:…`. A concurrent second runner's compare-and-set affects 0 rows and it stops. |
| Updates never seed | `Plugin::update()` never calls the seeder or writes a marker. The schema SQL never writes a marker. |

---

## 11. Installation lifecycle, markers and recovery (Revision 2)

### 11.1 Two markers

| Marker | Where | Meaning |
|---|---|---|
| `SchemaInstaller::MARKER` (existing) | Enterprise settings row | The schema of this version was verified. Written only after a successful verify. |
| `_defaults_seed` (new, internal key like `_streak_summaries`) | One row per scope (Enterprise NULL, or the Cloud tenant) | `pending`, `seeding:<token>` (only inside an open transaction), `done:<version>:<utc>`, `skipped:populated:<utc>` or `failed:<n>:<utc>`. |

**Rule:** seeding happens only when a `_defaults_seed` row says `pending`. A **missing** marker never seeds; nothing infers "fresh" from a missing row or an empty table.

### 11.2 Scenarios

| Scenario | Detection | Result |
|---|---|---|
| **Fresh plugin installation** | In `Plugin::install()`, before the schema runs, `SchemaInstaller::existingTables()` returns **no** `learning_gamification_*` table | Schema installed and verified → Enterprise `pending` written → seeded in the same `install()` call |
| **Reinstallation over preserved data** (uninstall keeps data) | Tables exist **and** the verified-schema marker exists | No marker written, no seed; the preserved configuration is untouched |
| **Interrupted first install, during the schema step** | Tables exist, the verified-schema marker is **absent** (never completed), and every catalogue and learner table is empty apart from the `schema.sql` defaults (6 settings rows, the 5-level ladder) | Treated as fresh. A populated never-verified schema (for example someone else's tables) is **not** fresh and is never seeded. |
| **Interrupted first install, after the schema, before the seed commits** | Enterprise marker = `pending` | The next `install()` retry, `activate()`, the first admin / learner request or the next worker run completes the seed |
| **Existing installation without a seeder marker** (installed before the seeder, or reinstalled over data) | No `_defaults_seed` row | Never seeded, by any path |
| **Newly created Cloud tenant** | `core.tenant.created`, and the tenant has no Gamification rows | Tenant `pending` marker → seeded on first worker run or first Gamification request |
| **Existing Cloud tenant with an empty catalogue** | No marker (it was created before the seeder, or while the plugin was inactive) | Never seeded automatically (see decision R2 for an explicit admin option) |
| **Cloud tenant created while Gamification is uninstalled or inactive** | The listener is not loaded, so no marker | Never seeded automatically (R2) |
| **Marker `pending` but the scope already holds data** (defensive) | The seeder re-checks inside its transaction | The whole seed is skipped, the marker becomes `skipped:populated`, and it is logged. No partial merge. |

Levels: a tenant that already has exactly the untouched 5-level default ladder (from `schema.sql` or `ensureDefaults()`) counts as empty for levels; the seeder then adds levels 6–8. Any other ladder means populated.

### 11.3 Transactions, retries and failure recovery (MySQL, MariaDB, SQL Server)

- **One transaction per scope.** The seed runs inside a plugin-owned `Db::transaction()`, and only when no foreign transaction is open on the connection (`Db::connectionInTransaction()`: `@@TRANCOUNT` on SQL Server, `@@in_transaction` on MariaDB, the isolation-level probe on MySQL). If one is open, the runner defers to the next trigger.
  - MySQL / MariaDB run plugin transactions at READ COMMITTED (InnoDB); SQL Server uses its default READ COMMITTED.
  - The seed is DML only (no DDL), so MySQL's implicit commits cannot split it.
- **Atomicity.**
  - Every insert and the marker update commit together, or none do. A PHP fatal error, killed process or lost connection mid-seed rolls back on all three engines (the server aborts an uncommitted transaction when the session ends), and the marker stays `pending`.
  - On SQL Server a failed statement inside the transaction is handled by `Db` (rollback-only state; the outer commit is refused), so a half-applied seed cannot be committed.
- **Compare-and-set** (`UPDATE … SET value = 'seeding:<token>' WHERE value = 'pending'`, affected rows = 1) is the first statement of the transaction. It holds the marker row's lock until commit, so a concurrent runner blocks, then sees `done:` and stops.
- **Retry triggers:** `install()` retry, `activate()`, the first Gamification admin / learner request of that scope, and every worker run. All are idempotent.
- **Failure policy:** each failed attempt rolls back, then increments a counter in its own small transaction (`pending` → `pending:2` …). After **5** failed attempts the marker becomes `failed:5:<utc>`: no more automatic retries, an error is logged, and the Settings page shows "Default configuration could not be created" with the reason in the log. Retrying is an explicit admin action (R3).
- **Install never fails because of the seed.** A verified schema is a successful install; a seed failure is reported through `Forma::addError` and the error log, and retried as above.

### 11.4 What each path does

| Path | Writes a marker | Seeds |
|---|---|---|
| `Plugin::install()` | Enterprise `pending` only when fresh (§11.2) | Yes, if `pending` |
| `Plugin::update()` | **Never** | **Never** |
| `Plugin::activate()` | Never | Completes a `pending` Enterprise seed |
| Schema verification (`verify()`, `SchemaGuard`) | Never | Never |
| `core.tenant.created` listener | Tenant `pending`, only for an empty new tenant | Never (it would be inside core's transaction) |
| Event worker / first Gamification request | Never | Completes a `pending` seed for its scope |
| Uninstall | Never (keeps data) | Never |

---

## 12. Unsupported or excluded items

| Item | Status |
|---|---|
| `learning_hours` achievements | UNSUPPORTED — EXCLUDED (no trusted source) |
| Department / course leaderboard scope, department column | UNSUPPORTED — EXCLUDED (no department source); settings left at defaults |
| LMS homepage widget | UNSUPPORTED — EXCLUDED (needs a core hook) |
| Recurring / rolling challenges | UNSUPPORTED — EXCLUDED (fixed dates only); templates instead (§7) |
| Course-specific achievements or rules for named courses | Excluded: course ids differ per platform, and achievement course scopes are not offered |
| Daily streak XP | Excluded (no engine support) |
| Poll rewards (rules, achievements, seeded polls) | Excluded by policy |
| Quiz / poll content | Excluded: real question content belongs to the organisation; nothing generic is professional enough to ship |
| Rules on `course.enrolled`, `test.completed`, `quiz.*`, `challenge.completed` | Excluded (§3) |
| Badge artwork | Not seeded; badges use Lucide icons (uploads stay an admin action) |

**Never fabricated by installation:**
- learners or users;
- XP ledger transactions;
- balances or levels on learners;
- badge grants;
- achievement unlocks or progress;
- challenge participation or completions;
- streak day records or summaries;
- leaderboard results;
- quiz attempts;
- poll responses;
- notifications;
- event-log, outbox or processed-event rows;
- historical LMS events.

---

## 13. Realistic learner journeys

All amounts come from the catalogue above. "Guaranteed" means it is enforced by the current engine once the proposed records exist; the records themselves are proposed.

**Amina, new analyst, first month.**
- Signs in on 12 working days: R1 pays 12 × 5 = **60**.
- Completes "Anti-Money-Laundering Basics": 6 learning objects (R3 6 × 10 = **60**), passes its percentage test with 85 % (R4 **50**), finishes the course (R2 **100**) and is issued its certificate (R6 **75**).
- Her first course unlocks **A1 First Course Completed** (+**50**) and badge **B1 First Steps**.
- Total **395 XP**: still Level 1 (Beginner), 105 XP from Explorer. Toasts appear on her My Courses page as rewards arrive.

**Kwame, regular learner, months 2–5.**
- At ~400 XP a month he reaches **Explorer (500)** in month 2 and **Achiever (1,500)** in month 4.
- Reaching Achiever unlocks **A10 Rising Star** with badge **B10** (0 XP, so no loop).
- His fifth course unlocks **A2 Course Finisher** (+150, badge B2), and his 25th learning object unlocks **A4 Knowledge Builder** (+100, badge B4).
- His fifth passed assessment unlocks **A5 Assessment Ace** (+150, badge B5). With 5 badges (B1, B2, B4, B5, B10) he unlocks **A11 Badge Collector** (+150) in the same evaluation run.

**Ngozi, daily learner.**
- She completes at least one learning object on 7 consecutive days: **A8 One-Week Streak** (+100, badge B8).
- She misses a day; her current streak resets, but A8 stays unlocked, because unlocks are permanent and use the longest run.
- She later builds a 30-day run: **A9 One-Month Streak** (+400, badge B9).
- If the admin enables challenge C2 for a 30-day window, the same behaviour completes it once (+100).

**Team lead recognition.** An administrator awards **B11 Team Mentor** to a learner with a reason (+100 XP, audited, visible in Activity). It can be awarded to the same person up to 5 times; a 6th award is refused.

---

## 14. Proposed record counts and on-screen order

After a fresh installation (Enterprise scope), the administrator will see:

| Catalogue | Records | Detail |
|---|---|---|
| XP rules | **7** | 6 enabled, 1 disabled |
| Levels | **8** | 5 existing + 3 new |
| Badges | **13** | 10 automatic, 3 manual |
| Achievements | **11** | all enabled |
| Challenges | **4** | all disabled templates |
| Settings | **26** | configurable, all at existing defaults |
| Quizzes / polls | **0** | |
| Learner data | **0** | ledger, grants, unlocks, streak days, notifications |

**Admin interface order** (newest first, because the lists sort by id descending; insertion is in journey order):

| Admin page | Order shown |
|---|---|
| Rules | Competency Earned (disabled) · Certificate Earned · Perfect Course Test · Course Test Passed · Learning Object Completed · Course Completed · Daily Sign-In |
| Levels | Beginner · Explorer · Achiever · Expert · Master · Mentor · Champion · Luminary |
| Badges | Excellence Award · Compliance Champion · Team Mentor · Rising Star · Unstoppable · Consistent Learner · Certified Professional · Flawless · Assessment Ace · Knowledge Builder · Dedicated Learner · Course Finisher · First Steps |
| Achievements | Badge Collector · Rising Star · One-Month Streak · One-Week Streak · Certified Professional · Flawless Performance · Assessment Ace · Knowledge Builder · Dedicated Learner · Course Finisher · First Course Completed |
| Challenges | First to Certify · Assessment Excellence · Seven-Day Learning Streak · Monthly Course Sprint (all "Disabled") |

**Learner Achievements page** (oldest first): First Course Completed → … → Badge Collector.

---

## 15. Decisions

### 15.1 Approved (Revision 2 review)

| # | Decision | Approved as |
|---|---|---|
| D1 | Fresh-install detection | Fresh-install-only seeding with strict existing-data protection (§11) |
| D2 | Cloud tenancy | **Changed:** Enterprise at fresh install **and** each newly created Cloud tenant, via `core.tenant.created` (§10) |
| D3 | Levels | 8 levels: the existing 5 plus Mentor, Champion and Luminary |
| D4 | Achievement-earned badge text | Fix the description (§17.5) |
| D5 | Challenges | Four starter challenges, disabled |
| D6 | XP values | As proposed, subject to the reward-stacking check (§17.3: passed, no change) |
| D7 | Competency rule | Seeded disabled |
| D8 | Manual badges | Three manual badges |

### 15.2 Remaining decisions

| # | Question | Options | Recommendation |
|---|---|---|---|
| R1 | A platform that was installed **before** the seeder and later upgraded: should Cloud tenants **created after the upgrade** receive defaults? | (a) Yes: tenant creation is a new initialisation, not an update; the upgrade itself still seeds nothing. (b) Only on platforms whose own install was fresh. | **(a)**, matching your requirement 2 |
| R2 | Tenants that can never be seeded automatically (existing empty tenants, tenants created while the plugin was inactive) | (a) Nothing; admins build their catalogue. (b) An explicit, admin-run command `php plugins/Gamification/tools/defaults.php seed --tenant=<id> --confirm` (or `--enterprise`). It refuses unless that scope has **no** row in any Gamification table apart from the default settings and levels, and it writes the same `pending` → seed path. | **(b)**: explicit only, never automatic |
| R3 | Retrying a `failed` seed (after 5 automatic attempts) | (a) The same CLI with `--retry`. (b) A button on the Settings page. | **(a)** |
| R4 | Small code extensions Phase B needs (no schema change; reward logic unchanged) | (1) `Event.php`: a third listener (`core.tenant.created`); the architecture test is updated to allow exactly it. (2) `ChallengeRepository::insert()`: optional initial status (`disabled`) and a nullable system actor (the columns already allow NULL). Seeding with an active insert followed by a status change would leave an "enabled" audit step. (3) `SettingsRepository`: marker compare-and-set. (4) `BadgeCatalogService::criteriaText()` (D4). | Approve (1)–(4) |

---

## 16. Phase B implementation plan (after authorization)

> The plan as approved. Where the implementation differs, §19 is authoritative.

1. `src/Install/DefaultCatalogue.php`: the approved records as data (stable keys R1–R7, L6–L8, B1–B13, A1–A11, C1–C4).
2. `src/Install/DefaultDataSeeder.php`:
   - `run(Db $scoped)`: claims the marker by compare-and-set, applies the populated-scope guard, then inserts in one transaction.
   - Each record is validated by the matching `*CatalogService::validate()` and inserted through the repositories with a system (NULL) actor; challenges are inserted as `disabled`.
   - Cross-references are resolved in-transaction, each record gets an audit row with reason "Default configuration", and the run finishes with `done:<version>:<utc>`.
   - Failure accounting as in §11.3.
3. `src/Install/DefaultsBootstrap.php`:
   - `pendingFor(Db)`: one indexed read.
   - `completeIfPending(Db)`: skips when a foreign transaction is open.
   - Called from `Plugin::install()`, `Plugin::activate()`, the event worker (each tenant with a `pending` marker, through `executeAcrossTenants` / `selectAcrossTenants` on the settings marker only) and the admin / learner controllers' `init()`.
4. `src/Install/TenantDefaultsListener.php` + `Event.php` registration for `core.tenant.created`: writes the tenant marker only (§10.1).
5. `Plugin::install()`:
   - fresh detection before the schema (§11.2);
   - an Enterprise `pending` marker after a verified schema;
   - then `completeIfPending()`.

   `update()` stays unchanged.
6. R4 extensions (2)–(4); (if R2b / R3a) `tools/defaults.php`.
7. **Tests** (MySQL, MariaDB, SQL Server):
   - **fresh install:**
     - seeds exactly the catalogue (every field);
     - Enterprise rows carry NULL, never 0;
   - **never seed:**
     - `update()`;
     - `activate()` on a populated install;
     - schema verification;
     - a reinstall over preserved data;
     - an existing install without a marker;
     - an existing empty Cloud tenant;
   - **Cloud tenants:**
     - `core.tenant.created` for a new tenant seeds only that tenant;
     - a tenant id ≤ 0 is rejected;
     - a repeated event creates no duplicates;
   - **failure, retry and concurrency:**
     - tenant creation rolled back leaves no marker;
     - an interrupted seed (failure injected after N inserts) rolls back to `pending` and a retry completes;
     - concurrent runners seed once;
     - the populated guard → `skipped:populated`;
     - 5 failures → `failed`;
     - a foreign open transaction defers the seed;
   - **no learner data:** no ledger, grant, unlock, participation, streak, notification, event, outbox or processed rows;
   - **admin, isolation and liveness:**
     - the admin catalog services list the records;
     - A/B/Enterprise isolation;
     - seeded rules and achievements fire correctly on synthetic events;
     - challenges stay inert while disabled;
   - **mutation tests.**
8. Real-Forma check on an isolated clone of the database (fresh install path, and tenant creation if Cloud tables exist). `forma_real` is untouched.
9. `Docs/gamification-plan.md`: the seeder architecture. This document stays the reference for the installed defaults.
10. Report and git status. **No commit or push without authorization.**

---

## 17. Catalogue validation (Revision 2)

Every record is supported by the current engine; **no catalogue change was needed.**

### 17.1 First-N certificate challenge (C4)

**Supported.**
- Type `first_to_complete` requires `max_winners ≥ 1` (`ChallengeCatalogService::validate()`); C4 uses 10.
- `certificate.earned` is in `ChallengeTypes::TRIGGERS`.
- A unit is the event's source (the certificate); target 1 means any certificate issued inside the window counts.
- Completions are ranked and capped at the winner count under the challenge lock (Phase 5A).

### 17.2 Score-based conditions

**Supported.**
- C3: type `score` requires a trigger in `SCORE_TRIGGERS` (`test.passed` is one) and a score condition with `gte` / `gt` / `equals` (C3 uses `score gte 90`).
- R5: the condition `score gte 100` on `test.passed` is a decimal field, evaluated by `ConditionEvaluator::evaluate()`.
- An event without `score` (points-based tests) never matches (*"the event has no score"*), so both apply to percentage tests only. This is documented in §3 and §7.
- Achievements: A6 uses `perfect_quiz` (server-scored `is_perfect`); A5 uses `quiz_passed` with no minimum score. The optional `min_score` is supported but not used.

### 17.3 No double rewards

**Confirmed.**
- No seeded rule uses `quiz.completed`, `quiz.passed`, `challenge.completed` or `poll.completed`, the events whose services pay built-in rewards (`QuizRewardService`, `ChallengeRewardService`, `PollRewardService`).
- Achievements raise no normalized event (an unlock is a ledger key, not an event), so no rule can stack on an achievement.
- Linked badges are 0 XP. Seeded rules award no badges.
- The only deliberate stack is R4 + R5 (pass, plus the perfect bonus), and course + objects + test + certificate pay for different accomplishments.
- **Built-in reward amounts** on quizzes and challenges an admin creates later are set per item and paid once by their own idempotency keys. A5 / A6 may add a one-time achievement on top, which is intended.

### 17.4 No uncontrolled chains

**Confirmed.**
- Every unlock happens at most once per learner (unique row and per-achievement lock), and `AchievementEvaluator` repeats only while a pass unlocks something, so a chain ends after at most 11 steps.
- A10 (level) pays 0 XP; A11 (badges) grants no badge.
- No achievement targets `xp_earned`, so achievement XP can only move a learner up levels, which in turn can only unlock A10, which pays nothing.

### 17.5 Badge descriptions

**Will be correct** with the D4 fix. `criteriaText()` returns *Earned by unlocking "&lt;achievement&gt;"* when an active achievement links the badge; manual badges keep "Awarded manually by an administrator". Each seeded badge's own description also states how it is earned (§5).

### 17.6 Challenges inactive until enabled

**Confirmed.**
- Seeded with status `disabled`.
- `ChallengeRepository::openFor()` counts only `status = 'active'`, so no progress, completion or reward is possible.
- `ChallengeLearnerService` hides disabled challenges from learners.
- An admin enables one with `setEnabled()` (audited), after editing the dates. Dates stay editable because nobody has taken part.

---

## 18. Local reinstall test procedure (safe and reversible)

Your local uninstall keeps the data, and the quarantine helper only renames **incompatible** tables (yours are compatible, so it would leave them in place). The test therefore runs on an **isolated database copy**; your working database is never modified. Nothing below is run automatically; you perform each step.

1. **Backup.** Take a full dump of your local database (MySQL / MariaDB: `mysqldump --single-transaction <db> > backup.sql`; SQL Server: a full `BACKUP DATABASE`). Confirm the file restores into a scratch database before going on.
2. **Copy.** Create `<db>_seedtest` and restore the dump into it. The original database stays untouched for the whole test.
3. **Point a test instance at the copy.** Either use a second Forma checkout or virtual host with its own `config.php` (`$cfg['db_name'] = '<db>_seedtest'`), or temporarily change `db_name` in your local `config.php` (remember to change it back in step 9).
4. **Set the copy's Gamification tables aside (copy only, nothing dropped).** Rename every `learning_gamification_*` table in `<db>_seedtest`:
   - MySQL / MariaDB:
     ```sql
     SELECT CONCAT('RENAME TABLE `', table_name, '` TO `seedtest_old_', SUBSTRING(table_name, 23), '`;')
     FROM information_schema.tables
     WHERE table_schema = '<db>_seedtest' AND table_name LIKE 'learning\_gamification\_%';
     ```
   - SQL Server:
     ```sql
     SELECT 'EXEC sp_rename ''' + name + ''', ''seedtest_old_' + SUBSTRING(name, 23, 200) + ''';'
     FROM sys.tables
     WHERE name LIKE 'learning[_]gamification[_]%';
     ```

   Review the generated statements, then run them against the copy. Confirm the check command reports no `learning_gamification_*` tables:
   ```
   php plugins/Gamification/tools/schema.php check
   ```
5. **Plugin Manager (test instance).** The copied `core_plugin` row still says "installed": **Uninstall** Gamification, then **Install** it. With no Gamification tables, this is a genuinely fresh install.
6. **Verify the configuration:**
   - Rules: 7, of which 1 disabled.
   - Levels: 8.
   - Badges: 13. Achievement-earned ones read *Earned by unlocking "…"*.
   - Achievements: 11.
   - Challenges: 4, all **Disabled**.
   - Settings: unchanged defaults, expiry 48 h.
   - Everything matches §14.
7. **Verify that nothing was fabricated.** These must all return 0 in the copy:
   ```sql
   SELECT COUNT(*) FROM learning_gamification_xp_ledger;
   SELECT COUNT(*) FROM learning_gamification_user_badges;
   SELECT COUNT(*) FROM learning_gamification_user_achievements;
   SELECT COUNT(*) FROM learning_gamification_challenge_participants;
   SELECT COUNT(*) FROM learning_gamification_streak_log;
   SELECT COUNT(*) FROM learning_gamification_notifications;
   ```
8. **Learner experience.**
   1. As a learner, complete a learning object and a course.
   2. Run `php plugins/Gamification/tools/process-events.php run`.
   3. Check: R3 / R2 XP, A1 + B1 First Steps, toasts on My Courses.
   4. Run `php plugins/Gamification/tools/defaults.php status --tenant=enterprise` to see the `done:1:<utc>` marker.
   5. **Existing installation instead of a fresh one?** If the database already had Gamification tables (an earlier installation, or a reinstall over preserved data), the install creates nothing by design. Use the explicit initialisation in §19.9 (`preview --allow-activity`, then `seed --allow-activity --confirm`) instead of renaming tables.
9. **Reinstall check (optional).** Uninstall, then install again in the test instance: the preserved data is kept, **nothing is seeded again**, and the counts stay as in step 6.
10. **Return to normal.** Point `config.php` back at your original database (if you changed it). The copy can be kept or dropped; your original database was never touched. To undo step 4 inside the copy, rename the `seedtest_old_*` tables back.

---

## 19. Phase B — as implemented (2026-10-19)

**Status:** implemented and verified on MySQL 8.0, MariaDB 10.11 and SQL Server 2022, plus an isolated real-Forma clone. **Not committed.**

### 19.1 Components

| File | Role |
|---|---|
| `src/Install/DefaultCatalogue.php` | The approved catalogue as data (`VERSION = '1'`). Stable keys: R1–R7, L6–L8 (plus `BASE_LADDER`, the five `schema.sql` levels), B1–B13, A1–A11, C1–C4. |
| `src/Install/DefaultDataSeeder.php` | Seeds **one** scope (the `Db`'s tenant) when, and only when, its marker is pending: claim, guard, insert, done — in one transaction. |
| `src/Repositories/DefaultsMarkerRepository.php` | The `_defaults_seed` settings row: `get()`, `createPending()`, compare-and-set, and `pendingScopes()` (the worker's only cross-tenant read). |
| `src/Install/DefaultsBootstrap.php` | Entry points: `onFirstInstallation()`, `completeEnterprise()`, `processPending()` (worker) and `status()` (admin pages). |
| `src/Install/TenantDefaultsListener.php` + `Event.php` | `core.tenant.created`: writes the new tenant's `pending` marker only. |
| `src/Install/DefaultsCommand.php` + `tools/defaults.php` | The manual CLI (R2 / R3). |
| `src/Install/SchemaInstaller.php` | New `isFirstInstallation()`. |
| `Plugin.php` | `install()` and `activate()` wiring; `update()` unchanged. |
| `tools/process-events.php` | `run` processes pending markers before the outbox. |
| Admin status | `gmf_defaults_notice()` on Overview and Settings. |
| R4 extensions | `ChallengeRepository::insert(..., $status)` (`active` or `disabled`; nullable actor), `AchievementRepository::badgeLinks()`, `BadgeCatalogService::criteriaText()`. |

### 19.2 Marker `_defaults_seed` (one settings row per scope)

| Value | Meaning | Who moves it on |
|---|---|---|
| *(no row)* | Never owed. A missing marker **never** authorizes seeding. | Only the three writers below can create one. |
| `pending` / `pending:<n>` | Owed. `n` earlier attempts failed and were rolled back. | The seeder, by claiming it. |
| `seeding:<token>` | Claimed inside the seeding transaction. It is never visible as committed: it commits together with `done` or rolls back to `pending`. | — |
| `done:1:<utc>` | Created (catalogue version 1). | Final. |
| `skipped:populated:<utc>` | The scope already held data when the seed ran; nothing was created. | Final. |
| `failed:5:<utc>` | Five rolled-back attempts. No automatic retry. | `tools/defaults.php retry --confirm`. |

Every change is a compare-and-set (`UPDATE … WHERE setting_value = :expected`, exactly one affected row). A runner that loses the race does nothing.

**Pending markers are written only by:**
1. `Plugin::install()` on a first installation (Enterprise, `tenant_id NULL`);
2. `TenantDefaultsListener` (the new tenant's own id, inside core's transaction);
3. `tools/defaults.php seed --confirm` (an explicit scope with no data at all).

Architecture tests (`DefaultsLifecycleArchitectureTest`) pin these entry points.

### 19.3 Integration points

- **Fresh installation (Enterprise).**
  1. `Plugin::install()` calls `SchemaInstaller::isFirstInstallation()` **before** `applySchema()`. It is true only when:
     - no Gamification table exists; or
     - the schema was never verified **and** the tables hold nothing but the `schema.sql` defaults (an interrupted first install).

     Any error counts as "not first".
  2. After a successful schema run: `DefaultsBootstrap::onFirstInstallation()` writes the Enterprise `pending` marker and seeds.
  3. Not first: `completeEnterprise()`, which only finishes an already-pending marker.
  4. A seeding failure never fails the installation. It is reported through `Forma::addError` and the server log, and the worker retries.
- **New Cloud tenant.**
  - Core flow: `TenantHelper::createTenant()` (admin UI `HomepageAdmController` and REST `api.tenant.php` → `createTenantViaApi()`) begins a `TransactionManager` transaction and raises `core.tenant.created` before the commit.
  - The listener:
    1. validates the id (a positive int, never 0);
    2. checks the schema is ready (`SchemaGuard::readyForLms()`);
    3. refuses a tenant that already has any Gamification row;
    4. INSERTs `pending` on the shared connection, with no transaction of its own.

    It never throws.
  - The marker commits or rolls back with the tenant.
  - The event worker seeds it in the tenant's own scope.
- **Event worker.** `process-events.php run` calls `DefaultsBootstrap::processPending()` (at most 50 scopes per run), each scope in its own `TenantScope` and transaction.
  - Learner and admin page requests **never** seed.
  - The admin Overview and Settings pages only read `status()`.
- **Plugin::activate()** completes a pending Enterprise marker (for example, after an install whose seed was deferred). **Plugin::update()** never touches the defaults.

### 19.4 Transaction and concurrency design

1. `run()` returns immediately unless the marker is pending. It defers (`deferred`) if a foreign transaction is open on the connection, because `Db::transaction()` refuses to nest.
2. One plugin transaction per scope (MySQL / MariaDB at READ COMMITTED; SQL Server through the driver's transaction), with these steps:
   1. CAS `pending[:n]` → `seeding:<token>`. Under concurrency the second runner blocks on the row lock, then matches zero rows and returns `busy`.
   2. Re-check that the scope holds no data (`POPULATED_TABLES`, and a level ladder other than the untouched 5-level default). If it does: `skipped:populated`, nothing inserted.
   3. Insert levels (the full default ladder if the scope has none, then L6–L8), badges, rules (R7 inactive), achievements (badge and level ids resolved inside the tenant) and challenges (`disabled`, dated from today in the LMS timezone).
      - Every record passes the matching `*CatalogService::validate()` and goes through its repository with a system (NULL) actor.
      - Every record gets an audit row with reason "Default configuration".
   4. CAS `seeding:<token>` → `done:1:<utc>`. The catalogue and the completion marker commit together.
3. **Any exception rolls back everything.** The attempt is then recorded by CAS: `pending:<n>`, or `failed:5:<utc>` at the fifth. The log line names the scope and the exception class, plus a message capped at 300 characters, with no data values.
4. **A process killed mid-seed:** the server rolls the open transaction back. The marker is still `pending`, uncounted, and the next worker pass completes it (tested by SIGKILL after 20 records).

### 19.5 CLI — `php plugins/Gamification/tools/defaults.php`

```
status  --tenant=<id>|enterprise              # marker, attempts, which tables hold data
preview --tenant=<id>|enterprise              # dry run (alias --dry-run): every record "seed" would create, and eligibility
seed    --tenant=<id>|enterprise --confirm    # create the defaults for ONE scope that holds no Gamification data
retry   --tenant=<id>|enterprise --confirm    # after failed:<n> / pending:<n>: reset the count and seed (alias --retry)
```

- **Scope.** `--tenant` is mandatory. A tenant id is accepted only on a Cloud instance and only for a provisioned tenant (`TenantScope::forCommandLine`). It runs on the command line only.
- **Strict emptiness.** Refused (exit 3) if the scope has any row in the catalogue, reward or learner-activity tables (`POPULATED_TABLES` + `STRICT_TABLES`), or a non-default level ladder. Settings and the untouched 5-level ladder are allowed.
- **Confirmation.** Without `--confirm`, nothing changes (exit 3).
- **Idempotent.** `seed` on a `done` scope reports `already_done` (exit 0).
- **Marker states.** `seed` refuses `failed`, `skipped`, `seeding`, retried-`pending` and unknown markers, each with the reason. A missing marker is created as `pending` and seeded through the same path.
- **Exit codes:** 0 ok, 1 failed, 2 usage, 3 refused. Output is JSON lines.
- **Safety.** Nothing is ever deleted, truncated, overwritten or reset.

### 19.6 Installed catalogue (verified, every field)

| Kind | Count | Notes |
|---|---|---|
| XP rules | 7 (6 active) | Daily Sign-In 5, Course Completed 100, Learning Object Completed 10, Course Test Passed 50, Perfect Course Test 25 (`score gte 100`), Certificate Earned 75 (repeatable), Competency Earned 50 (**disabled**). |
| Levels | 8 | Beginner 0 / sprout, Explorer 500 / compass, Achiever 1,500 / target, Expert 3,500 / award, Master 7,500 / crown, **Mentor 12,000 / graduation-cap (green), Champion 18,000 / medal (cyan), Luminary 25,000 / sparkles (pink)**. On Enterprise, levels 1–5 come from `schema.sql`; 3 are inserted. |
| Badges | 13 | Icons: footprints, book-check, library, layers, clipboard-check, target, badge-check, flame, zap, star (achievement-earned, 0 XP); users (100 XP, max 5), shield-check (100 XP, max 1), gem (250 XP, max 3) (manual). Criteria type `manual`; achievement-linked ones read *Earned by unlocking "…"*. |
| Achievements | 11 | Icons: book-open, book-check, library, layers, clipboard-check, target, badge-check, flame, calendar-check, trending-up, award. Rising Star targets the scope's own Achiever level. |
| Challenges | 4 (all **disabled**) | Monthly Course Sprint 30 d, Seven-Day Learning Streak 30 d, Assessment Excellence 60 d, First to Certify 30 d (10 winners). |
| Settings | 26 | **Not inserted by the seeder (by design).** `SettingsService::initialise()` inserts every missing key with its `SettingsSchema` default on the scope's first settings read: idempotent, race-safe, unique per (tenant, key). Verified after a fresh install and for a new tenant: all 26 with their defaults (notification expiry 48 h), editable and persisted, isolated per tenant, no duplicates. |
| Audit rows | one per inserted record | Reason "Default configuration". |
| Learner data | **none** | No ledger, state, grant, unlock, participation, progress, streak, notification, event, outbox or processed row. |

### 19.7 Differences from the plan in §16

- **No seeding from controllers' `init()`.** Approved requirement: no heavy seeding on page requests. The worker, `install()` and `activate()` complete pending markers; pages show the status only.
- **Marker CAS** lives in a dedicated `DefaultsMarkerRepository`, not in `SettingsRepository`, to keep its single cross-tenant read reviewable by `TenantJoinArchitectureTest`.
- **CLI scope syntax** is `--tenant=enterprise` rather than `--enterprise` (matching the other tools). `--retry` and `--dry-run` are accepted as aliases.
- **The automatic path's populated guard** ignores activity tables a brand-new tenant can legitimately have before its seed (event log, streak days, learner state, notifications). The listener and the CLI refuse those too.

### 19.8 Verification

- **Integration (`DefaultSeederIntegrationTestCase`, 17 tests per engine; MySQL, MariaDB, SQL Server):** covers the following.
  - Fresh install, then reinstall, update and activate never seed again.
  - Interrupted install.
  - New tenant marked in core's transaction and seeded by the worker; rolled-back tenant leaves no marker; invalid ids are ignored.
  - Existing tenants without a marker are never seeded.
  - Failure rollback and 5-failure stop, then CLI retry.
  - Transient retry.
  - 4 concurrent workers seed once.
  - SIGKILL mid-seed, then recovery.
  - One unusable scope (a corrupt tenant-0 marker) does not stop the worker pass.
  - All 26 settings are available, editable, persisted and isolated after a fresh install and for a new tenant. A tenant whose settings were used before the worker ran is still seeded, and the admin's value is kept.
  - A populated pending scope is skipped.
  - Manual command rules.
  - The exact catalogue.
  - Seeded rules and achievements fire; disabled challenges stay inert.
  - Enterprise / tenant isolation.
- **Architecture:** `DefaultsLifecycleArchitectureTest`, plus updates to the LMS-integration, rule and tenant-join tests.
- **Final full matrix (final source tree):**
  - MySQL 8.0: 1,475 tests, 19,136 assertions, 556 skipped (the SQL Server-only tests);
  - MariaDB 10.11: 534 tests, 9,688 assertions, 12 skipped;
  - SQL Server 2022: 534 tests, 7,983 assertions, 14 skipped;
  - 0 failures, 0 errors, exit 0.
- **Mutation tests:** 17 mutants, 15 killed. The 2 survivors are equivalent, each held by a second guard:
  - an ignored lost claim is still stopped by the row lock, the populated re-check and the final `claimed()` compare-and-set, which rolls back;
  - tenant 0 passing the listener's range check is rejected by `TenantScope::forTenant()`, and the listener writes nothing.
- **Worker robustness:** a scope that cannot even start is logged and left pending while the other scopes go on. A failing defaults pass never blocks outbox processing.
- **Real Forma (isolated clones, since removed):**
  - An upgrade from the earlier installed version (including its schema upgrade), deactivate / activate, worker passes, and uninstall + install over preserved data created **no** marker and changed no catalogue row. The CLI refused to seed (exit 3).
  - On a clone with the Gamification tables removed, Plugin Manager **install** seeded Enterprise exactly (7 / 8 / 13 / 11 / 4, 38 audit rows, no learner rows, no tenant or 0 rows). The admin pages showed the achievement-linked badge texts and, for simulated `failed` / `pending` markers, the status callouts.
  - `forma_real` is unchanged.

### 19.9 Existing installations: explicit initialisation (`--allow-activity`, 2026-10-19)

**Why it exists.** Only a first installation seeds automatically. An installation that predates the seeder, was updated, or was reinstalled over its preserved tables keeps its marker-less state: the schema was already verified, so it is not a first installation. Such a scope often has no catalogue at all, but already records harmless activity, for example the administrator's sign-in (event log, zero-XP learner state, streak days). The plain `seed` command refuses any activity, so it can never initialise that scope. A local reinstall over an earlier, pre-seeder installation reproduces this exactly: 0 rules, the 5 `schema.sql` levels, 0 badges / achievements / challenges, and one login event with "No active rule".

**Fresh installation versus existing installation.**

| | Fresh installation | Existing installation |
|---|---|---|
| Detected by | `SchemaInstaller::isFirstInstallation()` | Everything else (verified schema, preserved data, an update) |
| Defaults | Seeded automatically at install | **Never automatically.** Only by an administrator: `seed --allow-activity --confirm` |
| Worker | Completes a pending marker | Never involved: the explicit run never leaves a `pending` marker |

**Commands** (from the LMS root; `--tenant` is mandatory):
```
php plugins/Gamification/tools/defaults.php status  --tenant=enterprise
php plugins/Gamification/tools/defaults.php preview --tenant=enterprise --allow-activity
php plugins/Gamification/tools/defaults.php seed    --tenant=enterprise --allow-activity --confirm
php plugins/Gamification/tools/defaults.php retry   --tenant=enterprise --allow-activity --confirm   # after a failed:<n>
```
- `preview` changes nothing. It reports:
  - `eligible` and `reason`;
  - every blocker;
  - `preserved_activity`, the rows kept unchanged;
  - `would_create`, every record.
- Without `--confirm`, nothing changes (exit 3).
- Exit codes: 0 created or already done, 1 failed, 2 usage, 3 refused.
- A Cloud tenant uses `--tenant=<id>`.

**Eligibility.** `DefaultDataSeeder::activityBlockers()` classifies every table in `CanonicalSchema`. It is checked by the command, then again inside the seeding transaction.

| Table(s) | Allowed |
|---|---|
| rules, badges, achievements, challenges, challenge_participants, challenge_progress, quizzes, quiz_questions/options/attempts/answers, polls, poll_options/responses/response_options, xp_ledger, user_badges, user_achievements, notifications, and any table not listed here | **No row at all** |
| levels | None, or exactly the 5 default levels: names, thresholds and order unchanged, active, not archived, never edited (`updated_at`/`updated_by` NULL), no image |
| user_state | Only learners with 0 XP total and 0 XP earned, and no level or the 0-XP level. Streak counters are kept. |
| event_log | Rows whose result is not `rewarded` |
| event_outbox | Only `processed` rows. A `pending`, `processing` or `failed` event could still be processed, or retried with `retry-failed`, under the new rules, so it **blocks** until handled (see "Before you run it"). |
| leaderboard_cache | Rows with 0 XP |
| processed_events, streak_log, audit_log, settings | Kept. A processed-event record is reward-free when the ledger and every grant table are empty, which is required above. |

The marker must be absent, `pending` (0 attempts) for `seed`, or `failed:<n>` / `pending:<n>` for `retry`. `done`, `seeding`, `skipped` and unknown values are refused, by the command and by the seeder itself. For example, a scope whose catalogue an administrator deleted after initialisation is never seeded again.

**Historical activity protection.**
- The run only inserts the catalogue (levels 6–8 on top of the untouched ladder, or all 8 levels when there are none) and its audit rows.
- Nothing in the history tables is read for rewards, updated or deleted. Tests compare every column of every history row before and after.
- No ledger entry, grant, unlock, participation or notification is created. Balances are unchanged.
- Processed events are not replayed. Events not yet processed must be handled first, against the empty catalogue, so they can never be rewarded retroactively.
- The reward engine is unchanged.

**Transactions and recovery.**
- One transaction: the marker is claimed (inserted as `seeding:<token>`, or compare-and-set), the eligibility is re-checked, the catalogue is inserted, and the marker becomes `done:1:<utc>`.
- Concurrent administrators: exactly one creates the catalogue; the others get `busy`, `refused` or `already_done`.
- A failure rolls everything back and records `failed:<n>:<utc>`, which the worker never touches; recover with `retry --allow-activity --confirm`. A killed process leaves no marker at all.
- The installer, `update()`, the tenant listener and the worker never use this path (`DefaultsLifecycleArchitectureTest`).

**Before you run it.**
1. Back up the database.
2. Run `status` and `preview --allow-activity`.
3. If `event_outbox` blocks, run the worker first (`php plugins/Gamification/tools/process-events.php run`). Failed events: `process-events.php retry-failed` then `run`. All of them are processed against the empty catalogue and earn nothing.
4. If anything else blocks, the scope is not an uninitialised installation. Nothing is done; the administrator configures it manually.
5. Run `seed --tenant=... --allow-activity --confirm`.
6. Verify: 7 rules (6 active), 8 levels, 13 badges, 11 achievements, 4 disabled challenges, and the 26 settings. The ledger, grants and notifications are unchanged.

**After initialisation.**
- Rules apply to new events only.
- Achievements count **trusted history** by design (M7: Forma's persisted completions, streak day records). When a learner next produces an event, achievements whose target their real past accomplishments already meet unlock, with their approved XP and badges. The same applies to a fresh installation on an LMS that already has learner history. This is not fabricated data, but on a database with real learning history the first events after initialisation can pay achievement rewards for past accomplishments. On a database with only an administrator sign-in, nothing qualifies.

**Verification.**
- Seven integration tests on MySQL 8.0, MariaDB 10.11 and SQL Server 2022 (24 tests per engine in the seeder suite), covering:
  - admin login only;
  - harmless zero-XP activity (kept, every column identical);
  - pending and failed historical events (blocked, then processed with no reward, never replayed);
  - refusal for each catalogue, reward, XP, notification or rewarded-event row, and for a renamed, edited or extended ladder;
  - completed, running, skipped and unknown markers, both at the command and at the seeder;
  - retry of `failed` / `pending:n`;
  - 4 concurrent administrators;
  - injected failure (rolled back, `failed:1`, never resumed by the worker, retried);
  - a process killed mid-run;
  - per-scope isolation;
  - a new sign-in after initialisation earning only the new Daily Sign-In.
- Architecture: the explicit path is reachable only from `tools/defaults.php`.
- Mutation tests: 12 mutants, 11 killed. The survivor (an ignored lost claim) is equivalent: the final compare-and-set to `done` fails and rolls back.

---

## 20. Historical completion protection (2026-10-19, implemented; not committed)

**Problem.** Every Forma completion event was time-stamped with when the plugin observed it. When Forma reported an old completion again, a rule, achievement or challenge that did not exist when it originally happened paid as if it were new:
- a learner re-opening a completed learning object;
- a re-saved enrolment;
- a re-issued certificate.

This applied to existing installations initialised with `--allow-activity`, to fresh installations on an LMS that already holds history, and to new Cloud tenants.

### 20.1 Eligibility

| A rule or achievement… | …with an activity whose original completion time is | Result |
|---|---|---|
| `active_since` **NULL** (legacy: existed before this protection) | anything, including unknown | Eligible: unchanged legacy behaviour |
| `active_since` set | ≥ `active_since` | Eligible |
| `active_since` set | < `active_since` | **Not eligible**: logged "completed …, before this rule became active" |
| `active_since` set | unknown | **Not eligible (fail closed)**: logged "the original completion time is unknown" |

- **Rules.** `RuleEngine` checks this after the conditions match and **before** frequency, limits, cooldown and idempotency, which are unchanged. A rejected activity is recorded as `skipped` with the reason in the event log, writes no processed-event record, and is rejected again on every replay.
- **Achievements.** Only activity completed on or after the achievement's `active_since` counts (§20.3).
- **Challenges.** The original completion time must lie inside the challenge window (start to end), in addition to the existing checks on observation time and status. An unknown original time is not counted. For sign-ins, quizzes and polls the original time is the event's own time, so their semantics are unchanged.
- **No learner data in the reasons.** They contain times only. The event log row is the administrator's explanation.

### 20.2 Activation semantics (`rules.active_since`, `achievements.active_since`, UTC)

| Action | Effect |
|---|---|
| Created enabled | `active_since` = now |
| Created disabled | NULL until enabled |
| Enabled (from disabled) | `active_since` = now (**reset**: completions made while it was off are never rewarded later) |
| Enabled while already enabled | Unchanged |
| Edited without a status change | Unchanged |
| Achievement edited and switched on in the same save | `active_since` = now |
| Disabled | Unchanged (ignored while disabled) |
| Default seeding (fresh install, new Cloud tenant, `--allow-activity`) | Every enabled seeded rule and achievement gets the seeding time, per scope. The disabled Competency rule (R7) waits for its enabling. |
| Upgrade from an earlier version | Every existing rule and achievement stays **NULL** (legacy) |

There is no global timestamp: each rule and achievement has its own. Nothing is inferred from `created_at`, `updated_at` or the audit log.

### 20.3 Original completion time by event type (`event_outbox.completed_at`)

| Event | Source (LMS local time → UTC) | Notes |
|---|---|---|
| `lo.completed` | `learning_commontrack.first_complete` | Written once by Forma at the **first** completion (`Track_Object::_setCourseCompleted`, the SCORM runtime), *after* the status event. The adapter reads the track while Forma raises the status event: **neither** `first_complete` nor `last_complete` means Forma is recording the first completion now, so it is emitted completed now. A track with `first_complete` (a re-open or re-save) carries that original time. `first_complete` empty while `last_complete` is set (older Forma data) means unknown. `last_complete` is **never** used as the time. Forma's status-less first-completion record is not used (see §20.7, idTrack mix-up). |
| `course.completed` | `learning_courseuser.date_complete` | Every Forma completion path ends with an event raised after `date_complete` is written. A first event without a date counts as unknown. |
| `test.completed` / `test.passed` | `learning_testtrack.date_end_attempt` of that attempt | A later correction keeps the attempt's own time. |
| `certificate.earned` | `on_date` of the course or aggregated assignment | A re-issue with a new date is a new issuance. |
| `competency.earned` | `learning_competence_user.last_assign_date` | Only the latest assignment is stored, so a genuine re-assignment counts as new. |
| `course.enrolled` | `learning_courseuser.date_inscr` | |
| `user.login` | `core_user.lastenter` (the sign-in) | |
| Quiz, poll and challenge events | The event's own time | Gamification records them when they happen. |

Forma's database drivers set the connection timezone to PHP's, so `NOW()` and `date()` values agree and are read in the LMS timezone. `occurred_at` (observation) and `completed_at` (original) stay separate. Streak days, "earned at" and frequency periods keep using the observation time.

**Achievement sources counted from `active_since`:**

| Source | Column |
|---|---|
| Courses | `date_complete` |
| Learning objects | `first_complete`, plus the completion that prompted the evaluation while Forma has not written its `first_complete` yet |
| Course tests | the attempt's `date_end_attempt` |
| Gamification quizzes and polls | `submitted_at` |
| Certificates | `on_date` |
| Badges | `awarded_at` |
| Streak days | from the activation day |

A source without a time is not counted. `level_reached` and `xp_earned` are states derived from rewards, which the rules' own cutoff protects; they are read as before.

### 20.4 Tenant behaviour

- Each scope's rules and achievements carry their own activation.
- A new Cloud tenant's defaults are activated when the worker seeds them. Enterprise and other tenants are untouched. The Enterprise scope keeps `tenant_id NULL`.
- The opt-in, the CLI and the admin action act on the request's or command's own scope only.

### 20.5 Existing rules and achievements (compatibility)

- After the upgrade they stay legacy (NULL) and **behave exactly as before** until an administrator opts them in.
- **Settings page:** the "Historical completion protection" card lists the active legacy items. "Turn on protection" requires an explicit confirmation and passes the guard: POST, manage permission, CSRF. It sets `active_since` to now for each, audited per item (`rule.historical_protection` / `achievement.historical_protection`).
- **CLI:**
  ```
  php plugins/Gamification/tools/historical-protection.php preview --tenant=<id>|enterprise
  php plugins/Gamification/tools/historical-protection.php apply --tenant=<id>|enterprise [--rules|--achievements] --confirm
  ```
  Without `--confirm` it refuses (exit 3).
- **What the opt-in leaves alone.** Disabled legacy items are left as they are; enabling one activates it anyway. Nothing earned (ledger, balances, badges, unlocks) is changed, revoked or recalculated, and running it twice changes nothing.

### 20.6 Database migration

- **New columns:** `rules.active_since DATETIME NULL`, `achievements.active_since DATETIME NULL` and `event_outbox.completed_at DATETIME NULL` (MySQL / MariaDB `DATETIME`, SQL Server `datetime`).
- **How they're added.** Additive and guarded, through the existing installer (`ADDED_COLUMNS` in `tools/gen-schema.py`). An upgrade adds them only if missing, keeps every row (legacy rules and achievements NULL, queued events "unknown"), and is a no-op when re-run.
- **Rollback.** The previous release's code ignores the columns, and the installer's verify only reports missing objects. Rolling back the code needs no schema change.
- **Tested:** upgrade from the seeder release fixture (`tests/Schema/fixtures/sd`) on MySQL, MariaDB and SQL Server.

### 20.7 Limitations and administrator guidance

- **Unknown is never guessed.** A completion whose time Forma did not store earns nothing from a protected rule. The event log says so ("the original completion time is unknown").
- **Learning-object tracks with no completion dates.** Some tracks were completed under very old Forma versions that never stored `first_complete` / `last_complete`. Nothing persisted tells their re-opening apart from a genuine first completion (the earlier status is overwritten before any event, and Forma's `old_data` status is not reliable). The plugin treats it as a first completion, now, as Forma itself does. Tracks with a `last_complete` but no `first_complete` are not affected: they count as unknown and earn nothing.
- **Forma idTrack mix-up (Forma core defect, not patched).** `Track_Object::_setCourseCompleted` reads and writes the completion dates `WHERE idTrack = …` without the object type. Track ids are only unique per object type (links, tests, SCORM… each have their own sequence), so tracks of different types, usually different learners', share ids. When one of them completes, Forma reads the other track's dates and moves `last_complete` on every track with that id. Found on a real Forma clone: a learner's first link completion shared idTrack 3 with another learner's passed test.
  - **Handled:** a genuine first completion is emitted from the status event, never from Forma's dates record, so it is rewarded once. An activated achievement counts it in that same evaluation, even though Forma never writes its `first_complete`.
  - **Remaining:** that track still has no `first_complete`, so a later re-count of an activated learning-object achievement (prompted by another event) leaves it out. Progress toward a larger threshold can be one lower; it never over-counts.
  - **Remaining:** dates Forma copied onto another learner's **not-yet-completed** track that shares the id make that learner's later genuine completion look historical (copied `first_complete`) or unknown (copied `last_complete` only). It earns nothing from protected rules: the protection fails closed rather than guessing.
  - **Fix belongs in Forma core:** add `AND objectType = …` to the SELECT and UPDATE in `_setCourseCompleted`. It was not changed here, because Forma core is out of scope.
- **Course tests.** `learning_testtrack` keeps one row per learner and test, so an achievement counts a passed test by its latest attempt's end.
- **Competencies.** A re-assignment updates `last_assign_date` and counts as new.
- **Existing installations with active rules** keep paying for history until opted in. Review the Settings card or `preview`, then opt in.
- **Tests only.** The behaviour suites pin new activations to 2000-01-01 (`ActivationCutoff::useClock`, the test bootstrap) because they replay fixed historical dates. Production never calls it (architecture test).

### 20.8 Verification

- `HistoricalProtectionIntegrationTestCase`, 19 tests per engine on MySQL, MariaDB and SQL Server, through the production pipeline. It covers:
  - historical learning objects re-opened;
  - genuine first completions (from the status event, completed now), including Forma's idTrack mix-up as seen on a real Forma clone;
  - legacy tracks without `first_complete` (re-opened: unknown, nothing; with neither date: the documented limitation);
  - concurrent opt-ins by two administrators (compare-and-set: one activation and one audit row per item);
  - historical and new course completions and certificates;
  - rule and achievement creation, disabling, re-enabling and editing;
  - achievements counting only post-activation activity (courses, learning objects, certificates, tests, streaks);
  - legacy items and the audited opt-in (nothing earned changes);
  - the admin action's guard (manage permission, CSRF, POST, confirmation);
  - missing or unreliable timestamps (fail closed, explained, no learner data in the reason);
  - challenge windows;
  - delayed processing;
  - concurrent and replayed deliveries;
  - fresh Enterprise installation;
  - new Cloud tenant with other tenants and Enterprise untouched;
  - `--allow-activity` initialisation.
- `HistoricalProtectionArchitectureTest`: every adapter states the original time; the cutoff runs before frequency; activation and opt-in entry points; the test clock is test-only.
- The schema upgrade test, plus updated fixtures in existing suites, so their Forma rows carry the completion dates Forma persists.
