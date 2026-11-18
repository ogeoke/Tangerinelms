# Proctoring 2.0 — Review & Upgrade Proposal

Status: proposal · Scope: `plugins/Proctoring`, plus the core touchpoints that call it.

---

## 1. How it works today (v1.0)

| Stage | Where | What happens |
|---|---|---|
| Per-test switch | `appLms/modules/test/test.php:796-877`, `test_options.html.twig:171` | Core reads and writes `learning_test.enable_proctoring` by building raw SQL |
| Intro page | `do.test.php:203` → `Proctoring::getProcturingRuleGui()` | Shows the rules, the consent checkbox and the camera/mic test modal |
| Play page | `do.test.php:605-917` → `Proctoring::startProctoring()` | Hides the test, opens a **popup** (`proctoring-viewer.html`) that records screen and/or camera with `MediaRecorder` (60 s chunks), and holds the timer until the popup posts `startTimer` |
| Chunks | `lib.proctoring.js` → `lms/proctoring/saveChunk` | Uploaded with SHA-256 and retries to `files/lms/proctoring/tmp/{idTrack}/{token}/` |
| Detection | `proctoring.js` (parent page) | Tab switch, face (face-api tiny detector) and multi-monitor checks; each hit → `reportviolation` |
| Submit | `stopTestandEndRecording()` → popup `onstop` → `saveChunkPath` → form submit | A `core_chunk_path` row is written **only now** |
| Merge | `scheduler/Tasks/ProctoringMergeTask` (every 5 min) → `cron/cron.proctoring.php` | Joins the chunks into `files/lms/proctoring/active/*.webm` and sets `learning_testtrack.proctoring_video_path` |
| Review | `CoursereportLmsController:703-925` | Video link and violation summary modal (`getViolations`) |

Core knows the plugin by name in **6 places** (`do.test.php` ×3, `test.php` ×2, `lib.test.php`, `CoursereportLmsController`). It uses `PluginManager::get_plugin('Proctoring')` and calls plugin methods directly. No `Events::trigger` is involved.

---

## 2. Findings

### Critical: bugs and security problems (fix these first, whatever happens to 2.0)

1. **Almost all of `proctoring.js` sits inside a `message` listener** (`proctoring.js:100-821`). The outer listener registers *another* inner listener on every message. As a result:
   - `startProctoringViolations`, `handleErrors`, `showError`, `reportViolation` and `enterFullscreen` are not defined when the page loads. On test page 2 and later (popup already streaming), the `DOMContentLoaded` handler (line 81) throws a `ReferenceError`, so **no detection runs after the first page**. `loadProctoringWindow` also calls `showError` and would throw.
   - Each message adds one more handler, so `markLastChunkInDb` can run N times. That writes duplicate `core_chunk_path` rows, and the duplicate merges fail.
2. **The client can wipe its own violations.** `reportviolation` accepts `clear_previous` from the browser and runs `DELETE FROM proctoring_violations WHERE testtrack_id=…` (`ProctoringModel.php:41`). The JS also sends `clear_previous: true` on the first report of **every page load**, so the violations from earlier pages are deleted on every page navigation, even without tampering.
3. **IDOR on `getViolations`.** It has no ownership or role check (`ProctoringController.php:168`). Any logged-in user can read the violations of any attempt.
4. **XSS:** `proctorUserName` is concatenated into a JS string literal without escaping (`Proctoring.php:136`). A name containing `"` breaks out of the string.
5. **Fatal error on a dead path:** `mergeRecordingChunks()` in the controller calls `ProctoringLogger::logMergeOperation()`, which does not exist. `saverecording` (base64 upload) and `updateDatabaseRecord()` (references columns that don't exist) are dead code as well.

### Integrity and reliability

6. **Recordings are lost on a crash.** The session is registered (`saveChunkPath`) only at submit. If the browser crashes or closes, or the popup is closed, the chunks stay orphaned in `tmp/` forever and nothing reports them. Rows stuck in `processing` are never retried.
7. **The server trusts the client's time:** `violation_time` is the browser clock.
8. **Violations flood the table:** `blur` and `visibilitychange` both fire on a single tab switch, with no debounce. Every hit is one row and one modal.
9. **The multi-monitor check practically never fires:** `screen.availWidth > screen.width` is false on real setups. `screen.isExtended` (Window Management API) is the correct signal.
10. **Face detection** loads 4 models but uses only the tiny detector. It also opens a **second** camera stream in the page while the popup already holds one. The `Proctoring_violation_interval` fallback is `5000` and is then multiplied by 1000, which gives about 83 minutes.
11. **Schema drift:** `core_chunk_path.idTrack` is `VARCHAR` on MySQL and `INT` on MSSQL. The violation types are a SQL `ENUM`/`CHECK`, so adding a type needs a schema change. The stats query reads `noiseDetected`, which is never selected.

### Design

12. **Violation types are hard-coded in 5 places:** SQL, the controller whitelist, the model messages, the JS messages and the stats SQL.
13. **Global settings only.** A test can only turn proctoring on or off; there is no per-test choice of detectors, thresholds or consequences.
14. **No lifecycle in the data.** There is no session entity; state is split across `learning_testtrack.proctoring_video_path`, `core_chunk_path` and `proctoring_violations`.
15. **No cleanup:** resetting or deleting an attempt leaves its violations and video behind. `uninstall()`/`deactivate()` are empty, and there is no retention policy.
16. **No i18n:** UI strings are hard-coded in English even though `translations/lang[english].xml` exists.
17. **Schema is changed with `ALTER` inside `install()`** rather than through the repo's Doctrine `Migrations/`.

---

## 3. Target design (v2.0)

### 3.1 Principle

Core **emits events at test lifecycle points** and never names the plugin. The plugin **listens** (in `plugins/Proctoring/Event.php`, loaded automatically by `PluginManager`, the same pattern as Gamification and Tiga). The plugin also **emits its own events** for the logger, notifier, Gamification, webhooks and so on.

`Events::trigger()` returns the `GenericEvent` arguments, so a listener changes the outcome with `$event->setArgument(...)` and core reads the returned array. No new event infrastructure is needed.

### 3.2 Core → plugin hooks (new core triggers)

| Event | Fired in | Payload (in → out) | Replaces |
|---|---|---|---|
| `lms.test.options.render` | `test.php` options form | `id_test`, `sections[]` → listeners append `{title, html}` | `test.php:796-816` + twig block at `:171` |
| `lms.test.options.saved` | `test.php` after test update | `id_test`, `request` | raw `enable_proctoring` SQL at `test.php:873-903` |
| `lms.test.intro.render` | `do.test.php` `intro()` | `object_test`, `id_track`, `html[]`, `can_start` (bool) | `do.test.php:203-209` |
| `lms.test.play.render` | `do.test.php` `play()` | `object_test`, `id_track`, `page`, `html[]`, `defer_timer` (bool), `submit_js` (string) | `do.test.php:605-611, 727, 789, 916` |
| `lms.test.track.reset` | `resetTrack()`, `deleteUserReport()` | `id_test`, `id_track`, `id_user` | (none: data currently orphaned) |
| `lms.coursereport.test.cell` | `CoursereportLmsController` per student/test | `id_track`, `id_user`, `actions[]`, `modals[]` | `CoursereportLmsController:703-717, 925` |

**Reuse existing core events** (no change needed):
- `lms.test.play.test.dispatch` (`action_show_result` / `action_time_elapsed`) → end the session **server-side**. Today this depends on the JS reaching `saveChunkPath`.
- `lms.test.complete` → finalise the risk score and emit `proctoring.session.ended`.

`lib.test.php:126` (selects `proctoring_video_path`) is deleted. The plugin reads its own table.

### 3.3 Plugin → world events (emitted by Proctoring)

| Event | When | Payload |
|---|---|---|
| `proctoring.session.started` | Server issues a session at play start | `session_id, id_track, id_user, id_test, modes[]` |
| `proctoring.violation.recorded` | After debounce, persisted | `session_id, type, severity, occurred_at, count_for_type` |
| `proctoring.violation.threshold_reached` | Count ≥ per-test threshold | `session_id, type, count, action` (`warn` / `flag` / `auto_submit`) |
| `proctoring.session.ended` | Submit, time-out, screen share stopped, or abandoned | `session_id, reason, risk_score` |
| `proctoring.recording.ready` / `.failed` | Merge task result | `session_id, path, size, duration` / `error` |
| `proctoring.detectors.collect` | Building the runtime config | `detectors[]`: other plugins can add `{type, label, severity, js}` |

`proctoring.detectors.collect` is the extension point. It replaces the hard-coded enum: a new violation type becomes a listener, not a schema change.

### 3.4 Client-side contract

- A single module `window.Proctoring` (no globals such as `faceDetection` or `recordingMode`). Its config is injected as one `json_encode`d object (this also fixes XSS #4).
- Detector registry: `Proctoring.registerDetector({ type, start(ctx), stop() })`. `ctx.report(type, meta)` debounces per type (configurable window, default 10 s).
- DOM events on `document` that other scripts can use: `proctoring:ready`, `proctoring:violation`, `proctoring:recording-stopped`, `proctoring:submit-requested`.
- One camera stream, owned by the popup and shared to the detector through `window.opener` (no second `getUserMedia`).
- `screen.isExtended` + the `change` event for monitors. One `visibilitychange` handler for tab switches (drop the `blur` double-fire).

### 3.5 Data model (Doctrine migration, both drivers)

```
proctoring_session      id, id_track, id_user, id_test, token (server-issued), status
                        (active|ended|merging|ready|failed|abandoned), end_reason,
                        started_at, last_heartbeat_at, ended_at, chunk_count, video_path, risk_score
proctoring_violation    id, session_id, id_track, type VARCHAR(50), severity, occurred_at (server),
                        client_time, meta (JSON / NVARCHAR(MAX))         -- no ENUM/CHECK
proctoring_test_config  id_test PK, enabled, detectors (JSON), thresholds (JSON), rules_html
```

The migration copies `learning_test.enable_proctoring`, `learning_testtrack.proctoring_video_path`, `core_chunk_path` and `proctoring_violations` into the new tables. The old columns and tables are dropped one release later.

### 3.6 Endpoints (`lms/proctoring/*`)

| Endpoint | Rules |
|---|---|
| `session/start` | Server creates the token, bound to `id_track` and the current user. Returns the config |
| `chunk` | Session must be `active` and owned by the caller. Same checks as today plus the session lookup |
| `heartbeat` | Every 30 s from the popup. Updates `last_heartbeat_at` |
| `violation` | Server timestamp and debounce. **Append-only** (no `clear_previous`) |
| `session/end` | Idempotent. Also triggered server-side from `lms.test.play.test.dispatch` |
| `admin/violations` | Requires course-report permission on the test's course (fixes IDOR #3) |

The merge task picks up `ended` sessions **and** `active` sessions with no heartbeat for more than 10 min (marking them `abandoned`), so crashed attempts still produce a video. It retries `failed` sessions up to 3 times, and a retention setting purges old videos.

> ponytail: the popup recorder stays. Test pages do full reloads, which would kill an in-page `MediaRecorder`. Moving recording into the page requires an AJAX-paged test player, which is a separate project.

---

## 4. Delivery plan

| Phase | Content | Risk |
|---|---|---|
| **0 — Hotfix (v1.0.1)** | Findings #1–#5: hoist the JS functions out of the listener; drop `clear_previous`; add a permission check to `getViolations`; `json_encode` the user name; delete the dead endpoints | Low, small diff |
| **1 — Hooks (v1.5)** | Add the 6 core triggers in §3.2; move the plugin to `Event.php` listeners; remove every `PluginManager::get_plugin('Proctoring')` call from core. Behaviour stays identical | Medium: touches the test player |
| **2 — Lifecycle (v2.0)** | New tables and migration, session/heartbeat endpoints, server-side end, abandoned-session merge, plugin events in §3.3, `lms.test.track.reset` cleanup | Medium |
| **3 — Detectors & policy (v2.1)** | Detector registry and `proctoring.detectors.collect`, per-test config UI, thresholds → `warn` / `flag` / `auto_submit`, review timeline (violations shown on the video's timeline), i18n | Low |

Each phase can ship on its own. Phase 0 should go out regardless of whether 2.0 is approved.
