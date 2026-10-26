# CV / Resume Import and Profile-Based Recommendations

Branch: `feature/cv-resume-import` (based on `lms-prod`). **Status: built, not yet run on staging.**

## What this does

A learner uploads a CV (PDF or DOCX) on their profile page. The system reads it, proposes their most
recent profile details, skills and learning interests, and the learner reviews and confirms before
anything is saved. The saved profile then drives a new "Recommended for your profile" row on the
course recommendation page.

1. Learner opens **User Profile → Skills & Career Preferences → Upload CV**.
2. Consent box is ticked, file is uploaded (max 5 MB, PDF or DOCX).
3. The CV is read and **deleted straight away**. Nothing from it is stored except what is confirmed.
4. **Review page** shows: personal-information fields (pre-filled), skills (set a level, tick "I want to
   develop"), career preferences. Values that do not match an admin-defined option are left blank and
   shown as "found in your CV but not in our list".
5. **A discipline from the CV that is not in the list.** To avoid unnecessary new entries the review page first offers the
   **closest existing options** (one click selects one). Only if none fits can the learner **add it as a new discipline**.
   The "add" box is **never ticked for the learner** (not even when nothing is close): a discipline is inserted only if the learner
   deliberately ticks it; the wording is editable once ticked, and the box is ignored if an existing option is picked. Equivalent fields (Computer Science / Information Technology) and anything already in the list, **including disciplines
   still waiting for approval**, are reused instead of duplicated. Junk ("N/A", years, sentences) is never added.
   - **Approval:** a new discipline is saved in `core_system_variables` as `pending` with `added_by` / `added_at`. Until an
     administrator approves it only the learner who added it can see it in dropdowns (everyone else sees approved options only; a
     profile can always show its own value). Rows that existed before are `approved`.
   - **Approval page:** `index.php?r=adm/setting/disciplineapproval` (same permission as System Variables) lists pending disciplines with
     who added them and **Approve / Reject**. The Discipline tab also shows a banner with the pending count and a "Pending approval" badge.
     Approve makes it visible to everyone. Reject removes it and clears it from the profiles that used it.
   - **Notification:** adding a pending discipline raises the **`DisciplineApproval`** event (Event Manager, email, to super admins and
     admins). The email carries *who added it*, the *discipline* and the *link to the approval page*; it is sent with the
     `_DISCIPLINE_APPROVAL_TEXT` mail template, which an admin can edit under the email templates.
   - **Audit log:** three entries - `cv.discipline_added` ("added by": who, the discipline, status pending),
     `cv.discipline_approved` (approver and who added it) and `cv.discipline_rejected` (rejecter and who added it).
   - Before the migrations are run a new discipline is added as approved (the old behaviour), with no notification.
6. **Skills can be edited without a CV:** on the profile, **Edit skills** lets the learner change a skill level, tick "I want to
   develop", add or remove skills and edit career preferences. Skills that came from a CV keep that origin; new ones are manual.
   **Delete my CV data** only removes the CV-imported skills.
7. **Save** writes only what the learner confirmed. **Delete my CV data** removes CV-imported skills,
   career preferences and the consent record.

## How the CV is read

- **Rules engine (always available, no AI, no network):** finds sections, the most recent role
  (employer, title, dates), highest degree and discipline, certifications, skills and anything the
  person is currently studying ("In view", "in progress").
- **Optional AI reader:** reuses the **Knowledge Assistant** provider settings (provider, key, model).
  Used only when the Knowledge Assistant plugin is active, switched on and has an API key. If it is
  off or fails, the rules engine is used silently. Emails, phone numbers and links are removed before
  text is sent, the AI answer is strictly validated, and consent is required on every upload while AI
  is on.
- **Mapper:** turns what was found into the codes in `core_system_variables` (Department, Education
  Level, Discipline, Professional Certification, Organization Grade) and the Years-in-Organization
  bucket. "Years in organization" is only filled when the most recent role is still current.

## Profile-based recommendations

New row **"Recommended for your profile"** on the learner recommendation (home) page, as the third
row after "Because you are enrolled…" and "Because you completed…". Courses are scored on how well
their name/description match: skills the user wants to develop, learning interests, desired role and
learning goals (highest weight), then existing skills, department and discipline (lower weight).
Already-enrolled courses and courses with recommendation disabled are skipped. Each course shows a
reason ("Matches a skill you want to develop: …"). The mobile API `recommended` endpoint also returns
a new `profile` key (additive; the mobile app does not display it yet).

## What was created

| Area | File |
|---|---|
| Migrations | `Migrations/Version20261008000001.php` — tables `core_user_skill`, `core_user_career_pref`, `core_user_cv_consent`; `Migrations/Version20261009000001.php` — column `core_user_profiledetail.other_certifications` (MySQL + MSSQL) |
| Engine | `lib/CvImport/TextExtractor.php`, `RulesExtractor.php`, `Mapper.php`, `SkillDictionary.php`, `AiExtractor.php` |
| Flow | `lib/CvImport/CvImportController.php`, `CvImportService.php`, `CvImportView.php`, `CvImportException.php` |
| Recommendations | `lib/CvImport/ProfileRecommender.php` |
| Tests (no DB needed) | `tests/CvImport/layouts.php`, `recommender.php`, `ai.php`, `run.php` (CLI: `php tests/CvImport/run.php cv.docx`) |

## What was changed in existing files

- `lib/lib.user_profile.php` — routes the 4 CV actions (`cv_upload`, `cv_review`, `cv_save`,
  `cv_delete`), shows the new profile section, and **`saveProfileData()` now escapes every value and
  no longer uses the MySQL-only `LIMIT 1`** (SQL injection fix).
- `appLms/controllers/ElearningLmsController.php` — `getProfileRecommendedCourses()` (fails safe).
- `appLms/controllers/HomeLmsController.php`, `appLms/views/home/home-content.html.twig` — the new row;
  the generic "popular" fallback is hidden when profile recommendations exist.
- `api/lib/api.user.php` — new `profile` key on the recommended-courses response.
- `composer.json` — adds `smalot/pdfparser` (PDF reading).

## Deploy steps

1. `composer install` (PDF reading needs `smalot/pdfparser`; without it PDF uploads show "upload a DOCX").
2. Run migrations (creates the three tables and the `other_certifications` column; `Version20261010000001` adds the approval columns to
   `core_system_variables`; `Version20261010000002` registers the `DisciplineApproval` event, its email template and language text).
   Until then the CV pages and profile row will not work, but the home page still loads (recommendations fail safe).
3. Optional: configure the API key under Knowledge AI Assistant → Settings to turn on the AI reader.

## What has been tested

- Rules engine on real CVs: a DOCX (executive/operations), a PDF (Title Case, table-style template) and
  a banking PDF; plus synthetic layouts in `tests/CvImport/layouts.php`. All pass.
- Recommendation scoring, AI answer validation/redaction/merge (fake provider). All pass.
- PHP syntax check on every changed file.

## What still needs testing (on staging — none of this has been run against a database or browser)

**Migration and data**
- [ ] Migration runs cleanly on **MSSQL** and on **MySQL**; re-running is harmless.
- [ ] `core_user_skill`, `core_user_career_pref`, `core_user_cv_consent` exist with the expected columns.

**Upload and review (as a learner, own profile)**
- [ ] "Upload CV" button shows on own profile only (not when viewing someone else's).
- [ ] Upload a DOCX and a PDF → review page is pre-filled sensibly.
- [ ] Wrong type (e.g. .exe renamed .pdf), file over 5 MB, scanned/image-only PDF, damaged file → clear
      error message, no crash.
- [ ] Consent: upload blocked without the tick; consent row recorded once.
- [ ] Unmatched values are blank and listed as "not in our list" (Discipline); the job title is never shown as a department.
- [ ] Education Level, Department and Discipline are picked for a CV that says "B.S. in Computer Science" and an
      engineering job title (Discipline needs a matching option, e.g. Information Technology, in System Variables).
- [ ] Both new migrations (`Version20261010000001`, `Version20261010000002`) run on MSSQL and MySQL; existing system variables become `approved`.
- [ ] A CV with a discipline close to an existing one (e.g. Computer Science) shows suggestions; clicking one selects it and disables "add"; "add" is unticked.
- [ ] A CV with a genuinely new discipline: the "add" box starts **unticked** and the text box is disabled; **nothing is inserted if the learner just
      presses Save**. After ticking it and saving, the learner sees it in their own dropdown and on their profile, **other users do not
      see it**, and it shows under Settings -> System Variables -> Discipline with "Pending approval".
- [ ] The admins receive the **Discipline awaiting approval** email (event "DisciplineApproval" in Event Manager) with who added it, the discipline
      and a working link to the approval page; it also appears in the Event Manager list of events.
- [ ] Approval page: **Approve** makes it visible to all users; **Reject** removes it and clears it from the learner's profile; approving or
      rejecting twice (two admins, or a refresh) is harmless and shows the "already approved or rejected" message; a non-admin cannot open it.
- [ ] Audit log has the three entries: `cv.discipline_added`, `cv.discipline_approved`, `cv.discipline_rejected`, each naming who added it.
- [ ] A second learner whose CV has the same new discipline reuses the pending entry instead of adding another.
- [ ] **Multi-tenant** (needs two tenants and the main instance):
  - a learner of tenant A adds a discipline from a CV: the row has A's `tenant_id`, whichever address the learner used;
  - it is on A's approval page only (not tenant B's, not the main instance's); an admin of B cannot approve or reject it;
  - the notification reaches A's admins only (A's super admin/admin groups and A's own admin account), and its link opens the approval
    page on A's own address; a main-instance learner's discipline notifies the main instance's admins only;
  - rejecting it clears it only from tenant A's profiles (give tenant B a discipline with the same code first, to be sure);
  - tenant B has its own "Library Science" with the same code, and the two do not see each other;
  - the discipline, department and other lists in a learner's dropdown, and the profile page, show that tenant's values and the shared ones
    only; the "Recommended for your profile" row only has that tenant's courses.
- [ ] The Edit button on System Variables now opens with the full multi-word description (the old table broke on spaces).
- [ ] **Edit skills** on the profile: change a level, tick/untick develop, add a skill, remove a skill, clear career preferences; the
      profile and the recommendation row reflect it; CV-sourced skills still disappear with **Delete my CV data**, manual ones stay.
- [ ] Certifications not in the LMS list appear under **Other certifications**, are saved, and show on the profile.
- [ ] Skills are found for CVs with different layouts: "Technical Skills", "Soft Skills", labelled groups, skills only in job descriptions.
- [ ] Remove a skill row, change a level, tick "develop" → saved exactly as shown.
- [ ] Save updates profile fields **without erasing date of birth / marital status**.
- [ ] Skills chips, desired role and learning goals show on the profile after saving.
- [ ] "Delete my CV data" removes CV-imported skills, preferences and consent; manually added data stays.
- [ ] Nothing is saved if the user cancels on the review page; the CV file is not left on the server.

**Security**
- [ ] Another user cannot import into, save to or delete your profile (forged id/POST).
- [ ] Form without a valid CSRF token is rejected.
- [ ] Profile edit form (`saveProfileData`) still saves correctly, including names with apostrophes.
- [ ] Audit log shows: consent, CV read, save, failure and delete — with **no CV content** in entries.

**AI reader (needs a key)**
- [ ] With no key / plugin off: rules engine used, no error shown.
- [ ] With a key: review page says "Read with the AI assistant"; consent required on every upload.
- [ ] Bad key / provider down / timeout → falls back to the rules engine silently.

**Recommendations**
- [ ] User with skills/interests sees "Recommended for your profile" as the **third row**, with reasons.
- [ ] User with an empty profile sees no profile row and the page is unchanged.
- [ ] Courses the user is enrolled in, or with recommendation disabled, never appear.
- [ ] Before the migration is run, the home page still loads normally.
- [ ] API `recommended` response contains `profile` and existing keys are unchanged.

## Known limits / open items

- The AI reader supports OpenAI only (same as the Knowledge Assistant) and has no separate CV-only switch.
- Department and Professional Certification only fill when an admin has added a matching option under System Variables.
  Discipline can also be added from a CV, but only after an administrator approves it (see above). Department is **not** auto-added.
- Multi-tenant: a discipline added from a CV belongs to the learner's tenant and is written with it. Approval, rejection, the
  notification (recipients and link) and the dropdowns are all limited to that tenant. System Variable lists (department, grade,
  discipline...) now show a tenant its own values plus the shared ones (no tenant), never another tenant's; the main instance sees the
  shared ones only. This also applies to every other screen that lists them through `HelperTool::getSysVariable`.
  The learner is not told when a discipline is approved or rejected (a rejected one is simply cleared from their profile).
  To change the wording before approving, use Edit under System Variables -> Discipline.
- `appLms/lib/lib.user_profile.php` has a second `saveProfileData()` (around line 4271) that was **not**
  reviewed or hardened.
- Mobile app: the display of the new `profile` recommendations is built on the mobile repo branch `feature/profile-recommendations`
  (not pushed or reviewed yet).
- The existing learner "Recommendations" sidebar item was assumed to open the home recommendations
  page; confirm where it points.
