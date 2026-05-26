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

$jwt = $model->generateJitsiMeetJwtToken($isModerator, $providerMeetingId);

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
        border: 1px solid red;
        height: 100%;
        width: 100%;
        height: calc(100vh - 80px);
        overflow: hidden;
    }
</style>

<div class="topbar">
    <img class="main_logo" src="http://localhost:8090/files/common/brands/main_logo.png" alt="logo">
    <div class="topbar-left">
        <h2>Laravel Advanced Course</h2>
    </div>

    <div>
        <span class="status">
            <i class="fa fa-circle"></i>
            Live
        </span>
    </div>
</div>
<div id="jitsi-container"></div>


<?php
$externalApiUrl = 'https://8x8.vc/external_api.js';
if (!empty($appId)) {
    $externalApiUrl = 'https://8x8.vc/' . preg_replace('/[^a-zA-Z0-9_-]/', '', $appId) . '/external_api.js';
}
?>
<script src='<?php echo $externalApiUrl; ?>'></script>
<script type="text/javascript">
    window.api = null;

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
                startWithAudioMuted: true
            },
            interfaceConfigOverwrite: {
                APP_NAME: 'Tangerine365 Meet'
            }
        };

        window.api = new JitsiMeetExternalAPI(domain, options);
    };

    window.onload = () => {
        initIframeAPI();

        if (window.api) {
            api.executeCommand('localSubject', <?php echo json_encode($meetingTitle); ?>);
            api.executeCommand('subject', <?php echo json_encode($meetingTitle); ?>);
        }
    };
</script>
