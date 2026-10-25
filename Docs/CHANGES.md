# Tangerine365 change log (for the developer)

One entry for every change made to the platform, **newest first**. It says what changed, where in the code, what changed in the database, which audit-log events it writes, which texts it adds to Language management, and what must be done when it goes live. The LMS's own `changelog.txt` is Forma's release history and is not touched.

**Rule: every task adds its entry here in the same commit.** An entry has: *What*, *Where* (files), *Database*, *Audit log*, *Texts*, *Go-live* (steps on the live server), *Tested* (and what could not be tested).

Related documents: `plugins/KnowledgeAssistant/AUDIT.md` (every audit event type of the AI plugins, checked by a test), `plugins/KnowledgeAssistant/PRIVACY.md`, the README of each plugin.

---

## 2026-10-25

### Language list and Learning object properties in the new look
- **What.** *Language* (the list of languages, admin): the table in a card with the light header and aligned columns, *Add* and *Import* as buttons. *Language > Translate* was checked in the browser too (my test user can open the admin pages). *Learning object management > Properties*: the tabs *Prerequisites* and *Properties* as underlined tabs, the form in a card with the label on the left and the field on the right, radio buttons in one line, the prerequisites as a clean list, Submit and Cancel as LMS buttons, and the first letter of every label in capital. It also works on a phone (one column).
- **Alignment.** The header and the body of the Language list are two tables for DataTables; they now have the same fixed column widths, padding and alignment (measured in the browser: every column starts at the same position and has the same width in both).
- **Where.** `appCore/views/lang/show.php` (wrapper classes), `appLms/modules/organization/orgprop.php` (the page is drawn inside `<div class="lop-page">`), `templates/standard/static/style_override.css` (`.lang-*`, `.lop-*`, appended).
- **Database / audit log / texts.** None.
- **Tested.** In the browser as the test user switched to the Teacher Area of the Marriage Course (the Student Area / Teacher Area menu in the course bar): both tabs, top and bottom of the form. Not tested: saving the form (the logic is unchanged), phone width, learning objects of other types (their extra fields use the same form classes).

### Certificates: no more 1970 dates; search text once; Language page headers
- **What.** *My certificates* showed **1970-01-01** in "Course completed" for a certificate without a completion date (an empty date went through `strtotime()` and `date()`). The dates of the certificate pages now go through one function, `CertificateDate::format()`, which turns an empty value, a zero date of the database (`0000-00-00 …`), a text that is not a date and anything in 1970 into nothing. The time is also in 24 hours now (the page used `h`, which showed 3 PM as 03). The date column of the meta-certificates uses the same rule in its script. The search of both certificate tables shows its text once (inside the box); the label stays for screen readers. Language > Translate: the table headers (also the copy DataTables keeps above the scrolling body) and the narrow date column get the new look; written from a screenshot, still not seen by me in the browser.
- **Where.** `appLms/lib/lib.certificate_date.php` (new), `appLms/models/MycertificateLms.php`, `appLms/views/mycertificate/show.php`, `templates/standard/static/style_override.css`, `tests/certificate_date_test.php` (new).
- **Tested.** `php tests/certificate_date_test.php`: 16 checks (null, false, empty, zero dates, "not a date", 1970, 1969, 0, real dates, formats). In the browser: a certificate without a completion date shows an empty cell and "1970" appears nowhere on the page. Not tested: the Language page.
- **Database / audit log / texts.** None.

### Language management > Translate in the new look; small fixes
- **What.** The *Translate* page of Language management: the language, comparison and "only untranslated" filters in a card, a back button and the Add button in the LMS style, and the table with the light header and the same type and spacing as the other tables (15px, bold headings, regular cells, one border colour) instead of the dark green header. Written from the markup and the screenshot of the page, **not seen in the browser** (it is an admin page; the test user has no access): the first look needs a check.
- **Also.** The heading of the attempt history on the test result page now starts with a capital ("Historic table"). In *My certificates* the date no longer wraps ("2024-04-" / "25") and the sorted column and the striped rows are no longer grey.
- **Where.** `appCore/views/lang/list.html.twig` (two wrapper classes), `appLms/modules/organization/orgresults.php`, `templates/standard/static/style_override.css` (`.lang-*`, `.cert-*`, appended).
- **Database / audit log / texts.** None.
- **Not done.** The *Properties / Prerequisites* page of a learning object (orgprop.php, the page with the tabs Prerequisites and Properties) is still in the old design: it needs a teacher login to be checked in the browser.

### Test result page (Grade book, Results link) in the new look
- **What.** The page behind the *Results* icon of the Grade book has the new design: one back link, heading "Test result" with the test title, summary cards (date, score, required score, status), the attempt history in a card, and the review of the answers (each question with the learner's answer, the correct one, the points and the teacher's comment). An attempt that is not finished shows the score as *Not assigned* and the status *In progress*; before, it showed 0. Showing the review of the answers is decided by the test's own settings (*Show all the answers inserted by user*, *Show correct answers*; in the test's properties, "show results" step).
- **Where.** `appLms/modules/organization/orgresults.php` (`getCompilationTable()`), `templates/standard/static/style_override.css` (`.tr-*`, appended).
- **Database / audit log.** None in the code. Local test data only: the attempt 2261 of the admin on test 1346 ("Test: Marriage Course") was completed with 10 answers and two history rows, and that test got `show_doanswer = 1`, `show_solution = 1`, so the page can be seen in full. Do not copy this to a live site.
- **Texts.** Migration `Migrations/Version20261025000003.php`: `_TR_*` (module `organization`).
- **Go-live.** Run the Migrations; clear the browser cache for the stylesheet.
- **Tested.** In the browser with the populated attempt (summary cards, history, answers review). Not tested: an attempt whose answers are not shown, a test with several pages or other question types (the layout of those question types is the LMS's own), phone widths.

### Course statistics: details of a learning object on one row
- **What.** In *User learning activity*, the opened details of a learning object showed *Total access time* (and *Score*) in a second box with empty space. They are now in the same row as session start, session end, duration and result (for a learner with several sessions, on the row of the last session). The row wraps by itself on narrow screens.
- **Where.** `appLms/views/coursestats/show_user.php` (`detailsHtml()` script), `templates/standard/static/style_override.css` (`.cs-details-grid`, appended).
- **Database / audit log / texts.** None.
- **Tested.** In the browser with the admin's activity in the Marriage Course: the rows have five items in one grid row. Not checked: a learner with several sessions of one object, phone width.

### My certificates, meta-certificates and Profile photo in the new look
- **What.** *My certificates* (both tabs: Certificates and Meta-certificate) follow the new design: heading and subtitle, icon tabs, a card with the title and count, a search box at the top right, the table, "Showing 1 - n of n". The table uses the same type and spacing as the other restyled tables of the LMS (course statistics): 15px, bold headings, regular cells. PDF and PNG are outlined green buttons; the LinkedIn buttons (*Add to LinkedIn*, *Share a post*, *Copy link*) are in the same style below them (course certificates only). The *Profile photo* page: back link, heading, card with the current photo (initials in a circle when there is none) and the upload box with the chosen file name and a live preview, Save changes, Cancel, Delete photo.
- **Where.** `appLms/views/mycertificate/show.php`, `appLms/models/MycertificateLms.php` (`shareButtons()`, button markup), `lib/lib.user_profile.php` (`modAvatarGui()`; the copy in `appLms/lib/` is not the one used), `templates/standard/static/style_override.css` (blocks `.cert-*` and `.photo-*`, appended). Icons: Lucide; the LinkedIn mark is an inline SVG because current Lucide has no brand icons.
- **Database.** None.
- **Audit log.** None.
- **Texts.** Migration `Migrations/Version20261025000002.php`: `_CERT_*` (module `certificate`) and `_PHOTO_*` (module `profile`).
- **Go-live.** Run the Migrations. Clear the browser cache for the stylesheet.
- **Tested.** In the browser as a learner with two test certificates (removed afterwards): tabs, table, search, buttons, icons, profile photo page. **Not tested:** the meta-certificate table with real data (the test user has none), a real photo upload and delete, phone widths (the new rules for phones are written but were not viewed).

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

## 2026-10-23

### SCORM Builder in the "Create new" list of a course (c61b23eec, c8ffc45c4)
- **What.** In a course's own content (the teacher area, *Learning object management*), the *Create new* list has a new card, **SCORM Builder**. It opens the planner for lessons of *that* course (`alms/coursecreator/show&into=<course id>`). The author describes the lessons, the AI plans them, the author edits them in the lesson editor, and the result is added to that course as one SCORM package (never a new course). The card is one big clickable card in the LMS's theme (c8ffc45c4). Until the author presses the final button nothing is added to the course.
- **Where.**
  - LMS core (three small lines, so a plugin can add cards): event `lms.lomanager.create_menu` in `appLms/controllers/LomanagerLmsController.php`; the loop in `appLms/views/lomanager/create_new_item.html.twig` (only on the `organization` tab); card style in `templates/standard/static/style_override.css` (class `itemLink`).
  - Plugin: `plugins/CourseCreator/Event.php` answers the event (card shown only if the person may use the plugin and may change courses, `checkPerm('mod', true, 'course', 'lms')`); `Features/appLms/admin/controllers/CoursecreatorAlmsController.php` (`intoCourse()`, the `into` / `into_course` field, permission: changing a course is enough, a NEW course still needs the right to add one); `views/coursecreator/show.php` (header and intro text); `src/Service/CourseCreatorService.php` (`draftCourse(..., $intoCourse)`, `createCourse` forces SCORM output when the draft has `into_course`).
- **Database.** None. The target course is kept inside the draft's JSON (`into_course`) in the existing table `coursecreator_drafts`.
- **Audit log.** Existing event `course_creator.course_created`, with the field *Output* = "SCORM package added to an existing course". If the package cannot be added: `course_creator.scorm_add_failed` (listed in `AUDIT.md`). No new event type.
- **Texts.** Module `coursecreator` (plugin `translations/lang[english].xml`): *SCORM Builder*, *Lessons for the course "{course}"*, *Describe what the lessons should teach...*, *Add the lessons to the course as*, *Add to the course (SCORM 1.2 / 2004)*, *The lessons were added to the course as a SCORM package...* and related. Check with `php plugins/KnowledgeAssistant/tests/texts.php`.
- **Go-live.** Deploy the files and import the plugin texts (Language management import, or the plugin Update). The CSS is in `style_override.css`: clear the browser cache of the theme if the card looks like a plain link.
- **Tested.** Unit tests `plugins/CourseCreator/tests/course_creation.inc.php` / `course_creator.php` (a draft planned for an existing course ends as a SCORM package in that course, not a new course). **Not tested by this commit text:** a teacher with only the "change courses" right in a real tenant, in a real browser (I could not find a record of it).

### SCORM Builder: the plugin renamed, and "create the course as a SCORM course" (e74a8ccd6, a7d568a1b, e77c62439, 600dd9e2c)
- **What.** The plugin is called **SCORM Builder** on every screen (it was Course Creator). Folder, permission `coursecreator`, text module and audit event names keep the old name, so nothing stored changes. When the author presses *Create the course*, the course can be made as a **SCORM course** (default): the lessons are packed into one SCORM package (SCORM 1.2 by default, 2004 possible, field `scorm_version`) and added to the new course as a SCORM learning object through the LMS's own SCORM tables, or as **lesson pages** (one HTML page object per lesson, as before; field `as=pages`). The package is made first, so if it cannot be made no course is left behind; if the course is made but the package cannot be added, the course stays, the package is kept on the SCORM page to download or add again, and the audit log says so.
- **Where.** `plugins/CourseCreator/src/Service/CourseCreatorService.php` (`createCourse($userId, $draftId, $output, $scormVersion)`), `src/Content/CourseBuilder.php` (no lesson pages are made for a SCORM course), `src/Scorm/Import/ScormImporter.php` (a7d568a1b: the importer makes the new course the "current course" while it adds the package, because the LMS's `addItem` reads it), `Features/appLms/admin/controllers/CoursecreatorAlmsController.php`, `views/coursecreator/editor.php`, `assets/cce-app.js`, `manifest.xml` (name), `plugins/KnowledgeAssistant` views and `UsageReport.php` (name shown on the AI settings and usage pages).
- **Database.** None.
- **Audit log.** `course_creator.course_created` now carries *Output* (SCORM course / Lesson pages); new type `course_creator.scorm_add_failed` (draft, error class, never the message), listed in `AUDIT.md`.
- **Texts.** Many strings renamed in module `coursecreator` and in the Knowledge AI Assistant's translations (the name "Course Creator" became "SCORM Builder"). If a site has customised the old texts in Language management, those keys keep their value.
- **Go-live.** Plugin Manager > update the plugin (manifest changed); import texts.
- **Tested.** `tests/course_creation.inc.php` and `tests/course_creator.php` (both outputs, a failing importer, no course left when the package cannot be made). 600dd9e2c first hid the SCORM choice on sites that use the file service; the next entry removed that restriction.

### SCORM packages on a site that uses the file service (8885606a8, 001c362a1, 12eadfbf1, f863c2ea8)
- **What.** On a site where `fsmethod = fs` (files are kept by a separate file service, not the server's disk), the SCORM Builder now adds the package to the course the way the LMS's own SCORM upload does: the zip is sent to the service with `api_sl_upload()` (SCORM flag, into the SCORM folder, a file name made like the LMS's), the service unpacks it and answers with the address of the unpacked package, the package row keeps that address as its path and the lessons open from it. Before this the SCORM Builder refused with "This site keeps course files outside the server...". There is no disk quota step in this mode (the service decides). If the package row or the course cannot be written, the rows are taken away again and the files stay at the service, exactly as the LMS's own upload leaves them.
- **Where.** `plugins/CourseCreator/src/Scorm/Import/ScormImporter.php` (`importRemote()`), `ScormDbWriter.php` (`uploadPackage()`, the check for the disk-or-service mode), `Features/appLms/admin/views/coursecreator/editor.php` (the SCORM choice is offered on every site again), `demo/router.php` (a stand-in file service for testing), `plugins/CourseCreator/README.md` (section "Creating the course: as a SCORM course").
- **Database.** None (the existing SCORM package table receives the service's address as its path).
- **Audit log.** None new. A failed add is `course_creator.scorm_add_failed`.
- **Texts.** In module `coursecreator` the message *The file service did not accept the package.* replaces the old "This site keeps course files outside the server..." text (001c362a1).
- **Go-live.** Nothing to set; it follows the site's existing `fsmethod`. **After the first SCORM course made on the real site, open it once** to check that the real service unpacks a package into a folder whose address is in `file.url`, with `imsmanifest.xml` in it, as the LMS's own upload expects.
- **Tested.** `tests/scorm/connect.inc.php` (stand-in service, success and failure paths). In a browser against the demo with the stand-in service (`demo/router.php`): a learner played the course in the LMS's SCORM player and the LMS recorded *passed, 6 of 7* (README of the plugin). **Not tested against a real file service.**

### Test builder (bdbbf6ca4, cce62a759, 245a89eaa, 99633eaae, e8b5944e6, 255804ff2, fe5c9ded9, ca2df1181)
- **What.** The draft of test questions opens as a **test builder** (for an administrator who may change courses; anyone else still sees the old read-only list). Kinds of question: one right answer, several right answers, true or false. The author chooses which kinds the AI may write (*Kinds of question*, 3 to `coursecreator_max_questions` at a time). Every question, answer and explanation is edited with the LMS's own TinyMCE; kinds can be changed, answers added (up to 6), questions added, moved, copied, removed; an incomplete question says why. Optional test options: pass mark, time limit, most attempts, random order of questions and of answers. The author makes a **new** test (hidden from learners) or adds the questions to the end of the test they came from. The test's points (`score_max`) are always set (one for each right answer). The read-only list shows every kind, and the page asks before another test is made from the same questions (e8b5944e6).
- **Where.** `plugins/CourseCreator/`: `src/Test/Questions.php`, `src/Draft/QuestionParser.php`, `src/Draft/DraftExporter.php`, `src/Content/TestBuilder.php`, `src/Service/CourseCreatorService.php`, `src/Support/CurrentCourse.php` (new in 245a89eaa: one helper that makes the course the "current course" for tests, FAQs, SCORM packages and lessons), `Features/appLms/admin/views/coursecreator/testbuilder.php` and `show.php` (kind choice), controller action `testsave` (one base64 field, rebuilt on the server), `assets/cct.js`, `assets/cce.css`. The pretend AI of the demo (`demo/ai_server.php`) writes the requested kinds.
- **Found by running it (written down in the README).** The LMS's own import for *several right answers* reads the wrong list, so the question is written with the single answer import and then given the type `choice_multiple`. Questions are stored the way the LMS's editor stores them (quotation mark as the character, not an entity) (99633eaae).
- **Database.** None. Writes the LMS's own test and question tables; options are stored as the LMS's option screens do (`point_required`, `time_dependent`/`time_assigned`, `max_attempt`, `order_type`, `shuffle_answer`).
- **Audit log.** `course_creator.test_created` (new test) and `course_creator.test_extended` (questions added to an existing test): draft, test title, counts; never the questions. Both are in `AUDIT.md`.
- **Texts.** Module `coursecreator`, about 50 new strings (245a89eaa, bdbbf6ca4, e8b5944e6). Check with `texts.php`.
- **Go-live.** Plugin Update and text import. No setting beyond the existing `coursecreator_max_questions`.
- **Tested.** `plugins/CourseCreator/tests/test_builder.php`; database test `tests/cloud-docker/run_course_creator_test.php` on MySQL 8 and SQL Server 2022 (what is written, an existing test unchanged, a failure leaves nothing, the real controller over HTTP); in a browser against the demo (building, editing, the LMS's own test and question screens, a learner answering and being scored). `ca2df1181` adds `test_builder.php` to the unit-test list of `tests/cloud-docker/run_all.sh`. **Not tested:** a real AI company's output.

### Activities in a lesson: fill in the blanks, put in order, match pairs (f5ec11913, 388c2d346, d40aa2370)
- **What.** Three new block kinds in the lesson editor, like the best known H5P activities but without H5P. *Fill in the blanks* (the author marks missing words with asterisks, `*colour/color*` for alternative answers), *Put in order*, *Match pairs*. Each has **Check** (what is right, a score), **Try again**, **Show the answers**. In a **SCORM course** the page reports the score to the LMS (`cmi.core.score.raw/min/max`, or the SCORM 2004 names): best result of each activity, summed over the lesson; 80% makes the lesson *passed*; the status is only ever raised. In a lesson made as an LMS page object there is no place for a score, so the activities give feedback only. They are practice, not a secret test: the right answers are in the page.
- **Where.** `plugins/CourseCreator/assets/cc-activities.js` (new, one small script), `assets/cce-blocks.js` (the editor side), `assets/scorm-runtime.js` (score reporting), `assets/cc-lesson.css`, `src/Blocks/Blocks.php`, `BlockRenderer.php`, `Words.php`, `src/Scorm/Package/PackageBuilder.php`, `ScoPage.php`, `Event.php` (LMS pages get the script through the page event `core.ai.widget`, so the LMS's text editor cannot strip it; a SCORM package carries its own copy, `shared/cc-activities.js`).
- **Database.** None.
- **Audit log.** None new (editing blocks is not audited; the existing `course_created` / `scorm_exported` cover the result). One line was added to `plugins/KnowledgeAssistant/AUDIT.md` and the scanner test `tests/core/aicore.php` was adjusted in the same commit; I could not tell from the commit which event the line is for.
- **Texts.** Module `coursecreator`, 32 strings (block names, "Check", "Try again", "Show the answers", feedback words).
- **Go-live.** Plugin Update (manifest version raised) and text import.
- **Tested.** `tests/blocks.php` (hostile texts, every tag and attribute of the page checked). In a real browser against the demo LMS: building the three blocks, a course made as lesson pages (a learner types, checks, tries again, moves steps, picks matches, shows answers) and a SCORM course in the LMS's SCORM player (the LMS recorded *passed, 6 of 7*); `demo/check_demo.js` gained a step for the test builder and an activity block (d40aa2370). **Not there yet:** dragging words, hotspots, interactive video, no suspend data between visits.

### Lesson stylesheet as a plugin file; TinyMCE in the editor; create the course as lesson pages or SCORM (627ada2d9, 15966970c, 452cc9bab, 95ac4f959, 2262e5dd6, 8ca3d66a6)
- **What.** The colours, tabs, flip cards and accordions of a lesson come from a stylesheet file of the plugin, `assets/cc-lesson.css`, linked on LMS pages by `Event.php`, instead of a `<style>` block inside each lesson (the LMS's own TinyMCE drops a `<style>` block when a lesson is saved, so a lesson edited later in the LMS lost its look). Text fields of the block editor use the LMS's own inline TinyMCE with a short toolbar (bold, italic, underline, link, clear formatting), limited to `strong`, `em`, `u`, `a`, `br`; it writes `strong` and `em`; Enter and Backspace work before TinyMCE has started on a field. SCORM packages and the editor's preview keep the stylesheet inside the page.
- **Where.** `plugins/CourseCreator/assets/cce-blocks.js`, `cce.css`, `cc-lesson.css`, `Event.php`, `src/Content/CourseBuilder.php`, `README.md` (the measured round trip through the LMS's TinyMCE), `translations` (toolbar texts of the old editor removed).
- **Database.** None. Lessons made before 2.2.1 keep their own `<style>` block (they look right until saved in the LMS's editor).
- **Audit log.** None.
- **Go-live.** Plugin Update; make sure the plugin's `assets/cc-lesson.css` is served.
- **Tested.** `tests/blocks.php` fails if the file and `BlockRenderer::css()` differ. A lesson was saved through the LMS's own TinyMCE settings (`initTinyMCEComplex`): no tag and no class was lost and the learner page still passed every check (README).

### Demo and cloud harness: Docker image, docker-compose.demo.yml, Render, Railway (82efd2e81, 525833031, eaa0d7ed8, d94b81e28, e7d86f1ad, 5a6cdc076, 255804ff2, d40aa2370)
- **What.** A throwaway **demo** of the LMS with the AI plugins, for showing or trying the features: invented data (six learners, three small courses, one administrator) and a **pretend AI** inside the image (no real key, ever). Three ways to run it:
  - **Your own computer:** `docker compose -f docker-compose.demo.yml up --build` (or double-click `Start-Demo.bat` on Windows, `Start-Demo.command` on a Mac). The demo and a MySQL 8 start together, the demo listens on `http://localhost:8080` only on this computer (`127.0.0.1`), the first start builds the demo (about five minutes, log ends with "Demo built."). `down` keeps the data, `down -v` deletes it. Public default passwords can be replaced in a `.env` with `DEMO_ADMIN_PASSWORD` and `DEMO_LEARNER_PASSWORD`.
  - **Render:** `render.yaml` is a Render Blueprint (New + > Blueprint, branch `test/railway-demo`): a private MySQL service `demo-mysql` (image `mysql:8.0`, `starter` plan, 1 GB disk at `/data`, data folder `/data/mysql`, Docker Command calls `docker-entrypoint.sh` itself because Render's command replaces the image's) and the web service `tangerine-demo` (Docker, `free` plan, health check `/`, passwords made by Render with `generateValue`). Click-through steps: `demo/README-RENDER.md`.
  - **Railway:** `demo/README-RAILWAY.md` (written earlier): add the repo, add a MySQL database, set five `MYSQL*` variables as references plus two demo passwords.
- **Where.** `Dockerfile` (PHP 8.3 Apache, extensions mysqli, zip, gd, intl, opcache; Doctrine installed once to write the tables; `CMD demo/entrypoint.sh`), `docker-compose.demo.yml`, `render.yaml`, `Start-Demo.bat`, `Start-Demo.command`, folder `demo/` (`entrypoint.sh`, `db.php`, `run_migrations.php`, `seed_*.php`, `ai_server.php` = the pretend AI, `router.php`, `check_demo.js`, `README-LOCAL.md`, `README-RENDER.md`, `README-RAILWAY.md`). 5a6cdc076 fixed the build on Windows: Git saves the SQL files with Windows line endings, the build failed at "point the AI at the pretend AI"; `demo/db.php` now reads both, and the `Dockerfile` strips carriage returns from `demo/*.sql`. `Docs/docker.md` is a different, older generic container template and was not changed.
- **Database.** None in the product. The demo builds its own database from the repo's table definitions and migrations at the first start.
- **Audit log.** None.
- **Go-live.** **Not for production.** Nothing to do on the live server. Do not put real AI, e-mail or payment keys in a demo.
- **Tested.** The database half of the compose file was started and the demo built on it, then `node demo/check_demo.js` passed (README-LOCAL). **Not run:** `docker-compose.demo.yml` end to end as containers, and `render.yaml` on Render (written from Render's documentation; the database `dockerCommand` is the setting most likely to need a change).

### Test kit: run_all and the test builder in it (ca2df1181, fe5c9ded9)
- **What.** `tests/cloud-docker/run_all.sh` is the single command that runs every check of the AI work: first the plugins' own unit tests (no database), then every database test on throwaway MySQL 8 and SQL Server 2022 Docker databases with invented data. Ends with "ALL CHECKS PASSED" or "SOME CHECKS FAILED" (exit code 0 only when all pass). A failure listed in `tests/cloud-docker/known_failures.txt` is shown as KNOWN; a script that fails once and passes on the second try is shown as RETRY with a note. This change added `plugins/CourseCreator/tests/test_builder.php` to the unit-test list and made `run_course_creator_test.php` / `cc_test_app.php` follow the test builder (the draft page of questions is now the builder; the test row is checked as the LMS writes it, with the points of the test set).
- **Where.** `tests/cloud-docker/run_all.sh`, `run_course_creator_test.php`, `cc_test_app.php`, `README.md`. Needs docker, PHP 8.3 with mysqli and pdo_odbc, Microsoft ODBC Driver 18, Doctrine ORM 2.17.1 in an empty folder (`DOCTRINE_AUTOLOAD`), node and Playwright for the browser checks. Usage: `bash tests/cloud-docker/run_all.sh` from the repo root; `SKIP_DOCKER=1 MYSQL_HOST=... MSSQL_HOST=...` for databases that already run; `PHPUNIT=...` for the Knowledge Assistant's PHPUnit tests.
- **Database / Audit log / Texts / Go-live.** None (test code only; never run on a live server).
- **Tested.** Not re-run in full for this entry; I only read the script. Known differences from production are listed in `tests/cloud-docker/README.md` (tables from the Doctrine entities, SQL Server through PDO_ODBC).

---

## 2026-10-22

Only the lesson editor work is listed here; earlier history is in `git log` (this repository has about 4000 commits and the log did not begin on this date).

### Lesson editor (blocks) for SCORM Builder drafts, version 2.2 (6a3652786, e1a00693f, 0e20e8c13, 96bcacde3, e36673f6f, 99bc07cd9, 47347c19e, e6d991706, 9b3f08cd3, 34a658bb1, e9724ccf0)
- **What.** The page of a course draft is now a block editor like a course authoring tool: top bar (course title, saving state, Preview, Export as SCORM, Create the course), outline on the left (drag modules and lessons), blocks in the middle (heading, text, list, quote, divider, callout, button, image, image and text, video, file, columns, accordion, tabs, flip cards, process steps, knowledge check). Pictures (PNG, JPEG, WebP up to 8 MB, redrawn as JPEG of at most 1280 px), videos (MP4 or WebM file, or a YouTube/Vimeo link kept as an identifier only), files for learners. Saves as the author works with a revision number (a save from another window is refused instead of overwriting). One draft may hold at most 3 GB of uploaded media (99bc07cd9; the new limit text is in the plugin's translations). The old lesson form page and its scripts were removed (e36673f6f).
- **Where.** `plugins/CourseCreator/assets/cce-app.js`, `cce-blocks.js`, `cce-core.js`, `cce.css`, `Features/appLms/admin/views/coursecreator/editor.php`, controller actions in `CoursecreatorAlmsController.php`, `src/Service/LessonEditor.php`, `src/Draft/Editor.php`, `src/Blocks/`, `README.md`, `plugins/KnowledgeAssistant/ROLLOUT.md` (what a server must allow for video uploads).
- **Database.** None new. Setting `coursecreator_max_video_mb` (100 by default, 500 at most, never above the server's `upload_max_filesize` / `post_max_size`). Plugin version 2.2.0.
- **Audit log.** `course_creator.image_uploaded`, `video_uploaded`, `file_attached` (draft, kind, size; never the name or link) are in `AUDIT.md`.
- **Texts.** About 255 new strings in module `coursecreator`; 81 old ones removed in e36673f6f. 4db65e382 added the missing texts of the browser scripts of the Knowledge AI Assistant (version 2.0.2) after the text check began to read browser scripts too.
- **Found by running it (README).** The LMS filters every request value (tags removed, backslashes before quotes), so a save travels as one base64 field (e1a00693f); the lessons were not added to the new course until the course was made the "current course" (0e20e8c13).
- **Go-live.** Plugin Update; check the server's upload limits for video; import texts.
- **Tested.** Unit tests `tests/blocks.php`, `editor_model.php`, `media.php`, `blocks_integration.php`, `lesson_editor.php`; `tests/cloud-docker/run_lesson_editor.php` on MySQL 8 and SQL Server 2022; the editor run in a real browser against the demo (every block kind, uploads, drag and drop, preview, two windows, making the course, reading it as a learner, the SCORM package). **Not run:** a real AI company's service, the mobile app, SCORM 2004 of block lessons in a real LMS player, the LMS's own page editor on a lesson made of blocks.
