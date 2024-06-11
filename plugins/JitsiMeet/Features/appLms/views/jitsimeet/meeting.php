<?php
$userInfo = $model->getMeetingUserInfo();
$userIsModerator = $meetingData['isModerator'];
$userRole = $userIsModerator ? 'moderator' : 'participant';
$jwt = $model->generateToken($userIsModerator);
?>


<div id="jitsi-container"></div>
<!-- <script src="https://meet.jit.si/external_api.js"></script> -->
<scriptsrc="https://8x8.vc/vpaas-magic-cookie-88d9e13ecad549a1892c9783be5e4c75/external_api.js" async></script>

<script type="text/javascript">
    window.onload = () => {
        const userDisplayName = '<?php echo $userInfo['fullName']; ?>';
        const meetingRoomName = '<?php echo $meetingData['title']; ?>';
        const meetingRoomId = '<?php echo $meetingId; ?>';
        const userEmail = '<?php echo $userInfo['email']; ?>';
        const userIdst = '<?php echo $userInfo['useridst']; ?>';
        const userRole = '<?php echo $userRole; ?>';
        const exitUrl = '<?php echo $exitUrl; ?>';
        const api = new JitsiMeetExternalAPI("8x8.vc", {
            userInfo: {
                email: userEmail,
                displayName: userDisplayName,
                role: userRole,
            },
            roomName: "vpaas-magic-cookie-88d9e13ecad549a1892c9783be5e4c75/"+meetingRoomId,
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

        // Event listener for meeting end
        api.addEventListener('readyToClose', () => {
            window.location.href = exitUrl;
        });

        api.addEventListener('participantJoined', (event) => {
            const participant = event;
            var user_name = participant.displayName;
            console.log('Participant joined:', event);
        });
        api.addEventListener('videoConferenceJoined', (event) => {
            const participant = event;
            var participantId = participant.id;
            var user_email = participant.email;
            var roomName = participant.roomName;
            console.info(`Participant joined room: ${roomName} id: ${participantId}, email: ${user_email}`);

            var formData = new FormData();
            formData.append('participantId',participantId);
            formData.append('roomName',roomName);
            formData.append('email',user_email);
            formData.append('meetingRoomId',meetingRoomId);
            formData.append('authentic_request', '');

            $.ajax({
                type: 'POST',
                url: 'ajax.server.php?r=ldapuser/sendsupport',
                data: formData,
                cache: false,
                contentType: false,
                processData: false ,
                success: function(data) {
                var resp = JSON.parse(data);
                if(resp.success){
                    $('#div_err_msg').addClass("alert alert-success");
                    $('#div_err_msg').html(resp.message);
                }
                else{
                    $('#div_err_msg').addClass("alert alert-danger");
                    $('#div_err_msg').html(resp.message);
                }
                clearSupportForm();
                },
                error: function(error) {
                $('#div_err_msg').addClass("alert alert-danger");
                $('#div_err_msg').html('Send fail please try again');
                clearSupportForm();
                }
            });
        });

        api.addEventListener('participantLeft', (event) => {
            console.log('Participant left:', event);
            if (event.role === 'moderator') {
                console.log('Moderator left the meeting.');
            }
        });


    };
</script>


