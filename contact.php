<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/backend/notification_helper.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: ../index.php'); exit(); }

// Sanitize
$name = trim($_POST['name'] ?? '');
$email = trim($_POST['email'] ?? '');
$message = trim($_POST['message'] ?? '');
if (empty($name) || empty($email) || empty($message) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    header('Location: ../index.php?contact_error=Invalid_input#contact');
    exit();
}

try {
    $conn = getDbConnection();
    $stmt = $conn->prepare("INSERT INTO contact_messages (name, email, message) VALUES (?, ?, ?)");
    $stmt->bind_param('sss', $name, $email, $message);
    $stmt->execute();
    
    // --- NEW: Notify all admins with a more detailed message ---
    $notif_msg = "New inquiry from '{$name}'.";
    $notif_data = [
        'title' => 'New Contact Message',
        'subtitle' => "From: {$name} ({$email})",
        'message_preview' => substr($message, 0, 100) . '...',
        'link' => 'contact' // This will link the notification to the 'contact' section in the admin dash
    ];
    notify_all_admins($conn, 'contact_form', $notif_msg, 'Contact', 'email', $notif_data);
    $conn->close();
    header('Location: ../index.php?contact_success=1#contact');
    exit();
} catch (Exception $e) {
    header('Location: ../index.php?contact_error=Database_error#contact');
    exit();
}
?>