<?php

class LMSRateLimiter
{
    protected int $minutes;

    public function __construct(int $minutes = 10)
    {
        $this->minutes = $minutes;
    }

    public function check(string $scope, int $max_attempt = 3): array
    {
        if (!$this->tableExists()) {
            return $this->allowedResponse();
        }

        $row = $this->getRateLimitRecord($scope);

        if (!$row) {
            return $this->allowedResponse();
        }

        return $this->validateRateLimit((array)$row, $max_attempt);
    }

    public function createRateLimitRecord(string $scope): void
    {
        if (!$this->tableExists()) {
            return;
        }
        extract($this->computeRateLimitData(), EXTR_SKIP);

        // --- Delete expired windows ---
        $deleteQuery = getQuery("RateLimit", "deleteExpiredWindows", [
            'minutes' => $this->minutes,
        ]);
        sql_query($deleteQuery);

        // --- Insert or increment current window ---
        $insertQuery = getQuery("RateLimit", "insertRateLimit", [
            'ip' => $ip,
            'fingerprint' => $fingerprint,
            'windowStart' => $windowStart,
            'scope' => $scope,
        ]);

        sql_query($insertQuery);
    }

    protected function tableExists(): bool
    {
        $query = getQuery("RateLimit", "tableExists");
        $result = sql_fetch_assoc(sql_query($query));
        return !empty($result) && (int)$result['cnt'] > 0;
    }

    protected function getRateLimitRecord(string $scope): array|null|false
    {
        extract($this->computeRateLimitData(), EXTR_SKIP);

        $query = getQuery("RateLimit", "selectRateLimit", [
            'ip' => $ip,
            'fingerprint' => $fingerprint,
            'windowStart' => $windowStart,
            'scope' => $scope,
        ]);

        return sql_fetch_assoc(sql_query($query));
    }

    protected function validateRateLimit(array $row, int $max_attempt): array
    {
        $allowed = true;
        $reasons = [];

        if (isset($row['window_start'])) {
            $windowStartTime = strtotime($row['window_start']);
            $windowExpired = (time() - $windowStartTime) > ($this->minutes * 60);

            if (!$windowExpired) {
                if (($row['ip_count'] ?? 0) > $max_attempt) {
                    $allowed = false;
                    $reasons[] = 'ip_rate_limit_exceeded';
                }

                if (($row['fingerprint_count'] ?? 0) > $max_attempt) {
                    $allowed = false;
                    $reasons[] = 'fingerprint_rate_limit_exceeded';
                }
            }
        }

        return [
            'allowed' => $allowed,
            'reasons' => $reasons,
            'max_attempt' => $max_attempt,
            'attempts' => $row,
            'wait_for' => $this->minutes,
        ];
    }

    public function computeRateLimitData(): array
    {
        $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? $_SERVER['HTTP_CLIENT_IP'] ?? 'unknown';
        $ip = trim(explode(',', $ip)[0]);

        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';

        $fingerprint = hash('sha256', $ip . $userAgent);

        $windowStart = date('Y-m-d H:i:s', floor(time() / ($this->minutes * 60)) * ($this->minutes * 60));

        return compact('ip', 'fingerprint', 'windowStart', 'userAgent');
    }

    protected function allowedResponse(): array
    {
        return [
            'allowed' => true,
            'reasons' => [],
            'attempts' => [],
            'max_attempt' => null,
            'wait_for' => $this->minutes,
        ];
    }
}
