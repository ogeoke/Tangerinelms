<?php
$userInfo = $model->getMeetingUserInfo();
$userIsModerator = $meetingData['isModerator'];
$userRole = $userIsModerator ? 'moderator' : 'participant';
$jwt = $model->generateToken($userIsModerator);
logError($jwt);
$authentic_request = Util::getSignature();
$jitsiConfig = $model->getConfigs();
$serverUrl=$jitsiConfig['serverUrl'];
$appId=$jitsiConfig['appId'];
?>


<div id="jitsi-container"></div>
<!-- <script src="https://meet.jit.si/external_api.js"></script> -->
<script src="<?php echo $serverUrl; ?>" async></script>

<script type="text/javascript">
    window.onload = () => {
        const userDisplayName = '<?php echo $userInfo['fullName']; ?>';
        const meetingRoomName = '<?php echo $meetingData['title']; ?>';
        const meetingRoomId = '<?php echo $meetingId; ?>';
        const userEmail = '<?php echo $userInfo['email']; ?>';
        const userIdst = '<?php echo $userInfo['useridst']; ?>';
        const userRole = '<?php echo $userRole; ?>';
        const exitUrl = '<?php echo $exitUrl; ?>';
        const authentic_request = '<?php echo $authentic_request; ?>';
        const serverUrl = '<?php echo $serverUrl; ?>';
        const appId = '<?php echo $appId; ?>';
        const api = new JitsiMeetExternalAPI("8x8.vc", {
            userInfo: {
                email: userEmail,
                displayName: userDisplayName,
                role: userRole,
            },
            roomName: appId + "/" + meetingRoomName,
            parentNode: document.querySelector("#jitsi-container"),
            jwt: "<?php echo $jwt; ?>",
            configOverwrite: {
                openBridgeChannel: "websocket",
                startWithAudioMuted: true
            },
            interfaceConfigOverwrite: {APP_NAME: 'Tangerine365 Meet'}
        });
        api.executeCommand('localSubject', meetingRoomName);
        api.executeCommand('subject', meetingRoomName);

        const decodeRoomName = (roomName) => {
            return decodeURIComponent(roomName);
        };

        api.addEventListener('videoConferenceJoined', async (event) => {
            const participant = event;
            var participantId = participant.id;
            var user_email = participant.email;
            var roomName = decodeRoomName(participant.roomName);
            console.info(`Participant joined room: ${roomName} id: ${participantId}, email: ${user_email}`);

            var formData = new FormData();
            formData.append('meetingRoomId', meetingRoomId);
            formData.append('userIdst', userIdst);
            formData.append('participantId', participantId);
            formData.append('authentic_request', authentic_request);

            try {
                let response = await fetch('ajax.server.php?r=lms/jitsimeet/participantJoined', {
                    method: 'POST',
                    body: formData,
                    cache: 'no-cache',
                    credentials: 'same-origin'
                });

                if (response.ok) {
                    let data = await response.json();
                    console.log(data);
                } else {
                    console.log('Error:', response.statusText);
                }
            } catch (error) {
                console.log('Error:', error);
            }
        });
        let participantLeftHandled = false;

        api.addEventListener('videoConferenceLeft', async (event) => {
            const participant = event;
            console.log('Participant left:', participant);
            var participantId = participant.id;
            var user_email = participant.email;
            var roomName = decodeRoomName(participant.roomName);
            console.info(`Participant left room: ${roomName} id: ${participantId}, email: ${user_email}`);

            var formData = new FormData();
            formData.append('meetingRoomId', meetingRoomId);
            formData.append('userIdst', userIdst);
            formData.append('participantId', participantId);
            formData.append('authentic_request', authentic_request);

            try {
                let response = await fetch('ajax.server.php?r=lms/jitsimeet/participantLeft', {  // Corrected endpoint URL
                    method: 'POST',
                    body: formData,
                    cache: 'no-cache',
                    credentials: 'same-origin'
                });

                if (response.ok) {
                    let data = await response.json();
                    console.log(data);
                    participantLeftHandled = true;  // Set the flag to true on success
                } else {
                    console.log('Error:', response.statusText);
                }
            } catch (error) {
                console.log('Error:', error);
            }
        });

        api.addEventListener('readyToClose', async () => {
            while (!participantLeftHandled) {
                await new Promise(resolve => setTimeout(resolve, 100)); // Check every 100ms
            }
            window.location.href = exitUrl;
        });



    };
</script>


