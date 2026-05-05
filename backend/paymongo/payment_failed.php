// backend/paymongo/payment_failed.php (fixed require, assuming in paymongo/)
<?php
require_once __DIR__ . '/../../config.php'; // From paymongo/ to backend/config.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$sourceId = $_GET['source_id'] ?? null;

$message = "Your payment failed or was cancelled. Please try again.";
$statusKey = 'error';

if ($sourceId) {
    // Optional: Retrieve and log status
}

$_SESSION['payment_status_message'] = ['status' => $statusKey, 'message' => $message];
header('Location: ' . BASE_URL . '/customerdash.php');
exit();