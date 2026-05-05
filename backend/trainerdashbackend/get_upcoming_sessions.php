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

$upcoming_sessions = [];

try {
    // Get trainer_id from the trainers table using user_id
    $stmt = $conn->prepare("SELECT id FROM trainers WHERE user_id = ?");
    $stmt->bind_param('i', $trainer_user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $trainer_data = $result->fetch_assoc();
    $trainer_id = $trainer_data['id'] ?? null;
    $stmt->close();

    if ($trainer_id) {
        // Fetch upcoming sessions
        $current_datetime = date('Y-m-d H:i:s');
        $stmt = $conn->prepare("
            SELECT 
                b.id AS booking_id,
                b.title AS session_title,
                b.date,
                b.time,
                u.fullname AS client_name,
                u.picture AS client_picture
            FROM bookings b
            JOIN users u ON b.user_id = u.id
            WHERE b.trainer_id = ? 
            AND b.status = 'Confirmed' 
            AND CONCAT(b.date, ' ', b.time) > ?
            ORDER BY b.date ASC, b.time ASC
        ");
        $stmt->bind_param('is', $trainer_id, $current_datetime);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $upcoming_sessions[] = $row;
        }
        $stmt->close();
    }

    echo json_encode($upcoming_sessions);

} catch (Exception $e) {
    error_log("Error fetching upcoming sessions for trainer {$trainer_user_id}: " . $e->getMessage());
    echo json_encode(['error' => 'Failed to fetch upcoming sessions']);
} finally {
    $conn->close();
}
