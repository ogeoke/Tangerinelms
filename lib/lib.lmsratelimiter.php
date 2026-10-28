<?php

class LMSRateLimiter
{
    /** how long a login stays locked after the last failed attempt (and the window failed attempts are counted in) */
    public const LOGIN_LOCK_MINUTES = 10;

    protected int $minutes;
    protected int $maxAttempts;

    public function __construct(int $minutes = 10, int $maxAttempts = 3)
    {
        $this->minutes = $minutes;
        $this->maxAttempts = $maxAttempts;
    }

    public function check(string $scope): array
    {
        if (!$this->tableExists()) {
            return $this->allowedResponse();
        }

        $row = $this->getRecentRateLimit($scope);

        if (!$row || empty($row['last_attempt_at'])) {
            return $this->allowedResponse();
        }

        return $this->validateRateLimit($row);
    }

    /** Forget the attempts of this client (ip or fingerprint), e.g. after a successful login. */
    public function resetRateLimit(string $scope): void
    {
        if (!$this->tableExists()) {
            return;
        }

        $rateLimitData = $this->computeRateLimitData();
        sql_query(getQuery('RateLimit', 'deleteRateLimit', [
            'ip' => $rateLimitData['ip'],
            'fingerprint' => $rateLimitData['fingerprint'],
            'scope' => $scope,
        ]));
    }

    /**
     * Failed attempts of the last $minutes minutes, summed over the clock windows they fell in: a lock lasts from the
     * last attempt, not until the next 10-minute clock boundary, and attempts straddling a boundary still add up.
     */
    protected function getRecentRateLimit(string $scope): ?array
    {
        $rateLimitData = $this->computeRateLimitData();

        $row = sql_fetch_assoc(sql_query(getQuery('RateLimit', 'selectRecentRateLimit', [
            'ip' => $rateLimitData['ip'],
            'fingerprint' => $rateLimitData['fingerprint'],
            'since' => date('Y-m-d H:i:s', time() - $this->minutes * 60),
            'scope' => $scope,
        ])));

        return $row ?: null;
    }

    public function createRateLimitRecord(string $scope): void
    {
        if (!$this->tableExists()) {
            return;
        }

        $rateLimitData = $this->computeRateLimitData();

        // Delete expired windows
        $deleteQuery = getQuery("RateLimit", "deleteExpiredWindows", [
            'minutes' => $this->minutes,
        ]);
        sql_query($deleteQuery);

        // Insert or increment current window
        $insertQuery = getQuery("RateLimit", "insertRateLimit", [
            'ip' => $rateLimitData['ip'],
            'fingerprint' => $rateLimitData['fingerprint'],
            'windowStart' => $rateLimitData['windowStart'],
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

    protected function validateRateLimit(array $row): array
    {
        $allowed = true;
        $reasons = [];
        $waitSeconds = 0;
        $waitMinutes = 0;
        $lastAttemptTime = isset($row['last_attempt_at']) ? strtotime($row['last_attempt_at']) : false;
        $lockEndTime = $lastAttemptTime ? $lastAttemptTime + ($this->minutes * 60) : null;

        if ($lockEndTime !== null && $lockEndTime > time()) {
            $ipAttempts = (int)($row['ip_count'] ?? 0);
            $fpAttempts = (int)($row['fingerprint_count'] ?? 0);

            // Check if limit exceeded
            if ($ipAttempts >= $this->maxAttempts || $fpAttempts >= $this->maxAttempts) {
                $allowed = false;

                if ($ipAttempts >= $this->maxAttempts) {
                    $reasons[] = 'ip_rate_limit_exceeded';
                }
                if ($fpAttempts >= $this->maxAttempts) {
                    $reasons[] = 'fingerprint_rate_limit_exceeded';
                }

                // the full lock duration counts from the last failed attempt
                $waitSeconds = $lockEndTime - time();
                $waitMinutes = ceil($waitSeconds / 60);
            }
        }

        return [
            'allowed' => $allowed,
            'reasons' => $reasons,
            'max_attempt' => $this->maxAttempts,
            'attempts' => [
                'ip' => $row['ip_count'] ?? 0,
                'fingerprint' => $row['fingerprint_count'] ?? 0,
                'total' => max(($row['ip_count'] ?? 0), ($row['fingerprint_count'] ?? 0))
            ],
            'wait_seconds' => $waitSeconds,
            'wait_minutes' => $waitMinutes,
            'wait_for' => $waitMinutes,
            'window_duration' => $this->minutes,
            'window_started_at' => $lastAttemptTime ? date('Y-m-d H:i:s', $lastAttemptTime) : null,
            'window_ends_at' => $lockEndTime ? date('Y-m-d H:i:s', $lockEndTime) : null,
            'current_time' => date('Y-m-d H:i:s'),
        ];
    }

    public function computeRateLimitData(): array
    {
        // Get IP from various possible headers
        $ipSources = [
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_REAL_IP',
            'HTTP_CLIENT_IP',
            'REMOTE_ADDR'
        ];

        $ip = 'unknown';
        foreach ($ipSources as $source) {
            if (!empty($_SERVER[$source])) {
                $ip = trim(explode(',', $_SERVER[$source])[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    break;
                }
            }
        }

        // Clean IP if still invalid
        if ($ip === 'unknown' || !filter_var($ip, FILTER_VALIDATE_IP)) {
            $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        }

        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';

        $fingerprint = hash('sha256', $ip . '|' . $userAgent);

        $windowInterval = $this->minutes * 60;
        $windowStartTimestamp = floor(time() / $windowInterval) * $windowInterval;
        $windowStart = date('Y-m-d H:i:s', $windowStartTimestamp);

        return [
            'ip' => $ip,
            'fingerprint' => $fingerprint,
            'windowStart' => $windowStart,
            'userAgent' => $userAgent,
            'windowStartTimestamp' => $windowStartTimestamp,
            'windowEndTimestamp' => $windowStartTimestamp + $windowInterval
        ];
    }

    protected function allowedResponse(): array
    {
        $rateLimitData = $this->computeRateLimitData();

        return [
            'allowed' => true,
            'reasons' => [],
            'attempts' => ['ip' => 0, 'fingerprint' => 0, 'total' => 0],
            'max_attempt' => $this->maxAttempts,
            'wait_seconds' => 0,
            'wait_minutes' => 0,
            'wait_for' => 0,
            'window_duration' => $this->minutes,
            'window_started_at' => $rateLimitData['windowStart'],
            'window_ends_at' => date('Y-m-d H:i:s', $rateLimitData['windowEndTimestamp']),
            'current_time' => date('Y-m-d H:i:s'),
        ];
    }
}
