<?php
// backend/get_availability.php

require_once __DIR__ . '/config.php';
header('Content-Type: application/json');

$trainer_id = isset($_GET['trainer_id']) ? (int)$_GET['trainer_id'] : 0;
$month = isset($_GET['month']) ? (int)$_GET['month'] : date('n');
$year = isset($_GET['year']) ? (int)$_GET['year'] : date('Y');

if ($trainer_id <= 0) {
    echo json_encode(['fully_booked_dates' => []]);
    exit();
}

// A trainer is considered fully booked if they have 8 or more sessions on a given day.
define('MAX_BOOKINGS_PER_DAY', 8);

try {
    $conn = getDbConnection();
    // Query to count confirmed or pending bookings for the given trainer for each day in the selected month.
    $stmt = $conn->prepare("
        SELECT 
            DAY(date) as day
        FROM bookings
        WHERE trainer_id = ? 
          AND MONTH(date) = ? 
          AND YEAR(date) = ?
          AND status IN ('Pending', 'Confirmed')
        GROUP BY date
        HAVING COUNT(id) >= ?
    ");
    $maxBookings = MAX_BOOKINGS_PER_DAY;
    $stmt->bind_param('iiii', $trainer_id, $month, $year, $maxBookings);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $fully_booked_days = array_column($result->fetch_all(MYSQLI_ASSOC), 'day');

    $stmt->close();
    $conn->close();

    echo json_encode(['fully_booked_dates' => $fully_booked_days]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to fetch availability.']);
}