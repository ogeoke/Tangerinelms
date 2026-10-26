# Grade book (course report): every screen, icon and hidden page

The grade book is the page of a course where a teacher sees the scores of the learners. This document lists everything that can be clicked, what it does, who may use it, and what is written to the audit log. It was written by clicking through the whole of it on the local copy; what could not be tried is said at the end.

**How to open it.** Enter a course, then *Report card* in the course menu (address `index.php?r=lms/coursereport/coursereport`, in the LMS part). The page only works inside a course: opened without a course it shows no lines.

**Who may use it.** Two permissions of the module *coursereport*: **view** (see the grade book and its reports) and **mod** (change it). A sub-administrator who does not have *view all* sees only the learners they manage.

---

## 1. Overview tab: one line for each test or activity

| Column | What it means |
| --- | --- |
| Drag handle (arrows) | Drag a line up or down to change the order. The new order is **saved** at once (message "The new order is saved") and is the order of the columns in the Detail tab. |
| Activity | The title. Two tests of a course can have the same title. |
| Type | Test, Activity (added by hand) or SCORM result. |
| Maximum score / Required score / Weight | The highest score, the pass mark, and how much the line counts in the final score. |
| Show to user | Yes: the learners see their result of this line. |
| Use for final score | Yes: the line is counted when the final score is worked out. |
| Passed / Not passed / Not checked | How many learners; the number is a link to the list of those learners (when there is any). "Not checked" are results that wait for a teacher. |
| Average / Max score / Min score | Of the learners who finished. |
| Show in detail tab | Tick: the line is a column in the Detail tab. Saved at once; if it cannot be saved the tick goes back and a message says so. |
| Icons on the right | See below. |

**The icons on the right of a line** (each has a description when the mouse is over it):

| Icon | Shown for | What it opens |
| --- | --- | --- |
| Chart (bars) | Tests | *Questions of the test* (`testQuestion`): for each question, the share of the learners who gave each answer; the right answer has a tick; open-text and file questions have a plus to show the answers. |
| Pencil | Tests | *Edit the test in the grade book* (`testvote`): weight, show to user, use for final score, and the score, date and comment of each learner, with Show answer, a chart (if the test has charts) and Reset. |
| Pencil | Activities and SCORM results | *Edit the activity* (`modactivityscore`): title, scores, weight and the score of each learner. |
| Bin | Activities and SCORM results | *Delete the activity* (`delactivity`): a page asks "Are you sure?"; Submit deletes it and its scores, Cancel goes back. Tests cannot be deleted here. |

**New activity** (button above the table, with a menu):
- *Add new activity* (`addactivity`): title, max score, required score, weight, show to user, use for final score. A title left empty becomes "No title". Wrong numbers (a text, a pass mark above the maximum) are refused with a message.
- *Add SCORM results* (`addscorm`): choose a SCORM item of the course whose results become a line.

## 2. Detail tab: one row for each learner

| Control | What it does |
| --- | --- |
| *Show* (level) | Shows the learners of one level in the course only (student, tutor, teacher...). |
| *Edition* | Only for a course with editions: shows one edition. Hidden when there are none. |
| Search, Search, Clear | Type a name, user name or e-mail and press Enter or Search; Clear shows everyone. |
| **Export as CSV** | Downloads the whole grade book (max score, pass mark, weight, who sees each line, and the scores of all learners) as a CSV file for Excel (`export`). Green, like the other main buttons. |
| Drop-down next to "Students" | What is shown next to the name (e-mail, user name, last access, the extra fields of the user). |
| Columns | One per line that has *Show in detail tab* ticked, in the saved order; a tick or the score; a link opens *Test report* (`testreport`) with the attempts of the learner. |
| Camera button | Only for a **proctored test** the learner has attempted: opens *Proctoring Violation Summary* (tab switches, no face, several faces, several monitors, with the time of each). |
| Eye button / Proctoring column | Only when a recording exists: plays it (through the Proctoring controller, which checks who asks and records who watched). |
| **Final score** and its three icons | See below. |
| Pages (1, 2, ...) | 50 learners to a page. |

**The three icons of the Final score** (the final score of a learner is worked out from the scores and weights of the lines that are used for the final score: sum(score x weight) / sum(max score x weight) x the maximum of the final score):

| Icon | Name | What it does | Asks first? |
| --- | --- | --- | --- |
| Calculator | Round | Rounds the saved final scores to whole numbers (`roundreport`). | Yes |
| Circular arrows | Recalculate | Works out the final scores again from the scores and weights, **replacing the saved ones, also the ones typed by hand** (`redofinal`). | Yes |
| Pencil | Edit by hand | Opens *Final score* (`finalvote`): the maximum, the pass mark, show to user, and a score, date and comment for each learner. | No (it is a form) |

## 3. The pages behind the grade book ("hidden pages")

All are in the controller `appLms/controllers/CoursereportLmsController.php` and are opened as `index.php?r=lms/coursereport/<name>` inside a course.

| Name | Permission | What it is | How you get there |
| --- | --- | --- | --- |
| `coursereport` | view | The grade book itself (the two tabs). | Course menu |
| `getDetailCourseReport` | view (ajax) | Gives the Detail tab its rows; also does the round and recalculate when asked. | Detail tab |
| `getUserFieldsSelector` | view (ajax) | The list for the drop-down next to "Students". | Detail tab |
| `setVisibleInDetail` | mod (ajax) | Saves the tick *Show in detail tab*. Only a line of this course. | Overview tick |
| `saveOrder` | mod (ajax) | Saves the order of the lines after a drag; gives the places the lines had again in the new order, so the final score line keeps its place. Audit event `gradebook.reordered`. | Drag handle |
| `testvote` | mod | Edit a test: see above. Includes *Reset* of a learner's attempt (deletes it so they can take the test again; audit `gradebook.test_reset`) and saving the scores (audit `gradebook.score_changed`, `gradebook.updated`). | Pencil on a test |
| `testreview` | mod | The answers of a learner in one attempt, and the deletion of an attempt from the history (audit `gradebook.test_attempt_deleted`). | Show answer in `testvote`; the two icons in `testreport` (statistics = review, bin = delete) |
| `testdelete` | mod | An older confirmation page to delete an attempt of the history (the bin in `testreport` now goes through `testreview`). | Address only |
| `testreport` | view | The attempts of one learner in one test (date, score), with links to review or delete. Needs a test that keeps the history of the answers for the review link. | Link in a Detail cell |
| `scormreport` | view | The history of the scores of a learner in a SCORM item. | Link in a Detail cell of a SCORM line |
| `testQuestion` | view | Statistics of the questions of a test (chart icon). | Chart icon |
| `extendedQuestDetails`, `fileUploadQuestDetails` | view (ajax) | The text answers or the uploaded files of one question, for the plus in `testQuestion`. | Plus in `testQuestion` |
| `testQuestionOld` | view | The old version of the statistics page (not linked any more). | Address only |
| `testDetail` | mod | A table of the answers of each learner to each question of a test (not linked from the grade book). | Address only |
| `showchart` | view | A chart of the answers of a learner (needs the **pChart library**, see "Known gaps"). | Chart icon in `testvote` for a test with charts |
| `addactivity` / `modactivity` | mod | The form to add or change an activity. | New activity |
| `addscorm` / `modscorm` | mod | The form to add the results of a SCORM item as a line. | New activity |
| `modactivityscore` | mod | Edit an activity and the scores of the learners. | Pencil on an activity |
| `delactivity` | mod | Confirm and delete an activity. | Bin on an activity |
| `finalvote` | mod | Edit the final score by hand. | Pencil in the Final score |
| `redofinal`, `roundreport`, `roundtest`, `movereport` | mod | **Not pages**: they are the actions behind the Recalculate and Round icons (`redofinal`, `roundreport`) and the old arrows to move a column (`movereport`, replaced by the drag handle). `roundtest` rounds the scores of one test. Opened by address they stop with an error. | Icons |
| `export` | view | The CSV file. | Export as CSV |

The *Results* link of a learner (the page of one attempt with the summary cards and the review of the answers) is described in `Docs/CHANGES.md` ("Test result page").

## 4. Audit log (category *gradebook*)

`gradebook.reordered` (the lines were dragged, or moved), `gradebook.updated` (a line was saved), `gradebook.score_changed` (scores of learners were changed; old and new), `gradebook.scores_rounded`, `gradebook.final_recalculated`, `gradebook.test_reset` (an attempt of a learner reset), `gradebook.test_attempt_deleted` (an attempt deleted from the history). Adding and deleting an **activity** are written to the older *activity log* (`core.logger.activitylog`), not to the audit log: see "Known gaps".

## 5. Known gaps (not changed, to decide)

- **Charts**: the chart pages (`showchart`, and the chart of a test that has charts switched on) need the pChart library (`appCore/addons/pchart`), which is not in this copy. The page now says so instead of stopping with an error. If charts are to be sold, the library has to be added.
- **Activities** are not in the audit log (see above).
- On this copy `testvote` did not list a user who is level 7 in the course (a teacher who takes the test), while the Detail tab did; the rule of the list (`getSubscribed`) was not changed.
- **Not linked any more**: `testQuestionOld`, `testDetail`, `movereport`, `modscorm` can be opened only by address.

## 6. What could not be tried

The real mouse drag of a line (the save was tried by calling what the drag calls), a test with charts, and a SCORM line with results. The pages that need finished attempts (`testreview`, `testreport` with several attempts, the Show answer button) were read in the code and loaded without data; the misspelt status that showed their buttons for unfinished attempts was fixed and checked by a test.
