# Meeting Exit Redirect - Integration Guide

## Quick Start

To enable exit redirect functionality in your Jitsi meeting view, pass an `exitUrl` variable to the template:

```php
// In TangerineliveLmsController.php or similar
$exitUrl = 'https://yoursite.com/custom-exit-page';
$view->assign('exitUrl', $exitUrl);
$view->display('meeting_room_jitsi');
```

If `exitUrl` is not provided, the system defaults to the Tangerine meeting list page.

---

## Implementation Details

### View Template Setup
The view (`meeting_room_jitsi.php`) automatically handles the exit URL:

```php
// Lines 33-36 in meeting_room_jitsi.php
$exitUrl = isset($exitUrl) ? trim((string)$exitUrl) : '';
if ($exitUrl === '') {
    $exitUrl = \FormaLms\lib\Get::site_url() . 'appLms/index.php?r=lms/tangerinelive/show';
}
```

### Exit Event Handlers

Three events trigger the exit flow:

1. **User clicks hangup button** → `videoConferenceLeft` event
2. **Moderator ends meeting** → `readyToClose` event  
3. **Tab close/navigation** → `beforeunload` event

All three converge on the `handleMeetingExit()` function, which:
- Shows overlay: "Leaving meeting... Please wait while we save your attendance."
- Hides Jitsi container
- Posts attendance sync request with `keepalive: true`
- Waits max 8 seconds for sync response
- Redirects to `exitUrl` using `window.location.replace()`

### Session Tracking Flow

```
1. User joins meeting
   ├─ videoConferenceJoined event fires
   ├─ POST: (action=updateAttendance, status=joined, timestamp)
   └─ Server creates/updates session record

2. User leaves meeting (hangup, close, moderator ends)
   ├─ videoConferenceLeft or readyToClose fires
   ├─ handleMeetingExit('left') called
   ├─ POST: (action=updateAttendance, status=left, timestamp)
   └─ Server updates session with left_at timestamp

3. Server calculates:
   ├─ duration_minutes = (left_at - joined_at)
   ├─ If session > 1: handles rejoin/disconnection
   └─ Updates or creates new session record
```

---

## Controller Example

### Basic Usage (Default Redirect)
```php
<?php
// controllers/TangerineliveLmsController.php

class MeetingRoomLmsController extends LmsController
{
    public function show()
    {
        $meetingId = (int)$_GET['meeting_id'] ?? 0;
        
        // Fetch meeting data
        $meeting = $this->model->getMeeting($meetingId);
        
        // View will use default exit URL if none provided
        $this->view->assign('meeting', $meeting);
        $this->view->display('meeting_room_jitsi');
    }
}
?>
```

### Custom Exit URL
```php
<?php
class MeetingRoomLmsController extends LmsController
{
    public function show()
    {
        $meetingId = (int)$_GET['meeting_id'] ?? 0;
        $courseId = (int)$_GET['course_id'] ?? 0;
        
        $meeting = $this->model->getMeeting($meetingId);
        
        // Set custom exit URL based on context
        $exitUrl = \FormaLms\lib\Get::site_url() . 
                  'appLms/index.php?r=lms/course/show&id=' . $courseId;
        
        $this->view->assign('meeting', $meeting);
        $this->view->assign('exitUrl', $exitUrl);
        $this->view->display('meeting_room_jitsi');
    }
}
?>
```

### Conditional Exit URL
```php
<?php
class MeetingRoomLmsController extends LmsController
{
    public function show()
    {
        $meetingId = (int)$_GET['meeting_id'] ?? 0;
        $meeting = $this->model->getMeeting($meetingId);
        
        // Redirect based on meeting status or type
        if ($meeting['type'] === 'course_session') {
            $exitUrl = \FormaLms\lib\Get::site_url() . 
                      'appLms/index.php?r=lms/course/show&id=' . $meeting['course_id'];
        } elseif ($meeting['type'] === 'webinar') {
            $exitUrl = \FormaLms\lib\Get::site_url() . 
                      'appLms/index.php?r=lms/webinar/list';
        } else {
            // Default to meetings list
            $exitUrl = \FormaLms\lib\Get::site_url() . 
                      'appLms/index.php?r=lms/tangerinelive/show';
        }
        
        $this->view->assign('meeting', $meeting);
        $this->view->assign('exitUrl', $exitUrl);
        $this->view->display('meeting_room_jitsi');
    }
}
?>
```

---

## URL Parameter Best Practices

### Preserve Query Parameters
```php
// Good: Include all relevant context
$baseUrl = 'appLms/index.php?r=lms/course/show';
$exitUrl = \FormaLms\lib\Get::site_url() . $baseUrl . '&id=' . $courseId;
// Result: yoursite.com/appLms/index.php?r=lms/course/show&id=42

// Also pass success/exit status if needed
$exitUrl = \FormaLms\lib\Get::site_url() . $baseUrl . '&id=' . $courseId . '&status=meeting_complete';
```

### Session Variables (Alternative)
If you don't want to expose IDs in URL:
```php
$_SESSION['meeting_exit_course_id'] = $courseId;
$exitUrl = \FormaLms\lib\Get::site_url() . 'appLms/index.php?r=lms/course/show';
// On redirect, read from session
```

---

## Attendance Database Schema

The exit flow records to this table:

```sql
CREATE TABLE learning_tangerinelive_meeting_sessions (
    id BIGINT IDENTITY(1,1) PRIMARY KEY,
    meeting_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    session_number INT DEFAULT 1,
    provider_participant_id NVARCHAR(255),
    joined_at DATETIME NOT NULL,
    left_at DATETIME,
    duration_minutes INT DEFAULT 0,
    created_at DATETIME DEFAULT GETDATE(),
    updated_at DATETIME DEFAULT GETDATE()
);
```

### Record Example
```json
{
    "id": 789,
    "meeting_id": 42,
    "user_id": 15,
    "session_number": 1,
    "provider_participant_id": "jitsi-xyz-123",
    "joined_at": "2026-05-29 14:00:00",
    "left_at": "2026-05-29 14:45:30",
    "duration_minutes": 45,
    "created_at": "2026-05-29 14:00:00",
    "updated_at": "2026-05-29 14:45:30"
}
```

---

## AJAX Endpoint Reference

### Attendance Update Request
```
POST /ajax.server.php?r=lms/tangerinelive/updateattendance

FormData {
    action: 'updateAttendance',
    userId: 15,
    meetingId: 42,
    participantId: 'jitsi-xyz-123',
    status: 'left',  // 'joined' or 'left'
    timestamp: '2026-05-29T14:45:30.123Z',
    authentic_request: '<security-token>'
}
```

### Response
```json
{
    "success": true,
    "message": "Attendance recorded",
    "data": {
        "sessionId": 789,
        "duration": 2730,
        "status": "left"
    }
}
```

---

## Customizing Exit Behavior

### Change Exit Overlay Message
Edit lines 355-358 in `meeting_room_jitsi.php`:
```javascript
showOverlay(
    'Meeting ended',  // Custom title
    'Redirecting to course page...'  // Custom message
);
```

### Reduce Sync Wait Time
Edit line 372:
```javascript
// Default: 8 seconds
const syncTimeout = new Promise((_, reject) =>
    setTimeout(() => reject(new Error('Sync timeout')), 5000)  // 5 seconds
);
```

### Force Immediate Exit (No Wait)
Edit line 383:
```javascript
redirectToExit(0);  // 0ms = immediate redirect
```

### Confirm Before Exit
```javascript
// Add before calling handleMeetingExit()
if (!confirm('Leave the meeting?')) {
    return;
}
```

---

## Error Handling

### If Attendance Sync Fails
The user will still be redirected. Check the browser console for errors:

```javascript
// In meeting_room_jitsi.php, line 330
.catch((e) => {
    console.error('Error syncing attendance before exit', e);
});
```

**Action:** 
1. Check network connectivity
2. Verify backend service is running
3. Check server logs for `/ajax.server.php` errors
4. Ensure database is accessible

### If Redirect Doesn't Happen
Check these flags in browser console:
```javascript
console.log('Exit sync started?', window._tangerine_exit_sync_started);
console.log('Already redirected?', window._tangerine_exit_redirected);
console.log('Exit URL:', window.location.href);
```

If `_tangerine_exit_redirected = true` but redirect didn't happen:
- Clear cookies/cache
- Hard refresh the page (Cmd+Shift+R / Ctrl+Shift+R)
- Check browser console for JavaScript errors

---

## Related Files
- **View:** `/plugins/Tangerinelive/Features/appLms/views/tangerinelive/meeting_room_jitsi.php`
- **Documentation:** `/plugins/Tangerinelive/MEETING_EXIT_FLOW.md`
- **Model Methods:** `recordUserJoined()`, `recordUserLeft()`, `isUserRejoin()`

---

## Testing Checklist

- [ ] User joins meeting → attendance recorded
- [ ] User clicks hangup → redirect happens within ~2 seconds
- [ ] Browser shows "Leaving meeting..." overlay during sync
- [ ] Session duration calculated correctly
- [ ] Multiple joins/leaves tracked as separate sessions
- [ ] Network interruption → fallback redirect still works
- [ ] Custom exit URL receives control after meeting
- [ ] Attendance records have correct timestamps
- [ ] No duplicate sessions created for same join event

---

**Last Updated:** May 29, 2026  
**Status:** Production Ready

