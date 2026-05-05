<?php
// api.php
require_once('vendor/autoload.php');

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/api_errors.log');


require_once __DIR__ . '/config.php';
// --- FIX: Include mailer for forgot password functionality ---
require_once __DIR__ . '/mailer.php';


// --- FIX: Handle logout action before any other processing or authentication checks ---
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    // Unset all session variables
    $_SESSION = [];
    // Destroy the session
    session_destroy();
    header('Location: login.php');
    exit();
}

// --- FIX: Handle forgot password action before any authentication is required ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'forgot_password') {
    $query = trim($_POST['query'] ?? '');
    if (empty($query)) {
        json_response(['error' => 'Email or username is required.'], 400);
    }

    $conn = getDbConnection();
    // Find user by email or username (assuming username is part of the email)
    $stmt = $conn->prepare("SELECT id, fullname, email FROM users WHERE email = ? OR fullname = ? LIMIT 1");
    $stmt->bind_param('ss', $query, $query);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($user) {
        try {
            // Generate a secure, unique, and temporary token
            $token = bin2hex(random_bytes(32));
            $token_hash = hash('sha256', $token);
            $expiry = (new DateTime('+1 hour'))->format('Y-m-d H:i:s');

            // Store the token hash in the database
            $stmt_token = $conn->prepare("INSERT INTO password_resets (email, token_hash, expiry) VALUES (?, ?, ?)");
            $stmt_token->bind_param('sss', $user['email'], $token_hash, $expiry);
            $stmt_token->execute();
            $stmt_token->close();

            // Send the password reset email
            $reset_link = rtrim(BASE_URL, '/') . "/reset_password.php?token=" . $token;
            $subject = "Your VersoGym Password Reset Request";
            $body = "<p>Hello {$user['fullname']},</p><p>Click the link below to reset your password:</p><p><a href='{$reset_link}'>{$reset_link}</a></p><p>This link expires in 1 hour.</p>";
            
            send_email($user['email'], $user['fullname'], $subject, $body);

        } catch (Exception $e) {
            error_log("Forgot Password Error: " . $e->getMessage());
            // Do not reveal the error to the user for security.
        }
    }
    // Always return a success message to prevent user enumeration
    json_response(['success' => true, 'message' => 'If an account with that email or username exists, a password reset link has been sent.']);
    exit(); // Stop further execution
}

header_remove('X-Powered-By');

/*
 * DATABASE INDEXING RECOMMENDATION:
 * For optimal performance, ensure you have indexes on the following columns:
 * - `users`: `role`, `last_seen`
 * - `workouts`: `user_id`, `date`
 * - `notifications`: `user_id`, `is_read`, `created_at`
 * - `feed_posts`: `created_at`
 * - `chat_messages`: `from_user_id`, `to_user_id`, `created_at`
 * - `bmi_history`: `user_id`, `created_at`
 */

require_once __DIR__ . '/backend/csrf.php';
require_once __DIR__ . '/backend/notification_helper.php'; // Include notification helper
require_once __DIR__ . '/actions.php'; // Include actions.php
require_once __DIR__ . '/backend/shared_functions.php'; // FIX: Include shared functions for payment/booking logic.
require_once __DIR__ . '/backend/RateLimiter.php';
require_once __DIR__ . '/backend/api_modules/payment_actions.php';


// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$action = $_GET['action'] ?? '';
$publicGetActions = [
    'get_trainer_ratings',
    'get_trainers_with_reviews',
];
$isPublicGetAction = $_SERVER['REQUEST_METHOD'] === 'GET' && in_array($action, $publicGetActions, true);

// Authentication check for all API endpoints
if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
    if ($isPublicGetAction) {
        // Allow public read-only trainer rating endpoints.
    } else {
    // For SSE, we can't send a JSON response, so we just exit.
    if (isset($_GET['action']) && $_GET['action'] === 'sse_stream') {
        exit();
    }
    http_response_code(401);
    echo json_encode(['error' => 'Authentication required.']);
    exit();
    }
}
$user_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET' && isset($_GET['action'])) {
    $action = $_GET['action'];


    // NEW: Lightweight endpoint for initial dashboard load
    if ($action === 'get_dashboard_essentials') {
        $conn = getDbConnection();
        ensure_phase1_feature_tables($conn);

        // 1. Fetch user essentials
        // Backward-compatible: some deployments may not yet have newer optional columns.
        $userSelectParts = [
            'id',
            'fullname',
            'email',
            'picture',
            'age',
            'gender',
            'fitness_goals',
            'membership_status',
            'role',
        ];

        $optionalUserColumns = [
            'monthly_workout_goal',
            'phone',
            'student_status',
            'student_proof_path',
            'student_discount_expiry',
        ];

        foreach ($optionalUserColumns as $columnName) {
            if (db_column_exists($conn, 'users', $columnName)) {
                $userSelectParts[] = "`{$columnName}`";
            } else {
                $userSelectParts[] = "NULL AS `{$columnName}`";
            }
        }

        $userSelectSql = "SELECT " . implode(', ', $userSelectParts) . " FROM users WHERE id = ? LIMIT 1";
        $stmt = $conn->prepare($userSelectSql);
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();

        // Update user's last seen status on activity
        $last_seen_stmt = $conn->prepare("UPDATE users SET last_seen = NOW() WHERE id = ?");
        $last_seen_stmt->bind_param('i', $user_id);
        $last_seen_stmt->execute();
        $last_seen_stmt->close();

        // 2. Fetch notifications (still needed for header badge)
        $stmt = $conn->prepare("SELECT id, type, message, icon, is_read, category, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 50");
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $notifications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        
        // 3. Fetch BOOKINGS (for schedule and dashboard stats)
        // This is the key change: we fetch from `bookings` which holds the coaching sessions.
        // The frontend uses the `workouts` array, so we'll alias the result to that.
        // FIX: This should fetch from `workouts` to get all user-added workouts for stat calculation.
        $stmt = $conn->prepare("
            SELECT id, title, date, time, status, type, recurring
            FROM workouts 
            WHERE user_id = ? 
            ORDER BY date ASC, time ASC
        ");
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $workouts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        // NEW: Fetch user's memberships
        $stmt = $conn->prepare("SELECT id, plan, start_date, end_date, status FROM memberships WHERE user_id = ? ORDER BY end_date DESC LIMIT 1");
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $membership = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        // NEW: Fetch user's last payment
        $stmt = $conn->prepare("SELECT id, plan, amount, payment_method, payment_status, created_at FROM payments WHERE user_id = ? ORDER BY created_at DESC LIMIT 1");
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $last_payment = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        // NEW: Fetch trainers for booking dropdowns
        $stmt = $conn->prepare("SELECT id, name, specialty, picture FROM trainers ORDER BY name ASC");
        $stmt->execute();
        $trainers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $rebookStmt = $conn->prepare(" 
            SELECT b.id, b.title, b.date, b.time, b.status, b.notes, b.trainer_id,
                   COALESCE(t.name, 'Unknown Trainer') AS trainer_name
            FROM bookings b
            LEFT JOIN trainers t ON t.id = b.trainer_id
            WHERE b.user_id = ?
            ORDER BY b.date DESC, b.time DESC
            LIMIT 10
        ");
        $rebookStmt->bind_param('i', $user_id);
        $rebookStmt->execute();
        $rebooking_options = $rebookStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $rebookStmt->close();

        $waitlistStmt = $conn->prepare(" 
            SELECT w.id, w.trainer_id, w.booking_date, w.booking_time, w.status, w.created_at,
                   COALESCE(t.name, 'Unknown Trainer') AS trainer_name
            FROM booking_waitlist w
            LEFT JOIN trainers t ON t.id = w.trainer_id
            WHERE w.user_id = ?
            ORDER BY w.created_at DESC
            LIMIT 20
        ");
        $waitlistStmt->bind_param('i', $user_id);
        $waitlistStmt->execute();
        $waitlist_entries = $waitlistStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $waitlistStmt->close();

        $prefsStmt = $conn->prepare(" 
            SELECT remind_upcoming_sessions, remind_expiring_membership, remind_missed_workouts,
                   channel_in_app, channel_email, channel_sms
            FROM user_reminder_preferences
            WHERE user_id = ?
            LIMIT 1
        ");
        $prefsStmt->bind_param('i', $user_id);
        $prefsStmt->execute();
        $reminder_preferences = $prefsStmt->get_result()->fetch_assoc();
        $prefsStmt->close();

        if (!$reminder_preferences) {
            $reminder_preferences = [
                'remind_upcoming_sessions' => 1,
                'remind_expiring_membership' => 1,
                'remind_missed_workouts' => 1,
                'channel_in_app' => 1,
                'channel_email' => 0,
                'channel_sms' => 0,
            ];
        }

        $post_count_stmt = $conn->prepare("SELECT COUNT(*) as count FROM feed_posts WHERE user_id = ?");
        $post_count_stmt->bind_param('i', $user_id);
        $post_count_stmt->execute();
        $post_count = $post_count_stmt->get_result()->fetch_assoc()['count'] ?? 0;
        $post_count_stmt->close();

        // NEW: Fetch buddy count
        $buddy_count_stmt = $conn->prepare("SELECT COUNT(*) as count FROM buddies WHERE (user_one_id = ? OR user_two_id = ?) AND status = 'accepted'");
        $buddy_count_stmt->bind_param('ii', $user_id, $user_id);
        $buddy_count_stmt->execute();
        $buddy_count = $buddy_count_stmt->get_result()->fetch_assoc()['count'] ?? 0;
        $buddy_count_stmt->close();

        // NEW: Fetch user's own posts for their profile page
        $posts_stmt = $conn->prepare("SELECT id, content, image, visibility, created_at, (SELECT COUNT(*) FROM feed_post_likes WHERE post_id = f.id) as like_count FROM feed_posts f WHERE user_id = ? ORDER BY created_at DESC");
        $posts_stmt->bind_param('i', $user_id);
        $posts_stmt->execute();
        $posts = $posts_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $posts_stmt->close();

        // --- NEW: Calculate streak on initial load ---
        $streak = 0;
        $streak_q = $conn->prepare("
            SELECT DISTINCT DATE(date) as workout_date 
            FROM workouts 
            WHERE user_id = ? AND status = 'completed' 
            ORDER BY workout_date DESC
        ");
        $streak_q->bind_param('i', $user_id);
        $streak_q->execute();
        $result = $streak_q->get_result();
        $dates = [];
        while ($row = $result->fetch_assoc()) {
            $dates[] = $row['workout_date'];
        }
        $streak_q->close();

        if (count($dates) > 0) {
            $today = new DateTime('today');
            $last_workout = new DateTime($dates[0]);
            $diff_from_today = $today->diff($last_workout)->days;

            if ($last_workout > $today) $diff_from_today = 0;

            if ($diff_from_today <= 1) {
                $streak = 1;
                for ($i = 0; $i < count($dates) - 1; $i++) {
                    $current = new DateTime($dates[$i]);
                    $previous = new DateTime($dates[$i+1]);
                    $interval = $current->diff($previous);
                    if ($interval->days == 1) {
                        $streak++;
                    } else {
                        break;
                    }
                }
            } else {
                $streak = 0;
            }
        }
        // --- END NEW ---

        $conn->close();

        json_response([
            'user' => $user,
            'notifications' => $notifications,
            'workouts' => $workouts,
            'membership' => $membership,
            'last_payment' => $last_payment,
            'trainers' => $trainers,
            'role' => $user['role'] ?? 'customer',
            'csrf_token' => csrf_generate(),
            'post_count' => $post_count,
            'buddy_count' => $buddy_count,
            'posts' => $posts,
            'streak' => $streak, // NEW: Add streak to response
            'rebooking_options' => $rebooking_options,
            'waitlist_entries' => $waitlist_entries,
            'reminder_preferences' => $reminder_preferences,
        ]);
    }

    
    if ($action === 'get_chat_contacts') {
        $conn = getDbConnection();
        $current_user_id = (int)$_SESSION['user_id'];
    
        // 1. Get current user's role
        $role_stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
        $role_stmt->bind_param('i', $current_user_id);
        $role_stmt->execute();
        $user_role = $role_stmt->get_result()->fetch_assoc()['role'] ?? 'customer';
        $role_stmt->close();
    
        $contacts = [];
    
        if ($user_role === 'admin') {
            // Admin sees all other users (customers and trainers)
            $stmt = $conn->prepare("
                SELECT u.id, u.fullname, u.picture, u.role, u.last_seen,
                       (SELECT message FROM chat_messages WHERE (from_user_id = u.id AND to_user_id = ?) OR (from_user_id = ? AND to_user_id = u.id) ORDER BY created_at DESC LIMIT 1) as last_message,
                       (SELECT created_at FROM chat_messages WHERE (from_user_id = u.id AND to_user_id = ?) OR (from_user_id = ? AND to_user_id = u.id) ORDER BY created_at DESC LIMIT 1) as last_message_time,
                       (SELECT COUNT(*) FROM chat_messages WHERE from_user_id = u.id AND to_user_id = ? AND is_read = 0) as unread_count
                FROM users u
                WHERE u.id != ?
                ORDER BY last_message_time DESC, u.fullname ASC
            ");
            $stmt->bind_param("iiiiii", $current_user_id, $current_user_id, $current_user_id, $current_user_id, $current_user_id, $current_user_id);
            $stmt->execute();
            $contacts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
    
        } elseif ($user_role === 'trainer') {
            // Trainer sees admin and customers with confirmed/completed bookings with them
            $trainer_id_stmt = $conn->prepare("SELECT id FROM trainers WHERE user_id = ?");
            $trainer_id_stmt->bind_param('i', $current_user_id);
            $trainer_id_stmt->execute();
            $trainer_id = $trainer_id_stmt->get_result()->fetch_assoc()['id'] ?? 0;
            $trainer_id_stmt->close();
    
            $stmt = $conn->prepare("
                SELECT u.id, u.fullname, u.picture, u.role, u.last_seen,
                       (SELECT message FROM chat_messages WHERE (from_user_id = u.id AND to_user_id = ?) OR (from_user_id = ? AND to_user_id = u.id) ORDER BY created_at DESC LIMIT 1) as last_message,
                       (SELECT created_at FROM chat_messages WHERE (from_user_id = u.id AND to_user_id = ?) OR (from_user_id = ? AND to_user_id = u.id) ORDER BY created_at DESC LIMIT 1) as last_message_time,
                       (SELECT COUNT(*) FROM chat_messages WHERE from_user_id = u.id AND to_user_id = ? AND is_read = 0) as unread_count
                FROM users u
                WHERE u.id != ? AND (
                    u.role IN ('admin', 'trainer') OR -- FIX: Allow trainers to see other trainers
                    u.role = 'customer' AND u.id IN (
                        SELECT DISTINCT b.user_id
                        FROM bookings b
                        WHERE b.trainer_id = ? AND b.status IN ('Confirmed', 'Completed')
                    )
                )
                AND u.id != ? -- Exclude self
                ORDER BY last_message_time DESC, u.fullname ASC
            ");
            $stmt->bind_param("iiiiiiii", $current_user_id, $current_user_id, $current_user_id, $current_user_id, $current_user_id, $current_user_id, $trainer_id, $current_user_id);
            $stmt->execute();
            $contacts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        } else { // customer
            // Customer sees admin and trainers they have confirmed/completed bookings with
            $stmt = $conn->prepare("
                SELECT u.id, u.fullname, u.picture, u.role, u.last_seen,
                       (SELECT message FROM chat_messages WHERE (from_user_id = u.id AND to_user_id = ?) OR (from_user_id = ? AND to_user_id = u.id) ORDER BY created_at DESC LIMIT 1) as last_message,
                       (SELECT created_at FROM chat_messages WHERE (from_user_id = u.id AND to_user_id = ?) OR (from_user_id = ? AND to_user_id = u.id) ORDER BY created_at DESC LIMIT 1) as last_message_time,
                       (SELECT COUNT(*) FROM chat_messages WHERE from_user_id = u.id AND to_user_id = ? AND is_read = 0) as unread_count
                FROM users u
                WHERE u.id != ? AND (
                    u.role = 'admin' OR
                    u.id IN (
                        SELECT DISTINCT t.user_id
                        FROM bookings b
                        JOIN trainers t ON b.trainer_id = t.id
                        WHERE b.user_id = ? AND b.status IN ('Confirmed', 'Completed', 'Paid') AND t.user_id IS NOT NULL
                    )
                )
                ORDER BY last_message_time DESC, u.fullname ASC
            ");
            $stmt->bind_param("iiiiiii", $current_user_id, $current_user_id, $current_user_id, $current_user_id, $current_user_id, $current_user_id, $current_user_id);
            $stmt->execute();
            $contacts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
    
        $conn->close();
        json_response(['contacts' => $contacts, 'csrf_token' => csrf_generate()]);
    }

     // --- NEW: TRAINER-ONLY ENDPOINT FOR DASHBOARD DATA ---
    if ($action === 'get_trainer_dashboard') {
        // FIX: getDbConnection() should be called inside the action that uses it.
        $conn = getDbConnection();
        // Ensure the user is a trainer
        $user_role_stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
        $user_role_stmt->bind_param('i', $user_id);
        $user_role_stmt->execute();
        $user_role_result = $user_role_stmt->get_result()->fetch_assoc();
        $user_role_stmt->close();

        if (!$user_role_result || $user_role_result['role'] !== 'trainer') {
            json_response(['error' => 'Permission denied.'], 403);
        }

        // Get the trainer's profile ID from their user ID
        $trainer_stmt = $conn->prepare("SELECT id, specialty, bio FROM trainers WHERE user_id = ?");
        $trainer_stmt->bind_param('i', $user_id);
        $trainer_stmt->execute();
        $trainer_profile = $trainer_stmt->get_result()->fetch_assoc();
        $trainer_id = $trainer_profile['id'] ?? 0;
        $trainer_stmt->close();

        if ($trainer_id === 0) {
            json_response(['error' => 'Trainer profile not found.'], 404);
        }

        // Fetch stats
        $clients_q = $conn->prepare("SELECT COUNT(DISTINCT b.user_id) as count FROM bookings b WHERE b.trainer_id = ? AND b.status IN ('Confirmed', 'Completed')");
        $clients_q->bind_param('i', $trainer_id);
        $clients_q->execute();
        $total_clients = $clients_q->get_result()->fetch_assoc()['count'] ?? 0;
        $clients_q->close();

        $upcoming_q = $conn->prepare("SELECT COUNT(id) as count FROM bookings WHERE trainer_id = ? AND status = 'Confirmed' AND date >= CURDATE()");
        $upcoming_q->bind_param('i', $trainer_id);
        $upcoming_q->execute();
        $upcoming_sessions = $upcoming_q->get_result()->fetch_assoc()['count'] ?? 0;
        $upcoming_q->close();

        $today_q = $conn->prepare("SELECT COUNT(id) as count FROM bookings WHERE trainer_id = ? AND status = 'Confirmed' AND date = CURDATE()");
        $today_q->bind_param('i', $trainer_id);
        $today_q->execute();
        $confirmed_today = $today_q->get_result()->fetch_assoc()['count'] ?? 0;
        $today_q->close();

        // NEW: Calculate earnings this month
        $earnings_q = $conn->prepare("
            SELECT SUM(p.amount) as total 
            FROM payments p
            JOIN bookings b ON p.booking_id = b.id
            WHERE b.trainer_id = ? 
            AND p.payment_status = 'Completed'
            AND MONTH(p.created_at) = MONTH(CURDATE())
            AND YEAR(p.created_at) = YEAR(CURDATE())
        ");
        $earnings_q->bind_param('i', $trainer_id);
        $earnings_q->execute();
        $earnings_this_month = $earnings_q->get_result()->fetch_assoc()['total'] ?? 0;
        $earnings_q->close();

        // NEW: Calculate client satisfaction
        $ratings_q = $conn->prepare("SELECT AVG(rating) as avg_rating, COUNT(id) as rating_count FROM trainer_ratings WHERE trainer_id = ?");
        $ratings_q->bind_param('i', $trainer_id);
        $ratings_q->execute();
        $ratings_data = $ratings_q->get_result()->fetch_assoc();
        $ratings_q->close();

        // Fetch bookings
        $bookings_q = $conn->prepare("SELECT b.id, b.user_id, b.title, b.date, b.time, b.status, u.fullname as client_name, u.picture as client_picture FROM bookings b JOIN users u ON b.user_id = u.id WHERE b.trainer_id = ? ORDER BY b.date DESC, b.time DESC");
        $bookings_q->bind_param('i', $trainer_id);
        $bookings_q->execute();
        $bookings = $bookings_q->get_result()->fetch_all(MYSQLI_ASSOC);

        // NEW: Fetch unique clients who have booked with this trainer
        $clients_q = $conn->prepare("
            SELECT 
                u.id, 
                u.fullname, 
                u.email, 
                u.picture,
                MAX(b.date) as last_session_date
            FROM bookings b
            JOIN users u ON b.user_id = u.id
            WHERE b.trainer_id = ? AND b.status IN ('Confirmed', 'Completed')
            GROUP BY u.id, u.fullname, u.email, u.picture
            ORDER BY u.fullname ASC
        ");
        $clients_q->bind_param('i', $trainer_id);
        $clients_q->execute();
        $clients = $clients_q->get_result()->fetch_all(MYSQLI_ASSOC);

        // NEW: Fetch notifications for the trainer
        $notif_q = $conn->prepare("SELECT id, type, message, icon, is_read, category, data, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 50");
        $notif_q->bind_param('i', $user_id);
        $notif_q->execute();
        $notifications = $notif_q->get_result()->fetch_all(MYSQLI_ASSOC);

        json_response([
            'stats' => [
                'total_clients' => (int)$total_clients,
                'upcoming_sessions' => (int)$upcoming_sessions,
                'sessions_today' => (int)$confirmed_today,
                'earnings_this_month' => (float)$earnings_this_month,
                'satisfaction_avg' => $ratings_data ? (float)$ratings_data['avg_rating'] : 0,
                'satisfaction_count' => $ratings_data ? (int)$ratings_data['rating_count'] : 0,
            ],
            'bookings' => $bookings,
            'profile' => ['specialty' => $trainer_profile['specialty'] ?? '', 'bio' => $trainer_profile['bio'] ?? ''],
            'clients' => $clients, // NEW: Send the client list
            'notifications' => $notifications, // NEW: Send notifications
            'csrf_token' => csrf_generate()
        ]);
    }

    // --- NEW: TRAINER-ONLY ENDPOINT FOR DASHBOARD DATA ---
    if ($action === 'get_trainer_dashboard') {
        // FIX: getDbConnection() should be called inside the action that uses it.
        $conn = getDbConnection();
        // Ensure the user is a trainer
        $user_role_stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
        $user_role_stmt->bind_param('i', $user_id);
        $user_role_stmt->execute();
        $user_role_result = $user_role_stmt->get_result()->fetch_assoc();
        $user_role_stmt->close();

        if (!$user_role_result || $user_role_result['role'] !== 'trainer') {
            json_response(['error' => 'Permission denied.'], 403);
        }

        // Get the trainer's profile ID from their user ID
        $trainer_stmt = $conn->prepare("SELECT id, specialty, bio FROM trainers WHERE user_id = ?");
        $trainer_stmt->bind_param('i', $user_id);
        $trainer_stmt->execute();
        $trainer_profile = $trainer_stmt->get_result()->fetch_assoc();
        $trainer_id = $trainer_profile['id'] ?? 0;
        $trainer_stmt->close();

        if ($trainer_id === 0) {
            json_response(['error' => 'Trainer profile not found.'], 404);
        }

        // Fetch stats
        $clients_q = $conn->prepare("SELECT COUNT(DISTINCT b.user_id) as count FROM bookings b WHERE b.trainer_id = ? AND b.status IN ('Confirmed', 'Completed')");
        $clients_q->bind_param('i', $trainer_id);
        $clients_q->execute();
        $total_clients = $clients_q->get_result()->fetch_assoc()['count'] ?? 0;
        $clients_q->close();

        $upcoming_q = $conn->prepare("SELECT COUNT(id) as count FROM bookings WHERE trainer_id = ? AND status = 'Confirmed' AND date >= CURDATE()");
        $upcoming_q->bind_param('i', $trainer_id);
        $upcoming_q->execute();
        $upcoming_sessions = $upcoming_q->get_result()->fetch_assoc()['count'] ?? 0;
        $upcoming_q->close();

        $today_q = $conn->prepare("SELECT COUNT(id) as count FROM bookings WHERE trainer_id = ? AND status = 'Confirmed' AND date = CURDATE()");
        $today_q->bind_param('i', $trainer_id);
        $today_q->execute();
        $confirmed_today = $today_q->get_result()->fetch_assoc()['count'] ?? 0;
        $today_q->close();

        // NEW: Calculate earnings this month
        $earnings_q = $conn->prepare("
            SELECT SUM(p.amount) as total 
            FROM payments p
            JOIN bookings b ON p.booking_id = b.id
            WHERE b.trainer_id = ? 
            AND p.payment_status = 'Completed'
            AND MONTH(p.created_at) = MONTH(CURDATE())
            AND YEAR(p.created_at) = YEAR(CURDATE())
        ");
        $earnings_q->bind_param('i', $trainer_id);
        $earnings_q->execute();
        $earnings_this_month = $earnings_q->get_result()->fetch_assoc()['total'] ?? 0;
        $earnings_q->close();

        // NEW: Calculate client satisfaction
        $ratings_q = $conn->prepare("SELECT AVG(rating) as avg_rating, COUNT(id) as rating_count FROM trainer_ratings WHERE trainer_id = ?");
        $ratings_q->bind_param('i', $trainer_id);
        $ratings_q->execute();
        $ratings_data = $ratings_q->get_result()->fetch_assoc();
        $ratings_q->close();

        // Fetch bookings with client details and notes
        $bookings_q = $conn->prepare("
            SELECT 
                b.id, b.user_id, b.title, b.date, b.time, b.status, b.notes,
                u.fullname as client_name, 
                u.picture as client_picture 
            FROM bookings b 
            JOIN users u ON b.user_id = u.id 
            WHERE b.trainer_id = ? 
            ORDER BY b.date DESC, b.time DESC
        ");
        $bookings_q->bind_param('i', $trainer_id);
        $bookings_q->execute();
        $bookings = $bookings_q->get_result()->fetch_all(MYSQLI_ASSOC);

        // NEW: Fetch unique clients who have booked with this trainer
        $clients_q = $conn->prepare("
            SELECT 
                u.id, 
                u.fullname, 
                u.email, 
                u.picture,
                MAX(b.date) as last_session_date
            FROM bookings b
            JOIN users u ON b.user_id = u.id
            WHERE b.trainer_id = ? AND b.status IN ('Confirmed', 'Completed')
            GROUP BY u.id, u.fullname, u.email, u.picture
            ORDER BY u.fullname ASC
        ");
        $clients_q->bind_param('i', $trainer_id);
        $clients_q->execute();
        $clients = $clients_q->get_result()->fetch_all(MYSQLI_ASSOC);

        // NEW: Fetch notifications for the trainer
        $notif_q = $conn->prepare("SELECT id, type, message, icon, is_read, category, data, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 50");
        $notif_q->bind_param('i', $user_id);
        $notif_q->execute();
        $notifications = $notif_q->get_result()->fetch_all(MYSQLI_ASSOC);

        json_response([
            'stats' => [
                'total_clients' => (int)$total_clients,
                'upcoming_sessions' => (int)$upcoming_sessions,
                'sessions_today' => (int)$confirmed_today,
                'earnings_this_month' => (float)$earnings_this_month,
                'satisfaction_avg' => $ratings_data ? (float)$ratings_data['avg_rating'] : 0,
                'satisfaction_count' => $ratings_data ? (int)$ratings_data['rating_count'] : 0,
            ],
            'bookings' => $bookings,
            'profile' => ['specialty' => $trainer_profile['specialty'] ?? '', 'bio' => $trainer_profile['bio'] ?? ''],
            'clients' => $clients, // NEW: Send the client list
            'notifications' => $notifications, // NEW: Send notifications
            'csrf_token' => csrf_generate()
        ]);
    }

    if ($action === 'get_trainer_report_data') {
        $conn = getDbConnection();

        $user_role_stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
        $user_role_stmt->bind_param('i', $user_id);
        $user_role_stmt->execute();
        $user_role_result = $user_role_stmt->get_result()->fetch_assoc();
        $user_role_stmt->close();

        if (!$user_role_result || $user_role_result['role'] !== 'trainer') {
            json_response(['error' => 'Permission denied.'], 403);
        }

        $trainer_stmt = $conn->prepare("SELECT id FROM trainers WHERE user_id = ?");
        $trainer_stmt->bind_param('i', $user_id);
        $trainer_stmt->execute();
        $trainer_profile = $trainer_stmt->get_result()->fetch_assoc();
        $trainer_id = (int)($trainer_profile['id'] ?? 0);
        $trainer_stmt->close();

        if ($trainer_id <= 0) {
            json_response(['error' => 'Trainer profile not found.'], 404);
        }

        $total_clients_stmt = $conn->prepare("SELECT COUNT(DISTINCT user_id) AS c FROM bookings WHERE trainer_id = ? AND status IN ('Confirmed', 'Completed')");
        $total_clients_stmt->bind_param('i', $trainer_id);
        $total_clients_stmt->execute();
        $total_clients = (int)($total_clients_stmt->get_result()->fetch_assoc()['c'] ?? 0);
        $total_clients_stmt->close();

        $sessions_stmt = $conn->prepare("SELECT COUNT(*) AS c FROM bookings WHERE trainer_id = ? AND status = 'Completed' AND MONTH(date) = MONTH(CURDATE()) AND YEAR(date) = YEAR(CURDATE())");
        $sessions_stmt->bind_param('i', $trainer_id);
        $sessions_stmt->execute();
        $sessions_this_month = (int)($sessions_stmt->get_result()->fetch_assoc()['c'] ?? 0);
        $sessions_stmt->close();

        $revenue_stmt = $conn->prepare("\n            SELECT SUM(p.amount) AS total\n            FROM payments p\n            JOIN bookings b ON b.id = p.booking_id\n            WHERE b.trainer_id = ?\n              AND p.payment_status = 'Completed'\n              AND MONTH(p.created_at) = MONTH(CURDATE())\n              AND YEAR(p.created_at) = YEAR(CURDATE())\n        ");
        $revenue_stmt->bind_param('i', $trainer_id);
        $revenue_stmt->execute();
        $revenue_this_month = (float)($revenue_stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $revenue_stmt->close();

        $completion_stmt = $conn->prepare("\n            SELECT\n                SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS completed_count,\n                SUM(CASE WHEN status IN ('Completed', 'Cancelled', 'Declined') THEN 1 ELSE 0 END) AS total_closed\n            FROM bookings\n            WHERE trainer_id = ?\n        ");
        $completion_stmt->bind_param('i', $trainer_id);
        $completion_stmt->execute();
        $completion_data = $completion_stmt->get_result()->fetch_assoc();
        $completion_stmt->close();
        $completed_count = (int)($completion_data['completed_count'] ?? 0);
        $total_closed = (int)($completion_data['total_closed'] ?? 0);
        $completion_rate = $total_closed > 0 ? round(($completed_count / $total_closed) * 100) : 0;

        $overview_stmt = $conn->prepare("\n            SELECT COALESCE(NULLIF(title, ''), 'Session') AS title, COUNT(*) AS count\n            FROM bookings\n            WHERE trainer_id = ?\n              AND date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)\n            GROUP BY COALESCE(NULLIF(title, ''), 'Session')\n            ORDER BY count DESC\n            LIMIT 6\n        ");
        $overview_stmt->bind_param('i', $trainer_id);
        $overview_stmt->execute();
        $bookings_overview = $overview_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $overview_stmt->close();

        $revenue_trend_stmt = $conn->prepare("\n            SELECT WEEK(p.created_at, 1) AS week, COALESCE(SUM(p.amount), 0) AS revenue\n            FROM payments p\n            JOIN bookings b ON b.id = p.booking_id\n            WHERE b.trainer_id = ?\n              AND p.payment_status = 'Completed'\n              AND p.created_at >= DATE_SUB(CURDATE(), INTERVAL 28 DAY)\n            GROUP BY WEEK(p.created_at, 1)\n            ORDER BY WEEK(p.created_at, 1) ASC\n        ");
        $revenue_trend_stmt->bind_param('i', $trainer_id);
        $revenue_trend_stmt->execute();
        $revenue_trend = $revenue_trend_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $revenue_trend_stmt->close();

        $client_demographics = [
            '18-24' => 0,
            '25-34' => 0,
            '35-44' => 0,
            '45+' => 0,
        ];
        $has_age_col = $conn->query("SHOW COLUMNS FROM users LIKE 'age'");
        if ($has_age_col && $has_age_col->num_rows > 0) {
            $age_stmt = $conn->prepare("\n                SELECT\n                    SUM(CASE WHEN u.age BETWEEN 18 AND 24 THEN 1 ELSE 0 END) AS a1824,\n                    SUM(CASE WHEN u.age BETWEEN 25 AND 34 THEN 1 ELSE 0 END) AS a2534,\n                    SUM(CASE WHEN u.age BETWEEN 35 AND 44 THEN 1 ELSE 0 END) AS a3544,\n                    SUM(CASE WHEN u.age >= 45 THEN 1 ELSE 0 END) AS a45\n                FROM users u\n                WHERE u.id IN (\n                    SELECT DISTINCT user_id FROM bookings WHERE trainer_id = ? AND status IN ('Confirmed', 'Completed')\n                )\n            ");
            $age_stmt->bind_param('i', $trainer_id);
            $age_stmt->execute();
            $age_data = $age_stmt->get_result()->fetch_assoc();
            $age_stmt->close();

            $client_demographics = [
                '18-24' => (int)($age_data['a1824'] ?? 0),
                '25-34' => (int)($age_data['a2534'] ?? 0),
                '35-44' => (int)($age_data['a3544'] ?? 0),
                '45+' => (int)($age_data['a45'] ?? 0),
            ];
        }

        $conn->close();

        json_response([
            'total_clients' => $total_clients,
            'sessions_this_month' => $sessions_this_month,
            'revenue_this_month' => $revenue_this_month,
            'completion_rate' => $completion_rate,
            'bookings_overview' => $bookings_overview,
            'client_demographics' => $client_demographics,
            'revenue_trend' => $revenue_trend,
            'csrf_token' => csrf_generate(),
        ]);
    }

    // The rest of your GET actions will go here...
}

        $phone = clean_input($_POST['phone'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action'])) {
    $action = $_GET['action'];
    if ($action === 'get_notifications') {
        try {
            $conn = getDbConnection();
            $stmt = $conn->prepare("SELECT id, type, message, icon, category, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100");
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $notifications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            $conn->close();
            json_response(['notifications' => $notifications]);
        } catch (Exception $e) {
            json_response(['error' => 'Server error.'], 500);
        }
    }
   // NEW: Secure endpoint to get a specific user's public profile
    if ($action === 'get_user_profile') {
        $profile_user_id = intval($_GET['user_id'] ?? 0);
        if ($profile_user_id <= 0) {
            json_response(['error' => 'Invalid user ID.'], 400);
        }
        try {
            $conn = getDbConnection();
            
            // 1. Fetch User Info
            $stmt = $conn->prepare("SELECT id, fullname, email, picture, fitness_goals, last_seen, created_at FROM users WHERE id = ?");
            $stmt->bind_param('i', $profile_user_id);
            $stmt->execute();
            $profile_user = $stmt->get_result()->fetch_assoc();
             $stmt->close();

            if ($profile_user) {
                // 2. Fetch Buddy Count
                $buddy_stmt = $conn->prepare("SELECT COUNT(*) as count FROM buddies WHERE (user_one_id = ? OR user_two_id = ?) AND status = 'accepted'");
                $buddy_stmt->bind_param('ii', $profile_user_id, $profile_user_id);
                $buddy_stmt->execute();
                $profile_user['buddy_count'] = $buddy_stmt->get_result()->fetch_assoc()['count'] ?? 0;
                $buddy_stmt->close();

                // 3. Fetch Post Count
                $pc_stmt = $conn->prepare("SELECT COUNT(*) as count FROM feed_posts WHERE user_id = ? AND (visibility = 'community' OR visibility = 'buddies')"); // Only public/buddy posts count for others
                $pc_stmt->bind_param('i', $profile_user_id);
                $pc_stmt->execute();
                $profile_user['post_count'] = $pc_stmt->get_result()->fetch_assoc()['count'] ?? 0;
                $pc_stmt->close();

                // 4. Fetch Recent Posts (Visible to viewer)
                // Logic: Show if community, OR if buddies and viewer is buddy
                $posts_stmt = $conn->prepare("
                    SELECT f.id, f.content, f.image, f.visibility, f.created_at, u.fullname as author_name, u.picture as author_avatar
        FROM feed_posts f
        JOIN users u ON f.user_id = u.id
        WHERE f.id = ?
        AND f.user_id = ?
        AND (
            f.visibility = 'community'
            OR f.user_id = ? -- The viewer is the author
            OR (f.visibility = 'buddies' AND ? IN (SELECT user_two_id FROM buddies WHERE user_one_id = f.user_id AND status = 'accepted' UNION SELECT user_one_id FROM buddies WHERE user_two_id = f.user_id AND status = 'accepted'))
        )
        ORDER BY f.created_at DESC LIMIT 5
                ");
                $posts_stmt->bind_param('iiii', $profile_user_id, $profile_user_id, $user_id, $user_id);
                $posts_stmt->execute();
                $profile_user['posts'] = $posts_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $posts_stmt->close();
            }

            $conn->close();
            json_response(['user' => $profile_user]);
        } catch (Exception $e) {
            json_response(['error' => 'Could not load user profile: ' . $e->getMessage()], 500);
        }
    }
    if ($action === 'get_chat_updates') {
        // OPTIMIZATION: New lightweight endpoint just for fetching new chat messages.
        // The 'last_message_id' parameter is sent by the client to get only new messages.
        $last_message_id = intval($_GET['last_message_id'] ?? 0);
        try {
            $conn = getDbConnection();
            $stmt = $conn->prepare(
                "SELECT m.id, m.from_user_id, m.to_user_id, m.message, m.created_at, m.is_read, u.fullname AS from_name, u.picture AS from_avatar 
                 FROM chat_messages m JOIN users u ON m.from_user_id = u.id 
                 WHERE (m.from_user_id = ? OR m.to_user_id = ?) AND m.id > ? 
                 ORDER BY m.created_at ASC"
            );
            $stmt->bind_param('iii', $user_id, $user_id, $last_message_id);
            $stmt->execute();
            $new_messages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            $conn->close();
            json_response(['messages' => $new_messages]);
        } catch (Exception $e) {
            json_response(['error' => 'Server error fetching chat updates.'], 500);
        }
    }
    // LAZY-LOAD: New endpoint for memberships
    if ($action === 'get_memberships') {
        try {
            $conn = getDbConnection();
            $stmt = $conn->prepare("SELECT id, plan, start_date, end_date, status FROM memberships WHERE user_id = ? ORDER BY start_date DESC LIMIT 10");
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $memberships = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            $conn->close();
            json_response(['memberships' => $memberships]);
        } catch (Exception $e) {
            json_response(['error' => 'Server error.'], 500);
        }
    }
    // LAZY-LOAD: New endpoint for transactions/payments
    if ($action === 'get_transactions') {
        try {
            $conn = getDbConnection();
            $stmt = $conn->prepare("SELECT id, plan, amount, payment_method, payment_status, paymongo_payment_id, created_at FROM payments WHERE user_id = ? ORDER BY created_at DESC");
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $payments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            $conn->close();
            json_response(['payments' => $payments]);
        } catch (Exception $e) {
            json_response(['error' => 'Server error.'], 500);
        }
    }
    // LAZY-LOAD: New endpoint for feed posts
    if ($action === 'get_feed_posts') {
        try {
            // NEW: Get offset and limit for infinite scrolling
            $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
            $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10; // Load 10 posts at a time

            $conn = getDbConnection();
            // Corrected query to handle post visibility correctly.
            // A user can see:
            // 1. Their own posts, regardless of visibility.
            // 2. All 'community' posts from any user.
            // 3. 'buddies' posts, but only from users they are buddies with.
            $stmt = $conn->prepare("
                SELECT f.id, f.content, f.image, f.visibility, f.created_at,
                       u.id AS author_id, u.fullname AS author_name, u.picture AS author_avatar,
                       (SELECT COUNT(*) FROM feed_post_likes WHERE post_id = f.id) as like_count,
                       (SELECT COUNT(*) FROM feed_post_likes WHERE post_id = f.id AND user_id = ?) as is_liked_by_user
                FROM feed_posts f
                 JOIN users u ON f.user_id = u.id
                WHERE
                    (
                        f.visibility = 'community'
                        OR (f.visibility = 'buddies' AND f.user_id IN (
                            SELECT user_two_id FROM buddies WHERE user_one_id = ? AND status = 'accepted'
                            UNION 
                            SELECT user_one_id FROM buddies WHERE user_two_id = ? AND status = 'accepted'
                        ))
                        OR f.user_id = ? -- The viewer is the author
                    )
                ORDER BY f.created_at DESC LIMIT ? OFFSET ?
            ");
            $stmt->bind_param('iiiiii', $user_id, $user_id, $user_id, $user_id, $limit, $offset);
            $stmt->execute();
            $feed_posts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            $conn->close();
            json_response(['feed_posts' => $feed_posts]);
        } catch (Exception $e) {
            json_response(['error' => 'Server error.'], 500);
        }
    }
    // LAZY-LOAD: New endpoint for BMI history
    if ($action === 'get_bmi_history') {
        try {
            $conn = getDbConnection();
            $stmt = $conn->prepare("SELECT id, bmi_value, category, height_cm, weight_kg, units, created_at FROM bmi_history WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $bmi_history = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            $conn->close();
            json_response(['bmi_history' => $bmi_history]);
        } catch (Exception $e) {
            json_response(['error' => 'Server error.'], 500);
        }
    }
    // LAZY-LOAD: New endpoint for workouts (schedule page)
    if ($action === 'get_workouts') {
        try {
            $conn = getDbConnection();
            $stmt = $conn->prepare("SELECT id, title, date, time, type, recurring, status FROM workouts WHERE user_id = ? ORDER BY date ASC, time ASC");
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $workouts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            $conn->close();
            json_response(['workouts' => $workouts]);
        } catch (Exception $e) {
            json_response(['error' => 'Server error.'], 500);
        }
    }

    if ($action === 'get_rebooking_options') {
        try {
            $conn = getDbConnection();
            ensure_phase1_feature_tables($conn);

            $stmt = $conn->prepare(" 
                SELECT b.id, b.title, b.date, b.time, b.status, b.notes, b.trainer_id,
                       COALESCE(t.name, 'Unknown Trainer') AS trainer_name
                FROM bookings b
                LEFT JOIN trainers t ON t.id = b.trainer_id
                WHERE b.user_id = ?
                ORDER BY b.date DESC, b.time DESC
                LIMIT 20
            ");
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            $conn->close();

            json_response(['rebooking_options' => $rows]);
        } catch (Exception $e) {
            json_response(['error' => 'Failed to load rebooking options.'], 500);
        }
    }

    if ($action === 'get_waitlist_entries') {
        try {
            $conn = getDbConnection();
            ensure_phase1_feature_tables($conn);

            $stmt = $conn->prepare(" 
                SELECT w.id, w.trainer_id, w.booking_date, w.booking_time, w.status, w.notes, w.created_at,
                       w.auto_enrolled_booking_id,
                       COALESCE(t.name, 'Unknown Trainer') AS trainer_name
                FROM booking_waitlist w
                LEFT JOIN trainers t ON t.id = w.trainer_id
                WHERE w.user_id = ?
                ORDER BY w.created_at DESC
            ");
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            $conn->close();

            json_response(['waitlist_entries' => $rows]);
        } catch (Exception $e) {
            json_response(['error' => 'Failed to load waitlist entries.'], 500);
        }
    }

    if ($action === 'get_reminder_preferences') {
        try {
            $conn = getDbConnection();
            ensure_phase1_feature_tables($conn);

            $stmt = $conn->prepare(" 
                SELECT remind_upcoming_sessions, remind_expiring_membership, remind_missed_workouts,
                       channel_in_app, channel_email, channel_sms
                FROM user_reminder_preferences
                WHERE user_id = ?
                LIMIT 1
            ");
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $prefs = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $conn->close();

            if (!$prefs) {
                $prefs = [
                    'remind_upcoming_sessions' => 1,
                    'remind_expiring_membership' => 1,
                    'remind_missed_workouts' => 1,
                    'channel_in_app' => 1,
                    'channel_email' => 0,
                    'channel_sms' => 0,
                ];
            }

            json_response(['reminder_preferences' => $prefs]);
        } catch (Exception $e) {
            json_response(['error' => 'Failed to load reminder preferences.'], 500);
        }
    }

    if ($action === 'get_personal_reminders') {
        try {
            $conn = getDbConnection();
            ensure_phase1_feature_tables($conn);

            $prefsStmt = $conn->prepare(" 
                SELECT remind_upcoming_sessions, remind_expiring_membership, remind_missed_workouts
                FROM user_reminder_preferences
                WHERE user_id = ?
                LIMIT 1
            ");
            $prefsStmt->bind_param('i', $user_id);
            $prefsStmt->execute();
            $prefs = $prefsStmt->get_result()->fetch_assoc();
            $prefsStmt->close();

            if (!$prefs) {
                $prefs = [
                    'remind_upcoming_sessions' => 1,
                    'remind_expiring_membership' => 1,
                    'remind_missed_workouts' => 1,
                ];
            }

            $reminders = [];

            if ((int)$prefs['remind_upcoming_sessions'] === 1) {
                $upcomingStmt = $conn->prepare(" 
                    SELECT b.id, b.title, b.date, b.time, COALESCE(t.name, 'Unknown Trainer') AS trainer_name
                    FROM bookings b
                    LEFT JOIN trainers t ON t.id = b.trainer_id
                    WHERE b.user_id = ?
                      AND b.status IN ('Pending', 'Confirmed')
                      AND TIMESTAMP(b.date, b.time) BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 24 HOUR)
                    ORDER BY b.date ASC, b.time ASC
                    LIMIT 10
                ");
                $upcomingStmt->bind_param('i', $user_id);
                $upcomingStmt->execute();
                $upcomingRows = $upcomingStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $upcomingStmt->close();

                foreach ($upcomingRows as $row) {
                    $reminders[] = [
                        'type' => 'upcoming_session',
                        'title' => 'Upcoming Session',
                        'message' => "{$row['title']} with {$row['trainer_name']} on {$row['date']} at {$row['time']}",
                        'booking_id' => (int)$row['id'],
                    ];
                }
            }

            if ((int)$prefs['remind_expiring_membership'] === 1) {
                $membershipStmt = $conn->prepare(" 
                    SELECT id, plan, end_date
                    FROM memberships
                    WHERE user_id = ?
                      AND status = 'active'
                      AND end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 5 DAY)
                    ORDER BY end_date ASC
                    LIMIT 5
                ");
                $membershipStmt->bind_param('i', $user_id);
                $membershipStmt->execute();
                $membershipRows = $membershipStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $membershipStmt->close();

                foreach ($membershipRows as $row) {
                    $reminders[] = [
                        'type' => 'membership_expiring',
                        'title' => 'Membership Expiring',
                        'message' => "{$row['plan']} expires on {$row['end_date']}",
                        'membership_id' => (int)$row['id'],
                    ];
                }
            }

            if ((int)$prefs['remind_missed_workouts'] === 1) {
                $missedStmt = $conn->prepare(" 
                    SELECT id, title, date, time
                    FROM workouts
                    WHERE user_id = ?
                      AND status IN ('scheduled', 'Scheduled', 'pending', 'Pending')
                      AND date < CURDATE()
                    ORDER BY date DESC, time DESC
                    LIMIT 5
                ");
                $missedStmt->bind_param('i', $user_id);
                $missedStmt->execute();
                $missedRows = $missedStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $missedStmt->close();

                foreach ($missedRows as $row) {
                    $reminders[] = [
                        'type' => 'missed_workout',
                        'title' => 'Missed Workout',
                        'message' => "You missed {$row['title']} scheduled on {$row['date']} at {$row['time']}",
                        'workout_id' => (int)$row['id'],
                    ];
                }
            }

            $conn->close();
            json_response(['reminders' => $reminders]);
        } catch (Exception $e) {
            json_response(['error' => 'Failed to load reminders.'], 500);
        }
    }

    if ($action === 'get_trainer_phase2_data') {
        try {
            $conn = getDbConnection();
            ensure_phase2_trainer_tables($conn);

            if (!is_user_trainer($conn, $user_id)) {
                $conn->close();
                json_response(['error' => 'Permission denied.'], 403);
            }

            $trainerProfileId = get_trainer_profile_id_by_user($conn, $user_id);
            if ($trainerProfileId <= 0) {
                $conn->close();
                json_response(['error' => 'Trainer profile not found.'], 404);
            }

            $templatesStmt = $conn->prepare(" 
                SELECT id, template_name, category, workout_plan_json, is_active, created_at, updated_at
                FROM trainer_session_templates
                WHERE trainer_id = ?
                ORDER BY updated_at DESC
            ");
            $templatesStmt->bind_param('i', $trainerProfileId);
            $templatesStmt->execute();
            $templates = $templatesStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $templatesStmt->close();

            $notesStmt = $conn->prepare(" 
                SELECT n.id, n.client_user_id, n.booking_id, n.session_date, n.attendance_status,
                       n.progress_notes, n.before_metrics_json, n.after_metrics_json, n.updated_at,
                       COALESCE(u.fullname, 'Unknown Client') AS client_name
                FROM trainer_client_progress_notes n
                LEFT JOIN users u ON u.id = n.client_user_id
                WHERE n.trainer_id = ?
                ORDER BY n.session_date DESC, n.updated_at DESC
                LIMIT 50
            ");
            $notesStmt->bind_param('i', $trainerProfileId);
            $notesStmt->execute();
            $progressNotes = $notesStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $notesStmt->close();

            $tasksStmt = $conn->prepare(" 
                SELECT t.id, t.client_user_id, t.booking_id, t.title, t.description, t.due_date,
                       t.status, t.created_at, t.updated_at,
                       COALESCE(u.fullname, 'Unknown Client') AS client_name
                FROM trainer_followup_tasks t
                LEFT JOIN users u ON u.id = t.client_user_id
                WHERE t.trainer_id = ?
                ORDER BY
                    CASE t.status WHEN 'Open' THEN 0 WHEN 'Done' THEN 1 ELSE 2 END,
                    t.due_date ASC,
                    t.updated_at DESC
                LIMIT 80
            ");
            $tasksStmt->bind_param('i', $trainerProfileId);
            $tasksStmt->execute();
            $followupTasks = $tasksStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $tasksStmt->close();

            $workloadStmt = $conn->prepare(" 
                SELECT b.date,
                       COUNT(*) AS total_sessions,
                       SUM(CASE WHEN b.status = 'Confirmed' THEN 1 ELSE 0 END) AS confirmed_sessions,
                       SUM(CASE WHEN b.status = 'Pending' THEN 1 ELSE 0 END) AS pending_sessions
                FROM bookings b
                WHERE b.trainer_id = ?
                  AND b.date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 14 DAY)
                  AND b.status IN ('Pending', 'Confirmed', 'Completed')
                GROUP BY b.date
                ORDER BY b.date ASC
            ");
            $workloadStmt->bind_param('i', $trainerProfileId);
            $workloadStmt->execute();
            $workloadRows = $workloadStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $workloadStmt->close();

            $workloadView = array_map(function ($row) {
                $dailyLimit = 8;
                $totalSessions = (int)($row['total_sessions'] ?? 0);
                $capacityPercent = $dailyLimit > 0 ? round(($totalSessions / $dailyLimit) * 100, 2) : 0;
                return [
                    'date' => $row['date'],
                    'total_sessions' => $totalSessions,
                    'confirmed_sessions' => (int)($row['confirmed_sessions'] ?? 0),
                    'pending_sessions' => (int)($row['pending_sessions'] ?? 0),
                    'daily_limit' => $dailyLimit,
                    'capacity_percent' => $capacityPercent,
                    'risk_level' => $capacityPercent >= 100 ? 'High' : ($capacityPercent >= 75 ? 'Medium' : 'Low'),
                ];
            }, $workloadRows);

            $weekStmt = $conn->prepare(" 
                SELECT COALESCE(SUM(p.amount), 0) AS total
                FROM payments p
                INNER JOIN bookings b ON b.id = p.booking_id
                WHERE b.trainer_id = ?
                  AND p.payment_status IN ('Completed', 'Paid')
                  AND p.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            ");
            $weekStmt->bind_param('i', $trainerProfileId);
            $weekStmt->execute();
            $weekTotal = (float)($weekStmt->get_result()->fetch_assoc()['total'] ?? 0);
            $weekStmt->close();

            $monthStmt = $conn->prepare(" 
                SELECT COALESCE(SUM(p.amount), 0) AS total
                FROM payments p
                INNER JOIN bookings b ON b.id = p.booking_id
                WHERE b.trainer_id = ?
                  AND p.payment_status IN ('Completed', 'Paid')
                  AND YEAR(p.created_at) = YEAR(CURDATE())
                  AND MONTH(p.created_at) = MONTH(CURDATE())
            ");
            $monthStmt->bind_param('i', $trainerProfileId);
            $monthStmt->execute();
            $monthTotal = (float)($monthStmt->get_result()->fetch_assoc()['total'] ?? 0);
            $monthStmt->close();

            $commissionRate = 0.40;
            $earningsSnapshot = [
                'weekly' => [
                    'gross' => round($weekTotal, 2),
                    'commission_rate' => $commissionRate,
                    'estimated_payout' => round($weekTotal * $commissionRate, 2),
                ],
                'monthly' => [
                    'gross' => round($monthTotal, 2),
                    'commission_rate' => $commissionRate,
                    'estimated_payout' => round($monthTotal * $commissionRate, 2),
                ],
            ];

            $conn->close();
            json_response([
                'templates' => $templates,
                'progress_notes' => $progressNotes,
                'followup_tasks' => $followupTasks,
                'workload_view' => $workloadView,
                'earnings_snapshot' => $earningsSnapshot,
            ]);
        } catch (Exception $e) {
            json_response(['error' => 'Failed to load trainer Phase 2 data.'], 500);
        }
    }

    if ($action === 'get_workout_progress_clears') {
        try {
            $conn = getDbConnection();
            $conn->query("CREATE TABLE IF NOT EXISTS workout_progress_clears (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                completed_count INT NOT NULL DEFAULT 0,
                streak_before INT NOT NULL DEFAULT 0,
                cleared_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_user_cleared (user_id, cleared_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $stmt = $conn->prepare("SELECT id, completed_count, streak_before, cleared_at FROM workout_progress_clears WHERE user_id = ? ORDER BY cleared_at DESC LIMIT 100");
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            $conn->close();

            json_response(['clears' => $rows]);
        } catch (Exception $e) {
            json_response(['error' => 'Server error.'], 500);
        }
    }

    // LAZY-LOAD: New endpoint for chat/buddies data
    if ($action === 'get_chat_buddies_data') {
        $conn = getDbConnection();
        $user_q = $conn->prepare("SELECT membership_status FROM users WHERE id = ?");
        $user_q->bind_param('i', $user_id);
        $user_q->execute();
        $user_status = $user_q->get_result()->fetch_assoc();
        $user_q->close();

        // 1. Always fetch the admin user(s).
        $admin_stmt = $conn->prepare("SELECT id, fullname, email, picture, fitness_goals, role, last_seen, 'admin' as buddy_status, NULL as action_user_id FROM users WHERE role = 'admin'");
        $admin_stmt->execute();
        $chat_users = $admin_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $admin_stmt->close();

         // 2. If the user is an active member, fetch their buddies and merge them.
        if ($user_status && $user_status['membership_status'] === 'active') {
            $buddies_stmt = $conn->prepare("
                SELECT u.id, u.fullname, u.email, u.picture, u.fitness_goals, u.role, u.last_seen, b.status AS buddy_status, b.action_user_id
                FROM users u
                JOIN buddies b ON ((b.user_one_id = u.id AND b.user_two_id = ?) OR (b.user_two_id = u.id AND b.user_one_id = ?))
                WHERE u.id != ?
            ");
            $buddies_stmt->bind_param("iii", $user_id, $user_id, $user_id);
            $buddies_stmt->execute();
            $buddies = $buddies_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $buddies_stmt->close();
            $chat_users = array_merge($chat_users, $buddies);

            // 3. Include trainers for this customer after trainer has confirmed/completed a booking.
                 $trainers_stmt = $conn->prepare("
                SELECT DISTINCT u.id, u.fullname, u.email, u.picture, u.fitness_goals, u.role, u.last_seen,
                       'accepted' AS buddy_status, NULL AS action_user_id
                FROM bookings b
                JOIN trainers t ON b.trainer_id = t.id
                JOIN users u ON u.id = t.user_id
                WHERE b.user_id = ?
                  AND b.status IN ('Confirmed', 'Completed')
                  AND u.id != ?
            ");
            $trainers_stmt->bind_param("ii", $user_id, $user_id);
            $trainers_stmt->execute();
            $confirmed_trainers = $trainers_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $trainers_stmt->close();
            $chat_users = array_merge($chat_users, $confirmed_trainers);
        }

        // Keep unique users by id in case the same user appears from multiple sources.
        $unique_users = [];
        foreach ($chat_users as $u) {
            $uid = (int)($u['id'] ?? 0);
            if ($uid <= 0) {
                continue;
            }
            $unique_users[$uid] = $u;
        }

        $conn->close();
        json_response(['chat_users' => array_values($unique_users), 'blocked_user_ids' => []]); // blocked_user_ids is a placeholder
    }

    // NEW: Endpoint to search for users to add as buddies
    if ($action === 'get_potential_buddies') {
        $query = isset($_GET['query']) ? '%' . clean_input($_GET['query']) . '%' : '%';

        $conn = getDbConnection();
        // Fetch all users who are not the current user, not an admin, and not already a buddy (or have a pending request).
        // Also allows for optional searching.
        $stmt = $conn->prepare("
            SELECT u.id, u.fullname, u.picture, u.fitness_goals, u.email FROM users u
            WHERE u.id != ? AND u.role = 'customer' AND u.membership_status = 'active' AND u.fullname LIKE ?
            AND NOT EXISTS (
                SELECT 1 FROM buddies b WHERE (b.user_one_id = ? AND b.user_two_id = u.id) OR (b.user_one_id = u.id AND b.user_two_id = ?)
            )
            ORDER BY u.last_seen DESC
        ");
        $stmt->bind_param('isis', $user_id, $query, $user_id, $user_id);
        $stmt->execute();
        json_response(['users' => $stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);
    }

    // NEW: Endpoint to get mutual buddies between current user and another user
    if ($action === 'get_mutual_buddies') {
        $other_user_id = intval($_GET['other_user_id'] ?? 0);
        if ($other_user_id <= 0 || $other_user_id === $user_id) {
            json_response(['mutual_buddies' => []]);
        }

        $conn = getDbConnection();
        $stmt = $conn->prepare("
            SELECT u.id, u.fullname, u.picture
            FROM users u
            -- Find intersection of buddies for user_id and other_user_id
            JOIN (
                SELECT buddy_id FROM (
                    SELECT user_two_id AS buddy_id FROM buddies WHERE user_one_id = ? AND status = 'accepted'
                    UNION SELECT user_one_id FROM buddies WHERE user_two_id = ? AND status = 'accepted'
                ) AS my_buddies
            ) AS my_buddies_join ON u.id = my_buddies_join.buddy_id
            JOIN (
                SELECT buddy_id FROM (
                    SELECT user_two_id AS buddy_id FROM buddies WHERE user_one_id = ? AND status = 'accepted'
                    UNION SELECT user_one_id FROM buddies WHERE user_two_id = ? AND status = 'accepted'
                ) AS their_buddies
            ) AS their_buddies_join ON u.id = their_buddies_join.buddy_id
            WHERE u.id NOT IN (?, ?)
        ");
        $stmt->bind_param('iiiiii', $user_id, $user_id, $other_user_id, $other_user_id, $user_id, $other_user_id);
        $stmt->execute();
        json_response(['mutual_buddies' => $stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);
    }

    // ADMIN-ONLY: Get buddies for a specific user
    if ($action === 'admin_get_user_buddies') {
        $target_user_id = intval($_GET['user_id'] ?? 0);
        // This endpoint should have admin role verification in a real scenario

        $conn = getDbConnection();
        $stmt = $conn->prepare("
            SELECT u.id, u.fullname, u.picture, b.status FROM users u
            JOIN buddies b ON (b.user_one_id = u.id AND b.user_two_id = ?) OR (b.user_two_id = u.id AND b.user_one_id = ?)
        ");
        $stmt->bind_param('ii', $target_user_id, $target_user_id);
        $stmt->execute();
        json_response(['buddies' => $stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);
    }

    // NEW: Endpoint to fetch ratings for a specific trainer
    if ($action === 'get_trainer_ratings') {
        $trainer_id = intval($_GET['trainer_id'] ?? 0);
        if ($trainer_id <= 0) {
            json_response(['error' => 'Invalid trainer ID.'], 400);
        }
        $conn = getDbConnection();

        $whereClause = "WHERE r.trainer_id = ?";
        if (db_column_exists($conn, 'trainer_ratings', 'status')) {
            $whereClause .= " AND r.status = 'approved'";
        }

        $stmt = $conn->prepare("
            SELECT r.rating, r.feedback, r.created_at, u.fullname AS user_name
            FROM trainer_ratings r
            JOIN users u ON r.user_id = u.id
            {$whereClause}
            ORDER BY r.created_at DESC LIMIT 5
        ");
        $stmt->bind_param('i', $trainer_id);
        $stmt->execute();
        $ratings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $totalRating = 0.0;
        foreach ($ratings as $ratingRow) {
            $totalRating += (float)($ratingRow['rating'] ?? 0);
        }
        $reviewCount = count($ratings);
        $averageRating = $reviewCount > 0 ? ($totalRating / $reviewCount) : 0.0;

        json_response([
            'ratings' => $ratings,
            'average_rating' => $averageRating,
            'review_count' => $reviewCount,
        ]);
    }

    if ($action === 'get_trainers_with_reviews') {
        $conn = getDbConnection();
        $hasRatingStatus = db_column_exists($conn, 'trainer_ratings', 'status');
        $approvedFilter = $hasRatingStatus ? " AND r.status = 'approved'" : '';

        $trainersStmt = $conn->prepare("
            SELECT t.id, t.name, t.specialty, t.picture,
                   COALESCE(AVG(r.rating), 0) AS average_rating,
                   COUNT(r.id) AS review_count
            FROM trainers t
            LEFT JOIN trainer_ratings r ON r.trainer_id = t.id{$approvedFilter}
            GROUP BY t.id, t.name, t.specialty, t.picture
            ORDER BY average_rating DESC, review_count DESC, t.name ASC
        ");
        $trainersStmt->execute();
        $trainerRows = $trainersStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $trainersStmt->close();

        $reviewsQuery = "
            SELECT r.trainer_id, r.rating, r.feedback, r.created_at, u.fullname AS user_name
            FROM trainer_ratings r
            JOIN users u ON r.user_id = u.id
            " . ($hasRatingStatus ? "WHERE r.status = 'approved'" : "") . "
            ORDER BY r.created_at DESC
            LIMIT 500
        ";
        $reviewsStmt = $conn->prepare($reviewsQuery);
        $reviewsStmt->execute();
        $reviewRows = $reviewsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $reviewsStmt->close();

        $reviewsByTrainer = [];
        foreach ($reviewRows as $reviewRow) {
            $currentTrainerId = (int)$reviewRow['trainer_id'];
            if (!isset($reviewsByTrainer[$currentTrainerId])) {
                $reviewsByTrainer[$currentTrainerId] = [];
            }
            if (count($reviewsByTrainer[$currentTrainerId]) < 3) {
                $reviewsByTrainer[$currentTrainerId][] = $reviewRow;
            }
        }

        foreach ($trainerRows as &$trainerRow) {
            $currentTrainerId = (int)$trainerRow['id'];
            $trainerRow['average_rating'] = (float)($trainerRow['average_rating'] ?? 0);
            $trainerRow['review_count'] = (int)($trainerRow['review_count'] ?? 0);
            $trainerRow['recent_reviews'] = $reviewsByTrainer[$currentTrainerId] ?? [];
        }
        unset($trainerRow);

        json_response(['trainers' => $trainerRows]);
    }

    // NEW: Endpoint to get posts for a specific user's profile
    if ($action === 'get_user_posts') {
        $profile_user_id = intval($_GET['user_id'] ?? 0);
        if ($profile_user_id <= 0) {
            json_response(['error' => 'Invalid user ID.'], 400);
        }
        try {
            $conn = getDbConnection();
            // NEW: Also fetch like data and filter by visibility for user-specific posts
            $stmt = $conn->prepare("
                SELECT f.id, f.content, f.image, f.visibility, f.created_at,
                       u.id AS author_id, u.fullname AS author_name, u.picture AS author_avatar,
                       (SELECT COUNT(*) FROM feed_post_likes WHERE post_id = f.id) as like_count,
                       (SELECT COUNT(*) FROM feed_post_likes WHERE post_id = f.id AND user_id = ?) as is_liked_by_user
                FROM feed_posts f JOIN users u ON f.user_id = u.id 
                WHERE f.user_id = ? AND (f.visibility = 'community' OR f.user_id = ?)
                ORDER BY f.created_at DESC LIMIT 50
            ");
            $stmt->bind_param('iii', $user_id, $profile_user_id, $user_id);
            $stmt->execute();
            json_response(['posts' => $stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);
        } catch (Exception $e) {
            json_response(['error' => 'Could not load user posts.'], 500);
        }
    }

    if ($action === 'get_chat_buddies_data') {
        $conn = getDbConnection();
        $admin_id = 1; // Assuming admin ID is 1

        // Base query to get admins and the current user's buddies
        $query = "
            SELECT u.id, u.fullname, u.picture, u.role, u.last_seen,
                   (SELECT message FROM chat_messages WHERE (from_user_id = u.id AND to_user_id = ?) OR (from_user_id = ? AND to_user_id = u.id) ORDER BY created_at DESC LIMIT 1) as last_message,
                   (SELECT created_at FROM chat_messages WHERE (from_user_id = u.id AND to_user_id = ?) OR (from_user_id = ? AND to_user_id = u.id) ORDER BY created_at DESC LIMIT 1) as last_message_time,
                   (SELECT COUNT(*) FROM chat_messages WHERE from_user_id = u.id AND to_user_id = ? AND is_read = 0) as unread_count
            FROM users u
            WHERE u.id != ? AND (u.role = 'admin' OR u.id IN (
                SELECT user_id FROM bookings WHERE trainer_id = (SELECT id FROM trainers WHERE user_id = ?)
            ))
            ORDER BY last_message_time DESC, u.fullname ASC
        ";

        $stmt = $conn->prepare($query);
        $stmt->bind_param("iiiiiii", $user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id);
        $stmt->execute();
        $chat_users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $conn->close();

        json_response(['chat_users' => $chat_users]);
    }

    if ($action === 'get_chat_messages_for_user') {
        $other_user_id = intval($_GET['user_id'] ?? 0);
        if ($other_user_id <= 0) {
            json_response(['error' => 'Invalid user ID.'], 400);
        }
        try {
            $conn = getDbConnection();
            // Fetch conversation with the specific user
            $stmt = $conn->prepare(
                "SELECT m.id, m.from_user_id, m.to_user_id, m.message, m.created_at, m.is_read
                 FROM chat_messages m
                 WHERE (m.from_user_id = ? AND m.to_user_id = ?) OR (m.from_user_id = ? AND m.to_user_id = ?)
                 ORDER BY m.created_at ASC LIMIT 200"
            );
            $stmt->bind_param('iiii', $user_id, $other_user_id, $other_user_id, $user_id);
            $stmt->execute();
            $messages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            $conn->close();
            json_response(['messages' => $messages]);
        } catch (Exception $e) {
            json_response(['error' => 'Server error fetching chat messages.'], 500);
        }
    }

    if ($action === 'get_admin_phase3_data') {
        $conn = getDbConnection();
        ensure_phase3_admin_tables($conn);
        ensure_phase2_trainer_tables($conn);

        if (!is_user_admin($conn, $user_id)) {
            $conn->close();
            json_response(['error' => 'Permission denied.'], 403);
        }

        $canViewPhase3 =
            admin_has_permission($conn, $user_id, 'phase3.read') ||
            admin_has_permission($conn, $user_id, 'phase3.permissions.manage') ||
            admin_has_permission($conn, $user_id, 'phase3.membership.manage') ||
            admin_has_permission($conn, $user_id, 'phase3.support.manage') ||
            admin_has_permission($conn, $user_id, 'phase3.workflow.run');

        if (!$canViewPhase3) {
            $conn->close();
            json_response(['error' => 'Missing permission: phase3.read'], 403);
        }

        $trainerCount = 0;
        $trainerCountRes = $conn->query("SELECT COUNT(*) AS c FROM trainers");
        if ($trainerCountRes) {
            $trainerCount = (int)($trainerCountRes->fetch_assoc()['c'] ?? 0);
        }

        $dailySessionCapacity = max(8, $trainerCount * 8);

        $todaySessions = 0;
        $todaySessionsStmt = $conn->prepare("\n            SELECT COUNT(*) AS c\n            FROM bookings\n            WHERE date = CURDATE()\n              AND status IN ('Pending', 'Confirmed', 'Completed')\n        ");
        if ($todaySessionsStmt) {
            $todaySessionsStmt->execute();
            $todaySessions = (int)($todaySessionsStmt->get_result()->fetch_assoc()['c'] ?? 0);
            $todaySessionsStmt->close();
        }

        $occupancyTodayPercent = $dailySessionCapacity > 0
            ? round(($todaySessions / $dailySessionCapacity) * 100, 2)
            : 0.0;

        $noShowCount = 0;
        $attendanceTotal = 0;
        $noShowStmt = $conn->prepare("\n            SELECT\n                SUM(CASE WHEN attendance_status = 'NoShow' THEN 1 ELSE 0 END) AS no_show_count,\n                SUM(CASE WHEN attendance_status IN ('Attended', 'NoShow', 'Rescheduled') THEN 1 ELSE 0 END) AS total_count\n            FROM trainer_client_progress_notes\n            WHERE session_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)\n        ");
        if ($noShowStmt) {
            $noShowStmt->execute();
            $noShowRow = $noShowStmt->get_result()->fetch_assoc() ?: [];
            $noShowCount = (int)($noShowRow['no_show_count'] ?? 0);
            $attendanceTotal = (int)($noShowRow['total_count'] ?? 0);
            $noShowStmt->close();
        }

        $noShowRate30d = $attendanceTotal > 0
            ? round(($noShowCount / $attendanceTotal) * 100, 2)
            : 0.0;

        $tickets = [];
        $ticketStmt = $conn->prepare("\n            SELECT\n                t.id,\n                t.requester_user_id,\n                COALESCE(u.fullname, 'Unknown User') AS requester_name,\n                t.subject,\n                t.priority,\n                t.status,\n                t.updated_at\n            FROM support_tickets t\n            LEFT JOIN users u ON u.id = t.requester_user_id\n            ORDER BY t.updated_at DESC\n            LIMIT 100\n        ");
        if ($ticketStmt) {
            $ticketStmt->execute();
            $tickets = $ticketStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $ticketStmt->close();
        }

        $auditLogs = [];
        $auditStmt = $conn->prepare("\n            SELECT\n                l.id,\n                l.action_key,\n                l.target_type,\n                l.target_id,\n                l.created_at,\n                COALESCE(u.fullname, 'Unknown Admin') AS admin_name\n            FROM admin_audit_logs l\n            LEFT JOIN users u ON u.id = l.admin_user_id\n            ORDER BY l.created_at DESC\n            LIMIT 120\n        ");
        if ($auditStmt) {
            $auditStmt->execute();
            $auditLogs = $auditStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $auditStmt->close();
        }

        $conn->close();

        json_response([
            'operations_dashboard' => [
                'today_sessions' => $todaySessions,
                'daily_session_capacity' => $dailySessionCapacity,
                'occupancy_today_percent' => $occupancyTodayPercent,
                'no_show_rate_30d' => $noShowRate30d,
            ],
            'support_tickets' => $tickets,
            'audit_logs' => $auditLogs,
            'fetched_at' => date('c'),
        ]);
    }
}

if ($method === 'POST' && isset($_POST['action']) && $_POST['action'] === 'mark_notification_read') {
    // This is a consolidated action for both admin and customer.
    if (!csrf_validate($_POST['csrf_token'] ?? '')) {
        json_response(['error' => 'Invalid session token.'], 403);
    }

    $notif_id = intval($_POST['id'] ?? 0);
    $is_read = isset($_POST['is_read']) && intval($_POST['is_read']) === 1 ? 1 : 0;

    if ($notif_id > 0) {
        $conn = getDbConnection();
        // The WHERE clause ensures a user can only update their own notifications.
        $stmt = $conn->prepare("UPDATE notifications SET is_read = ? WHERE id = ? AND user_id = ?");
        $stmt->bind_param('iii', $is_read, $notif_id, $user_id);
        $ok = $stmt->execute();
        $stmt->close();
        $conn->close();
        json_response(['success' => (bool)$ok, 'csrf_token' => csrf_generate()]);
    }
}

if ($method === 'POST' && isset($_POST['action']) && $_POST['action'] === 'request_manual_verification') {
    if (!csrf_validate($_POST['csrf_token'] ?? '')) {
        json_response(['error' => 'Invalid session token.'], 403);
    }

    $conn = getDbConnection();
    $conn->begin_transaction();

    try {
        $student_proof_path = null;
        $detected_school_name = clean_input($_POST['detected_school_name'] ?? '');
        $detected_school_confidence_raw = floatval($_POST['detected_school_confidence'] ?? 0);
        $detected_school_confidence = ($detected_school_confidence_raw >= 0 && $detected_school_confidence_raw <= 1)
            ? $detected_school_confidence_raw
            : 0;

        ensure_payments_school_detection_columns($conn);

        // 1. Handle the file upload
        if (isset($_FILES['student_id_proof']) && $_FILES['student_id_proof']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['student_id_proof'];
            $allowed_mimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            if (!in_array($file['type'], $allowed_mimes)) {
                throw new Exception('Invalid file type. Only JPG, PNG, GIF, and WEBP are allowed.');
            }
            if ($file['size'] > 5 * 1024 * 1024) { // 5MB limit
                throw new Exception('Student ID file is too large. Maximum size is 5MB.');
            }

            $upload_dir = STUDENT_PROOF_DIR;
            if (!is_dir($upload_dir)) {
                if (!mkdir($upload_dir, 0775, true)) {
                    throw new Exception('Server error: Could not create student proof directory.');
                }
            }

            $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = 'student_id_' . $user_id . '_' . time() . '.' . $ext;
            $destination = $upload_dir . DIRECTORY_SEPARATOR . $filename;

            if (move_uploaded_file($file['tmp_name'], $destination)) {
                // The path should be relative to the web root for the admin panel to display it.
                $student_proof_path = 'uploads/student_proofs/' . $filename;
            } else {
                throw new Exception('Failed to save the uploaded student ID.');
            }
        } else {
            throw new Exception('Student ID proof file is required.');
        }

        // 2. Create a payment record with the special status
        // This record acts as the "request" in the admin panel.
        // We assume the user was trying to buy a membership, so we can use a placeholder.
        // The amount will be corrected by the admin upon approval.
        $plan_name = "Manual Student Verification Request";
        $amount = 0; // Admin will set the correct discounted price later.
        $payment_method = "Manual Verification";
        $payment_status = "pending_student_verification";

        $stmt = $conn->prepare("INSERT INTO payments (user_id, plan, amount, payment_method, payment_status, student_proof_path, detected_school_name, detected_school_confidence) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param('isdssssd', $user_id, $plan_name, $amount, $payment_method, $payment_status, $student_proof_path, $detected_school_name, $detected_school_confidence);
        $stmt->execute();
        $stmt->close();

        // 3. Notify admins
        $school_in_message = $detected_school_name !== '' ? " Detected school: {$detected_school_name}." : '';
        notify_all_admins($conn, 'manual_verification_request', "A new manual student ID verification is pending for user ID: {$user_id}.{$school_in_message}", 'Billing', 'school', ['link' => 'student_discounts', 'detected_school_name' => $detected_school_name, 'detected_school_confidence' => $detected_school_confidence]);

        $conn->commit();
        json_response(['success' => true, 'message' => 'Manual verification request submitted.']);
    } catch (Exception $e) {
        $conn->rollback();
        json_response(['error' => $e->getMessage()], 500);
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    if ($action === 'mark_notification_read') {
        $notif_id = intval($_POST['id'] ?? 0);
        $is_read = isset($_POST['is_read']) && intval($_POST['is_read']) === 1 ? 1 : 0;
        if ($notif_id <= 0) {
            json_response(['error' => 'Invalid notification ID.'], 400);
        }
        try {
            $conn = getDbConnection();
            // Ensure notification belongs to user
            $stmt = $conn->prepare("UPDATE notifications SET is_read = ? WHERE id = ? AND user_id = ?");
            $stmt->bind_param('iii', $is_read, $notif_id, $user_id);
            $ok = $stmt->execute();
            $stmt->close();
            $conn->close();
            json_response(['success' => (bool)$ok]);
        } catch (Exception $e) {
            json_response(['error' => 'Server error.'], 500);
        }
    }
}

function json_response($data, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit();
}

function clean_input($data)
{
    // sanitize a string for DB usage (we also use prepared statements)
    return htmlspecialchars(trim((string)$data), ENT_QUOTES, 'UTF-8');
}

function db_column_exists($conn, $table, $column)
{
    $safe_table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$table);
    $safe_column = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$column);
    if ($safe_table === '' || $safe_column === '') {
        return false;
    }

    $databaseName = null;
    if ($dbResult = $conn->query('SELECT DATABASE() AS db')) {
        $row = $dbResult->fetch_assoc();
        $databaseName = $row['db'] ?? null;
        $dbResult->close();
    }
    if (!$databaseName) {
        return false;
    }

    $query = "
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = ?
          AND TABLE_NAME = ?
          AND COLUMN_NAME = ?
        LIMIT 1
    ";
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('sss', $databaseName, $safe_table, $safe_column);
    $stmt->execute();
    $result = $stmt->get_result();
    $exists = $result && $result->num_rows > 0;
    $stmt->close();
    return $exists;
}

function ensure_payments_school_detection_columns($conn)
{
    if (!db_column_exists($conn, 'payments', 'detected_school_name')) {
        $conn->query("ALTER TABLE payments ADD COLUMN detected_school_name VARCHAR(255) DEFAULT NULL AFTER student_proof_path");
    }
    if (!db_column_exists($conn, 'payments', 'detected_school_confidence')) {
        $conn->query("ALTER TABLE payments ADD COLUMN detected_school_confidence DECIMAL(5,4) DEFAULT NULL AFTER detected_school_name");
    }
}

function has_recent_pending_payment($conn, $user_id, $plan_name, $amount, $minutes = 10)
{
        $pendingStatusesSql = vs_sql_quote_list(vs_payment_pending_like_statuses());
    $sql = "
        SELECT id
        FROM payments
        WHERE user_id = ?
          AND plan = ?
          AND amount = ?
                    AND payment_status IN ({$pendingStatusesSql})
          AND created_at >= (NOW() - INTERVAL ? MINUTE)
        LIMIT 1
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('isdi', $user_id, $plan_name, $amount, $minutes);
    $stmt->execute();
    $exists = (bool)$stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $exists;
}

function has_existing_booking_slot($conn, $user_id, $trainer_id, $date, $time)
{
        $activeBookingStatusesSql = vs_sql_quote_list(vs_booking_active_slot_statuses());
    $sql = "
        SELECT id
        FROM bookings
        WHERE user_id = ?
          AND trainer_id = ?
          AND date = ?
          AND time = ?
                    AND status IN ({$activeBookingStatusesSql})
        LIMIT 1
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('iiss', $user_id, $trainer_id, $date, $time);
    $stmt->execute();
    $exists = (bool)$stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $exists;
}

function ensure_phase1_feature_tables($conn)
{
    $conn->query("CREATE TABLE IF NOT EXISTS booking_waitlist (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        trainer_id INT NOT NULL,
        booking_date DATE NOT NULL,
        booking_time TIME NOT NULL,
        source_booking_id INT NULL DEFAULT NULL,
        notes TEXT DEFAULT NULL,
        status ENUM('Active', 'AutoEnrolled', 'Cancelled') NOT NULL DEFAULT 'Active',
        auto_enrolled_booking_id INT NULL DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_waitlist_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        CONSTRAINT fk_waitlist_trainer FOREIGN KEY (trainer_id) REFERENCES trainers(id) ON DELETE CASCADE,
        CONSTRAINT fk_waitlist_source_booking FOREIGN KEY (source_booking_id) REFERENCES bookings(id) ON DELETE SET NULL,
        CONSTRAINT fk_waitlist_auto_booking FOREIGN KEY (auto_enrolled_booking_id) REFERENCES bookings(id) ON DELETE SET NULL,
        UNIQUE KEY ux_waitlist_active_slot (user_id, trainer_id, booking_date, booking_time, status),
        INDEX idx_waitlist_slot (trainer_id, booking_date, booking_time, status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS user_reminder_preferences (
        user_id INT PRIMARY KEY,
        remind_upcoming_sessions TINYINT(1) NOT NULL DEFAULT 1,
        remind_expiring_membership TINYINT(1) NOT NULL DEFAULT 1,
        remind_missed_workouts TINYINT(1) NOT NULL DEFAULT 1,
        channel_in_app TINYINT(1) NOT NULL DEFAULT 1,
        channel_email TINYINT(1) NOT NULL DEFAULT 0,
        channel_sms TINYINT(1) NOT NULL DEFAULT 0,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_reminder_prefs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    if (!db_column_exists($conn, 'bookings', 'source_booking_id')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN source_booking_id INT NULL DEFAULT NULL AFTER payment_id");
        $conn->query("ALTER TABLE bookings ADD CONSTRAINT fk_bookings_source_booking FOREIGN KEY (source_booking_id) REFERENCES bookings(id) ON DELETE SET NULL");
        $conn->query("ALTER TABLE bookings ADD INDEX idx_source_booking_id (source_booking_id)");
    }

    if (!db_column_exists($conn, 'bookings', 'recurrence_group')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN recurrence_group VARCHAR(64) NULL DEFAULT NULL AFTER source_booking_id");
        $conn->query("ALTER TABLE bookings ADD INDEX idx_recurrence_group (recurrence_group)");
    }

    if (!db_column_exists($conn, 'bookings', 'rebooked_from_booking_id')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN rebooked_from_booking_id INT NULL DEFAULT NULL AFTER recurrence_group");
        $conn->query("ALTER TABLE bookings ADD CONSTRAINT fk_bookings_rebooked_from FOREIGN KEY (rebooked_from_booking_id) REFERENCES bookings(id) ON DELETE SET NULL");
        $conn->query("ALTER TABLE bookings ADD INDEX idx_rebooked_from_booking_id (rebooked_from_booking_id)");
    }
}

function booking_daily_load_count($conn, $trainer_id, $date)
{
    $activeBookingStatusesSql = vs_sql_quote_list(vs_booking_active_slot_statuses());
    $sql = "
        SELECT COUNT(*) AS total
        FROM bookings
        WHERE trainer_id = ?
          AND date = ?
          AND status IN ({$activeBookingStatusesSql})
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('is', $trainer_id, $date);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (int)($row['total'] ?? 0);
}

function is_booking_slot_full($conn, $trainer_id, $date, $dailyLimit = 8)
{
    return booking_daily_load_count($conn, (int)$trainer_id, (string)$date) >= (int)$dailyLimit;
}

function normalize_bool_flag($value, $default = true)
{
    if ($value === null || $value === '') {
        return $default ? 1 : 0;
    }

    $normalized = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    if ($normalized === null) {
        return $default ? 1 : 0;
    }
    return $normalized ? 1 : 0;
}

function ensure_phase2_trainer_tables($conn)
{
    $conn->query("CREATE TABLE IF NOT EXISTS trainer_session_templates (
        id INT AUTO_INCREMENT PRIMARY KEY,
        trainer_id INT NOT NULL,
        template_name VARCHAR(150) NOT NULL,
        category ENUM('strength', 'cardio', 'rehab', 'custom') NOT NULL DEFAULT 'custom',
        workout_plan_json JSON NOT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_trainer_templates_trainer FOREIGN KEY (trainer_id) REFERENCES trainers(id) ON DELETE CASCADE,
        INDEX idx_trainer_templates_trainer (trainer_id, is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS trainer_client_progress_notes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        trainer_id INT NOT NULL,
        client_user_id INT NOT NULL,
        booking_id INT NULL DEFAULT NULL,
        session_date DATE NOT NULL,
        attendance_status ENUM('Attended', 'NoShow', 'Rescheduled') NOT NULL DEFAULT 'Attended',
        progress_notes TEXT DEFAULT NULL,
        before_metrics_json JSON DEFAULT NULL,
        after_metrics_json JSON DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_progress_notes_trainer FOREIGN KEY (trainer_id) REFERENCES trainers(id) ON DELETE CASCADE,
        CONSTRAINT fk_progress_notes_client FOREIGN KEY (client_user_id) REFERENCES users(id) ON DELETE CASCADE,
        CONSTRAINT fk_progress_notes_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL,
        INDEX idx_progress_notes_lookup (trainer_id, client_user_id, session_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS trainer_followup_tasks (
        id INT AUTO_INCREMENT PRIMARY KEY,
        trainer_id INT NOT NULL,
        client_user_id INT NOT NULL,
        booking_id INT NULL DEFAULT NULL,
        title VARCHAR(180) NOT NULL,
        description TEXT DEFAULT NULL,
        due_date DATE DEFAULT NULL,
        status ENUM('Open', 'Done', 'Cancelled') NOT NULL DEFAULT 'Open',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_followup_tasks_trainer FOREIGN KEY (trainer_id) REFERENCES trainers(id) ON DELETE CASCADE,
        CONSTRAINT fk_followup_tasks_client FOREIGN KEY (client_user_id) REFERENCES users(id) ON DELETE CASCADE,
        CONSTRAINT fk_followup_tasks_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL,
        INDEX idx_followup_tasks_lookup (trainer_id, status, due_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function get_trainer_profile_id_by_user($conn, $user_id)
{
    $stmt = $conn->prepare("SELECT id FROM trainers WHERE user_id = ? LIMIT 1");
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (int)($row['id'] ?? 0);
}

function is_user_trainer($conn, $user_id)
{
    $stmt = $conn->prepare("SELECT role FROM users WHERE id = ? LIMIT 1");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (($row['role'] ?? '') === 'trainer');
}

function trainer_can_manage_client($conn, $trainerProfileId, $clientUserId)
{
    $stmt = $conn->prepare(" 
        SELECT id
        FROM bookings
        WHERE trainer_id = ?
          AND user_id = ?
          AND status IN ('Pending', 'Confirmed', 'Completed')
        LIMIT 1
    ");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ii', $trainerProfileId, $clientUserId);
    $stmt->execute();
    $exists = (bool)$stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $exists;
}

function is_user_admin($conn, $user_id)
{
    $stmt = $conn->prepare("SELECT role FROM users WHERE id = ? LIMIT 1");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (($row['role'] ?? '') === 'admin');
}

function ensure_phase3_admin_tables($conn)
{
    $conn->query("CREATE TABLE IF NOT EXISTS admin_role_permissions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        admin_user_id INT NOT NULL,
        permission_key VARCHAR(120) NOT NULL,
        is_allowed TINYINT(1) NOT NULL DEFAULT 1,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY ux_admin_permission (admin_user_id, permission_key),
        CONSTRAINT fk_admin_permissions_user FOREIGN KEY (admin_user_id) REFERENCES users(id) ON DELETE CASCADE,
        INDEX idx_admin_permission_lookup (admin_user_id, is_allowed)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS admin_audit_logs (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        admin_user_id INT NOT NULL,
        action_key VARCHAR(120) NOT NULL,
        target_type VARCHAR(80) DEFAULT NULL,
        target_id INT DEFAULT NULL,
        details_json JSON DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_admin_audit_user FOREIGN KEY (admin_user_id) REFERENCES users(id) ON DELETE CASCADE,
        INDEX idx_admin_audit_user_time (admin_user_id, created_at),
        INDEX idx_admin_audit_action (action_key, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS membership_lifecycle_events (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        membership_id INT NOT NULL,
        user_id INT NOT NULL,
        admin_user_id INT NOT NULL,
        event_type ENUM('freeze', 'pause', 'resume', 'grace', 'prorated_upgrade') NOT NULL,
        old_status VARCHAR(32) DEFAULT NULL,
        new_status VARCHAR(32) DEFAULT NULL,
        old_end_date DATE DEFAULT NULL,
        new_end_date DATE DEFAULT NULL,
        notes TEXT DEFAULT NULL,
        amount_delta DECIMAL(10,2) DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_membership_events_membership FOREIGN KEY (membership_id) REFERENCES memberships(id) ON DELETE CASCADE,
        CONSTRAINT fk_membership_events_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        CONSTRAINT fk_membership_events_admin FOREIGN KEY (admin_user_id) REFERENCES users(id) ON DELETE CASCADE,
        INDEX idx_membership_events_user (user_id, created_at),
        INDEX idx_membership_events_admin (admin_user_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS support_tickets (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        requester_user_id INT NOT NULL,
        linked_trainer_id INT DEFAULT NULL,
        subject VARCHAR(180) NOT NULL,
        description TEXT DEFAULT NULL,
        priority ENUM('Low', 'Medium', 'High', 'Urgent') NOT NULL DEFAULT 'Medium',
        status ENUM('Open', 'InProgress', 'Resolved', 'Closed') NOT NULL DEFAULT 'Open',
        assigned_admin_id INT DEFAULT NULL,
        resolution_notes TEXT DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_support_ticket_requester FOREIGN KEY (requester_user_id) REFERENCES users(id) ON DELETE CASCADE,
        CONSTRAINT fk_support_ticket_trainer FOREIGN KEY (linked_trainer_id) REFERENCES trainers(id) ON DELETE SET NULL,
        CONSTRAINT fk_support_ticket_admin FOREIGN KEY (assigned_admin_id) REFERENCES users(id) ON DELETE SET NULL,
        INDEX idx_support_ticket_status (status, priority, created_at),
        INDEX idx_support_ticket_requester (requester_user_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    if (!db_column_exists($conn, 'memberships', 'lifecycle_status')) {
        $conn->query("ALTER TABLE memberships ADD COLUMN lifecycle_status VARCHAR(32) NOT NULL DEFAULT 'active' AFTER status");
        $conn->query("ALTER TABLE memberships ADD INDEX idx_membership_lifecycle_status (lifecycle_status)");
    }
    if (!db_column_exists($conn, 'memberships', 'paused_from')) {
        $conn->query("ALTER TABLE memberships ADD COLUMN paused_from DATE DEFAULT NULL AFTER lifecycle_status");
    }
    if (!db_column_exists($conn, 'memberships', 'paused_until')) {
        $conn->query("ALTER TABLE memberships ADD COLUMN paused_until DATE DEFAULT NULL AFTER paused_from");
    }
    if (!db_column_exists($conn, 'memberships', 'grace_days_used')) {
        $conn->query("ALTER TABLE memberships ADD COLUMN grace_days_used INT NOT NULL DEFAULT 0 AFTER paused_until");
    }
    if (!db_column_exists($conn, 'memberships', 'upgraded_to_plan')) {
        $conn->query("ALTER TABLE memberships ADD COLUMN upgraded_to_plan VARCHAR(128) DEFAULT NULL AFTER grace_days_used");
    }
}

function admin_has_permission($conn, $adminUserId, $permissionKey)
{
    if (!is_user_admin($conn, $adminUserId)) {
        return false;
    }

    $countStmt = $conn->prepare("SELECT COUNT(*) AS c FROM admin_role_permissions WHERE admin_user_id = ?");
    if (!$countStmt) {
        return true;
    }
    $countStmt->bind_param('i', $adminUserId);
    $countStmt->execute();
    $count = (int)($countStmt->get_result()->fetch_assoc()['c'] ?? 0);
    $countStmt->close();

    if ($count === 0) {
        return true;
    }

    $stmt = $conn->prepare(" 
        SELECT is_allowed
        FROM admin_role_permissions
        WHERE admin_user_id = ?
          AND permission_key IN (?, '*')
        ORDER BY CASE WHEN permission_key = ? THEN 0 ELSE 1 END
        LIMIT 1
    ");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('iss', $adminUserId, $permissionKey, $permissionKey);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return false;
    }

    return ((int)($row['is_allowed'] ?? 0) === 1);
}

function admin_write_audit_log($conn, $adminUserId, $actionKey, $targetType = null, $targetId = null, $details = null)
{
    $detailsJson = null;
    if (is_array($details)) {
        $detailsJson = json_encode($details, JSON_UNESCAPED_UNICODE);
    }

    $stmt = $conn->prepare(" 
        INSERT INTO admin_audit_logs (admin_user_id, action_key, target_type, target_id, details_json)
        VALUES (?, ?, ?, ?, ?)
    ");
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('issis', $adminUserId, $actionKey, $targetType, $targetId, $detailsJson);
    $stmt->execute();
    $stmt->close();
}

/**
 * Converts a PHP file upload error code into a readable message.
 * @param int $error_code The error code from $_FILES['...']['error'].
 * @return string A human-readable error message.
 */
function get_upload_error_message($error_code)
{
    switch ($error_code) {
        case UPLOAD_ERR_INI_SIZE:
            return 'The uploaded file exceeds the upload_max_filesize directive in php.ini.';
        case UPLOAD_ERR_FORM_SIZE:
            return 'The uploaded file exceeds the MAX_FILE_SIZE directive that was specified in the HTML form.';
        case UPLOAD_ERR_PARTIAL:
            return 'The uploaded file was only partially uploaded.';
        case UPLOAD_ERR_NO_FILE:
            return 'No file was uploaded.';
        case UPLOAD_ERR_NO_TMP_DIR:
            return 'Missing a temporary folder on the server.';
        case UPLOAD_ERR_CANT_WRITE:
            return 'Failed to write file to disk on the server.';
        case UPLOAD_ERR_EXTENSION:
            return 'A PHP extension stopped the file upload.';
        default:
            return 'An unknown upload error occurred.';
    }
}

function handle_post_actions($user_id)
{
    // Centralized handler for all POST actions.
    // This function will be defined later in the file.
    // We are moving the logic here for better code organization.
    $action = $_POST['action'] ?? '';
    return process_post_request($action, $user_id, $_POST);

}

/**
 * NEW: Unified Server-Sent Events (SSE) Stream
 * This single endpoint handles real-time updates for both customers and admins.
 * It's more efficient than the previous implementations.
 */
if ($method === 'GET' && isset($_GET['action']) && $_GET['action'] === 'sse_stream') {
    header('Content-Type: text/event-stream');
    header('Cache-Control: no-cache, no-transform');
    header('Connection: keep-alive');
    header('X-Accel-Buffering: no'); // Disable buffering for Nginx
    echo "retry: 15000\n\n"; // Tell browser to retry every 15 seconds on connection loss

    // IMPORTANT: Close the session to allow other requests from the same user.
    session_write_close();

    $current_user_id = intval($_SESSION['user_id'] ?? 0);
    if ($current_user_id <= 0) exit();

    // Get the last known IDs from the client to prevent sending old data
    $last_chat_id = intval($_GET['last_chat_id'] ?? 0);
    $last_notif_id = intval($_GET['last_notif_id'] ?? 0);

    // Open the database connection ONCE before the loop
    $conn = getDbConnection();

    $start_time = time();
    $timeout = 25; // Keep connection open for 25 seconds before client reconnects

    while (time() - $start_time < $timeout) {
        // Send a comment as a keep-alive message to prevent proxy timeouts
        echo ": heartbeat\n\n";
        ob_flush();
        flush();

        try {
            // 1. Check for new chat messages sent TO the current user
            $chat_stmt = $conn->prepare("SELECT m.id, m.from_user_id, m.to_user_id, m.message, m.created_at, m.is_read, u.fullname AS from_name, u.picture AS from_avatar FROM chat_messages m JOIN users u ON m.from_user_id = u.id WHERE m.to_user_id = ? AND m.id > ? ORDER BY m.id ASC");
            $chat_stmt->bind_param('ii', $current_user_id, $last_chat_id);
            $chat_stmt->execute();
            $new_messages = $chat_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $chat_stmt->close();

            foreach ($new_messages as $msg) {
                echo "event: new_chat_message\n";
                echo "id: " . $msg['id'] . "\n";
                echo "data: " . json_encode($msg) . "\n\n";
                $last_chat_id = max($last_chat_id, (int)$msg['id']);
                ob_flush();
                flush();
            }

            // 2. Check for new notifications FOR the current user
            $notif_stmt = $conn->prepare("SELECT id, type, message, data, icon, category, is_read, created_at FROM notifications WHERE user_id = ? AND id > ? ORDER BY id ASC");
            $notif_stmt->bind_param('ii', $current_user_id, $last_notif_id);
            $notif_stmt->execute();
            $new_notifications = $notif_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $notif_stmt->close();

            foreach ($new_notifications as $notif) {
                // Decode the 'data' field if it's a JSON string
                if (isset($notif['data']) && is_string($notif['data'])) {
                    $notif['data'] = json_decode($notif['data'], true); // Decode to associative array
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        $notif['data'] = null; // Set to null if decoding fails
                    }
                }
                // The data field is already JSON, so we don't re-encode it
                echo "event: new_notification\n";
                echo "id: " . $notif['id'] . "\n";
                echo "data: " . json_encode($notif) . "\n\n";
                $last_notif_id = max($last_notif_id, (int)$notif['id']);
                ob_flush();
                flush();
            }

            // --- NEW: Check for typing indicator ---
            $typing_file_path = sys_get_temp_dir() . '/typing_status_' . $current_user_id . '.json';
            if (file_exists($typing_file_path)) {
                $typing_status = json_decode(file_get_contents($typing_file_path), true);
                // Check if the status is recent (e.g., within the last 5 seconds)
                if ($typing_status && (time() - $typing_status['timestamp']) < 5) {
                    echo "event: typing_status\n";
                    echo "data: " . json_encode(['from_user_id' => $typing_status['from_user_id'], 'is_typing' => true]) . "\n\n";
                    ob_flush();
                    flush();
                }
                // Clean up the file after sending the event
                @unlink($typing_file_path);
            }

        } catch (Exception $e) {
            // Log error if needed, but don't crash the stream
            echo "event: error\n";
            echo "data: " . json_encode(['message' => 'Database query failed.']) . "\n\n";
            ob_flush();
            flush();
            break; // Exit the loop on DB error
        }

        if (connection_aborted()) {
            break;
        }

        sleep(1); // Check for new data every 1 second
    }

    // Close the single database connection when the loop finishes
    if ($conn) {
        $conn->close();
    }
    exit();
}

/*
  AJAX endpoints: initial_data (GET) and multiple POST actions.
  These endpoints return JSON so the front-end (Alpine.js) can consume them.
*/

// SSE endpoint for real-time notifications
// GET initial_data -> returns user, workouts, memberships, payments, notifications, feed_posts, chat_users, chat_messages
if ($method === 'GET' && isset($_GET['action']) && $_GET['action'] === 'initial_data') { // This is now DEPRECATED but kept for reference
    $conn = getDbConnection();

    // fetch user
    $stmt = $conn->prepare("SELECT id, fullname, email, picture, age, gender, fitness_goals, membership_status, role FROM users WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();

    // Update user's last seen status on activity
    $last_seen_stmt = $conn->prepare("UPDATE users SET last_seen = NOW() WHERE id = ?");
    $last_seen_stmt->bind_param('i', $user_id);
    $last_seen_stmt->execute();
    $last_seen_stmt->close();

    // Fetch IDs of users blocked by the current user, and users who have blocked the current user
    $block_stmt = $conn->prepare("SELECT blocked_id FROM chat_blocks WHERE blocker_id = ?");
    $block_stmt->bind_param('i', $user_id);
    $block_stmt->execute();
    $blocked_by_me_ids = array_column($block_stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'blocked_id');
    $block_stmt->close();

    $blocked_me_ids = []; // For simplicity, we are not preventing users who blocked you from appearing, but we will prevent messaging.

    // workouts
    $stmt = $conn->prepare("SELECT id, title, date, time, type, recurring, status FROM workouts WHERE user_id = ? ORDER BY date ASC, time ASC");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $workouts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // last transaction for dashboard
    $stmt = $conn->prepare("SELECT plan, amount, created_at FROM payments WHERE user_id = ? ORDER BY created_at DESC LIMIT 1");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $last_transaction = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // notifications
    // Keep notifications in initial load for header badge
    $stmt = $conn->prepare("SELECT id, type, message, icon, is_read, category, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 50");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $notifications_raw = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    // transform
    $notifications = array_map(function ($n) {
        return [
            'id' => (int)$n['id'],
            'type' => $n['type'],
            'message' => $n['message'],
            'icon' => $n['icon'] ?: 'notifications',
            'is_read' => (bool)$n['is_read'],
            'category' => $n['category'] ?? 'General',
            'created_at' => $n['created_at']
        ];
    }, $notifications_raw);

    // chat users: Fetch admin and other customers, excluding the current user and any users they have blocked.
    $blocked_ids_list = !empty($blocked_by_me_ids) ? implode(',', array_map('intval', $blocked_by_me_ids)) : '0';

    // MEMBERSHIP CHAT LOCK: Only load buddies if the user is an active member.
    if ($user['membership_status'] === 'active') {
        // User is a member, load admin AND buddies.
        // FIX: The UNION was incorrectly structured, excluding the admin for active members.
        // This corrected query ensures the admin is always included, along with accepted buddies.
        $query = "
            (SELECT id, fullname, email, picture, fitness_goals, role, last_seen FROM users WHERE role = 'admin')
            UNION
            (SELECT u.id, u.fullname, u.email, u.picture, u.fitness_goals, u.role, u.last_seen FROM users u
             JOIN buddies b ON ((b.user_one_id = u.id AND b.user_two_id = ?) OR (b.user_two_id = u.id AND b.user_one_id = ?))
             WHERE b.status = 'accepted' AND u.id != ?)
        ";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("iii", $user_id, $user_id, $user_id);
    } else {
        // User is not a member, load ONLY the admin.
        // FIX: The query was missing the buddy_status and action_user_id columns, which are expected by the frontend.
        // This ensures the admin is always included with a consistent data structure.
        $query = "SELECT id, fullname, email, picture, fitness_goals, role, last_seen, 'admin' as buddy_status, NULL as action_user_id FROM users WHERE role = 'admin' LIMIT 1";
        $stmt = $conn->prepare($query);
    }
    $stmt->execute();
    $chat_users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $conn->close();

    json_response([
        'user' => $user,
        'workouts' => $workouts,
        'last_transaction' => $last_transaction,
        'notifications' => $notifications,
        'chat_users' => $chat_users,
        'blocked_user_ids' => $blocked_by_me_ids,
        'role' => $user['role'] ?? 'customer', // Pass user role to frontend
        'csrf_token' => csrf_generate() // Regenerate token for next request
    ]);
}
function process_post_request($action, $user_id)
{
    if (empty($action)) json_response(['error' => 'Action not specified.'], 400);

    if (in_array($action, ['create_gcash_payment', 'create_booking_payment'], true)) {
        $shortWindowAction = "payment_submit_{$user_id}";
        if (!RateLimiter::check($shortWindowAction, 3, 30)) {
            $retryAfter = max(1, RateLimiter::getRetryAfter($shortWindowAction, 30));
            header('Retry-After: ' . $retryAfter);
            json_response(['error' => "Too many payment attempts. Please wait {$retryAfter} seconds and try again."], 429);
        }

        $longWindowAction = "payment_submit_long_{$user_id}";
        if (!RateLimiter::check($longWindowAction, 12, 600)) {
            $retryAfter = max(1, RateLimiter::getRetryAfter($longWindowAction, 600));
            header('Retry-After: ' . $retryAfter);
            json_response(['error' => 'Too many payment attempts in a short period. Please try again later.'], 429);
        }
    }

    // Validate CSRF token for all state-changing requests
    if (!csrf_validate($_POST['csrf_token'] ?? '')) {
        json_response(['error' => 'Invalid or expired session token. Please refresh the page.'], 403);
    }

    // --- FIX: Include dependencies for email and plan features at the start of the function ---
    // This ensures they are available for all actions within this scope.
    require_once __DIR__ . '/backend/shared_functions.php';
    require_once __DIR__ . '/mailer.php';
    require_once __DIR__ . '/backend/email_templates.php';

    if (vs_handle_payment_actions((string)$action, (int)$user_id)) {
        return;
    }

    if ($action === 'rebook_session') {
        $sourceBookingId = intval($_POST['source_booking_id'] ?? 0);
        $repeatWeeks = max(0, min(8, intval($_POST['repeat_weeks'] ?? 0)));

        if ($sourceBookingId <= 0) {
            json_response(['error' => 'A valid source booking is required.'], 400);
        }

        $conn = getDbConnection();
        ensure_phase1_feature_tables($conn);

        $sourceStmt = $conn->prepare(" 
            SELECT id, trainer_id, title, time, notes
            FROM bookings
            WHERE id = ? AND user_id = ?
            LIMIT 1
        ");
        $sourceStmt->bind_param('ii', $sourceBookingId, $user_id);
        $sourceStmt->execute();
        $sourceBooking = $sourceStmt->get_result()->fetch_assoc();
        $sourceStmt->close();

        if (!$sourceBooking || (int)$sourceBooking['trainer_id'] <= 0) {
            $conn->close();
            json_response(['error' => 'Source booking not found.'], 404);
        }

        $createdCount = 0;
        $waitlistedCount = 0;
        $skippedCount = 0;
        $createdBookingIds = [];
        $recurrenceGroup = 'RBK-' . $user_id . '-' . time();
        $occurrences = 1 + $repeatWeeks;

        try {
            $conn->begin_transaction();

            for ($weekOffset = 1; $weekOffset <= $occurrences; $weekOffset++) {
                $newDate = date('Y-m-d', strtotime("+{$weekOffset} week"));
                $newTime = $sourceBooking['time'];
                $trainerId = (int)$sourceBooking['trainer_id'];

                if (has_existing_booking_slot($conn, $user_id, $trainerId, $newDate, $newTime)) {
                    $skippedCount++;
                    continue;
                }

                if (is_booking_slot_full($conn, $trainerId, $newDate)) {
                    $waitStmt = $conn->prepare(" 
                        INSERT INTO booking_waitlist (user_id, trainer_id, booking_date, booking_time, source_booking_id, notes, status)
                        VALUES (?, ?, ?, ?, ?, ?, 'Active')
                    ");
                    $waitNotes = clean_input((string)$sourceBooking['notes']);
                    $waitStmt->bind_param('iissis', $user_id, $trainerId, $newDate, $newTime, $sourceBookingId, $waitNotes);
                    $waitStmt->execute();
                    $waitStmt->close();
                    $waitlistedCount++;
                    continue;
                }

                $status = 'Pending';
                $title = clean_input((string)$sourceBooking['title']);
                $rebookNotes = clean_input((string)$sourceBooking['notes']);
                $insertStmt = $conn->prepare(" 
                    INSERT INTO bookings (user_id, trainer_id, title, date, time, status, notes, source_booking_id, recurrence_group, rebooked_from_booking_id)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $insertStmt->bind_param('iisssssisi', $user_id, $trainerId, $title, $newDate, $newTime, $status, $rebookNotes, $sourceBookingId, $recurrenceGroup, $sourceBookingId);
                $insertStmt->execute();
                $createdBookingIds[] = (int)$insertStmt->insert_id;
                $insertStmt->close();
                $createdCount++;
            }

            $conn->commit();

            if ($createdCount > 0) {
                $message = $repeatWeeks > 0
                    ? "Your rebooking and recurring schedule request created {$createdCount} booking(s)."
                    : "Your one-tap rebooking request was submitted.";
                create_notification($conn, $user_id, 'rebooking_created', $message, 'Bookings', 'event_repeat', [
                    'created_count' => $createdCount,
                    'waitlisted_count' => $waitlistedCount,
                    'booking_ids' => $createdBookingIds,
                    'link' => 'schedule'
                ]);
            }

            if ($waitlistedCount > 0) {
                create_notification($conn, $user_id, 'waitlist_added', "{$waitlistedCount} recurring schedule(s) were added to waitlist due to capacity.", 'Bookings', 'schedule', [
                    'waitlisted_count' => $waitlistedCount,
                    'link' => 'schedule'
                ]);
            }

            $conn->close();
            json_response([
                'success' => true,
                'created_count' => $createdCount,
                'waitlisted_count' => $waitlistedCount,
                'skipped_count' => $skippedCount,
                'csrf_token' => csrf_generate(),
            ]);
        } catch (Exception $e) {
            $conn->rollback();
            $conn->close();
            json_response(['error' => 'Failed to process rebooking request.', 'csrf_token' => csrf_generate()], 500);
        }
    }

    if ($action === 'join_booking_waitlist') {
        $trainerId = intval($_POST['trainer_id'] ?? 0);
        $bookingDate = clean_input($_POST['date'] ?? '');
        $bookingTime = clean_input($_POST['time'] ?? '');
        $notes = clean_input($_POST['notes'] ?? '');
        $sourceBookingId = intval($_POST['source_booking_id'] ?? 0);

        if ($trainerId <= 0 || empty($bookingDate) || empty($bookingTime)) {
            json_response(['error' => 'Trainer, date, and time are required.'], 400);
        }

        $conn = getDbConnection();
        ensure_phase1_feature_tables($conn);

        if (has_existing_booking_slot($conn, $user_id, $trainerId, $bookingDate, $bookingTime)) {
            $conn->close();
            json_response(['error' => 'You already have a booking for this schedule.'], 409);
        }

        try {
            $conn->begin_transaction();

            if (!is_booking_slot_full($conn, $trainerId, $bookingDate)) {
                $title = 'Coaching Session (waitlist auto-enroll)';
                $status = 'Pending';
                $insertBookingStmt = $conn->prepare(" 
                    INSERT INTO bookings (user_id, trainer_id, title, date, time, status, notes, source_booking_id)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $insertBookingStmt->bind_param('iisssssi', $user_id, $trainerId, $title, $bookingDate, $bookingTime, $status, $notes, $sourceBookingId);
                $insertBookingStmt->execute();
                $autoBookingId = (int)$insertBookingStmt->insert_id;
                $insertBookingStmt->close();

                $conn->commit();
                create_notification($conn, $user_id, 'waitlist_auto_enrolled', 'A slot was available, so your request was auto-enrolled directly as a pending booking.', 'Bookings', 'event_available', [
                    'booking_id' => $autoBookingId,
                    'link' => 'schedule'
                ]);

                $conn->close();

                json_response([
                    'success' => true,
                    'auto_enrolled' => true,
                    'booking_id' => $autoBookingId,
                    'csrf_token' => csrf_generate(),
                ]);
            }

            $waitlistStmt = $conn->prepare(" 
                INSERT INTO booking_waitlist (user_id, trainer_id, booking_date, booking_time, source_booking_id, notes, status)
                VALUES (?, ?, ?, ?, ?, ?, 'Active')
            ");
            $waitlistStmt->bind_param('iissis', $user_id, $trainerId, $bookingDate, $bookingTime, $sourceBookingId, $notes);
            $waitlistStmt->execute();
            $waitlistId = (int)$waitlistStmt->insert_id;
            $waitlistStmt->close();

            $conn->commit();
            create_notification($conn, $user_id, 'waitlist_added', 'You were added to the waitlist for this schedule. We will auto-enroll you when a slot opens.', 'Bookings', 'schedule', [
                'waitlist_id' => $waitlistId,
                'trainer_id' => $trainerId,
                'date' => $bookingDate,
                'time' => $bookingTime,
                'link' => 'schedule'
            ]);

            $conn->close();
            json_response([
                'success' => true,
                'waitlist_id' => $waitlistId,
                'auto_enrolled' => false,
                'csrf_token' => csrf_generate(),
            ]);
        } catch (Exception $e) {
            $conn->rollback();
            $conn->close();
            json_response(['error' => 'Failed to add waitlist request.', 'csrf_token' => csrf_generate()], 500);
        }
    }

    if ($action === 'update_reminder_preferences') {
        $conn = getDbConnection();
        ensure_phase1_feature_tables($conn);

        $upcoming = normalize_bool_flag($_POST['remind_upcoming_sessions'] ?? null, true);
        $expiring = normalize_bool_flag($_POST['remind_expiring_membership'] ?? null, true);
        $missed = normalize_bool_flag($_POST['remind_missed_workouts'] ?? null, true);
        $inApp = normalize_bool_flag($_POST['channel_in_app'] ?? null, true);
        $email = normalize_bool_flag($_POST['channel_email'] ?? null, false);
        $sms = normalize_bool_flag($_POST['channel_sms'] ?? null, false);

        $upsertStmt = $conn->prepare(" 
            INSERT INTO user_reminder_preferences (
                user_id, remind_upcoming_sessions, remind_expiring_membership, remind_missed_workouts,
                channel_in_app, channel_email, channel_sms
            ) VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                remind_upcoming_sessions = VALUES(remind_upcoming_sessions),
                remind_expiring_membership = VALUES(remind_expiring_membership),
                remind_missed_workouts = VALUES(remind_missed_workouts),
                channel_in_app = VALUES(channel_in_app),
                channel_email = VALUES(channel_email),
                channel_sms = VALUES(channel_sms)
        ");
        $upsertStmt->bind_param('iiiiiii', $user_id, $upcoming, $expiring, $missed, $inApp, $email, $sms);
        $ok = $upsertStmt->execute();
        $upsertStmt->close();
        $conn->close();

        if (!$ok) {
            json_response(['error' => 'Failed to save reminder preferences.', 'csrf_token' => csrf_generate()], 500);
        }

        json_response([
            'success' => true,
            'reminder_preferences' => [
                'remind_upcoming_sessions' => $upcoming,
                'remind_expiring_membership' => $expiring,
                'remind_missed_workouts' => $missed,
                'channel_in_app' => $inApp,
                'channel_email' => $email,
                'channel_sms' => $sms,
            ],
            'csrf_token' => csrf_generate(),
        ]);
    }

    if ($action === 'update_profile') {
        $fullName = clean_input($_POST['fullName'] ?? '');
        $age = intval($_POST['age'] ?? 0) ?: null;
        $gender = clean_input($_POST['gender'] ?? '');
        $fitnessGoals = clean_input($_POST['fitnessGoals'] ?? '');
        $picture = clean_input($_POST['picture'] ?? '');

        if (empty($fullName)) {
            json_response(['error' => 'Full name required.'], 400);
        }

        $monthlyWorkoutGoal = intval($_POST['monthly_workout_goal'] ?? 20);
        if ($monthlyWorkoutGoal < 1) {
            $monthlyWorkoutGoal = 1; // Enforce a minimum goal
        }
        $phone = clean_input($_POST['phone'] ?? ''); // Get phone from POST

        $conn = getDbConnection();
        $hasMonthlyGoalColumn = db_column_exists($conn, 'users', 'monthly_workout_goal');

        if ($hasMonthlyGoalColumn) {
            $stmt = $conn->prepare("UPDATE users SET fullname = ?, age = ?, gender = ?, fitness_goals = ?, monthly_workout_goal = ?, picture = ?, phone = ? WHERE id = ?");
            if (!$stmt) {
                $conn->close();
                json_response(['error' => 'Failed to prepare profile update query.'], 500);
            }
            $stmt->bind_param('sississi', $fullName, $age, $gender, $fitnessGoals, $monthlyWorkoutGoal, $picture, $phone, $user_id);
        } else {
            $stmt = $conn->prepare("UPDATE users SET fullname = ?, age = ?, gender = ?, fitness_goals = ?, picture = ?, phone = ? WHERE id = ?");
            if (!$stmt) {
                $conn->close();
                json_response(['error' => 'Failed to prepare profile update query.'], 500);
            }
            $stmt->bind_param('sissssi', $fullName, $age, $gender, $fitnessGoals, $picture, $phone, $user_id);
        }

        $ok = $stmt->execute();
        $stmt->close();
        $conn->close();

        if ($ok) json_response(['success' => true, 'csrf_token' => csrf_generate()]);
        else json_response(['error' => 'Failed to update profile.', 'csrf_token' => csrf_generate()], 500);
    }

    // NEW: Action to submit student proof
    if ($action === 'submit_student_proof') {
        $conn = getDbConnection();

        if (!isset($_FILES['student_proof_file']) || $_FILES['student_proof_file']['error'] !== UPLOAD_ERR_OK) {
            json_response(['error' => 'No file uploaded or upload error.'], 400);
        }

        $file = $_FILES['student_proof_file'];

        // Validate file type (image)
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        $allowed_mimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
        if (!isset($allowed_mimes[$mime])) {
            json_response(['error' => 'Unsupported file type. Please upload an image (JPG, PNG, GIF, WEBP).'], 400);
        }

        // Validate file size (e.g., 5MB limit)
        define('MAX_PROOF_SIZE', 5 * 1024 * 1024);
        if ($file['size'] > MAX_PROOF_SIZE) {
            json_response(['error' => 'File is too large. Maximum size is 5MB.'], 400);
        }

        // Create directory if it doesn't exist
        $upload_dir = STUDENT_PROOF_DIR;
        if (!is_dir($upload_dir)) {
            if (!mkdir($upload_dir, 0775, true)) {
                json_response(['error' => 'Server error: Could not create upload directory.'], 500);
            }
        }

        // Generate unique filename
        $ext = $allowed_mimes[$mime];
        $filename = uniqid('student_proof_', true) . '.' . $ext;
        $dest = $upload_dir . DIRECTORY_SEPARATOR . $filename;

        if (move_uploaded_file($file['tmp_name'], $dest)) {
            $proof_path = STUDENT_PROOF_URL_PATH . '/' . $filename;

            // Update user's student status and proof path
            $stmt = $conn->prepare("UPDATE users SET student_status = 'pending', student_proof_path = ? WHERE id = ?");
            $stmt->bind_param('si', $proof_path, $user_id);
            $ok = $stmt->execute();
            $stmt->close();

            if ($ok) {
                // Notify admin about new student discount application
                $user_info_q = $conn->query("SELECT fullname FROM users WHERE id = $user_id");
                $user_info = $user_info_q->fetch_assoc();
                $user_fullname = $user_info['fullname'] ?? "User ID: $user_id";
                $notif_msg = "New student discount application from '{$user_fullname}'.";
                notify_all_admins($conn, 'new_student_discount', $notif_msg, 'Reports', 'school', ['user_id' => $user_id, 'link' => 'student_discounts']);

                json_response(['success' => true, 'message' => 'Student proof submitted for review.', 'csrf_token' => csrf_generate()]);
            } else {
                // If DB update fails, delete the uploaded file
                @unlink($dest);
                json_response(['error' => 'Failed to update student status.', 'csrf_token' => csrf_generate()], 500);
            }
        } else {
            json_response(['error' => 'Failed to move uploaded file.', 'csrf_token' => csrf_generate()], 500);
        }
    }

    // NEW: Admin action to manage student discount applications
    if ($action === 'admin_manage_student_discount') {
        // Ensure the current user is an admin
        $admin_id = intval($_SESSION['user_id'] ?? 0);
        $user_q = $conn->query("SELECT role FROM users WHERE id = $admin_id");
        $user_role = $user_q->fetch_assoc()['role'] ?? 'customer';
        if ($user_role !== 'admin') {
            json_response(['error' => 'Permission denied.'], 403);
        }

        $target_user_id = intval($_POST['user_id'] ?? 0);
        $approval_action = clean_input($_POST['action'] ?? ''); // 'approve' or 'reject'

        if ($target_user_id <= 0 || !in_array($approval_action, ['approve', 'reject'])) {
            json_response(['error' => 'Invalid parameters.'], 400);
        }

        $new_status = ($approval_action === 'approve') ? 'approved' : 'rejected';
        $expiry_date = ($approval_action === 'approve') ? date('Y-m-d', strtotime('+1 year')) : null;

        $stmt = $conn->prepare("UPDATE users SET student_status = ?, student_discount_expiry = ? WHERE id = ?");
        $stmt->bind_param('ssi', $new_status, $expiry_date, $target_user_id);
        $ok = $stmt->execute();
        $stmt->close();

        if ($ok) {
            // Notify the user about the status change
            $user_info_q = $conn->query("SELECT fullname FROM users WHERE id = $target_user_id");
            $user_fullname = $user_info_q->fetch_assoc()['fullname'] ?? "User ID: $target_user_id";
            $notif_msg = "Your student discount application has been {$new_status}.";
            $notif_icon = ($approval_action === 'approve') ? 'school' : 'cancel';
            create_notification($conn, $target_user_id, 'student_discount_update', $notif_msg, 'Billing', $notif_icon, ['status' => $new_status]);

            json_response(['success' => true, 'message' => "Application for '{$user_fullname}' has been {$new_status}.", 'csrf_token' => csrf_generate()]);
        } else {
            json_response(['error' => 'Failed to update student status in the database.'], 500);
        }
    }

    // --- NEW: TRAINER-ONLY ACTION TO UPDATE BOOKING STATUS ---
    if ($action === 'trainer_update_booking') {
        $conn = getDbConnection();
        // Ensure the user is a trainer
        $user_role_stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
        $user_role_stmt->bind_param('i', $user_id);
        $user_role_stmt->execute();
        $user_role = $user_role_stmt->get_result()->fetch_assoc()['role'] ?? 'customer';
        $user_role_stmt->close();

        if ($user_role !== 'trainer') {
            json_response(['error' => 'Permission denied.'], 403);
        }

        $booking_id = intval($_POST['booking_id'] ?? 0);
        $new_status = vs_normalize_booking_status((string)($_POST['status'] ?? ''));
        $notes = clean_input($_POST['notes'] ?? ''); // NEW: Capture optional notes for the email

        if ($booking_id > 0 && $new_status !== null) {
            // Verify this booking belongs to the logged-in trainer
            $verify_stmt = $conn->prepare("SELECT b.user_id, b.title, b.date FROM bookings b JOIN trainers t ON b.trainer_id = t.id WHERE b.id = ? AND t.user_id = ?");
            $verify_stmt->bind_param('ii', $booking_id, $user_id);
            $verify_stmt->execute();
            $booking_details = $verify_stmt->get_result()->fetch_assoc();
            $verify_stmt->close();

            if ($booking_details) {
                $update_stmt = $conn->prepare("UPDATE bookings SET status = ? WHERE id = ?");
                $update_stmt->bind_param('si', $new_status, $booking_id);
                $ok = $update_stmt->execute();
                $update_stmt->close();

                if ($ok) {
                    // Notify the customer
                    $customer_id = $booking_details['user_id'];
                    $trainer_name_q = $conn->query("SELECT name FROM trainers WHERE user_id = $user_id");
                    $trainer_name = $trainer_name_q->fetch_assoc()['name'] ?? 'Your Trainer';

                    $notif_msg = "Your booking for '{$booking_details['title']}' on {$booking_details['date']} has been {$new_status}.";
                    $notif_icon = $new_status === 'Confirmed' ? 'event_available' : 'event_busy';
                    $notification_data = [
                        'type' => 'booking_update',
                        'title' => 'Booking Status Updated',
                        'subtitle' => "Your booking for '{$booking_details['title']}' is now {$new_status}",
                        'service' => $booking_details['title'],
                        'trainer_name' => $trainer_name,
                        'date' => $booking_details['date'],
                        'status' => $new_status,
                        'notes' => $notes, // Add notes here
                        'link' => 'schedule'
                    ];
                    create_notification($conn, $customer_id, 'booking_update', $notif_msg, 'Bookings', $notif_icon, $notification_data);

                    // --- NEW: Send email notification ---
                    send_booking_status_email($conn, $booking_id, $new_status, $notes);
                    json_response(['success' => true, 'csrf_token' => csrf_generate()]);

                    // NEW: If confirmed, create a buddy connection
                    if ($new_status === 'Confirmed') {
                        $trainer_user_id = $user_id; // The current user is the trainer
                        $customer_user_id = $booking_details['user_id'];

                        $user_one = min($trainer_user_id, $customer_user_id);
                        $user_two = max($trainer_user_id, $customer_user_id);

                        $buddy_stmt = $conn->prepare("INSERT INTO buddies (user_one_id, user_two_id, status, action_user_id) VALUES (?, ?, 'accepted', ?) ON DUPLICATE KEY UPDATE status = 'accepted'");
                        $buddy_stmt->bind_param('iii', $user_one, $user_two, $trainer_user_id);
                        $buddy_stmt->execute();
                        $buddy_stmt->close();
                    }
                }
            }
        }
        json_response(['error' => 'Invalid action or permission denied.', 'csrf_token' => csrf_generate()], 400);
    }

    // NEW: Action for trainer to update their own profile
    if ($action === 'update_trainer_profile') {
        $conn = getDbConnection();
        // Verify user is a trainer
        $user_role_stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
        $user_role_stmt->bind_param('i', $user_id);
        $user_role_stmt->execute();
        $user_role = $user_role_stmt->get_result()->fetch_assoc()['role'] ?? 'customer';
        $user_role_stmt->close();

        if ($user_role !== 'trainer') {
            json_response(['error' => 'Permission denied.'], 403);
        }

        $specialty = clean_input($_POST['specialty'] ?? '');
        $bio = clean_input($_POST['bio'] ?? '');

        // Update the trainers table, not the users table
        $stmt = $conn->prepare("UPDATE trainers SET specialty = ?, bio = ? WHERE user_id = ?");
        $stmt->bind_param('ssi', $specialty, $bio, $user_id);
        $ok = $stmt->execute();
        $stmt->close();
        $conn->close();

        if ($ok) {
            json_response(['success' => true, 'csrf_token' => csrf_generate()]);
        } else {
            json_response(['error' => 'Failed to update profile.', 'csrf_token' => csrf_generate()], 500);
        }
    }

    if ($action === 'trainer_save_session_template') {
        $conn = getDbConnection();
        ensure_phase2_trainer_tables($conn);

        if (!is_user_trainer($conn, $user_id)) {
            $conn->close();
            json_response(['error' => 'Permission denied.'], 403);
        }

        $trainerProfileId = get_trainer_profile_id_by_user($conn, $user_id);
        if ($trainerProfileId <= 0) {
            $conn->close();
            json_response(['error' => 'Trainer profile not found.'], 404);
        }

        $templateId = intval($_POST['template_id'] ?? 0);
        $templateName = clean_input($_POST['template_name'] ?? '');
        $category = strtolower(clean_input($_POST['category'] ?? 'custom'));
        $workoutPlanJsonRaw = trim((string)($_POST['workout_plan_json'] ?? ''));
        $isActive = normalize_bool_flag($_POST['is_active'] ?? 1, true);

        if ($templateName === '' || $workoutPlanJsonRaw === '') {
            $conn->close();
            json_response(['error' => 'Template name and workout plan are required.'], 400);
        }

        $allowedCategories = ['strength', 'cardio', 'rehab', 'custom'];
        if (!in_array($category, $allowedCategories, true)) {
            $category = 'custom';
        }

        $decodedPlan = json_decode($workoutPlanJsonRaw, true);
        if (!is_array($decodedPlan)) {
            $conn->close();
            json_response(['error' => 'Workout plan must be valid JSON.'], 400);
        }
        $workoutPlanJson = json_encode($decodedPlan, JSON_UNESCAPED_UNICODE);

        if ($templateId > 0) {
            $stmt = $conn->prepare(" 
                UPDATE trainer_session_templates
                SET template_name = ?, category = ?, workout_plan_json = ?, is_active = ?
                WHERE id = ? AND trainer_id = ?
            ");
            $stmt->bind_param('sssiii', $templateName, $category, $workoutPlanJson, $isActive, $templateId, $trainerProfileId);
            $ok = $stmt->execute();
            $stmt->close();
        } else {
            $stmt = $conn->prepare(" 
                INSERT INTO trainer_session_templates (trainer_id, template_name, category, workout_plan_json, is_active)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->bind_param('isssi', $trainerProfileId, $templateName, $category, $workoutPlanJson, $isActive);
            $ok = $stmt->execute();
            $templateId = (int)$stmt->insert_id;
            $stmt->close();
        }

        $conn->close();

        if (!$ok) {
            json_response(['error' => 'Failed to save trainer template.', 'csrf_token' => csrf_generate()], 500);
        }

        json_response(['success' => true, 'template_id' => $templateId, 'csrf_token' => csrf_generate()]);
    }

    if ($action === 'trainer_delete_session_template') {
        $conn = getDbConnection();
        ensure_phase2_trainer_tables($conn);

        if (!is_user_trainer($conn, $user_id)) {
            $conn->close();
            json_response(['error' => 'Permission denied.'], 403);
        }
        $trainerProfileId = get_trainer_profile_id_by_user($conn, $user_id);
        $templateId = intval($_POST['template_id'] ?? 0);

        if ($trainerProfileId <= 0 || $templateId <= 0) {
            $conn->close();
            json_response(['error' => 'Invalid template request.'], 400);
        }

        $stmt = $conn->prepare("DELETE FROM trainer_session_templates WHERE id = ? AND trainer_id = ?");
        $stmt->bind_param('ii', $templateId, $trainerProfileId);
        $ok = $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();
        $conn->close();

        if (!$ok || $affected < 1) {
            json_response(['error' => 'Template was not deleted.'], 404);
        }
        json_response(['success' => true, 'csrf_token' => csrf_generate()]);
    }

    if ($action === 'trainer_save_client_progress_note') {
        $conn = getDbConnection();
        ensure_phase2_trainer_tables($conn);

        if (!is_user_trainer($conn, $user_id)) {
            $conn->close();
            json_response(['error' => 'Permission denied.'], 403);
        }

        $trainerProfileId = get_trainer_profile_id_by_user($conn, $user_id);
        if ($trainerProfileId <= 0) {
            $conn->close();
            json_response(['error' => 'Trainer profile not found.'], 404);
        }

        $noteId = intval($_POST['note_id'] ?? 0);
        $clientUserId = intval($_POST['client_user_id'] ?? 0);
        $bookingId = intval($_POST['booking_id'] ?? 0);
        $sessionDate = clean_input($_POST['session_date'] ?? date('Y-m-d'));
        $attendanceStatus = clean_input($_POST['attendance_status'] ?? 'Attended');
        $progressNotes = clean_input($_POST['progress_notes'] ?? '');
        $beforeMetricsRaw = trim((string)($_POST['before_metrics_json'] ?? '{}'));
        $afterMetricsRaw = trim((string)($_POST['after_metrics_json'] ?? '{}'));

        if ($clientUserId <= 0) {
            $conn->close();
            json_response(['error' => 'Client is required.'], 400);
        }

        $allowedAttendance = ['Attended', 'NoShow', 'Rescheduled'];
        if (!in_array($attendanceStatus, $allowedAttendance, true)) {
            $attendanceStatus = 'Attended';
        }

        $beforeMetrics = json_decode($beforeMetricsRaw, true);
        $afterMetrics = json_decode($afterMetricsRaw, true);
        if (!is_array($beforeMetrics)) {
            $beforeMetrics = [];
        }
        if (!is_array($afterMetrics)) {
            $afterMetrics = [];
        }
        $beforeMetricsJson = json_encode($beforeMetrics, JSON_UNESCAPED_UNICODE);
        $afterMetricsJson = json_encode($afterMetrics, JSON_UNESCAPED_UNICODE);

        if ($bookingId > 0) {
            $bookingStmt = $conn->prepare("SELECT id FROM bookings WHERE id = ? AND trainer_id = ? AND user_id = ? LIMIT 1");
            $bookingStmt->bind_param('iii', $bookingId, $trainerProfileId, $clientUserId);
            $bookingStmt->execute();
            $bookingFound = (bool)$bookingStmt->get_result()->fetch_assoc();
            $bookingStmt->close();

            if (!$bookingFound) {
                $conn->close();
                json_response(['error' => 'Booking does not belong to this trainer/client pair.'], 403);
            }
        } else {
            if (!trainer_can_manage_client($conn, $trainerProfileId, $clientUserId)) {
                $conn->close();
                json_response(['error' => 'Client does not belong to this trainer.'], 403);
            }
        }

        if ($noteId > 0) {
            $stmt = $conn->prepare(" 
                UPDATE trainer_client_progress_notes
                SET session_date = ?, attendance_status = ?, progress_notes = ?,
                    before_metrics_json = ?, after_metrics_json = ?, booking_id = ?
                WHERE id = ? AND trainer_id = ?
            ");
            $stmt->bind_param('sssssiii', $sessionDate, $attendanceStatus, $progressNotes, $beforeMetricsJson, $afterMetricsJson, $bookingId, $noteId, $trainerProfileId);
            $ok = $stmt->execute();
            $stmt->close();
        } else {
            $stmt = $conn->prepare(" 
                INSERT INTO trainer_client_progress_notes (
                    trainer_id, client_user_id, booking_id, session_date, attendance_status,
                    progress_notes, before_metrics_json, after_metrics_json
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param('iiisssss', $trainerProfileId, $clientUserId, $bookingId, $sessionDate, $attendanceStatus, $progressNotes, $beforeMetricsJson, $afterMetricsJson);
            $ok = $stmt->execute();
            $noteId = (int)$stmt->insert_id;
            $stmt->close();
        }

        if ($ok) {
            $notifMessage = 'Your trainer added a new progress update for your session.';
            create_notification($conn, $clientUserId, 'trainer_progress_note', $notifMessage, 'Workouts', 'monitor_weight', [
                'note_id' => $noteId,
                'session_date' => $sessionDate,
                'attendance_status' => $attendanceStatus,
                'link' => 'profile'
            ]);
        }

        $conn->close();

        if (!$ok) {
            json_response(['error' => 'Failed to save progress note.', 'csrf_token' => csrf_generate()], 500);
        }
        json_response(['success' => true, 'note_id' => $noteId, 'csrf_token' => csrf_generate()]);
    }

    if ($action === 'trainer_mark_attendance') {
        $conn = getDbConnection();
        ensure_phase2_trainer_tables($conn);

        if (!is_user_trainer($conn, $user_id)) {
            $conn->close();
            json_response(['error' => 'Permission denied.'], 403);
        }

        $trainerProfileId = get_trainer_profile_id_by_user($conn, $user_id);
        $bookingId = intval($_POST['booking_id'] ?? 0);
        $attendanceStatus = clean_input($_POST['attendance_status'] ?? 'Attended');
        $progressNotes = clean_input($_POST['progress_notes'] ?? '');

        if ($trainerProfileId <= 0 || $bookingId <= 0) {
            $conn->close();
            json_response(['error' => 'Invalid attendance request.'], 400);
        }

        $bookingStmt = $conn->prepare(" 
            SELECT id, user_id, date, title
            FROM bookings
            WHERE id = ? AND trainer_id = ?
            LIMIT 1
        ");
        $bookingStmt->bind_param('ii', $bookingId, $trainerProfileId);
        $bookingStmt->execute();
        $booking = $bookingStmt->get_result()->fetch_assoc();
        $bookingStmt->close();

        if (!$booking) {
            $conn->close();
            json_response(['error' => 'Booking not found for this trainer.'], 404);
        }

        $allowedAttendance = ['Attended', 'NoShow', 'Rescheduled'];
        if (!in_array($attendanceStatus, $allowedAttendance, true)) {
            $attendanceStatus = 'Attended';
        }

        $conn->begin_transaction();
        try {
            if ($attendanceStatus === 'Attended') {
                $newStatus = 'Completed';
                $bookingUpdateStmt = $conn->prepare("UPDATE bookings SET status = ? WHERE id = ?");
                $bookingUpdateStmt->bind_param('si', $newStatus, $bookingId);
                $bookingUpdateStmt->execute();
                $bookingUpdateStmt->close();
            }

            $beforeMetricsJson = json_encode([], JSON_UNESCAPED_UNICODE);
            $afterMetricsJson = json_encode([], JSON_UNESCAPED_UNICODE);
            $sessionDate = $booking['date'] ?: date('Y-m-d');

            $noteStmt = $conn->prepare(" 
                INSERT INTO trainer_client_progress_notes (
                    trainer_id, client_user_id, booking_id, session_date, attendance_status,
                    progress_notes, before_metrics_json, after_metrics_json
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $clientUserId = (int)$booking['user_id'];
            $noteStmt->bind_param('iiisssss', $trainerProfileId, $clientUserId, $bookingId, $sessionDate, $attendanceStatus, $progressNotes, $beforeMetricsJson, $afterMetricsJson);
            $noteStmt->execute();
            $progressNoteId = (int)$noteStmt->insert_id;
            $noteStmt->close();

            if ($attendanceStatus === 'Attended') {
                $taskTitle = 'Follow up on completed session';
                $taskDescription = 'Check client recovery and next training adjustments.';
                $dueDate = date('Y-m-d', strtotime($sessionDate . ' +2 day'));

                $taskStmt = $conn->prepare(" 
                    INSERT INTO trainer_followup_tasks (trainer_id, client_user_id, booking_id, title, description, due_date, status)
                    VALUES (?, ?, ?, ?, ?, ?, 'Open')
                ");
                $taskStmt->bind_param('iiisss', $trainerProfileId, $clientUserId, $bookingId, $taskTitle, $taskDescription, $dueDate);
                $taskStmt->execute();
                $taskId = (int)$taskStmt->insert_id;
                $taskStmt->close();

                create_notification($conn, $clientUserId, 'session_completed', "Your session '{$booking['title']}' was marked completed by your trainer.", 'Workouts', 'task_alt', [
                    'booking_id' => $bookingId,
                    'progress_note_id' => $progressNoteId,
                    'followup_task_id' => $taskId,
                    'link' => 'schedule'
                ]);
            } else {
                create_notification($conn, (int)$booking['user_id'], 'session_attendance_update', "Your session attendance was updated to {$attendanceStatus}.", 'Workouts', 'event_busy', [
                    'booking_id' => $bookingId,
                    'progress_note_id' => $progressNoteId,
                    'attendance_status' => $attendanceStatus,
                    'link' => 'schedule'
                ]);
            }

            $conn->commit();
            $conn->close();
            json_response(['success' => true, 'progress_note_id' => $progressNoteId, 'csrf_token' => csrf_generate()]);
        } catch (Exception $e) {
            $conn->rollback();
            $conn->close();
            json_response(['error' => 'Failed to update attendance.', 'csrf_token' => csrf_generate()], 500);
        }
    }

    if ($action === 'trainer_save_followup_task') {
        $conn = getDbConnection();
        ensure_phase2_trainer_tables($conn);

        if (!is_user_trainer($conn, $user_id)) {
            $conn->close();
            json_response(['error' => 'Permission denied.'], 403);
        }

        $trainerProfileId = get_trainer_profile_id_by_user($conn, $user_id);
        $taskId = intval($_POST['task_id'] ?? 0);
        $clientUserId = intval($_POST['client_user_id'] ?? 0);
        $bookingId = intval($_POST['booking_id'] ?? 0);
        $title = clean_input($_POST['title'] ?? '');
        $description = clean_input($_POST['description'] ?? '');
        $dueDate = clean_input($_POST['due_date'] ?? '');
        $status = clean_input($_POST['status'] ?? 'Open');

        if ($taskId <= 0 && ($clientUserId <= 0 || $title === '')) {
            $conn->close();
            json_response(['error' => 'Client and title are required for a new task.'], 400);
        }

        $allowedTaskStatus = ['Open', 'Done', 'Cancelled'];
        if (!in_array($status, $allowedTaskStatus, true)) {
            $status = 'Open';
        }

        if ($taskId > 0) {
            $stmt = $conn->prepare(" 
                UPDATE trainer_followup_tasks
                SET title = ?, description = ?, due_date = NULLIF(?, ''), status = ?
                WHERE id = ? AND trainer_id = ?
            ");
            $stmt->bind_param('ssssii', $title, $description, $dueDate, $status, $taskId, $trainerProfileId);
            $ok = $stmt->execute();
            $stmt->close();
        } else {
            if (!trainer_can_manage_client($conn, $trainerProfileId, $clientUserId)) {
                $conn->close();
                json_response(['error' => 'Client does not belong to this trainer.'], 403);
            }

            $stmt = $conn->prepare(" 
                INSERT INTO trainer_followup_tasks (trainer_id, client_user_id, booking_id, title, description, due_date, status)
                VALUES (?, ?, ?, ?, ?, NULLIF(?, ''), ?)
            ");
            $stmt->bind_param('iiissss', $trainerProfileId, $clientUserId, $bookingId, $title, $description, $dueDate, $status);
            $ok = $stmt->execute();
            $taskId = (int)$stmt->insert_id;
            $stmt->close();
        }

        if ($ok && $clientUserId > 0) {
            create_notification($conn, $clientUserId, 'trainer_followup_task', 'Your trainer created a follow-up task for your next check-in.', 'Workouts', 'assignment', [
                'task_id' => $taskId,
                'title' => $title,
                'due_date' => $dueDate,
                'status' => $status,
                'link' => 'dashboard'
            ]);
        }

        $conn->close();

        if (!$ok) {
            json_response(['error' => 'Failed to save follow-up task.', 'csrf_token' => csrf_generate()], 500);
        }
        json_response(['success' => true, 'task_id' => $taskId, 'csrf_token' => csrf_generate()]);
    }

    if ($action === 'admin_update_role_permission') {
        $conn = getDbConnection();
        ensure_phase3_admin_tables($conn);

        if (!is_user_admin($conn, $user_id)) {
            $conn->close();
            json_response(['error' => 'Permission denied.'], 403);
        }
        if (!admin_has_permission($conn, $user_id, 'phase3.permissions.manage')) {
            $conn->close();
            json_response(['error' => 'Missing permission: phase3.permissions.manage'], 403);
        }

        $adminTargetId = intval($_POST['admin_user_id'] ?? 0);
        $permissionKey = trim((string)($_POST['permission_key'] ?? ''));
        $isAllowed = normalize_bool_flag($_POST['is_allowed'] ?? 1, true);

        if ($adminTargetId <= 0 || $permissionKey === '') {
            $conn->close();
            json_response(['error' => 'Invalid permission update request.'], 400);
        }

        $stmt = $conn->prepare(" 
            INSERT INTO admin_role_permissions (admin_user_id, permission_key, is_allowed)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE is_allowed = VALUES(is_allowed)
        ");
        $stmt->bind_param('isi', $adminTargetId, $permissionKey, $isAllowed);
        $ok = $stmt->execute();
        $stmt->close();

        if ($ok) {
            admin_write_audit_log($conn, $user_id, 'phase3.permissions.update', 'admin_user', $adminTargetId, [
                'permission_key' => $permissionKey,
                'is_allowed' => $isAllowed,
            ]);
        }

        $conn->close();
        if (!$ok) {
            json_response(['error' => 'Failed to update permission.', 'csrf_token' => csrf_generate()], 500);
        }
        json_response(['success' => true, 'csrf_token' => csrf_generate()]);
    }

    if ($action === 'admin_manage_membership_lifecycle') {
        $conn = getDbConnection();
        ensure_phase3_admin_tables($conn);

        if (!is_user_admin($conn, $user_id)) {
            $conn->close();
            json_response(['error' => 'Permission denied.'], 403);
        }
        if (!admin_has_permission($conn, $user_id, 'phase3.membership.manage')) {
            $conn->close();
            json_response(['error' => 'Missing permission: phase3.membership.manage'], 403);
        }

        $operation = strtolower(trim((string)($_POST['operation'] ?? '')));
        $targetUserId = intval($_POST['target_user_id'] ?? 0);
        $membershipId = intval($_POST['membership_id'] ?? 0);
        $notes = clean_input($_POST['notes'] ?? '');
        $pauseDays = max(1, min(60, intval($_POST['pause_days'] ?? 7)));
        $graceDays = max(1, min(30, intval($_POST['grace_days'] ?? 3)));
        $upgradePlan = clean_input($_POST['upgrade_plan'] ?? '');
        $proratedAmount = round((float)($_POST['prorated_amount'] ?? 0), 2);

        $allowedOps = ['freeze', 'pause', 'resume', 'grace', 'prorated_upgrade'];
        if (!in_array($operation, $allowedOps, true)) {
            $conn->close();
            json_response(['error' => 'Unsupported membership operation.'], 400);
        }

        if ($membershipId > 0) {
            $membershipStmt = $conn->prepare(" 
                SELECT id, user_id, plan, status, lifecycle_status, end_date, paused_from, paused_until
                FROM memberships
                WHERE id = ?
                LIMIT 1
            ");
            $membershipStmt->bind_param('i', $membershipId);
        } else {
            if ($targetUserId <= 0) {
                $conn->close();
                json_response(['error' => 'Target user is required when membership_id is missing.'], 400);
            }
            $membershipStmt = $conn->prepare(" 
                SELECT id, user_id, plan, status, lifecycle_status, end_date, paused_from, paused_until
                FROM memberships
                WHERE user_id = ?
                  AND status IN ('active', 'paused')
                ORDER BY end_date DESC, id DESC
                LIMIT 1
            ");
            $membershipStmt->bind_param('i', $targetUserId);
        }
        $membershipStmt->execute();
        $membership = $membershipStmt->get_result()->fetch_assoc();
        $membershipStmt->close();

        if (!$membership) {
            $conn->close();
            json_response(['error' => 'Membership record not found.'], 404);
        }

        $membershipId = (int)$membership['id'];
        $targetUserId = (int)$membership['user_id'];
        $oldStatus = (string)($membership['status'] ?? 'active');
        $oldEndDate = (string)($membership['end_date'] ?? date('Y-m-d'));
        $newStatus = $oldStatus;
        $newEndDate = $oldEndDate;
        $eventType = $operation;

        $conn->begin_transaction();
        try {
            if ($operation === 'freeze' || $operation === 'pause') {
                $newStatus = 'paused';
                $pauseUntilDate = date('Y-m-d', strtotime('+' . $pauseDays . ' days'));
                $updateStmt = $conn->prepare(" 
                    UPDATE memberships
                    SET status = 'paused',
                        lifecycle_status = 'paused',
                        paused_from = CURDATE(),
                        paused_until = ?,
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $updateStmt->bind_param('si', $pauseUntilDate, $membershipId);
                $updateStmt->execute();
                $updateStmt->close();

                $userStmt = $conn->prepare("UPDATE users SET membership_status = 'paused' WHERE id = ?");
                $userStmt->bind_param('i', $targetUserId);
                $userStmt->execute();
                $userStmt->close();

                $newEndDate = $oldEndDate;
                create_notification($conn, $targetUserId, 'membership_paused', 'Your membership has been paused by admin.', 'Billing', 'pause_circle', [
                    'membership_id' => $membershipId,
                    'pause_until' => $pauseUntilDate,
                    'link' => 'membership'
                ]);
            } elseif ($operation === 'resume') {
                $pausedFrom = $membership['paused_from'] ?? null;
                $pausedUntil = $membership['paused_until'] ?? null;
                $extensionDays = 0;
                if ($pausedFrom && $pausedUntil) {
                    $fromTs = strtotime($pausedFrom);
                    $untilTs = strtotime($pausedUntil);
                    if ($fromTs && $untilTs && $untilTs > $fromTs) {
                        $extensionDays = (int)round(($untilTs - $fromTs) / 86400);
                    }
                }

                if ($extensionDays > 0) {
                    $extendStmt = $conn->prepare(" 
                        UPDATE memberships
                        SET end_date = DATE_ADD(end_date, INTERVAL ? DAY),
                            status = 'active',
                            lifecycle_status = 'active',
                            paused_from = NULL,
                            paused_until = NULL,
                            updated_at = NOW()
                        WHERE id = ?
                    ");
                    $extendStmt->bind_param('ii', $extensionDays, $membershipId);
                    $extendStmt->execute();
                    $extendStmt->close();
                } else {
                    $resumeStmt = $conn->prepare(" 
                        UPDATE memberships
                        SET status = 'active',
                            lifecycle_status = 'active',
                            paused_from = NULL,
                            paused_until = NULL,
                            updated_at = NOW()
                        WHERE id = ?
                    ");
                    $resumeStmt->bind_param('i', $membershipId);
                    $resumeStmt->execute();
                    $resumeStmt->close();
                }

                $fetchEndStmt = $conn->prepare("SELECT end_date FROM memberships WHERE id = ? LIMIT 1");
                $fetchEndStmt->bind_param('i', $membershipId);
                $fetchEndStmt->execute();
                $row = $fetchEndStmt->get_result()->fetch_assoc();
                $fetchEndStmt->close();
                $newEndDate = $row['end_date'] ?? $oldEndDate;
                $newStatus = 'active';

                $userStmt = $conn->prepare("UPDATE users SET membership_status = 'active' WHERE id = ?");
                $userStmt->bind_param('i', $targetUserId);
                $userStmt->execute();
                $userStmt->close();

                create_notification($conn, $targetUserId, 'membership_resumed', 'Your membership has been resumed by admin.', 'Billing', 'play_circle', [
                    'membership_id' => $membershipId,
                    'link' => 'membership'
                ]);
            } elseif ($operation === 'grace') {
                $extendStmt = $conn->prepare(" 
                    UPDATE memberships
                    SET end_date = DATE_ADD(end_date, INTERVAL ? DAY),
                        grace_days_used = grace_days_used + ?,
                        lifecycle_status = 'grace',
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $extendStmt->bind_param('iii', $graceDays, $graceDays, $membershipId);
                $extendStmt->execute();
                $extendStmt->close();

                $fetchEndStmt = $conn->prepare("SELECT end_date FROM memberships WHERE id = ? LIMIT 1");
                $fetchEndStmt->bind_param('i', $membershipId);
                $fetchEndStmt->execute();
                $row = $fetchEndStmt->get_result()->fetch_assoc();
                $fetchEndStmt->close();
                $newEndDate = $row['end_date'] ?? $oldEndDate;
                $newStatus = $oldStatus;

                create_notification($conn, $targetUserId, 'membership_grace_applied', "Admin applied {$graceDays} grace day(s) to your membership.", 'Billing', 'history', [
                    'membership_id' => $membershipId,
                    'grace_days' => $graceDays,
                    'link' => 'membership'
                ]);
            } else {
                if ($upgradePlan === '') {
                    throw new Exception('Upgrade plan is required for prorated upgrade.');
                }

                $markOldStmt = $conn->prepare(" 
                    UPDATE memberships
                    SET status = 'upgraded',
                        lifecycle_status = 'upgraded',
                        upgraded_to_plan = ?,
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $markOldStmt->bind_param('si', $upgradePlan, $membershipId);
                $markOldStmt->execute();
                $markOldStmt->close();

                $newStartDate = date('Y-m-d');
                $insertStmt = $conn->prepare(" 
                    INSERT INTO memberships (user_id, plan, start_date, end_date, status, lifecycle_status)
                    VALUES (?, ?, ?, ?, 'active', 'active')
                ");
                $insertStmt->bind_param('isss', $targetUserId, $upgradePlan, $newStartDate, $oldEndDate);
                $insertStmt->execute();
                $newMembershipId = (int)$insertStmt->insert_id;
                $insertStmt->close();

                $membershipId = $newMembershipId;
                $newStatus = 'active';
                $newEndDate = $oldEndDate;

                $userStmt = $conn->prepare("UPDATE users SET membership_status = 'active' WHERE id = ?");
                $userStmt->bind_param('i', $targetUserId);
                $userStmt->execute();
                $userStmt->close();

                create_notification($conn, $targetUserId, 'membership_upgraded', "Your membership was upgraded to {$upgradePlan}.", 'Billing', 'upgrade', [
                    'membership_id' => $membershipId,
                    'prorated_amount' => $proratedAmount,
                    'link' => 'membership'
                ]);
            }

            $eventInsertStmt = $conn->prepare(" 
                INSERT INTO membership_lifecycle_events (
                    membership_id, user_id, admin_user_id, event_type,
                    old_status, new_status, old_end_date, new_end_date, notes, amount_delta
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $eventInsertStmt->bind_param(
                'iiissssssd',
                $membershipId,
                $targetUserId,
                $user_id,
                $eventType,
                $oldStatus,
                $newStatus,
                $oldEndDate,
                $newEndDate,
                $notes,
                $proratedAmount
            );
            $eventInsertStmt->execute();
            $eventInsertStmt->close();

            admin_write_audit_log($conn, $user_id, 'phase3.membership.lifecycle', 'membership', $membershipId, [
                'event_type' => $eventType,
                'target_user_id' => $targetUserId,
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'old_end_date' => $oldEndDate,
                'new_end_date' => $newEndDate,
                'upgrade_plan' => $upgradePlan,
                'grace_days' => $graceDays,
                'pause_days' => $pauseDays,
                'prorated_amount' => $proratedAmount,
            ]);

            $conn->commit();
            $conn->close();
            json_response([
                'success' => true,
                'membership_id' => $membershipId,
                'target_user_id' => $targetUserId,
                'operation' => $eventType,
                'new_status' => $newStatus,
                'new_end_date' => $newEndDate,
                'csrf_token' => csrf_generate()
            ]);
        } catch (Exception $e) {
            $conn->rollback();
            $conn->close();
            json_response(['error' => $e->getMessage(), 'csrf_token' => csrf_generate()], 500);
        }
    }

    if ($action === 'admin_save_support_ticket') {
        $conn = getDbConnection();
        ensure_phase3_admin_tables($conn);

        if (!is_user_admin($conn, $user_id)) {
            $conn->close();
            json_response(['error' => 'Permission denied.'], 403);
        }
        if (!admin_has_permission($conn, $user_id, 'phase3.support.manage')) {
            $conn->close();
            json_response(['error' => 'Missing permission: phase3.support.manage'], 403);
        }

        $ticketId = intval($_POST['ticket_id'] ?? 0);
        $requesterUserId = intval($_POST['requester_user_id'] ?? 0);
        $linkedTrainerId = intval($_POST['linked_trainer_id'] ?? 0);
        $subject = clean_input($_POST['subject'] ?? '');
        $description = clean_input($_POST['description'] ?? '');
        $priority = clean_input($_POST['priority'] ?? 'Medium');
        $status = clean_input($_POST['status'] ?? 'Open');
        $resolutionNotes = clean_input($_POST['resolution_notes'] ?? '');

        $allowedPriorities = ['Low', 'Medium', 'High', 'Urgent'];
        $allowedStatuses = ['Open', 'InProgress', 'Resolved', 'Closed'];
        if (!in_array($priority, $allowedPriorities, true)) {
            $priority = 'Medium';
        }
        if (!in_array($status, $allowedStatuses, true)) {
            $status = 'Open';
        }

        if ($ticketId <= 0 && ($requesterUserId <= 0 || $subject === '')) {
            $conn->close();
            json_response(['error' => 'Requester and subject are required for a new ticket.'], 400);
        }

        if ($ticketId > 0) {
            $stmt = $conn->prepare(" 
                UPDATE support_tickets
                SET linked_trainer_id = NULLIF(?, 0),
                    subject = ?,
                    description = ?,
                    priority = ?,
                    status = ?,
                    assigned_admin_id = ?,
                    resolution_notes = ?
                WHERE id = ?
            ");
            $stmt->bind_param('issssisi', $linkedTrainerId, $subject, $description, $priority, $status, $user_id, $resolutionNotes, $ticketId);
            $ok = $stmt->execute();
            $stmt->close();
        } else {
            $stmt = $conn->prepare(" 
                INSERT INTO support_tickets (
                    requester_user_id, linked_trainer_id, subject, description,
                    priority, status, assigned_admin_id, resolution_notes
                ) VALUES (?, NULLIF(?, 0), ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param('iissssis', $requesterUserId, $linkedTrainerId, $subject, $description, $priority, $status, $user_id, $resolutionNotes);
            $ok = $stmt->execute();
            $ticketId = (int)$stmt->insert_id;
            $stmt->close();
        }

        if ($ok && $requesterUserId > 0) {
            create_notification($conn, $requesterUserId, 'support_ticket_update', 'Your support ticket has been updated by admin.', 'Support', 'support_agent', [
                'ticket_id' => $ticketId,
                'status' => $status,
                'link' => 'notifications'
            ]);

            admin_write_audit_log($conn, $user_id, 'phase3.support.ticket.save', 'support_ticket', $ticketId, [
                'requester_user_id' => $requesterUserId,
                'linked_trainer_id' => $linkedTrainerId,
                'priority' => $priority,
                'status' => $status,
            ]);
        }

        $conn->close();
        if (!$ok) {
            json_response(['error' => 'Failed to save support ticket.', 'csrf_token' => csrf_generate()], 500);
        }
        json_response(['success' => true, 'ticket_id' => $ticketId, 'csrf_token' => csrf_generate()]);
    }

    if ($action === 'admin_run_automation_workflows') {
        $conn = getDbConnection();
        ensure_phase3_admin_tables($conn);

        if (!is_user_admin($conn, $user_id)) {
            $conn->close();
            json_response(['error' => 'Permission denied.'], 403);
        }
        if (!admin_has_permission($conn, $user_id, 'phase3.workflow.run')) {
            $conn->close();
            json_response(['error' => 'Missing permission: phase3.workflow.run'], 403);
        }

        $runFailedPayments = normalize_bool_flag($_POST['run_failed_payments'] ?? 1, true);
        $runExpiringPlans = normalize_bool_flag($_POST['run_expiring_plans'] ?? 1, true);
        $runInactiveUsers = normalize_bool_flag($_POST['run_inactive_users'] ?? 1, true);

        $result = [
            'failed_payments_notified' => 0,
            'expiring_memberships_notified' => 0,
            'inactive_users_notified' => 0,
        ];

        $conn->begin_transaction();
        try {
            if ($runFailedPayments) {
                $failedStmt = $conn->query(" 
                    SELECT id, user_id, plan
                    FROM payments
                    WHERE user_id IS NOT NULL
                      AND payment_status IN ('Failed', 'Declined')
                      AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                    ORDER BY created_at DESC
                    LIMIT 50
                ");
                $rows = $failedStmt ? $failedStmt->fetch_all(MYSQLI_ASSOC) : [];
                foreach ($rows as $row) {
                    create_notification($conn, (int)$row['user_id'], 'payment_retry_needed', 'Your recent payment failed. Please retry to keep your plan active.', 'Billing', 'error', [
                        'payment_id' => (int)$row['id'],
                        'plan' => $row['plan'] ?? '',
                        'link' => 'membership'
                    ]);
                    $result['failed_payments_notified']++;
                }
            }

            if ($runExpiringPlans) {
                $expiringStmt = $conn->query(" 
                    SELECT id, user_id, end_date, plan
                    FROM memberships
                    WHERE status IN ('active', 'paused')
                      AND end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
                    ORDER BY end_date ASC
                    LIMIT 100
                ");
                $rows = $expiringStmt ? $expiringStmt->fetch_all(MYSQLI_ASSOC) : [];
                foreach ($rows as $row) {
                    create_notification($conn, (int)$row['user_id'], 'membership_expiring_soon', 'Your membership is expiring soon. Renew early to avoid interruptions.', 'Billing', 'event_upcoming', [
                        'membership_id' => (int)$row['id'],
                        'plan' => $row['plan'] ?? '',
                        'end_date' => $row['end_date'] ?? null,
                        'link' => 'membership'
                    ]);
                    $result['expiring_memberships_notified']++;
                }
            }

            if ($runInactiveUsers) {
                $inactiveStmt = $conn->query(" 
                    SELECT id, fullname
                    FROM users
                    WHERE role = 'customer'
                      AND membership_status = 'active'
                      AND (last_seen IS NULL OR last_seen < DATE_SUB(NOW(), INTERVAL 30 DAY))
                    LIMIT 100
                ");
                $rows = $inactiveStmt ? $inactiveStmt->fetch_all(MYSQLI_ASSOC) : [];
                foreach ($rows as $row) {
                    create_notification($conn, (int)$row['id'], 'inactive_member_followup', 'We miss you at the gym. Book your next session to get back on track!', 'Workouts', 'fitness_center', [
                        'link' => 'booking'
                    ]);
                    $result['inactive_users_notified']++;
                }
            }

            admin_write_audit_log($conn, $user_id, 'phase3.workflow.run', 'automation', null, [
                'flags' => [
                    'failed_payments' => (int)$runFailedPayments,
                    'expiring_plans' => (int)$runExpiringPlans,
                    'inactive_users' => (int)$runInactiveUsers,
                ],
                'result' => $result,
            ]);

            $conn->commit();
            $conn->close();
            json_response(['success' => true, 'result' => $result, 'csrf_token' => csrf_generate()]);
        } catch (Exception $e) {
            $conn->rollback();
            $conn->close();
            json_response(['error' => 'Failed to run automation workflows.', 'csrf_token' => csrf_generate()], 500);
        }
    }

   if ($action === 'update_workout_status') {
    $workout_id = intval($_POST['workout_id'] ?? 0);
    $status = clean_input($_POST['status'] ?? '');

    if ($workout_id <= 0 || !in_array($status, ['completed', 'scheduled'])) {
        json_response(['error' => 'Invalid data provided.'], 400);
    }

    $conn = getDbConnection();
    $stmt = $conn->prepare("UPDATE workouts SET status = ? WHERE id = ? AND user_id = ?");
    $stmt->bind_param('sii', $status, $workout_id, $user_id);
    $ok = $stmt->execute();

    if ($ok) {
        // --- FIXED STREAK CALCULATION ---
        $streak = 0;
        
        // 1. Get unique dates of completed workouts, ordered by newest first
        $streak_q = $conn->prepare("
            SELECT DISTINCT DATE(date) as workout_date 
            FROM workouts 
            WHERE user_id = ? AND status = 'completed' 
            ORDER BY workout_date DESC
        ");
        $streak_q->bind_param('i', $user_id);
        $streak_q->execute();
        $result = $streak_q->get_result();
        $dates = [];
        while ($row = $result->fetch_assoc()) {
            $dates[] = $row['workout_date'];
        }
        $streak_q->close();

        // 2. Calculate consecutive days
        if (count($dates) > 0) {
            $today = new DateTime('today'); // Current time
            $last_workout = new DateTime($dates[0]);
            
            // Check if the latest workout is Today OR Yesterday. 
            // If the latest workout was 2 days ago, streak is broken (0).
            $diff_from_today = $today->diff($last_workout)->days;
            
            // Note: If workout is in future (timezone issue), treat as today for streak purposes
            if ($last_workout > $today) $diff_from_today = 0;

            if ($diff_from_today <= 1) {
                $streak = 1; // Start with 1 for the most recent valid workout
                
                // Loop through the rest of the history
                for ($i = 0; $i < count($dates) - 1; $i++) {
                    $current = new DateTime($dates[$i]);
                    $previous = new DateTime($dates[$i+1]);
                    
                    // The difference between consecutive entries must be exactly 1 day
                    $interval = $current->diff($previous);
                    if ($interval->days == 1) {
                        $streak++;
                    } else {
                        break; // Streak broken
                    }
                }
            } else {
                $streak = 0; // Streak broken because last workout was > 1 day ago
            }
        }
        
        // Return success with the calculated streak
        $conn->close();
        json_response(['success' => true, 'streak' => $streak, 'csrf_token' => csrf_generate()]);
    } else {
        $conn->close();
        json_response(['success' => false, 'error' => 'Failed to update workout status.', 'csrf_token' => csrf_generate()], 500);
    }
}

    if ($action === 'clear_workout_progress') {
        $conn = getDbConnection();

        $conn->query("CREATE TABLE IF NOT EXISTS workout_progress_clears (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            completed_count INT NOT NULL DEFAULT 0,
            streak_before INT NOT NULL DEFAULT 0,
            cleared_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_user_cleared (user_id, cleared_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $count_stmt = $conn->prepare("SELECT COUNT(*) AS completed_count FROM workouts WHERE user_id = ? AND status = 'completed'");
        $count_stmt->bind_param('i', $user_id);
        $count_stmt->execute();
        $completed_count = (int)($count_stmt->get_result()->fetch_assoc()['completed_count'] ?? 0);
        $count_stmt->close();

        $streak_before = 0;
        $streak_q = $conn->prepare("\n            SELECT DISTINCT DATE(date) as workout_date\n            FROM workouts\n            WHERE user_id = ? AND status = 'completed'\n            ORDER BY workout_date DESC\n        ");
        $streak_q->bind_param('i', $user_id);
        $streak_q->execute();
        $result = $streak_q->get_result();
        $dates = [];
        while ($row = $result->fetch_assoc()) {
            $dates[] = $row['workout_date'];
        }
        $streak_q->close();

        if (count($dates) > 0) {
            $today = new DateTime('today');
            $last_workout = new DateTime($dates[0]);
            $diff_from_today = $today->diff($last_workout)->days;
            if ($last_workout > $today) $diff_from_today = 0;

            if ($diff_from_today <= 1) {
                $streak_before = 1;
                for ($i = 0; $i < count($dates) - 1; $i++) {
                    $current = new DateTime($dates[$i]);
                    $previous = new DateTime($dates[$i + 1]);
                    $interval = $current->diff($previous);
                    if ($interval->days == 1) {
                        $streak_before++;
                    } else {
                        break;
                    }
                }
            }
        }

        $conn->begin_transaction();
        try {
            $log_stmt = $conn->prepare("INSERT INTO workout_progress_clears (user_id, completed_count, streak_before) VALUES (?, ?, ?)");
            $log_stmt->bind_param('iii', $user_id, $completed_count, $streak_before);
            $log_stmt->execute();
            $log_stmt->close();

            $reset_stmt = $conn->prepare("UPDATE workouts SET status = 'scheduled' WHERE user_id = ? AND status = 'completed'");
            $reset_stmt->bind_param('i', $user_id);
            $reset_stmt->execute();
            $reset_stmt->close();

            $conn->commit();
            $conn->close();

            json_response([
                'success' => true,
                'completed_count' => $completed_count,
                'streak_before' => $streak_before,
                'cleared_at' => date('c'),
                'csrf_token' => csrf_generate()
            ]);
        } catch (Exception $e) {
            $conn->rollback();
            $conn->close();
            error_log('clear_workout_progress error: ' . $e->getMessage());
            json_response(['error' => 'Failed to clear workout progress.', 'csrf_token' => csrf_generate()], 500);
        }
    }

    if ($action === 'clear_workouts_bulk') {
        $rawIds = $_POST['workout_ids'] ?? '[]';
        $decoded = json_decode($rawIds, true);
        if (!is_array($decoded)) {
            json_response(['error' => 'Invalid workout IDs payload.', 'csrf_token' => csrf_generate()], 400);
        }

        $workoutIds = array_values(array_unique(array_filter(array_map('intval', $decoded), function ($id) {
            return $id > 0;
        })));

        if (empty($workoutIds)) {
            json_response(['success' => true, 'deleted_count' => 0, 'csrf_token' => csrf_generate()]);
        }

        $idList = implode(',', $workoutIds);
        $conn = getDbConnection();
        $stmt = $conn->prepare("DELETE FROM workouts WHERE user_id = ? AND id IN ({$idList})");
        $stmt->bind_param('i', $user_id);
        $ok = $stmt->execute();
        $deleted = $stmt->affected_rows;
        $stmt->close();
        $conn->close();

        if ($ok) {
            json_response(['success' => true, 'deleted_count' => $deleted, 'csrf_token' => csrf_generate()]);
        }

        json_response(['error' => 'Failed to clear workouts.', 'csrf_token' => csrf_generate()], 500);
    }

    if ($action === 'add_workout') {
        $title = clean_input($_POST['title'] ?? '');
        $dateInput = clean_input($_POST['date'] ?? '');
        $time = clean_input($_POST['time'] ?? '');
        $type = clean_input($_POST['type'] ?? 'Other');
        $recurring = clean_input($_POST['recurring'] ?? 'none');
        $timezone = clean_input($_POST['timezone'] ?? 'UTC'); // Default to UTC if not provided

        if (!$title || !$dateInput || !$time) {
            json_response(['error' => 'Missing required fields for workout.'], 400);
        }

        // Create a DateTime object in the user's timezone to ensure the date is correct
        try {
            $userDateTime = new DateTime($dateInput, new DateTimeZone($timezone));
            $date = $userDateTime->format('Y-m-d'); // Format to YYYY-MM-DD for the database
        } catch (Exception $e) {
            // Handle invalid timezone string
            json_response(['error' => 'Invalid timezone provided.'], 400);
        }

        $conn = getDbConnection();
        $status = 'scheduled'; // Use lowercase for consistency
        $stmt = $conn->prepare("INSERT INTO workouts (user_id, title, date, time, type, recurring, status) VALUES (?, ?, ?, ?, ?, ?, ?)"); // FIX: Correctly include the 'recurring' column in the INSERT statement.
        $stmt->bind_param('issssss', $user_id, $title, $date, $time, $type, $recurring, $status);
        $ok = $stmt->execute();

        $insert_id = $stmt->insert_id;
        $stmt->close();
        $conn->close();

        if ($ok) {
            // Return the full workout object so the frontend can add it to the list
            $new_workout_obj = [
                'id' => $insert_id,
                'title' => $title,
                'date' => $date,
                'time' => $time,
                'type' => $type,
                'recurring' => $recurring,
                'status' => $status,
                'user_id' => $user_id
            ];
            json_response(['success' => true, 'workout' => $new_workout_obj, 'csrf_token' => csrf_generate()]);
        } else {
            json_response(['error' => 'Failed to add workout.', 'csrf_token' => csrf_generate()], 500);
        }
    }
    if ($action === 'book_appointment') {
        $conn = getDbConnection();
        $user_q = $conn->prepare("SELECT membership_status FROM users WHERE id = ?");
        $user_q->bind_param('i', $user_id);
        $user_q->execute();
        $user_status = $user_q->get_result()->fetch_assoc();
        $user_q->close();

        if (!$user_status || $user_status['membership_status'] !== 'active') {
            $conn->close();
            json_response([
                'error' => 'Booking appointments is a member-only feature. Please purchase a membership.',
                'redirect' => 'membership'
            ], 403);
        }

        $date = clean_input($_POST['date'] ?? '');
        $time = clean_input($_POST['time'] ?? '');
        $notes = clean_input($_POST['notes'] ?? '');
        $payment_method = clean_input($_POST['payment_method'] ?? '');
        $payment_reference = clean_input($_POST['payment_reference'] ?? '');
        // --- FIX: Use the dynamic amount and gcash_name sent from the client ---
        $amount = floatval($_POST['amount'] ?? 0);
        $gcash_name = clean_input($_POST['gcash_name'] ?? ''); // This was missing
        $package = clean_input($_POST['package'] ?? 'single');
        $service_type = clean_input($_POST['service_type'] ?? 'Coaching Session'); // This was missing

        // FIX: Add validation for all required fields
        if (empty($_POST['trainer_id']) || !$date || !$time || !$payment_reference || $amount <= 0 || !$gcash_name || !$service_type) {
            json_response(['error' => 'Missing required fields for booking.'], 400);
        }
        $trainer_id = intval($_POST['trainer_id']);


        try {
            $conn->begin_transaction();
            // 1. Create the booking record first to get a booking_id
            $workout_title = $service_type;
            $workout_status = 'Pending';
            $stmt_booking = $conn->prepare("INSERT INTO bookings (user_id, title, date, time, status, notes, trainer_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt_booking->bind_param('isssssi', $user_id, $workout_title, $date, $time, $workout_status, $notes, $trainer_id);
            if (!$stmt_booking->execute()) throw new Exception($stmt_booking->error);
            $booking_id = $stmt_booking->insert_id; // Get the new booking ID
            $stmt_booking->close();

            // 2. Record the payment and link it to the booking
            $payment_status = 'Pending Confirmation';
            $plan = $service_type . ' (' . $package . ')'; // More descriptive plan name
            $stmt_pay = $conn->prepare("INSERT INTO payments (user_id, plan, amount, payment_method, payment_status, reference_no, gcash_name, booking_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt_pay->bind_param('isdssssi', $user_id, $plan, $amount, $payment_method, $payment_status, $payment_reference, $gcash_name, $booking_id);
            if (!$stmt_pay->execute()) throw new Exception($stmt_pay->error);
            $stmt_pay->close();

            // 3. Notify admin
            $user_info_q = $conn->query("SELECT fullname FROM users WHERE id = $user_id");
            $user_info = $user_info_q->fetch_assoc();
            $user_fullname = $user_info['fullname'] ?? "User ID: $user_id";
            $admin_id = 1; // Assuming admin ID is 1 for notifications
            $notif_msg = "New booking from '{$user_fullname}' for {$service_type} on {$date}. Payment requires confirmation.";
            create_notification($conn, $admin_id, 'new_booking', $notif_msg, 'Bookings', 'book_online', ['user_id' => $user_id, 'service' => $service_type]);

            // --- IMPROVEMENT: Notify the CUSTOMER with a richer data payload ---
            $customer_notif_msg = "Your booking request for '{$service_type}' on {$date} at {$time} has been received and is awaiting confirmation.";

            // Fetch trainer name for the notification
            $trainer_name_q = $conn->query("SELECT name FROM trainers WHERE id = $trainer_id");
            $trainer_name = $trainer_name_q->fetch_assoc()['name'] ?? 'N/A';

            $customer_notif_data = [
                'type' => 'booking', // Use the 'booking' type for the modal
                'title' => 'Booking Request Received',
                'subtitle' => 'Awaiting Confirmation',
                'service' => $service_type,
                'trainer_name' => $trainer_name,
                'date' => $date,
                'time' => $time,
                'status' => 'Pending',
                'link' => 'schedule'
            ];
            create_notification($conn, $user_id, 'booking_received', $customer_notif_msg, 'Bookings', 'pending_actions', $customer_notif_data);

            // --- NEW: Send email confirmation to customer ---
            $user_details_q = $conn->prepare("SELECT fullname, email FROM users WHERE id = ?");
            $user_details_q->bind_param('i', $user_id);
            $user_details_q->execute();
            $user_details = $user_details_q->get_result()->fetch_assoc();
            $user_details_q->close();

            if ($user_details) {
                $email_subject = "Your VersoGym Booking Request is Received";
                $email_body = get_booking_confirmation_template($user_details['fullname'], $service_type, $trainer_name, $date, $time);
                $email_html = get_email_base_template($email_subject, $email_body);
                send_email($user_details['email'], $user_details['fullname'], $email_subject, $email_html);
            }
            // --- END NEW ---

            $conn->commit();
            json_response(['success' => true, 'csrf_token' => csrf_generate()]);
        } catch (Exception $e) {
            $conn->rollback();
            error_log("Booking Error: " . $e->getMessage());
            json_response(['error' => 'Database error during booking.', 'csrf_token' => csrf_generate()], 500);
        } finally {
            if ($conn->thread_id)
                $conn->close();
        }
    }

    if ($action === 'manage_buddy') {
        $other_user_id = intval($_POST['other_user_id'] ?? 0);
        $buddy_action = clean_input($_POST['buddy_action'] ?? ''); // 'request', 'accept', 'decline', 'remove'

        if ($other_user_id <= 0 || $other_user_id === $user_id || !in_array($buddy_action, ['request', 'accept', 'decline', 'remove'])) {
            json_response(['error' => 'Invalid parameters for buddy action.', 'csrf_token' => csrf_generate()], 400);
        }

        // To keep the primary key consistent, always store the smaller ID first.
        $user_one = min($user_id, $other_user_id);
        $user_two = max($user_id, $other_user_id);

        $conn = getDbConnection();

        if ($buddy_action === 'request') {
            $stmt = $conn->prepare("INSERT INTO buddies (user_one_id, user_two_id, status, action_user_id) VALUES (?, ?, 'pending', ?) ON DUPLICATE KEY UPDATE status='pending', action_user_id=VALUES(action_user_id)");
            $stmt->bind_param('iii', $user_one, $user_two, $user_id);
        } elseif ($buddy_action === 'accept') {
            // Only the recipient of the request can accept it.
            $stmt = $conn->prepare("UPDATE buddies SET status = 'accepted', action_user_id = ? WHERE (user_one_id = ? AND user_two_id = ?) AND status = 'pending' AND action_user_id != ?");
            $stmt->bind_param('iiii', $user_id, $user_one, $user_two, $user_id);
        } elseif ($buddy_action === 'decline' || $buddy_action === 'remove') {
            $stmt = $conn->prepare("DELETE FROM buddies WHERE (user_one_id = ? AND user_two_id = ?)");
            $stmt->bind_param('ii', $user_one, $user_two);
        } else {
            $conn->close();
            json_response(['error' => 'Invalid buddy action.'], 400);
        }

        $ok = $stmt->execute();
        $stmt->close();

        // Notify the other user
        if ($ok && ($buddy_action === 'request' || $buddy_action === 'accept')) {
            $current_user_info = $conn->query("SELECT fullname FROM users WHERE id = $user_id")->fetch_assoc();
            $current_user_name = $current_user_info['fullname'] ?? 'A user';

            $recipient_id = $other_user_id; // Default recipient is the other user

            // If accepting, we need to find who sent the original request to notify them.
            if ($buddy_action === 'accept') {
                $req_q = $conn->prepare("SELECT action_user_id FROM buddies WHERE user_one_id = ? AND user_two_id = ?");
                $req_q->bind_param('ii', $user_one, $user_two);
                $req_q->execute();
                $original_requester = $req_q->get_result()->fetch_assoc();
                if ($original_requester) {
                    $recipient_id = $original_requester['action_user_id'];
                }
            }

            $notif_msg = $buddy_action === 'request'
                ? "{$current_user_name} sent you a buddy request."
                : "{$current_user_name} accepted your buddy request.";
            create_notification($conn, $recipient_id, 'buddy_request', $notif_msg, 'Social', 'group_add', ['from_user_id' => $user_id, 'link' => 'buddies']);
        }
        $conn->close();
        json_response(['success' => (bool)$ok, 'status' => $buddy_action . 'ed', 'csrf_token' => csrf_generate()]);
    }

    if ($action === 'post_feed') {
        // Accept content (optional if image or link provided), optional uploaded file 'image_file', optional 'link'
        $conn = getDbConnection();
        $user_q = $conn->query("SELECT membership_status FROM users WHERE id = $user_id");
        $user_status = $user_q->fetch_assoc();
        if ($user_status['membership_status'] !== 'active') {
            $conn->close();
            json_response(['error' => 'Posting to the feed is a member-only feature.'], 403);
        }
        $conn = getDbConnection();
        $user_q = $conn->query("SELECT membership_status FROM users WHERE id = $user_id");
        $user_status = $user_q->fetch_assoc();
        if ($user_status['membership_status'] !== 'active') {
            $conn->close();
            json_response(['error' => 'Posting to the feed is a member-only feature.'], 403);
        }

        $content = trim($_POST['content'] ?? '');
        $link = trim($_POST['link'] ?? '');
        $imagePath = null;
        // NEW: Get visibility from the form
        $visibility = $_POST['visibility'] ?? 'community';
        if (!in_array($visibility, ['community', 'buddies', 'me'])) {
            $visibility = 'community'; // Default to community if invalid value is sent
        }

        // Handle image upload (image_file)
        if (isset($_FILES['image_file']) && isset($_FILES['image_file']['tmp_name']) && is_uploaded_file($_FILES['image_file']['tmp_name'])) {
            $file = $_FILES['image_file'];

            // Comprehensive validation
            if ($file['error'] !== UPLOAD_ERR_OK) {
                json_response(['error' => get_upload_error_message($file['error'])], 400);
            }

            // File size validation (3MB)
            define('MAX_IMAGE_BYTES', 3 * 1024 * 1024);
            if ($file['size'] > MAX_IMAGE_BYTES) {
                json_response(['error' => 'Image file is too large. Maximum size is 3MB.'], 400);
            }

            // File type and dimension validation
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            $allowed_mimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
            if (!isset($allowed_mimes[$mime])) {
                json_response(['error' => 'Unsupported image type. Please use JPG, PNG, GIF, or WEBP.'], 400);
            }

            // Check image dimensions
            $image_info = getimagesize($file['tmp_name']);
            if ($image_info === false) {
                json_response(['error' => 'The uploaded file is not a valid image.'], 400);
            }
            list($width, $height) = $image_info;
            define('MAX_IMAGE_DIMENSION', 4096);
            if ($width > MAX_IMAGE_DIMENSION || $height > MAX_IMAGE_DIMENSION) {
                json_response(['error' => 'Image dimensions are too large. Maximum is 4096x4096 pixels.'], 400);
            }

            // Securely save the file
            $ext = $allowed_mimes[$mime];
            $upload_dir = __DIR__ . '/uploads/feed_images/';
            if (!is_dir($upload_dir)) {
                if (!mkdir($upload_dir, 0775, true)) {
                    json_response(['error' => 'Server error: Could not create upload directory.'], 500);
                }
            }
            $filename = uniqid('feed_', true) . '.' . $ext;
            $dest = $upload_dir . $filename;

            if (move_uploaded_file($file['tmp_name'], $dest)) {
                // Store web-accessible relative path
                $imagePath = 'uploads/feed_images/' . $filename;
            } else {
                json_response(['error' => 'Failed to save uploaded image due to a server error.'], 500);
            }
        }

        // require at least some content, link or image
        if ($content === '' && $imagePath === null && $link === '') {
            $conn->close();
            json_response(['error' => 'Post content required.'], 400);
        }

        // If a link is provided, append it to the content (DB doesn't have a link column)
        if ($link !== '') {
            $content = $content . ($content !== '' ? "\n\n" : '') . $link;
        }

        $content_clean = clean_input($content);
        $image_clean = $imagePath ? clean_input($imagePath) : null;

       $stmt = $conn->prepare("INSERT INTO feed_posts (user_id, content, image, visibility) VALUES (?, ?, ?, ?)");
        $stmt->bind_param('isss', $user_id, $content_clean, $image_clean, $visibility);
        $ok = $stmt->execute();
        $insert_id = $stmt->insert_id;
        $stmt->close();

        // NEW CODE (Fixed)
if ($ok) {
    // --- FIX: Added f.visibility to the SELECT list ---
    $post_q = $conn->prepare("
        SELECT f.id, f.content, f.image, f.visibility, f.created_at, u.fullname as author_name, u.picture as author_avatar
        FROM feed_posts f
        JOIN users u ON f.user_id = u.id
        WHERE f.id = ?
    ");
            $post_q->bind_param('i', $insert_id);
            $post_q->execute();
            $post = $post_q->get_result()->fetch_assoc();
            $post_q->close();

            if (!$post) {
                throw new Exception("Failed to retrieve the new post after creation.");
            }

            // --- START NEW NOTIFICATION LOGIC ---
            if ($visibility === 'community' || $visibility === 'buddies') {
                // 1. Get current user's name
                $me_q = $conn->query("SELECT fullname FROM users WHERE id = $user_id");
                $my_name = $me_q->fetch_assoc()['fullname'] ?? 'A buddy';

                // 2. Get all accepted buddies
                $buddies_q = $conn->prepare("
                    SELECT user_two_id as buddy_id FROM buddies WHERE user_one_id = ? AND status = 'accepted'
                    UNION
                    SELECT user_one_id as buddy_id FROM buddies WHERE user_two_id = ? AND status = 'accepted'
                ");
                $buddies_q->bind_param('ii', $user_id, $user_id);
                $buddies_q->execute();
                $buddies_result = $buddies_q->get_result();

                // 3. Send notification to each buddy
                while ($row = $buddies_result->fetch_assoc()) {
                    $buddy_id = $row['buddy_id'];
                    $notif_msg = "Your buddy {$my_name} posted in the feed.";
                    $notif_data = ['post_id' => $insert_id, 'author_id' => $user_id, 'link' => 'feeds'];
                    
                    // Helper function usage (assuming create_notification is defined in shared_functions.php or api.php)
                    create_notification($conn, $buddy_id, 'new_feed_post', $notif_msg, 'Social', 'feed', $notif_data);
                }
                $buddies_q->close();
            }
            // --- END NEW NOTIFICATION LOGIC ---

            // Notify admin (Keep existing admin notification)
            $admin_notif_msg = "New feed post by {$post['author_name']}."; // FIX: Use the fetched post data
            notify_all_admins($conn, 'new_post', $admin_notif_msg, 'Social', 'dynamic_feed', ['post_id' => $insert_id, 'link' => 'feed']);
            
            $conn->close();
            json_response(['success' => true, 'post' => $post, 'csrf_token' => csrf_generate()]);
        } else {
            throw new Exception("Failed to insert the new post into the database.");
        }
    }

 if ($action === 'delete_feed_post') {
        $post_id = intval($_POST['post_id'] ?? 0);
        if ($post_id <= 0) {
            json_response(['error' => 'Invalid post ID.'], 400);
        }

        $conn = getDbConnection();

        // First, get the image path and verify ownership before deleting
        $stmt_get = $conn->prepare("SELECT image, user_id FROM feed_posts WHERE id = ?");
        $stmt_get->bind_param('i', $post_id);
        $stmt_get->execute();
        $post = $stmt_get->get_result()->fetch_assoc();
        $stmt_get->close();

        if (!$post || $post['user_id'] != $user_id) {
            $conn->close();
            json_response(['error' => 'You do not have permission to delete this post.'], 403);
        }

        // Now, delete the post from the database
        $stmt_del = $conn->prepare("DELETE FROM feed_posts WHERE id = ? AND user_id = ?");
        $stmt_del->bind_param('ii', $post_id, $user_id);
        $ok = $stmt_del->execute();
        $stmt_del->close();

        if ($ok && !empty($post['image']) && file_exists(__DIR__ . '/' . $post['image'])) {
            @unlink(__DIR__ . '/' . $post['image']);
        }
        $conn->close();
        json_response(['success' => (bool)$ok, 'csrf_token' => csrf_generate()]);
    }

    if ($action === 'like_post') {
        $post_id = intval($_POST['post_id'] ?? 0);
        if ($post_id <= 0) {
            json_response(['error' => 'Invalid post ID.'], 400);
        }

        $conn = getDbConnection();
        // Membership check
        $user_q = $conn->query("SELECT membership_status FROM users WHERE id = $user_id");
        $user_status = $user_q->fetch_assoc();
        if ($user_status['membership_status'] !== 'active') {
            $conn->close();
            json_response(['error' => 'Liking posts is a member-only feature.'], 403);
        }

        // Check if the user has already liked the post
        $like_check_stmt = $conn->prepare("SELECT id FROM feed_post_likes WHERE user_id = ? AND post_id = ?");
        $like_check_stmt->bind_param('ii', $user_id, $post_id);
        $like_check_stmt->execute();
        $existing_like = $like_check_stmt->get_result()->fetch_assoc();
        $like_check_stmt->close();

        $liked = false;

        if ($existing_like) {
            // User has liked it, so unlike it (delete the row)
            $unlike_stmt = $conn->prepare("DELETE FROM feed_post_likes WHERE id = ?");
            $unlike_stmt->bind_param('i', $existing_like['id']);
            $unlike_stmt->execute();
            $unlike_stmt->close();
            $liked = false;
        } else {
            // User has not liked it, so like it (insert a row)
            $like_stmt = $conn->prepare("INSERT INTO feed_post_likes (user_id, post_id) VALUES (?, ?)");
            $like_stmt->bind_param('ii', $user_id, $post_id);
            $like_stmt->execute();
            $like_stmt->close();

            // --- NEW: Notify post author about the like ---
            // 1. Get the post author's ID
            $post_author_q = $conn->prepare("SELECT user_id FROM feed_posts WHERE id = ?");
            $post_author_q->bind_param('i', $post_id);
            $post_author_q->execute();
            $post_author_id = $post_author_q->get_result()->fetch_assoc()['user_id'] ?? 0;
            $post_author_q->close();

            // 2. Don't send a notification if a user likes their own post
            if ($post_author_id > 0 && $post_author_id != $user_id) {
                // 3. Get the liker's name
                $liker_q = $conn->prepare("SELECT fullname FROM users WHERE id = ?");
                $liker_q->bind_param('i', $user_id);
                $liker_q->execute();
                $liker_name = $liker_q->get_result()->fetch_assoc()['fullname'] ?? 'Someone';
                $liker_q->close();

                create_notification($conn, $post_author_id, 'post_like', "{$liker_name} liked your post.", 'Social', 'favorite', ['post_id' => $post_id, 'liker_id' => $user_id, 'link' => 'feeds']);
            }
            $liked = true;
        }

        // Get the new like count
        $count_stmt = $conn->prepare("SELECT COUNT(*) as count FROM feed_post_likes WHERE post_id = ?");
        $count_stmt->bind_param('i', $post_id);
        $count_stmt->execute();
        $new_like_count = $count_stmt->get_result()->fetch_assoc()['count'] ?? 0;
        $count_stmt->close();

        $conn->close();
        json_response(['success' => true, 'liked' => $liked, 'like_count' => $new_like_count, 'csrf_token' => csrf_generate()]);
    }

    if ($action === 'comment_on_post') {
        $post_id = intval($_POST['post_id'] ?? 0);
        $comment_text = clean_input($_POST['comment'] ?? '');

        if ($post_id <= 0 || empty($comment_text)) {
            json_response(['error' => 'Invalid comment data.'], 400);
        }

        $conn = getDbConnection();
        // Membership check
        $user_q = $conn->query("SELECT membership_status FROM users WHERE id = $user_id");
        $user_status = $user_q->fetch_assoc();
        if ($user_status['membership_status'] !== 'active') {
            $conn->close();
            json_response(['error' => 'Commenting is a member-only feature.'], 403);
        }

        // Insert the comment into the new `feed_comments` table.
        $stmt = $conn->prepare("INSERT INTO feed_comments (post_id, user_id, comment) VALUES (?, ?, ?)");
        $stmt->bind_param('iis', $post_id, $user_id, $comment_text);
        $ok = $stmt->execute();
        $comment_id = $stmt->insert_id;
        $stmt->close();

        // --- NEW: Notify post author about the comment ---
        $comment_data = null;
        if ($ok) {
            // Fetch the newly created comment to return to the frontend
            $comment_q = $conn->prepare("
                SELECT c.id, c.comment AS content, c.created_at, u.fullname AS author, u.picture AS avatar
                FROM feed_comments c
                JOIN users u ON c.user_id = u.id
                WHERE c.id = ?
            ");
            $comment_q->bind_param('i', $comment_id);
            $comment_q->execute();
            $comment_data = $comment_q->get_result()->fetch_assoc();
            $comment_q->close();

            $post_author_q = $conn->prepare("SELECT user_id FROM feed_posts WHERE id = ?");
            $post_author_q->bind_param('i', $post_id);
            $post_author_q->execute();
            $post_author_id = $post_author_q->get_result()->fetch_assoc()['user_id'] ?? 0;
            $post_author_q->close();

            if ($post_author_id > 0 && $post_author_id != $user_id) {
                $commenter_name = $comment_data['author'] ?? 'Someone';
                $notif_msg = "{$commenter_name} commented on your post.";
                create_notification($conn, $post_author_id, 'post_comment', $notif_msg, 'Social', 'comment', ['post_id' => $post_id, 'commenter_id' => $user_id, 'link' => 'feeds']);
            }
        }

        $conn->close();
        json_response(['success' => $ok, 'comment' => $comment_data, 'csrf_token' => csrf_generate()]);
    }

    // --- ADMIN ACTIONS ---
    if ($action === 'admin_delete_feed_post') {
        $conn = getDbConnection();
        // Role check
        $user_q = $conn->query("SELECT role FROM users WHERE id = $user_id");
        $user_role = $user_q->fetch_assoc()['role'] ?? 'customer';
        if ($user_role !== 'admin') {
            $conn->close();
            json_response(['error' => 'You do not have permission to perform this action.'], 403);
        }

        $post_id = intval($_POST['post_id'] ?? 0);
        if ($post_id <= 0) {
            $conn->close();
            json_response(['error' => 'Invalid post ID.'], 400);
        }

        // First, get the image path to delete the file
        $stmt_get = $conn->prepare("SELECT image FROM feed_posts WHERE id = ?");
        $stmt_get->bind_param('i', $post_id);
        $stmt_get->execute();
        $post = $stmt_get->get_result()->fetch_assoc();
        $stmt_get->close();

        // Now, delete the post from the database
        $stmt_del = $conn->prepare("DELETE FROM feed_posts WHERE id = ?");
        $stmt_del->bind_param('i', $post_id);
        $ok = $stmt_del->execute();
        $stmt_del->close();

        // If DB deletion was successful, delete the image file
        if ($ok && $post && !empty($post['image'])) {
            $image_path = __DIR__ . '/' . $post['image'];
            if (file_exists($image_path)) {
                @unlink($image_path);
            }
        }
        $conn->close();
        json_response(['success' => (bool)$ok, 'csrf_token' => csrf_generate()]);
    }

    // NEW: Action to submit a rating for a trainer after a session
    if ($action === 'submit_trainer_rating') {
        $booking_id = intval($_POST['booking_id'] ?? 0);
        $trainer_id = intval($_POST['trainer_id'] ?? 0);
        $rating = intval($_POST['rating'] ?? 0);
        $feedback = clean_input($_POST['feedback'] ?? '');

        if ($booking_id <= 0 || $trainer_id <= 0 || $rating < 1 || $rating > 5) {
            json_response(['error' => 'Invalid rating data provided.'], 400);
        }

        $conn = getDbConnection();
        // Insert the rating, ON DUPLICATE KEY UPDATE allows user to change their rating
        $stmt = $conn->prepare("
            INSERT INTO trainer_ratings (booking_id, trainer_id, user_id, rating, feedback) 
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE rating = VALUES(rating), feedback = VALUES(feedback)
        ");
        $stmt->bind_param('iiiis', $booking_id, $trainer_id, $user_id, $rating, $feedback);
        $ok = $stmt->execute();
        $stmt->close();
        $conn->close();

        json_response(['success' => (bool)$ok, 'csrf_token' => csrf_generate()]);
    }
    if ($action === 'admin_edit_feed_post') {
        $conn = getDbConnection();
        $user_q = $conn->query("SELECT role FROM users WHERE id = $user_id");
        $user_role = $user_q->fetch_assoc()['role'] ?? 'customer';
        if ($user_role !== 'admin') {
            $conn->close();
            json_response(['error' => 'You do not have permission to perform this action.'], 403);
        }

        $post_id = intval($_POST['post_id'] ?? 0);
        $content = clean_input($_POST['content'] ?? '');

        $stmt = $conn->prepare("UPDATE feed_posts SET content = ? WHERE id = ?");
        $stmt->bind_param('si', $content, $post_id);
        $ok = $stmt->execute();
        $stmt->close();
        $conn->close();
        json_response(['success' => (bool)$ok, 'content' => $content, 'csrf_token' => csrf_generate()]);
    }

    if ($action === 'send_message') {
        $to_user = intval($_POST['to_user_id'] ?? 0); // FIX: Use 'to_user_id'
        $message = clean_input($_POST['message'] ?? ''); // FIX: 'message' is correct

        if ($to_user <= 0 || !$message) {
            json_response(['error' => 'Invalid message payload.'], 400);
        }

        $conn = getDbConnection();
        // Check if the recipient has blocked the sender
        $block_check_stmt = $conn->prepare("SELECT 1 FROM chat_blocks WHERE blocker_id = ? AND blocked_id = ?");
        $block_check_stmt->bind_param('ii', $to_user, $user_id);
        $block_check_stmt->execute();
        if ($block_check_stmt->get_result()->fetch_assoc()) {
            $block_check_stmt->close();
            $conn->close();
            json_response(['error' => 'You cannot send a message to this user.'], 403);
        }
        $block_check_stmt->close();

        $stmt = $conn->prepare("INSERT INTO chat_messages (from_user_id, to_user_id, message) VALUES (?, ?, ?)");
        $stmt->bind_param('iis', $user_id, $to_user, $message);
        $ok = $stmt->execute();
        $insert_id = $stmt->insert_id;
        $stmt->close();

        // --- NEW: Create a notification for the recipient ---
        if ($ok) {
            // 1. Get sender's name for the notification message
            $sender_q = $conn->prepare("SELECT fullname FROM users WHERE id = ?");
            $sender_q->bind_param('i', $user_id);
            $sender_q->execute();
            $sender_name = $sender_q->get_result()->fetch_assoc()['fullname'] ?? 'Someone';
            $sender_q->close();

            // 2. Create the notification for the recipient ($to_user)
            $notif_msg = "You have a new message from {$sender_name}.";
            $notif_data = ['from_user_id' => $user_id, 'link' => 'chat']; // Data to help frontend navigate
            create_notification($conn, $to_user, 'new_message', $notif_msg, 'Social', 'chat', $notif_data);

            // --- NEW: Notify customer if an admin messages them ---
            // 1. Check if the sender is an admin
            $sender_role_q = $conn->prepare("SELECT role FROM users WHERE id = ?");
            $sender_role_q->bind_param('i', $user_id);
            $sender_role_q->execute();
            $sender_role = $sender_role_q->get_result()->fetch_assoc()['role'] ?? 'customer';
            $sender_role_q->close();

            // 2. If sender is admin, create a specific notification for the customer
            if ($sender_role === 'admin') {
                $customer_notif_msg = "An admin has sent you a new message.";
                $customer_notif_data = [
                    'title' => 'New Message from Admin',
                    'subtitle' => "From: {$sender_name}",
                    'message_preview' => substr($message, 0, 100) . '...',
                    'link' => 'chat' // Link to the chat section in the customer dash
                ];
                create_notification($conn, $to_user, 'admin_message', $customer_notif_msg, 'Support', 'support_agent', $customer_notif_data);
            }
        }

        if ($ok) {
            $stmt2 = $conn->prepare("SELECT m.id, m.from_user_id, m.to_user_id, m.message, m.created_at, m.is_read, u.fullname AS from_name, u.picture AS from_avatar FROM chat_messages m JOIN users u ON m.from_user_id = u.id WHERE m.id = ?");
            $stmt2->bind_param('i', $insert_id);
            $stmt2->execute();
            $msg = $stmt2->get_result()->fetch_assoc();
            $stmt2->close();
        } else {
            $conn->close();
            json_response(['error' => 'Failed to send message.', 'csrf_token' => csrf_generate()], 500);
        }
        $conn->close();
        json_response(['success' => true, 'message' => $msg, 'csrf_token' => csrf_generate()]);
    }

    if ($action === 'mark_chat_read') {
        $from_user_id = intval($_POST['from_user_id'] ?? 0); // The user whose messages we are reading
        $current_user_id = intval($user_id);
        if ($from_user_id <= 0) {
            json_response(['error' => 'Invalid user.'], 400);
        }

        $conn = getDbConnection();
        // Mark all messages from the other user to me as read
        $stmt = $conn->prepare("UPDATE chat_messages SET is_read = 1 WHERE from_user_id = ? AND to_user_id = ? AND is_read = 0");
        $stmt->bind_param('ii', $from_user_id, $current_user_id);
        $ok = $stmt->execute();
        $stmt->close();
        $conn->close();
        json_response(['success' => (bool)$ok, 'csrf_token' => csrf_generate()]);
    }

    // --- NEW: Handle user typing event ---
    if ($action === 'user_typing') {
        $to_user_id = intval($_POST['to_user_id'] ?? 0);
        if ($to_user_id > 0) {
            // Use a simple file-based approach for temporary status.
            // This is a lightweight way to communicate between the POST request and the long-lived SSE GET request.
            $typing_file_path = sys_get_temp_dir() . '/typing_status_' . $to_user_id . '.json';
            $typing_status = [
                'from_user_id' => $user_id,
                'timestamp' => time()
            ];
            file_put_contents($typing_file_path, json_encode($typing_status));
        }
        json_response(['success' => true, 'csrf_token' => csrf_generate()]);
    }
    if ($action === 'toggle_block_user') {
        $blocked_user_id = intval($_POST['blocked_user_id'] ?? 0);
        if ($blocked_user_id <= 0 || $blocked_user_id === $user_id) {
            json_response(['error' => 'Invalid user to block.'], 400);
        }

        $conn = getDbConnection();
        // Check if block already exists
        $check_stmt = $conn->prepare("SELECT 1 FROM chat_blocks WHERE blocker_id = ? AND blocked_id = ?");
        $check_stmt->bind_param('ii', $user_id, $blocked_user_id);
        $check_stmt->execute();
        $exists = $check_stmt->get_result()->fetch_assoc();
        $check_stmt->close();

        if ($exists) {
            // Unblock the user
            $stmt = $conn->prepare("DELETE FROM chat_blocks WHERE blocker_id = ? AND blocked_id = ?");
            $stmt->bind_param('ii', $user_id, $blocked_user_id);
            $ok = $stmt->execute();
            $stmt->close();
            json_response(['success' => (bool)$ok, 'status' => 'unblocked', 'csrf_token' => csrf_generate()]);
        } else {
            // Block the user
            $stmt = $conn->prepare("INSERT INTO chat_blocks (blocker_id, blocked_id) VALUES (?, ?)");
            $stmt->bind_param('ii', $user_id, $blocked_user_id);
            $ok = $stmt->execute();
            $stmt->close();
            json_response(['success' => (bool)$ok, 'status' => 'blocked', 'csrf_token' => csrf_generate()]);
        }
    }

    if ($action === 'mark_notification') {
        $nid = intval($_POST['notification_id'] ?? 0);
        $is_read = isset($_POST['is_read']) ? intval($_POST['is_read']) : 1;
        if ($nid <= 0) json_response(['error' => 'Invalid notification id.'], 400);

        $conn = getDbConnection();
        $stmt = $conn->prepare("UPDATE notifications SET is_read = ? WHERE id = ? AND user_id = ?");
        $stmt->bind_param('iii', $is_read, $nid, $user_id);
        $ok = $stmt->execute();
        $stmt->close();
        $conn->close();
        json_response(['success' => (bool)$ok, 'csrf_token' => csrf_generate()]);
    }

    if ($action === 'clear_notifications') {
        $conn = getDbConnection();
        $stmt = $conn->prepare("DELETE FROM notifications WHERE user_id = ?");
        $stmt->bind_param('i', $user_id);
        $ok = $stmt->execute();
        $stmt->close();
        $conn->close();
        json_response(['success' => (bool)$ok, 'csrf_token' => csrf_generate()]);
    }

    // --- FIX: Add handler for mark_all_read action ---
    if ($action === 'mark_all_read') {
        $admin_user_id = intval($user_id);
        if ($admin_user_id > 0) {
            $conn = getDbConnection();
            $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
            $stmt->bind_param('i', $admin_user_id);
            $ok = $stmt->execute();
            $stmt->close();
            $conn->close();
            json_response(['success' => (bool)$ok, 'csrf_token' => csrf_generate()]);
        } else {
            json_response(['error' => 'Invalid user session.'], 403);
        }
    }

    if ($action === 'clear_notifications') {
        // This was already present but now confirmed to be correct.
        // The logic inside process_post_request handles this.
    }


    if ($action === 'purchase_membership') {
        // Allow server-side to accept first_name, last_name, email, plan, amount, payment_method
        $plan           = clean_input($_POST['plan'] ?? '');
        $amount         = floatval($_POST['amount'] ?? 0); // This is correct
        $first_name     = clean_input($_POST['first_name'] ?? ''); // NEW: Capture first name from form
        $last_name      = clean_input($_POST['last_name'] ?? ''); // NEW: Capture last name from form
        $email          = clean_input($_POST['email'] ?? ''); // NEW: Capture email from form
        $payment_method = clean_input($_POST['payment_method'] ?? 'GCash');
        $gcash_name     = clean_input($_POST['gcash_name'] ?? '');
        $reference_no   = clean_input($_POST['reference_no'] ?? '');

        // FIX: Update validation to include new fields
        if (!$plan || $amount <= 0 || !$first_name || !$last_name || !$email || !$gcash_name || !$reference_no) {
            json_response(['error' => 'Invalid payment data. Please fill all required fields.'], 400);
        }

        $conn = getDbConnection();
        $conn->begin_transaction();
        try {
            // 1. Insert into payments
            $stmt = $conn->prepare("INSERT INTO payments (user_id, plan, amount, payment_method, payment_status, gcash_name, reference_no) VALUES (?, ?, ?, ?, 'Completed', ?, ?)");
            $stmt->bind_param('isdsss', $user_id, $plan, $amount, $payment_method, $gcash_name, $reference_no);
            if (!$stmt->execute()) throw new Exception("Failed to record payment.");
            $stmt->close();

            // 2. Insert into memberships
            $start = date('Y-m-d');
            $end_date_interval = 'P1M'; // Default
            if (stripos($plan, 'year') !== false) $end_date_interval = 'P1Y';
            elseif (stripos($plan, '2 weeks') !== false) $end_date_interval = 'P2W';
            elseif (stripos($plan, '1 week') !== false) $end_date_interval = 'P1W';
            $end = (new DateTime($start))->add(new DateInterval($end_date_interval))->format('Y-m-d');

            $stmt2 = $conn->prepare("INSERT INTO memberships (user_id, plan, start_date, end_date, status) VALUES (?, ?, ?, ?, 'active')");
            $stmt2->bind_param('isss', $user_id, $plan, $start, $end);
            if (!$stmt2->execute()) throw new Exception("Failed to create membership record.");
            $stmt2->close();

            // 3. Update user status
            $stmt3 = $conn->prepare("UPDATE users SET membership_status = 'active' WHERE id = ?");
            $stmt3->bind_param('i', $user_id);
            if (!$stmt3->execute()) throw new Exception("Failed to update user status.");
            $stmt3->close();

            // 4. Use form-submitted details for notifications
            $fullname = $first_name . ' ' . $last_name;
            if ($fullname && $email) {
                // 5a. Notify the CUSTOMER
                $notif_msg = "Your payment for the '{$plan}' was successful. Welcome to the club!";
                $plan_features = get_plan_features($plan);
                $notif_data = [
                    'type' => 'payment',
                    'title' => 'Membership Activated!',
                    'subtitle' => "Your '{$plan}' is now active.",
                    'plan' => $plan,
                    'amount' => $amount,
                    'payment_method' => $payment_method,
                    'features' => $plan_features, // Add the features array
                    'link' => 'membership'
                ];
                create_notification($conn, $user_id, 'membership_activated', $notif_msg, 'Billing', 'workspace_premium', $notif_data);

                // 5b. Send confirmation email to CUSTOMER
                $email_subject = "Your VersoGym Membership is Active!";
                $email_body = get_membership_confirmation_template($fullname, $plan);
                $email_html = get_email_base_template($email_subject, $email_body);
                send_email($email, $fullname, $email_subject, $email_html);

                // 5c. NEW: Notify the ADMIN
                $admin_notif_msg = "'{$fullname}' has purchased the '{$plan}' membership.";
                create_notification($conn, 1, 'new_payment', $admin_notif_msg, 'Billing', 'payments', ['user_id' => $user_id, 'plan' => $plan, 'link' => 'billing']);
            }

            // If all operations were successful, commit the transaction
            $conn->commit();
            $conn->close();
            json_response(['success' => true, 'csrf_token' => csrf_generate()]);
        } catch (Exception $e) {
            $conn->rollback(); // If any operation failed, roll back all changes
            $conn->close();
            error_log("Membership Purchase Failed: " . $e->getMessage());
            json_response(['error' => 'Failed to process membership.', 'csrf_token' => csrf_generate()], 500);
        }
    }

    if ($action === 'cancel_workout') {
        $workout_id = intval($_POST['workout_id'] ?? 0);
        if ($workout_id <= 0) {
            json_response(['error' => 'Invalid workout ID.'], 400);
        }

        $conn = getDbConnection();
        $stmt = $conn->prepare("DELETE FROM workouts WHERE id = ? AND user_id = ?");
        $stmt->bind_param('ii', $workout_id, $user_id);
        $ok = $stmt->execute();
        $stmt->close();
        $conn->close();
        json_response(['success' => (bool)$ok, 'csrf_token' => csrf_generate()]);
    }
    if ($action === 'save_bmi') {
        $bmi_value = floatval($_POST['bmi_value'] ?? 0);
        $category = clean_input($_POST['category'] ?? '');
        $height_cm = floatval($_POST['height_cm'] ?? 0);
        $weight_kg = floatval($_POST['weight_kg'] ?? 0);
        $units = clean_input($_POST['units'] ?? 'metric');

        if ($bmi_value <= 0 || empty($category) || $height_cm <= 0 || $weight_kg <= 0) {
            json_response(['error' => 'Invalid BMI data provided.'], 400);
        }

        $conn = getDbConnection();
        $stmt = $conn->prepare("INSERT INTO bmi_history (user_id, bmi_value, category, height_cm, weight_kg, units) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param('idsdds', $user_id, $bmi_value, $category, $height_cm, $weight_kg, $units);
        $ok = $stmt->execute();
        $insert_id = $stmt->insert_id;
        $stmt->close();

        if ($ok) {
            $history_entry_q = $conn->prepare("SELECT * FROM bmi_history WHERE id = ?");
            $history_entry_q->bind_param('i', $insert_id);
            $history_entry_q->execute();
            json_response(['success' => true, 'entry' => $history_entry_q->get_result()->fetch_assoc(), 'csrf_token' => csrf_generate()]);
        } else {
            json_response(['error' => 'Failed to save BMI record.', 'csrf_token' => csrf_generate()], 500);
        }
    }

    if ($action === 'admin_delete_feed_post') {
        $conn = getDbConnection();
        $user_q = $conn->query("SELECT role FROM users WHERE id = $user_id");
        $user_role = $user_q->fetch_assoc()['role'] ?? 'customer';
        if ($user_role !== 'admin') {
            $conn->close();
            json_response(['error' => 'You do not have permission to perform this action.'], 403);
        }

        $post_id = intval($_POST['post_id'] ?? 0);
        if ($post_id <= 0) {
            $conn->close();
            json_response(['error' => 'Invalid post ID.'], 400);
        }

        $stmt_del = $conn->prepare("DELETE FROM feed_posts WHERE id = ?");
        $stmt_del->bind_param('i', $post_id);
        $ok = $stmt_del->execute();
        $stmt_del->close();
        $conn->close();
        json_response(['success' => (bool)$ok, 'csrf_token' => csrf_generate()]);
    }

    if ($action === 'report_content') {
        $reported_user_id = intval($_POST['reported_user_id'] ?? 0);
        $reason = clean_input($_POST['reason'] ?? 'No reason provided.');

        if ($reported_user_id <= 0) {
            json_response(['error' => 'Invalid user to report.'], 400);
        }

        $conn = getDbConnection();
        $reporter_info = $conn->query("SELECT fullname FROM users WHERE id = $user_id")->fetch_assoc();
        $reported_info = $conn->query("SELECT fullname FROM users WHERE id = $reported_user_id")->fetch_assoc();

        // Notify admin
        $admin_id = 1;
        $admin_notif_msg = "Report from {$reporter_info['fullname']} against {$reported_info['fullname']}. Reason: {$reason}";

        // FIX: Add ReporterID to the message for admin context and ensure data is JSON
        $admin_notif_msg .= " ReporterID:{$user_id} ReportedID:{$reported_user_id}";
        $report_data = [
            'reporter_id' => $user_id,
            'reported_id' => $reported_user_id,
            'reason' => $reason,
            'link' => 'reports'
        ];
        create_notification($conn, $admin_id, 'user_report', $admin_notif_msg, 'Reports', 'flag', $report_data);

        $conn->close();
        json_response(['success' => true, 'message' => 'User has been reported to the administrator.', 'csrf_token' => csrf_generate()]);
    }

    // Unknown action
    json_response(['error' => 'Unknown action.'], 400);
}

// Handle POST actions (mutating operations)
if ($method === 'POST') {
    handle_post_actions($user_id);
}