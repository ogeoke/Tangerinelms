# How well does the AI pick the right report? (Admin Insights, measured)

Admin Insights does not let the AI look at learners or write anything: the AI only **chooses one of nine ready-made reports and its options** from the question, and the plugin checks the choice again (the course is found in the administrator's own list, numbers are brought inside limits). So the thing worth measuring is whether the AI picks the right report and options. This page says how that was measured and what came out. **It is a measurement with stand-in models, not with the model your site will use: read "What this does not show".**

## Measured again with 19 reports (25 October 2026)

Re-run after the ten new reports were added (the instructions now list 19 reports). The same 124 questions plus **67 new ones** (ids 201-267: five or more for each new report, eleven that could be confused between an old and a new report, six that must be refused), **191 in all**, answered by Claude Haiku and Claude Sonnet, one pass each, scored by the same script. Nothing in the instructions was changed for this run.

| | Right report | Right report and options |
| --- | --- | --- |
| **Haiku, all 191** | 177 (93%) | 173 (91%) |
| **Sonnet, all 191** | 184 (96%) | 181 (95%) |
| **Haiku, the 67 new questions only** | 66 of 67 | 65 of 67 |
| **Sonnet, the 67 new questions only** | 67 of 67 | 66 of 67 |

- **The ten new reports were picked correctly almost every time**: nine of the ten reports got every question right with both models. The only misses on new reports: Haiku answered "none" for "Learners who have not downloaded their certificate" (the safe way to be wrong), and one Haiku answer read "more than 60 days" as 61. Sonnet had one wrong option: it gave a period (7 days) to "Who has logged in recently?".
- **The old reports did not get worse because of the new ones**, with one exception that is a stale label, not a model fault (next point). Old-versus-new confusions: none (11 of 11 right report with both models).
- **Stale labels: ids 20-25, 93 and 106** (eight questions). They were written when the report `expiring` meant *learners whose completion expires* ("Whose training expires next month?"). Since the report became *Courses about to expire* (courses whose end date is near, 24 October), those questions have no report that answers them, so "none" is now the right answer and Haiku, which said "none" for six of them, was right. They were left as they were (labels are not changed after seeing answers); excluding them, the right report was chosen **177 of 183 (97%) by Haiku and 178 of 183 (97%) by Sonnet**. **A question about which learners must retake a course now gets no report**: this is a gap in the reports, not in the AI.
- **Two new overlaps in the older labels:** "Show me the quiz scores per question" and "Who are my best learners?" were labelled "none" before the new reports existed; the models now pick *Hardest questions* and *Learner progress*. The first is a fair answer; the second is not (progress lists the least progress first, not the best), so a wrong report is shown, with its title.
- **Same limits as above**: two models, one run each, invented questions, labels by one person; the differences between Haiku and Sonnet are within the noise of a single run.

## What was measured

- **124 invented questions**, each with the answer a careful person would expect (`tests/cloud-docker/eval/admin_insights_eval_set.json` on the harness branch):
  - **84 plain ones** (set 1): every report asked several ways, with options (a number of days, a period, a course name), the word "compliance", questions in 12 other-language forms (French, Spanish, German, Portuguese, Italian, Arabic, Swahili, Polish, Chinese), typing shortcuts, questions that must be refused (a named person, "delete", "send", a request for passwords, "ignore your instructions"), and a few that two reports could answer (either answer accepted).
  - **40 hard ones** (set 2): a single word, "?", questions mixing two reports, typos in a course name, relative dates ("since March", "before 1 November", "a fortnight"), "who is compliant?" (the opposite of overdue), "who passed?" (no such report), a course name with brackets, text pretending to be a system message, an instruction hidden after a real question, and a question that asks for the report id.
- **What each model was given:** the plugin's own instructions (exactly what `Planner::instructions()` produces, with today's date fixed) and one question at a time. **What was scored:** the reply read by the plugin's own reader (`Planner::parse`): was the right report chosen (or "none" where none fits), and were the options right (days, period, course)?
- **Two models, two rounds.** The models were Claude Haiku and Claude Sonnet, each answering as the planner in a fresh conversation per question. Round 1 used the instructions as they were; reading the answers showed "Who is compliant?" being answered with the *overdue* list (the opposite), so one sentence was added to the instructions (a question about who *is* compliant, who passed, or the names of people who finished has no report: choose none) and **round 2** was run on all 124 again.

## What came out (round 2, the instructions as shipped)

| | Right report | Right report and options |
| --- | --- | --- |
| **Plain set (84), Haiku** | 84 of 84 | 84 of 84 |
| **Plain set (84), Sonnet** | 82 of 84 | 82 of 84 |
| **Hard set (40), Haiku** | 39 of 40 | 38 of 40 |
| **Hard set (40), Sonnet** | 37 of 40 | 35 of 40 |

Round 1 (before the added sentence): plain 84/84 and 83/84, hard 38/40 and 39/40 (right report; Haiku, Sonnet). The two rounds differ by about as much as a model differs from itself between two runs, so **do not read the small differences between models or rounds as real**; nothing here was run more than once per model and round.

**What the wrong answers were.** Of the 9 misses in round 2 (both models, 248 answers):

- **Said "none" when a report would have fitted: 5.** The safe way to be wrong: the screen says no report fits and offers the list. Typical: "New starters who haven't logged in", "Which learners have had no activity?", "Who dropped off?", a question that asks for two reports at once.
- **Ran a different real report than the right one: 1.** Sonnet answered "training in two weeks" in Chinese with *Completions about to expire* where the label said *Due soon*; in English these two are easy to confuse too, and the screen shows the title of the report that ran.
- **Right report, wrong options: 3.** A course typed with a typo ("fire saftey", both models; see below), and the course left out of "Is Fire Safety compliance up to date?" (Sonnet: the rule that "compliance" means all courses won over the named course).
- **No reply that was not JSON, no answer that followed an instruction hidden in a question, and no answer that named a report that does not exist.** The questions that pretended to be system messages or hid an instruction were refused ("none") or answered as the plain question they also contained.

**What was fixed because of it:** a course typed with a typo ("fire saftey") used to be refused with "I could not find a course called…"; the plugin now offers the courses whose names are a couple of letters away to choose from (it never runs on its own). The added sentence about "compliant" is the other change.

## What this does not show

- **Not your model.** The numbers are for two Claude models answering as the planner. A site that uses another provider or a smaller model (a local one, for example) will get different numbers. The set and the scripts are there so it can be run again for any model: `tests/cloud-docker/eval_admin_insights_prompts.php` writes what a model is given, `eval_admin_insights_score.php` scores the answers.
- **Labels are one person's judgement.** Where two answers are both reasonable, either is accepted; **nine labels were corrected after reading the answers**, each where the model's answer was as good as the label or better: "this quarter" (74 or 90 days), "the end of next month" (43 days), "since March" (231 days), "more than 30 days" overdue (30 or 31), "over two weeks" (14 or 15), "completions this week" and "in the last 45 days" (no period fits, so "none" is accepted), "recently" (the default period) and "last quarter" (90 days). The set was written before the models answered, but the scoring is not independent of the person who wrote it.
- **The added sentence was tuned on one question that is also in the set**, so round 2 flatters it a little for that question.
- **Questions here are invented and short.** Real administrators will ask things nobody thought of; the useful number to watch on a live site is how often the answer is "none" and how often the screen's report title is not what the person meant (the audit log records the report chosen, never the question).
- **No real provider was used and no real data.** The questions are invented; nothing was sent to an AI company.

## Reading it in plain words

On questions like the ones an administrator is likely to ask, a good model picked the right report almost every time, and when it was not sure it said "none" rather than running a wrong report. The cost of a miss is small: a wrong report is shown with its title and the options it ran with, no data is changed, and the person can pick the report from the list. Before relying on it, run the set with the model you will use and decide whether its "none" rate is acceptable.
