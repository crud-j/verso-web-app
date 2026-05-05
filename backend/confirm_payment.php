<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start(); // Ensure session is started at the very beginning

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/shared_functions.php';
require_once __DIR__ . '/notification_helper.php';
require_once __DIR__ . '/../mailer.php'; // Assuming mailer.php is in the root

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method Not Allowed']);
    exit();
}

// Basic session check for admin (you might have a more robust auth system)
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access. Admin privileges required.']);
    exit();
}

$conn = getDbConnection();
$conn->begin_transaction();

try {
    $paymentId = filter_input(INPUT_POST, 'payment_id', FILTER_VALIDATE_INT);

    if (!$paymentId) {
        throw new Exception('Invalid payment ID provided.');
    }

    // Fetch payment details
    $stmt = $conn->prepare("SELECT p.user_id, p.plan_id_string, p.plan, p.amount, p.payment_status, p.created_at, u.fullname AS customer_name, u.email AS customer_email
                            FROM payments p
                            JOIN users u ON p.user_id = u.id
                            WHERE p.id = ?");
    $stmt->bind_param('i', $paymentId);
    $stmt->execute();
    $payment = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$payment) {
        throw new Exception('Payment not found.');
    }

    if ($payment['payment_status'] === 'Paid') {
        throw new Exception('Payment is already confirmed.');
    }

    if ($payment['payment_status'] !== 'Pending Confirmation') {
        throw new Exception('Payment cannot be confirmed. Current status: ' . $payment['payment_status']);
    }

    // 1. Update payment status to 'Paid'
    $stmt = $conn->prepare("UPDATE payments SET payment_status = 'Paid' WHERE id = ?");
    $stmt->bind_param('i', $paymentId);
    $stmt->execute();
    $stmt->close();

    $userId = $payment['user_id'];
    $planName = $payment['plan'];
    $customerName = $payment['customer_name'];
    $customerEmail = $payment['customer_email'];

    // Check if it's a membership payment
    $membershipStmt = $conn->prepare("SELECT id FROM memberships WHERE payment_id = ?");
    $membershipStmt->bind_param('i', $paymentId);
    $membershipStmt->execute();
    $membership = $membershipStmt->get_result()->fetch_assoc();
    $membershipStmt->close();

    if ($membership) {
        // It's a membership payment
        // Update membership status to 'active'
        $stmt = $conn->prepare("UPDATE memberships SET status = 'active' WHERE payment_id = ?");
        $stmt->bind_param('i', $paymentId);
        $stmt->execute();
        $stmt->close();

        // Update user's main membership status
        $stmt = $conn->prepare("UPDATE users SET membership_status = 'active' WHERE id = ?");
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $stmt->close();

        // Notify customer: Membership Activated
        $notifMsg = "Your '{$planName}' membership has been activated! Welcome to the club.";
        create_notification($conn, $userId, 'membership_activated', $notifMsg, 'Billing', 'workspace_premium', ['plan' => $planName, 'payment_id' => $paymentId]);
        sendEmail($customerEmail, "VersoGym: Membership Activated", "Hello {$customerName},<br><br>{$notifMsg}<br><br>Thank you,<br>VersoGym Team");

    } else {
        // Check if it's a booking payment
        $bookingStmt = $conn->prepare("SELECT id, trainer_id, title, date, time FROM bookings WHERE payment_id = ?");
        $bookingStmt->bind_param('i', $paymentId);
        $bookingStmt->execute();
        $booking = $bookingStmt->get_result()->fetch_assoc();
        $bookingStmt->close();

        if ($booking) {
            // It's a booking payment
            // Update booking status to 'Confirmed'
            $stmt = $conn->prepare("UPDATE bookings SET status = 'Confirmed' WHERE payment_id = ?");
            $stmt->bind_param('i', $paymentId);
            $stmt->execute();
            $stmt->close();

            // Notify customer: Booking Confirmed
            $notifMsg = "Your booking for '{$booking['title']}' on {$booking['date']} at {$booking['time']} has been confirmed!";
            create_notification($conn, $userId, 'booking_confirmed', $notifMsg, 'Bookings', 'event_available', ['booking_id' => $booking['id'], 'payment_id' => $paymentId]);
            sendEmail($customerEmail, "VersoGym: Booking Confirmed", "Hello {$customerName},<br><br>{$notifMsg}<br><br>Thank you,<br>VersoGym Team");

            // Notify trainer
            $trainerUserQ = $conn->prepare("SELECT u.fullname AS trainer_name, u.email AS trainer_email, u.id AS trainer_user_id FROM trainers t JOIN users u ON t.user_id = u.id WHERE t.id = ?");
            $trainerUserQ->bind_param('i', $booking['trainer_id']);
            $trainerUserQ->execute();
            $trainerDetails = $trainerUserQ->get_result()->fetch_assoc();
            $trainerUserQ->close();

            if ($trainerDetails) {
                $trainerNotifMsg = "New confirmed booking from '{$customerName}' for '{$booking['title']}' on {$booking['date']} at {$booking['time']}.";
                create_notification($conn, $trainerDetails['trainer_user_id'], 'new_booking', $trainerNotifMsg, 'Bookings', 'book_online', ['booking_id' => $booking['id']]);
                sendEmail($trainerDetails['trainer_email'], "VersoGym: New Confirmed Booking", "Hello {$trainerDetails['trainer_name']},<br><br>{$trainerNotifMsg}<br><br>Thank you,<br>VersoGym Team");
            }
        } else {
            // If neither membership nor booking, it's an unlinked payment.
            // Still mark as paid, but no further actions.
            error_log("Payment ID {$paymentId} confirmed but not linked to a membership or booking.");
        }
    }

    $conn->commit();
    echo json_encode(['success' => true, 'message' => 'Payment confirmed successfully.']);

} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error confirming payment: ' . $e->getMessage()]);
    error_log('Error in confirm_payment.php: ' . $e->getMessage());
} finally {
    if ($conn) {
        $conn->close();
    }
}
?>