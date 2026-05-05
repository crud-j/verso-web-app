<?php

class RateLimiter
{
    /**
     * Checks if a specific action has exceeded its rate limit.
     *
     * @param string $action The identifier for the action (e.g., 'otp_verify', 'otp_resend').
     * @param int $maxAttempts The maximum number of attempts allowed.
     * @param int $period The time period in seconds.
     * @return bool True if the request is allowed, false if the limit is exceeded.
     */
    public static function check(string $action, int $maxAttempts, int $period): bool
    {
        if (!isset($_SESSION['rate_limiter'])) {
            $_SESSION['rate_limiter'] = [];
        }
        if (!isset($_SESSION['rate_limiter'][$action])) {
            $_SESSION['rate_limiter'][$action] = [];
        }

        $currentTime = time();
        $timestamps = $_SESSION['rate_limiter'][$action];

        // Remove timestamps older than the defined period
        $timestamps = array_filter($timestamps, function ($timestamp) use ($currentTime, $period) {
            return ($currentTime - $timestamp) < $period;
        });

        if (count($timestamps) >= $maxAttempts) {
            return false; // Limit exceeded
        }

        // Add current attempt timestamp and update session
        $timestamps[] = $currentTime;
        $_SESSION['rate_limiter'][$action] = $timestamps;

        return true; // Allowed
    }

    /**
     * Gets the remaining time in seconds until the user can try again.
     *
     * @param string $action The identifier for the action.
     * @param int $period The time period in seconds.
     * @return int The remaining time in seconds.
     */
    public static function getRetryAfter(string $action, int $period): int
    {
        $timestamps = $_SESSION['rate_limiter'][$action] ?? [];
        if (empty($timestamps)) {
            return 0;
        }

        $firstAttemptTime = reset($timestamps);
        return ($firstAttemptTime + $period) - time();
    }
}