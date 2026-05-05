<?php
require_once __DIR__ . '/config.php'; // Correct path to config
require_once('vendor/autoload.php');
require_once __DIR__ . '/backend/notification_helper.php';

if (session_status() === PHP_SESSION_NONE) { session_start(); }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: index.php'); exit(); }

function clean_input($data) {
    return htmlspecialchars(trim((string)$data), ENT_QUOTES, 'UTF-8');
}

// Sanitize inputs
$booking_data = array_map('clean_input', $_POST);
$required = ['service', 'date', 'time', 'trainer_id', 'payment_reference', 'gcash_name', 'amount', 'package', 'name', 'email'];
foreach ($required as $key) {
    if (empty($booking_data[$key])) {
        header('Location: index.php?booking_error=Missing required field: ' . $key . '#booking');
        exit();
    }
}

$customer_name = '';
$trainer_name = '';

// Fetch customer and trainer names
try {
    $conn_names = getDbConnection();
    // Get customer name
    if (isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] > 0) {
        $stmt_customer_name = $conn_names->prepare("SELECT fullname FROM users WHERE user_id = ?");
        $stmt_customer_name->bind_param('i', $_SESSION['user_id']);
        $stmt_customer_name->execute();
        $stmt_customer_name->bind_result($customer_name);
        $stmt_customer_name->fetch();
        $stmt_customer_name->close();
    }

    // Get trainer name
    if (isset($booking_data['trainer_id']) && (int)$booking_data['trainer_id'] > 0) {
        $stmt_trainer_name = $conn_names->prepare("SELECT fullname FROM users WHERE user_id = ?");
        $stmt_trainer_name->bind_param('i', $booking_data['trainer_id']);
        $stmt_trainer_name->execute();
        $stmt_trainer_name->bind_result($trainer_name);
        $stmt_trainer_name->fetch();
        $stmt_trainer_name->close();
    }
    $conn_names->close();
} catch (Exception $e) {
    // Log error or handle it appropriately
    error_log("Error fetching user names: " . $e->getMessage());
    // Continue with booking, but names might be empty
}

if (isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] > 0) {
    $user_id = (int)$_SESSION['user_id'];
} else {
    // If user is not logged in, store data and redirect to register
    $_SESSION['pending_booking'] = $booking_data;
    header('Location: register.php?source=booking');
    exit();
}

// --- This logic now runs only for logged-in users ---
try {
    $conn = getDbConnection();
    $conn->begin_transaction();
 
    // 1. Record the payment
    $payment_status = 'Pending Confirmation';
    $payment_method = 'GCash';
    $plan = $booking_data['service'] . ' (' . ucfirst(str_replace('-', ' ', $booking_data['package'])) . ')';
    $stmt_pay = $conn->prepare("INSERT INTO payments (user_id, fullname, plan, amount, payment_method, payment_status, reference_no, gcash_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt_pay->bind_param('isdssss', $user_id, $plan, $booking_data['amount'], $payment_method, $payment_status, $booking_data['payment_reference'], $booking_data['gcash_name']);
    $stmt_pay->execute();
    $stmt_pay->close();
 
    // 2. Create the booking
    $booking_status = 'Pending';
    $stmt_booking = $conn->prepare("INSERT INTO bookings (user_id, title, date, time, status, notes, trainer_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt_booking->bind_param('isssssi', $user_id, $booking_data['service'], $booking_data['date'], $booking_data['time'], $booking_status, $booking_data['notes'], $booking_data['trainer_id']);
    $stmt_booking->execute();
    $booking_id = $conn->insert_id; // Get the newly inserted booking ID
    $stmt_booking->close();
 
    // 3. Notify admin
    $admin_id = 1; // As per admindash.php
    $admin_msg = "New booking from {$customer_name} for {$trainer_name} for {$booking_data['service']} on {$booking_data['date']}.";
    create_notification($conn, $admin_id, 'new_booking', $admin_msg, 'Bookings', 'book_online', [
        'booking_id' => $booking_id,
        'customer_id' => $user_id,
        'trainer_id' => (int)$booking_data['trainer_id']
    ]);

    // 4. Notify trainer
    $trainer_msg = "{$customer_name} submitted a booking for you for {$booking_data['service']} on {$booking_data['date']}.";
    create_notification($conn, (int)$booking_data['trainer_id'], 'new_booking_trainer', $trainer_msg, 'Bookings', 'calendar_today', [
        'booking_id' => $booking_id,
        'customer_id' => $user_id
    ]);

    // 5. Notify customer
    $customer_msg = "You have successfully booked {$booking_data['service']} with {$trainer_name} on {$booking_data['date']}.";
    create_notification($conn, $user_id, 'booking_confirmation', $customer_msg, 'Bookings', 'check_circle', [
        'booking_id' => $booking_id,
        'trainer_id' => (int)$booking_data['trainer_id']
    ]);
 
    $conn->commit();
    $conn->close();
    header('Location: index.php?booking_success=1#booking');
    exit();
} catch (Exception $e) {
    if (isset($conn)) $conn->rollback();
    header('Location: index.php?booking_error=' . urlencode($e->getMessage()) . '#booking');
    exit();
}

?>