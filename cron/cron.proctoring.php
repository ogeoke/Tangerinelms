<?php
ini_set('display_errors', 1); ini_set('display_startup_errors', 1); error_reporting(E_ALL);
use FormaLms\lib\Domain\DomainHandler;

const CORE = true;
const IN_FORMA = true;
const _deeppath_ = '../';
require_once dirname(__DIR__,1) . '/base.php';

// initialize
require_once _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);

$chunks = sql_query("SELECT * FROM core_chunk_path WHERE status = 'pending' LIMIT 10");
if($chunks && sql_num_rows($chunks) == 0){
    $response['status'] = false;
    $response['message'] = 'No record found';
    return $response;
}
while($chunk = sql_fetch_assoc($chunks)){
    $idTrack = intval($chunk['idTrack']);
    $sessionToken = $chunk['session_token'];
    $file_path = _base_ .'/'. $chunk['file_path'];
    $sessionDir = rtrim($file_path, '/');

    if (!is_dir($sessionDir)) {
        echo "[SKIP] Directory does not exist: $sessionDir\n";
        continue;
    }
    updateChunkMergeStatus($chunk['id'], 'processing');
    mergeRecordingChunks($chunk['id'], $idTrack, $sessionDir);
}

 /**
     * Merge all chunks for a session into final video file
     */
function mergeRecordingChunks($id, $idTrack, $sessionDir) {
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
        // $finalFilename = "proctoring_video_{$dateTime}.webm";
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


        // Cleanup temporary files
        cleanupTempFiles($sessionDir);

        $mergeTime = microtime(true) - $startTime;

            // Respond with success
        updateChunkMergeStatus($id, 'done');

        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'finalVideoPath' => '/proctoring/active/' . $finalFilename,
            'duration' => calculateVideoDuration($finalPath),
            'fileSize' => $totalSize,
            'processingTime' => round($mergeTime, 2),
            'chunksProcessed' => count($chunkFiles),
        ]) . "\n";
        $response['status'] = true;
        $response['message'] = 'Merged Successfully';

    } catch (Exception $e) {
         updateChunkMergeStatus($id, 'error');
        $mergeTime = microtime(true) - $startTime;
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'error' => $e->getMessage(),
            'timestamp' => time()
        ]) . "\n";
        $response['status'] = false;
        $response['message'] = 'Merged Failed' . $e->getMessage();
    }
    return $response;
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

//     function mergeChunkFiles($chunkFiles, $finalPath) {
//     $listFile = tempnam(sys_get_temp_dir(), 'ffmpeg_list');
//     $handle = fopen($listFile, 'w');

//     foreach ($chunkFiles as $file) {
//         fwrite($handle, "file '" . realpath($file) . "'\n");
//     }

//     fclose($handle);

//     // Run ffmpeg concat
//     $cmd = "ffmpeg -f concat -safe 0 -i " . escapeshellarg($listFile) . " -c copy " . escapeshellarg($finalPath);
//     exec($cmd . " 2>&1", $output, $returnVar);

//     unlink($listFile);

//     if ($returnVar !== 0) {
//         throw new RuntimeException("FFmpeg merge failed: " . implode("\n", $output));
//     }

//     chmod($finalPath, 0644);
//     return filesize($finalPath);
// }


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
        return 0; // Placeholder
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
