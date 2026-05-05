<?php
session_start();
require_once __DIR__ . '/../config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'trainer') {
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$trainer_user_id = $_SESSION['user_id'];
$conn = getDbConnection();

try {
    $stmt = $conn->prepare("SELECT id, message, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 20");
    $stmt->bind_param('i', $trainer_user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $notifications = $result->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['notifications' => $notifications]);
} catch (Exception $e) {
    echo json_encode(['error' => 'Failed to fetch notifications.']);
} finally {
    $conn->close();
}