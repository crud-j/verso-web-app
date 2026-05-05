<?php
// backend/booking.php

// --- DEPRECATION NOTICE ---
// This file is deprecated. All booking and payment initiations are now handled
// via the 'create_gcash_payment' action in 'api.php'. This ensures a
// consistent and modern payment flow that aligns with the webhook logic.

// For now, redirect to dashboard with a warning
if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Optional: Log deprecated usage
    error_log('DEPRECATED: booking.php accessed via POST on ' . date('Y-m-d H:i:s'));
}

header('Location: ../customerdash.php?view=booking&deprecated=1');
exit('This payment endpoint is deprecated. Please use the API.');

// -------------------------------------------------------------------
// BELOW IS KEPT FOR BACKWARD COMPATIBILITY (IF NEEDED)
// -------------------------------------------------------------------

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function clean_input($data)
{
    return htmlspecialchars(strip_tags(trim($data)));
}

// Get form data
$name = clean_input($_POST['name'] ?? '');
$email = clean_input($_POST['email'] ?? '');
$phone = clean_input($_POST['phone'] ?? '');
$trainer_id = !empty($_POST['trainer_id']) ? (int)$_POST['trainer_id'] : null;
$service = clean_input($_POST['service'] ?? '');
$date = clean_input($_POST['date'] ?? '');
$time = clean_input($_POST['time'] ?? '');
$notes = clean_input($_POST['notes'] ?? '');
$package = clean_input($_POST['package'] ?? 'single');
$amount = (float)($_POST['amount'] ?? 150.0);

// Basic validation
if (empty($name) || empty($email) || empty($date) || empty($time) || empty($trainer_id) || empty($amount)) {
    header('Location: ../index.php?booking_error=Please fill all required fields.#booking');
    exit();
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    header('Location: ../index.php?booking_error=Invalid email address.#booking');
    exit();
}

$user_id = null;
if (isset($_SESSION['user_id'])) {
    $user_id = (int)$_SESSION['user_id'];
}

try {
    $conn = getDbConnection();

    // If not logged in, find user by email
    if (!$user_id) {
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $user_id = $result->fetch_assoc()['id'];
        }
        $stmt->close();
    }

    // If still no user, redirect to register
    if (!$user_id) {
        $_SESSION['pending_booking'] = $_POST;
        header('Location: ../register.php?source=booking');
        exit();
    }

    // --- BUILD FLAT METADATA (NO NESTING!) ---
    $metadata = [
        'user_id'        => (string)$user_id,
        'payment_type'   => 'booking',
        'name'           => $name,
        'email'          => $email,
        'phone'          => $phone,
        'trainer_id'     => (string)$trainer_id,
        'service'        => $service,
        'booking_date'   => $date,
        'booking_time'   => $time,
        'notes'          => $notes,
        'package'        => $package,
        'amount_php'     => number_format($amount, 2),
        'reference'      => 'BOOK-' . $user_id . '-' . time(),
        'created_at'     => gmdate('Y-m-d H:i:s'),
        'source'         => 'versogym_legacy',
    ];

    // FORCE ALL VALUES TO STRINGS (PayMongo requirement)
    $metadata = array_map('strval', $metadata);

    // DEBUG: Log metadata
    error_log('LEGACY booking.php METADATA: ' . json_encode($metadata));

    // --- Create GCash Source via PayMongoHelper ---
    require_once __DIR__ . '/PayMongoHelper.php';

    $billing = [
        'name'  => $name,
        'email' => $email,
        'phone' => $phone
    ];

    $returnUrl = BASE_URL . '/customerdash.php';

    $sourceResponse = PayMongoHelper::createGcashSource($amount, $metadata, $returnUrl, $billing);

    if ($sourceResponse['success'] && !empty($sourceResponse['checkout_url'])) {
        header('Location: ' . $sourceResponse['checkout_url']);
        exit();
    } else {
        throw new Exception($sourceResponse['error'] ?? 'Unknown PayMongo error');
    }

} catch (Exception $e) {
    error_log('Booking/PayMongo Error (legacy): ' . $e->getMessage() . "\n" . $e->getTraceAsString());
    header('Location: ../index.php?booking_error=' . urlencode('Payment failed. Please try again.') . '#booking');
    exit();
}