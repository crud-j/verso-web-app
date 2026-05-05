<?php
// backend/csrf.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Generates a CSRF token and stores it in the session.
 * If a token already exists, it returns the existing one.
 *
 * @return string The CSRF token.
 */
function csrf_generate() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validates a given CSRF token against the one stored in the session.
 *
 * @param string $token The token from the user's request.
 * @return bool True if valid, false otherwise.
 */
function csrf_validate($token) {
    // If no token is provided in the request, or no token exists in the session, it's invalid. This also prevents hash_equals from throwing an error on null.
    if (empty($token) || empty($_SESSION['csrf_token'])) {
        return false;
    }

    // Use hash_equals for timing-attack-safe comparison.
    $isValid = hash_equals($_SESSION['csrf_token'], $token);
    // After validation, it's good practice to unset the token to prevent reuse, though not strictly required for this fix.
    return $isValid;
}