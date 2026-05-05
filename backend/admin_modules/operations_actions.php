<?php

declare(strict_types=1);

if (!function_exists('vs_handle_admin_operations_actions')) {
    function vs_handle_admin_operations_actions(string $action, mysqli $conn): bool
    {
        if ($action === 'update_booking_status') {
            $id = intval($_POST['id'] ?? 0);
            $status = $_POST['status'] ?? '';
            $user_id_for_notif = intval($_POST['user_id'] ?? 0);
            if ($id <= 0 || $status === '' || $user_id_for_notif <= 0) {
                $conn->close();
                json_response(['error' => 'Invalid parameters.'], 400);
            }

            $stmt = $conn->prepare("UPDATE bookings SET status = ? WHERE id = ?");
            $stmt->bind_param('si', $status, $id);
            $ok = $stmt->execute();
            $stmt->close();

            if ($ok) {
                $booking_details_q = $conn->prepare("SELECT title, date, time FROM bookings WHERE id = ?");
                $booking_details_q->bind_param('i', $id);
                $booking_details_q->execute();
                $booking_details = $booking_details_q->get_result()->fetch_assoc();
                $booking_details_q->close();

                if ($booking_details) {
                    $title = $booking_details['title'] ?? 'booking';
                    $date = $booking_details['date'] ? date('M j, Y', strtotime($booking_details['date'])) : '';
                    $time = $booking_details['time'] ? date('g:i A', strtotime($booking_details['time'])) : '';

                    $status_text = strtolower($status);
                    $notif_msg = "Your booking for '{$title}' on {$date} at {$time} has been {$status_text}. WorkoutID:{$id}";

                    $notif_type = ($status === 'Confirmed') ? 'booking_confirmed' : 'booking_update';
                    $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, type, message, icon, category, is_read) VALUES (?, ?, ?, 'book_online', 'Bookings', 0)");
                    $notif_stmt->bind_param('iss', $user_id_for_notif, $notif_type, $notif_msg);
                    $notif_stmt->execute();
                    $notif_stmt->close();
                }
            }

            $conn->close();
            json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
            return true;
        }

        if ($action === 'add_booking' || $action === 'update_booking') {
            $user_id = intval($_POST['user_id'] ?? 0);
            $title = trim($_POST['title'] ?? '');
            $date = trim($_POST['date'] ?? '');
            $time = trim($_POST['time'] ?? '');
            $status = trim($_POST['status'] ?? 'Pending');
            $booking_id = intval($_POST['booking_id'] ?? 0);

            if ($user_id <= 0 || empty($title) || empty($date) || empty($time)) {
                $conn->close();
                json_response(['error' => 'Missing required fields.'], 400);
            }

            if ($action === 'add_booking') {
                $stmt = $conn->prepare("INSERT INTO bookings (user_id, title, date, time, status) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param('issss', $user_id, $title, $date, $time, $status);
            } else {
                if ($booking_id <= 0) {
                    $conn->close();
                    json_response(['error' => 'Invalid booking ID for update.'], 400);
                }
                $stmt = $conn->prepare("UPDATE bookings SET user_id = ?, title = ?, date = ?, time = ?, status = ? WHERE id = ?");
                $stmt->bind_param('issssi', $user_id, $title, $date, $time, $status, $booking_id);
            }
            $ok = $stmt->execute();
            $stmt->close();
            $conn->close();
            json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
            return true;
        }

        if ($action === 'delete_booking') {
            $booking_id = intval($_POST['id'] ?? 0);
            if ($booking_id <= 0) {
                $conn->close();
                json_response(['error' => 'Invalid booking ID.'], 400);
            }
            $stmt = $conn->prepare("DELETE FROM bookings WHERE id = ?");
            $stmt->bind_param('i', $booking_id);
            $ok = $stmt->execute();
            $stmt->close();
            $conn->close();
            json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
            return true;
        }

        if ($action === 'mark_contact_read') {
            $id = intval($_POST['id'] ?? 0);
            $is_read = isset($_POST['is_read']) && intval($_POST['is_read']) === 1 ? 1 : 0;
            if ($id <= 0) {
                $conn->close();
                json_response(['error' => 'Invalid parameters.'], 400);
            }
            $stmt = $conn->prepare("UPDATE contact_messages SET is_read = ? WHERE id = ?");
            $stmt->bind_param('ii', $is_read, $id);
            $ok = $stmt->execute();
            $stmt->close();
            $conn->close();
            json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
            return true;
        }

        if ($action === 'send_message') {
            $to_user_id = intval($_POST['to_user_id'] ?? 0);
            $message = trim($_POST['message'] ?? '');
            $from_user_id = $_SESSION['user_id'];

            if ($to_user_id <= 0 || empty($message)) {
                json_response(['error' => 'Invalid parameters.'], 400);
            }

            $stmt = $conn->prepare("INSERT INTO chat_messages (from_user_id, to_user_id, message) VALUES (?, ?, ?)");
            $stmt->bind_param('iis', $from_user_id, $to_user_id, $message);
            $ok = $stmt->execute();
            $stmt->close();

            if ($ok) {
                $notif_msg = "You have a new message from Admin.";
                $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, type, message, icon, category, is_read) VALUES (?, 'new_message', ?, 'chat', 'Chat', 0)");
                $notif_stmt->bind_param('is', $to_user_id, $notif_msg);
                $notif_stmt->execute();
                $notif_stmt->close();
            }

            if ($ok) {
                $response = ['success' => true, 'csrf_token' => $_SESSION['csrf_token']];

                $admin_id = $from_user_id;
                $selected_user_id = $to_user_id;

                $users_q = $conn->prepare("\n                        SELECT \n                            u.id, \n                            u.fullname, \n                            u.picture, \n                            lm.last_message, \n                            lm.last_message_time\n                        FROM users u\n                        LEFT JOIN (\n                            SELECT \n                                IF(from_user_id = ?, to_user_id, from_user_id) AS user_id,\n                                MAX(created_at) AS last_message_time,\n                                SUBSTRING_INDEX(GROUP_CONCAT(message ORDER BY created_at DESC), ',', 1) AS last_message\n                            FROM chat_messages WHERE from_user_id = ? OR to_user_id = ?\n                            GROUP BY user_id\n                        ) AS lm ON u.id = lm.user_id\n                        WHERE u.id != ?\n                        ORDER BY lm.last_message_time DESC\n                    ");
                $users_q->bind_param("iiii", $admin_id, $admin_id, $admin_id, $admin_id);
                $users_q->execute();
                $response['chat_users'] = $users_q->get_result()->fetch_all(MYSQLI_ASSOC);
                $users_q->close();

                $messages_q = $conn->prepare("SELECT id, from_user_id, to_user_id, message, created_at, is_read FROM chat_messages WHERE (from_user_id = ? AND to_user_id = ?) OR (from_user_id = ? AND to_user_id = ?) ORDER BY created_at ASC");
                $messages_q->bind_param("iiii", $admin_id, $selected_user_id, $selected_user_id, $admin_id);
                $messages_q->execute();
                $response['chat_messages'] = $messages_q->get_result()->fetch_all(MYSQLI_ASSOC);
                $messages_q->close();

                json_response($response);
            }

            json_response(['success' => false, 'error' => 'Failed to send message.']);
            return true;
        }

        if ($action === 'mark_notification_read') {
            $notif_id = intval($_POST['id'] ?? 0);
            $is_read = isset($_POST['is_read']) && intval($_POST['is_read']) === 1 ? 1 : 0;
            if ($notif_id <= 0) {
                $conn->close();
                json_response(['error' => 'Invalid notification ID.'], 400);
            }
            $stmt = $conn->prepare("UPDATE notifications SET is_read = ? WHERE id = ?");
            $stmt->bind_param('ii', $is_read, $notif_id);
            $ok = $stmt->execute();
            $stmt->close();
            $conn->close();
            json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
            return true;
        }

        if ($action === 'mark_all_read') {
            $admin_user_id = intval($_SESSION['user_id'] ?? 0);
            if ($admin_user_id > 0) {
                $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
                $stmt->bind_param('i', $admin_user_id);
                $ok = $stmt->execute();
                $stmt->close();
                $conn->close();
                json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
            }
            json_response(['error' => 'Invalid user session.'], 403);
            return true;
        }

        if ($action === 'clear_notifications') {
            $admin_user_id = intval($_SESSION['user_id'] ?? 0);
            if ($admin_user_id <= 0) {
                $conn->close();
                json_response(['error' => 'Invalid user.'], 400);
            }
            $stmt = $conn->prepare("DELETE FROM notifications WHERE user_id = ?");
            $stmt->bind_param('i', $admin_user_id);
            $ok = $stmt->execute();
            $stmt->close();

            $conn->close();
            json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
            return true;
        }

        if ($action === 'mark_chat_read') {
            $from_user_id = intval($_POST['from_user_id'] ?? 0);
            $admin_user_id = intval($_SESSION['user_id'] ?? 0);
            if ($from_user_id <= 0 || $admin_user_id <= 0) {
                $conn->close();
                json_response(['error' => 'Invalid user.'], 400);
            }
            $stmt = $conn->prepare("UPDATE chat_messages SET is_read = 1 WHERE from_user_id = ? AND to_user_id = ? AND is_read = 0");
            $stmt->bind_param('ii', $from_user_id, $admin_user_id);
            $ok = $stmt->execute();
            $stmt->close();
            $conn->close();
            json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
            return true;
        }

        if ($action === 'ban_user') {
            $user_to_ban_id = intval($_POST['user_id'] ?? 0);
            if ($user_to_ban_id <= 0) {
                $conn->close();
                json_response(['error' => 'Invalid user ID.'], 400);
            }

            if ($user_to_ban_id === intval($_SESSION['user_id'])) {
                $conn->close();
                json_response(['error' => 'You cannot ban yourself.'], 400);
            }

            $stmt = $conn->prepare("UPDATE users SET account_status = 'banned' WHERE id = ? AND role = 'customer'");
            $stmt->bind_param('i', $user_to_ban_id);
            $ok = $stmt->execute();
            $stmt->close();
            $conn->close();
            json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
            return true;
        }

        if ($action === 'broadcast_notification') {
            $message = trim($_POST['message'] ?? '');
            $icon = trim($_POST['icon'] ?? 'campaign');
            if (empty($icon)) {
                $icon = 'campaign';
            }

            if (empty($message)) {
                $conn->close();
                json_response(['error' => 'Broadcast message cannot be empty.'], 400);
            }

            $users_q = $conn->query("SELECT id FROM users WHERE role = 'customer'");
            $customer_ids = $users_q->fetch_all(MYSQLI_ASSOC);
            $users_q->close();

            if (empty($customer_ids)) {
                $conn->close();
                json_response(['success' => true, 'message' => 'No customers to notify.', 'csrf_token' => $_SESSION['csrf_token']]);
            }

            $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, type, message, icon, category, is_read) VALUES (?, 'broadcast', ?, ?, 'System Alerts', 0)");

            foreach ($customer_ids as $row) {
                $customer_id = $row['id'];
                $notif_stmt->bind_param('iss', $customer_id, $message, $icon);
                $notif_stmt->execute();
            }

            $notif_stmt->close();
            $conn->close();
            json_response(['success' => true, 'message' => 'Broadcast sent to ' . count($customer_ids) . ' customers.', 'csrf_token' => $_SESSION['csrf_token']]);
            return true;
        }

        return false;
    }
}
