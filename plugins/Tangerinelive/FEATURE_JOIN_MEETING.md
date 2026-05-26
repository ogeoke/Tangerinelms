# Video Conference Join Page Feature

## Overview
This feature enables users to join video conference meetings directly from the LMS without navigating away. Users can access meetings through a dedicated join page that displays meeting details and provides seamless integration with any supported video conference provider (Jitsi, Zoom, Microsoft Teams).

## Implementation Details

### Controller Method: `join()`
**Location:** `plugins/Tangerinelive/Features/appLms/controllers/TangerineliveLmsController.php`

The `join()` method handles:
- **Meeting Lookup**: Retrieves meeting by provider meeting ID
- **Access Control**: Verifies user has permission to join the meeting
- **Status Validation**: Checks meeting status (scheduled, live, ended, cancelled)
- **User Information**: Collects current user details for display
- **View Rendering**: Passes formatted data to the join template

### Route
```
index.php?r=lms/tangerinelive/join&m=<providerMeetingId>
```

**Parameters:**
- `m` (required): Provider meeting ID from the tangerinelive_meeting table

### View Template
**Location:** `plugins/Tangerinelive/Features/appLms/views/tangerinelive/join.php`

The join page displays:
- Meeting title and description
- Meeting status badge (Live, Scheduled, Ended, Cancelled)
- Meeting details (provider, start time, duration)
- User's joining identity (display name)
- Meeting password (if applicable)
- Join button (enabled only when meeting is live)
- Tips for successful joining
- Navigation to return to meetings list

### Features

#### Status-Based UI
- **Live**: Green badge + enabled join button
- **Scheduled**: Yellow badge + disabled button with countdown message
- **Ended**: Gray badge + disabled button
- **Cancelled**: Red badge + disabled button

#### Access Control
The feature respects existing meeting access permissions:
- Meeting creator can always join
- Super admins can always join
- Other users follow the access mode rules:
  - `organization`: All authenticated users
  - `course_enrollment`: Only enrolled course users
  - `restricted_participants`: Only explicitly added participants

#### Provider Support
Works seamlessly with all configured providers:
- **Jitsi Meet**: Direct room URL
- **Zoom**: Zoom meeting URL with password
- **Microsoft Teams**: Teams meeting URL

### User Experience Flow

1. **From Meetings List** (show.php)
   - User sees list of available meetings
   - "Join" button appears when meeting status is "Live"
   - Button links to: `index.php?r=lms/tangerinelive/join&m=<meetingId>`

2. **Join Page Loads**
   - If user lacks permission → Error notification + redirect to meetings list
   - If meeting is cancelled → Error notification + redirect to meetings list
   - Otherwise → Display meeting details and join interface

3. **Join Meeting**
   - User clicks "Join Meeting Now" button
   - Opens provider's meeting URL in new tab
   - User joins conference with their LMS identity

### Error Handling

The join page handles various error scenarios gracefully:
- Meeting not found
- User lacks access permission
- Meeting cancelled or ended
- No join URL available (displays error to contact organizer)

### Integration with Model

The feature uses existing model methods:
- `getMeetingByProviderMeetingId()`: Load meeting data
- `canAccessMeeting()`: Verify user permissions
- `formatMeetingTime()`: Format times to user's timezone
- `formatDurationAsHumanReadable()`: Display duration
- `getFormattedProviderName()`: Provider display name

### Database Considerations

The feature reads from existing tables:
- `lms_tangerinelive_meeting`:
  - `provider_meeting_id`: Unique identifier for the meeting
  - `provider_meeting_url`: Join URL from provider
  - `meeting_password`: Meeting password if required
  - `status`: Current meeting status
  - `timezone`: Meeting timezone for display
  - `start_time`, `end_time`: Meeting schedule
  - `scheduled_duration_minutes`: Duration

- `lms_tangerinelive_meeting_access`:
  - Used by `canAccessMeeting()` to verify permissions

### Security Features

1. **Permission Verification**: Users can only access meetings they're allowed to join
2. **Status Validation**: Prevents joining cancelled meetings
3. **User Identification**: Automatic inclusion of user identity when joining
4. **HTTPS Support**: All external links use HTTPS when configured

## Usage

### For End Users
1. Navigate to Video Conference section in LMS
2. Find a meeting with "Live" status
3. Click "Join" button
4. Review meeting details on join page
5. Click "Join Meeting Now" to open conference
6. Participate in the meeting

### For Administrators
No special configuration needed beyond existing Tangerinelive settings:
- Configure provider credentials (Jitsi domain, Zoom API keys, Teams settings)
- Create meetings with appropriate access modes
- Meetings automatically become available to join when status is "Live"

## Customization Options

### Modify Join Page Layout
Edit `join.php` template to customize:
- Information displayed
- Button styling
- Tips and instructions
- Additional fields

### Add Custom Logic
Extend `join()` method to:
- Log join attempts
- Send notifications
- Track attendance
- Add watermarks with user info
- Generate custom tokens

### Example: Auto-Redirect for Live Meetings
Replace join page button with auto-redirect:
```php
if (strtolower($meeting['status']) === 'live' && !empty($joinUrl)) {
    Util::jump_to($joinUrl);
    return null;
}
```

## Database Query Example

Get meetings available to join by user:
```php
$model = new TangerineliveLms();
$filters = [
    'status' => 'live',
    'page' => 1,
    'per_page' => 20,
];
$result = $model->getMeetingsList($filters);
$availableMeetings = $result['items'] ?? [];
```

## Troubleshooting

### Join Button Not Appearing
- Verify meeting status is "live" (case-sensitive in comparison)
- Check `provider_meeting_url` is set in database
- Verify user has access to the meeting

### Can't Find Meeting
- Confirm provider meeting ID is correct
- Check meeting exists in `lms_tangerinelive_meeting` table
- Verify user permissions in `lms_tangerinelive_meeting_access`

### Join Link Not Working
- Check provider URL is valid and accessible
- Verify provider is configured (Jitsi domain, Zoom credentials, etc.)
- Test URL directly in browser

## Future Enhancements

Potential improvements:
- Single sign-on (SSO) to provider with LMS credentials
- Attendance auto-tracking when joining
- Meeting recording availability display
- Chat integration
- Waiting room management
- Pre-join audio/video test
- Meeting reminder notifications
- Recurring meeting support

