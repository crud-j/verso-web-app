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

$metrics = [
    'total_clients' => 0,
    'upcoming_sessions' => 0,
    'earnings_this_month' => '₱0.00',
    'client_satisfaction' => 'N/A'
];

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
        // Total Clients: Count unique users who have confirmed or completed bookings with this trainer
        $stmt = $conn->prepare("SELECT COUNT(DISTINCT user_id) AS total_clients FROM bookings WHERE trainer_id = ? AND (status = 'Confirmed' OR status = 'Completed')");
        $stmt->bind_param('i', $trainer_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $metrics['total_clients'] = $result->fetch_assoc()['total_clients'];
        $stmt->close();

        // Upcoming Sessions: Count confirmed bookings in the future
        $current_datetime = date('Y-m-d H:i:s');
        $stmt = $conn->prepare("SELECT COUNT(*) AS upcoming_sessions FROM bookings WHERE trainer_id = ? AND status = 'Confirmed' AND CONCAT(date, ' ', time) > ?");
        $stmt->bind_param('is', $trainer_id, $current_datetime);
        $stmt->execute();
        $result = $stmt->get_result();
        $metrics['upcoming_sessions'] = $result->fetch_assoc()['upcoming_sessions'];
        $stmt->close();

        // Earnings This Month: Sum amounts from payments linked to this trainer's bookings for the current month
        $stmt = $conn->prepare("
            SELECT SUM(p.amount) AS monthly_earnings
            FROM payments p
            JOIN bookings b ON p.booking_id = b.id
            WHERE b.trainer_id = ?
            AND p.payment_status = 'Completed'
            AND MONTH(p.created_at) = MONTH(CURDATE())
            AND YEAR(p.created_at) = YEAR(CURDATE())
        ");
        $stmt->bind_param('i', $trainer_id);
        $stmt->execute();
        $earnings_result = $stmt->get_result()->fetch_assoc();
        $metrics['earnings_this_month'] = '₱' . number_format($earnings_result['monthly_earnings'] ?? 0, 2);
        $stmt->close();

        // Client Satisfaction: Calculate average rating
        $stmt = $conn->prepare("SELECT AVG(rating) AS avg_rating FROM trainer_ratings WHERE trainer_id = ?");
        $stmt->bind_param('i', $trainer_id);
        $stmt->execute();
        $rating_result = $stmt->get_result()->fetch_assoc();
        $avg_rating = $rating_result['avg_rating'];
        $metrics['client_satisfaction'] = $avg_rating ? number_format($avg_rating, 1) . '/5' : 'N/A';
    }

    echo json_encode($metrics);

} catch (Exception $e) {
    error_log("Error fetching dashboard metrics for trainer {$trainer_user_id}: " . $e->getMessage());
    echo json_encode(['error' => 'Failed to fetch dashboard metrics']);
} finally {
    $conn->close();
}
