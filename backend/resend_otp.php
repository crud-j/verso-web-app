<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/RateLimiter.php';
require_once __DIR__ . '/config.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

header('Content-Type: application/json');

function send_json_response(bool $success, string $message, int $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode(['success' => $success, 'message' => $message]);
    exit;
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$email = $_GET['email'] ?? '';

if (empty($email)) {
    send_json_response(false, 'Email parameter is missing.', 400);
}

// --- RATE LIMITING ---
// Limit 1: 1 request per 60 seconds
$resendCooldown = 60;
if (!RateLimiter::check('otp_resend_60s', 1, $resendCooldown)) {
    $retryAfter = RateLimiter::getRetryAfter('otp_resend_60s', $resendCooldown);
    send_json_response(false, 'You can request a new code in ' . $retryAfter . ' seconds.', 429);
}

// Limit 2: 3 requests per 15 minutes
$resendAttemptsLimit = 3;
$resendPeriod = 900; // 15 minutes
if (!RateLimiter::check('otp_resend_15m', $resendAttemptsLimit, $resendPeriod)) {
    $retryAfter = RateLimiter::getRetryAfter('otp_resend_15m', $resendPeriod);
    send_json_response(false, 'You have requested too many codes. Please try again in ' . ceil($retryAfter / 60) . ' minutes.', 429);
}

try {
    $conn = getDbConnection();

    // Find user
    $user_stmt = $conn->prepare("SELECT id, fullname, email_verified FROM users WHERE email = ?");
    $user_stmt->bind_param('s', $email);
    $user_stmt->execute();
    $user = $user_stmt->get_result()->fetch_assoc();
    $user_stmt->close();

    if (!$user) {
        send_json_response(false, 'No account found with that email.', 404);
    }

    if ($user['email_verified']) {
        send_json_response(false, 'This account is already verified.', 400);
    }

    $user_id = (int)$user['id'];
    $fullname = $user['fullname'];

    // Generate and store new OTP
    $otp = random_int(100000, 999999);
    $otp_hash = password_hash((string)$otp, PASSWORD_DEFAULT);
    $expiry = time() + 600; // 10 minutes

    // --- EFFICIENCY: Ensure email_verifications table has a UNIQUE index on user_id ---
    // This is required for ON DUPLICATE KEY UPDATE to work as expected.
    // If you haven't already, run this SQL query on your database:
    // ALTER TABLE email_verifications ADD UNIQUE KEY `user_id_unique` (`user_id`);

    // Use INSERT ... ON DUPLICATE KEY UPDATE to either create or update the OTP record
    $otp_stmt = $conn->prepare(
        "INSERT INTO email_verifications (user_id, otp_hash, expiry) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE otp_hash = VALUES(otp_hash), expiry = VALUES(expiry)"
    );
    $otp_stmt->bind_param('isi', $user_id, $otp_hash, $expiry);
    $otp_stmt->execute();
    $otp_stmt->close();

    // Send OTP email
    $mail = new PHPMailer(true); // Pass `true` to enable exceptions

    // --- DEBUGGING: Enable verbose SMTP debug output to find the sending issue ---
    // 0 = off (for production)
    // 1 = client messages
    // 2 = client and server messages (most useful for debugging)
    $mail->SMTPDebug = 0; // Set to 2 to see debug output, 0 for production

    $mail->isSMTP();
    // --- Your existing SMTP configuration ---
    $mail->Host = SMTP_HOST;
    $mail->SMTPAuth = true;
    $mail->Username = SMTP_USERNAME;
    $mail->Password = SMTP_PASSWORD;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
    $mail->Port = SMTP_PORT;
    $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
    // --- End of SMTP configuration ---
    $mail->addAddress($email, $fullname);
    $mail->isHTML(true);
    $mail->Subject = 'Your New Verso Gym Verification Code';
    $mail->Body = "
        <p>Hello {$fullname},</p>
        <p>Here is your new One-Time Password (OTP) to verify your email address:</p>
        <h2 style='text-align: center; font-size: 36px; letter-spacing: 5px; margin: 20px 0;'>{$otp}</h2>
        <p>This code is valid for 10 minutes.</p>
    ";
    $mail->AltBody = "Your new Verso Gym verification code is: {$otp}";
    $mail->send();

    $conn->close();

    // Return a success JSON response
    send_json_response(true, 'A new OTP has been sent to your email address.');

} catch (PHPMailerException $e) {
    // --- IMPROVEMENT: Catch PHPMailer specific exceptions for better logging ---
    // This will give you detailed errors like "SMTP connect() failed." or "Invalid address".
    error_log('PHPMailer Resend OTP Error: ' . $mail->ErrorInfo . ' | ' . $e->getMessage());
    send_json_response(false, 'An error occurred while sending the email. Please check your configuration.', 500);
} catch (\Exception $e) { // Catch any other general exceptions
    error_log('General Resend OTP Error: ' . $e->getMessage());
    send_json_response(false, 'An internal server error occurred. Please try again later.', 500);
}

?>