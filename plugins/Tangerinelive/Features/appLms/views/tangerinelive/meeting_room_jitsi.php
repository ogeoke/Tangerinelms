<?php

use FormaLms\lib\Get;

$meeting = isset($meeting) && is_array($meeting) ? $meeting : [];
$providerMeetingId = isset($providerMeetingId) ? (string)$providerMeetingId : '';
$formattedProvider = isset($formattedProvider) ? (string)$formattedProvider : 'Unknown Provider';
$formattedStartTime = isset($formattedStartTime) ? (string)$formattedStartTime : '-';
$formattedEndTime = isset($formattedEndTime) ? (string)$formattedEndTime : '-';
$formattedDuration = isset($formattedDuration) ? (string)$formattedDuration : '-';
$currentUserName = isset($currentUserName) ? (string)$currentUserName : 'Guest';
$currentUserEmail = isset($currentUserEmail) ? (string)$currentUserEmail : '';

$meetingTitle = isset($meeting['title']) ? (string)$meeting['title'] : 'Video Conference';
$meetingDescription = isset($meeting['description']) ? (string)$meeting['description'] : '';
$meetingStatus = isset($meeting['status']) ? (string)$meeting['status'] : 'scheduled';
$meetingPassword = isset($meeting['meeting_password']) ? (string)$meeting['meeting_password'] : '';


$currentUserId = isset($currentUserId) ? (int)$currentUserId : 0;
$isSuperAdmin = isset($isSuperAdmin) ? (bool)$isSuperAdmin : false;
$isModerator = ($isSuperAdmin || ($currentUserId > 0 && $currentUserId === (int)$meeting['creator_id']));

$appId = trim((string)Get::sett('tangerinelive_jitsimeet_app_id', ''));
$appDomain = trim((string)Get::sett('tangerinelive_jitsimeet_domain', ''));

$jwt = '';
if (isset($model) && is_object($model) && method_exists($model, 'generateJitsiMeetJwtToken')) {
    $jwt = (string) $model->generateJitsiMeetJwtToken($isModerator, $providerMeetingId);
}

$authentic_request = Util::getSignature();
$exitUrl = isset($exitUrl) ? trim((string)$exitUrl) : '';
if ($exitUrl === '') {
    $exitUrl = \FormaLms\lib\Get::site_url() . 'appLms/index.php?r=lms/tangerinelive/show';
}

?>
<style>
    .main-header,
    .theme-primary.fixed .main-header,
    .fixed .main-header,
    .main-sidebar,
    .light-skin .main-sidebar,
    .fixed .main-sidebar {
        display: none !important;
    }

    .fixed .content-wrapper,
    .content-wrapper {
        padding-top: 0 !important;
        margin-left: 0 !important;
    }

    .main-footer {
        display: none !important;
    }

    .content-wrapper .container-full .content {
        padding: 0 !important;
        margin: 0 !important;
    }

    .topbar {
        background: #fff;
        padding: 15px 25px;
        border-bottom: 1px solid #ddd;
        display: flex;
        justify-content: space-between;
        align-items: center;
        width: 100%;
        height: 80px;
    }

    .topbar-left h2 {
        margin: 0;
        font-size: 22px;
    }

    .topbar small {
        color: #777;
    }

    .status {
        background: #28a745;
        color: #fff;
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 13px;
    }

    #jitsi-container {
        width: 100%;
        height: calc(100vh - 80px);
        overflow: hidden;
    }

    #meeting-overlay {
        position: fixed;
        inset: 80px 0 0 0;
        background: #fff;
        z-index: 99999;
        display: flex;
        justify-content: center;
        align-items: center;
        transition: opacity .25s ease;
    }

    #meeting-overlay.hidden {
        opacity: 0;
        pointer-events: none;
    }

    .meeting-overlay-content {
        text-align: center;
        max-width: 420px;
        padding: 20px;
    }

    .meeting-overlay-content i {
        font-size: 42px;
        margin-bottom: 15px;
    }

    .meeting-overlay-content h3 {
        margin-bottom: 8px;
    }

.meeting-overlay-content p{
    color:#666;
}
</style>

<div class="topbar">
    <img class="main_logo" src="http://localhost:8090/files/common/brands/main_logo.png" alt="logo">
    <div class="topbar-left">
        <h2><?= $meetingTitle ?></h2>
    </div>

    <div>
        <span class="status">
            <i class="fa fa-circle"></i>
            Live
        </span>
    </div>
</div>
<div id="jitsi-container"></div>

<div id="meeting-overlay">
    <div class="meeting-overlay-content">
        <i class="fa fa-spinner fa-spin"></i>

        <h3 id="meeting-overlay-title">
            Joining meeting...
        </h3>

        <p id="meeting-overlay-message">
            Please wait while we prepare your video conference.
        </p>
    </div>
</div>

<?php
$externalApiUrl = 'https://8x8.vc/external_api.js';
if (!empty($appId)) {
    $externalApiUrl = 'https://8x8.vc/' . preg_replace('/[^a-zA-Z0-9_-]/', '', $appId) . '/external_api.js';
}
?>
<script src='<?php echo $externalApiUrl; ?>'></script>
<script type="text/javascript">
    window.api = null;
    window._tangerine_exit_sync_started = false;
    window._tangerine_exit_redirected = false;
    window._tangerine_leave_sync = null;
    window._tangerine_overlay_hide_timeout = null;

    const initIframeAPI = () => {
        const domain = <?php echo json_encode($appDomain ?: '8x8.vc'); ?>;
        const appId = <?php echo json_encode($appId); ?>;
        const room = <?php echo json_encode($providerMeetingId); ?>;
        const roomName = appId && room ? (appId + '/' + room) : room;
        const jwt = <?php echo json_encode($jwt); ?>;

        const options = {
            roomName: roomName,
            jwt: jwt,
            width: '100%',
            height: '100%',
            parentNode: document.querySelector('#jitsi-container'),
            configOverwrite: {
                openBridgeChannel: "websocket",
                startWithAudioMuted: true,
                subject: <?php echo json_encode($meetingTitle); ?>,
                localSubject: <?php echo json_encode($meetingTitle); ?>,
                hiddenPremeetingButtons: ['invite'],
                disableInviteFunctions: true,
                toolbarButtons: [
                   'camera',
                   'chat',
                   'closedcaptions',
                   'desktop',
                   'download',
                   'embedmeeting',
                   'etherpad',
                   'feedback',
                   'filmstrip',
                   'fullscreen',
                   'hangup',
                   'help',
                   'highlight',
                   // 'invite',
                   'linktosalesforce',
                   'livestreaming',
                   'microphone',
                   'noisesuppression',
                   'participants-pane',
                   'profile',
                   'raisehand',
                   'recording',
                   'security',
                   'select-background',
                   'settings',
                   'shareaudio',
                   'sharedvideo',
                   'shortcuts',
                   'stats',
                   'tileview',
                   'toggle-camera',
                   'videoquality',
                   'whiteboard',
                ],
            },
            interfaceConfigOverwrite: {
                APP_NAME: 'Tangerine365 Meet',
                HIDE_INVITE_MORE_HEADER: false
            }
        };

        window.api = new JitsiMeetExternalAPI(domain, options);
    };

    const showOverlay = (
        title,
        message
    ) => {

        const overlay =
            document.getElementById(
                'meeting-overlay'
            );

        if (!overlay) return;

        if (window._tangerine_overlay_hide_timeout) {
            clearTimeout(window._tangerine_overlay_hide_timeout);
            window._tangerine_overlay_hide_timeout = null;
        }

        // hideOverlay sets display:none after the fade-out; restore it before re-showing.
        overlay.style.display = 'flex';

        document.getElementById(
            'meeting-overlay-title'
        ).innerText = title;

        document.getElementById(
            'meeting-overlay-message'
        ).innerText = message;

        overlay.classList.remove(
            'hidden'
        );
    };


    const hideOverlay = () => {

        const overlay =
            document.getElementById(
                'meeting-overlay'
            );

        if (!overlay) return;

        overlay.classList.add(
            'hidden'
        );

        window._tangerine_overlay_hide_timeout = setTimeout(() => {
            overlay.style.display='none';
            window._tangerine_overlay_hide_timeout = null;
        },300);

    };

    window.onload = () => {
        initIframeAPI();

        if (window.api) {
            const iframe =
                document.querySelector(
                    '#jitsi-container iframe'
                );

            if (iframe) {
                iframe.addEventListener('load', () => {
                        hideOverlay();
                    },
                    { once:true }
                );
            }

            const exitUrl = <?php echo json_encode($exitUrl); ?>;

            const buildLeaveFormData = (status) => {
                const formData = new FormData();
                formData.append('action', 'updateAttendance');
                formData.append('userId', <?php echo json_encode($currentUserId); ?>);
                formData.append('meetingId', <?php echo json_encode($meeting['id'] ?? null); ?>);
                formData.append('participantId', window._tangerine_current_participant_id ?? '');
                formData.append('status', status);
                formData.append('timestamp', new Date().toISOString());
                formData.append('authentic_request', <?php echo json_encode($authentic_request); ?>);
                return formData;
            };

            const syncLeaveAttendance = (status = 'left') => {
                if (!window._tangerine_exit_sync_started) {
                    window._tangerine_exit_sync_started = true;
                    const formData = buildLeaveFormData(status);
                    window._tangerine_leave_sync = fetch('ajax.server.php?r=lms/tangerinelive/updateattendance', {
                        method: 'POST',
                        body: formData,
                        cache: 'no-cache',
                        credentials: 'same-origin',
                        keepalive: true
                    }).catch((e) => {
                        console.error('Error syncing attendance before exit', e);
                    });
                }

                return window._tangerine_leave_sync;
            };

            const redirectToExit = (delay = 1000) => {
                if (window._tangerine_exit_redirected) {
                    return;
                }

                window._tangerine_exit_redirected = true;

                if (delay > 0) {
                    setTimeout(() => {
                        window.location.replace(exitUrl);
                    }, delay);
                } else {
                    window.location.replace(exitUrl);
                }
            };

            const handleMeetingExit = async (status = 'left') => {

                showOverlay(
                    'Leaving meeting...',
                    'Please wait while we save your attendance.'
                );

                const container =
                    document.getElementById(
                        'jitsi-container'
                    );

                if (container) {
                    container.style.visibility = 'hidden';
                }

                try {
                    // Give up to 8 seconds for sync, then proceed with redirect
                    const syncTimeout = new Promise((_, reject) =>
                        setTimeout(() => reject(new Error('Sync timeout')), 8000)
                    );
                    await Promise.race([
                        syncLeaveAttendance(status),
                        syncTimeout
                    ]);
                    console.log('Attendance synced successfully');
                } catch (e) {
                    console.warn('Attendance sync timeout or error:', e.message);
                } finally {
                    // Redirect after 1 second to ensure user sees the "Leaving meeting" message
                    redirectToExit(1000);
                }
            };

            // Store current user's participant id and join timestamp
            window._tangerine_current_participant_id = null;
            window._tangerine_joined_ts = null;

            // Add event listener for when current user joined
            window.api.addEventListener('videoConferenceJoined', async (event) => {
                try {
                    const participantId = event?.id ? String(event.id) : null;
                    const ts = new Date().toISOString();
                    window._tangerine_current_participant_id = participantId;
                    window._tangerine_joined_ts = ts;

                    const formData = new FormData();
                    formData.append('action', 'updateAttendance');
                    formData.append('userId', <?php echo json_encode($currentUserId); ?>);
                    formData.append('meetingId', <?php echo json_encode($meeting['id'] ?? null); ?>);
                    formData.append('participantId', participantId);
                    formData.append('status', 'joined');
                    formData.append('timestamp', ts);
                    formData.append('authentic_request', <?php echo json_encode($authentic_request); ?>);
                    console.log('Current user joined the conference', {participantId});

                    const response = await fetch(
                        'ajax.server.php?r=lms/tangerinelive/updateattendance',
                        {
                            method: 'POST',
                            body: formData,
                            cache: 'no-cache',
                            credentials: 'same-origin'
                        }
                    );

                    const data = await response.json();

                    console.log('Attendance updated:', data);

                } catch (e) {
                    console.error('Error handling videoConferenceJoined event', e);
                }
            });

            // Add event listener for when current user left/closed
            window.api.addEventListener('videoConferenceLeft', async () => {
                await handleMeetingExit('left');
            });

            // Add event listener for when conference is ready to close
            window.api.addEventListener('readyToClose', () => {
                console.log('Conference is ready to close');
                handleMeetingExit('left');
            });

            window.addEventListener('beforeunload', () => {
                if (!window._tangerine_exit_sync_started) {
                    syncLeaveAttendance('left');
                }
            });
        }
    };
</script>
