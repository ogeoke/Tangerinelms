# Talent Marketplace: audit log events

Every event is written to the LMS audit log (Admin > Audit log) with the category `talent_marketplace`. An event says WHAT was done and to WHICH thing (a vacancy, an application, a count); never the words a person typed (a note, a statement, a title or a skill name is not recorded).

| Event type | When | Context |
|---|---|---|
| `talent.vacancy_created` | HR saves a new vacancy | number of requirements |
| `talent.vacancy_updated` | HR changes a vacancy | number of requirements |
| `talent.vacancy_published` | a vacancy is published | |
| `talent.vacancy_closed` | a vacancy is closed | |
| `talent.vacancy_cancelled` | a vacancy is cancelled | |
| `talent.application_submitted` | an employee applies (or applies again) | |
| `talent.application_withdrawn` | an employee withdraws | |
| `talent.application_status` | a reviewer moves an application (the action name says which: `talent.application_shortlisted`, `_selected`, `_declined`, `_in_review`) | from and to status |
| `talent.consent` | an employee allows or stops the marketplace using their skills (`talent.consent_given`, `talent.consent_withdrawn`) | |
| `talent.skills_suggested` | AI suggested competences for typed skills | number of skills |
| `talent.skill_links_decided` | one or several suggestions approved or rejected | numbers approved and rejected |
| `talent.settings_updated` | the marketplace settings are saved | the changed settings, old and new value |
| `talent.plan_course` | an employee adds a course to (`talent.plan_course_added`) or removes it from (`talent.plan_course_removed`) their development plan | course, competence and vacancy ids |
| `talent.plan_summary` | the daily summary of the development plans was handled for a client (`talent.plan_summary_sent`) | number of courses, result (sent, disabled, nobody, failed) |
| `talent.skill_link` | an administrator links a skill that no competence stood for to a competence (`talent.skill_linked`) | competence id |
| `talent.candidate_invited` | HR invites a recommended employee to apply (an event e-mail, once per employee and vacancy; no application is made) | the vacancy id |
| `talent.applicants_exported` | HR exports the applicants of a vacancy to a spreadsheet (CSV) | the vacancy id, number of rows |
| `talent.key_role` | HR marks (`talent.key_role_marked`) or unmarks (`talent.key_role_unmarked`) a company role as a key role | the role id |
| `talent.recommendations_viewed` | HR opens the recommended employees of a vacancy (Applications page or vacancy form) | the vacancy id, number of people shown |
| `talent.pool_viewed` | HR opens the Talent pool | number of key roles |
| `talent.pool_checked` | the key roles were checked for readiness (HR pressed *Check now*, or the daily task) | key roles, changes, roles without a successor |
| `talent.path_added` | an employee adds the courses of a path to a role to their plan (each course is also `talent.plan_course_added`) | the role id, number of courses |
