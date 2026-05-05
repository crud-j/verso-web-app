<?php
session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/notification_helper.php';

header('Content-Type: application/json');

function send_json_response(bool $success, string $message, string $redirect_url = '', int $statusCode = 200)
{
    http_response_code($statusCode);
    echo json_encode(['success' => $success, 'message' => $message, 'redirect_url' => $redirect_url]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(false, 'Invalid request method.', '', 405);
}

$data = json_decode(file_get_contents('php://input'), true);
$email = $data['email'] ?? null;
$token = $data['token'] ?? null;
$submitted_code = $data['code'] ?? null;

if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL) || empty($token) || empty($submitted_code)) {
    send_json_response(false, 'Invalid verification data provided.', '', 400);
}

try {
    $conn = getDbConnection();
    $conn->begin_transaction();

    // 1. Get user_id from email
    $user_stmt = $conn->prepare("SELECT id, fullname, email, picture, role FROM users WHERE email = ?");
    $user_stmt->bind_param('s', $email);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    $user = $user_result->fetch_assoc();
    $user_stmt->close();

    if (!$user) {
        throw new Exception("User not found for email: " . $email);
    }
    $user_id = (int)$user['id'];

    // 2. Retrieve verification record using user_id and token
    $stmt = $conn->prepare("SELECT user_id, code, expiry FROM google_verifications WHERE user_id = ? AND token = ?");
    $stmt->bind_param('is', $user_id, $token);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();

    if ($row && $row['expiry'] > time() && (int)$row['code'] === (int)$submitted_code) {
        // Code is valid and not expired

        // Update user to verified
        $update_stmt = $conn->prepare("UPDATE users SET email_verified = 1, account_status = 'active', membership_status = 'pending_profile' WHERE id = ? AND email_verified = 0");
        $update_stmt->bind_param('i', $user_id);
        $update_stmt->execute();
        $affected_rows = $update_stmt->affected_rows;
        $update_stmt->close();

        if ($affected_rows > 0) {
            // Set session for immediate login
            $_SESSION['user_id'] = $user_id;
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['oauth_provider'] = 'google';
            $_SESSION['role'] = $user['role'];
            $_SESSION['user_picture'] = $user['picture'];
            $_SESSION['user_fullname'] = $user['fullname'];
            $_SESSION['login_time'] = time();

            create_notification($conn, 1, 'user_verified', "User '{$user['fullname']}' has completed Google email verification.", 'admin', 'how_to_reg', ['link' => 'customers']);
        }

        // Delete verification record
        $delete_stmt = $conn->prepare("DELETE FROM google_verifications WHERE user_id = ? AND token = ?");
        $delete_stmt->bind_param('is', $user_id, $token);
        $delete_stmt->execute();
        $delete_stmt->close();
        $conn->commit();
        send_json_response(true, 'Account verified successfully!', 'register.php'); // Redirect to register.php for profile setup
    } else {
        $conn->rollback();
        send_json_response(false, 'Incorrect or expired verification code. Please try again or resend the email.', '', 400);
    }
} catch (Exception $e) {
    error_log('Google AJAX verification error: ' . $e->getMessage());
    if (isset($conn) && $conn->thread_id) {
        $conn->rollback();
    }
    send_json_response(false, 'An unexpected error occurred during verification. Please try again.', '', 500);
}
?>