<?php

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/../mailer.php';
require_once __DIR__ . '/../backend/email_templates.php';
require_once __DIR__ . '/RateLimiter.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

function send_json_response(bool $success, string $message, int $statusCode = 200)
{
    http_response_code($statusCode);
    echo json_encode(['success' => $success, 'message' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(false, 'Invalid request method.', 405);
}

$data = json_decode(file_get_contents('php://input'), true);
$email = $data['email'] ?? null;

if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    send_json_response(false, 'A valid email is required.', 400);
}

// --- RATE LIMITING: 3 requests per 10 minutes per email ---
$resendAttemptsLimit = 3;
$resendPeriod = 600; // 10 minutes
if (!RateLimiter::check('resend_gauth_' . $email, $resendAttemptsLimit, $resendPeriod)) {
    $retryAfter = RateLimiter::getRetryAfter('resend_gauth_' . $email, $resendPeriod);
    send_json_response(false, 'Too many resend requests. Please try again in ' . ceil($retryAfter / 60) . ' minutes.', 429);
}

try {
    $conn = getDbConnection();

    // Find the user by email
    $stmt = $conn->prepare("SELECT id, fullname, email_verified FROM users WHERE email = ?");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();

    if (!$user) {
        send_json_response(false, 'No account found with that email address.', 404);
    }

    if ($user['email_verified'] == 1) {
        send_json_response(false, 'This account is already verified.', 400);
    }

    $user_id = (int)$user['id'];
    $fullname = $user['fullname'];

    // Generate new verification code and token
    $code = rand(10, 99);
    $token = bin2hex(random_bytes(16));
    $expiry = time() + 3600; // 1 hour expiry

    // Store in DB, overwriting if one already exists for this user
    $v_stmt = $conn->prepare("INSERT INTO google_verifications (user_id, code, token, expiry) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE code = ?, token = ?, expiry = ?");
    $v_stmt->bind_param('iissisi', $user_id, $code, $token, $expiry, $code, $token, $expiry);
    $v_stmt->execute();
    $v_stmt->close();

    // Send verification email using the centralized mailer function
    $verify_url = rtrim(BASE_URL, '/') . '/verify_google.php?token=' . $token . '&code=' . $code;
    $email_subject = 'Confirm Your Account for Verso Gym';
    $email_body = get_google_verification_template($fullname, $code, $verify_url);
    $email_html = get_email_base_template($email_subject, $email_body);

    send_email($email, $fullname, $email_subject, $email_html, "Your Verso Gym verification code is {$code}.");

    // Update the code in the user's session so the verification page shows the new code
    $_SESSION['gauth_verification_code'] = $code;
    $_SESSION['gauth_verification_token'] = $token; // Update token in session

    $conn->close();

    send_json_response(true, 'A new verification email has been sent successfully!');

} catch (Exception $e) {
    error_log('Resend verification error: ' . $e->getMessage());
    // In production, you might want a more generic error message
    send_json_response(false, 'An error occurred. Please try again later.', 500);
}

?>
