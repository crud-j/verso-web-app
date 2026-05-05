
<?php
require_once __DIR__ . '/../config.php'; // From paymongo/ to backend/config.php
require_once('vendor/autoload.php');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// The webhook handles the database update.
// We just tell the user their payment is processing and it will reflect shortly.
$message = "Your payment is being processed. Your membership will be activated shortly.";
$statusKey = 'info'; // Use 'info' as it might take a few seconds

$_SESSION['payment_status_message'] = ['status' => $statusKey, 'message' => $message];
header('Location: ' . BASE_URL . '/customerdash.php');
exit();