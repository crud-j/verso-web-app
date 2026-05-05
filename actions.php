<?php
// backend/actions.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/backend/email_templates.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;


/**
 * Fetches all essential data for the initial dashboard load.
 * @param int $user_id
 * @return array
 */
function get_dashboard_essentials($user_id) {
    $conn = getDbConnection();
    $response = [
        'user' => [],
        'notifications' => [],
        'workouts' => [],
        'streak' => 0,
        'active_buddies' => []
    ];

    // User data with explicit fullName mapping
    $stmt = $conn->prepare("SELECT id, fullname, email, picture, age, gender, fitness_goals, phone, membership_status FROM users WHERE id = ?");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($user) {
        $user['fullName'] = trim($user['fullname'] ?? ''); // Map to JS-expected camelCase
    }
    $response['user'] = $user ?: [];

    // Notifications
    $stmt = $conn->prepare("SELECT id, type, message, data, icon, is_read, category, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 50");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $response['notifications'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Workouts for dashboard (e.g., last 30 days)
    $stmt = $conn->prepare("SELECT id, title, date, time, type, status FROM workouts WHERE user_id = ? AND date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) ORDER BY date DESC, time DESC");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $response['workouts'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Workout Streak
    $streak = 0;
    $streak_q = $conn->prepare("SELECT DISTINCT date FROM workouts WHERE user_id = ? AND status = 'completed' ORDER BY date DESC");
    $streak_q->bind_param('i', $user_id);
    $streak_q->execute();
    $dates = $streak_q->get_result()->fetch_all(MYSQLI_ASSOC);
    $streak_q->close();

    if (count($dates) > 0) {
        $today = new DateTime();
        $yesterday = (new DateTime())->modify('-1 day');
        $last_workout_date = new DateTime($dates[0]['date']);

        if ($last_workout_date->format('Y-m-d') === $today->format('Y-m-d') || $last_workout_date->format('Y-m-d') === $yesterday->format('Y-m-d')) {
            $streak = 1;
            for ($i = 0; $i < count($dates) - 1; $i++) {
                $current = new DateTime($dates[$i]['date']);
                $previous = new DateTime($dates[$i+1]['date']);
                if ($current->diff($previous)->days == 1) {
                    $streak++;
                } else {
                    break;
                }
            }
        }
    }
    $response['streak'] = $streak;

    // Active buddies
    $stmt = $conn->prepare("SELECT u.id, u.fullname, u.picture FROM users u JOIN buddies b ON (u.id = b.user1_id OR u.id = b.user2_id) WHERE (b.user1_id = ? OR b.user2_id = ?) AND b.status = 'accepted' AND u.id != ?");
    $stmt->bind_param('iii', $user_id, $user_id, $user_id);
    $stmt->execute();
    $response['active_buddies'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $conn->close();
    return $response;
}

/**
 * Fetches all workouts for a user.
 * @param int $user_id
 * @return array
 */
function get_workouts($user_id) {
    $conn = getDbConnection();
    $stmt = $conn->prepare("SELECT id, title, date, time, type, status FROM workouts WHERE user_id = ? ORDER BY date DESC, time DESC");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $workouts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $conn->close();
    return ['workouts' => $workouts];
}

/**
 * Fetches all transactions for a user.
 * @param int $user_id
 * @return array
 */
function get_transactions($user_id) {
    $conn = getDbConnection();
    $stmt = $conn->prepare("SELECT id, plan, amount, payment_method, payment_status, gcash_name, reference_no, created_at FROM payments WHERE user_id = ? ORDER BY created_at DESC");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $payments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $conn->close();
    return ['payments' => $payments];
}

/**
 * Fetches BMI history for a user.
 * @param int $user_id
 * @return array
 */
function get_bmi_history($user_id) {
    $conn = getDbConnection();
    $stmt = $conn->prepare("SELECT id, bmi_value, category, recorded_at FROM bmi_history WHERE user_id = ? ORDER BY recorded_at DESC");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $history = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $conn->close();
    return ['bmi_history' => $history];
}

/**
 * Fetches chat users, buddies, and requests.
 * @param int $user_id
 * @return array
 */
function get_chat_buddies_data($user_id) {
    $conn = getDbConnection();
    $response = [
        'chat_users' => [],
        'blocked_user_ids' => []
    ];

    // Fetch all users who are admins or have a buddy relationship with the current user
    $sql = "
        SELECT u.id, u.fullname, u.picture, u.role, u.fitness_goals, u.last_seen,
               b.status as buddy_status, b.action_user_id
        FROM users u
        LEFT JOIN buddies b ON (
            (b.user1_id = u.id AND b.user2_id = ?) OR
            (b.user1_id = ? AND b.user2_id = u.id)
        )
        WHERE u.id != ? AND (u.role = 'admin' OR b.id IS NOT NULL)
        GROUP BY u.id
        ORDER BY u.role DESC, u.fullname ASC
    ";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('iii', $user_id, $user_id, $user_id);
    $stmt->execute();
    $response['chat_users'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Fetch blocked users (implementation depends on schema, assuming a `blocked_users` table)
    // For now, returning an empty array.
    // $stmt = $conn->prepare("SELECT blocked_user_id FROM blocked_users WHERE user_id = ?");
    // $stmt->bind_param('i', $user_id);
    // $stmt->execute();
    // $blocked_result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    // $response['blocked_user_ids'] = array_column($blocked_result, 'blocked_user_id');
    // $stmt->close();

    $conn->close();
    return $response;
}

/**
 * Fetches potential buddies (users who are not already buddies).
 * @param int $user_id
 * @return array
 */
function get_potential_buddies($user_id) {
    $conn = getDbConnection();
    $sql = "
        SELECT u.id, u.fullname, u.picture, u.email, u.fitness_goals
        FROM users u
        WHERE u.role = 'customer' AND u.id != ?
        AND u.id NOT IN (
            SELECT user2_id FROM buddies WHERE user1_id = ?
            UNION
            SELECT user1_id FROM buddies WHERE user2_id = ?
        )
        LIMIT 50
    ";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('iii', $user_id, $user_id, $user_id);
    $stmt->execute();
    $users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $conn->close();
    return ['users' => $users];
}

/**
 * Fetches chat messages between two users.
 * @param int $user_id
 * @param int $other_user_id
 * @return array
 */
function get_chat_messages_for_user($user_id, $other_user_id) {
    $conn = getDbConnection();
    $stmt = $conn->prepare("SELECT id, from_user_id, to_user_id, message, created_at, is_read FROM chat_messages WHERE (from_user_id = ? AND to_user_id = ?) OR (from_user_id = ? AND to_user_id = ?) ORDER BY created_at ASC");
    $stmt->bind_param('iiii', $user_id, $other_user_id, $other_user_id, $user_id);
    $stmt->execute();
    $messages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $conn->close();
    return ['messages' => $messages];
}

/**
 * Fetches feed posts.
 * @param int $user_id
 * @param int $offset
 * @return array
 */
function get_feed_posts($user_id, $offset = 0) {
    $conn = getDbConnection();
    $limit = 10;
    $stmt = $conn->prepare("SELECT f.id, f.content, f.image, f.created_at, u.id as author_id, u.fullname as author_name, u.picture as author_avatar FROM feed_posts f JOIN users u ON f.user_id = u.id ORDER BY f.created_at DESC LIMIT ? OFFSET ?");
    $stmt->bind_param('ii', $limit, $offset);
    $stmt->execute();
    $posts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $conn->close();
    return ['feed_posts' => $posts];
}

/**
 * Fetches a user's public profile.
 * @param int $user_id_to_view
 * @return array
 */
function get_user_profile($user_id_to_view) {
    $conn = getDbConnection();
    $stmt = $conn->prepare("SELECT id, fullname, email, picture, fitness_goals FROM users WHERE id = ?");
    $stmt->bind_param('i', $user_id_to_view);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $conn->close();
    return ['user' => $user];
}

/**
 * Fetches mutual buddies between two users.
 * @param int $current_user_id
 * @param int $other_user_id
 * @return array
 */
function get_mutual_buddies($current_user_id, $other_user_id) {
    $conn = getDbConnection();
    // This is a complex query. It finds buddies of the current user and checks if they are also buddies of the other user.
    $sql = "
        SELECT u.id, u.fullname, u.picture
        FROM users u
        JOIN (
            SELECT user2_id as buddy_id FROM buddies WHERE user1_id = ? AND status = 'accepted'
            UNION
            SELECT user1_id as buddy_id FROM buddies WHERE user2_id = ? AND status = 'accepted'
        ) AS my_buddies ON u.id = my_buddies.buddy_id
        WHERE u.id IN (
            SELECT user2_id FROM buddies WHERE user1_id = ? AND status = 'accepted'
            UNION
            SELECT user1_id FROM buddies WHERE user2_id = ? AND status = 'accepted'
        )
    ";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('iiii', $current_user_id, $current_user_id, $other_user_id, $other_user_id);
    $stmt->execute();
    $mutuals = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $conn->close();
    return ['mutual_buddies' => $mutuals];
}

/**
 * Handles the Server-Sent Events stream for live updates.
 */
function handle_live_updates_stream() {
    header('Content-Type: text/event-stream');
    header('Cache-Control: no-cache');
    header('Connection: keep-alive');

    session_write_close(); // Close session to allow other requests

    $user_id = $_SESSION['user_id'] ?? 0;
    if ($user_id <= 0) exit();

    $last_notif_id = 0;
    $last_message_id = 0;
    $last_feed_timestamp = $_GET['last_feed_timestamp'] ?? date('Y-m-d H:i:s');

    $start_time = time();
    while (time() - $start_time < 25) { // Keep connection open for ~25 seconds
        $conn = getDbConnection();

        // Check for new notifications
        $notif_stmt = $conn->prepare("SELECT id, type, message, data, icon, is_read, category, created_at FROM notifications WHERE user_id = ? AND id > ? ORDER BY id ASC");
        $notif_stmt->bind_param('ii', $user_id, $last_notif_id);
        $notif_stmt->execute();
        $new_notifications = $notif_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $notif_stmt->close();

        foreach ($new_notifications as $notif) {
            echo "event: notification\n";
            echo "data: " . json_encode($notif) . "\n\n";
            $last_notif_id = max($last_notif_id, (int)$notif['id']);
        }

        // Check for new chat messages
        $msg_stmt = $conn->prepare("SELECT id, from_user_id, to_user_id, message, created_at FROM chat_messages WHERE to_user_id = ? AND id > ? ORDER BY id ASC");
        $msg_stmt->bind_param('ii', $user_id, $last_message_id);
        $msg_stmt->execute();
        $new_messages = $msg_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $msg_stmt->close();

        foreach ($new_messages as $msg) {
            echo "event: chat_message\n";
            echo "data: " . json_encode($msg) . "\n\n";
            $last_message_id = max($last_message_id, (int)$msg['id']);
        }

        // Check for new feed posts
        $feed_stmt = $conn->prepare("SELECT id, created_at FROM feed_posts WHERE created_at > ? ORDER BY created_at DESC LIMIT 1");
        $feed_stmt->bind_param('s', $last_feed_timestamp);
        $feed_stmt->execute();
        $new_post = $feed_stmt->get_result()->fetch_assoc();
        $feed_stmt->close();

        if ($new_post) {
            echo "event: new_feed_post\n";
            echo "data: " . json_encode($new_post) . "\n\n";
            $last_feed_timestamp = $new_post['created_at'];
        }

        $conn->close();
        ob_flush();
        flush();
        if (connection_aborted()) break;
        sleep(2);
    }
    echo "event: eof\n\n"; // Signal clean shutdown
}

/**
 * Adds a new workout.
 * @param int $user_id
 * @param string $title
 * @param string $date
 * @param string $time
 * @param string $type
 * @param string $recurrence
 * @return array
 */
function add_workout($user_id, $title, $date, $time, $type, $recurrence) {
    $conn = getDbConnection();
    $stmt = $conn->prepare("INSERT INTO workouts (user_id, title, date, time, type, status) VALUES (?, ?, ?, ?, ?, 'scheduled')");
    $stmt->bind_param('issss', $user_id, $title, $date, $time, $type);
    $ok = $stmt->execute();
    $stmt->close();
    $conn->close();
    return ['success' => $ok];
}

/**
 * Updates a workout's status.
 * @param int $user_id
 * @param int $workout_id
 * @param string $status
 * @return array
 */
function update_workout_status($user_id, $workout_id, $status) {
    $conn = getDbConnection();
    $stmt = $conn->prepare("UPDATE workouts SET status = ? WHERE id = ? AND user_id = ?");
    $stmt->bind_param('sii', $status, $workout_id, $user_id);
    $ok = $stmt->execute();
    $stmt->close();
    $conn->close();
    return ['success' => $ok];
}

/**
 * Cancels a workout.
 * @param int $user_id
 * @param int $workout_id
 * @return array
 */
function cancel_workout($user_id, $workout_id) {
    $conn = getDbConnection();
    $stmt = $conn->prepare("DELETE FROM workouts WHERE id = ? AND user_id = ?");
    $stmt->bind_param('ii', $workout_id, $user_id);
    $ok = $stmt->execute();
    $stmt->close();
    $conn->close();
    return ['success' => $ok];
}

/**
 * Books an appointment.
 * @param int $user_id
 * @param array $booking_data
 * @return array
 */
function book_appointment($user_id, $booking_data) {
    $conn = getDbConnection();
    $conn->begin_transaction();

    try {
        // Insert into bookings
        $stmt = $conn->prepare("INSERT INTO bookings (user_id, trainer_id, date, time, notes, title, status) VALUES (?, ?, ?, ?, ?, ?, 'Pending')");
        $stmt->bind_param('iissss', $user_id, $booking_data['trainer_id'], $booking_data['date'], $booking_data['time'], $booking_data['notes'], $booking_data['service_type']);
        $stmt->execute();
        $booking_id = $stmt->insert_id;
        $stmt->close();

        // Insert into payments
        $stmt = $conn->prepare("INSERT INTO payments (user_id, plan, amount, payment_method, payment_status, gcash_name, reference_no) VALUES (?, ?, ?, ?, 'Pending Confirmation', ?, ?)");
        $stmt->bind_param('isdsss', $user_id, $booking_data['service_type'], $booking_data['amount'], $booking_data['payment_method'], $booking_data['gcash_name'], $booking_data['payment_reference']);
        $stmt->execute();
        $stmt->close();

        // Notify all admins
        $message = "New booking request from user ID: $user_id for {$booking_data['service_type']}.";
        notify_all_admins($conn, 'booking_request', $message, 'Bookings', 'book_online', ['user_id' => $user_id, 'booking_id' => $booking_id]);

        $conn->commit();
        return ['success' => true];
    } catch (Exception $e) {
        $conn->rollback();
        error_log("Booking Error: " . $e->getMessage());
        return ['success' => false, 'error' => 'Could not process booking.'];
    }
}

/**
 * Submits a manual payment for admin confirmation.
 * @param int $user_id
 * @param array $payload
 * @return array
 */
function submit_manual_payment($user_id, $payload) {
    $conn = getDbConnection();

    try {
        $fullname = $payload['first_name'] . ' ' . $payload['last_name'];
        
        $stmt = $conn->prepare("INSERT INTO payments (user_id, plan, amount, payment_method, payment_status, gcash_name, reference_no, fullname) VALUES (?, ?, ?, ?, 'Pending Confirmation', ?, ?, ?)");
        $stmt->bind_param('isdssss', $user_id, $payload['plan'], $payload['amount'], $payload['payment_method'], $payload['gcash_name'], $payload['reference_no'], $fullname);
        $stmt->execute();
        $stmt->close();

        // Notify all admins
        $notif_msg = "New manual payment from '{$fullname}' for {$payload['plan']} (₱{$payload['amount']}) is awaiting confirmation.";
        notify_all_admins($conn, 'payment_pending', $notif_msg, 'Billing', 'payments', ['user_id' => $user_id, 'plan' => $payload['plan']]);

        return ['success' => true];
    } catch (Exception $e) {
        error_log("Manual Payment Error: " . $e->getMessage());
        return ['success' => false, 'error' => 'Could not submit payment. Please try again.'];
    }
}
/**
 * Saves a BMI record.
 * @param int $user_id
 * @param array $bmi_data
 * @return array
 */
function save_bmi($user_id, $bmi_data) {
    $conn = getDbConnection();
    $stmt = $conn->prepare("INSERT INTO bmi_history (user_id, bmi_value, category, height_cm, weight_kg, units) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param('idsdds', $user_id, $bmi_data['bmi_value'], $bmi_data['category'], $bmi_data['height_cm'], $bmi_data['weight_kg'], $bmi_data['units']);
    $ok = $stmt->execute();
    $entry_id = $stmt->insert_id;
    $stmt->close();

    $new_entry = null;
    if ($ok) {
        $stmt = $conn->prepare("SELECT id, bmi_value, category, recorded_at FROM bmi_history WHERE id = ?");
        $stmt->bind_param('i', $entry_id);
        $stmt->execute();
        $new_entry = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }

    $conn->close();
    return ['success' => $ok, 'entry' => $new_entry];
}

/**
 * Updates a user's profile.
 * @param int $user_id
 * @param array $profile_data
 * @return array
 */
function update_profile($user_id, $profile_data) {
    $conn = getDbConnection();

    // Handle image upload if a data URL is provided
    $picture_path = null;
    if (!empty($profile_data['picture']) && strpos($profile_data['picture'], 'data:image') === 0) {
        $img_data = $profile_data['picture'];
        list($type, $img_data) = explode(';', $img_data);
        list(, $img_data)      = explode(',', $img_data);
        $img_data = base64_decode($img_data);
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime_type = $finfo->buffer($img_data);
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
        if (in_array($mime_type, $allowed_types)) {
            $ext = str_replace('image/', '', $mime_type);
            $filename = 'user_' . $user_id . '_' . time() . '.' . $ext;
            $upload_dir = __DIR__ . '/../uploads/avatars/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            $filepath = $upload_dir . $filename;
            if (file_put_contents($filepath, $img_data)) {
                $picture_path = '/uploads/avatars/' . $filename;
            }
        }
    }

    if ($picture_path) {
        $stmt = $conn->prepare("UPDATE users SET fullname = ?, age = ?, gender = ?, fitness_goals = ?, phone = ?, picture = ? WHERE id = ?");
        $stmt->bind_param('sissssi', $profile_data['fullName'], $profile_data['age'], $profile_data['gender'], $profile_data['fitnessGoals'], $profile_data['phone'], $picture_path, $user_id);
    } else {
        $stmt = $conn->prepare("UPDATE users SET fullname = ?, age = ?, gender = ?, fitness_goals = ?, phone = ? WHERE id = ?");
        $stmt->bind_param('sisssi', $profile_data['fullName'], $profile_data['age'], $profile_data['gender'], $profile_data['fitnessGoals'], $profile_data['phone'], $user_id);
    }

    $ok = $stmt->execute();
    $stmt->close();
    $conn->close();
    return ['success' => $ok, 'new_picture' => $picture_path];
}

/**
 * Creates a new feed post.
 * @param int $user_id
 * @param string $content
 * @param string $link
 * @param array|null $image_file
 * @return array
 */
function post_feed($user_id, $content, $link, $image_file) {
    $conn = getDbConnection();
    $image_path = null;

    if ($image_file && $image_file['error'] === UPLOAD_ERR_OK) {
        $upload_dir = __DIR__ . '/../uploads/feed/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
        $ext = pathinfo($image_file['name'], PATHINFO_EXTENSION);
        $filename = 'feed_' . $user_id . '_' . time() . '.' . $ext;
        $filepath = $upload_dir . $filename;
        if (move_uploaded_file($image_file['tmp_name'], $filepath)) {
            $image_path = '/uploads/feed/' . $filename;
        }
    }

    $stmt = $conn->prepare("INSERT INTO feed_posts (user_id, content, image, link) VALUES (?, ?, ?, ?)");
    $stmt->bind_param('isss', $user_id, $content, $image_path, $link);
    $ok = $stmt->execute();
    $post_id = $stmt->insert_id;
    $stmt->close();

    $new_post = null;
    if ($ok) {
        // Notify admin
        $admin_id = 1; // Assuming admin ID is 1
        $user_stmt = $conn->prepare("SELECT fullname FROM users WHERE id = ?");
        $user_stmt->bind_param('i', $user_id);
        $user_stmt->execute();
        $user_result = $user_stmt->get_result()->fetch_assoc();
        $user_fullname = $user_result ? $user_result['fullname'] : 'A user';
        $user_stmt->close();

        $notif_msg = $user_fullname . " created a new post in the community feed.";
        $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, type, message, icon, category, data) VALUES (?, 'new_feed_post', ?, 'dynamic_feed', 'Feed', ?)");
        $notif_data = json_encode(['post_id' => $post_id, 'user_id' => $user_id]);
        $notif_stmt->bind_param('iss', $admin_id, $notif_msg, $notif_data);
        $notif_stmt->execute();
        $notif_stmt->close();

        $stmt = $conn->prepare("SELECT f.id, f.content, f.image, f.created_at, u.fullname as author_name, u.picture as author_avatar FROM feed_posts f JOIN users u ON f.user_id = u.id WHERE f.id = ?");
        $stmt->bind_param('i', $post_id);
        $stmt->execute();
        $new_post = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }

    $conn->close();
    return ['success' => $ok, 'post' => $new_post];
}

/**
 * Manages buddy relationships (request, accept, decline, remove).
 * @param int $user_id
 * @param int $other_user_id
 * @param string $buddy_action
 * @return array
 */
function manage_buddy($user_id, $other_user_id, $buddy_action) {
    $conn = getDbConnection();
    $status = 'failed';

    if ($buddy_action === 'request') {
        $stmt = $conn->prepare("INSERT INTO buddies (user1_id, user2_id, status, action_user_id) VALUES (?, ?, 'pending', ?)");
        $stmt->bind_param('iii', $user_id, $other_user_id, $user_id);
        if ($stmt->execute()) $status = 'sent';
        $stmt->close();
    } elseif ($buddy_action === 'accept') {
        $stmt = $conn->prepare("UPDATE buddies SET status = 'accepted', action_user_id = ? WHERE (user1_id = ? AND user2_id = ?) OR (user1_id = ? AND user2_id = ?)");
        $stmt->bind_param('iiiii', $user_id, $user_id, $other_user_id, $other_user_id, $user_id);
        if ($stmt->execute()) $status = 'accepted';
        $stmt->close();
    } elseif ($buddy_action === 'decline' || $buddy_action === 'remove') {
        $stmt = $conn->prepare("DELETE FROM buddies WHERE (user1_id = ? AND user2_id = ?) OR (user1_id = ? AND user2_id = ?)");
        $stmt->bind_param('iiii', $user_id, $other_user_id, $other_user_id, $user_id);
        if ($stmt->execute()) $status = ($buddy_action === 'decline' ? 'declined' : 'removed');
        $stmt->close();
    }

    $conn->close();
    return ['success' => $status !== 'failed', 'status' => $status];
}

/**
 * Sends a chat message.
 * @param int $from_user_id
 * @param int $to_user_id
 * @param string $message
 * @return array
 */
function send_message($from_user_id, $to_user_id, $message) {
    $conn = getDbConnection();
    $stmt = $conn->prepare("INSERT INTO chat_messages (from_user_id, to_user_id, message) VALUES (?, ?, ?)");
    $stmt->bind_param('iis', $from_user_id, $to_user_id, $message);
    $ok = $stmt->execute();
    $message_id = $stmt->insert_id;
    $stmt->close();

    $new_message = null;
    if ($ok) {
        // Check if the message is sent to an admin and notify them
        $recipient_stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
        $recipient_stmt->bind_param('i', $to_user_id);
        $recipient_stmt->execute();
        $recipient_result = $recipient_stmt->get_result()->fetch_assoc();
        $recipient_stmt->close();

        if ($recipient_result && $recipient_result['role'] === 'admin') {
            $sender_stmt = $conn->prepare("SELECT fullname FROM users WHERE id = ?");
            $sender_stmt->bind_param('i', $from_user_id);
            $sender_stmt->execute();
            $sender_result = $sender_stmt->get_result()->fetch_assoc();
            $sender_name = $sender_result ? $sender_result['fullname'] : 'A user';
            $sender_stmt->close();

            $notif_msg = "You have a new message from " . $sender_name . ".";
            $notif_data = json_encode(['chat_partner_id' => $from_user_id]);
            $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, type, message, icon, category, data) VALUES (?, 'new_chat_message', ?, 'chat', 'Chat', ?)");
            $notif_stmt->bind_param('iss', $to_user_id, $notif_msg, $notif_data);
            $notif_stmt->execute();
            $notif_stmt->close();
        }

        $stmt = $conn->prepare("SELECT * FROM chat_messages WHERE id = ?");
        $stmt->bind_param('i', $message_id);
        $stmt->execute();
        $new_message = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }

    $conn->close();
    return ['success' => $ok, 'message' => $new_message];
}

/**
 * Marks a chat as read.
 * @param int $user_id
 * @param int $from_user_id
 * @return array
 */
function mark_chat_read($user_id, $from_user_id) {
    $conn = getDbConnection();
    $stmt = $conn->prepare("UPDATE chat_messages SET is_read = 1 WHERE to_user_id = ? AND from_user_id = ? AND is_read = 0");
    $stmt->bind_param('ii', $user_id, $from_user_id);
    $ok = $stmt->execute();
    $stmt->close();
    $conn->close();
    return ['success' => $ok];
}

/**
 * Handles user typing event for real-time feedback.
 * @param int $user_id
 * @param int $to_user_id
 */
function handle_user_typing($user_id, $to_user_id) {
    // This is for real-time events. We can use a simple file-based or cache-based system.
    // For now, we'll just acknowledge the request. In a full SSE implementation, this would trigger an event.
    // This function is a placeholder for a more complex real-time system.
}

/**
 * Marks a notification as read/unread.
 * @param int $user_id
 * @param int $notification_id
 * @param int $is_read
 * @return array
 */
function mark_notification($user_id, $notification_id, $is_read) {
    $conn = getDbConnection();
    $stmt = $conn->prepare("UPDATE notifications SET is_read = ? WHERE id = ? AND user_id = ?");
    $stmt->bind_param('iii', $is_read, $notification_id, $user_id);
    $ok = $stmt->execute();
    $stmt->close();
    $conn->close();
    return ['success' => $ok];
}

/**
 * Clears all notifications for a user.
 * @param int $user_id
 * @return array
 */
function clear_notifications($user_id) {
    $conn = getDbConnection();
    $stmt = $conn->prepare("DELETE FROM notifications WHERE user_id = ?");
    $stmt->bind_param('i', $user_id);
    $ok = $stmt->execute();
    $stmt->close();
    $conn->close();
    return ['success' => $ok];
}

/**
 * Likes or unlikes a post.
 * @param int $user_id
 * @param int $post_id
 * @return array
 */
function like_post($user_id, $post_id) {
    $conn = getDbConnection();
    // Check if already liked
    $stmt = $conn->prepare("SELECT id FROM post_likes WHERE user_id = ? AND post_id = ?");
    $stmt->bind_param('ii', $user_id, $post_id);
    $stmt->execute();
    $is_liked = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($is_liked) {
        // Unlike
        $stmt = $conn->prepare("DELETE FROM post_likes WHERE id = ?");
        $stmt->bind_param('i', $is_liked['id']);
        $ok = $stmt->execute();
        $stmt->close();
    } else {
        // Like
        $stmt = $conn->prepare("INSERT INTO post_likes (user_id, post_id) VALUES (?, ?)");
        $stmt->bind_param('ii', $user_id, $post_id);
        $ok = $stmt->execute();
        $stmt->close();
    }

    $conn->close();
    return ['success' => $ok];
}

/**
 * Adds a comment to a post.
 * @param int $user_id
 * @param int $post_id
 * @param string $comment_text
 * @return array
 */
function comment_on_post($user_id, $post_id, $comment_text) {
    $conn = getDbConnection();
    $stmt = $conn->prepare("INSERT INTO post_comments (user_id, post_id, comment) VALUES (?, ?, ?)");
    $stmt->bind_param('iis', $user_id, $post_id, $comment_text);
    $ok = $stmt->execute();
    $comment_id = $stmt->insert_id;
    $stmt->close();

    $new_comment = null;
    if ($ok) {
        $stmt = $conn->prepare("SELECT c.id, c.comment, c.created_at, u.fullname as author_name, u.picture as author_avatar FROM post_comments c JOIN users u ON c.user_id = u.id WHERE c.id = ?");
        $stmt->bind_param('i', $comment_id);
        $stmt->execute();
        $new_comment = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }

    $conn->close();
    return ['success' => $ok, 'comment' => $new_comment];
}

/**
 * Deletes a feed post (admin action).
 * @param int $user_id
 * @param int $post_id
 * @return array
 */
function admin_delete_feed_post($user_id, $post_id) {
    $conn = getDbConnection();
    // Check if user is admin
    $stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($user && $user['role'] === 'admin') {
        $stmt = $conn->prepare("DELETE FROM feed_posts WHERE id = ?");
        $stmt->bind_param('i', $post_id);
        $ok = $stmt->execute();
        $stmt->close();
        $conn->close();
        return ['success' => $ok];
    }

    $conn->close();
    return ['success' => false, 'error' => 'Permission denied.'];
}

/**
 * Handles forgot email request.
 * @param string $query (phone or username)
 * @return array
 */
function handle_forgot_email($query) {
    $conn = getDbConnection();
    // The username is derived from the email, so we search by email part or phone.
    $username_query = $query . '%';
    $stmt = $conn->prepare("SELECT fullname, email FROM users WHERE phone = ? OR email LIKE ? LIMIT 1");
    $stmt->bind_param('ss', $query, $username_query);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();
    $conn->close();

    if ($user) {
        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = SMTP_HOST;
            $mail->SMTPAuth = true;
            $mail->Username = SMTP_USERNAME;
            $mail->Password = SMTP_PASSWORD;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            $mail->Port = SMTP_PORT;
            $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
            $mail->addAddress($user['email'], $user['fullname']);
            $mail->isHTML(true);
            $mail->Subject = 'Your Verso Gym Account Email';
            $email_body = get_forgot_email_template($user['fullname'], $user['email']);
            $mail->Body = get_email_base_template($mail->Subject, $email_body);
            $mail->AltBody = "Hello {$user['fullname']}, the email for your account is: {$user['email']}";
            $mail->send();
            return ['success' => true, 'message' => 'If an account matches, an email has been sent with your account details.'];
        } catch (Exception $e) {
            error_log("Forgot Email Error: " . $e->getMessage());
            return ['success' => false, 'error' => 'Could not send recovery email. Please try again later.'];
        }
    }

    // Generic success message to prevent user enumeration
    return ['success' => true, 'message' => 'If an account matches, an email has been sent with your account details.'];
}

/**
 * Handles forgot password request.
 * @param string $query (email or username)
 * @return array
 */
function handle_forgot_password($query) {
    $conn = getDbConnection();
    $stmt = $conn->prepare("SELECT id, fullname, email FROM users WHERE email = ? OR email LIKE ? LIMIT 1");
    $username_query = $query . '@%';
    $stmt->bind_param('ss', $query, $username_query);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();

    if ($user) {
        try {
            // Generate secure token
            $token = bin2hex(random_bytes(32));
            $token_hash = hash('sha256', $token);
            $expiry = new DateTime('+1 hour');
            $expiry_str = $expiry->format('Y-m-d H:i:s');

            // Store token hash in the database
            $stmt_insert = $conn->prepare("INSERT INTO password_resets (email, token_hash, expiry) VALUES (?, ?, ?)");
            $stmt_insert->bind_param('sss', $user['email'], $token_hash, $expiry_str);
            $stmt_insert->execute();
            $stmt_insert->close();

            // Get base URL from config or construct it
            $base_url = defined('BASE_URL') ? BASE_URL : (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" . $_SERVER['HTTP_HOST'];
            $reset_link = $base_url . '/reset_password.php?token=' . $token;

            // Send email
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = SMTP_HOST;
            $mail->SMTPAuth = true;
            $mail->Username = SMTP_USERNAME;
            $mail->Password = SMTP_PASSWORD;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            $mail->Port = SMTP_PORT;
            $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
            $mail->addAddress($user['email'], $user['fullname']);
            $mail->isHTML(true);
            $mail->Subject = 'Verso Gym Password Reset Request';
            $email_body = get_forgot_password_template($user['fullname'], $reset_link);
            $mail->Body = get_email_base_template($mail->Subject, $email_body);
            $mail->AltBody = "Hello {$user['fullname']}, use this link to reset your password: {$reset_link}";
            $mail->send();

            $conn->close();
            return ['success' => true, 'message' => 'If an account with that email or username exists, a password reset link has been sent.'];

        } catch (Exception $e) {
            error_log("Forgot Password Error: " . $e->getMessage());
            if (isset($conn) && $conn->thread_id) $conn->close();
            return ['success' => false, 'error' => 'Could not send password reset email. Please try again later.'];
        }
    }

    if (isset($conn) && $conn->thread_id) $conn->close();
    // Generic success message to prevent user enumeration
    return ['success' => true, 'message' => 'If an account with that email or username exists, a password reset link has been sent.'];
}

/**
 * Edits a feed post (admin action).
 * @param int $user_id
 * @param int $post_id
 * @param string $content
 * @return array
 */
function admin_edit_feed_post($user_id, $post_id, $content) {
    $conn = getDbConnection();
    // Check if user is admin
    $stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($user && $user['role'] === 'admin') {
        $stmt = $conn->prepare("UPDATE feed_posts SET content = ? WHERE id = ?");
        $stmt->bind_param('si', $content, $post_id);
        $ok = $stmt->execute();
        $stmt->close();
        $conn->close();
        return ['success' => $ok, 'content' => $content];
    }

    $conn->close();
    return ['success' => false, 'error' => 'Permission denied.'];
}