<?php
class ProctoringLogger {
    /** One log line per entry: request values may hold anything, so keep only token characters, and flatten messages. */
    private static function clean($value, bool $token = true): string
    {
        $value = (string) $value;

        return $token ? preg_replace('/[^A-Za-z0-9_-]/', '', $value) : str_replace(["\r", "\n"], ' ', $value);
    }

    public function  logChunkUpload(string $sessionToken, int $chunkIndex, float $uploadTime) {
        $file_size = $_FILES['chunk']['size'] ?? 0;
        $date = date("Y-m-d H:i:s");
        $sessionToken = self::clean($sessionToken);
        $content = "date: $date, sessionToken: {$sessionToken}, chunkIndex: {$chunkIndex}, message: Chunk uploaded, uploadTime: {$uploadTime}, fileSize: {$file_size}\n";
        $logDir = _base_ . '/plugins/Proctoring/Logs';
        $logFile = $logDir . '/upload.log';
        // Create Logs directory if it doesn't exist
        if (!is_dir($logDir)) {
            mkdir($logDir, 0775, true); // true = recursive creation
        }
        file_put_contents($logFile, $content, FILE_APPEND);
    }

    public function logError($message, $arr){
        $date = date("Y-m-d H:i:s");
        $session = self::clean($arr['session'] ?? '');
        $chunk = self::clean($arr['chunk'] ?? '');
        $message = self::clean($message, false);
        $error = self::clean($arr['error'] ?? '', false);
        $content = "date: $date, sessionToken: {$session}, chunkIndex: {$chunk},  message: {$message}, error: {$error}\n";

        $logDir = _base_ . '/plugins/Proctoring/Logs';
        $logFile = $logDir . '/error.log';

        // Create Logs directory if it doesn't exist
        if (!is_dir($logDir)) {
            mkdir($logDir, 0775, true); // true = recursive creation
        }

        file_put_contents($logFile, $content, FILE_APPEND);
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
