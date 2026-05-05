<?php
session_start();
require_once __DIR__ . '/backend/notification_helper.php';
require_once __DIR__ . '/backend/config.php';

$token = $_GET['token'] ?? '';
$code = $_GET['code'] ?? '';

if (empty($token) || empty($code)) {
    die('Invalid verification link. <a href="login.php">Try again</a>');
}

try {
    $conn = getDbConnection();
    $conn->begin_transaction();

    $stmt = $conn->prepare("SELECT user_id, code, expiry FROM google_verifications WHERE token = ?");
    $stmt->bind_param('s', $token);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    if ($row && $row['expiry'] > time() && (int)$row['code'] === (int)$code) {
        $user_id = (int)$row['user_id'];

        // Update user to verified
        // Set status to 'active' and membership to 'pending_profile' to match the local registration flow.
        $update_stmt = $conn->prepare("UPDATE users SET email_verified = 1, account_status = 'active', membership_status = 'pending_profile' WHERE id = ? AND email_verified = 0");
        $update_stmt->bind_param('i', $user_id);
        $update_stmt->execute();
        $affected_rows = $update_stmt->affected_rows;
        $update_stmt->close();

        if ($affected_rows > 0) {
            // Fetch user details for session
            $user_stmt = $conn->prepare("SELECT fullname, email, picture, role FROM users WHERE id = ?");
            $user_stmt->bind_param('i', $user_id);
            $user_stmt->execute();
            $user_result = $user_stmt->get_result();
            $user = $user_result->fetch_assoc();
            $user_stmt->close();

            // Set session for immediate login on the other tab
            $_SESSION['user_id'] = $user_id;
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['oauth_provider'] = 'google';
            $_SESSION['role'] = $user['role'];
            $_SESSION['user_picture'] = $user['picture'];
            $_SESSION['user_fullname'] = $user['fullname'];
            $_SESSION['login_time'] = time();

            // Notify admin that the user has completed verification
            create_notification($conn, 1, 'user_verified', "User '{$user['fullname']}' has completed email verification.", 'admin', 'how_to_reg', ['link' => 'customers']);
        }

        // Delete verification record
        $delete_stmt = $conn->prepare("DELETE FROM google_verifications WHERE token = ?");
        $delete_stmt->bind_param('s', $token);
        $delete_stmt->execute();
        $delete_stmt->close();
        
        $stmt->close();
        $conn->commit();

        // Unset verification session variables as they are no longer needed
        unset($_SESSION['gauth_verification_code']);
        unset($_SESSION['gauth_verification_email']);
        unset($_SESSION['gauth_verification_token']);

        // Instead of redirecting, show a success page.
        // The original tab will detect the change and redirect automatically.
        echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Verification Successful</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>body { background-color: #111827; color: #e5e7eb; }</style>
</head>
<body class="flex items-center justify-center min-h-screen text-center">
    <div class="p-8">
        <h1 class="text-3xl font-bold text-green-400 mb-4">Account Verified!</h1>
        <p class="text-lg text-gray-300">You can now close this tab. Your original window should redirect you automatically.</p>
    </div>
</body>
</html>
HTML;
    } else {
        $conn->rollback();
        $stmt->close();
        die('Invalid or expired verification link. <a href="google_login.php">Resend confirmation</a>');
    }
} catch (Exception $e) {
    error_log('Verification error: ' . $e->getMessage());
    // The ping() method is deprecated in PHP 8.1.
    // A better approach is to check if the connection object exists and if a transaction is active.
    // The `rollback()` call will throw an exception if the connection is lost, which is acceptable here.
    if (isset($conn) && $conn->thread_id) {
        $conn->rollback();
    }
    die('Error verifying account. <a href="login.php">Try again</a>');
}