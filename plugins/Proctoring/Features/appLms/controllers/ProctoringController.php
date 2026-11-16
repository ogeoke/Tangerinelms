<?php

/**
 * ProctoringController class
 *
 * This class is responsible for handling proctoring functionality in the LMS system.
 * It extends the LmsController class and provides methods for saving proctoring videos,
 * retrieving proctoring video paths, and handling proctoring video paths.
 *
 * @package Proctoring
 * @subpackage Controllers
 * @since 2024
 * @author Zercom Systems
 * @link https://zercomsystems.com/
 * @license https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt GNU General Public License v2.0
 */
require_once _plugins_ ."/Proctoring/Features/lib/lib.proctoring.php";

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

class ProctoringController extends LmsController
{
    public const mod_name = 'proctoring';

    protected $model;

    protected $json;

    private $maxChunkSize = 10 * 1024 * 1024; // 10MB
    private $allowedMimeTypes = ['video/webm', 'audio/webm', 'application/octet-stream'];
    private $basePath =  _files_lms_ . '/proctoring/';
    private $logger;

    public function __construct()
    {
        // parent::init();
        require_once __DIR__ . '/../../lib/ProctoringGuard.php';
        require_once __DIR__ . '/../../lib/ProctoringReview.php';
        require_once __DIR__ . '/../../lib/ProctoringRetention.php';
        ProctoringRetention::protectFolder();

        $this->json = new Services_JSON();
        $this->model = new ProctoringModel();
        $this->logger = new ProctoringLogger();
    }

    /** @return int the signed-in user; a request from nobody is answered with 401 and stops */
    private function userId(): int
    {
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $id = (int) $user->getIdSt();
        if ($id <= 0 || $user->isAnonymous()) {
            $this->stop(401, 'Authentication required.');
        }
        $this->releaseSession();

        return $id;
    }

    /**
     * The recording is uploaded in pieces of up to 10 MB while the learner goes on with the test. A session is locked for the whole of a request, so a long
     * upload made the next page of the test (or the submit) wait for it. The user is known by now and these endpoints write nothing to the session, so the
     * lock is let go (the session opens again by itself if something reads it later).
     */
    private function releaseSession(): void
    {
        try {
            \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->save();
        } catch (\Throwable $e) {
            // nothing to release
        }
    }

    /** the attempt must be the signed-in learner's own: the answer to anything else is 403 and nothing is written */
    private function ownTrack($value): int
    {
        $idTrack = ProctoringGuard::trackId($value);
        if (!ProctoringGuard::ownsTrack($idTrack, $this->userId())) {
            $this->stop(403, 'This attempt is not yours.');
        }

        return $idTrack;
    }

    /** true when the attempt is the signed-in learner's own (for the places that answer a refusal in their own way) */
    private function ownsTrack($idTrack): bool
    {
        return ProctoringGuard::ownsTrack(ProctoringGuard::trackId($idTrack), $this->userId());
    }

    private function stop(int $status, string $message): void
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => $message]);
        exit;
    }

    public function saverecording(){
        $response = [
            'success' => false,
            'message' => 'An error occurred while saving proctoring video',
        ];

        $videoData = Tangerine365\lib\Get::req('proctoringvideo', DOTY_MIXED, '');
        $idTrack = $this->ownTrack(Tangerine365\lib\Get::req('idTrack', DOTY_INT, ''));

        $videoData = str_replace('data:video/mp4;base64,', '', $videoData);

        if($videoData && $idTrack && $this->ownsTrack($idTrack)) {
            $proctoringVideoPath = $this->getProctoringVideoPath($idTrack);
            $videoBlob = base64_decode($videoData);
            $uploadDirectory = _files_lms_ . '/proctoring/';
            if (!file_exists($uploadDirectory)) {
                mkdir($uploadDirectory, 0777, true);
            }
            $filePath = $this->saveVideoToFile($videoBlob, $uploadDirectory);
            if($filePath) {
                $dbFilePath =  _folder_files_ . '/' . _folder_files_lms_ . '/proctoring/' . basename($filePath);
                $update = $this->model->updateTestIdTrack($idTrack, $dbFilePath);
                if($update) {
                    $this->handleProctoringVideoPath($proctoringVideoPath);
                    $response = [
                        'success' => true,
                        'message' => 'Proctoring Video file saved successfully',
                        'filepath' => $filePath
                    ];
                } else {
                    $response = [
                        'success' => false,
                        'message' => 'Failed to save proctoring video file'
                    ];
                }
            }
        } else {
            $response = [
                'success' => false,
                'message' => 'No proctoring video data received'
            ];
        }
        echo $this->json->encode($response);
    }

    private function saveVideoToFile($videoBlob, $uploadDirectory){
        $dateTime = date('Ymd_His');
        $fileName = 'proctoring_video_' . $dateTime . '_' . uniqid() . '.mp4';
        $filePath = $uploadDirectory . $fileName;
        $fp = fopen($filePath, 'wb');
        if($fp) {
            fwrite($fp, $videoBlob);
            fclose($fp);
            return $filePath;
        }
        return false;
    }

    private function handleProctoringVideoPath($proctoringVideoPath){
        if(!empty($proctoringVideoPath) && file_exists(_base_."/".$proctoringVideoPath)){
            unlink(_base_."/".$proctoringVideoPath);
        }
    }

    private function getProctoringVideoPath($idTrack){
        $idTrack = ProctoringGuard::trackId($idTrack);
        if($idTrack <= 0){
            return '';
        }
        [$proctoringVideoPath]= sql_fetch_row(sql_query("
            SELECT proctoring_video_path
            FROM learning_testtrack
            WHERE idTrack = " . $idTrack));

        return $proctoringVideoPath;
    }

    public function reportviolation(){
        $response = [
            'success' => false,
            'message' => 'An error occurred while reporting proctoring violation',
        ];

        $postData = file_get_contents('php://input');

        $data = json_decode($postData, true);

        if ($data) {
            $violation = $data['violation'] ?? '';
            $idTrack = $this->ownTrack($data['idTrack'] ?? 0);

            // the time is the server's, and a request to clear the earlier violations is not obeyed
            $res = $this->model->reportViolation($violation, $idTrack);
            if ($res) {
                // the limit chosen in the Proctoring settings: the attempt is flagged, or failed (then the browser is told to end the test)
                $settings = ProctoringReview::settings();
                $review = ProctoringReview::evaluate($idTrack, $settings['action'], $settings['limit']);
                $response = [
                    'success' => true,
                    'message' => 'Proctoring violation recorded successfully',
                    'terminate' => $review['terminate'],
                    'review' => $review['status'],
                ];
            }
        } else {
            $response = [
                'success'=> false,
                'message'=> 'Invalid data received',
            ];
        }

        echo $this->json->encode($response);
    }

    /** the learner ticked the proctoring rules and started the attempt: the moment, and which text of the rules, are kept with the attempt */
    public function saveconsent()
    {
        $data = json_decode((string) file_get_contents('php://input'), true);
        $idTrack = $this->ownTrack(is_array($data) ? ($data['idTrack'] ?? 0) : 0);
        $rules = (string) Tangerine365\lib\Get::sett('Proctoring_rules', '');
        header('Content-Type: application/json');
        echo json_encode(['success' => ProctoringRetention::recordConsent($idTrack, $this->userId(), $rules)]);
    }

    /** @return int the attempt asked for, only for a reviewer (an administrator, or a teacher of the course) of that attempt */
    private function reviewTrack(): int
    {
        $idTrack = ProctoringGuard::trackId((string) Tangerine365\lib\Get::req('idTrack', DOTY_ALPHANUM, ''));
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if (!ProctoringGuard::canReview($idTrack, $this->userId(), (string) $user->getUserLevelId())) {
            $this->stop(403, 'You cannot see the recording of this attempt.');
        }

        return $idTrack;
    }

    /**
     * The recording of an attempt, for a reviewer: watched in the page (mode=view) or downloaded (mode=download). The folder of the recordings is not
     * reachable by its address, so this is the only way to the file, and each time a reviewer starts it the audit log records who and which attempt.
     */
    public function video()
    {
        $idTrack = $this->reviewTrack();
        $download = Tangerine365\lib\Get::req('mode', DOTY_ALPHANUM, '') === 'download';
        $result = sql_query('SELECT proctoring_video_path FROM learning_testtrack WHERE idTrack = ' . $idTrack);
        $row = $result ? sql_fetch_assoc($result) : false;
        $file = ProctoringRetention::safePath(is_array($row) ? $row['proctoring_video_path'] : null);
        if ($file === null) {
            $this->stop(404, 'There is no recording for this attempt: it may have been deleted.');
        }
        $size = (int) filesize($file);
        $start = 0;
        $end = $size - 1;
        $partial = false;
        if (!$download && isset($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d*)-(\d*)$/', trim($_SERVER['HTTP_RANGE']), $m) && ($m[1] !== '' || $m[2] !== '')) {
            if ($m[1] === '') {
                $start = max(0, $size - (int) $m[2]);
            } else {
                $start = (int) $m[1];
                $end = $m[2] === '' ? $end : min($end, (int) $m[2]);
            }
            if ($start > $end || $start >= $size) {
                header('Content-Range: bytes */' . $size);
                $this->stop(416, 'The part asked for is outside the recording.');
            }
            $partial = true;
        }
        if ($start === 0) {
            ProctoringAudit::record($download ? 'proctoring.video_downloaded' : 'proctoring.video_viewed', $download ? 'Recording of a proctored attempt downloaded' : 'Recording of a proctored attempt watched',
                $download ? 'Proctoring Recording Downloaded' : 'Proctoring Recording Viewed', $idTrack, ['Size in bytes' => $size]);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $isMp4 = strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'mp4';
        http_response_code($partial ? 206 : 200);
        header('Content-Type: ' . ($isMp4 ? 'video/mp4' : 'video/webm'));
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . ($end - $start + 1));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        if ($partial) {
            header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        }
        header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="attempt-' . $idTrack . '.' . ($isMp4 ? 'mp4' : 'webm') . '"');
        $handle = fopen($file, 'rb');
        fseek($handle, $start);
        $left = $end - $start + 1;
        while ($left > 0 && !feof($handle)) {
            $chunk = fread($handle, min(1048576, $left));
            if ($chunk === false) {
                break;
            }
            echo $chunk;
            $left -= strlen($chunk);
            flush();
        }
        fclose($handle);
        exit;
    }

    /** the violations of an attempt as a file (a CSV), for a reviewer: the part of the report that stays after the recording is deleted */
    public function report()
    {
        $idTrack = $this->reviewTrack();
        $rows = [];
        $result = sql_query('SELECT violation_type, violation_time, description FROM proctoring_violations WHERE testtrack_id = ' . $idTrack . ' ORDER BY violation_time');
        while ($result && ($row = sql_fetch_assoc($result))) {
            $rows[] = $row;
        }
        ProctoringAudit::record('proctoring.report_downloaded', 'Violation report of a proctored attempt downloaded', 'Proctoring Report Downloaded', $idTrack, ['Violations' => count($rows)]);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="attempt-' . $idTrack . '-violations.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Attempt', 'Violation', 'Time', 'Description']);
        foreach ((array) $rows as $row) {
            $row = (array) $row;
            fputcsv($out, [$idTrack, $this->csvCell($row['violation_type'] ?? ''), $row['violation_time'] ?? '', $this->csvCell($row['description'] ?? '')]);
        }
        fclose($out);
        exit;
    }

    /** a cell that starts like a formula is made text, so that a spreadsheet does not run it */
    private function csvCell($value): string
    {
        $value = (string) $value;

        return $value !== '' && strpos('=+-@', $value[0]) !== false ? "'" . $value : $value;
    }

    public function getViolations() {
        $response = [
            'success' => false,
            'message' => 'An error occurred while retrieving proctoring violation',
        ];

        $postData = file_get_contents('php://input');

        $data = json_decode($postData, true);

        if ($data) {
            $idTrack = ProctoringGuard::trackId($data['idTrack'] ?? 0);
            $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
            if (!ProctoringGuard::canRead($idTrack, $this->userId(), (string) $user->getUserLevelId())) {
                $this->stop(403, 'You cannot see the violations of this attempt.');
            }

            $res = $idTrack > 0 ? $this->model->getViolations($idTrack) : false;
            if($res){
                $response = [
                    'success' => true,
                    'message' => 'Proctoring violation retrieved successfully',
                    'data' => $res
                ];
            }
        } else {
            $response = [
                'success'=> false,
                'message'=> 'An error occurred while retrieving the violations',
            ];
        }

        echo $this->json->encode($response);
    }

    public function saveChunk() {
        $startTime = microtime(true);
        try {
            $_REQUEST['idTrack'] = $this->ownTrack($_REQUEST['idTrack'] ?? 0);   // a whole number, and the learner's own attempt (the id is part of a folder name below)
            $this->validateRequest();
            $chunkPath = $this->saveChunkToDisk();
            $this->updateSessionMetadata();

            $uploadTime = microtime(true) - $startTime;
            $this->logger->logChunkUpload(
                $_REQUEST['sessionToken'],
                $_REQUEST['chunkIndex'],
                $uploadTime
            );

            $this->respondSuccess($chunkPath);

        } catch (Exception $e) {
            $this->logger->logError('Chunk upload failed', [
                'error' => $e->getMessage(),
                'session' => (string) ($_REQUEST['sessionToken'] ?? 'unknown'),
                'chunk' => (string) ($_REQUEST['chunkIndex'] ?? 'unknown')
            ]);
            $this->handleError($e);
        }
    }

    private function validateRequest() {
        $required = ['sessionToken', 'idTrack', 'chunkIndex', 'checksum'];
        foreach ($required as $param) {
            if (empty($_REQUEST[$param])) {
                throw new InvalidArgumentException("p {$param}");
            }
        }

        // Validate session token format
        if (!preg_match('/^[a-f0-9]{32,64}$/', $_REQUEST['sessionToken'])) {
            throw new InvalidArgumentException('Invalid session token format');
        }

        if (!$this->ownsTrack($_REQUEST['idTrack'])) {
            throw new InvalidArgumentException('Not your test attempt');
        }

        // Validate chunk file
        if (!isset($_FILES['chunk']) || $_FILES['chunk']['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Chunk file upload failed');
        }

        // Check file size
        if ($_FILES['chunk']['size'] > $this->maxChunkSize) {
            throw new RuntimeException('Chunk size exceeds maximum allowed');
        }

        // Validate mime type
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $_FILES['chunk']['tmp_name']);
        finfo_close($finfo);

        if (!in_array($mimeType, $this->allowedMimeTypes)) {
            throw new RuntimeException("Invalid file type: {$mimeType}");
        }

        // Verify checksum
        $fileData = file_get_contents($_FILES['chunk']['tmp_name']);
        $calculatedHash = hash('sha256', $fileData);

        if ($calculatedHash !== $_REQUEST['checksum']) {
            throw new RuntimeException('Checksum validation failed');
        }
    }

    public function saveChunkPath(){
        $_POST['idTrack'] = $this->ownTrack($_POST['idTrack'] ?? 0);
        if (empty($_POST['idTrack']) || empty($_POST['sessionToken'])) {
            echo json_encode([
                'success' => false,
                'error' => 'Missing idTrack or sessionToken'
            ]);
            return;
        }
        $idTrack = sanitizeInt($_POST['idTrack']);
        $sessionToken = $this->sanitizeInput($_POST['sessionToken']);
        if (!$this->ownsTrack($idTrack)) {
            echo json_encode(['success' => false, 'error' => 'Not your test attempt']);
            return;
        }
        $filePath =  _folder_files_.'/' ._folder_files_lms_ .'/proctoring/tmp/'.$idTrack. '/'  . $sessionToken;
        // the browser may report the end of a recording more than once: one row per attempt and recording, so the merge job does not run for each
        $known = sql_query("SELECT id FROM core_chunk_path WHERE idTrack = " . $idTrack . " AND session_token = '" . sql_escape_string($sessionToken) . "'");
        if (!($known && sql_fetch_assoc($known))) {
            $query = "INSERT INTO core_chunk_path (idTrack, session_token, file_path) VALUES ('".$idTrack ."','".  $sessionToken . "', '" .  $filePath . "')";
            sql_query($query);
        }
        echo json_encode(['success' => true]);
    }
    private function saveChunkToDisk() {
        $sessionToken = $this->sanitizeInput($_REQUEST['sessionToken']);
        $chunkIndex = intval($_REQUEST['chunkIndex']);
        $idTrack = (int) $_REQUEST['idTrack'];

        // Create session directory
        $sessionDir = $this->basePath . 'tmp/'.$idTrack. '/' . $sessionToken;
        if (!is_dir($sessionDir)) {
            if (!mkdir($sessionDir, 0755, true)) {
                throw new RuntimeException('Failed to create session directory');
            }
        }

        // Generate chunk filename
        $chunkFilename = sprintf('chunk_%03d.webm', $chunkIndex);
        $chunkPath = $sessionDir . '/' . $chunkFilename;

        // Check for duplicate chunks
        if (file_exists($chunkPath)) {
            throw new RuntimeException("Chunk {$chunkIndex} already exists");
        }

        // Move uploaded file to destination
        if (!move_uploaded_file($_FILES['chunk']['tmp_name'], $chunkPath)) {
            throw new RuntimeException('Failed to save chunk to disk');
        }

        // Set appropriate permissions
        chmod($chunkPath, 0644);

        return $chunkPath;
    }

    private function updateSessionMetadata()
    {
        $sessionToken = sanitizeData($_REQUEST['sessionToken']) ?? '';
        $idTrack = sanitizeInt($_REQUEST['idTrack']);
        $chunkIndex = $_REQUEST['chunkIndex'] ?? '';
        $checksum = $_REQUEST['checksum'] ?? '';

        $idTrack = filter_var($idTrack, FILTER_VALIDATE_INT);
        if ($idTrack === false || $idTrack <= 0) {
            throw new RuntimeException('Invalid track id');
        }

        if (!is_string($sessionToken) || !preg_match('/^[A-Za-z0-9_-]{16,64}$/', $sessionToken)) {
            throw new RuntimeException('Invalid session token');
        }

        $chunkIndex = filter_var($chunkIndex, FILTER_VALIDATE_INT);
        if ($chunkIndex === false || $chunkIndex < 0) {
            throw new RuntimeException('Invalid chunk index');
        }

        $baseTmpDir = realpath($this->basePath . 'tmp');
        if ($baseTmpDir === false) {
            throw new RuntimeException('Invalid base tmp directory');
        }

        $sessionDir = $baseTmpDir . '/' . $idTrack . '/' . $sessionToken;

        if (!is_dir($sessionDir) && !mkdir($sessionDir, 0755, true)) {
            throw new RuntimeException('Unable to create session directory');
        }

        $sessionDirReal = realpath($sessionDir);
        if ($sessionDirReal === false || !str_starts_with($sessionDirReal, $baseTmpDir)) {
            throw new RuntimeException('Invalid session directory');
        }

        $metadataFile = $sessionDirReal . '/metadata.json';

        // Load existing metadata or create new
        $metadata = file_exists($metadataFile)
            ? json_decode(file_get_contents($metadataFile), true)
            : [];

        // Update metadata
        $metadata['idTrack'] = $idTrack;
        $metadata['lastUpdate'] = time();
        $metadata['chunks'][$chunkIndex] = [
            'uploaded' => time(),
            'size' => $_FILES['chunk']['size'] ?? 0,
            'checksum' => $checksum
        ];

        file_put_contents(
            $metadataFile,
            json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );
    }

    private function respondSuccess($chunkPath) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'chunkIndex' => intval($_REQUEST['chunkIndex']),
            'sessionToken' => $_REQUEST['sessionToken'],
            'nextExpectedChunk' => intval($_REQUEST['chunkIndex']) + 1,
            'totalSize' => $_FILES['chunk']['size'],
            'message' => 'Chunk uploaded successfully',
            'timestamp' => time()
        ]);
        exit;
    }

    private function handleError(Exception $e) {
        http_response_code(400);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'error' => $e->getMessage(),
            'timestamp' => time()
        ]);
        exit;
    }

    private function sanitizeInput($input) {
        return preg_replace('/[^a-zA-Z0-9_-]/', '', $input);
    }

    /**
     * Merge all chunks for a session into final video file
     */
    public function mergeRecordingChunks() {
        $startTime = microtime(true);

        try {
            $input = json_decode(file_get_contents('php://input'), true);

            if (!$input || !isset($input['sessionToken'], $input['idTrack'])) {
                throw new InvalidArgumentException('Missing required parameters');
            }

            $sessionToken = $this->sanitizeInput($input['sessionToken']);
            $idTrack = $this->ownTrack($input['idTrack']);
            $sessionDir = $this->basePath . 'tmp/'.$idTrack. '/' . $sessionToken;


            // Validate session directory exists
            if (!is_dir($sessionDir)) {
                throw new RuntimeException('Session directory not found');
            }

            // Load metadata
            $metadataFile = $sessionDir . '/metadata.json';
            if (!file_exists($metadataFile)) {
                throw new RuntimeException('Session metadata not found');
            }

            $metadata = json_decode(file_get_contents($metadataFile), true);

            // Validate track ID matches
            if ($metadata['idTrack'] !== $idTrack) {
                throw new RuntimeException('Track ID mismatch');
            }

            // Find all chunk files
            $chunkFiles = glob($sessionDir . '/chunk_*.webm');
            if (empty($chunkFiles)) {
                throw new RuntimeException('No chunk files found');
            }

            // Sort chunks by index
            usort($chunkFiles, function($a, $b) {
                preg_match('/chunk_(\d+)\.webm$/', $a, $matchesA);
                preg_match('/chunk_(\d+)\.webm$/', $b, $matchesB);
                return intval($matchesA[1]) - intval($matchesB[1]);
            });

            // Validate chunk sequence
            $this->validateChunkSequence($chunkFiles, $metadata);

            // Create final video file
            $dateTime = date('Ymd_His');
            $finalFilename = "proctoring_video_{$dateTime}.webm";
            // $finalFilename = 'proctoring_video_' . $dateTime . '_' . uniqid() . '.webm';
            $finalPath = $this->basePath . 'active/' . $finalFilename;

            // Ensure active directory exists
            $activeDir = dirname($finalPath);
            if (!is_dir($activeDir)) {
                mkdir($activeDir, 0755, true);
            }

            // Merge chunks
            $totalSize = $this->mergeChunkFiles($chunkFiles, $finalPath);

            // Update database
            // $this->updateDatabaseRecord($idTrack, $finalFilename);
             $this->model->updateTestIdTrack($idTrack, $finalFilename);


            // Cleanup temporary files
            $this->cleanupTempFiles($sessionDir);

            $mergeTime = microtime(true) - $startTime;
            $this->logger->logMergeOperation($sessionToken, true, $mergeTime);

            // Respond with success
            header('Content-Type: application/json');
            echo json_encode([
                'success' => true,
                'finalVideoPath' => '/proctoring/active/' . $finalFilename,
                'duration' => $this->calculateVideoDuration($finalPath),
                'fileSize' => $totalSize,
                'processingTime' => round($mergeTime, 2),
                'chunksProcessed' => count($chunkFiles)
            ]);

        } catch (Exception $e) {
            $mergeTime = microtime(true) - $startTime;
            $this->logger->logMergeOperation($input['sessionToken'] ?? 'unknown', false, $mergeTime);

            http_response_code(500);
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'error' => $e->getMessage(),
                'timestamp' => time()
            ]);
        }
    }

    private function validateChunkSequence($chunkFiles, $metadata) {
        $expectedChunks = count($metadata['chunks']);
        $actualChunks = count($chunkFiles);

        if ($actualChunks !== $expectedChunks) {
            throw new RuntimeException("Chunk count mismatch: expected {$expectedChunks}, found {$actualChunks}");
        }

        // Verify chunk integrity
        foreach ($chunkFiles as $chunkFile) {
            preg_match('/chunk_(\d+)\.webm$/', $chunkFile, $matches);
            // $chunkIndex = $matches[1];
            $chunkIndex = (int)$matches[1];

            if (!isset($metadata['chunks'][$chunkIndex])) {
                throw new RuntimeException("Missing metadata for chunk {$chunkIndex}");
            }

            $expectedSize = $metadata['chunks'][$chunkIndex]['size'];
            $actualSize = filesize($chunkFile);

            if ($actualSize !== $expectedSize) {
                throw new RuntimeException("Size mismatch for chunk {$chunkIndex}");
            }
        }
    }

    private function mergeChunkFiles($chunkFiles, $finalPath) {
        $output = fopen($finalPath, 'wb');
        if (!$output) {
            throw new RuntimeException('Failed to create output file');
        }

        $totalSize = 0;

        try {
            foreach ($chunkFiles as $chunkFile) {
                $chunkData = file_get_contents($chunkFile);
                if ($chunkData === false) {
                    throw new RuntimeException("Failed to read chunk: {$chunkFile}");
                }

                $bytesWritten = fwrite($output, $chunkData);
                if ($bytesWritten === false) {
                    throw new RuntimeException('Failed to write to output file');
                }

                $totalSize += $bytesWritten;
            }
        } finally {
            fclose($output);
        }

        // Set appropriate permissions
        chmod($finalPath, 0644);

        return $totalSize;
    }

    private function updateDatabaseRecord($idTrack, $filename) {
        global $db; // Assuming FormaLMS database connection

        $sql = "UPDATE learning_testtrack
                SET proctoring_video_path = ?,
                    proctoring_status = 'completed',
                    proctoring_updated = NOW()
                WHERE idTrack = ?";

        $stmt = $db->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Database prepare failed: ' . $db->error);
        }

        $stmt->bind_param('si', $filename, $idTrack);
        if (!$stmt->execute()) {
            throw new RuntimeException('Database update failed: ' . $stmt->error);
        }

        $stmt->close();
    }

    private function cleanupTempFiles($sessionDir) {
        // Remove all files in session directory
        $files = glob($sessionDir . '/*');
        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        // Remove session directory
        rmdir($sessionDir);
    }

    private function calculateVideoDuration($videoPath) {
        // This would require FFmpeg or similar tool
        // For now, return estimated duration based on chunks
        // In production, use: shell_exec("ffprobe -v quiet -show_entries format=duration -of csv=p=0 '{$videoPath}'");
        return 0; // Placeholder
    }

}
