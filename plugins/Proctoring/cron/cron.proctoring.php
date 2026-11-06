<?php
use Tangerine365\lib\Domain\DomainHandler;

const CORE = true;
const IN_TANGERINE365 = true;
const _deeppath_ = '../';
require_once dirname(__DIR__,3) . '/base.php';

// initialize
require_once _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);

function mergeChunks(): array {
    $successCount = 0;
    $failureCount = 0;

    $chunks = sql_query("SELECT * FROM core_chunk_path WHERE status = 'pending' LIMIT 10");

    if (!$chunks || sql_num_rows($chunks) == 0) {
        return [
            'success' => true,
            'message' => 'No pending chunk records found',
        ];
    }

    while ($chunk = sql_fetch_assoc($chunks)) {
        $id = (int) $chunk['id'];
        $idTrack = (int) $chunk['idTrack'];
        $sessionToken = $chunk['session_token'];
        $filePath = _base_ . '/' . $chunk['file_path'];
        $sessionDir = rtrim($filePath, '/');

        try {
            updateChunkMergeStatus($id, 'processing');
            $result = mergeRecordingChunks($id, $idTrack, $sessionToken, $sessionDir);

            if (!empty($result['success'])) {
                $successCount++;
            } else {
                $failureCount++;
            }

        } catch (Exception $e) {
            updateChunkMergeStatus($id, 'error');
            auditLog($idTrack, $sessionToken, $sessionDir, $e->getMessage());
            $failureCount++;
        }
    }

    if ($failureCount > 0) {
        // the platform is told (once a day) that recordings could not be put together
        require_once __DIR__ . '/../Features/lib/ProctoringNotify.php';
        ProctoringNotify::platform('merge_failed', 'Proctoring recordings could not be put together', ['The job that puts the pieces of proctoring recordings together failed for ' . $failureCount . ' recording' . ($failureCount === 1 ? '' : 's') . ' in its last run. The learners were recorded, but the video of those attempts may be missing. See plugins/Proctoring/Logs/error.log.']);
    }

    return [
        'success' => true,
        'message' => "Chunks merged successfully. Success: $successCount, Error: $failureCount",
    ];
}

    /**
    * Merge all chunks for a session into final video file
    */
function mergeRecordingChunks($id, $idTrack, $sessionToken, $sessionDir) {
    $response = ['success' => false, 'message' => 'Error processing request'];

    $startTime = microtime(true);

    try {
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
        validateChunkSequence($chunkFiles, $metadata);

        // Create final video file
        $dateTime = date('Ymd_His');
        $finalFilename = 'proctoring_video_' . $dateTime . '_' . uniqid() . '.webm';
        $finalPath =   _files_lms_ . '/proctoring/active/' . $finalFilename;

        // Ensure active directory exists
        $activeDir = dirname($finalPath);
        if (!is_dir($activeDir)) {
            mkdir($activeDir, 0755, true);
        }

        // Merge chunks
        $totalSize = mergeChunkFiles($chunkFiles, $finalPath);
        $videoPath = _folder_files_ . '/' . _folder_files_lms_. '/proctoring/active/' . $finalFilename;

         // Update database
        updateTestIdTrack($idTrack, $videoPath);
        // the recording is registered for its retention; when the space of the client is full it is not kept (the violations are)
        require_once __DIR__ . '/../Features/lib/ProctoringRetention.php';
        ProctoringRetention::protectFolder();
        ProctoringRetention::afterMerge($idTrack);
        $duration = calculateVideoDuration($sessionDir."/".$sessionToken);
        // Cleanup temporary files
        cleanupTempFiles($sessionDir);

        $mergeTime = microtime(true) - $startTime;
        updateChunkMergeStatus($id, 'done');

        $response =[
            'success' => true,
            'message' => 'Merged Successfully','finalVideoPath' => '/proctoring/active/' . $finalFilename,
            'duration' => $duration,
            'fileSize' => $totalSize,
            'processingTime' => round($mergeTime, 2),
            'chunksProcessed' => count($chunkFiles)
        ];

    } catch (Exception $e) {
        updateChunkMergeStatus($id, 'error');
        auditLog($idTrack, $sessionToken, $sessionDir, $e->getMessage());

        $mergeTime = microtime(true) - $startTime;
        $response = [
            'success' => false,
            'message' => 'Merged Failed' . $e->getMessage(),
        ];

    }
    return $response;
}

function auditLog($idTrack, $sessionToken, $filePath, $error){
    $date = date("Y-m-d H:i:s");
    $message = "date: $date, idTrack: $idTrack, sessionToken: $sessionToken, filePath: $filePath, error: $error\n";

    $logDir = _base_ . '/plugins/Proctoring/Logs';
    $logFile = $logDir . '/error.log';

    // Create Logs directory if it doesn't exist
    if (!is_dir($logDir)) {
        mkdir($logDir, 0775, true); // true = recursive creation
    }

    file_put_contents($logFile, $message, FILE_APPEND);
}


function validateChunkSequence($chunkFiles, $metadata) {
    $expectedChunks = count($metadata['chunks']);
    $actualChunks = count($chunkFiles);

    if ($actualChunks !== $expectedChunks) {
        throw new RuntimeException("Chunk count mismatch: expected {$expectedChunks}, found {$actualChunks}");
    }

    // Verify chunk integrity
    foreach ($chunkFiles as $chunkFile) {
        preg_match('/chunk_(\d+)\.webm$/', $chunkFile, $matches);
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

function mergeChunkFiles($chunkFiles, $finalPath) {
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

function cleanupTempFiles($sessionDir) {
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

function calculateVideoDuration($videoPath) {
    // This would require FFmpeg or similar tool
    // For now, return estimated duration based on chunks
    // In production, use: shell_exec("ffprobe -v quiet -show_entries format=duration -of csv=p=0 '{$videoPath}'");
    $sessionDir = dirname($videoPath);
    if (!is_dir($sessionDir)) {
        return 0;
    }

    $chunkFiles = glob($sessionDir . '/chunk_*.webm');
    $chunkCount = is_array($chunkFiles) ? count($chunkFiles) : 0;
    $chunkDurationSeconds = 60;
    return $chunkCount * $chunkDurationSeconds;
}


function updateTestIdTrack($idTrack,$videoPath){
    if(empty($idTrack) || empty($videoPath)){
         return false;
    }
    $query = "UPDATE learning_testtrack SET proctoring_video_path='$videoPath', updated_at=NOW() WHERE idTrack=$idTrack";
    return sql_query($query);
}

function updateChunkMergeStatus($id,$status){
    $query = "UPDATE core_chunk_path SET status='$status', updated_at=NOW() WHERE id=$id";
    return sql_query($query);
}
