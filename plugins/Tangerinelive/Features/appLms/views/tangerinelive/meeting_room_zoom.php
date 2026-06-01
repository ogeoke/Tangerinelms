<?php

use FormaLms\lib\Get;

$meeting = isset($meeting) && is_array($meeting) ? $meeting : [];
$providerMeetingId = isset($providerMeetingId) ? (string)$providerMeetingId : '';
$formattedProvider = isset($formattedProvider) ? (string)$formattedProvider : 'Unknown Provider';
$formattedDuration = isset($formattedDuration) ? (string)$formattedDuration : '-';
$currentUserName = isset($currentUserName) ? (string)$currentUserName : 'Guest';
$currentUserEmail = isset($currentUserEmail) ? (string)$currentUserEmail : '';

$meetingTitle = isset($meeting['title']) ? (string)$meeting['title'] : 'Video Conference';
$meetingPassword = isset($meeting['meeting_password']) ? (string)$meeting['meeting_password'] : '';

$currentUserId = isset($currentUserId) ? (int)$currentUserId : 0;
$isSuperAdmin = isset($isSuperAdmin) ? (bool)$isSuperAdmin : false;
$isModerator = ($isSuperAdmin || ($currentUserId > 0 && $currentUserId === (int)$meeting['creator_id']));

$zoomSdkKey = 'H_I4wvOzTDyWuhI1jYf49g'; //trim((string)Get::sett('tangerinelive_zoom_client_id', ''));
$zoomSdkSecret = 'OfOrbe7VJF2qQKh0nvD7P1J3SWwRnXiq'; //trim((string)Get::sett('tangerinelive_zoom_client_secret', ''));
$zoomRole = $isModerator ? 1 : 0;
$zoomSignature = '';
$providerMeetingUrl = isset($meeting['provider_meeting_url']) ? trim((string)$meeting['provider_meeting_url']) : '';
$authentic_request = Util::getSignature();

if ($zoomSdkKey !== '' && $zoomSdkSecret !== '' && ctype_digit($providerMeetingId)) {
    $issuedAt = time() - 30;
    $expiresAt = $issuedAt + (2 * 60 * 60);
    $signaturePayload = [
            'sdkKey' => $zoomSdkKey,
            'appKey' => $zoomSdkKey,
            'mn' => (string)$providerMeetingId,
            'role' => (int)$zoomRole,
            'iat' => $issuedAt,
            'exp' => $expiresAt,
            'tokenExp' => $expiresAt,
            'video_webrtc_mode' => 1
    ];

    $header = ['alg' => 'HS256', 'typ' => 'JWT'];
    $base64UrlEncode = static function ($data) {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    };

    $encodedHeader = $base64UrlEncode(json_encode($header));
    $encodedPayload = $base64UrlEncode(json_encode($signaturePayload, JSON_UNESCAPED_SLASHES));
    $toSign = $encodedHeader . '.' . $encodedPayload;
    $signature = hash_hmac('sha256', $toSign, $zoomSdkSecret, true);
    $zoomSignature = $toSign . '.' . $base64UrlEncode($signature);
}

$exitUrl = isset($exitUrl) ? trim((string)$exitUrl) : '';
if ($exitUrl === '') {
    $exitUrl = \FormaLms\lib\Get::site_url() . 'appLms/index.php?r=lms/tangerinelive/show';
}

$appLogoUrl = '';
if (class_exists('Layout') && method_exists('Layout', 'getAppLogo')) {
    $appLogoUrl = (string)\Layout::getAppLogo();
}
if ($appLogoUrl === '') {
    $appLogoUrl = \FormaLms\lib\Get::site_url() . 'files/common/brands/main_logo.png';
}

$meetingTitleSafe = htmlspecialchars($meetingTitle, ENT_QUOTES, 'UTF-8');
$formattedProviderSafe = htmlspecialchars($formattedProvider, ENT_QUOTES, 'UTF-8');
$formattedDurationSafe = htmlspecialchars($formattedDuration, ENT_QUOTES, 'UTF-8');
$appLogoUrlSafe = htmlspecialchars($appLogoUrl, ENT_QUOTES, 'UTF-8');

?>

<style>
    html,
    body {
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
        height: 100% !important;
        overflow: hidden !important;
    }

    #zmmtg-root {
        inset: 0 !important;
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

    #meeting-overlay {
        position: fixed;
        inset: 0;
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


    #zmmtg-root,
    #zmmtg-root .meeting-client,
    #zmmtg-root .meeting-client-inner {
        width: 100% !important;
        height: 100% !important;
        max-height: none !important;
    }

    #zmmtg-root .footer,
    #zmmtg-root .meeting-footer,
    #zmmtg-root .wc-footer,
    #wc-footer {
        display: block !important;
        visibility: visible !important;
        opacity: 1 !important;
        bottom: 0 !important;
        margin-left: 0 !important;
        z-index: 200 !important;
    }

    #zmmtg-root .footer {
        height: auto !important;
    }

    .ai-float-pill {
        display: none !important;
    }
</style>

<div id="meeting-overlay">
    <div class="meeting-overlay-content">
        <i class="fa fa-spinner fa-spin"></i>
        <h3 id="meeting-overlay-title">Joining meeting...</h3>
        <p id="meeting-overlay-message">Please wait while we prepare your video conference.</p>
    </div>
</div>

<link rel="stylesheet" href="https://source.zoom.us/6.0.2/css/bootstrap.css">
<link rel="stylesheet" href="https://source.zoom.us/6.0.2/css/react-select.css">

<script type="text/javascript">
    (function () {
        window._tangerine_exit_sync_started = false;
        window._tangerine_leave_sync = null;
        window._tangerine_zoom_participant_id = null;

        const zoomConfig = {
            sdkKey: <?= json_encode($zoomSdkKey, JSON_UNESCAPED_SLASHES) ?>,
            signature: <?= json_encode($zoomSignature, JSON_UNESCAPED_SLASHES) ?>,
            meetingNumber: <?= json_encode($providerMeetingId, JSON_UNESCAPED_SLASHES) ?>,
            password: <?= json_encode($meetingPassword, JSON_UNESCAPED_SLASHES) ?>,
            userName: <?= json_encode($currentUserName, JSON_UNESCAPED_SLASHES) ?>,
            userEmail: <?= json_encode($currentUserEmail, JSON_UNESCAPED_SLASHES) ?>,
            leaveUrl: <?= json_encode($exitUrl, JSON_UNESCAPED_SLASHES) ?>,
            fallbackJoinUrl: <?= json_encode($providerMeetingUrl, JSON_UNESCAPED_SLASHES) ?>,
            authenticRequest: <?= json_encode($authentic_request, JSON_UNESCAPED_SLASHES) ?>,
            userId: <?= json_encode($currentUserId) ?>,
            meetingId: <?= json_encode($meeting['id'] ?? null) ?>
        };

        const overlay = document.getElementById('meeting-overlay');
        const overlayTitle = document.getElementById('meeting-overlay-title');
        const overlayMessage = document.getElementById('meeting-overlay-message');
        function setOverlay(title, message, isError) {
            if (!overlay || !overlayTitle || !overlayMessage) return;
            overlayTitle.textContent = title;
            overlayMessage.textContent = message;
            overlay.classList.remove('hidden');
            if (isError) overlay.style.background = '#fff7f7';
        }

        function hideOverlay() {
            if (overlay) overlay.classList.add('hidden');
        }

        function redirectToFallback() {
            if (zoomConfig.fallbackJoinUrl) {
                window.location.href = zoomConfig.fallbackJoinUrl;
                return;
            }
            window.location.href = zoomConfig.leaveUrl;
        }

        function loadScript(src) {
            return new Promise(function (resolve, reject) {
                const script = document.createElement('script');
                script.src = src;
                script.async = true;
                script.onload = resolve;
                script.onerror = reject;
                document.head.appendChild(script);
            });
        }

        function leaveMeeting() {
            if (window.ZoomMtg && typeof window.ZoomMtg.leaveMeeting === 'function') {
                window.ZoomMtg.leaveMeeting({});
            }
            window.location.href = zoomConfig.leaveUrl;
        }

        function buildAttendanceFormData(status, participantId, timestamp) {
            const formData = new FormData();
            formData.append('action', 'updateAttendance');
            formData.append('userId', String(zoomConfig.userId || ''));
            formData.append('meetingId', String(zoomConfig.meetingId || ''));
            formData.append('participantId', participantId || '');
            formData.append('status', status);
            formData.append('timestamp', timestamp || new Date().toISOString());
            formData.append('authentic_request', zoomConfig.authenticRequest || '');
            return formData;
        }

        async function syncJoinAttendance() {
            try {
                const participantId = (window.ZoomMtg && typeof window.ZoomMtg.getCurrentUser === 'function')
                    ? String(window.ZoomMtg.getCurrentUser()?.userId || '')
                    : '';
                window._tangerine_zoom_participant_id = participantId;

                const response = await fetch('ajax.server.php?r=lms/tangerinelive/updateattendance', {
                    method: 'POST',
                    body: buildAttendanceFormData('joined', participantId),
                    cache: 'no-cache',
                    credentials: 'same-origin'
                });
                await response.json();
            } catch (e) {
                console.error('Error syncing Zoom join attendance', e);
            }
        }

        function syncLeaveAttendance(status) {
            if (window._tangerine_exit_sync_started) {
                return window._tangerine_leave_sync;
            }

            window._tangerine_exit_sync_started = true;
            window._tangerine_leave_sync = fetch('ajax.server.php?r=lms/tangerinelive/updateattendance', {
                method: 'POST',
                body: buildAttendanceFormData(status || 'left', window._tangerine_zoom_participant_id || ''),
                cache: 'no-cache',
                credentials: 'same-origin',
                keepalive: true
            }).catch(function (e) {
                console.error('Error syncing Zoom leave attendance', e);
            });

            return window._tangerine_leave_sync;
        }

        if (!zoomConfig.sdkKey || !zoomConfig.signature || !zoomConfig.meetingNumber) {
            setOverlay('Unable to start Zoom meeting', 'Meeting SDK credentials or meeting number are missing. Redirecting to external join link.', true);
            window.setTimeout(redirectToFallback, 1800);
            return;
        }

        Promise.all([
            loadScript('https://source.zoom.us/6.0.2/lib/vendor/react.min.js'),
            loadScript('https://source.zoom.us/6.0.2/lib/vendor/react-dom.min.js'),
            loadScript('https://source.zoom.us/6.0.2/lib/vendor/redux.min.js'),
            loadScript('https://source.zoom.us/6.0.2/lib/vendor/redux-thunk.min.js'),
            loadScript('https://source.zoom.us/6.0.2/lib/vendor/lodash.min.js')
        ])
            .then(function () {
                return loadScript('https://source.zoom.us/6.0.2/zoom-meeting-6.0.2.min.js');
            })
            .then(function () {
                if (!window.ZoomMtg) {
                    throw new Error('Zoom SDK failed to load');
                }

                document.body.classList.add('zoom-webclient-active');

                window.ZoomMtg.setZoomJSLib('https://source.zoom.us/6.0.2/lib', '/av');

                // Start loading SDK assets immediately
                window.ZoomMtg.preLoadWasm();
                window.ZoomMtg.prepareWebSDK();
                window.ZoomMtg.i18n.load('en-US');
                window.ZoomMtg.i18n.reload('en-US');

                return new Promise(function (resolve, reject) {
                    window.ZoomMtg.init({
                        leaveUrl: zoomConfig.leaveUrl,
                        disablePreview: true,
                        isLockBottom: true,
                        patchJsMedia: true,
                        disableCORP: true,
                        success: resolve,
                        error: reject
                    });
                });
            })
            .then(function () {
                return new Promise(function (resolve, reject) {
                    window.ZoomMtg.join({
                        signature: zoomConfig.signature,
                        meetingNumber: zoomConfig.meetingNumber,
                        passWord: zoomConfig.password,
                        userName: zoomConfig.userName,
                        userEmail: zoomConfig.userEmail,
                        success: resolve,
                        error: reject
                    });
                });
            })
            .then(function () {
                hideOverlay();

                // Attempt to synchronize join attendance. The Zoom Web SDK exposes
                // several listeners; use them when available to get a reliable
                // participant id for the current user. We also keep the existing
                // syncJoinAttendance() fallback which tries common getters.
                try {
                    // Helper to extract participant id from various possible payloads
                    const extractParticipantId = (payload) => {
                        if (!payload) return '';
                        // payload might be an array, an object or have nested user fields
                        if (Array.isArray(payload) && payload.length > 0) {
                            payload = payload[0];
                        }
                        return String(payload.userId || payload.userIdStr || payload.id || (payload.user && (payload.user.userId || payload.userId)) || '');
                    };

                    // Listen for user join events and capture the current user's participant id
                    if (window.ZoomMtg && typeof window.ZoomMtg.inMeetingServiceListener === 'function') {
                        try {
                            window.ZoomMtg.inMeetingServiceListener('onUserJoin', function (data) {
                                try {
                                    const pid = extractParticipantId(data);
                                    if (pid) {
                                        window._tangerine_zoom_participant_id = pid;
                                    }
                                    // If this join event appears to be for the current user, sync immediately
                                    // Match by email or userName when available inside payload
                                    const displayName = (data && (data.userName || (data.user && data.user.displayName))) || '';
                                    const email = (data && (data.userEmail || (data.user && data.user.email))) || '';
                                    if (String(displayName) === String(zoomConfig.userName) || String(email) === String(zoomConfig.userEmail)) {
                                        // send joined event
                                        (async function () {
                                            try {
                                                await fetch('ajax.server.php?r=lms/tangerinelive/updateattendance', {
                                                    method: 'POST',
                                                    body: buildAttendanceFormData('joined', pid),
                                                    cache: 'no-cache',
                                                    credentials: 'same-origin'
                                                });
                                            } catch (e) {
                                                console.error('Error syncing Zoom join attendance from listener', e);
                                            }
                                        })();
                                    }
                                } catch (e) {
                                    console.warn('onUserJoin handler error', e);
                                }
                            });

                            // Listen for user leave events; if the leaving user matches current participant id
                            // then send a leave sync.
                            window.ZoomMtg.inMeetingServiceListener('onUserLeave', function (data) {
                                try {
                                    const pid = extractParticipantId(data);
                                    if (pid && window._tangerine_zoom_participant_id && pid === window._tangerine_zoom_participant_id) {
                                        syncLeaveAttendance('left');
                                    }
                                } catch (e) {
                                    console.warn('onUserLeave handler error', e);
                                }
                            });
                        } catch (e) {
                            // Some SDK builds may not support these listeners; ignore gracefully
                            console.warn('Zoom inMeetingServiceListener registration failed', e);
                        }
                    }
                } catch (e) {
                    console.warn('Error while attaching Zoom event listeners for attendance', e);
                }

                // Fallback: try to sync join using available getters
                syncJoinAttendance();
            })
            .catch(function (error) {
                console.error('Zoom Web Client join error:', error);
                setOverlay('Could not join Zoom meeting', 'The Web Client session failed to start. Redirecting to the Zoom join link.', true);
                window.setTimeout(redirectToFallback, 2200);
            });

        window.addEventListener('beforeunload', function () {
            syncLeaveAttendance('left');
        });

        window.addEventListener('pagehide', function () {
            syncLeaveAttendance('left');
        });

        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState !== 'hidden') {
                return;
            }
            syncLeaveAttendance('left');
        });
    })();
</script>
