<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

class ProctoringModel extends Model
{
    protected $db;

    public function __construct()
    {
        $this->db = \FormaLms\db\DbConn::getInstance();
        parent::__construct();
    }

    public function updateTestIdTrack($idTrack,$videoPath){
        if(empty($idTrack) || empty($videoPath)){
            return false;
        }
        $query = "UPDATE learning_testtrack SET proctoring_video_path='$videoPath' WHERE idTrack=$idTrack";
        return sql_query($query);
    }

    public function reportViolation($violation, $idTrack, $timestamp, $clearPrevious = false){
        $violationMessages = [
            'NOISE_DETECTED' => 'Excessive noise detected.',
            'NO_FACE_DETECTED' => 'No face detected.',
            'MULTIPLE_FACES' => 'Multiple faces detected.',
            'EXITED_FULL_SCREEN' => 'Exited fullscreen mode.',
            'TAB_SWITCHED' => 'Tab switching detected.',
            'MULTIPLE_MONITORS' => 'Multiple monitors detected.',
        ];

        if($clearPrevious){
            sql_query("DELETE FROM proctoring_violations WHERE testtrack_id=$idTrack");
        }

        $description = $violationMessages[$violation] ?? 'Unknown violation.';
        if(!empty($violation) && !empty($idTrack)){
            $query = "INSERT INTO proctoring_violations (testtrack_id,violation_type,violation_time,description) VALUES($idTrack, '$violation', '$timestamp', '$description')";

            $res = sql_query($query);

            return $res ? true : false;
        }

        return false;
    }

    public function getViolations($idTrack){
        try {
            // Query for violation stats
            $statsQuery = "SELECT SUM(CASE WHEN violation_type = 'TAB_SWITCHED' THEN 1 ELSE 0 END) AS tabSwitched, SUM(CASE WHEN violation_type = 'NO_FACE_DETECTED' THEN 1 ELSE 0 END) AS noFaceDetected, SUM(CASE WHEN violation_type = 'MULTIPLE_FACES' THEN 1 ELSE 0 END) AS multipleFaces, SUM(CASE WHEN violation_type = 'EXITED_FULL_SCREEN' THEN 1 ELSE 0 END) AS exitedFullScreen, SUM(CASE WHEN violation_type = 'MULTIPLE_MONITORS' THEN 1 ELSE 0 END) AS multipleMonitors FROM proctoring_violations WHERE testtrack_id = $idTrack";

            $statsResult = sql_query($statsQuery);
            $statRecs = [];
            if($statsResult){
                $statRecs = sql_fetch_assoc($statsResult);
            }

            // Query for violation details
            $violationsQuery = "SELECT violation_type AS type, violation_time AS occurredAt, description FROM proctoring_violations WHERE testtrack_id = $idTrack ORDER BY violation_time DESC";
            $violationsResult = sql_query($violationsQuery);
            $violations = [];
            if($violationsResult){
                while($violation = sql_fetch_assoc($violationsResult)){
                    $violation['occurredAt'] = date('h:i:s A', strtotime($violation['occurredAt']));
                    $violations[] = $violation;
                }
            }

            $response = [
                'noFaceDetected' => $statRecs['noFaceDetected'] ?? 0,
                'tabSwitched' => $statRecs['tabSwitched'] ?? 0,
                'noiseDetected' => $statRecs['noiseDetected'] ?? 0,
                'multipleFaces' => $statRecs['multipleFaces'] ?? 0,
                'exitedFullScreen' => $statRecs['exitedFullScreen'] ?? 0,
                'multipleMonitors' => $statRecs['multipleMonitors'] ?? 0,
                'violations' => $violations
            ];

            return $response;
        } catch (Exception $e) {
            return [];
        }

        return [];
    }
}
