# Manager Tools: audit log events

Every event is written to the LMS audit log (Admin > Audit log) with the category `manager_tools`. An event says WHAT was done and to WHOM (the people are listed as related users); never the words a person typed or what was shown on a screen. A test (`tests/audit.php`) fails when the code and this list differ.

| Event type | When | Context |
|---|---|---|
| `manager_tools.manager_added` | an administrator makes a person a manager | the person |
| `manager_tools.manager_removed` | an administrator takes a person out of the managers (their team choices go with it) | the person |
| `manager_tools.team_changed` | the choices that make up a manager's team were changed with the people selector (a save that changes nothing writes nothing) | the manager; number of choices added and removed; number of people in the team now |
| `manager_tools.team_viewed` | a manager opens "My team" (the team skills) | the manager; number of people in the team |
| `manager_tools.employee_viewed` | a manager opens the page of a person of their team | the manager and the person |
| `manager_tools.role_match_viewed` | a manager looks for people for a company role | the manager; number of people; the role id |
| `manager_tools.course_recommended` | a manager recommends courses to a person of their team (the recommendation itself is also logged by the Course Recommendation plugin as `course_recommendation.created`) | the manager and the person; number of courses |
