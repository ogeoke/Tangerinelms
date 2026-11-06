<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once __DIR__ . '/../../lib/ProctoringGuard.php';
require_once __DIR__ . '/../../lib/ProctoringReview.php';

class ProctoringModel extends Model
{
    protected $db;

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        parent::__construct();
    }

    public function updateTestIdTrack($idTrack,$videoPath){
        $idTrack = ProctoringGuard::trackId($idTrack);
        if($idTrack <= 0 || empty($videoPath)){
            return false;
        }
        $query = "UPDATE learning_testtrack SET proctoring_video_path='" . sql_escape_string((string) $videoPath) . "' WHERE idTrack=" . $idTrack;
        return sql_query($query);
    }

    /**
     * Records one violation of an attempt. The kind must be one of ProctoringGuard::VIOLATIONS, and the time is the server's (the browser's clock and its request
     * to clear the earlier violations are not trusted: a learner could otherwise erase what was recorded). $timestamp and $clearPrevious are kept in the signature
     * for the callers that still send them, and are ignored.
     */
    public function reportViolation($violation, $idTrack, $timestamp = null, $clearPrevious = false){
        $idTrack = ProctoringGuard::trackId($idTrack);
        $violation = is_string($violation) ? $violation : '';
        if ($idTrack <= 0 || !isset(ProctoringGuard::VIOLATIONS[$violation])) {
            return false;
        }
        $description = ProctoringGuard::VIOLATIONS[$violation];
        $timestamp = date('Y-m-d H:i:s');
        $query = "INSERT INTO proctoring_violations (testtrack_id,violation_type,violation_time,description) VALUES($idTrack, '$violation', '$timestamp', '" . sql_escape_string($description) . "')";

        return sql_query($query) ? true : false;
    }

    public function getViolations($idTrack){
        $idTrack = ProctoringGuard::trackId($idTrack);
        if ($idTrack <= 0) {
            return [];
        }
        try {
            // Query for violation stats
            $statsQuery = "SELECT SUM(CASE WHEN violation_type = 'TAB_SWITCHED' THEN 1 ELSE 0 END) AS tabSwitched, SUM(CASE WHEN violation_type = 'NO_FACE_DETECTED' THEN 1 ELSE 0 END) AS noFaceDetected, SUM(CASE WHEN violation_type = 'MULTIPLE_FACES' THEN 1 ELSE 0 END) AS multipleFaces, SUM(CASE WHEN violation_type = 'MULTIPLE_MONITORS' THEN 1 ELSE 0 END) AS multipleMonitors FROM proctoring_violations WHERE testtrack_id = $idTrack";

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
