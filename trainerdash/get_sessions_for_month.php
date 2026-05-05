<?php
session_start();
require_once __DIR__ . '/../config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'trainer') {
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$trainer_user_id = $_SESSION['user_id'];
$month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT);
$year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT);

if (!$month || !$year) {
    echo json_encode(['error' => 'Invalid month or year.']);
    exit();
}

$conn = getDbConnection();

try {
    $stmt = $conn->prepare("
        SELECT b.date 
        FROM bookings b
        JOIN trainers t ON b.trainer_id = t.id
        WHERE t.user_id = ? AND MONTH(b.date) = ? AND YEAR(b.date) = ? AND b.status = 'Confirmed'
    ");
    $stmt->bind_param('iii', $trainer_user_id, $month, $year);
    $stmt->execute();
    $result = $stmt->get_result();
    echo json_encode($result->fetch_all(MYSQLI_ASSOC));
} catch (Exception $e) {
    echo json_encode(['error' => 'Failed to fetch sessions for the month.']);
} finally {
    $conn->close();
}
