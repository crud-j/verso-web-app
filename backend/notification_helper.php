<?php
/**
 * backend/notification_helper.php
 * Centralized function for creating notifications.
 */

if (!function_exists('create_notification')) {
    /**
     * Creates a notification for a specific user.
     *
     * @param mysqli $conn The database connection object.
     * @param int $user_id The ID of the user to notify.
     * @param string $type A short identifier for the notification type (e.g., 'new_user', 'booking_confirmed').
     * @param string $message The main notification message text.
     * @param string $category The category for filtering (e.g., 'System', 'Bookings', 'Billing').
     * @param string $icon The Material Symbols icon name (e.g., 'person_add', 'check_circle').
     * @param array|null $data Optional structured data (as a PHP array) to be stored as JSON.
     * @return bool True on success, false on failure.
     */
    function create_notification(mysqli $conn, int $user_id, string $type, string $message, string $category, string $icon, ?array $data = null): bool
    {
        if ($user_id <= 0) { // Ensure a valid user ID is provided.
            return false;
        }

        // Convert data array to JSON string, or null if not provided
        $json_data = $data ? json_encode($data) : null;

        $sql = "INSERT INTO notifications (user_id, type, message, category, icon, data, is_read) 
                VALUES (?, ?, ?, ?, ?, ?, 0)";
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) return false;

        $stmt->bind_param('isssss', $user_id, $type, $message, $category, $icon, $json_data);
        $success = $stmt->execute();
        $stmt->close();

        return $success;
    }
}

if (!function_exists('notify_all_admins')) {
    /**
     * Creates a notification for all admin users.
     *
     * @param mysqli $conn The database connection object.
     * @param string $type A short identifier for the notification type.
     * @param string $message The main notification message text.
     * @param string $category The category for filtering.
     * @param string $icon The Material Symbols icon name.
     * @param array|null $data Optional structured data to be stored as JSON.
     */
    function notify_all_admins(mysqli $conn, string $type, string $message, string $category, string $icon, ?array $data = null)
    {
        $admin_q = $conn->query("SELECT id FROM users WHERE role = 'admin'");
        if ($admin_q) {
            $admins = $admin_q->fetch_all(MYSQLI_ASSOC);
            $admin_q->close();

            foreach ($admins as $admin) {
                create_notification($conn, $admin['id'], $type, $message, $category, $icon, $data);
            }
        }
    }
}

if (!function_exists('send_booking_status_email')) {
    /**
     * Sends a booking status update email to a user.
     *
     * @param mysqli $conn The database connection.
     * @param int $bookingId The ID of the booking.
     * @param string $newStatus The new status ('Confirmed', 'Declined', 'Cancelled').
     * @param string|null $notes Optional notes from the admin.
     * @return bool True on success, false on failure.
     */
    function send_booking_status_email(mysqli $conn, int $bookingId, string $newStatus, ?string $notes = null): bool
    {
        // 1. Fetch all necessary details for the email
        $sql = "SELECT
                    b.title,
                    b.date,
                    b.time,
                    u.fullname AS user_fullname,
                    u.email AS user_email,
                    t.name AS trainer_name
                FROM bookings b
                JOIN users u ON b.user_id = u.id
                LEFT JOIN trainers t ON b.trainer_id = t.id
                WHERE b.id = ?";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param('i', $bookingId);
        $stmt->execute();
        $result = $stmt->get_result();
        $booking = $result->fetch_assoc();
        $stmt->close();

        if (!$booking) {
            error_log("send_booking_status_email failed: Could not find booking with ID {$bookingId}");
            return false;
        }

        // 2. Prepare and send the email
        $email_subject = "Your Verso Gym Booking has been {$newStatus}";
        $email_body = get_booking_status_update_template($booking['user_fullname'], $booking['title'], date('F j, Y', strtotime($booking['date'])), date('g:i A', strtotime($booking['time'])), $newStatus, $booking['trainer_name'] ?? 'N/A', $notes);
        $email_html = get_email_base_template($email_subject, $email_body);

        try {
            send_email($booking['user_email'], $booking['user_fullname'], $email_subject, $email_html);
            error_log("Successfully sent booking status email to {$booking['user_email']} for booking ID {$bookingId}.");
            return true;
        } catch (Exception $e) {
            error_log("Failed to send booking status email for booking ID {$bookingId}. Error: " . $e->getMessage());
            return false;
        }
    }
}
