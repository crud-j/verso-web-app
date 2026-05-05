<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$message = "Thank you for your payment! Your booking is being processed. You will receive a confirmation email shortly.";

// You can retrieve source_id if you need to display specific info, but it's not required here.
// $source_id = $_GET['source_id'] ?? null;

$_SESSION['booking_success'] = $message;

header('Location: ../../index.php?booking_success=1#booking');
exit();
