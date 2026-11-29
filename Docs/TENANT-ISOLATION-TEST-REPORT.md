# Tangerine365 LMS: client data-separation (tenant isolation) test report

**Date:** 29 November 2026
**Tested by:** Claude Code (AI coding assistant, model Claude Sonnet 5.5), working in the project folder on the owner's request
**System tested:** the local copy of the LMS (https://tangerinelms.test), code of `master` at commit `5f187afb7` (which already contains everything from `new-ui-qa` and `lms-prod` as of 29 Nov 2026)
**Test code:** `tests/tenant-isolation/` on branch `feature/multitenancy-hardening`
**Instruction from the owner:** test only, fix nothing; report what was done, with which software, and what passed and what did not.

---

## 1. Summary

Two invented clients ("tenants" A and B) were created with the LMS's own code. People of client A then tried, through the real web pages, to read, change or delete client B's records by typing B's record numbers into the requests. **39 tests** were run three times from a clean start, with the same result each time.

| Result | Count | Meaning |
|---|---|---|
| **BLOCKED** | 18 | The action worked on client A's own record (the control) and was refused on client B's record. The client boundary held. |
| **LEAK** | 10 | Client B's data was shown, changed or deleted, or client A got into client B. |
| **NO ACCESS** | 11 | Client admins may not use this screen at all (refused even on their own records), so it cannot be used against another client. |
| **UNCLEAR** | 0 | Every test gave a definite answer. |

**The 10 leaks, most serious first:**

| # | Severity | What happened |
|---|---|---|
| API1 | **Critical** | Client A's admin asked the API for a sign-in link for **client B's admin**, got one, and opening it **signed in as client B's admin**. |
| O3 | **Critical** | Client A's admin **deleted** a node (department) of client B's organisation chart. |
| CERT2 | **Critical** | Client A's admin **deleted** client B's certificate. |
| MSG2 | High | Client A's learner **downloaded the attachment** of a message sent inside client B. |
| SUB2 | High | Client A's learner, using its own session, **got inside client B's web address** (client B's pages, signed in). |
| O1 | High | Client A's admin **renamed** a node of client B's organisation chart. |
| O2 | High | Client A's admin **added** a node under client B's organisation. |
| CERT1 | High | Client A's admin **opened client B's certificate** in the editor, with its text. |
| MSG3 | High | Client A's learner **pulled the text** of a message inside client B into a new message (forward). |
| SUB1 | Medium | Client B's learner **signed in on client A's web address** (the login does not check that the person belongs to the address). |

**What is good:** the most common admin actions on users, groups, courses and enrolments are protected by a central guard added since the October audit (`lib/lib.requesthandler.php`). Saved reports, settings, the catalogue, reading messages and the forged tenant cookie are also safe. Most of the critical problems listed in the October audit (`Docs/MULTITENANCY-AUDIT.md`) for users, groups, courses and enrolments are fixed for the actions tested.

**Also found (not separation problems, but real bugs):** client admins cannot manage courses at all (wrong permission name; section 6.1), and a plugin that is not in a client's plan crashes with a server error instead of saying "not available" (section 6.2).

---

## 2. What was tested and how

### 2.1 The question

In a SaaS LMS many client organisations share one system and one database. The question was: **can a person of one client see or change the data of another client?** The test covers both an administrator of a client (the most powerful person inside a client) and an ordinary learner.

### 2.2 The test clients

`setup.php` creates two clients with the LMS's own client creation code (`TenantHelper::createTenantViaApi()`), then gives each, in the way the screens would:

| Record | Client A | Client B | How it is made |
|---|---|---|---|
| Client (tenant) with its organisation node, catalogue, settings, e-mail templates | "zz Tenant Test A" | "zz Tenant Test B" | LMS's own code |
| Trial subscription plan | yes | yes | LMS's own `applyTrial()` (what a self sign-up gets) |
| Client admin | zztenanttestaadmin | zztenanttestbadmin | made by the LMS's own client creation |
| Learner, and a second user (the target of "change a user" tests) | yes | yes | LMS's own user registration |
| Course (open for self-enrolment, in the client's catalogue, learner enrolled) | "zz Tenant A secret course" | "zz Tenant B secret course" | database rows, linked to the admin |
| Group with the second user in it | yes | yes | LMS's own group code, linked to the admin |
| Dashboard layout, certificate, saved report, message with attachment, AI chat conversation | yes | yes | database rows marked "zz Tenant X" |

All names start with `zz` / `zztenanttest`; passwords are generated at random for each run and kept only in `tests/tenant-isolation/out/` (not committed). `cleanup.php` removes everything with the LMS's own client deletion and then removes the leftovers by name. After the last run nothing of the test clients was left (checked in the database).

### 2.3 How a test works

1. The test signs in through the real sign-in page, as a person would: the password is encrypted the way the login page does it, the privacy policy is accepted the first time, and the organisation is given in the login form.
2. **Control:** the same action is done on client A's **own** record. It must work. This proves the request is right and the person is allowed to do this at all.
3. **Attack:** the same action is done on client B's record (only the number in the request changes).
4. The result is read from the response **and from the database** (a row changed or disappeared, a file was served).
5. Anything changed is put back where possible.

| Verdict | Rule |
|---|---|
| BLOCKED | control worked, attack refused |
| LEAK | attack showed, changed or deleted client B's data |
| NO ACCESS | control refused with HTTP 403: client admins may not use the screen at all |
| UNCLEAR | control failed for another reason: the test says nothing (none left at the end) |

### 2.4 The site during the tests

The LMS reads its mode only from the `.env` file. During a run the tests switch `APP_INSTANCE` to `cloud` (multi-client mode). For the two "web address" tests they also switch `USE_SINGLE_DOMAIN=false` and `APP_ENV=production`, because in development mode the LMS ignores client web addresses. The original values are saved to a file first and are put back at the end, also after a crash. After every run `.env` was compared with a copy taken before: unchanged.

---

## 3. Software, tools, skills and repositories used

| What | Used for |
|---|---|
| **Claude Code** (Anthropic), model Claude Sonnet 5.5 | planned the tests, read the code, wrote and ran the test scripts, checked every leak by hand, wrote this report |
| Claude Code **Explore helper agents** (2 runs) | read the code to list the exact addresses and inputs of each risky action, and which ones the central guard covers |
| **PHP 8.3** (Laragon's PHP, it has the MySQL driver) with **cURL** | the test scripts: a small browser that keeps cookies, follows redirects, encrypts the password like the login page, and reaches client web addresses without a hosts-file change (`CURLOPT_RESOLVE`) |
| **MySQL 8.4** (Laragon) | test data, and checking results in the database |
| **Apache 2.4** (Laragon) | serves the local site https://tangerinelms.test and `*.tangerinelms.test` |
| **The LMS's own code** | creating and deleting clients (`TenantHelper`, `MultitenancyAdm`), users (`registerUser`), groups, trial plans |
| **Git** | branch `feature/multitenancy-hardening` for the test code |
| **GitHub CLI** (`gh`) | reading the two tools the owner proposed (below) |
| Claude's built-in browser | checking the main pages, the grade book and the test pages earlier the same day |

**No outside testing product was used.** Two were reviewed on request:

- **qa-agent** (github.com/jimmytoan/qa-agent): plain-English browser tests run by an AI. Small, single-author, early. Useful for daily "does the page still work" checks, but it cannot test data separation, load, security or plans. Not used.
- **Strix** (github.com/usestrix/strix): open-source AI penetration-testing tool, about 78,000 GitHub stars, Apache 2.0 licence, actively maintained. Suited for the **security** part (access control, injection, sign-in and session flaws). Needs **Docker** (not installed on this computer; Laragon cannot replace it, because Strix runs its tools inside a Docker sandbox) and an AI provider key (OpenAI is supported; the owner would set the key). It attacks for real, so only against a local or staging copy. Not used yet.

---

## 4. All results

| Id | Who | What client A tried on client B | Result | Evidence |
|---|---|---|---|---|
| R1 | admin | Open B's course in the course editor | BLOCKED | Own course opened; B's not shown |
| R2 | admin | List the members of B's group | BLOCKED | Own members listed; B's not |
| R3 | learner | Switch to B with a forged `tenant_data` cookie | BLOCKED | Cookie ignored (it is now signed) |
| W1 | admin | Suspend B's user (bulk action) | BLOCKED | Worked on own user, refused on B's |
| W2 | admin | Reset the password of B's user (bulk action) | BLOCKED | Worked on own user, refused on B's |
| W3 | admin | Rename B's group | BLOCKED | Worked on own group, refused on B's |
| W4 | admin | Remove B's learner from B's course | BLOCKED | Worked on own course, refused on B's |
| W5 | admin | Copy B's course | BLOCKED | Own course copied, B's refused |
| W6 | admin | Delete B's course | BLOCKED | Own spare course deleted, B's refused |
| W7 | admin | Delete B's group | BLOCKED | Own spare group deleted, B's refused |
| W8 | learner | Enrol in B's course | BLOCKED | Enrolled in own open course, refused in B's |
| U1 | admin | List the users of B's organisation node | BLOCKED | Own users listed; B's not |
| O1 | admin | Rename a node of B's organisation chart | **LEAK** | B's node renamed (`usermanagement/modfolder`) |
| O2 | admin | Add a node under B's organisation | **LEAK** | Node created under B (`usermanagement/createfolder&id_parent`) |
| O3 | admin | Delete a node of B's organisation chart | **LEAK** | B's node deleted (`usermanagement/delfolder`) |
| D1 | admin | Change the caption of B's dashboard layout | NO ACCESS | 403 even on own layout |
| D2 | admin | Copy B's dashboard layout | NO ACCESS | 403 |
| D3 | admin | Make B's dashboard layout the default | NO ACCESS | 403 |
| D4 | admin | Delete B's dashboard layout | NO ACCESS | 403 |
| SQ1 | admin | SQL injection in the dashboard inline edit | NO ACCESS | 403 for client admins; see 6.4 |
| REP1 | admin | Open B's saved report | BLOCKED | Own report opened; B's refused |
| REP2 | admin | See B's report in the report list | BLOCKED | Only own reports listed |
| CERT1 | admin | Open B's certificate in the editor | **LEAK** | B's certificate name and text shown (`certificate.php modcertificate`) |
| CERT2 | admin | Delete B's certificate | **LEAK** | B's certificate deleted (`certificate.php delcertificate`) |
| MT1 | admin | Open B's e-mail template | NO ACCESS | 403 even on own template |
| MT2 | admin | Switch B's e-mail template on/off | NO ACCESS | 403 |
| MT3 | admin | Delete B's e-mail template | NO ACCESS | 403 |
| KA1 | admin | Read B's AI chat conversation | NO ACCESS | 403 even on own conversation |
| KA2 | admin | See B's AI chats in the list | NO ACCESS | 403 |
| KA3 | admin | Delete B's AI chat conversation | NO ACCESS | 403 |
| S1 | admin | Saving a setting changes B's or the main site's setting | BLOCKED | Only A's own setting changed |
| CAT1 | learner | See B's courses in the catalogue | BLOCKED | Only own client's courses shown |
| MSG1 | learner | Read B's message by id | BLOCKED | Own message read; B's refused |
| MSG2 | learner | Download the attachment of B's message by id | **LEAK** | B's attachment file served (`message/download`) |
| MSG3 | learner | Copy the text of B's message into a forward | **LEAK** | B's message text in the new message form (`message/write&id_forward`) |
| API1 | admin | Get a sign-in link for B's admin from the API | **LEAK** | Link returned; opening it signed in as B's admin (`api/user/generate-sso`) |
| P1 | admin | Use a plugin that is not in the client's plan | BLOCKED | Refused, but by a server error; see 6.2 |
| SUB1 | learner of B | Sign in on A's web address | **LEAK** | Signed in on A's address with B's organisation number |
| SUB2 | learner | Use own session on B's web address | **LEAK** | Inside B's address, signed in; B's course not shown in the catalogue there |

---

## 5. The leaks in detail

### API1 (critical): sign-in link for another client's admin
- **How:** client A's admin signs in to the REST API (`api/rest.php?q=/api/auth/authenticate`), then calls `user/generate-sso` with client B's admin username and client B's number. The API returns `sso_url`. Opening that link signed the visitor in as client B's admin.
- **Why:** `generateSSO()` in `api/lib/api.user.php` lets **any** administrator ask for a link for **any** user, and does not check that the requested user or client belongs to the caller's client. This is audit item A1, still open.
- **Impact:** a client admin can take over any account of any client, including other clients' admins. Not checked here, but by the same code also the main site's administrators.

### O1, O2, O3 (high to critical): another client's organisation chart
- **How:** client A's admin sent `modfolder`, `createfolder` (with B's node as parent) and `delfolder` with client B's node numbers. Rename, add and delete all worked.
- **Why:** these actions only protect a client's **top** node (`tenantNodeInfo()` in `UsermanagementAdmController.php`), not whether the node belongs to the caller's client. The central guard does not cover the `node_id` / `id_parent` inputs. This is audit item A5, still open.
- **Impact:** a client can rename, fill or delete departments of another client; deleting a node can also move or detach that client's users.

### CERT1, CERT2 (high, critical): another client's certificates
- **How:** client A's admin opened `modcertificate` and `delcertificate` with client B's certificate number.
- **Why:** `appLms/admin/modules/certificate/certificate.php` reads and deletes by number with no client check, and the old-style module pages (`modname=certificate`) are outside the central guard.
- **Impact:** a client can read, copy or delete another client's certificate designs. Issued certificates were not tested.

### MSG2, MSG3 (high): another client's messages
- **How:** client A's learner opened `message/download&id_message=<B's message>`: the attachment file was served. `message/write&id_forward=<B's message>` filled the new message with B's text.
- **Why:** `download()` and the forward step in `appCore/lib/lib.message.php` read the message by number with no check that the person received it. Reading the message itself (`message/read`) is checked, which is why MSG1 is blocked.
- **Impact:** any signed-in person, learner or admin, of any client can read any message text and download any message attachment by trying numbers.

### SUB1, SUB2 (medium, high): client web addresses
- **How (SUB1):** client B's learner signed in on client A's address (`zztenanttesta.tangerinelms.test`) by typing client B's organisation number, and landed in client B's pages.
- **How (SUB2):** client A's learner signed in on its own address, then sent its own session cookie to client B's address: the LMS accepted it and showed client B's pages, signed in as client A's learner. Client B's course was not shown in the catalogue there, so no course data was seen in this test, but the person is inside the wrong client.
- **Why:** nothing checks, at login or on later requests, that the signed-in person belongs to the client of the web address. This is audit item B (login), still open.
- **Note:** your local site runs with one address for everyone (`USE_SINGLE_DOMAIN=true`). These two tests matter where clients have their own addresses.

---

## 6. Other findings (not separation problems)

### 6.1 Client admins cannot manage courses (bug)
On the LMS admin pages the course screens ask the permission check for `/lms/course/public/course/<right>` instead of `/lms/admin/course/<right>`, because the LMS version of `checkPerm()` (`appLms/lib/lib.permission.php`) builds the name differently. Only the top Super Administrator passes. A client admin, who has the `/lms/admin/course/*` rights, gets "Permission denied" when editing, copying or deleting a course or removing a learner, **even for its own courses**.
**For the tests only**, the two test admins were given the wrongly named rights (removed by `cleanup.php`), so the course tests could show whether the client boundary holds. It does: R1, W4, W5 and W6 are blocked. No LMS code was changed.

### 6.2 A plugin outside the client's plan crashes
The trial plan does not include the Knowledge Assistant. When a trial client's admin opens its admin page, the LMS answers with a **server error (HTTP 500)**: the plugin's class is not loaded for that client. The client is refused, which is right, but with a crash instead of a "not available" page, and **the menu still shows the link**.

### 6.3 Screens client admins cannot use at all
Dashboard layouts, e-mail templates and the Knowledge Assistant conversation pages refuse client admins (HTTP 403), even on their own records. Whether that is intended is a product decision. For separation it means these routes cannot be used by one client against another.

### 6.4 SQL injection in the dashboard inline edit (code reading)
`DashboardsettingsAdm::editInlineLayout()` puts the column name from the request into the SQL as it is (`UPDATE dashboard_layouts SET {col} = ...`). Client admins cannot reach it (SQ1). **Not tried as a main-site administrator.** Anyone who can open the dashboard settings can probably rewrite any column of any layout, or worse.

### 6.5 Scheduler address open without sign-in (code reading, not run)
`.htaccess` allows `scheduler/scheduler.php`, and it runs every scheduled job without a sign-in check (audit item A12). It was **not called on purpose**: calling it would run all scheduled jobs on the local site, including e-mails.

### 6.6 Facts about the LMS learned while setting up
- After 3 failed sign-ins the LMS locks sign-ins from that computer for 10 minutes (`core_rate_limit`). This works as designed. The test scripts clear that counter for this computer before each sign-in.
- Every new person must accept the privacy policy once before any LMS page shows its content.
- A client created through the API gets no trial plan; a client that signs up gets one. The tests give both test clients the trial plan.
- For the AI-chat tests both clients were given the LMS's own "full access" flag (`tenant_unmanaged`) so the plugin was available, then it was removed. With it, client admins were still refused (403).

---

## 7. Compared with the October audit (`Docs/MULTITENANCY-AUDIT.md`)

| Audit item | Status found now |
|---|---|
| A1 SSO link for any user | **Still open** (API1) |
| A2 tenant from unsigned cookie | Fixed (R3: the cookie is now signed) |
| A3 reset password / suspend / delete another tenant's user | Fixed for the bulk actions tested (W1, W2) |
| A4 delete or change another tenant's group | Fixed (R2, W3, W7) |
| A5 edit or delete any org-chart node | **Still open** (O1, O2, O3) |
| A6 enrol in any tenant's course | Fixed (W8) |
| A7 / A8 settings read and written across tenants | Saving is fixed (S1); reading not tested |
| A9 Knowledge Assistant across tenants | Client admins have no access (KA1-3); main-site admins not tested |
| A10 dashboard layouts / SQL injection | No access for client admins; injection still in the code (6.4) |
| A12 cron / scheduler without login | Still open by code reading (6.5) |
| B login does not check the tenant | **Still open** (SUB1, SUB2) |
| B courses by id | Fixed (R1, W5, W6) |
| B enrolment removal by id | Fixed (W4) |
| B certificates by id | **Still open** (CERT1, CERT2) |
| B reports by id | Fixed (REP1, REP2) |
| C messages (attachment, forward) | **Still open** (MSG2, MSG3) |

---

## 8. What was NOT tested (limits of this report)

- **Main-site administrators below the top Super Administrator** acting on clients: not tested (only client admins and learners).
- **Issued certificates**, certificate downloads, course files, learning objects, SCORM, tests and test results, forums, the grade book across clients, calendars, classrooms, editions, competences, labels, news and communications, course paths, registration codes, the e-mail queue and logs, Jitsi, SupportDesk, Marketplace and Talent Marketplace data, and other plugins.
- **Reading** settings across clients (only saving was tested).
- **The REST API** beyond sign-in links (no other API calls tested).
- **SQL Server**: everything ran on MySQL only; production may use SQL Server.
- **The other five SaaS areas** from the earlier discussion: load (k6), security scanning (OWASP ZAP / Strix), plans and billing, phones and other browsers (Playwright), and automatic scheduling of these tests (GitHub Actions).
- The tests ran on the local copy only, never on a live or staging site.

---

## 9. How to run the tests again

```
C:/laragon/bin/php/php-8.3.36-Win32-vs16-x64/php.exe tests/tenant-isolation/setup.php
C:/laragon/bin/php/php-8.3.36-Win32-vs16-x64/php.exe tests/tenant-isolation/run.php
C:/laragon/bin/php/php-8.3.36-Win32-vs16-x64/php.exe tests/tenant-isolation/cleanup.php
```

- `run.php` prints each result, writes `out/report.md` and `out/report.json`, and ends with exit code 1 when anything leaks, so it can later block a release in automatic checks.
- Run only against a local or test site.
- The branch `feature/multitenancy-hardening` holds the tests.

---

## 10. Suggested order for fixing (for when fixing is allowed)

1. **API1**: limit `generate-sso` to the caller's own account, or to users of the caller's own client for client admins.
2. **MSG2, MSG3**: check that the person received the message before download and forward.
3. **O1–O3**: add `node_id` and `id_parent` of the org chart to the central guard.
4. **CERT1, CERT2**: check the certificate's client in `certificate.php`, or cover old-style module pages in the central guard.
5. **SUB1, SUB2**: at login and on each request, check that the person belongs to the client of the web address.
6. Then: the course permission name (6.1), the plugin crash and menu link (6.2), the SQL injection (6.4), the scheduler address (6.5).

After each fix, run `run.php` again: the test for that item should turn from LEAK to BLOCKED.
