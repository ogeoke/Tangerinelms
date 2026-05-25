<br/>

<?php
$array_title =
        [
                'index.php?r=lms/tangerinelive/show' => 'Video Conference',
                'index.php?r=lms/tangerinelive/manage&id=' . $meetingId => 'Manage Meeting',
                'Add Participants',
        ];

$user_selector->loadSelector('index.php?r=lms/tangerinelive/addparticipants&id=' . $meetingId . '&',
        $array_title,
        'Add Participants',
        true);
?>