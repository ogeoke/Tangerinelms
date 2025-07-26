<?php
class ProctoringLogger {
    public function logChunkUpload(string $sessionToken, int $chunkIndex, float $uploadTime) {
        $this->info('Chunk uploaded', [
            'session' => $sessionToken,
            'chunk' => $chunkIndex,
            'upload_time_ms' => $uploadTime * 1000,
            'file_size' => $_FILES['chunk']['size'] ?? 0
        ]);
    }

    public function logMergeOperation(string $sessionToken, bool $success, float $duration) {
        $level = $success ? 'info' : 'error';
        $this->log($level, 'Merge operation completed', [
            'session' => $sessionToken,
            'success' => $success,
            'duration_seconds' => $duration
        ]);
    }

    public function logError($message, $arr){
        return true;
    }
    public function info($message, $arr){
        return true;
    }

    public function log($level, $message, $arr){
        return true;
    }
}

class SecurityManager {
    public function generateSessionToken(): string {
        return bin2hex(random_bytes(32));
    }

    public function validateChunkIntegrity(string $data, string $checksum): bool {
        return hash('md5', $data) === $checksum;
    }

    public function sanitizePath(string $path): string {
        return basename(preg_replace('/[^a-zA-Z0-9._-]/', '', $path));
    }
}
