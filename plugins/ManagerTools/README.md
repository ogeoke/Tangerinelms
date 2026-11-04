# Manager Tools

Helps managers decide about their people: **does my team have the skills we need, who needs development, who could take on another role.**

## Who sees what

* An administrator makes a person a **manager** and chooses their **team** with the usual people selector (users, groups, organization chart, company roles, levels): Admin > Users > Manager tools. The team is everything chosen, worked out when it is needed, so a person who joins a chosen department, group or role is in the team at once. A person chosen twice counts once, a manager is never in their own team, and only active people of the same company (tenant) are in a team. "Reports to" is this same assignment; a person can have more than one manager.
* A manager uses the pages in the **learner area, under "My team"**, with no administrator rights. They see only the people of their team. A person who is not a manager sees a short page saying so.

## The pages (learner area)

| Page | What it shows |
|---|---|
| Team skills | each person of the team against what their own company role(s) ask for: met, declared (not verified), one level short, gap, no data; people who need attention first; what is missing in the set-up |
| A person | skills against the role, learning time (the same figure the dashboard chart reads, `core_user_time_tracking`, over the last 90 days by default), courses in progress and completed, badges (Gamification plugin, when active), certificates, courses already recommended with their status, and a form to recommend a course for a gap |
| Role match | pick a company role; the people of the team are ranked by how closely their skills match it, as a range (confirmed to possible), with the reason in words |

## Rules it follows

* **One match.** The matching is the Talent Marketplace's own (`EvidenceResolver`, `MatchEngine`, its weights and settings), so a person has one match, not two. Missing data is "no data", never a gap. This plugin needs the Talent Marketplace.
* **Consent.** Skills a person lists themselves are used only when they agreed to share them in the Talent Marketplace (`tm_consent`). Otherwise only what the LMS verified (earned competences) counts.
* **No decisions.** A match is a guide for a conversation. No AI is used; the reasons are plain text made from the facts.
* **Recommendations** use the Course Recommendation plugin (Coursereco): the same table, e-mail and dashboard block ("Recommended by your supervisor"). The learner can accept or reject there; Manager Tools shows the status (rejected is shown as "Not interested"). A manager can recommend only to people of their team, and only open courses of their company.
* **Audit.** See `AUDIT.md`. Opening a person's page is recorded.

## Set-up

1. Install and activate it (after the Talent Marketplace) in the Plugin Manager. Settings: `managertools_enabled` (on), `managertools_close_percent` (75: a verified score at least this share of the level needed is shown as "one level short"), `managertools_hours_days` (90).
2. Give an administrator profile the permissions `view` and `manage` of "Manager tools" (Admin > Users > Administrators); a super administrator has them.
3. Make people managers and choose their teams.
4. The matrix needs company roles with required competences (Competences > Company roles) and, for suggested courses, courses linked to competences. The "My team" page tells a manager what is missing.

## Core files touched

* `lib/Processors/Access/ManagerteamAccessProcessor.php` and the entry `managerteam` in `config/multiuserselector.php`: the people selector reads and saves a manager's team through `ManagerTeamAccessModel`.

## Tests

```
php plugins/ManagerTools/tests/integration_mysql.php         # teams, tenants, audit (MySQL scratch database mgt_test)
php plugins/ManagerTools/tests/integration_skills_mysql.php  # matrix, role match, employee page, recommendations (scratch database mgt_skills_test)
php plugins/ManagerTools/tests/audit.php                     # AUDIT.md and the code list the same events
```
Both database tests use `MGT_DB_HOST`, `MGT_DB_PORT`, `MGT_DB_USER`, `MGT_DB_PASS` (defaults: 127.0.0.1, 3306, root, empty).
