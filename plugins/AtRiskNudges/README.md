# At-risk Nudges (1.0.0)

Lists learners likely to miss a course deadline, with a drafted reminder. Nothing is sent until approved.

- **Due date:** the earliest of the enrolment expiry, the course end date, and first access plus "days to complete". Courses with none are never listed.
- **Levels:** overdue (up to 90 days); not started with 3 / 7 / 14 days left (High / Medium / Watch).
- **Screens:** no menu entry of its own. A tab of Admin > Admin Insights; a "Team reminders" tab of Manager Tools' "My team" for managers.
- **Sending:** Event Manager event `AtRiskNudge` (e-mail, template "At-risk Nudges: deadline reminder") and a "Deadlines" tab under the bell.
- **With Course Reminder:** that plugin keeps sending its scheduled course e-mails. This list shows when it last wrote to the learner, and does not send on the same day.
- **Daily run:** scheduler task "At-risk Nudges Task". The super administrator can also press "Check now".
- **AI:** needs the Knowledge AI Assistant. Settings are on its Settings tab ("At-risk reminders"). "Improve wording with AI" uses its provider, key, allowance and usage count; without AI the standard message is used.
- **Audit:** events are listed in `plugins/KnowledgeAssistant/AUDIT.md`.

Test: `php plugins/AtRiskNudges/tests/rules.php`
