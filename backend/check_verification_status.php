<?php
require_once __DIR__ . '/config.php';

header('Content-Type: application/json');

// Ensure session is started to handle any session-related logic if needed in the future.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['verified' => false, 'message' => 'Invalid request method.']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$email = $data['email'] ?? null;

if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['verified' => false, 'message' => 'Invalid email provided.']);
    exit;
}

try {
    $conn = getDbConnection();
    $stmt = $conn->prepare("SELECT id, email_verified, role, membership_status FROM users WHERE email = ?");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();
    $conn->close();

    if ($user && $user['email_verified'] == 1) {
        // The user is now verified.
        // We need to log them in here to establish the session for the redirect.
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['user_email'] = $email;
        $_SESSION['role'] = $user['role'];
        
        // Determine the correct redirect URL based on membership status
        if ($user['membership_status'] === 'pending_profile') {
            $redirect_url = 'register.php';
        } else {
            $redirect_url = ($user['role'] === 'admin') ? 'admindash.php' : 'customerdash.php';
        }

        // Clear Google verification session variables
        unset($_SESSION['gauth_verification_code']);
        unset($_SESSION['gauth_verification_email']);
        unset($_SESSION['gauth_verification_token']);

        echo json_encode(['verified' => true, 'redirect_url' => $redirect_url]);
    } else {
        echo json_encode(['verified' => false]);
    }
} catch (Exception $e) {
    error_log('Check verification status error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['verified' => false, 'message' => 'An internal error occurred.']);
}