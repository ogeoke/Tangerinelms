<?php

use Tangerine365\lib\Get;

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
    $jwt = (string)$model->generateJitsiMeetJwtToken($isModerator, $providerMeetingId);
}

$authentic_request = Util::getSignature();
$exitUrl = isset($exitUrl) ? trim((string)$exitUrl) : '';
if ($exitUrl === '') {
    $exitUrl = \Tangerine365\lib\Get::site_url() . 'appLms/index.php?r=lms/tangerinelive/show';
}

$appLogoUrl = '';
if (class_exists('Layout') && method_exists('Layout', 'getAppLogo')) {
    $appLogoUrl = (string)\Layout::getAppLogo();
}
if ($appLogoUrl === '') {
    $appLogoUrl = \Tangerine365\lib\Get::site_url() . 'files/common/brands/main_logo.png';
}

$meetingTitleSafe = htmlspecialchars($meetingTitle, ENT_QUOTES, 'UTF-8');
$formattedProviderSafe = htmlspecialchars($formattedProvider, ENT_QUOTES, 'UTF-8');
$formattedDurationSafe = htmlspecialchars($formattedDuration, ENT_QUOTES, 'UTF-8');
$appLogoUrlSafe = htmlspecialchars($appLogoUrl, ENT_QUOTES, 'UTF-8');

?>
<style>
    :root {
        --topbar-height: 88px;
    }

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
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: saturate(180%) blur(8px);
        padding: 14px 22px;
        border-bottom: 1px solid #e7ebf1;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.08);
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 18px;
        width: 100%;
        min-height: var(--topbar-height);
        position: relative;
        z-index: 3;
    }

    .topbar-brand {
        display: flex;
        align-items: center;
        gap: 14px;
        min-width: 0;
    }

    .topbar-logo {
        max-height: 42px;
        width: auto;
        max-width: 160px;
        object-fit: contain;
    }

    .topbar-center {
        flex: 1;
        min-width: 0;
    }

    .topbar-left h2,
    .topbar-center h2 {
        margin: 0;
        font-size: 20px;
        font-weight: 600;
        color: #0f172a;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .topbar-meta {
        display: flex;
        align-items: center;
        gap: 14px;
        margin-top: 4px;
        color: #64748b;
        font-size: 12px;
    }

    .topbar-meta span {
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    .topbar-actions {
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .topbar-btn {
        border: 1px solid #d0d8e5;
        background: #fff;
        color: #334155;
        border-radius: 10px;
        height: 40px;
        padding: 0 14px;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 14px;
        cursor: pointer;
        transition: all .15s ease;
    }

    .topbar-btn:hover {
        border-color: #b8c5db;
        background: #f8fafc;
    }

    .topbar-btn.topbar-btn-leave {
        border-color: #f4c7cd;
        color: #b42318;
        background: #fff6f7;
    }

    .topbar-btn.topbar-btn-leave:hover {
        border-color: #eea4af;
        background: #ffecef;
    }

    .status {
        background: #16a34a;
        color: #fff;
        padding: 6px 12px;
        border-radius: 999px;
        font-size: 13px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    #jitsi-container {
        width: 100%;
        height: calc(100vh - var(--topbar-height));
        overflow: hidden;
    }

    #meeting-overlay {
        position: fixed;
        inset: var(--topbar-height) 0 0 0;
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

    .meeting-overlay-content p {
        color: #666;
    }

    @media (max-width: 920px) {
        :root {
            --topbar-height: 132px;
        }

        .topbar {
            flex-wrap: wrap;
            align-items: flex-start;
            gap: 10px;
        }

        .topbar-actions {
            width: 100%;
            justify-content: flex-end;
        }

        .topbar-center h2 {
            white-space: normal;
            line-height: 1.25;
        }
    }
</style>

<div class="topbar">
    <div class="topbar-brand">
        <img class="topbar-logo" src="<?= $appLogoUrlSafe ?>" alt="Company logo">
    </div>

    <div class="topbar-center topbar-left">
        <h2><?= $meetingTitleSafe ?></h2>
        <div class="topbar-meta">
            <span><i data-lucide="video"></i><?= $formattedProviderSafe ?></span>
            <span><i data-lucide="clock"></i><?= $formattedDurationSafe ?></span>
        </div>
    </div>

    <div class="topbar-actions">
        <span class="status">
            <i data-lucide="radio"></i>
            Live
        </span>
        <button id="topbar-leave-btn" type="button" class="topbar-btn topbar-btn-leave" title="Leave meeting">
            <i data-lucide="log-out"></i>
            Leave Meeting
        </button>
    </div>
</div>
<div id="jitsi-container"></div>

<div id="meeting-overlay">
    <div class="meeting-overlay-content">
        <i data-lucide="loader-circle" class="lucide-spin"></i>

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
            overlay.style.display = 'none';
            window._tangerine_overlay_hide_timeout = null;
        }, 300);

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
                    {once: true}
                );
            }

            const exitUrl = <?php echo json_encode($exitUrl); ?>;
            const topbarLeaveBtn = document.getElementById('topbar-leave-btn');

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

            const leaveMeetingFromTopbar = async (event) => {
                if (event) {
                    event.preventDefault();
                }

                if (topbarLeaveBtn) {
                    topbarLeaveBtn.disabled = true;
                }

                await handleMeetingExit('left');
            };


            if (topbarLeaveBtn) {
                topbarLeaveBtn.addEventListener('click', leaveMeetingFromTopbar);
            }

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
