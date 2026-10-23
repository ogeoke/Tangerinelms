# Course help API (for the mobile app)

For **learners** only. The Course Creator, the unanswered-questions list, the usage screen and the AI settings are administrator work and stay in the LMS; there is no mobile API for them.

The code is `api/lib/api.course-assistant.php` (class `Course_assistant_API`). It is a thin layer over the same service the web panel uses, so the rules are the web's rules: the learner must be enrolled in the course, only that course's lessons are used, a request for test answers is refused, and a practice quiz never repeats a real test question.

## Calling it

Sign in the way the app already does for the Knowledge AI API (the LMS REST token). The learner is the one the token belongs to; a user id in the request is ignored.

    POST {site}/api/course-assistant/status        course_id=12
    POST {site}/api/course-assistant/ask           course_id=12&question=...&mode=auto

GET works too. The parameters can be a form, a query string or a JSON body (`Content-Type: application/json`). Every answer is one complete reply (no streaming).

Every reply is `{ "success": true|false, "message": "...", "data": {...} }`. Errors are `{ "success": false, "message": "text safe to show", "error": { "code": "..." } }` with the HTTP status below.

## status

Parameter: `course_id` (a whole number).

    {
      "success": true,
      "data": {
        "enabled": true,
        "course_id": 12,
        "course": "Fire safety",
        "readable": true,                 // false: only lesson titles can be seen, so summary and quiz will not work
        "lessons": [ { "id": 301, "title": "Evacuation", "readable": true } ],
        "modes": ["auto", "ask", "summary", "quiz"],
        "max_question_length": 1000,
        "supports_streaming": false
      }
    }

Use it to decide whether to show the assistant in a course. The first call for a course may take a moment while the lessons are read.

## ask

Parameters: `course_id`, `question` (needed for `auto` and `ask`; at most 1000 characters), `mode` (`auto` by default; `ask`, `summary` or `quiz`).

    {
      "success": true,
      "data": {
        "course_id": 12,
        "mode": "ask",                    // what was done: ask | summary | quiz | refused
        "answer": "Everyone goes to the assembly point ...",
        "readable": true,
        "sources": [ { "id": 301, "title": "Evacuation" } ],   // the lessons used; id is the lesson (learning object) id, for opening it in the app
        "quiz": []                        // only for mode "quiz"
      }
    }

- `mode: "refused"` is a normal reply (HTTP 200): the learner asked for the answers to a test, or a test is in progress. `answer` has the words to show.
- A question the course does not cover is a normal reply: `answer` says so and `sources` is empty.
- `quiz` is a practice quiz, not recorded anywhere: `[ { "question": "...", "options": ["a","b","c","d"], "answer": 0, "explanation": "..." } ]` where `answer` is the index (0 to 3) of the right option. The app marks it itself.
- The text is plain text (it may have line breaks and "- " list lines), not HTML.

## Conversations: history, conversations and clear

    POST {site}/api/course-assistant/history          course_id=12 [conversation_id=7]
    POST {site}/api/course-assistant/conversations    course_id=12
    POST {site}/api/course-assistant/clear            course_id=12 [conversation_id=7]    (POST only)

The assistant remembers what a learner asked in a course, so that a follow-up ("and what about the lift?") is understood. A learner can keep several separate conversations in a course (10 at most by default, `max_conversations`), for example one for each subject. They are the learner's own: shown to that learner only, never to an administrator, and personal details (e-mail addresses, web addresses, telephone numbers, long numbers) are taken out before they are kept. The platform keeps them for a number of days (30 by default; 0 = nothing is kept and every question stands alone).

- **`ask`** takes an optional `conversation_id`: a number = add to that conversation; `new` = start a new one; nothing = the conversation used last (or a first one). The answer says which one it went to (`data.conversation_id`; `null` when nothing is kept). Only the earlier messages of that conversation go to the AI.
- **`conversations`** returns `{ "enabled": true, "days": 30, "max_conversations": 10, "conversations": [ { "id": 7, "title": "What do I do when the alarm...", "updated": "2026-10-18 10:15:00", "messages": 4 } ], "course_id": 12 }`, the one used last first. The title is the first question, shortened.
- **`history`** returns the same, plus `conversation_id` (the one shown: the one asked for, or the one used last) and its `messages` (`[ { "role": "user", "text": "..." }, { "role": "assistant", "text": "..." } ]`, oldest first, up to 40). Show it when the learner opens the assistant or picks a conversation. `status` also says `memory`, `memory_days` and `max_conversations`.
- **`clear`** deletes one conversation (`conversation_id`) or, with none, all of the learner's in this course (`{ "deleted": 8 }` messages). Starting a new conversation needs no call: send `conversation_id=new` with the next question. At the limit it is refused with `CONVERSATION_LIMIT`: let the learner delete one first.

Practice quizzes, refused requests for test answers and failed answers are never kept. Using a conversation adds to the tokens of an answer (the last 6 exchanges of that conversation go with a new question).

## Errors

| HTTP | `error.code` | When |
| --- | --- | --- |
| 422 | `INVALID_REQUEST` | no or bad `course_id`, empty or too long question, unknown mode |
| 403 | `NOT_ENROLLED` | the learner is not enrolled in the course (or it is not open) |
| 409 | `NOT_READABLE` | summary or quiz asked for a course whose lessons cannot be read |
| 429 | `DAILY_LIMIT` | the learner has used the day's AI tokens (`knowledgeassistant_course_daily_tokens`); the message says to come back tomorrow, the app may translate it by the code |
| 429 | `RATE_LIMITED` | the learner reached a limit (5 questions a minute, 30 an hour, 100 a day, by default; the message says which), or the AI provider's own limit |
| 503 | `ASSISTANT_UNAVAILABLE` | the course help is switched off on this site |
| 503 | `AI_PROVIDER_UNAVAILABLE` | the AI is not configured, cannot be reached, or the site's monthly allowance is used |
| 503 | `QUIZ_UNAVAILABLE` | a quiz could not be written this time; try again |
| 404 | `PLUGIN_UNAVAILABLE` | the Knowledge AI Assistant is not active on this site, or its course help is switched off |
| 404 | `CONVERSATION_NOT_FOUND` | `conversation_id` is not one of this learner's conversations in this course |
| 409 | `CONVERSATION_LIMIT` | the learner already has the most conversations allowed; delete one to start another |
| 405 | `METHOD_NOT_ALLOWED` | `clear` was not sent as a POST |
| 409 | `REQUEST_CONFLICT` | anything else the service refuses; `message` says why |

`message` is always safe to show. It never holds a key, an address or a technical detail.

## What the server keeps

The count of tokens used (Usage and limits tab) and an event with the course and the mode, never the question or the answer. If the platform administrator has set a number of days for unanswered questions (off by default), a question the course could not answer is kept cleaned (links, e-mail addresses and numbers replaced), without who asked, so the course author can write an answer.

## Tests

`tests/cloud-docker/run_course_assistant_api.php` (branch `test/cloud-docker-harness`) runs the real class over HTTP on MySQL 8 and SQL Server 2022 with a stand-in model server.
