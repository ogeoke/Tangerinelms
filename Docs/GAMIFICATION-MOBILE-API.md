# Gamification API for the mobile app

The learner's own Gamification (level, XP, badges, achievements, challenges, leaderboard, activity, notifications) for the mobile app. It gives the same figures as the learner screens of the LMS, from the same services (`plugins/Gamification`), so the app and the web never disagree.

Code: `api/lib/api.gamification.php` (the routes) and `plugins/Gamification/src/Integration/MobileApi.php` (what each route returns). Tests: `plugins/Gamification/tests/Infrastructure/MobileApiIntegrationTestCase.php`.

## How to call

Same as every Tangerine REST API: `https://<site>/api/gamification/<method>`, with the learner's token in the header `X-Authorization: FormaLMS <token>` (the token from `/api/auth/authenticate`). `use_rest_api` must be on. The learner is always the user of the token; no request carries a user id.

Every answer has this envelope:

```json
{ "success": true, "message": "Gamification overview fetched successfully", "data": { ... } }
```

and on a problem `{ "success": false, "message": "..." }` with the HTTP status below.

| Status | Meaning |
|---|---|
| 401 | no signed-in user |
| 403 | Gamification is switched off for this site/tenant, or the user has no "view" permission on it |
| 404 | the Gamification plugin is not active on this site; or the challenge does not exist (join) |
| 405 | a write endpoint called with GET |
| 409 | the action is refused now: a challenge not started, ended, full or not open to this learner; a reward the learner cannot have (not enough points, out of stock, not eligible); the message says why |
| 422 | a required value is missing |
| 503 | the Gamification tables are not installed yet |

The site's own words are used (the "XP" name is a setting): read `terminology` from `overview` and use the `*Label` fields where they exist.

## Endpoints

| Call | What it returns |
|---|---|
| `GET /api/gamification/overview` | The home card: `xp`, `xpLabel`, `terminology`, `level` and `nextLevel` (`id`, `number`, `name`, `minXp`, `icon`, `tone`), `levelProgress` (0-100) and `xpToNextLevel`, `badgeCount`, `badgesThisMonth`, `achievementCount`, `achievementsThisMonth`, `recentBadges` (4), `rank` (null when not ranked), `rankVisible` (false when the site hides standings from learners), `rankedTotal`, `streak` (null when the Streaks module is off), `featuredChallenge`, `resumeChallenge` (a challenge card or null), `recentActivity` (5 items) |
| `GET /api/gamification/badges` | `badges`: every visible badge with `id`, `name`, `description`, `requirement`, `icon`, `tone`, `rarity`, `image` (absolute address, empty when the badge has no picture: draw `icon`), `xpReward`, `xpLabel`, `earned`, `times`, `earnedAt`, `recent`; `counts` (`all`, `earned`, `recent`, `locked`), `recentDays` |
| `GET /api/gamification/achievements` | `achievements` with `id`, `name`, `description`, `icon`, `target`, `current`, `state` (`earned`, `in_progress`, `locked`), `tracked`, `xpReward`, `unlockedAt`; `earned` and `total` counts |
| `GET /api/gamification/challenges` | `active`, `upcoming`, `completed`: challenge cards (`id`, `title`, `description`, `type`, `icon`, `tone`, `section`, `statusLabel`, `joined`, `optIn`, `current`, `target`, `percent`, `progressLabel`, `goalLabel`, `rewardXp`, `rewardLabel`, `rewardBadge`, `startDate`, `endDate`, `completedAt`, `windowLabel`, `dateLabel`, `participants`, `participantsLabel`, `winner`, `closed`, `action` (`join`, `progress`, ...), `actionLabel`) |
| `POST /api/gamification/joinChallenge` | Body `id` = the challenge. Joins an opt-in challenge for the token's learner and returns `{ "challenge": <card> }`. Joining twice is the same participation. Progress and completion are never set by the app: they come from learning events in the LMS |
| `GET /api/gamification/standings?period=&q=&page=` | `period` (`all`, `month`, `week`; empty = the site's default), `q` = a name search, `page`. Answer: `period`, `periods`, `visibility`, `rows` (`rank`, `name`, `initials`, `level`, `xp`, `xpLabel`, `badgeCount`, `streak`, `streakLabel`, `isYou`), `you` (the caller's own row when it is not on this page, else null), `total`, `page`, `pages`. Names may be anonymised by the site's setting |
| `GET /api/gamification/activity?filter=&q=&limit=` | The learner's own history. `filter` = a key of `filters` (`all`, `xp`, `badges`, `achievements`, `levels`, `challenges`, `quizzes`, `polls`; anything else = `all`), `q` search, `limit` = rows to load (a multiple of 10: raise it for "load more"; `nextLimit` is null when there is nothing more). `items` have `id`, `type`, `icon`, `tone`, `title`, `detail`, `xpLabel`, `xpNegative`, `iso`, `dateLabel`, `timeLabel` |
| `POST /api/gamification/notifications` | The celebrations waiting for the learner (XP earned, level up, badge...): `notifications` with `id`, `type`, `title`, `message`, `icon`. **Each call claims what it returns**: an item is delivered once, so call it when the app opens or comes to the front, and show what comes back |
| `GET /api/gamification/rewards` | The points catalogue and what the learner has asked for: `balance` (`spendable`, `label`...), `rewards` (cards: `id`, `name`, `description`, `type`, `typeLabel`, `points`, `pointsLabel`, `image` (a picture address of this API: send the token header to load it), `instructions`, `stockLeft`, `stockLabel`, `minLevel`, `from`, `until`, `limit`, `canRedeem`, `state`, `reason` (why not, in words), `shortBy` (points missing), `afterLabel`, `confirmNote`, `uuid`), `summary` (`available`, `reserved`, `spent`, `earned`), `history` (the learner's requests with `status`, `statusLabel`, `statusHelp`, `pointsState`, `canCancel`, `timeline`), `gifts` (rewards won in challenges) |
| `POST /api/gamification/redeemReward` | Body `id` = the reward, `requestId` = a UUID the app makes for this tap (the reward card's `uuid` can be used), optional `note`. The points are reserved until an administrator decides. Sending the same `requestId` again is the same request (`created: false`). Answer: `created`, `redemption`. 409 with the reason when the learner cannot (not enough points, out of stock, not eligible) |
| `POST /api/gamification/cancelRedemption` | Body `id` = the request. Only the learner's own pending request; the points come back. Answer: `redemption` |
| `GET /api/gamification/rewardImage?reward=ID` (or `redemption=ID`, `award=ID`) | The picture itself (PNG, JPEG or WebP), for this learner only; supports `If-None-Match`. The `image` fields above point here |
| `GET /api/gamification/guide` | "How it works": points, badges, levels and rewards as configured on the site |
| `GET /api/gamification/polls` | `polls`: the learner's polls with their options, state and own answer |
| `POST /api/gamification/votePoll` | Body `id` = the poll and `options` (a list of option ids) or `rating`. One response per learner: a second vote answers `status: "already"`. Answer: `status` (`recorded` or `already`), `poll` (the updated card) |
| `GET /api/gamification/quizzes` | `quizzes`: the learner's quizzes with state, best score and attempts left. |
| `POST /api/gamification/quizStart` | Body `id` = the quiz. Starts an attempt: answers `quiz` (title, `questions` with their `options`, `secondsLeft`: **no answer key**) and `runToken`. Nothing is stored and no attempt is used until the answers are submitted. 409 when the quiz is not open, has no questions or the learner has no attempt left |
| `POST /api/gamification/quizSubmit` | Body `id`, `runToken` (unchanged, from `quizStart`) and `answers` = an object question id => chosen option id (for example `{"12": 40, "13": 44}`). The server decides the score, pass or fail and the XP. Answer: `status` (`recorded`, or `already` when this attempt was submitted before: the first result stands), `result` (`attempt`, `score`, `maxScore`, `pct`, `passed`, `perfect`, `xpEarned`) and `quiz` (the updated card). A token that was changed or is for another learner or quiz is refused (409). When the quiz's time limit has passed the answer is 409 with `expired: true`: start again, no attempt was used |

The older `GET /api/gamification/leaderboard` (built on the Tiga plugin) is unchanged for the app versions that already use it. New app work should use `standings`.

## Notes for the app developer

- Keys are camelCase. Dates are `YYYY-MM-DD` or ISO 8601; `*Label` fields are text ready to show, in the site's language settings.
- `rank`, `streak`, `featuredChallenge` and `resumeChallenge` can be null: draw nothing for them.
- Do not compute levels, progress or ranks in the app: show what the API says. The LMS is the only place that awards XP and badges.
- A quiz attempt is sealed in `runToken` (signed with a secret only the server knows), so nothing is stored between `quizStart` and `quizSubmit`: do not change or reuse the token, and show the countdown from `secondsLeft` only for display (the server checks the time).
