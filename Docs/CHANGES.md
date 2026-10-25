# Tangerine365 change log (for the developer)

One entry for every change made to the platform, **newest first**. It says what changed, where in the code, what changed in the database, which audit-log events it writes, which texts it adds to Language management, and what must be done when it goes live. The LMS's own `changelog.txt` is Forma's release history and is not touched.

**Rule: every task adds its entry here in the same commit.** An entry has: *What*, *Where* (files), *Database*, *Audit log*, *Texts*, *Go-live* (steps on the live server), *Tested* (and what could not be tested).

Related documents: `plugins/KnowledgeAssistant/AUDIT.md` (every audit event type of the AI plugins, checked by a test), `plugins/KnowledgeAssistant/PRIVACY.md`, the README of each plugin.

---

## 2026-10-25

### LinkedIn sharing and public certificate verification (6a61a0dea)
- **What.** Each certificate in *My certificates* has three new buttons: *Add to LinkedIn* (LinkedIn's "Add to profile" form filled in: name, issuer, date, verification link, credential id), *Share a post*, *Copy link*. A public page checks a certificate by its code and shows the person, certificate, course, issuer and date (nothing else about the learner).
- **Where.** `appLms/lib/lib.certificate_share.php` (class `CertificateShare`), `appLms/verify.php` (public, no sign-in), `appLms/models/MycertificateLms.php` (`shareButtons()`), `.htaccess` and `web.config` (`verify.php` added to the allowed PHP files).
- **Database.** New table `learning_certificate_share` (id_user, id_course, id_certificate, random 16-hex token, created_at), created automatically on first use (`CREATE TABLE IF NOT EXISTS`, MySQL syntax). Deleting a row switches that link off.
- **Audit log.** None yet (viewing a certificate page is not recorded). Candidate: record when a learner first makes a share code.
- **Texts.** Migration `Migrations/Version20261025000001.php`: `_CERT_*` keys, module `certificate`.
- **Go-live.** Run the Migrations; add `verify.php` to the web server's allowed-PHP rules if it has its own copy (Apache `.htaccess`, IIS `web.config`, nginx config).
- **Not done / not tested.** Meta (learning path) certificates have no share buttons. Real LinkedIn acceptance of the form not tested. Opened only while signed in. No automated tests. SQL Server: the table is MySQL only.

### Payments filter and form fields in the LMS look (4ed651a69)
- **What.** Filter bar, search box and small fields of the AI Usage lists use the same height, border and focus as the rest of the page.
- **Where.** `plugins/KnowledgeAssistant/assets/knowledgeusage.css` (appended).

### Audit of failed AI chat requests; AI SCORM course planner in the new layout (5e3a14851)
- **What.** A failed or refused question, practice quiz or summary of the course help, and of the Knowledge Assistant, is recorded. The planner page of an *AI SCORM course* follows the new design (two cards, three steps, character counter).
- **Where.** `KnowledgecourseLmsController::audit()`, `KnowledgeassistantLmsController::auditAsk()`, `AiAudit::failed()`; `plugins/CourseCreator/Features/appLms/admin/views/coursecreator/show.php`, `assets/coursecreator.css`.
- **Audit log.** New: `course_help.request_failed`, `knowledge_assistant.request_failed` (feature, reason code, course; never the words). Successful questions are deliberately not logged (see `AUDIT.md`, "Not recorded, on purpose"). `tests/core/aicore.php` now also scans the prefixes `course_help` and `knowledge_assistant`.
- **Also fixed.** When the AI failed while planning a SCORM course the learner was sent to the course's AI-help (test) page; `CoursecreatorAlmsController::failedAt()` keeps them on the planner.
- **Texts.** New strings of the planner, through `php plugins/KnowledgeAssistant/tests/texts.php --write`.

### AI token top-ups (241390820)
- **What.** Clients (tenants) get a read-only *AI Usage* page with a "Bought tokens left" tile, a warning from 70%, a list of their top-ups and a buy form: pay online with Paystack (instant, verified on the server) or request a bank transfer / purchase order (pending until the super admin marks it paid). The super admin gets two new tabs in *Settings > AI Usage and Limits*: **Token prices** (bundles, bank transfer details) and **Payments** (filter, search, mark paid with bank reference, turn down, check Paystack). Bought tokens carry over and are used only above the monthly allowance; when the allowance and the bought tokens are used up, AI features stop until a top-up or the next month.
- **Where.** `plugins/KnowledgeAssistant/`: `src/Core/Topup/` (`TokenTiers`, `TokenCredit`, `Topups`, `PaystackGateway`, `TenantAdmins`, `TopupNotifier`), `src/Core/Limit/AllowanceNotifier.php` (alerts at 70, 80, 90, 100%), `src/Core/Usage/UsageMeter.php` (credit spending and blocking), `src/Core/Usage/UsageAccess.php` (`clientAllowed`, `clientTenant`), `Features/appCore/controllers/KnowledgeaccountAdmController.php` (new page, actions `show`, `buy`, `confirm`, `check`, `cancel`), `KnowledgeusageAdmController.php` (actions `savetier`, `deletetier`, `savetransfer`, `markpaid`, `rejecttopup`, `checkpaystack`), views `knowledgeusage/_topup.php`, `_prices.php`, `_payments.php`, `knowledgeaccount/show.php`, tab "AI Usage" in `knowledgeassistant/_tabs.php`, `assets/knowledgeaccount.js`, `assets/knowledgeusage.css`.
- **Database.** New tables `aicore_token_tiers`, `aicore_topups`, `aicore_token_credit` (tenant 0 = platform) in `db/mysqli` and `db/mssql` (`install.sql`, `update.sql`, `uninstall.sql`). New setting `knowledgeassistant_transfer_details`. New request `adm/knowledgeaccount` (registered by the plugin's Update).
- **Audit log.** New: `aicore.topup_requested`, `aicore.topup_paid`, `aicore.topup_rejected`, `aicore.tier_saved`, `aicore.transfer_details_changed`; `aicore.allowance_warning` now also at 70 and 90%. All listed in `AUDIT.md`.
- **Security notes.** The price always comes from the bundle on the server. A Paystack payment is accepted only if the server verifies reference, amount and currency with Paystack. Tokens are added once (`UPDATE … WHERE status='pending'`). All POSTs carry the LMS signature and the page token. The page of a client is limited to the tenant's own administrators; the super admin can look with `&tenant=N` (read only).
- **Go-live.** Plugin Manager > Knowledge AI Assistant > Update (creates the tables, setting and request). Paystack keys and currency are the ones already set in the Multitenancy payment settings (`core_subscription_payment_settings`). Set bank details in *Token prices*.
- **Tested.** `tests/topup/topup.php` (41 checks), `tests/core/aicore.php`, texts check, Admin Insights (173). **Not tested:** a real Paystack payment, a real tenant login (the local site has none), e-mail delivery.

### "Courses about to expire" report; usage page tweaks (241390820)
- **What.** Admin Insights report of courses that expire in the next 30 days (and a clear message when there are none). Usage page: strip layout and text fixes.
- **Where.** `plugins/AdminInsights/src/Report/{Catalogue,Reports}.php`, `Features/appLms/admin/views/admininsights/show.php`, tests and translations.
- **Audit log.** Uses the existing `admin_insights.report_run`.

### AI Usage and Limits moved into Settings; Admin Insights after the Dashboard (005504312)
- **What.** *AI Usage and Limits* is a tab of *System configuration > Settings* (event `adm.setting.tabs`); its old menu entry under Contents is removed by the plugin's Update. *Admin Insights* sits right after *Dashboard* in the admin menu. Tenant list with search, sorting and 10 per page.
- **Where.** `KnowledgeAssistant/Plugin.php` (`ensureUsageMenu()`), `AdminInsights/Plugin.php` (`placeMenuAfterDashboard()`), `assets/knowledgeusage.js`.

### LMS pages in the new look (8bb3bc16c)
- **What.** Calendar, announcements, course statistics, forum and repository (13 screens) restyled, with phone layouts.
- **Where.** `appLms` views and `templates` styles of those screens.

---

## 2026-10-24

### Course assistant uses the LMS language (04386d288)
- Practice quizzes and summaries are written in the LMS's current language. Where: course help service and prompts.

### SCORM Builder: locking, resume, new question types, new player (3a88eaec2, b07496db2)
- **What.** Lock lessons in order (padlocks, burger menu, module arrows, tooltips), resume or start again, a "Conclusion" step, match-the-pairs and fill-the-blank questions in the AI test builder, editing lessons and *Update* of the item in the course, learner navigation, phone layouts, cleaner pages.
- **Where.** `plugins/CourseCreator/` (editor, player, `LessonEditor`, SCORM packager), `appLms/modules/scorm/` (`StdPlayer.js`, `player.js`), `SCORM12_Sequencing::evauatePrerequisites` rewritten (the prerequisite check was always false).
- **Audit log.** `course_creator.*` events listed in `AUDIT.md` (`item_reopened`, `scorm_exported`, `scorm_add_failed`, …).

### Knowledge AI Assistant settings and failure reasons (55df642aa)
- One settings page, tips on every field, a clear reason when an AI request fails.

### PHP and MySQL version check up to 8.5 (c7dc466c9); SCORM item points at the package organization (d5b685335)

---

## Earlier (2026-10-23 and before)
SCORM Builder in the *Create new list* of a course, the file-service mode for SCORM packages, the cloud/demo harness (Docker, Render, Railway) and the Course Creator blocks were added on 2026-10-23. See `git log` for the commits; entries from this date on are kept here.
