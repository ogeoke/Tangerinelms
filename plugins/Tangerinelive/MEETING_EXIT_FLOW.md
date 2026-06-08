# Jitsi Meeting Exit Flow Documentation

## Overview
The meeting exit flow handles participant departure from Jitsi video conferences with graceful attendance tracking and redirect functionality. When participants leave or end a meeting, their exit is recorded in the database and they are automatically redirected to a configured exit URL.

## Features

✅ **Graceful Exit Handling** - Shows user-friendly "Leaving meeting..." overlay  
✅ **Automatic Attendance Sync** - Records session exit before redirect  
✅ **Timeout Protection** - Max 8 seconds to sync, prevents hanging redirects  
✅ **Duplicate Prevention** - Single exit sync per session (race condition safe)  
✅ **Fallback Redirect** - Redirects even if sync fails or times out  
✅ **beforeunload Fallback** - Captures tab close/navigation events  

## Exit Events

### 1. `videoConferenceLeft`
- **Triggered:** User clicks hangup button or closes Jitsi interface
- **Handler:** `handleMeetingExit('left')`
- **Result:** Overlay shows → Attendance synced → Redirect to exit URL

```javascript
window.api.addEventListener('videoConferenceLeft', async () => {
    await handleMeetingExit('left');
});
```

### 2. `readyToClose`
- **Triggered:** Meeting is ready to be closed (moderator ended meeting for all, or timeout)
- **Handler:** `handleMeetingExit('left')`  
- **Result:** Overlay shows → Attendance synced → Redirect to exit URL

```javascript
window.api.addEventListener('readyToClose', () => {
    console.log('Conference is ready to close');
    handleMeetingExit('left');
});
```

### 3. `beforeunload` (Fallback)
- **Triggered:** Page navigation, tab close, browser close
- **Handler:** `syncLeaveAttendance('left')`
- **Result:** Async attendance sync with `keepalive: true` (browser-managed)

```javascript
window.addEventListener('beforeunload', () => {
    if (!window._tangerine_exit_sync_started) {
        syncLeaveAttendance('left');
    }
});
```

## Exit Flow Sequence

```
User leaves meeting
    ↓
videoConferenceLeft or readyToClose event fires
    ↓
handleMeetingExit('left') called
    ↓
showOverlay("Leaving meeting...", "Please wait...")
Hide jitsi-container (visibility: hidden)
    ↓
Promise.race([syncLeaveAttendance(), 8s timeout])
    ├─ Sync succeeds within 8s
    │   ↓
    │   Attendance recorded in DB
    │   console.log('Attendance synced successfully')
    │
    └─ Sync times out after 8s
        ↓
        console.warn('Attendance sync timeout or error')
    ↓
[Always] redirectToExit(1000ms delay)
    ↓
window.location.replace(exitUrl)
```

## Configuration

### Exit URL
Set via template variable or defaults to tangerinelive show page:

```php
// In controller, before rendering template:
$exitUrl = 'https://yoursite.com/lms/dashboard';  // Optional custom exit URL
// If not set, defaults to: {siteUrl}appLms/index.php?r=lms/tangerinelive/show
```

### Timeout & Delay Settings
Hardcoded in JavaScript (lines in view):

| Setting | Value | Purpose |
|---------|-------|---------|
| Sync Timeout | 8000ms | Max wait for attendance DB save |
| Redirect Delay | 1000ms | Wait before redirect (show overlay) |

To customize, edit these lines in `meeting_room_jitsi.php`:
- Line 372: `setTimeout(() => reject(...), 8000)` — change 8000 to desired ms
- Line 383: `redirectToExit(1000)` — change 1000 to desired ms delay

## State Management

### Global Flags (prevent duplicate syncs & redirects)
```javascript
window._tangerine_exit_sync_started = false;      // Prevents double-sync
window._tangerine_exit_redirected = false;        // Prevents double-redirect
window._tangerine_leave_sync = null;               // Stores the fetch promise
```

### Participant Tracking
```javascript
window._tangerine_current_participant_id = null;  // Synced on join
window._tangerine_joined_ts = null;                // Captured on join
```

## Error Handling

### Sync Failures
- **Scenario:** Network error while posting attendance
- **Handling:** Caught by `.catch()` in `syncLeaveAttendance()`, logs to console
- **Result:** Still redirects (attendance may not be saved, but user exits)

```javascript
window._tangerine_leave_sync = fetch(...).catch((e) => {
    console.error('Error syncing attendance before exit', e);
});
```

### Sync Timeout
- **Scenario:** Server is slow or unresponsive
- **Handling:** `Promise.race()` aborts after 8s with timeout error
- **Result:** User warned in console, still redirected

```javascript
const syncTimeout = new Promise((_, reject) =>
    setTimeout(() => reject(new Error('Sync timeout')), 8000)
);
await Promise.race([syncLeaveAttendance(status), syncTimeout]);
```

### Redirect Race Condition
- **Scenario:** Both `videoConferenceLeft` and `readyToClose` fire simultaneously
- **Handling:** `window._tangerine_exit_redirected` flag ensures only one redirect
- **Result:** No duplicate location changes

```javascript
const redirectToExit = (delay = 1000) => {
    if (window._tangerine_exit_redirected) return;  // Guard against double-redirect
    window._tangerine_exit_redirected = true;
    ...
};
```

## Attendance Recording Backend

The exit flow posts to: `ajax.server.php?r=lms/tangerinelive/updateattendance`

### Request Payload
```javascript
FormData {
    action: 'updateAttendance',
    userId: <currentUserId>,
    meetingId: <meetingId>,
    participantId: <jitsiParticipantId>,
    status: 'left',  // or 'joined'
    timestamp: <ISO 8601 timestamp>,
    authentic_request: <CSRF token>
}
```

### Expected Response
```json
{
    "success": true,
    "message": "Attendance recorded",
    "data": {
        "sessionId": 123,
        "duration": 1234  // seconds in meeting
    }
}
```

## Testing the Exit Flow

### Scenario 1: Normal Hangup
1. Join meeting
2. Click Jitsi hangup button
3. Observe: Overlay "Leaving meeting..." appears
4. Observe: Redirects to exit URL after ~1 second
5. Check DB: `learning_tangerinelive_meeting_sessions` has status='left'

### Scenario 2: Meeting Ended by Moderator
1. Join as participant
2. Moderator ends meeting for all
3. Observe: `readyToClose` event fires
4. Same flow as Scenario 1

### Scenario 3: Network Interruption
1. Join meeting
2. Kill network connection
3. Click hangup or close tab
4. Observe: Redirect still happens after timeout
5. Check console (dev tools): "Attendance sync timeout or error"

### Scenario 4: Tab Close
1. Join meeting
2. Close browser tab
3. Observe: `beforeunload` fires
4. Sync sent with `keepalive: true` (browser-managed, may complete)

## Monitoring & Debugging

### Console Logs
Look for these messages in browser dev tools → Console:

```javascript
// Success flow
"Current user joined the conference", {participantId: "xyz"}
"Attendance updated:", {data}
"Attendance synced successfully"

// Error/timeout flow
console.warn('Attendance sync timeout or error:', 'Sync timeout')
console.error('Error syncing attendance before exit', Error)
"Conference is ready to close"
```

### Database Audit
```sql
-- Check session records for exits
SELECT id, user_id, meeting_id, status, left_at, duration_minutes
FROM learning_tangerinelive_meeting_sessions
WHERE status = 'left'
ORDER BY left_at DESC;
```

## Customization Examples

### Custom Exit URL per Meeting Type
```php
// In controller
if ($meeting['type'] === 'training') {
    $exitUrl = Get::site_url() . 'appLms/index.php?r=lms/course/show&id=' . $courseId;
} else {
    $exitUrl = Get::site_url() . 'appLms/index.php?r=lms/tangerinelive/show';
}
```

### Extended Sync Timeout
Edit line ~372 in view:
```javascript
const syncTimeout = new Promise((_, reject) =>
    setTimeout(() => reject(new Error('Sync timeout')), 15000)  // 15 seconds
);
```

### Redirect Immediately (No Overlay)
Edit line ~383 in view:
```javascript
redirectToExit(0);  // 0ms delay = immediate
```

## Related Files
- **View:** `/plugins/Tangerinelive/Features/appLms/views/tangerinelive/meeting_room_jitsi.php`
- **Controller:** `/plugins/Tangerinelive/Features/appLms/controllers/TangerineliveLmsController.php`
- **AJAX:** `ajax.server.php?r=lms/tangerinelive/updateattendance`
- **Model:** `/plugins/Tangerinelive/Features/appLms/models/TangerineliveLms.php::recordUserLeft()`
- **DB Schema:** `learning_tangerinelive_meeting_sessions` table

## Troubleshooting

| Issue | Cause | Solution |
|-------|-------|----------|
| Redirect doesn't happen | `_tangerine_exit_redirected` flag stuck true | Clear browser cache/sessionStorage |
| Duplicate attendance records | Double-sync due to both events firing | Check `_tangerine_exit_sync_started` flag logic |
| Attendance not saved | Network/server error during sync | Check network tab in dev tools, backend logs |
| Overlay never appears | Meeting never receives videoConferenceJoined event | Verify Jitsi domain/JWT validity |
| Slow redirect | Waiting full 8s timeout | Reduce timeout value or fix backend performance |

---

**Last Updated:** May 29, 2026  
**Author:** Tangerine Development Team

